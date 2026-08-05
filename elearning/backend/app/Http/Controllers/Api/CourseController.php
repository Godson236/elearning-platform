<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    /** Liste publique des cours publiés (catalogue apprenant), avec recherche/filtre. */
    public function index(Request $request)
    {
        $query = Course::with('formateur:id,name')->withCount('enrollments');

        if ($request->user()?->isFormateur()) {
            $query->where('formateur_id', $request->user()->id);
        } else {
            $query->where('published', true);
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('q')) {
            $query->where('title', 'like', '%'.$request->q.'%');
        }

        return response()->json($query->latest()->paginate(12));
    }

    public function store(Request $request)
    {
        $this->authorizeFormateur($request);

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'level' => 'nullable|in:debutant,intermediaire,avance',
            'cover_image' => 'nullable|string',
            'points_reward' => 'nullable|integer|min:0',
        ]);

        $data['formateur_id'] = $request->user()->id;

        $course = Course::create($data);

        return response()->json($course, 201);
    }

    public function show(Request $request, Course $course)
    {
        $course->load(['modules.lessons', 'modules.quizzes.questions.answers', 'formateur:id,name']);

        return response()->json($course);
    }

    public function update(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'level' => 'nullable|in:debutant,intermediaire,avance',
            'cover_image' => 'nullable|string',
            'published' => 'sometimes|boolean',
            'points_reward' => 'nullable|integer|min:0',
        ]);

        $course->update($data);

        return response()->json($course);
    }

    public function destroy(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $course->delete();

        return response()->json(['message' => 'Cours supprimé.']);
    }

    private function authorizeFormateur(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['formateur', 'admin']), 403, 'Réservé aux formateurs.');
    }

    private function authorizeOwner(Request $request, Course $course): void
    {
        abort_unless(
            $request->user()->isAdmin() || $course->formateur_id === $request->user()->id,
            403,
            'Vous n\'êtes pas propriétaire de ce cours.'
        );
    }
}
