<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Non authentifié.'], 401);
        }

        if (! $user->isApproved()) {
            $message = $user->isRejected()
                ? 'Votre demande d\'inscription a été refusée par l\'administrateur.'
                : 'Votre compte est en attente de validation par l\'administrateur.';

            return response()->json([
                'message' => $message,
                'status' => $user->status,
                'rejection_reason' => $user->rejection_reason,
            ], 403);
        }

        return $next($request);
    }
}
