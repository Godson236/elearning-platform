<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use Illuminate\Http\Request;

class BadgeController extends Controller
{
    public function index()
    {
        return response()->json(Badge::orderBy('criteria_value')->get());
    }

    public function myBadges(Request $request)
    {
        return response()->json($request->user()->badges()->get());
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:10',
            'criteria_type' => 'required|in:points,quiz_score,course_completion,streak',
            'criteria_value' => 'required|integer|min:0',
        ]);

        $badge = Badge::create($data);

        return response()->json($badge, 201);
    }
}
