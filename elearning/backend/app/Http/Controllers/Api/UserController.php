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
}
