<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\GamificationService;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function myCourses(Request $request)
    {
        $enrollments = Enrollment::with('course.formateur:id,name')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json($enrollments);
    }

    public function enroll(Request $request, Course $course, GamificationService $gamification)
    {
        $enrollment = Enrollment::firstOrCreate(
            ['user_id' => $request->user()->id, 'course_id' => $course->id],
            ['last_activity_at' => now()]
        );

        $gamification->logActivity($request->user(), 'course_enrolled', "Inscription au cours : {$course->title}");

        return response()->json($enrollment, 201);
    }

    public function progress(Request $request, Course $course)
    {
        $enrollment = Enrollment::where('user_id', $request->user()->id)
            ->where('course_id', $course->id)
            ->firstOrFail();

        return response()->json($enrollment);
    }
}
