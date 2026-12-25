<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Badge;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\PointTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

class GamificationService
{
    /** Définition des paliers de niveau XP. */
    public const LEVELS = [
        ['name' => 'Débutant', 'icon' => '🌱', 'min_xp' => 0, 'max_xp' => 200],
        ['name' => 'Intermédiaire', 'icon' => '🚀', 'min_xp' => 200, 'max_xp' => 500],
        ['name' => 'Expert', 'icon' => '👑', 'min_xp' => 500, 'max_xp' => null],
    ];

    /** Calcule le niveau actuel, l'XP restant et le pourcentage vers le niveau suivant. */
    public function computeLevel(int $points): array
    {
        $levels = self::LEVELS;
        $current = $levels[0];
        $next = $levels[1];

        for ($i = 0; $i < count($levels); $i++) {
            if ($points >= $levels[$i]['min_xp']) {
                $current = $levels[$i];
                $next = $levels[$i + 1] ?? null;
            }
        }

        if (! $next) {
            return [
                'name' => $current['name'],
                'icon' => $current['icon'],
                'current_xp' => $points,
                'min_xp' => $current['min_xp'],
                'next_level_name' => null,
                'next_level_xp' => null,
                'xp_remaining' => 0,
                'progress_percent' => 100,
                'is_max' => true,
            ];
        }

        $span = max(1, $next['min_xp'] - $current['min_xp']);
        $earnedInLevel = max(0, $points - $current['min_xp']);
        $percent = (int) min(100, round(($earnedInLevel / $span) * 100));

        return [
            'name' => $current['name'],
            'icon' => $current['icon'],
            'current_xp' => $points,
            'min_xp' => $current['min_xp'],
            'next_level_name' => $next['name'],
            'next_level_xp' => $next['min_xp'],
            'xp_remaining' => max(0, $next['min_xp'] - $points),
            'progress_percent' => $percent,
            'is_max' => false,
        ];
    }

    /** Calcule la série de jours actifs consécutifs (streak) à partir du journal d'activité. */
    public function computeStreak(User $user): int
    {
        $dates = ActivityLog::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->pluck('created_at')
            ->map(fn ($dt) => Carbon::parse($dt)->toDateString())
            ->unique()
            ->values();

        if ($dates->isEmpty()) {
            return 0;
        }

        $today = Carbon::today()->toDateString();
        $yesterday = Carbon::yesterday()->toDateString();

        // La série reste active si l'utilisateur a eu une activité aujourd'hui ou hier
        if ($dates[0] !== $today && $dates[0] !== $yesterday) {
            return 0;
        }

        $streak = 1;
        $expected = Carbon::parse($dates[0])->subDay()->toDateString();

        for ($i = 1; $i < $dates->count(); $i++) {
            if ($dates[$i] === $expected) {
                $streak++;
                $expected = Carbon::parse($expected)->subDay()->toDateString();
            } else {
                break;
            }
        }

        return $streak;
    }

    /** Calcule la progression pour chaque badge (utile pour /badges et le dashboard). */
    public function computeAllBadgeProgress(User $user): array
    {
        $earnedIds = $user->badges()->pluck('badges.id')->all();
        $completedCourses = $user->enrollments()->whereNotNull('completed_at')->count();
        $bestQuizScore = (int) round($user->quizAttempts()->max('score_percent') ?? 0);
        $streak = $this->computeStreak($user);

        return Badge::orderBy('criteria_value')->get()->map(function ($badge) use ($user, $earnedIds, $completedCourses, $bestQuizScore, $streak) {
            [$current, $unit] = match ($badge->criteria_type) {
                'points' => [(int) $user->points, 'XP'],
                'course_completion' => [$completedCourses, 'cours'],
                'quiz_score' => [$bestQuizScore, '%'],
                'streak' => [$streak, 'jours'],
                default => [0, ''],
            };

            $target = max(1, (int) $badge->criteria_value);
            $earned = in_array($badge->id, $earnedIds, true);
            $percent = $earned ? 100 : (int) min(100, round(($current / $target) * 100));

            return [
                'id' => $badge->id,
                'name' => $badge->name,
                'description' => $badge->description,
                'icon' => $badge->icon,
                'criteria_type' => $badge->criteria_type,
                'criteria_value' => (int) $badge->criteria_value,
                'current' => min($current, $earned ? $target : $current),
                'target' => $target,
                'unit' => $unit,
                'progress_percent' => $percent,
                'earned' => $earned,
            ];
        })->values()->all();
    }

