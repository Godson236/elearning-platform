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

        $users = User::withCount(['coursesCreated', 'enrollments'])
            ->latest()
            ->get();

        return response()->json($users);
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

        $students_count = User::where('role', 'apprenant')->count();
        $instructors_count = User::where('role', 'formateur')->count();
        $courses_count = \App\Models\Course::count();
        $live_courses_count = \App\Models\Course::where('is_live', true)->count();
        
        $recent_users = User::latest()->limit(5)->get();

        return response()->json([
            'students_count' => $students_count,
            'instructors_count' => $instructors_count,
            'courses_count' => $courses_count,
            'live_courses_count' => $live_courses_count,
            'recent_users' => $recent_users
        ]);
    }
}


