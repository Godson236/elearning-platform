<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    protected $fillable = ['user_id', 'course_id', 'all_modules', 'progress_percent', 'completed_at', 'last_activity_at'];

    protected function casts(): array
    {
        return [
            'all_modules' => 'boolean',
            'completed_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function selectedModules()
    {
        return $this->belongsToMany(Module::class, 'enrollment_modules')->withTimestamps();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
