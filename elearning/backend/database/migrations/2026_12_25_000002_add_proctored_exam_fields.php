<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('is_exam')->default(false)->after('time_limit_minutes');
            $table->unsignedTinyInteger('max_tab_switches')->default(3)->after('is_exam');
            $table->boolean('allow_camera_check')->default(true)->after('max_tab_switches');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->enum('type', ['mcq', 'open'])->default('mcq')->after('question_text');
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('started_at');
            $table->unsignedTinyInteger('tab_switch_count')->default(0)->after('passed');
            $table->boolean('camera_consented')->default(false)->after('tab_switch_count');
            $table->boolean('auto_submitted')->default(false)->after('camera_consented');
            $table->enum('review_status', ['graded', 'pending_review', 'approved', 'rejected_zero'])->default('graded')->after('auto_submitted');
            $table->text('teacher_note')->nullable()->after('review_status');
            $table->timestamp('reviewed_at')->nullable()->after('teacher_note');
            $table->foreignId('reviewed_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('quiz_attempt_answers', function (Blueprint $table) {
            $table->text('open_answer')->nullable()->after('answer_id');
            $table->unsignedInteger('points_awarded')->nullable()->after('is_correct');
            $table->string('teacher_comment', 500)->nullable()->after('points_awarded');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempt_answers', function (Blueprint $table) {
            $table->dropColumn(['open_answer', 'points_awarded', 'teacher_comment']);
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn([
                'expires_at', 'tab_switch_count', 'camera_consented',
                'auto_submitted', 'review_status', 'teacher_note', 'reviewed_at',
            ]);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('type');
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropColumn(['is_exam', 'max_tab_switches', 'allow_camera_check']);
        });
    }
};
