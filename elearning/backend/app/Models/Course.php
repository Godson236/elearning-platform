<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Course extends Model
{
    use HasFactory;

    protected $fillable = [
        'formateur_id', 'title', 'slug', 'description', 'category',
        'level', 'cover_image', 'published', 'points_reward', 'filiere', 'niveau', 'semestre', 'is_live'
    ];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'is_live' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Course $course) {
            if (empty($course->slug)) {
                $course->slug = Str::slug($course->title).'-'.Str::random(6);
            }
        });
    }

    public function formateur()
    {
        return $this->belongsTo(User::class, 'formateur_id');
    }

    public function modules()
    {
        return $this->hasMany(Module::class)->orderBy('order');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function lessonsCount(): int
    {
        return Lesson::whereIn('module_id', $this->modules()->pluck('id'))->count();
    }
}
