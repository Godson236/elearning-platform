<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Services\GamificationService;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    /**
     * Liste de tous les cours suivis par l'apprenant connecté.
     * Calcule séparément par cours : note moyenne, tentatives, jours d'inactivité et score de risque.
     * Les points XP restent communs (globaux) à tous les cours.
     */
    public function myCourses(Request $request, GamificationService $gamification)
    {
        $user = $request->user();

        $enrollments = Enrollment::with([
            'course.formateur:id,name,avatar',
            'course.modules.quizzes:id,module_id',
            'selectedModules:id,title',
        ])
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity_at')
            ->orderByDesc('updated_at')
            ->get();

        // Précharger toutes les tentatives de quiz de l'utilisateur (évite le N+1)
        $attemptsByQuiz = QuizAttempt::where('user_id', $user->id)
            ->whereNotNull('finished_at')
            ->get()
            ->groupBy('quiz_id');

        $enriched = $enrollments->map(function (Enrollment $enrollment) use ($attemptsByQuiz, $gamification, $user) {
            $course = $enrollment->course;
            $quizIds = $course
                ? $course->modules->flatMap(fn ($m) => $m->quizzes->pluck('id'))->all()
                : [];

            $courseAttempts = collect();
            foreach ($quizIds as $qId) {
                if ($attemptsByQuiz->has($qId)) {
                    $courseAttempts = $courseAttempts->merge($attemptsByQuiz->get($qId));
                }
            }

            $gradedAttempts = $courseAttempts->whereIn('review_status', ['graded', 'approved', 'rejected_zero']);
            $avgScore = $gradedAttempts->isNotEmpty()
                ? round((float) $gradedAttempts->avg('score_percent'), 1)
                : null;

            $lastActivity = $enrollment->last_activity_at ?? $enrollment->updated_at ?? $enrollment->created_at;
            $daysInactive = $lastActivity ? (int) max(0, $lastActivity->diffInDays(now())) : 0;

            if ($enrollment->completed_at) {
                $riskScore = 0;
            } else {
                $riskScore = 0;
                if ($avgScore !== null && $avgScore < 50) {
                    $riskScore += 50;
                } elseif ($avgScore !== null && $avgScore < 65) {
                    $riskScore += 25;
                }
                if ($enrollment->progress_percent < 30) {
                    $riskScore += 25;
                } elseif ($enrollment->progress_percent < 60) {
                    $riskScore += 10;
                }
                if ($daysInactive >= 7) {
                    $riskScore += 25;
                } elseif ($daysInactive >= 3) {
                    $riskScore += 15;
                }
                $riskScore = min(100, $riskScore);
            }

            $riskLevel = $riskScore >= 50 ? 'eleve' : ($riskScore >= 25 ? 'modere' : 'faible');

            // Points & rang DANS cette matière uniquement
            $ranking = $course ? $gamification->buildCourseRanking($course) : [];
            $myRank = collect($ranking)->firstWhere('id', $user->id);

            $data = $enrollment->toArray();
            $data['course_average_score'] = $avgScore;
            $data['course_quiz_attempts_count'] = $courseAttempts->count();
            $data['course_pending_reviews_count'] = $courseAttempts->where('review_status', 'pending_review')->count();
            $data['course_points'] = (int) ($myRank['points'] ?? 0);
            $data['course_rank'] = $myRank['rank'] ?? null;
            $data['course_rank_total'] = count($ranking);
            $data['days_inactive'] = $daysInactive;
            $data['risk_score'] = $riskScore;
            $data['risk_level'] = $riskLevel;
            $data['total_modules_count'] = $course ? $course->modules->count() : 0;
            $data['selected_modules_count'] = $enrollment->all_modules
                ? ($course ? $course->modules->count() : 0)
                : $enrollment->selectedModules->count();

            if (isset($data['course']['modules'])) {
                unset($data['course']['modules']);
            }

            return $data;
        });

        return response()->json($enriched->values());
    }

    public function enroll(Request $request, Course $course, GamificationService $gamification)
    {
        $user = $request->user();

        // Vérifier filière / niveau pour un apprenant (exception : cours déjà inscrit)
        $alreadyEnrolled = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->exists();
        if (! $alreadyEnrolled && $user->isApprenant()) {
            if (empty($user->filiere) || empty($user->niveau)) {
                return response()->json([
                    'message' => "Votre classe n'est pas encore définie, contactez l'administration.",
                ], 403);
            }

            $matches = $course->filiere === $user->filiere && $course->niveau === $user->niveau;
            if (! $matches) {
                return response()->json([
                    'message' => "Ce cours n'est pas disponible pour votre classe ({$user->niveau}, {$user->filiere}).",
                ], 403);
            }
        }

        $data = $request->validate([
            'mode' => 'nullable|in:all,selected',
            'module_ids' => 'nullable|array',
            'module_ids.*' => 'integer|exists:modules,id',
        ]);

        $mode = $data['mode'] ?? 'all';
        $courseModuleIds = $course->modules()->pluck('id')->all();

        $selectedIds = [];
        if ($mode === 'selected') {
            $selectedIds = array_values(array_intersect($data['module_ids'] ?? [], $courseModuleIds));
            if (empty($selectedIds)) {
                return response()->json([
                    'message' => 'Veuillez sélectionner au moins un chapitre ou choisir « Tout le cours ».',
                ], 422);
            }
            if (count($selectedIds) >= count($courseModuleIds)) {
                $mode = 'all';
            }
        }

        $enrollment = Enrollment::firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            ['all_modules' => $mode === 'all', 'last_activity_at' => now()]
        );

        $enrollment->all_modules = $mode === 'all';
        $enrollment->last_activity_at = now();
        $enrollment->save();

        if ($mode === 'all') {
            $enrollment->selectedModules()->sync([]);
            $desc = "Inscription au cours complet : {$course->title}";
        } else {
            $enrollment->selectedModules()->sync($selectedIds);
            $count = count($selectedIds);
            $desc = "Inscription partielle ({$count} chapitre(s)) : {$course->title}";
        }

        $enrollment = $gamification->recalculateProgress($user, $course);
        $gamification->logActivity($user, 'course_enrolled', $desc);

        return response()->json($this->formatEnrollment($enrollment, $user, $course, $gamification), 201);
    }

    /** Permet à l'étudiant de modifier les chapitres choisis (ex: passer au cours complet). */
    public function updateModules(Request $request, Course $course, GamificationService $gamification)
    {
        $enrollment = Enrollment::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->firstOrFail();

        $data = $request->validate([
            'mode' => 'required|in:all,selected',
            'module_ids' => 'nullable|array',
            'module_ids.*' => 'integer|exists:modules,id',
        ]);

        $courseModuleIds = $course->modules()->pluck('id')->all();

        if ($data['mode'] === 'all') {
            $enrollment->all_modules = true;
            $enrollment->selectedModules()->sync([]);
        } else {
            $selectedIds = array_values(array_intersect($data['module_ids'] ?? [], $courseModuleIds));
            if (empty($selectedIds)) {
                return response()->json([
                    'message' => 'Veuillez sélectionner au moins un chapitre.',
                ], 422);
            }
            $enrollment->all_modules = count($selectedIds) >= count($courseModuleIds);
            $enrollment->selectedModules()->sync($enrollment->all_modules ? [] : $selectedIds);
        }

        $enrollment->save();
        $enrollment = $gamification->recalculateProgress($request->user(), $course);

        return response()->json($this->formatEnrollment($enrollment, $request->user(), $course, $gamification));
    }

    public function progress(Request $request, Course $course, GamificationService $gamification)
    {
        $enrollment = Enrollment::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->firstOrFail();

        return response()->json($this->formatEnrollment($enrollment, $request->user(), $course, $gamification));
    }

    private function formatEnrollment(Enrollment $enrollment, $user, Course $course, GamificationService $gamification): array
    {
        $enrollment->load('selectedModules:id,title');
        $totalModules = $course->modules()->count();
        $selectedIds = $enrollment->all_modules
            ? $course->modules()->pluck('id')->values()->all()
            : $enrollment->selectedModules->pluck('id')->values()->all();

        return array_merge($enrollment->toArray(), [
            'selected_module_ids' => $selectedIds,
            'total_modules_count' => $totalModules,
            'selected_modules_count' => count($selectedIds),
            'full_course_progress_percent' => $gamification->computeFullCourseProgress($user, $course),
            'certificate_eligible' => (bool) $enrollment->completed_at,
        ]);
    }
}
