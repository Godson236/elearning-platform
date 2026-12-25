<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GamificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $role = $request->input('role', 'apprenant');

        $validator = Validator::make(array_merge($request->all(), ['role' => $role]), [
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'unique:users,email',
                'regex:/^[A-Za-z0-9._%+-]+@(groupeisi\.com|isi\.edu\.sn|elearning\.local)$/i'
            ],
            'password' => 'required|string|min:6|confirmed',
            'role' => 'nullable|in:apprenant',
            'matricule' => 'required_if:role,apprenant|nullable|string|unique:users,matricule',
            'filiere' => 'required_if:role,apprenant|nullable|string',
            'niveau' => 'required_if:role,apprenant|nullable|string',
            'semestre' => 'nullable|in:S1,S2',
        ], [
            'role.in' => 'Seuls les apprenants peuvent s\'inscrire eux-mêmes sur la plateforme.',
            'email.regex' => 'L\'adresse e-mail doit être une adresse institutionnelle de l\'ISI (se terminant par @groupeisi.com ou @isi.edu.sn).',

            'matricule.required_if' => 'Le matricule est obligatoire pour les étudiants de l\'institut.',
            'matricule.unique' => 'Ce matricule est déjà utilisé par un autre compte.',
            'filiere.required_if' => 'La filière est obligatoire pour les étudiants.',
            'niveau.required_if' => 'Le niveau est obligatoire pour les étudiants.',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'apprenant',
            'status' => 'pending',
            'matricule' => $request->matricule,
            'filiere' => $request->filiere,
            'niveau' => $request->niveau,
            'semestre' => $request->semestre ?? 'S1',
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
            'message' => 'Votre compte a été créé et est en attente de validation par un administrateur.',
        ], 201);
    }


    public function login(Request $request, GamificationService $gamification)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Identifiants invalides.'], 401);
        }

        if ($user->isRejected()) {
            return response()->json([
                'message' => 'Votre demande d\'inscription a été refusée par l\'administrateur.',
                'status' => 'rejected',
                'rejection_reason' => $user->rejection_reason,
            ], 403);
        }

        if ($user->isApproved()) {
            $gamification->logActivity($user, 'login', 'Connexion réussie');
            $gamification->checkBadges($user->fresh());
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté avec succès.']);
    }

    public function me(Request $request, GamificationService $gamification)
    {
        $user = $request->user()->loadCount(['enrollments', 'certificates']);
        $user->load('badges');

        $avgScore = \App\Models\QuizAttempt::where('user_id', $user->id)->avg('score_percent');
        $user->average_quiz_score = $avgScore !== null ? round($avgScore, 1) : null;
        $user->quiz_attempts_count = \App\Models\QuizAttempt::where('user_id', $user->id)->count();

        // Métriques de gamification (niveau XP, série active, progression badges)
        $user->level = $gamification->computeLevel((int) $user->points);
        $user->streak_days = $gamification->computeStreak($user);
        $user->next_badge = $gamification->computeNextBadgeProgress($user);
        $user->badges_progress = $gamification->computeAllBadgeProgress($user);

        // Informations de classe (pour "Ma classe : Licence 3, Génie logiciel")
        $user->class_label = $gamification->formatClassLabel($user->niveau, $user->filiere);
        if ($user->isApprenant() && $user->filiere && $user->niveau) {
            $user->classmates_count = User::where('role', 'apprenant')
                ->where('status', 'approved')
                ->where('filiere', $user->filiere)
                ->where('niveau', $user->niveau)
                ->where('id', '!=', $user->id)
                ->count();
        } else {
            $user->classmates_count = 0;
        }

        return response()->json($user);
    }

    /**
     * Classement de la classe de l'apprenant connecté (aucun classement général global).
     * Expose uniquement les champs publics : id, name, avatar, level, badges, points, rank.
     */
    public function leaderboard(Request $request, GamificationService $gamification)
    {
        $user = $request->user();

        if (! $user->filiere || ! $user->niveau) {
            return response()->json([
                'missing_class' => true,
                'class_label' => null,
                'classmates_count' => 0,
                'class_size' => 0,
                'top' => [],
                'my_entry' => null,
            ]);
        }

        $classStudents = User::with('badges:id,name,icon')
            ->where('role', 'apprenant')
            ->where('status', 'approved')
            ->where('filiere', $user->filiere)
            ->where('niveau', $user->niveau)
            ->orderByDesc('points')
            ->orderBy('name')
            ->get();

        $allRanked = [];
        $myEntry = null;
        $inTop5 = false;

        foreach ($classStudents as $idx => $student) {
            $rank = $idx + 1;
            $entry = $gamification->publicStudentPayload($student, (int) $student->points, $rank);
            if ($idx < 5) {
                $allRanked[] = $entry;
                if ($student->id === $user->id) {
                    $inTop5 = true;
                }
            }
            if ($student->id === $user->id) {
                $myEntry = $entry;
            }
        }

        return response()->json([
            'missing_class' => false,
            'class_label' => $gamification->formatClassLabel($user->niveau, $user->filiere),
            'filiere' => $user->filiere,
            'niveau' => $user->niveau,
            'class_size' => $classStudents->count(),
            'classmates_count' => max(0, $classStudents->count() - ($user->isApprenant() ? 1 : 0)),
            'top' => $allRanked,
            'my_entry' => $inTop5 ? null : $myEntry,
            'me' => $myEntry,
        ]);
    }

    public function myInterventions(Request $request)
    {
        $user = $request->user();
        $interventions = \App\Models\PedagogicalIntervention::where('student_id', $user->id)
            ->with(['teacher:id,name', 'course:id,title'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json($interventions);
    }

    public function replyIntervention(Request $request, $interventionId)
    {
        $user = $request->user();
        $intervention = \App\Models\PedagogicalIntervention::findOrFail($interventionId);
        
        // S'assurer que l'étudiant connecté est bien le destinataire
        abort_unless($intervention->student_id === $user->id, 403);

        $data = $request->validate([
            'reply' => 'required|string|max:1000'
        ]);

        $intervention->update([
            'student_reply' => $data['reply'],
            'replied_at' => now()
        ]);

        return response()->json($intervention->load('teacher:id,name'));
    }
}
