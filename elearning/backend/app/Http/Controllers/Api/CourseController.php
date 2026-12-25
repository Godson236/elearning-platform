<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    /**
     * Liste des cours :
     * - Formateur : uniquement ses propres cours.
     * - Apprenant : cours publiés de sa filière / niveau / semestre (si renseignés).
     * - Admin / visiteur : tous les cours publiés (admin voit aussi les brouillons).
     */
    public function index(Request $request)
    {
        $user = $request->user('sanctum') ?? $request->user();
        $query = Course::with('formateur:id,name')->withCount('enrollments');

        if ($user?->isFormateur()) {
            $query->where('formateur_id', $user->id);
        } elseif ($user?->isAdmin()) {
            // L'admin voit tous les cours
        } else {
            $query->where('published', true);
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('q')) {
            $query->where('title', 'like', '%'.$request->q.'%');
        }

        if ($request->filled('filiere')) {
            $query->where('filiere', $request->filiere);
        }

        if ($request->filled('niveau')) {
            $query->where('niveau', $request->niveau);
        }

        if ($request->filled('semestre')) {
            $query->where('semestre', $request->semestre);
        }

        // Filtrage académique strict pour l'apprenant (s'il ne demande pas un filtre manuel explicite)
        $profileFilterApplied = false;
        $missingFields = [];
        if ($user?->isApprenant()) {
            foreach (['filiere', 'niveau', 'semestre'] as $field) {
                if (empty($user->{$field})) {
                    $missingFields[] = $field;
                }
            }

            if (empty($missingFields) && ! $request->boolean('ignore_profile_filter')) {
                $query->where('filiere', $user->filiere)
                    ->where('niveau', $user->niveau)
                    ->where('semestre', $user->semestre);
                $profileFilterApplied = true;
            }
        }

        $paginated = $query->latest()->paginate(50)->toArray();
        $paginated['profile_filter_applied'] = $profileFilterApplied;
        $paginated['missing_profile_fields'] = $missingFields;

        return response()->json($paginated);
    }

    public function store(Request $request)
    {
        $this->authorizeFormateur($request);
        $user = $request->user();

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'level' => 'nullable|in:debutant,intermediaire,avance',
            'cover_image' => 'nullable|string',
            'points_reward' => 'nullable|integer|min:0',
            'filiere' => 'nullable|string|max:100',
            'niveau' => 'nullable|string|max:100',
            'semestre' => 'nullable|string|max:100',
            'formateur_id' => 'nullable|integer|exists:users,id',
        ]);

        // Seul l'admin peut attribuer le cours à un autre enseignant
        if ($user->isAdmin() && ! empty($data['formateur_id'])) {
            $target = User::findOrFail($data['formateur_id']);
            abort_unless(in_array($target->role, ['formateur', 'admin'], true), 422, 'Le responsable doit être un enseignant.');
            $ownerId = $target->id;
        } else {
            $ownerId = $user->id;
        }

        $warnings = $this->checkCourseLimits($ownerId, $data['category'] ?? ($data['filiere'] ?? null));
        if (config('elearning.enforce_hard_course_limit') && ! empty($warnings)) {
            return response()->json([
                'message' => $warnings[0],
                'errors' => ['limit' => $warnings],
            ], 422);
        }

        $data['formateur_id'] = $ownerId;
        $course = Course::create($data)->load('formateur:id,name');

        return response()->json(array_merge($course->toArray(), [
            'warnings' => $warnings,
        ]), 201);
    }

    public function show(Request $request, Course $course)
    {
        $user = $request->user('sanctum') ?? $request->user();

        // Isolation stricte : un enseignant ne peut pas ouvrir le cours d'un autre enseignant
        if ($user?->isFormateur() && $course->formateur_id !== $user->id) {
            abort(403, 'Accès refusé : ce cours appartient à un autre enseignant.');
        }

        $course->load(['modules.lessons', 'modules.quizzes.questions.answers', 'formateur:id,name']);

        return response()->json($course);
    }

    public function update(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $user = $request->user();

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'category' => 'nullable|string|max:100',
            'level' => 'nullable|in:debutant,intermediaire,avance',
            'cover_image' => 'nullable|string',
            'published' => 'sometimes|boolean',
            'points_reward' => 'nullable|integer|min:0',
            'filiere' => 'nullable|string|max:100',
            'niveau' => 'nullable|string|max:100',
            'semestre' => 'nullable|string|max:100',
            'formateur_id' => 'sometimes|integer|exists:users,id',
        ]);

        $warnings = [];

        // Réattribution à un autre enseignant (réservé à l'admin)
        if (array_key_exists('formateur_id', $data)) {
            if ($user->isAdmin() && (int) $data['formateur_id'] !== (int) $course->formateur_id) {
                $target = User::findOrFail($data['formateur_id']);
                abort_unless(in_array($target->role, ['formateur', 'admin'], true), 422, 'Le responsable doit être un enseignant.');
                $warnings = $this->checkCourseLimits($target->id, $data['category'] ?? $course->category, $course->id);

                if (config('elearning.enforce_hard_course_limit') && ! empty($warnings)) {
                    return response()->json([
                        'message' => $warnings[0],
                        'errors' => ['limit' => $warnings],
                    ], 422);
                }
            } elseif (! $user->isAdmin()) {
                unset($data['formateur_id']);
            }
        }

        $course->update($data);
        $course->load('formateur:id,name');

        return response()->json(array_merge($course->toArray(), [
            'warnings' => $warnings,
        ]));
    }

    public function destroy(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $course->delete();

        return response()->json(['message' => 'Cours supprimé.']);
    }

    public function startLive(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $course->update(['is_live' => true]);

        return response()->json($course);
    }

    public function stopLive(Request $request, Course $course)
    {
        $this->authorizeOwner($request, $course);
        $course->update(['is_live' => false]);

        return response()->json($course);
    }

    private function checkCourseLimits(int $instructorId, ?string $category, ?int $excludeCourseId = null): array
    {
        $warnings = [];
        $maxInstructor = (int) config('elearning.max_courses_per_instructor', 2);
        $maxFiliere = (int) config('elearning.max_courses_per_filiere', 2);

        $teacherQuery = Course::where('formateur_id', $instructorId);
        if ($excludeCourseId) {
            $teacherQuery->where('id', '!=', $excludeCourseId);
        }
        $teacherCount = $teacherQuery->count();

        if ($teacherCount >= $maxInstructor) {
            $warnings[] = "Attention : cet enseignant possède déjà {$teacherCount} cours (limite recommandée : {$maxInstructor} cours par enseignant).";
        }

        if ($category) {
            $catQuery = Course::where('category', $category);
            if ($excludeCourseId) {
                $catQuery->where('id', '!=', $excludeCourseId);
            }
            $catCount = $catQuery->count();
            if ($catCount >= $maxFiliere) {
                $warnings[] = "Attention : la filière « {$category} » compte déjà {$catCount} cours (limite recommandée : {$maxFiliere} cours par filière).";
            }
        }

        return $warnings;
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
