<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizAttempt extends Model
{
    protected $fillable = [
        'user_id', 'quiz_id', 'score', 'total_points', 'score_percent',
        'passed', 'tab_switch_count', 'camera_consented', 'auto_submitted',
        'review_status', 'teacher_note', 'reviewed_at', 'reviewed_by',
        'started_at', 'expires_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'passed' => 'boolean',
            'camera_consented' => 'boolean',
            'auto_submitted' => 'boolean',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'finished_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function answers()
    {
        return $this->hasMany(QuizAttemptAnswer::class);
    }
}
