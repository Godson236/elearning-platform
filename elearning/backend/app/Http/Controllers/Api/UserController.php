<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /** Liste de tous les utilisateurs (réservé aux admins). */
    public function index(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action non autorisée.');

        $query = User::withCount(['coursesCreated', 'enrollments']);

        if ($request->filled('status') && in_array($request->status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $request->status);
        }

        $users = $query
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
            ->latest()
            ->get();

        return response()->json($users);
    }

    /** Liste des enseignants (pour réattribution de cours par l'admin). */
    public function instructors(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action non autorisée.');

        $instructors = User::where('role', 'formateur')
            ->withCount('coursesCreated')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json($instructors);
    }

    /** Seul l'administrateur peut modifier la filière / le niveau / le semestre d'un apprenant. */
    public function updateClass(Request $request, User $user)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action réservée à l\'administrateur.');

        $data = $request->validate([
            'filiere' => 'required|string|max:100',
            'niveau' => 'required|string|max:50',
            'semestre' => 'nullable|in:S1,S2',
        ]);

        $user->update([
            'filiere' => $data['filiere'],
            'niveau' => $data['niveau'],
            'semestre' => $data['semestre'] ?? $user->semestre ?? 'S1',
        ]);

        $user->loadCount(['coursesCreated', 'enrollments']);

        return response()->json([
            'message' => "La classe de {$user->name} a été mise à jour ({$user->niveau}, {$user->filiere}).",
            'user' => $user,
        ]);
    }

    /** Valide le compte d'un utilisateur (réservé aux admins). */
    public function approve(Request $request, User $user)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action non autorisée.');

        $user->update([
            'status' => 'approved',
            'rejection_reason' => null,
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
        ]);

        $user->loadCount(['coursesCreated', 'enrollments']);

        return response()->json([
            'message' => "Le compte de {$user->name} a été validé avec succès.",
            'user' => $user,
        ]);
    }

    /** Refuse le compte d'un utilisateur (réservé aux admins). */
    public function reject(Request $request, User $user)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action non autorisée.');

        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas refuser votre propre compte administrateur.'], 400);
        }

        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $user->update([
            'status' => 'rejected',
            'rejection_reason' => $data['reason'] ?? null,
            'approved_at' => null,
            'approved_by' => $request->user()->id,
        ]);

        // Révoquer tous les jetons d'accès actifs
        $user->tokens()->delete();

        $user->loadCount(['coursesCreated', 'enrollments']);

        return response()->json([
            'message' => "Le compte de {$user->name} a été refusé.",
            'user' => $user,
        ]);
    }

    /** Supprime un utilisateur (réservé aux admins). */
    public function destroy(Request $request, User $user)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action non autorisée.');
        
        // Empêcher un admin de se supprimer lui-même
        if ($request->user()->id === $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas supprimer votre propre compte.'], 400);
        }

        $user->delete();

        return response()->json(['message' => 'Utilisateur supprimé avec succès.']);
    }

    /** Crée un nouvel utilisateur (réservé aux admins). */
    public function store(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action non autorisée.');

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'unique:users,email',
                'regex:/^[A-Za-z0-9._%+-]+@(groupeisi\.com|isi\.edu\.sn|elearning\.local)$/i'
            ],
            'password' => 'required|string|min:6',
            'role' => 'required|in:admin,formateur,apprenant',
            'matricule' => 'required_if:role,apprenant|nullable|string|unique:users,matricule',
            'filiere' => 'required_if:role,apprenant|nullable|string',
            'niveau' => 'required_if:role,apprenant|nullable|string',
        ], [
            'email.regex' => 'L\'adresse e-mail doit être une adresse institutionnelle de l\'ISI (se terminant par @groupeisi.com ou @isi.edu.sn).',
            'matricule.required_if' => 'Le matricule est obligatoire pour les étudiants.',
            'matricule.unique' => 'Ce matricule est déjà utilisé.',
            'filiere.required_if' => 'La filière est obligatoire pour les étudiants.',
            'niveau.required_if' => 'Le niveau est obligatoire pour les étudiants.',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => \Illuminate\Support\Facades\Hash::make($request->password),
            'role' => $request->role,
            'status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
            'matricule' => $request->role === 'apprenant' ? $request->matricule : null,
            'filiere' => $request->role === 'apprenant' ? $request->filiere : null,
            'niveau' => $request->role === 'apprenant' ? $request->niveau : null,
        ]);

        $user->loadCount(['coursesCreated', 'enrollments']);

        return response()->json($user, 201);
    }

    /** Statistiques globales de l'application (réservé aux admins). */
    public function stats(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Action non autorisée.');

        $students_count = User::where('role', 'apprenant')->where('status', 'approved')->count();
        $pending_users_count = User::where('status', 'pending')->count();
        $rejected_users_count = User::where('status', 'rejected')->count();
        $instructors_count = User::where('role', 'formateur')->count();
        $courses_count = \App\Models\Course::count();
        $live_courses_count = \App\Models\Course::where('is_live', true)->count();
        
        $recent_users = User::latest()->limit(5)->get();

        return response()->json([
            'students_count' => $students_count,
            'pending_users_count' => $pending_users_count,
            'rejected_users_count' => $rejected_users_count,
            'instructors_count' => $instructors_count,
            'courses_count' => $courses_count,
            'live_courses_count' => $live_courses_count,
            'recent_users' => $recent_users
        ]);
    }
}


