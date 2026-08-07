<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('matricule')->nullable()->unique()->after('id');
            $table->string('filiere')->nullable()->after('role');
            $table->string('niveau')->nullable()->after('filiere');
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->string('filiere')->nullable()->after('category');
            $table->string('niveau')->nullable()->after('filiere');
            $table->string('semestre')->nullable()->after('niveau');
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->string('pdf_path')->nullable()->after('video_url');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['matricule', 'filiere', 'niveau']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['filiere', 'niveau', 'semestre']);
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn(['pdf_path']);
        });
    }
};
