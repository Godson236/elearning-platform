<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\QuizAttempt;
use App\Models\QuizAttemptAnswer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        // 0. Désactiver les contraintes de clés étrangères et vider les tables
        Schema::disableForeignKeyConstraints();
        User::truncate();
        Course::truncate();
        \App\Models\Module::truncate();
        \App\Models\Lesson::truncate();
        \App\Models\Quiz::truncate();
        \App\Models\Question::truncate();
        \App\Models\Answer::truncate();
        Enrollment::truncate();
        QuizAttempt::truncate();
        \App\Models\LessonCompletion::truncate();
        \App\Models\PedagogicalIntervention::truncate();
        \App\Models\AcademicEvent::truncate();
        Schema::enableForeignKeyConstraints();

        // 1. Création des 3 comptes de test professionnels
        $admin = User::create([
            'email' => 'admin@elearning.local',
            'name' => 'Administrateur (ISI)',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        $formateur = User::create([
            'email' => 'formateur@elearning.local',
            'name' => 'Formateur (ISI)',
            'password' => Hash::make('password'),
            'role' => 'formateur',
        ]);

        $apprenant = User::create([
            'email' => 'apprenant@elearning.local',
            'name' => 'Apprenant (ISI)',
            'password' => Hash::make('password'),
            'role' => 'apprenant',
            'matricule' => 'ISI-2026-0001',
            'filiere' => 'Génie logiciel',
            'niveau' => 'L3',
            'points' => 150,
            'last_activity_at' => now(),
        ]);

        // 2. Création des cours (exactement 2 par catégorie)
        $categories = [
            'Génie Informatique' => [
                ['Introduction au Génie Informatique', 'Découvrez les bases théoriques et pratiques du génie informatique.', 'debutant'],
                ['Architecture des Ordinateurs', 'Comprendre le fonctionnement physique et logique des processeurs et mémoires.', 'intermediaire']
            ],
            'Bases de Données' => [
                ['Modélisation et Conception de Bases de Données', 'Apprenez à concevoir des modèles relationnels robustes avec UML et MERISE.', 'debutant'],
                ['Optimisation et requêtes SQL Avancées', 'Maîtriser les index, les triggers, et l\'optimisation des requêtes complexes.', 'avance']
            ],
            'Développement' => [
                ['Développement Web Moderne avec Vue.js', 'Apprenez à concevoir des interfaces réactives de type Single Page Application.', 'intermediaire'],
                ['Programmation Orientée Objet en PHP / Laravel', 'Développement back-end structuré et sécurisé avec le framework Laravel 11.', 'intermediaire']
            ],
            'Réseaux' => [
                ['Fondations des Réseaux Informatiques', 'Comprendre les modèles OSI et TCP/IP, l\'adressage IP et le sous-réseautage.', 'debutant'],
                ['Routage et Commutation Réseaux', 'Configuration de routeurs et commutateurs, protocoles RIP, OSPF et VLAN.', 'intermediaire']
            ],
            'Sécurité' => [
                ['Introduction à la Cybersécurité', 'Découvrez les fondamentaux de la sécurité des systèmes d\'information.', 'debutant'],
                ['Sécurisation des Réseaux et Infrastructures', 'Mettre en place des pare-feu, réseaux VPN et architectures réseau sécurisées.', 'avance']
            ]
        ];

        $allCourses = [];

        foreach ($categories as $cat => $coursesList) {
            foreach ($coursesList as $index => $cData) {
                $course = Course::create([
                    'formateur_id' => $formateur->id,
                    'title' => $cData[0],
                    'description' => $cData[1],
                    'category' => $cat,
                    'level' => $cData[2],
                    'published' => true,
                    'points_reward' => 100,
                    'filiere' => 'Génie logiciel',
                    'niveau' => 'L3',
                    'semestre' => 'S1'
                ]);

                // Ajouter 1 module, 1 leçon et 1 quiz pour pouvoir faire des tests et générer des scores
                $module = \App\Models\Module::create([
                    'course_id' => $course->id,
                    'title' => 'Module 1 : Introduction et Fondements',
                    'order' => 1
                ]);

                $lesson = \App\Models\Lesson::create([
                    'module_id' => $module->id,
                    'title' => 'Leçon 1.1 : Les concepts de base',
                    'content' => 'Le contenu professionnel de la leçon d\'introduction. Sujet fondamental et détaillé.',
                    'duration_minutes' => 45,
                    'order' => 1
                ]);

                $quiz = \App\Models\Quiz::create([
                    'module_id' => $module->id,
                    'title' => 'Quiz d\'évaluation ' . $course->title,
                    'description' => 'Quiz rapide pour valider vos connaissances sur ce cours.',
                    'passing_score' => 50,
                    'time_limit_minutes' => 10
                ]);

                $q1 = \App\Models\Question::create([
                    'quiz_id' => $quiz->id,
                    'question_text' => 'Est-ce une question professionnelle fondamentale ?',
                    'points' => 5,
                    'order' => 1
                ]);

                \App\Models\Answer::create(['question_id' => $q1->id, 'answer_text' => 'Oui (Réponse correcte)', 'is_correct' => true]);
                \App\Models\Answer::create(['question_id' => $q1->id, 'answer_text' => 'Non', 'is_correct' => false]);

                $q2 = \App\Models\Question::create([
                    'quiz_id' => $quiz->id,
                    'question_text' => 'La sécurité et la structure sont-elles indispensables dans ce domaine ?',
                    'points' => 5,
                    'order' => 2
                ]);

                \App\Models\Answer::create(['question_id' => $q2->id, 'answer_text' => 'Oui (Réponse correcte)', 'is_correct' => true]);
                \App\Models\Answer::create(['question_id' => $q2->id, 'answer_text' => 'Non', 'is_correct' => false]);

                $allCourses[$cData[0]] = [
                    'course' => $course,
                    'lesson' => $lesson,
                    'quiz' => $quiz,
                    'questions' => [$q1, $q2]
                ];
            }
        }

        // 3. Pré-inscriptions et simulations de scores pour l'étudiant "apprenant"

        // A. Programmation Orientée Objet en PHP / Laravel -> Cours 100% Terminé avec Succès (Génère le Certificat)
        $cLaravelData = $allCourses['Programmation Orientée Objet en PHP / Laravel'];
        $enrollment1 = Enrollment::create([
            'user_id' => $apprenant->id,
            'course_id' => $cLaravelData['course']->id,
            'progress_percent' => 100,
            'completed_at' => now()
        ]);

        // Compléter la leçon
        \App\Models\LessonCompletion::create([
            'user_id' => $apprenant->id,
            'lesson_id' => $cLaravelData['lesson']->id,
            'completed_at' => now()
        ]);

        // Réussir le quiz (10/10 points = 100% de réussite)
        $attempt1 = QuizAttempt::create([
            'user_id' => $apprenant->id,
            'quiz_id' => $cLaravelData['quiz']->id,
            'score' => 10,
            'total_points' => 10,
            'score_percent' => 100,
            'passed' => true,
            'finished_at' => now()
        ]);

        // B. Modélisation et Conception de Bases de Données -> En cours, mais EN DIFFICULTÉ (Score aux quiz < 50%)
        $cBddData = $allCourses['Modélisation et Conception de Bases de Données'];
        $enrollment2 = Enrollment::create([
            'user_id' => $apprenant->id,
            'course_id' => $cBddData['course']->id,
            'progress_percent' => 30,
        ]);

        // Échouer le quiz (1 question sur 2 correcte = 40% de réussite, passing score requis = 50%)
        $attempt2 = QuizAttempt::create([
            'user_id' => $apprenant->id,
            'quiz_id' => $cBddData['quiz']->id,
            'score' => 4,
            'total_points' => 10,
            'score_percent' => 40,
            'passed' => false,
            'finished_at' => now()
        ]);

        // Associer des réponses de démo aux tentatives
        $q1BddAnswers = $cBddData['questions'][0]->answers;
        QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt2->id,
            'question_id' => $cBddData['questions'][0]->id,
            'answer_id' => $q1BddAnswers->where('is_correct', true)->first()->id, // correct
            'is_correct' => true
        ]);

        $q2BddAnswers = $cBddData['questions'][1]->answers;
        QuizAttemptAnswer::create([
            'quiz_attempt_id' => $attempt2->id,
            'question_id' => $cBddData['questions'][1]->id,
            'answer_id' => $q2BddAnswers->where('is_correct', false)->first()->id, // incorrect
            'is_correct' => false
        ]);
    }
}
