<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PedagogicalIntervention;
use App\Models\PointTransaction;
use App\Models\User;
use App\Services\GamificationService;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    /**
     * Liste des matières :
     * - Formateur : uniquement ses propres matières.
     * - Apprenant : STRICTEMENT les cours publiés de sa filière ET de son niveau (depuis son profil DB,
     *   en ignorant tout paramètre filiere/niveau envoyé par le navigateur).
     * - Admin / visiteur : tous les cours publiés (admin voit aussi les brouillons).
     */
    public function index(Request $request, GamificationService $gamification)
    {
        $user = $request->user('sanctum') ?? $request->user();
        $query = Course::with('formateur:id,name,avatar')
            ->withCount(['enrollments', 'modules']);

        $missingClass = false;
        $classLabel = null;

        if ($user?->isFormateur()) {
            $query->where('formateur_id', $user->id);
        } elseif ($user?->isAdmin()) {
            // L'admin voit tous les cours
        } elseif ($user?->isApprenant()) {
            $query->where('published', true);
            $classLabel = $gamification->formatClassLabel($user->niveau, $user->filiere);

            if (empty($user->filiere) || empty($user->niveau)) {
                $missingClass = true;
                return response()->json([
                    'data' => [],
                    'total' => 0,
                    'missing_class' => true,
                    'class_label' => null,
                    'available_teachers' => [],
                    'available_semesters' => [],
                ]);
            }

            // Filtrage strict depuis le profil DB (jamais depuis la query string du navigateur !)
            $query->where('filiere', $user->filiere)
                ->where('niveau', $user->niveau);
        } else {
            $query->where('published', true);
        }

        if ($request->filled('q')) {
            $query->where('title', 'like', '%'.$request->q.'%');
        }

        // Récupérer l'ensemble des cours autorisés pour construire les filtres disponibles
        $allAllowed = (clone $query)->orderBy('semestre')->orderBy('title')->get();

        $availableTeachers = $allAllowed
            ->pluck('formateur')
            ->filter()
            ->unique('id')
            ->map(fn ($f) => ['id' => $f->id, 'name' => $f->name])
            ->sortBy('name')
            ->values();

        $availableSemesters = $allAllowed
            ->pluck('semestre')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // Filtres secondaires autorisés (enseignant et semestre — uniquement au sein de la classe)
        $filtered = $allAllowed;
        if ($request->filled('formateur_id')) {
            $filtered = $filtered->where('formateur_id', (int) $request->formateur_id)->values();
        }
        if ($request->filled('semestre')) {
            $filtered = $filtered->where('semestre', $request->semestre)->values();
        }

        // Enrichir avec l'état d'inscription et les points de la matière pour l'apprenant
        $enrollmentsByCourse = collect();
        $coursePointsByCourse = collect();
        if ($user?->isApprenant()) {
            $enrollmentsByCourse = Enrollment::where('user_id', $user->id)
                ->whereIn('course_id', $filtered->pluck('id'))
                ->get()
                ->keyBy('course_id');

            $coursePointsByCourse = PointTransaction::where('user_id', $user->id)
                ->whereIn('course_id', $filtered->pluck('id'))
                ->selectRaw('course_id, SUM(points) as total_points')
                ->groupBy('course_id')
                ->pluck('total_points', 'course_id');
        }

        $items = $filtered->map(function (Course $course) use ($user, $enrollmentsByCourse, $coursePointsByCourse, $gamification) {
            $row = $course->toArray();
            $enrollment = $enrollmentsByCourse->get($course->id);

            if ($user?->isApprenant()) {
                if (! $enrollment) {
                    $status = 'non_inscrit';
                } elseif ($enrollment->completed_at) {
                    $status = 'termine';
                } else {
                    $status = 'en_cours';
                }

                $ranking = $enrollment ? $gamification->buildCourseRanking($course) : [];
                $myRankEntry = collect($ranking)->firstWhere('id', $user->id);

                $row['enrollment_status'] = $status;
                $row['progress_percent'] = $enrollment?->progress_percent ?? 0;
                $row['course_points'] = (int) ($coursePointsByCourse[$course->id] ?? 0);
                $row['course_rank'] = $myRankEntry['rank'] ?? null;
                $row['course_rank_total'] = count($ranking);
            }

            return $row;
        })->values();

        return response()->json([
            'data' => $items,
            'total' => $items->count(),
            'missing_class' => $missingClass,
            'class_label' => $classLabel,
            'available_teachers' => $availableTeachers,
            'available_semesters' => $availableSemesters,
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeFormateur($request);
        $user = $request->user();

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'level' => 'nullable|in:debutant,intermediaire,avance',
            'cover_image' => 'nullable|string',
            'points_reward' => 'nullable|integer|min:0',
            'filiere' => 'nullable|string|max:100',
            'niveau' => 'nullable|string|max:100',
            'semestre' => 'nullable|string|max:100',
            'formateur_id' => 'nullable|integer|exists:users,id',
        ]);

        if ($user->isAdmin() && ! empty($data['formateur_id'])) {
            $target = User::findOrFail($data['formateur_id']);
            abort_unless(in_array($target->role, ['formateur', 'admin'], true), 422, 'Le responsable doit être un enseignant.');
            $ownerId = $target->id;
        } else {
            $ownerId = $user->id;
        }

        $warnings = $this->checkCourseLimits($ownerId, $data['category'] ?? ($data['filiere'] ?? null));
        if (config('elearning.enforce_hard_course_limit') && ! empty($warnings)) {
            return response()->json([
                'message' => $warnings[0],
                'errors' => ['limit' => $warnings],
            ], 422);
        }

        $data['formateur_id'] = $ownerId;
        $course = Course::create($data)->load('formateur:id,name,avatar');

        return response()->json(array_merge($course->toArray(), [
            'warnings' => $warnings,
        ]), 201);
    }

    public function show(Request $request, Course $course)
    {
        $user = $request->user('sanctum') ?? $request->user();

        $this->authorizeCourseAccess($user, $course);

        $course->load(['modules.lessons', 'modules.quizzes.questions.answers', 'formateur:id,name,avatar']);

        return response()->json($course);
    }

    /**
     * Espace privé d'une matière : uniquement cet enseignant, les camarades inscrits,
     * le classement de la matière (points de CE cours uniquement) et les messages de cette matière.
     * Aucun email, note, score de risque ni alerte d'un autre apprenant n'est exposé.
     */
    public function space(Request $request, Course $course, GamificationService $gamification)
    {
        $user = $request->user();
        $this->authorizeCourseAccess($user, $course);

        $course->load('formateur:id,name,avatar');
        $ranking = $gamification->buildCourseRanking($course);
        $myRankEntry = collect($ranking)->firstWhere('id', $user->id);

        $messages = PedagogicalIntervention::where('course_id', $course->id)
            ->where('student_id', $user->id)
            ->with('teacher:id,name,avatar')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'course_id' => $course->id,
            'course_title' => $course->title,
            'semestre' => $course->semestre,
            'teacher' => $course->formateur ? [
                'id' => $course->formateur->id,
                'name' => $course->formateur->name,
                'avatar' => $course->formateur->avatar,
            ] : null,
            'ranking' => $ranking,
            'classmates' => $ranking, // mêmes champs publics stricts (aucun email/note/risque)
            'my_rank' => $myRankEntry,
            'messages' => $messages,
        ]);
    }

    public function update(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $user = $request->user();

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'level' => 'nullable|in:debutant,intermediaire,avance',
            'cover_image' => 'nullable|string',
            'published' => 'sometimes|boolean',
            'points_reward' => 'nullable|integer|min:0',
            'filiere' => 'nullable|string|max:100',
            'niveau' => 'nullable|string|max:100',
            'semestre' => 'nullable|string|max:100',
            'formateur_id' => 'sometimes|integer|exists:users,id',
        ]);

        $warnings = [];

        if (array_key_exists('formateur_id', $data)) {
            if ($user->isAdmin() && (int) $data['formateur_id'] !== (int) $course->formateur_id) {
                $target = User::findOrFail($data['formateur_id']);
                abort_unless(in_array($target->role, ['formateur', 'admin'], true), 422, 'Le responsable doit être un enseignant.');
                $warnings = $this->checkCourseLimits($target->id, $data['category'] ?? $course->category, $course->id);

                if (config('elearning.enforce_hard_course_limit') && ! empty($warnings)) {
                    return response()->json([
                        'message' => $warnings[0],
                        'errors' => ['limit' => $warnings],
                    ], 422);
                }
            } elseif (! $user->isAdmin()) {
                unset($data['formateur_id']);
            }
        }

        $course->update($data);
        $course->load('formateur:id,name,avatar');

        return response()->json(array_merge($course->toArray(), [
            'warnings' => $warnings,
        ]));
    }

    public function destroy(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $course->delete();

        return response()->json(['message' => 'Cours supprimé.']);
    }

    public function startLive(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $course->update(['is_live' => true]);

        return response()->json($course);
    }

    public function stopLive(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $course->update(['is_live' => false]);

        return response()->json($course);
    }

    private function authorizeCourseAccess(?User $user, Course $course): void
    {
        // Isolation stricte entre enseignants
        if ($user?->isFormateur() && $course->formateur_id !== $user->id) {
            abort(403, 'Accès refusé : ce cours appartient à un autre enseignant.');
        }

        // Isolation stricte entre classes pour les apprenants (exception : cours déjà inscrit)
        if ($user?->isApprenant()) {
            $alreadyEnrolled = Enrollment::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->exists();

            if (! $alreadyEnrolled) {
                if (empty($user->filiere) || empty($user->niveau)) {
                    abort(403, "Votre classe n'est pas encore définie, contactez l'administration.");
                }
                if ($course->filiere !== $user->filiere || $course->niveau !== $user->niveau) {
                    abort(403, 'Accès refusé : ce cours appartient à une autre classe.');
                }
            }
        }
    }

    private function checkCourseLimits(int $instructorId, ?string $category, ?int $excludeCourseId = null): array
    {
        $warnings = [];
        $maxInstructor = (int) config('elearning.max_courses_per_instructor', 2);
        $maxFiliere = (int) config('elearning.max_courses_per_filiere', 2);

        $teacherQuery = Course::where('formateur_id', $instructorId);
        if ($excludeCourseId) {
            $teacherQuery->where('id', '!=', $excludeCourseId);
        }
        $teacherCount = $teacherQuery->count();

        if ($teacherCount >= $maxInstructor) {
            $warnings[] = "Attention : cet enseignant possède déjà {$teacherCount} cours (limite recommandée : {$maxInstructor} cours par enseignant).";
        }

        if ($category) {
            $catQuery = Course::where('category', $category);
            if ($excludeCourseId) {
                $catQuery->where('id', '!=', $excludeCourseId);
            }
            $catCount = $catQuery->count();
            if ($catCount >= $maxFiliere) {
                $warnings[] = "Attention : la filière « {$category} » compte déjà {$catCount} cours (limite recommandée : {$maxFiliere} cours par filière).";
            }
        }

        return $warnings;
    }

    private function authorizeFormateur(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['formateur', 'admin']), 403, 'Réservé aux formateurs.');
    }

    private function authorizeOwner(Request $request, Course $course): void
    {
        abort_unless(
            $request->user()->isAdmin() || $course->formateur_id === $request->user()->id,
            403,
            'Vous n\'êtes pas propriétaire de ce cours.'
        );
    }
}