    /** Retourne le prochain badge à débloquer (priorité aux badges de points, sinon le plus proche). */
    public function computeNextBadgeProgress(User $user): ?array
    {
        $all = $this->computeAllBadgeProgress($user);
        $locked = array_values(array_filter($all, fn ($b) => ! $b['earned']));

        if (empty($locked)) {
            return null;
        }

        // Priorité au prochain badge XP ("Expert en herbe : 310 / 500")
        $lockedPoints = array_values(array_filter($locked, fn ($b) => $b['criteria_type'] === 'points'));
        if (! empty($lockedPoints)) {
            usort($lockedPoints, fn ($a, $b) => $a['criteria_value'] <=> $b['criteria_value']);
            return $lockedPoints[0];
        }

        // Sinon le badge le plus proche d'être débloqué
        usort($locked, fn ($a, $b) => $b['progress_percent'] <=> $a['progress_percent']);
        return $locked[0];
    }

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

    /** Formate l'intitulé lisible d'une classe (ex : "Licence 3, Génie logiciel"). */
    public function formatClassLabel(?string $niveau, ?string $filiere): ?string
    {
        if (empty($niveau) || empty($filiere)) {
            return null;
        }

        $niveauLabels = [
            'L1' => 'Licence 1',
            'L2' => 'Licence 2',
            'L3' => 'Licence 3',
            'M1' => 'Master 1',
            'M2' => 'Master 2',
        ];

        $niv = $niveauLabels[$niveau] ?? $niveau;

        return "{$niv}, {$filiere}";
    }

    /** Projection publique stricte d'un camarade (aucun email, note, risque ni alerte). */
    public function publicStudentPayload(User $student, int $points, int $rank): array
    {
        $level = $this->computeLevel((int) $student->points);

        return [
            'id' => $student->id,
            'name' => $student->name,
            'avatar' => $student->avatar,
            'level' => $level['name'],
            'level_icon' => $level['icon'],
            'badges' => $student->badges->map(fn ($b) => [
                'id' => $b->id,
                'name' => $b->name,
                'icon' => $b->icon,
            ])->values()->all(),
            'points' => $points,
            'rank' => $rank,
        ];
    }

    /**
     * Calcule le classement d'une matière à partir des points gagnés DANS ce cours (point_transactions).
     * Exclut strictement tout apprenant d'une autre classe si le cours a une filière et un niveau.
     */
    public function buildCourseRanking(Course $course): array
    {
        $enrolledIds = Enrollment::where('course_id', $course->id)->pluck('user_id');

        $studentsQuery = User::with('badges:id,name,icon')
            ->whereIn('id', $enrolledIds)
            ->where('role', 'apprenant')
            ->where('status', 'approved');

        if (! empty($course->filiere) && ! empty($course->niveau)) {
            $studentsQuery->where('filiere', $course->filiere)
                ->where('niveau', $course->niveau);
        }

        $students = $studentsQuery->get();

        $pointsByUser = PointTransaction::where('course_id', $course->id)
            ->selectRaw('user_id, SUM(points) as total_points')
            ->groupBy('user_id')
            ->pluck('total_points', 'user_id');

        $sorted = $students->map(function (User $s) use ($pointsByUser) {
            return [
                'student' => $s,
                'course_points' => (int) ($pointsByUser[$s->id] ?? 0),
            ];
        })->sortBy([
            ['course_points', 'desc'],
            fn ($a, $b) => strcmp($a['student']->name, $b['student']->name),
        ])->values();

        $ranking = [];
        foreach ($sorted as $idx => $entry) {
            $ranking[] = $this->publicStudentPayload($entry['student'], $entry['course_points'], $idx + 1);
        }

        return $ranking;
    }

