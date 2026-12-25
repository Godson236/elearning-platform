<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\PointTransaction;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\GamificationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class L3ClassmatesSeeder extends Seeder
{
    /**
     * Ajoute 5 camarades de test (Apprenant 2, 3, 4, 5 et 6) dans la classe L3 / Génie logiciel
     * avec des points globaux et par matière variés pour tester les deux classements.
     * Ne supprime et ne modifie aucune donnée existante.
     */
    public function run(): void
    {
        $gamification = app(GamificationService::class);

        $courses = Course::where('filiere', 'Génie logiciel')
            ->where('niveau', 'L3')
            ->with('modules.quizzes')
            ->orderBy('semestre')
            ->orderBy('id')
            ->get();

        $classmates = [
            [
                'name' => 'Apprenant 2 (ISI)',
                'email' => 'apprenant2@elearning.local',
                'matricule' => 'ISI-2026-0202',
                'points' => 820,
                'streak' => 7,
                'course_scores' => [95, 90, 88, 92],
                'course_tx' => [120, 85, 60, 75],
            ],
            [
                'name' => 'Apprenant 3 (ISI)',
                'email' => 'apprenant3@elearning.local',
                'matricule' => 'ISI-2026-0203',
                'points' => 640,
                'streak' => 5,
                'course_scores' => [80, 75, 85],
                'course_tx' => [90, 110, 45],
            ],
            [
                'name' => 'Apprenant 4 (ISI)',
                'email' => 'apprenant4@elearning.local',
                'matricule' => 'ISI-2026-0204',
                'points' => 430,
                'streak' => 4,
                'course_scores' => [65, 70, 60],
                'course_tx' => [50, 70, 130],
            ],
            [
                'name' => 'Apprenant 5 (ISI)',
                'email' => 'apprenant5@elearning.local',
                'matricule' => 'ISI-2026-0205',
                'points' => 290,
                'streak' => 3,
                'course_scores' => [55, 62],
                'course_tx' => [40, 55],
            ],
            [
                'name' => 'Apprenant 6 (ISI)',
                'email' => 'apprenant6@elearning.local',
                'matricule' => 'ISI-2026-0206',
                'points' => 110,
                'streak' => 2,
                'course_scores' => [45, 88],
                'course_tx' => [150, 35], // #6 en classe, mais #1 dans le 1er cours !
            ],
        ];

        foreach ($classmates as $spec) {
            $student = User::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['name'],
                    'password' => Hash::make('password'),
                    'role' => 'apprenant',
                    'status' => 'approved',
                    'approved_at' => now(),
                    'matricule' => $spec['matricule'],
                    'filiere' => 'Génie logiciel',
                    'niveau' => 'L3',
                    'semestre' => 'S1',
                    'points' => $spec['points'],
                    'last_activity_at' => now(),
                ]
            );

            foreach ($spec['course_scores'] as $cIdx => $score) {
                $course = $courses[$cIdx] ?? null;
                if (! $course) {
                    continue;
                }

                Enrollment::firstOrCreate(
                    ['user_id' => $student->id, 'course_id' => $course->id],
                    [
                        'all_modules' => true,
                        'progress_percent' => $score >= 85 ? 100 : ($score >= 60 ? 60 : 35),
                        'completed_at' => $score >= 85 ? now() : null,
                        'last_activity_at' => now()->subHours($cIdx + 1),
                    ]
                );

                $quiz = $course->modules->first()?->quizzes->first();
                if ($quiz && ! QuizAttempt::where('user_id', $student->id)->where('quiz_id', $quiz->id)->exists()) {
                    QuizAttempt::create([
                        'user_id' => $student->id,
                        'quiz_id' => $quiz->id,
                        'score' => (int) round($score / 10),
                        'total_points' => 10,
                        'score_percent' => $score,
                        'passed' => $score >= $quiz->passing_score,
                        'review_status' => 'graded',
                        'finished_at' => now(),
                    ]);
                }

                $txPoints = $spec['course_tx'][$cIdx] ?? 30;
                PointTransaction::firstOrCreate(
                    [
                        'user_id' => $student->id,
                        'course_id' => $course->id,
                        'source' => 'seed_classmate',
                        'reference_id' => $course->id,
                    ],
                    [
                        'points' => $txPoints,
                        'created_at' => now()->subHours($cIdx + 1),
                    ]
                );
            }

            // Série d'activité
            for ($d = 0; $d < $spec['streak']; $d++) {
                $date = Carbon::today()->subDays($d);
                $exists = ActivityLog::where('user_id', $student->id)
                    ->whereDate('created_at', $date->toDateString())
                    ->exists();
                if (! $exists) {
                    ActivityLog::create([
                        'user_id' => $student->id,
                        'action' => $d === 0 ? 'login' : 'lesson_completed',
                        'description' => $d === 0 ? 'Connexion' : 'Progression cours',
                        'created_at' => $date->copy()->setTime(9, 30),
                    ]);
                }
            }

            $gamification->checkBadges($student->fresh());
        }
    }
}
