<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\GamificationService;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function myCourses(Request $request)
    {
        $enrollments = Enrollment::with(['course.formateur:id,name', 'selectedModules:id,title'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json($enrollments);
    }

    public function enroll(Request $request, Course $course, GamificationService $gamification)
    {
        $data = $request->validate([
            'mode' => 'nullable|in:all,selected',
            'module_ids' => 'nullable|array',
            'module_ids.*' => 'integer|exists:modules,id',
        ]);

        $mode = $data['mode'] ?? 'all';
        $courseModuleIds = $course->modules()->pluck('id')->all();

        $selectedIds = [];
        if ($mode === 'selected') {
            $selectedIds = array_values(array_intersect($data['module_ids'] ?? [], $courseModuleIds));
            if (empty($selectedIds)) {
                return response()->json([
                    'message' => 'Veuillez sélectionner au moins un chapitre ou choisir « Tout le cours ».',
                ], 422);
            }
            // Si l'étudiant a coché tous les chapitres, c'est équivalent à "Tout le cours"
            if (count($selectedIds) >= count($courseModuleIds)) {
                $mode = 'all';
            }
        }

        $enrollment = Enrollment::firstOrCreate(
            ['user_id' => $request->user()->id, 'course_id' => $course->id],
            ['all_modules' => $mode === 'all', 'last_activity_at' => now()]
        );

        $enrollment->all_modules = $mode === 'all';
        $enrollment->last_activity_at = now();
        $enrollment->save();

        if ($mode === 'all') {
            $enrollment->selectedModules()->sync([]);
            $desc = "Inscription au cours complet : {$course->title}";
        } else {
            $enrollment->selectedModules()->sync($selectedIds);
            $count = count($selectedIds);
            $desc = "Inscription partielle ({$count} chapitre(s)) : {$course->title}";
        }

        $enrollment = $gamification->recalculateProgress($request->user(), $course);
        $gamification->logActivity($request->user(), 'course_enrolled', $desc);

        return response()->json($this->formatEnrollment($enrollment, $request->user(), $course, $gamification), 201);
    }

    /** Permet à l'étudiant de modifier les chapitres choisis (ex: passer au cours complet). */
    public function updateModules(Request $request, Course $course, GamificationService $gamification)
    {
        $enrollment = Enrollment::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->firstOrFail();

        $data = $request->validate([
            'mode' => 'required|in:all,selected',
            'module_ids' => 'nullable|array',
            'module_ids.*' => 'integer|exists:modules,id',
        ]);

        $courseModuleIds = $course->modules()->pluck('id')->all();

        if ($data['mode'] === 'all') {
            $enrollment->all_modules = true;
            $enrollment->selectedModules()->sync([]);
        } else {
            $selectedIds = array_values(array_intersect($data['module_ids'] ?? [], $courseModuleIds));
            if (empty($selectedIds)) {
                return response()->json([
                    'message' => 'Veuillez sélectionner au moins un chapitre.',
                ], 422);
            }
            $enrollment->all_modules = count($selectedIds) >= count($courseModuleIds);
            $enrollment->selectedModules()->sync($enrollment->all_modules ? [] : $selectedIds);
        }

        $enrollment->save();
        $enrollment = $gamification->recalculateProgress($request->user(), $course);

        return response()->json($this->formatEnrollment($enrollment, $request->user(), $course, $gamification));
    }

    public function progress(Request $request, Course $course, GamificationService $gamification)
    {
        $enrollment = Enrollment::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->firstOrFail();

        return response()->json($this->formatEnrollment($enrollment, $request->user(), $course, $gamification));
    }

    private function formatEnrollment(Enrollment $enrollment, $user, Course $course, GamificationService $gamification): array
    {
        $enrollment->load('selectedModules:id,title');
        $totalModules = $course->modules()->count();
        $selectedIds = $enrollment->all_modules
            ? $course->modules()->pluck('id')->values()->all()
            : $enrollment->selectedModules->pluck('id')->values()->all();

        return array_merge($enrollment->toArray(), [
            'selected_module_ids' => $selectedIds,
            'total_modules_count' => $totalModules,
            'selected_modules_count' => count($selectedIds),
            'full_course_progress_percent' => $gamification->computeFullCourseProgress($user, $course),
            'certificate_eligible' => (bool) $enrollment->completed_at,
        ]);
    }
}
