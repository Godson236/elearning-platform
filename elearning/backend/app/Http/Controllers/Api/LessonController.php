<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\LessonCompletion;
use App\Models\Module;
use App\Services\GamificationService;
use Illuminate\Http\Request;

class LessonController extends Controller
{
    /** Détail d'une leçon (pour l'apprenant qui la consulte). */
    public function show(Request $request, Lesson $lesson)
    {
        $lesson->load('module.course:id,title,formateur_id');

        if ($request->user()?->isFormateur() && $lesson->module->course->formateur_id !== $request->user()->id) {
            abort(403, 'Accès refusé : cette leçon appartient à un autre enseignant.');
        }

        return response()->json($lesson);
    }

    public function store(Request $request, Module $module)
    {
        abort_unless($module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'video_url' => 'nullable|string',
            'duration_minutes' => 'nullable|integer|min:1',
            'order' => 'nullable|integer',
            'pdf_file' => 'nullable|file|mimes:pdf|max:10240',
            'pdf_path' => 'nullable|string',
        ]);

        if ($request->hasFile('pdf_file')) {
            $path = $request->file('pdf_file')->store('pdfs', 'public');
            $data['pdf_path'] = asset('storage/' . $path);
        }

        $lesson = $module->lessons()->create($data);

        return response()->json($lesson, 201);
    }

    public function update(Request $request, Lesson $lesson)
    {
        abort_unless($lesson->module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'content' => 'nullable|string',
            'video_url' => 'nullable|string',
            'duration_minutes' => 'nullable|integer|min:1',
            'order' => 'nullable|integer',
            'pdf_file' => 'nullable|file|mimes:pdf|max:10240',
            'pdf_path' => 'nullable|string',
        ]);

        if ($request->hasFile('pdf_file')) {
            $path = $request->file('pdf_file')->store('pdfs', 'public');
            $data['pdf_path'] = asset('storage/' . $path);
        }

        $lesson->update($data);

        return response()->json($lesson);
    }

    public function destroy(Request $request, Lesson $lesson)
    {
        abort_unless($lesson->module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $lesson->delete();

        return response()->json(['message' => 'Leçon supprimée.']);
    }

    /** L'apprenant marque une leçon comme terminée => recalcule progression + attribue points/certificat si 100%. */
    public function complete(Request $request, Lesson $lesson, GamificationService $gamification)
    {
        $user = $request->user();

        LessonCompletion::firstOrCreate([
            'user_id' => $user->id,
            'lesson_id' => $lesson->id,
        ], ['completed_at' => now()]);

        $course = $lesson->module->course;
        $enrollment = $gamification->recalculateProgress($user, $course);
        $gamification->logActivity($user, 'lesson_completed', "Leçon terminée : {$lesson->title}");
        $gamification->awardPoints($user, 5); // petit bonus par leçon

        return response()->json([
            'message' => 'Leçon marquée comme terminée.',
            'enrollment' => $enrollment,
        ]);
    }
}
