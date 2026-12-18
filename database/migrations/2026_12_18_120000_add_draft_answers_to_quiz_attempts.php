<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 18 Dec 2026: an exam's answers lived only on the student's phone until Submit. A student who
 * left the page and came back after the time limit got 0%, with none of her answers on the
 * server. The page now saves each answer here as it is chosen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->json('draft_answers')->nullable()->after('locked_out');
            $table->timestamp('draft_saved_at')->nullable()->after('draft_answers');
        });
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropColumn(['draft_answers', 'draft_saved_at']);
        });
    }
};
