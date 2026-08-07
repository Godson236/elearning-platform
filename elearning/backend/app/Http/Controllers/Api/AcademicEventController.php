<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicEvent;
use Illuminate\Http\Request;

class AcademicEventController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = AcademicEvent::with('creator:id,name');

        if ($user->isApprenant()) {
            // Un étudiant ne voit que les événements de sa filière et son niveau d'études, ou les vacances globales
            $query->where(function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('filiere', $user->filiere)
                        ->where('niveau', $user->niveau);
                })
                ->orWhere('type', 'holiday')
                ->orWhereNull('filiere'); // Événements globaux institutionnels
            });
        } elseif ($user->isFormateur()) {
            // Un enseignant voit ses propres événements créés, les vacances globales, ou les événements de sa classe
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhere('type', 'holiday')
                    ->orWhereNull('filiere');
            });
        }
        // Les admins voient tout par défaut

        return response()->json($query->orderBy('start_date')->orderBy('start_time')->get());
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['admin', 'formateur']), 403, 'Action non autorisée.');

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|string|in:course,quiz,assignment,exam,meeting,defense,holiday',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'nullable|string',
            'end_time' => 'nullable|string',
            'location' => 'nullable|string|max:255',
            'meeting_link' => 'nullable|url|max:255',
            'filiere' => 'nullable|string|max:100',
            'niveau' => 'nullable|string|max:100',
        ]);

        $data['created_by'] = $user->id;

        // Validation additionnelle pour les enseignants (pas le droit de créer des vacances globales)
        if ($user->isFormateur() && $data['type'] === 'holiday') {
            abort(403, 'Seul un administrateur peut déclarer des vacances.');
        }

        $event = AcademicEvent::create($data);

        return response()->json($event, 201);
    }

    public function update(Request $request, AcademicEvent $event)
    {
        $user = $request->user();
        // Seul l'admin ou le créateur peut modifier l'événement
        abort_unless($user->isAdmin() || $event->created_by === $user->id, 403, 'Action non autorisée.');

        $data = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'type' => 'sometimes|string|in:course,quiz,assignment,exam,meeting,defense,holiday',
            'start_date' => 'sometimes|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'start_time' => 'nullable|string',
            'end_time' => 'nullable|string',
            'location' => 'nullable|string|max:255',
            'meeting_link' => 'nullable|url|max:255',
            'filiere' => 'nullable|string|max:100',
            'niveau' => 'nullable|string|max:100',
        ]);

        $event->update($data);

        return response()->json($event);
    }

    public function destroy(Request $request, AcademicEvent $event)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $event->created_by === $user->id, 403, 'Action non autorisée.');

        $event->delete();

        return response()->json(['message' => 'Événement supprimé.']);
    }
}
