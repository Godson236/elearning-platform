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
    /** Création d'un quiz complet avec questions/réponses imbriquées (formateur). */
    public function store(Request $request, Module $module)
    {
        abort_unless($module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'passing_score' => 'nullable|integer|min:0|max:100',
            'time_limit_minutes' => 'nullable|integer|min:1',
            'questions' => 'required|array|min:1',
            'questions.*.question_text' => 'required|string',
            'questions.*.points' => 'nullable|integer|min:1',
            'questions.*.answers' => 'required|array|min:2',
            'questions.*.answers.*.answer_text' => 'required|string',
            'questions.*.answers.*.is_correct' => 'required|boolean',
        ]);

        $quiz = $module->quizzes()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'passing_score' => $data['passing_score'] ?? 50,
            'time_limit_minutes' => $data['time_limit_minutes'] ?? 15,
        ]);

        foreach ($data['questions'] as $i => $q) {
            $question = $quiz->questions()->create([
                'question_text' => $q['question_text'],
                'points' => $q['points'] ?? 1,
                'order' => $i,
            ]);

            foreach ($q['answers'] as $a) {
                $question->answers()->create($a);
            }
        }

        return response()->json($quiz->load('questions.answers'), 201);
    }

    /** Vue quiz côté apprenant : questions + réponses SANS révéler is_correct. */
    public function show(Request $request, Quiz $quiz)
    {
        $quiz->load(['questions' => function ($q) {
            $q->orderBy('order');
        }, 'questions.answers:id,question_id,answer_text', 'module:id,course_id']);

        return response()->json($quiz);
    }

    public function update(Request $request, Quiz $quiz)
    {
        abort_unless($quiz->module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'passing_score' => 'nullable|integer|min:0|max:100',
            'time_limit_minutes' => 'nullable|integer|min:1',
            'questions' => 'nullable|array',
            'questions.*.question_text' => 'required|string',
            'questions.*.points' => 'nullable|integer|min:1',
            'questions.*.answers' => 'required|array|min:2',
            'questions.*.answers.*.answer_text' => 'required|string',
            'questions.*.answers.*.is_correct' => 'required|boolean',
        ]);

        $quiz->update([
            'title' => $data['title'] ?? $quiz->title,
            'description' => $data['description'] ?? $quiz->description,
            'passing_score' => $data['passing_score'] ?? $quiz->passing_score,
            'time_limit_minutes' => $data['time_limit_minutes'] ?? $quiz->time_limit_minutes,
        ]);

        if (isset($data['questions'])) {
            $quiz->questions()->delete();

            foreach ($data['questions'] as $i => $q) {
                $question = $quiz->questions()->create([
                    'question_text' => $q['question_text'],
                    'points' => $q['points'] ?? 1,
                    'order' => $i,
                ]);

                foreach ($q['answers'] as $a) {
                    $question->answers()->create($a);
                }
            }
        }

        return response()->json($quiz->load('questions.answers'));
    }

    public function destroy(Request $request, Quiz $quiz)
    {
        abort_unless($quiz->module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $quiz->delete();

        return response()->json(['message' => 'Quiz supprimé.']);
    }

    /**
     * Soumission d'un quiz par l'apprenant : { answers: { question_id: answer_id, ... } }
     * Corrige automatiquement, calcule le score, attribue points/badges, journalise les difficultés.
     */
    public function submit(Request $request, Quiz $quiz, GamificationService $gamification)
    {
        $data = $request->validate([
            'answers' => 'required|array',
            'answers.*' => 'nullable|integer|exists:answers,id',
        ]);

        $user = $request->user();
        $quiz->load('questions.answers');

        $attempt = QuizAttempt::create([
            'user_id' => $user->id,
            'quiz_id' => $quiz->id,
            'started_at' => now(),
        ]);

        $score = 0;
        $totalPoints = $quiz->questions->sum('points');

        foreach ($quiz->questions as $question) {
            $chosenAnswerId = $data['answers'][$question->id] ?? null;
            $chosenAnswer = $question->answers->firstWhere('id', $chosenAnswerId);
            $isCorrect = $chosenAnswer?->is_correct ?? false;

            if ($isCorrect) {
                $score += $question->points;
            }

            QuizAttemptAnswer::create([
                'quiz_attempt_id' => $attempt->id,
                'question_id' => $question->id,
                'answer_id' => $chosenAnswerId,
                'is_correct' => $isCorrect,
            ]);
        }

        $percent = $totalPoints > 0 ? (int) round(($score / $totalPoints) * 100) : 0;
        $passed = $percent >= $quiz->passing_score;

        $attempt->update([
            'score' => $score,
            'total_points' => $totalPoints,
            'score_percent' => $percent,
            'passed' => $passed,
            'finished_at' => now(),
        ]);

        $gamification->logActivity($user, 'quiz_attempt', "Quiz « {$quiz->title} » : {$percent}%");

        if ($passed) {
            $gamification->awardPoints($user, max(10, (int) round($percent / 2)));
        }

        // Recalcule la progression du cours parent (le quiz peut compter comme "leçon" de synthèse)
        $gamification->recalculateProgress($user, $quiz->module->course);

        return response()->json([
            'attempt' => $attempt->load('answers'),
            'score_percent' => $percent,
            'passed' => $passed,
        ]);
    }
}
