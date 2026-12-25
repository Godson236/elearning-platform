<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LessonCompletion;
use App\Models\PointTransaction;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Database\Seeder;

class ClassroomLayoutSeeder extends Seeder
{
    /**
     * - Place les 10 cours en L3 / Génie logiciel : 5 au S1 et 5 au S2 (1 cours par enseignant et par semestre).
     * - Ne crée aucun cours pour les autres classes et ne supprime aucune donnée.
     * - Reconstruit de manière idempotente les gains de points récupérables dans point_transactions
     *   (sans jamais modifier users.points).
     */
    public function run(): void
    {
        $semesterMap = [
            // Enseignant 1 : Formateur (ISI)
            'Introduction au Génie Informatique' => 'S1',
            'Architecture des Ordinateurs' => 'S2',
            // Enseignant 2 : Dr. Mamadou Diouf
            'Modélisation et Conception de Bases de Données' => 'S1',
            'Optimisation et requêtes SQL Avancées' => 'S2',
            // Enseignant 3 : Mme Awa Seck
            'Développement Web Moderne avec Vue.js' => 'S1',
            'Programmation Orientée Objet en PHP / Laravel' => 'S2',
            // Enseignant 4 : M. Abdoulaye Kane
            'Fondations des Réseaux Informatiques' => 'S1',
            'Routage et Commutation Réseaux' => 'S2',
            // Enseignant 5 : Dr. Ndeye Fatou Thiam
            'Introduction à la Cybersécurité' => 'S1',
            'Sécurisation des Réseaux et Infrastructures' => 'S2',
        ];

        foreach ($semesterMap as $title => $semestre) {
            Course::where('title', $title)->update([
                'filiere' => 'Génie logiciel',
                'niveau' => 'L3',
                'semestre' => $semestre,
            ]);
        }

        // Backfill idempotent des points récupérables (ne touche jamais users.points)
        $this->backfillRecoverablePoints();
    }

    private function backfillRecoverablePoints(): void
    {
        // 1) Leçons terminées : 5 XP par leçon liée au cours
        $completions = LessonCompletion::with('lesson.module')->get();
        foreach ($completions as $c) {
            $courseId = $c->lesson?->module?->course_id;
            if (! $courseId) {
                continue;
            }
            PointTransaction::firstOrCreate(
                [
                    'user_id' => $c->user_id,
                    'source' => 'lesson_completed',
                    'reference_id' => $c->lesson_id,
                ],
                [
                    'course_id' => $courseId,
                    'points' => 5,
                    'created_at' => $c->completed_at ?? now(),
                ]
            );
        }

        // 2) Quiz réussis et validés : max(10, round(score_percent / 2)) XP
        $attempts = QuizAttempt::with('quiz.module')
            ->where('passed', true)
            ->whereIn('review_status', ['graded', 'approved'])
            ->get();

        foreach ($attempts as $a) {
            $courseId = $a->quiz?->module?->course_id;
            if (! $courseId) {
                continue;
            }
            PointTransaction::firstOrCreate(
                [
                    'user_id' => $a->user_id,
                    'source' => 'quiz_passed',
                    'reference_id' => $a->id,
                ],
                [
                    'course_id' => $courseId,
                    'points' => max(10, (int) round($a->score_percent / 2)),
                    'created_at' => $a->finished_at ?? $a->created_at ?? now(),
                ]
            );
        }

        // 3) Cours terminés : points_reward du cours
        $completedEnrollments = Enrollment::with('course:id,points_reward')
            ->whereNotNull('completed_at')
            ->get();

        foreach ($completedEnrollments as $e) {
            $reward = (int) ($e->course?->points_reward ?? 0);
            if ($reward <= 0) {
                continue;
            }
            PointTransaction::firstOrCreate(
                [
                    'user_id' => $e->user_id,
                    'source' => 'course_completed',
                    'reference_id' => $e->course_id,
                ],
                [
                    'course_id' => $e->course_id,
                    'points' => $reward,
                    'created_at' => $e->completed_at ?? now(),
                ]
            );
        }
    }
}
