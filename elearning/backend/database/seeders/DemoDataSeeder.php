<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::firstOrCreate(
            ['email' => 'admin@elearning.local'],
            ['name' => 'Administrateur', 'password' => Hash::make('password'), 'role' => 'admin']
        );

        $formateur = User::firstOrCreate(
            ['email' => 'formateur@elearning.local'],
            ['name' => 'Aminata Diop', 'password' => Hash::make('password'), 'role' => 'formateur']
        );

        $apprenant = User::firstOrCreate(
            ['email' => 'apprenant@elearning.local'],
            ['name' => 'Moussa Fall', 'password' => Hash::make('password'), 'role' => 'apprenant', 'points' => 15]
        );

        $course = Course::firstOrCreate(
            ['title' => 'Introduction à la Comptabilité Générale'],
            [
                'formateur_id' => $formateur->id,
                'slug' => 'introduction-comptabilite-generale',
                'description' => "Ce cours couvre les principes fondamentaux de la comptabilité générale : le bilan, le compte de résultat, la partie double et les écritures courantes.",
                'category' => 'Finance & Comptabilité',
                'level' => 'debutant',
                'published' => true,
                'points_reward' => 50,
            ]
        );

        $module = $course->modules()->firstOrCreate(['title' => 'Module 1 : Les fondamentaux', 'order' => 1]);

        $lesson1 = $module->lessons()->firstOrCreate([
            'title' => 'Qu\'est-ce que la comptabilité ?',
        ], [
            'content' => "La comptabilité est un système d'enregistrement, de classement et d'analyse des opérations financières d'une organisation...",
            'duration_minutes' => 15,
            'order' => 1,
        ]);

        $module->lessons()->firstOrCreate([
            'title' => 'Le principe de la partie double',
        ], [
            'content' => "Chaque opération comptable affecte au moins deux comptes : un débit et un crédit de montants égaux...",
            'duration_minutes' => 20,
            'order' => 2,
        ]);

        $quiz = $module->quizzes()->firstOrCreate(['title' => 'Quiz : Les fondamentaux'], [
            'description' => 'Vérifiez vos connaissances sur les bases de la comptabilité.',
            'passing_score' => 60,
            'time_limit_minutes' => 10,
        ]);

        if ($quiz->questions()->count() === 0) {
            $q1 = $quiz->questions()->create(['question_text' => 'La comptabilité en partie double enregistre chaque opération sur :', 'points' => 1, 'order' => 1]);
            $q1->answers()->createMany([
                ['answer_text' => 'Un seul compte', 'is_correct' => false],
                ['answer_text' => 'Deux comptes minimum (débit/crédit)', 'is_correct' => true],
                ['answer_text' => 'Trois comptes obligatoirement', 'is_correct' => false],
            ]);

            $q2 = $quiz->questions()->create(['question_text' => 'Le bilan comptable présente :', 'points' => 1, 'order' => 2]);
            $q2->answers()->createMany([
                ['answer_text' => 'Les actifs et les passifs à une date donnée', 'is_correct' => true],
                ['answer_text' => 'Uniquement les charges de l\'année', 'is_correct' => false],
                ['answer_text' => 'Le chiffre d\'affaires mensuel', 'is_correct' => false],
            ]);
        }

        Enrollment::firstOrCreate(['user_id' => $apprenant->id, 'course_id' => $course->id], ['progress_percent' => 0]);

        $this->command?->info('Comptes de démonstration créés :');
        $this->command?->info('  Admin      : admin@elearning.local / password');
        $this->command?->info('  Formateur  : formateur@elearning.local / password');
        $this->command?->info('  Apprenant  : apprenant@elearning.local / password');
    }
}