    /**
     * Ajoute des points à l'utilisateur (total global de la classe) ET enregistre la transaction
     * liée au cours pour le classement par matière.
     */
    public function awardPoints(
        User $user,
        int $points,
        ?Course $course = null,
        string $source = 'bonus',
        ?int $referenceId = null
    ): void {
        if ($points <= 0) {
            return;
        }

        $user->increment('points', $points);

        PointTransaction::create([
            'user_id' => $user->id,
            'course_id' => $course?->id,
            'points' => $points,
            'source' => $source,
            'reference_id' => $referenceId,
            'created_at' => now(),
        ]);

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
                'streak' => $this->computeStreak($user) >= $badge->criteria_value,
                default => false,
            };

            if ($eligible) {
                $user->badges()->syncWithoutDetaching([$badge->id => ['earned_at' => now()]]);
                $newlyEarned[] = $badge;
            }
        }

        return $newlyEarned;
    }

    /** Calcule le pourcentage de complétion sur TOUT le cours (règle RG6 du certificat). */
    public function computeFullCourseProgress(User $user, Course $course): int
    {
        $allLessonIds = Lesson::whereIn('module_id', $course->modules()->pluck('id'))->pluck('id');
        $total = $allLessonIds->count();
        if ($total === 0) {
            return 0;
        }

        $done = \App\Models\LessonCompletion::where('user_id', $user->id)
            ->whereIn('lesson_id', $allLessonIds)
            ->count();

        return (int) round(($done / $total) * 100);
    }

    /**
     * Recalcule la progression (%) d'un apprenant sur les chapitres choisis.
     * Règle RG6 : le certificat officiel et la complétion totale du cours exigent
     * impérativement 100 % de TOUS les chapitres (modules) du cours.
     */
    public function recalculateProgress(User $user, Course $course): Enrollment
    {
        $enrollment = Enrollment::firstOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            ['progress_percent' => 0, 'all_modules' => true]
        );

        $allModuleIds = $course->modules()->pluck('id');
        $selectedModuleIds = $enrollment->all_modules
            ? $allModuleIds
            : $enrollment->selectedModules()->pluck('modules.id');

        // Sécurité : si aucun chapitre sélectionné, retomber sur tous les chapitres
        if ($selectedModuleIds->isEmpty()) {
            $selectedModuleIds = $allModuleIds;
        }

        $selectedLessonIds = Lesson::whereIn('module_id', $selectedModuleIds)->pluck('id');
        $selectedTotal = $selectedLessonIds->count();

        if ($selectedTotal > 0) {
            $selectedDone = \App\Models\LessonCompletion::where('user_id', $user->id)
                ->whereIn('lesson_id', $selectedLessonIds)
                ->count();
            $enrollment->progress_percent = (int) round(($selectedDone / $selectedTotal) * 100);
        } else {
            $enrollment->progress_percent = 0;
        }

        $enrollment->last_activity_at = now();

        // Règle RG6 : le certificat exige 100 % de TOUS les chapitres du cours complet
        $fullCoursePercent = $this->computeFullCourseProgress($user, $course);
        $enrolledFullCourse = $enrollment->all_modules || $selectedModuleIds->count() >= $allModuleIds->count();

        if ($enrolledFullCourse && $fullCoursePercent >= 100 && ! $enrollment->completed_at) {
            $enrollment->completed_at = now();
            $this->awardPoints($user, (int) $course->points_reward, $course, 'course_completed', $course->id);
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
