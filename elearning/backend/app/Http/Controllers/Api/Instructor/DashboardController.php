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

        // Apprenants en difficulté (note moyenne inférieure à 50%)
        $difficultStudents = QuizAttempt::whereIn('quiz_id', $quizIds)
            ->join('users', 'users.id', '=', 'quiz_attempts.user_id')
            ->select('users.id', 'users.name', 'users.email', DB::raw('AVG(score_percent) as avg_score'))
            ->groupBy('users.id', 'users.name', 'users.email')
            ->having('avg_score', '<', 50)
            ->get()
            ->map(fn($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'email' => $row->email,
                'avg_score' => round($row->avg_score, 1)
            ]);

        // Réponses des apprenants
        $replies = \App\Models\PedagogicalIntervention::where('teacher_id', $formateurId)
            ->whereNotNull('student_reply')
            ->with('student:id,name,email')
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
            'type' => 'required|string|in:message,rattrapage,td,exercice',
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string',
            'date' => 'nullable|date',
        ]);

        $intervention = \App\Models\PedagogicalIntervention::create([
            'teacher_id' => $teacher->id,
            'student_id' => $data['student_id'],
            'type' => $data['type'],
            'title' => $data['title'] ?? null,
            'content' => $data['content'] ?? null,
            'date' => $data['date'] ?? null,
        ]);

        return response()->json($intervention, 201);
    }
}
