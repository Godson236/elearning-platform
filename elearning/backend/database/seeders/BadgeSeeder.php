<?php

namespace Database\Seeders;

use App\Models\Badge;
use Illuminate\Database\Seeder;

class BadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = [
            ['name' => 'Premier pas', 'description' => 'Atteindre 10 points', 'icon' => '🌱', 'criteria_type' => 'points', 'criteria_value' => 10],
            ['name' => 'Apprenant assidu', 'description' => 'Atteindre 100 points', 'icon' => '📚', 'criteria_type' => 'points', 'criteria_value' => 100],
            ['name' => 'Expert en herbe', 'description' => 'Atteindre 500 points', 'icon' => '⭐', 'criteria_type' => 'points', 'criteria_value' => 500],
            ['name' => 'Champion des quiz', 'description' => 'Obtenir 90% ou plus à un quiz', 'icon' => '🏆', 'criteria_type' => 'quiz_score', 'criteria_value' => 90],
            ['name' => 'Régulier', 'description' => 'Rester actif 5 jours d\'affilée', 'icon' => '🔥', 'criteria_type' => 'streak', 'criteria_value' => 5],
            ['name' => 'Premier cours terminé', 'description' => 'Terminer un cours complet', 'icon' => '🎓', 'criteria_type' => 'course_completion', 'criteria_value' => 1],
            ['name' => 'Polyvalent', 'description' => 'Terminer 3 cours', 'icon' => '🧠', 'criteria_type' => 'course_completion', 'criteria_value' => 3],
        ];

        foreach ($badges as $b) {
            Badge::firstOrCreate(['name' => $b['name']], $b);
        }
    }
}
