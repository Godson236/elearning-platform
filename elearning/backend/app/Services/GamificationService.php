<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Badge;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Str;

class GamificationService
{
    /** Enregistre une action dans le journal d'activité et met à jour la dernière activité. */
    public function logActivity(User $user, string $action, ?string $description = null): void
    {
        ActivityLog::create([
            'user_id' => $user->id,
            'action' => $action,
            'description' => $description,
            'created_at' => now(),
        ]);

        $user->forceFill(['last_activity_at' => now()])->save();
    }

    /** Ajoute des points à l'utilisateur puis vérifie l'obtention de nouveaux badges. */
    public function awardPoints(User $user, int $points): void
    {
        $user->increment('points', $points);
        $this->checkBadges($user->fresh());
    }

    /** Vérifie tous les badges "points" / "quiz_score" / "course_completion" éligibles. */
    public function checkBadges(User $user): array
    {
        $newlyEarned = [];

        $badges = Badge::whereNotIn('id', $user->badges()->pluck('badges.id'))->get();

        foreach ($badges as $badge) {
            $eligible = match ($badge->criteria_type) {
                'points' => $user->points >= $badge->criteria_value,
                'course_completion' => $user->enrollments()->whereNotNull('completed_at')->count() >= $badge->criteria_value,
                'quiz_score' => $user->quizAttempts()->where('score_percent', '>=', $badge->criteria_value)->exists(),
                'streak' => false, // extensible plus tard (série de connexions)
                default => false,
            };

            if ($eligible) {
                $user->badges()->syncWithoutDetaching([$badge->id => ['earned_at' => now()]]);
                $newlyEarned[] = $badge;
            }
        }

        return $newlyEarned;
    }

    /** Recalcule la progression (%) d'un apprenant sur un cours à partir des leçons terminées. */
    public function recalculateProgress(User $user, Course $course): Enrollment
    {
        $enrollment = Enrollment::firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            ['progress_percent' => 0]
        );

        $lessonIds = Lesson::whereIn('module_id', $course->modules()->pluck('id'))->pluck('id');
        $total = $lessonIds->count();

        if ($total === 0) {
            return $enrollment;
        }

        $done = \App\Models\LessonCompletion::where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->count();

        $percent = (int) round(($done / $total) * 100);

        $enrollment->progress_percent = $percent;
        $enrollment->last_activity_at = now();

        if ($percent >= 100 && ! $enrollment->completed_at) {
            $enrollment->completed_at = now();
            $this->awardPoints($user, $course->points_reward);
            $this->issueCertificate($user, $course);
        }

        $enrollment->save();

        return $enrollment;
    }

    /** Génère (si besoin) le certificat officiel pour un cours terminé. */
    public function issueCertificate(User $user, Course $course): Certificate
    {
        return Certificate::firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            [
                'certificate_number' => 'CERT-'.strtoupper(Str::random(4)).'-'.$course->id.'-'.$user->id,
                'issued_at' => now(),
            ]
        );
    }
}
