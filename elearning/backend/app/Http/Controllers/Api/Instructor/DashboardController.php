<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Question;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /** Vue d'ensemble : nb cours, apprenants, taux de réussite moyen, apprenants inactifs. */
    public function overview(Request $request)
    {
        $formateurId = $request->user()->id;
        $courseIds = Course::where('formateur_id', $formateurId)->pluck('id');
        $moduleIds = \App\Models\Module::whereIn('course_id', $courseIds)->pluck('id');
        $quizIds = \App\Models\Quiz::whereIn('module_id', $moduleIds)->pluck('id');

        $enrollments = Enrollment::whereIn('course_id', $courseIds)->get();
        $studentIds = $enrollments->pluck('user_id')->unique();

        $avgScore = QuizAttempt::whereIn('quiz_id', $quizIds)->avg('score_percent');

        // Étudiants inactifs (inactifs depuis plus de 3 jours)
        $inactiveCount = User::whereIn('id', $studentIds)
            ->where(function ($q) {
                $q->whereNull('last_activity_at')
                    ->orWhere('last_activity_at', '<', now()->subDays(3));
            })->count();

        // Meilleurs apprenants
        $bestStudents = QuizAttempt::whereIn('quiz_id', $quizIds)
            ->join('users', 'users.id', '=', 'quiz_attempts.user_id')
            ->select('users.id', 'users.name', 'users.email', DB::raw('AVG(score_percent) as avg_score'))
            ->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('avg_score')
            ->limit(5)
            ->get()
            ->map(fn($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'email' => $row->email,
                'avg_score' => round($row->avg_score, 1)
            ]);

        // Apprenants en difficulté PAR COURS (note moyenne < 50% sur un cours précis de CE formateur)
        $difficultStudents = QuizAttempt::whereIn('quiz_attempts.quiz_id', $quizIds)
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->join('modules', 'modules.id', '=', 'quizzes.module_id')
            ->join('courses', 'courses.id', '=', 'modules.course_id')
            ->join('users', 'users.id', '=', 'quiz_attempts.user_id')
            ->whereIn('quiz_attempts.review_status', ['graded', 'approved', 'rejected_zero'])
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'courses.id as course_id',
                'courses.title as course_title',
                DB::raw('AVG(quiz_attempts.score_percent) as avg_score')
            )
            ->groupBy('users.id', 'users.name', 'users.email', 'courses.id', 'courses.title')
            ->having('avg_score', '<', 50)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'email' => $row->email,
                'course_id' => $row->course_id,
                'course_title' => $row->course_title,
                'avg_score' => round($row->avg_score, 1),
            ]);

        // Réponses des apprenants (strictement sur les interventions de ce formateur et ses cours)
        $replies = \App\Models\PedagogicalIntervention::where('teacher_id', $formateurId)
            ->where(function ($q) use ($courseIds) {
                $q->whereNull('course_id')->orWhereIn('course_id', $courseIds);
            })
            ->whereNotNull('student_reply')
            ->with(['student:id,name,email', 'course:id,title'])
            ->orderByDesc('replied_at')
            ->limit(5)
            ->get();

        return response()->json([
            'total_courses' => $courseIds->count(),
            'total_students' => $studentIds->count(),
            'average_score_percent' => round($avgScore ?? 0, 1),
            'inactive_students_count' => $inactiveCount,
            'completed_courses' => $enrollments->whereNotNull('completed_at')->count(),
            'best_students' => $bestStudents,
            'difficult_students' => $difficultStudents,
            'difficult_students_count' => $difficultStudents->count(),
            'replies' => $replies,
        ]);
    }

    /** Scores moyens et distribution par cours (pour graphiques). */
    public function courseStats(Request $request)
    {
        $formateurId = $request->user()->id;

        $courses = Course::where('formateur_id', $formateurId)
            ->withCount('enrollments')
            ->get()
            ->map(function ($course) {
                $moduleIds = $course->modules()->pluck('id');
                $quizIds = \App\Models\Quiz::whereIn('module_id', $moduleIds)->pluck('id');

                $avg = QuizAttempt::whereIn('quiz_id', $quizIds)->avg('score_percent');
                $completed = Enrollment::where('course_id', $course->id)->whereNotNull('completed_at')->count();

                return [
                    'id' => $course->id,
                    'title' => $course->title,
                    'enrollments_count' => $course->enrollments_count,
                    'completed_count' => $completed,
                    'average_score_percent' => round($avg ?? 0, 1),
                ];
            });

        return response()->json($courses);
    }

    /** Questions les plus ratées ("difficultés") sur tous les cours du formateur. */
    public function difficulties(Request $request)
    {
        $formateurId = $request->user()->id;
        $courseIds = Course::where('formateur_id', $formateurId)->pluck('id');
        $moduleIds = \App\Models\Module::whereIn('course_id', $courseIds)->pluck('id');
        $quizIds = \App\Models\Quiz::whereIn('module_id', $moduleIds)->pluck('id');
        $questionIds = Question::whereIn('quiz_id', $quizIds)->pluck('id');

        $stats = QuizAttemptAnswer::whereIn('question_id', $questionIds)
            ->select('question_id', DB::raw('COUNT(*) as total'), DB::raw('SUM(is_correct) as correct'))
            ->groupBy('question_id')
            ->having('total', '>=', 1)
            ->get()
            ->map(function ($row) {
                $question = Question::find($row->question_id);
                $failRate = $row->total > 0 ? round((1 - ($row->correct / $row->total)) * 100, 1) : 0;

                return [
                    'question_id' => $row->question_id,
                    'question_text' => $question?->question_text,
                    'quiz_title' => $question?->quiz?->title,
                    'attempts' => (int) $row->total,
                    'fail_rate_percent' => $failRate,
                ];
            })
            ->sortByDesc('fail_rate_percent')
            ->values()
            ->take(15);

        return response()->json($stats);
    }

    /** Liste des apprenants inactifs (>7 jours sans activité) sur les cours du formateur. */
    public function inactiveStudents(Request $request)
    {
        $formateurId = $request->user()->id;
        $courseIds = Course::where('formateur_id', $formateurId)->pluck('id');

        $studentIds = Enrollment::whereIn('course_id', $courseIds)->pluck('user_id')->unique();

        $students = User::whereIn('id', $studentIds)
            ->where(function ($q) {
                $q->whereNull('last_activity_at')
                    ->orWhere('last_activity_at', '<', now()->subDays(3));
            })
            ->get(['id', 'name', 'email', 'last_activity_at', 'points'])
            ->map(fn ($u) => array_merge($u->toArray(), ['days_inactive' => $u->daysInactive()]));

        return response()->json($students->values());
    }

    /** Détail des apprenants d'un cours donné avec leur progression et score moyen. */
    public function courseStudents(Request $request, Course $course)
    {
        abort_unless($course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $enrollments = Enrollment::with('user:id,name,email,last_activity_at,points')
            ->where('course_id', $course->id)
            ->get()
            ->map(function ($e) {
                return [
                    'user' => $e->user,
                    'progress_percent' => $e->progress_percent,
                    'completed_at' => $e->completed_at,
                    'days_inactive' => $e->user?->daysInactive(),
                ];
            });

        return response()->json($enrollments);
    }

    /** Permet au formateur de publier une alerte / relance de soutien en BDD */
    public function storeIntervention(Request $request)
    {
        $teacher = $request->user();
        abort_unless($teacher->isFormateur() || $teacher->isAdmin(), 403);

        $data = $request->validate([
            'student_id' => 'required|exists:users,id',
            'course_id' => 'nullable|exists:courses,id',
            'type' => 'required|string|in:message,rattrapage,td,exercice',
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'date' => 'nullable|date',
        ]);

        // Isolation stricte : l'enseignant ne peut relancer qu'un apprenant inscrit à SES cours
        if (! $teacher->isAdmin()) {
            $myCourseIds = Course::where('formateur_id', $teacher->id)->pluck('id');
            if (! empty($data['course_id'])) {
                abort_unless($myCourseIds->contains((int) $data['course_id']), 403, 'Ce cours appartient à un autre enseignant.');
                $isEnrolled = Enrollment::where('course_id', $data['course_id'])->where('user_id', $data['student_id'])->exists();
            } else {
                $isEnrolled = Enrollment::whereIn('course_id', $myCourseIds)->where('user_id', $data['student_id'])->exists();
            }
            abort_unless($isEnrolled, 403, 'Cet étudiant n\'est pas inscrit à l\'un de vos cours.');
        }

        $intervention = \App\Models\PedagogicalIntervention::create([
            'teacher_id' => $teacher->id,
            'student_id' => $data['student_id'],
            'course_id' => $data['course_id'] ?? null,
            'type' => $data['type'],
            'title' => $data['title'] ?? null,
            'content' => $data['content'] ?? null,
            'date' => $data['date'] ?? null,
        ]);

        return response()->json($intervention->load('course:id,title'), 201);
    }

    /** Liste des copies d'examen à vérifier / corriger (3 sorties ou questions ouvertes). */
    public function examReviews(Request $request)
    {
        $teacher = $request->user();
        abort_unless($teacher->isFormateur() || $teacher->isAdmin(), 403);

        $courseIds = $teacher->isAdmin()
            ? Course::pluck('id')
            : Course::where('formateur_id', $teacher->id)->pluck('id');

        $moduleIds = \App\Models\Module::whereIn('course_id', $courseIds)->pluck('id');
        $quizIds = \App\Models\Quiz::whereIn('module_id', $moduleIds)->pluck('id');

        $query = QuizAttempt::with([
            'user:id,name,email,matricule',
            'quiz:id,title,module_id,passing_score,is_exam,max_tab_switches',
            'quiz.module:id,title,course_id',
            'quiz.module.course:id,title',
            'answers.question:id,question_text,type,points',
            'answers.answer:id,answer_text,is_correct',
        ])
            ->whereIn('quiz_id', $quizIds)
            ->whereNotNull('finished_at');

        if (! $request->boolean('all')) {
            $query->where('review_status', 'pending_review');
        } else {
            $query->whereIn('review_status', ['pending_review', 'approved', 'rejected_zero']);
        }

        return response()->json($query->latest('finished_at')->get());
    }

    /** Permet au formateur de valider/noter les questions ouvertes ou d'attribuer 0 après vérification. */
    public function reviewExamAttempt(Request $request, QuizAttempt $attempt, \App\Services\GamificationService $gamification)
    {
        $teacher = $request->user();
        $course = $attempt->quiz->module->course;
        abort_unless($teacher->isAdmin() || $course->formateur_id === $teacher->id, 403);

        $data = $request->validate([
            'decision' => 'required|in:approve,zero',
            'open_grades' => 'nullable|array',
            'open_grades.*' => 'nullable|numeric|min:0',
            'teacher_note' => 'nullable|string|max:1000',
        ]);

        $attempt->load('answers.question', 'quiz', 'user');

        if ($data['decision'] === 'zero') {
            $attempt->update([
                'score' => 0,
                'score_percent' => 0,
                'passed' => false,
                'review_status' => 'rejected_zero',
                'teacher_note' => $data['teacher_note'] ?? 'Fraude confirmée après vérification de la copie.',
                'reviewed_at' => now(),
                'reviewed_by' => $teacher->id,
            ]);

            return response()->json([
                'message' => "La copie de {$attempt->user->name} a été invalidée (note : 0%).",
                'attempt' => $attempt->fresh(),
            ]);
        }

        // Validation / correction des questions ouvertes + cumul QCM
        $openGrades = $data['open_grades'] ?? [];
        $score = 0;
        $totalPoints = $attempt->answers->sum(fn ($ans) => (int) ($ans->question?->points ?? 0));

        foreach ($attempt->answers as $ans) {
            $maxPts = (int) ($ans->question?->points ?? 0);
            if ($ans->question?->type === 'open') {
                $awarded = array_key_exists($ans->id, $openGrades)
                    ? (int) min($maxPts, max(0, round((float) $openGrades[$ans->id])))
                    : (int) ($ans->points_awarded ?? 0);

                $ans->update([
                    'points_awarded' => $awarded,
                    'is_correct' => $awarded >= max(1, (int) ceil($maxPts / 2)),
                ]);
                $score += $awarded;
            } else {
                $pts = $ans->is_correct ? $maxPts : 0;
                $score += $pts;
            }
        }

        $percent = $totalPoints > 0 ? (int) round(($score / $totalPoints) * 100) : 0;
        $passed = $percent >= $attempt->quiz->passing_score;

        $attempt->update([
            'score' => $score,
            'total_points' => $totalPoints,
            'score_percent' => $percent,
            'passed' => $passed,
            'review_status' => 'approved',
            'teacher_note' => $data['teacher_note'] ?? null,
            'reviewed_at' => now(),
            'reviewed_by' => $teacher->id,
        ]);

        if ($passed) {
            $gamification->awardPoints(
                $attempt->user,
                max(10, (int) round($percent / 2)),
                $course,
                'quiz_passed',
                $attempt->id
            );
        }

        $gamification->recalculateProgress($attempt->user, $course);

        return response()->json([
            'message' => "La copie de {$attempt->user->name} a été validée ({$percent}%).",
            'attempt' => $attempt->fresh(['answers.question', 'user']),
        ]);
    }
}
