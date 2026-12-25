<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use App\Services\GamificationService;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    /** Création d'un quiz ou examen surveillé avec questions QCM / ouvertes imbriquées. */
    public function store(Request $request, Module $module)
    {
        abort_unless($module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'passing_score' => 'nullable|integer|min:0|max:100',
            'time_limit_minutes' => 'nullable|integer|min:1|max:240',
            'is_exam' => 'nullable|boolean',
            'max_tab_switches' => 'nullable|integer|min:1|max:10',
            'allow_camera_check' => 'nullable|boolean',
            'questions' => 'required|array|min:1',
            'questions.*.question_text' => 'required|string',
            'questions.*.type' => 'nullable|in:mcq,open',
            'questions.*.points' => 'nullable|integer|min:1',
            'questions.*.answers' => 'nullable|array',
            'questions.*.answers.*.answer_text' => 'required_with:questions.*.answers|string',
            'questions.*.answers.*.is_correct' => 'required_with:questions.*.answers|boolean',
        ]);

        $quiz = $module->quizzes()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'passing_score' => $data['passing_score'] ?? 50,
            'time_limit_minutes' => $data['time_limit_minutes'] ?? 15,
            'is_exam' => (bool) ($data['is_exam'] ?? false),
            'max_tab_switches' => $data['max_tab_switches'] ?? 3,
            'allow_camera_check' => (bool) ($data['allow_camera_check'] ?? true),
        ]);

        $this->syncQuestions($quiz, $data['questions']);

        return response()->json($quiz->load('questions.answers'), 201);
    }

    /** Vue quiz/examen côté apprenant : questions + réponses SANS révéler is_correct. */
    public function show(Request $request, Quiz $quiz)
    {
        $quiz->load(['questions' => function ($q) {
            $q->orderBy('order');
        }, 'questions.answers:id,question_id,answer_text', 'module:id,course_id,title', 'module.course:id,formateur_id,filiere,niveau']);

        $this->authorizeQuizAccess($request->user(), $quiz);

        $activeAttempt = null;
        if ($request->user()) {
            $activeAttempt = QuizAttempt::where('user_id', $request->user()->id)
                ->where('quiz_id', $quiz->id)
                ->whereNull('finished_at')
                ->latest()
                ->first();
        }

        return response()->json(array_merge($quiz->toArray(), [
            'active_attempt' => $activeAttempt ? [
                'id' => $activeAttempt->id,
                'started_at' => $activeAttempt->started_at,
                'expires_at' => $activeAttempt->expires_at,
                'tab_switch_count' => $activeAttempt->tab_switch_count,
                'camera_consented' => $activeAttempt->camera_consented,
                'remaining_seconds' => $activeAttempt->expires_at
                    ? max(0, (int) now()->diffInSeconds($activeAttempt->expires_at, false))
                    : null,
            ] : null,
            'server_now' => now()->toIso8601String(),
        ]));
    }

    public function update(Request $request, Quiz $quiz)
    {
        abort_unless($quiz->module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'passing_score' => 'nullable|integer|min:0|max:100',
            'time_limit_minutes' => 'nullable|integer|min:1|max:240',
            'is_exam' => 'nullable|boolean',
            'max_tab_switches' => 'nullable|integer|min:1|max:10',
            'allow_camera_check' => 'nullable|boolean',
            'questions' => 'nullable|array',
            'questions.*.question_text' => 'required|string',
            'questions.*.type' => 'nullable|in:mcq,open',
            'questions.*.points' => 'nullable|integer|min:1',
            'questions.*.answers' => 'nullable|array',
            'questions.*.answers.*.answer_text' => 'required_with:questions.*.answers|string',
            'questions.*.answers.*.is_correct' => 'required_with:questions.*.answers|boolean',
        ]);

        $quiz->update([
            'title' => $data['title'] ?? $quiz->title,
            'description' => $data['description'] ?? $quiz->description,
            'passing_score' => $data['passing_score'] ?? $quiz->passing_score,
            'time_limit_minutes' => $data['time_limit_minutes'] ?? $quiz->time_limit_minutes,
            'is_exam' => array_key_exists('is_exam', $data) ? (bool) $data['is_exam'] : $quiz->is_exam,
            'max_tab_switches' => $data['max_tab_switches'] ?? $quiz->max_tab_switches,
            'allow_camera_check' => array_key_exists('allow_camera_check', $data) ? (bool) $data['allow_camera_check'] : $quiz->allow_camera_check,
        ]);

        if (isset($data['questions'])) {
            $quiz->questions()->delete();
            $this->syncQuestions($quiz, $data['questions']);
        }

        return response()->json($quiz->load('questions.answers'));
    }

    public function destroy(Request $request, Quiz $quiz)
    {
        abort_unless($quiz->module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $quiz->delete();

        return response()->json(['message' => 'Quiz supprimé.']);
    }

    /** Démarre (ou reprend) une tentative d'examen surveillé avec chrono côté serveur. */
    public function startAttempt(Request $request, Quiz $quiz)
    {
        $this->authorizeQuizAccess($request->user(), $quiz);

        $data = $request->validate([
            'camera_consented' => 'nullable|boolean',
        ]);

        $user = $request->user();

        $attempt = QuizAttempt::where('user_id', $user->id)
            ->where('quiz_id', $quiz->id)
            ->whereNull('finished_at')
            ->latest()
            ->first();

        if (! $attempt) {
            $minutes = max(1, (int) ($quiz->time_limit_minutes ?: 15));
            $attempt = QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'started_at' => now(),
                'expires_at' => now()->addMinutes($minutes),
                'tab_switch_count' => 0,
                'camera_consented' => (bool) ($data['camera_consented'] ?? false),
                'review_status' => 'graded',
            ]);
        } elseif (! empty($data['camera_consented']) && ! $attempt->camera_consented) {
            $attempt->update(['camera_consented' => true]);
        }

        $remaining = $attempt->expires_at
            ? max(0, (int) now()->diffInSeconds($attempt->expires_at, false))
            : null;

        return response()->json([
            'attempt' => $attempt,
            'server_now' => now()->toIso8601String(),
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'remaining_seconds' => $remaining,
            'max_tab_switches' => $quiz->max_tab_switches ?: 3,
        ], 201);
    }

    /**
     * Journalise une sortie d'onglet / perte de focus pendant un examen surveillé.
     * Politique graduée : 1re = avertissement, 2e = dernier avertissement, 3e = soumission auto "à vérifier".
     */
    public function recordTabSwitch(Request $request, QuizAttempt $attempt)
    {
        abort_unless($attempt->user_id === $request->user()->id, 403, 'Action non autorisée.');

        if ($attempt->finished_at) {
            return response()->json([
                'tab_switch_count' => $attempt->tab_switch_count,
                'action' => 'already_finished',
            ]);
        }

        $attempt->increment('tab_switch_count');
        $attempt->refresh();
        $max = max(1, (int) ($attempt->quiz->max_tab_switches ?: 3));
        $count = (int) $attempt->tab_switch_count;

        if ($count >= $max) {
            $action = 'auto_submit';
            $message = "Sortie #{$count}/{$max} détectée. Votre copie va être envoyée automatiquement et marquée « à vérifier » par votre enseignant (aucun 0 automatique).";
        } elseif ($count === $max - 1) {
            $action = 'final_warning';
            $message = "Dernier avertissement ({$count}/{$max}) : la prochaine sortie d'onglet enverra automatiquement votre copie à vérifier.";
        } else {
            $action = 'warning';
            $message = "Avertissement ({$count}/{$max}) : une sortie d'onglet ou de fenêtre a été détectée. Merci de rester sur la page de l'examen.";
        }

        return response()->json([
            'tab_switch_count' => $count,
            'max_tab_switches' => $max,
            'action' => $action,
            'message' => $message,
        ]);
    }

    /**
     * Soumission d'un quiz ou examen surveillé.
     * Corrige automatiquement les QCM, enregistre les questions ouvertes pour correction prof,
     * vérifie le chrono serveur et marque "pending_review" si 3 sorties ou questions ouvertes.
     */
    public function submit(Request $request, Quiz $quiz, GamificationService $gamification)
    {
        $this->authorizeQuizAccess($request->user(), $quiz);

        $data = $request->validate([
            'attempt_id' => 'nullable|integer|exists:quiz_attempts,id',
            'answers' => 'nullable|array',
            'answers.*' => 'nullable|integer|exists:answers,id',
            'open_answers' => 'nullable|array',
            'open_answers.*' => 'nullable|string|max:5000',
            'auto_submitted' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $quiz->load('questions.answers');

        $attempt = null;
        if (! empty($data['attempt_id'])) {
            $attempt = QuizAttempt::where('id', $data['attempt_id'])
                ->where('user_id', $user->id)
                ->where('quiz_id', $quiz->id)
                ->first();
        }

        if (! $attempt) {
            $attempt = QuizAttempt::create([
                'user_id' => $user->id,
                'quiz_id' => $quiz->id,
                'started_at' => now(),
                'review_status' => 'graded',
            ]);
        }

        // Vérification du chrono serveur (marge de tolérance réseau : 15 secondes)
        $isExpired = $attempt->expires_at && now()->greaterThan($attempt->expires_at->copy()->addSeconds(15));
        $autoSubmitted = (bool) ($data['auto_submitted'] ?? false) || $isExpired;
        $maxSwitches = max(1, (int) ($quiz->max_tab_switches ?: 3));
        $flaggedForStrikes = $quiz->is_exam && $attempt->tab_switch_count >= $maxSwitches;

        // Nettoyer d'éventuelles réponses existantes sur cette tentative
        $attempt->answers()->delete();

        $score = 0;
        $totalPoints = $quiz->questions->sum('points');
        $hasOpenQuestions = false;
        $mcqAnswers = $data['answers'] ?? [];
        $openAnswers = $data['open_answers'] ?? [];

        foreach ($quiz->questions as $question) {
            if ($question->type === 'open') {
                $hasOpenQuestions = true;
                $text = trim((string) ($openAnswers[$question->id] ?? ''));

                QuizAttemptAnswer::create([
                    'quiz_attempt_id' => $attempt->id,
                    'question_id' => $question->id,
                    'answer_id' => null,
                    'open_answer' => $text !== '' ? $text : null,
                    'is_correct' => false,
                    'points_awarded' => null,
                ]);
                continue;
            }

            $chosenAnswerId = $mcqAnswers[$question->id] ?? null;
            $chosenAnswer = $question->answers->firstWhere('id', $chosenAnswerId);
            $isCorrect = $chosenAnswer?->is_correct ?? false;
            $pts = $isCorrect ? (int) $question->points : 0;
            $score += $pts;

            QuizAttemptAnswer::create([
                'quiz_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'answer_id' => $chosenAnswerId,
                'is_correct' => $isCorrect,
                'points_awarded' => $pts,
            ]);
        }

        $percent = $totalPoints > 0 ? (int) round(($score / $totalPoints) * 100) : 0;
        $needsReview = $flaggedForStrikes || $hasOpenQuestions;
        $passed = $needsReview ? false : ($percent >= $quiz->passing_score);
        $reviewStatus = $needsReview ? 'pending_review' : 'graded';

        $attempt->update([
            'score' => $score,
            'total_points' => $totalPoints,
            'score_percent' => $percent,
            'passed' => $passed,
            'auto_submitted' => $autoSubmitted,
            'review_status' => $reviewStatus,
            'finished_at' => now(),
        ]);

        $label = $quiz->is_exam ? 'Examen' : 'Quiz';
        $gamification->logActivity(
            $user,
            'quiz_attempt',
            $needsReview
                ? "{$label} « {$quiz->title} » soumis (à vérifier)"
                : "{$label} « {$quiz->title} » : {$percent}%"
        );

        if (! $needsReview && $passed) {
            $gamification->awardPoints(
                $user,
                max(10, (int) round($percent / 2)),
                $quiz->module->course,
                'quiz_passed',
                $attempt->id
            );
        }

        $gamification->recalculateProgress($user, $quiz->module->course);

        return response()->json([
            'attempt' => $attempt->load('answers'),
            'score_percent' => $percent,
            'passed' => $passed,
            'review_status' => $reviewStatus,
            'has_open_questions' => $hasOpenQuestions,
            'flagged_for_strikes' => $flaggedForStrikes,
            'auto_submitted' => $autoSubmitted,
            'expired_on_server' => $isExpired,
            'tab_switch_count' => $attempt->tab_switch_count,
        ]);
    }

    private function authorizeQuizAccess($user, Quiz $quiz): void
    {
        $course = $quiz->module->course;
        if ($user?->isFormateur() && $course->formateur_id !== $user->id) {
            abort(403, 'Accès refusé : ce quiz appartient à un autre enseignant.');
        }

        if ($user?->isApprenant()) {
            $enrolled = \App\Models\Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->exists();
            if (! $enrolled && (empty($user->filiere) || empty($user->niveau) || $course->filiere !== $user->filiere || $course->niveau !== $user->niveau)) {
                abort(403, 'Accès refusé : ce quiz appartient à une autre classe.');
            }
        }
    }

    private function syncQuestions(Quiz $quiz, array $questions): void
    {
        foreach ($questions as $i => $q) {
            $type = $q['type'] ?? 'mcq';
            $question = $quiz->questions()->create([
                'question_text' => $q['question_text'],
                'type' => $type,
                'points' => $q['points'] ?? 1,
                'order' => $i,
            ]);

            if ($type === 'mcq' && ! empty($q['answers'])) {
                foreach ($q['answers'] as $a) {
                    $question->answers()->create([
                        'answer_text' => $a['answer_text'],
                        'is_correct' => (bool) $a['is_correct'],
                    ]);
                }
            }
        }
    }
}
