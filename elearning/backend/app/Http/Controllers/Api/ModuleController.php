<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Module;
use Illuminate\Http\Request;

class ModuleController extends Controller
{
    public function store(Request $request, Course $course)
    {
        abort_unless($course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'order' => 'nullable|integer',
        ]);

        $module = $course->modules()->create($data);

        return response()->json($module, 201);
    }

    public function update(Request $request, Module $module)
    {
        abort_unless($module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'order' => 'nullable|integer',
        ]);

        $module->update($data);

        return response()->json($module);
    }

    public function destroy(Request $request, Module $module)
    {
        abort_unless($module->course->formateur_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $module->delete();

        return response()->json(['message' => 'Module supprimé.']);
    }
}
