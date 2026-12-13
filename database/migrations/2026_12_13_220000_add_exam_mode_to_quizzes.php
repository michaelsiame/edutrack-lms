<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class exams (13 Dec 2026): an exam-mode quiz warns a student who leaves the
 * page, submits on the fourth time, and blocks copying. leave_count is kept on
 * the attempt so a reload does not reset it. excluded_student_ids lists
 * students on the course who are not sitting this exam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->boolean('exam_mode')->default(false)->after('is_published');
            $table->json('excluded_student_ids')->nullable()->after('exam_mode');
        });
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->unsignedSmallInteger('leave_count')->default(0)->after('status');
            $table->boolean('locked_out')->default(false)->after('leave_count');
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', fn (Blueprint $table) => $table->dropColumn(['exam_mode', 'excluded_student_ids']));
        Schema::table('quiz_attempts', fn (Blueprint $table) => $table->dropColumn(['leave_count', 'locked_out']));
    }
};
