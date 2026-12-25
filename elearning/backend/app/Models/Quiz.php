<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quiz extends Model
{
    protected $fillable = [
        'module_id', 'title', 'description', 'passing_score', 'time_limit_minutes',
        'is_exam', 'max_tab_switches', 'allow_camera_check',
    ];

    protected function casts(): array
    {
        return [
            'is_exam' => 'boolean',
            'allow_camera_check' => 'boolean',
            'max_tab_switches' => 'integer',
            'time_limit_minutes' => 'integer',
        ];
    }

    protected static function booted()
    {
        static::created(function ($quiz) {
            $course = $quiz->module?->course;
            if ($course) {
                \App\Models\AcademicEvent::create([
                    'title' => '📝 Quiz : ' . $quiz->title,
                    'description' => 'Quiz obligatoire pour le cours : ' . $course->title,
                    'type' => 'quiz',
                    'start_date' => now()->toDateString(),
                    'start_time' => '08:00:00',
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

    public function questions()
    {
        return $this->hasMany(Question::class)->orderBy('order');
    }

    public function attempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function totalPoints(): int
    {
        return $this->questions()->sum('points');
    }
}
