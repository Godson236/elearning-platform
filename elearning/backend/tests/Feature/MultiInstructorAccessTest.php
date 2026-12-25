<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MultiInstructorAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructor_cannot_access_or_modify_another_instructors_course_resources(): void
    {
        $teacher1 = User::factory()->create(['role' => 'formateur', 'status' => 'approved']);
        $teacher2 = User::factory()->create(['role' => 'formateur', 'status' => 'approved']);
        $student = User::factory()->create(['role' => 'apprenant', 'status' => 'approved']);

        $course2 = Course::create([
            'formateur_id' => $teacher2->id,
            'title' => 'Cours Enseignant 2',
            'category' => 'Bases de Données',
            'published' => true,
        ]);
        $module2 = Module::create(['course_id' => $course2->id, 'title' => 'Chapitre 1', 'order' => 1]);
        $lesson2 = Lesson::create(['module_id' => $module2->id, 'title' => 'Leçon 1', 'content' => 'Contenu', 'order' => 1]);
        $quiz2 = Quiz::withoutEvents(fn () => Quiz::create([
            'module_id' => $module2->id,
            'title' => 'Quiz 1',
            'passing_score' => 50,
            'time_limit_minutes' => 10,
        ]));
        Enrollment::create(['user_id' => $student->id, 'course_id' => $course2->id, 'all_modules' => true]);

        Sanctum::actingAs($teacher1);

        $this->getJson("/api/courses/{$course2->id}")->assertStatus(403);
        $this->putJson("/api/courses/{$course2->id}", ['title' => 'Piraté'])->assertStatus(403);
        $this->deleteJson("/api/courses/{$course2->id}")->assertStatus(403);
        $this->getJson("/api/lessons/{$lesson2->id}")->assertStatus(403);
        $this->getJson("/api/quizzes/{$quiz2->id}")->assertStatus(403);
        $this->postJson('/api/instructor/interventions', [
            'student_id' => $student->id,
            'course_id' => $course2->id,
            'type' => 'message',
            'content' => 'Test',
        ])->assertStatus(403);
    }

    public function test_third_course_for_instructor_respects_config_policy(): void
    {
        $teacher = User::factory()->create(['role' => 'formateur', 'status' => 'approved']);
        Course::create(['formateur_id' => $teacher->id, 'title' => 'Cours 1', 'category' => 'Réseaux', 'published' => true]);
        Course::create(['formateur_id' => $teacher->id, 'title' => 'Cours 2', 'category' => 'Réseaux', 'published' => true]);

        Sanctum::actingAs($teacher);

        // Par défaut (warn mode) : retourne 201 avec un avertissement clair
        config(['elearning.max_courses_per_instructor' => 2, 'elearning.enforce_hard_course_limit' => false]);
        $res = $this->postJson('/api/courses', ['title' => 'Cours 3', 'category' => 'Réseaux']);
        $res->assertStatus(201);
        $this->assertNotEmpty($res->json('warnings'));

        // En mode strict (hard limit activé dans config) : refuse en 422
        config(['elearning.enforce_hard_course_limit' => true]);
        $this->postJson('/api/courses', ['title' => 'Cours 4', 'category' => 'Réseaux'])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['limit']]);
    }

    public function test_student_enrolled_in_10_courses_gets_per_course_metrics(): void
    {
        $student = User::factory()->create(['role' => 'apprenant', 'status' => 'approved', 'points' => 300]);

        for ($i = 1; $i <= 10; $i++) {
            $teacher = User::factory()->create(['role' => 'formateur', 'status' => 'approved']);
            $course = Course::create([
                'formateur_id' => $teacher->id,
                'title' => "Cours {$i}",
                'category' => 'Génie Informatique',
                'published' => true,
            ]);
            $module = Module::create(['course_id' => $course->id, 'title' => "Chapitre 1", 'order' => 1]);
            $quiz = Quiz::withoutEvents(fn () => Quiz::create([
                'module_id' => $module->id,
                'title' => "Quiz {$i}",
                'passing_score' => 50,
                'time_limit_minutes' => 10,
            ]));

            Enrollment::create([
                'user_id' => $student->id,
                'course_id' => $course->id,
                'all_modules' => true,
                'progress_percent' => $i * 10,
                'completed_at' => $i === 10 ? now() : null,
                'last_activity_at' => now()->subDays(10 - $i),
            ]);

            QuizAttempt::create([
                'user_id' => $student->id,
                'quiz_id' => $quiz->id,
                'score' => $i === 1 ? 3 : 9,
                'total_points' => 10,
                'score_percent' => $i === 1 ? 30 : 90,
                'passed' => $i !== 1,
                'review_status' => 'graded',
                'finished_at' => now(),
            ]);
        }

        Sanctum::actingAs($student);

        $response = $this->getJson('/api/my-courses')->assertStatus(200);
        $items = $response->json();

        $this->assertCount(10, $items);

        $c1 = collect($items)->firstWhere('course.title', 'Cours 1');
        $c2 = collect($items)->firstWhere('course.title', 'Cours 2');
        $this->assertEquals(30, $c1['course_average_score']);
        $this->assertEquals('eleve', $c1['risk_level']);
        $this->assertEquals(90, $c2['course_average_score']);
    }
}
