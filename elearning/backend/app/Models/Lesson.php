<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lesson extends Model
{
    protected $fillable = ['module_id', 'title', 'content', 'video_url', 'pdf_path', 'duration_minutes', 'order'];

    protected static function booted()
    {
        static::created(function ($lesson) {
            $course = $lesson->module?->course;
            if ($course) {
                \App\Models\AcademicEvent::create([
                    'title' => '📘 Cours : ' . $lesson->title,
                    'description' => 'Nouvelle leçon publiée dans : ' . $course->title,
                    'type' => 'course',
                    'start_date' => now()->toDateString(),
                    'start_time' => '10:00:00',
                    'filiere' => $course->filiere,
                    'niveau' => $course->niveau,
                    'created_by' => $course->formateur_id,
                ]);
            }
        });
    }

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function completions()
    {
        return $this->hasMany(LessonCompletion::class);
    }
}
