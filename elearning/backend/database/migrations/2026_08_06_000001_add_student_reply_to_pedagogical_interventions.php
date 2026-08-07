<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedagogical_interventions', function (Blueprint $table) {
            $table->text('student_reply')->nullable();
            $table->timestamp('replied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pedagogical_interventions', function (Blueprint $table) {
            $table->dropColumn(['student_reply', 'replied_at']);
        });
    }
};
