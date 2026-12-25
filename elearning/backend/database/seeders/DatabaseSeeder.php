<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BadgeSeeder::class,
            DemoDataSeeder::class,
            CredibleDemoUpdateSeeder::class,
            RichContentAndExamSeeder::class,
            MultiInstructorSeeder::class,
            ClassroomLayoutSeeder::class,
            L3ClassmatesSeeder::class,
        ]);
    }
}
