<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A later closing time for one student on a dated quiz or exam: student id => "Y-m-d H:i:s".
 * First use 15 Dec 2026: a student who could not log in on exam night was given the exam again
 * without reopening it for the whole class.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->json('extended_until')->nullable()->after('excluded_student_ids');
        });
    }

    public function down(): void
    {
        Schema::table('quizzes', fn (Blueprint $table) => $table->dropColumn('extended_until'));
    }
};
