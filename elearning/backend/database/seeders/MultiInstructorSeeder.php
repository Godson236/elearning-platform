<?php

namespace Database\Seeders;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MultiInstructorSeeder extends Seeder
{
    /**
     * Crée les 4 nouveaux enseignants fictifs et réattribue les 10 cours existants
     * (2 cours par enseignant / 2 cours par filière) sans supprimer aucune donnée.
     */
    public function run(): void
    {
        // Enseignant 1 (compte existant conservé)
        $t1 = User::firstOrCreate(
            ['email' => 'formateur@elearning.local'],
            [
                'name' => 'Formateur (ISI)',
                'password' => Hash::make('password'),
                'role' => 'formateur',
                'status' => 'approved',
                'approved_at' => now(),
            ]
        );

        // Enseignants 2 à 5 (fictifs)
        $instructorsSpec = [
            [
                'email' => 'mamadou.diouf@groupeisi.com',
                'name' => 'Dr. Mamadou Diouf',
                'courses' => [
                    'Modélisation et Conception de Bases de Données',
                    'Optimisation et requêtes SQL Avancées',
                ],
            ],
            [
                'email' => 'awa.seck@groupeisi.com',
                'name' => 'Mme Awa Seck',
                'courses' => [
                    'Développement Web Moderne avec Vue.js',
                    'Programmation Orientée Objet en PHP / Laravel',
                ],
            ],
            [
                'email' => 'abdoulaye.kane@groupeisi.com',
                'name' => 'M. Abdoulaye Kane',
                'courses' => [
                    'Fondations des Réseaux Informatiques',
                    'Routage et Commutation Réseaux',
                ],
            ],
            [
                'email' => 'ndeye.thiam@groupeisi.com',
                'name' => 'Dr. Ndeye Fatou Thiam',
                'courses' => [
                    'Introduction à la Cybersécurité',
                    'Sécurisation des Réseaux et Infrastructures',
                ],
            ],
        ];

        // Cours attribués à l'Enseignant 1 (2 cours uniquement)
        $t1Courses = [
            'Introduction au Génie Informatique',
            'Architecture des Ordinateurs',
        ];

        foreach ($t1Courses as $title) {
            Course::where('title', $title)->update(['formateur_id' => $t1->id]);
        }

        // Créer les 4 nouveaux enseignants et réattribuer leurs 2 cours chacun
        foreach ($instructorsSpec as $spec) {
            $teacher = User::updateOrCreate(
                ['email' => $spec['email']],
                [
                    'name' => $spec['name'],
                    'password' => Hash::make('password'),
                    'role' => 'formateur',
                    'status' => 'approved',
                    'approved_at' => now(),
                ]
            );

            foreach ($spec['courses'] as $title) {
                Course::where('title', $title)->update(['formateur_id' => $teacher->id]);
            }
        }

        // Assurer que tous les utilisateurs ont au moins semestre = 'S1' par défaut s'il est null
        User::whereNull('semestre')->update(['semestre' => 'S1']);
    }
}
