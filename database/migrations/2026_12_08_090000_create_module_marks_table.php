<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One mark (0-100) per module per enrolment, typed on the course mark sheet by an
 * admin or the course's instructor. Used for students marked in class (in-person)
 * rather than by online quizzes and assignments. When an enrolment has module
 * marks, its final grade is their average and the transcript lists them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_marks', function (Blueprint $table) {
            $table->id();
            // enrollments.id and modules.id are signed int on production
            $table->integer('enrollment_id');
            $table->integer('module_id');
            $table->decimal('score', 5, 2);
            $table->integer('entered_by')->nullable();
            $table->timestamps();

            $table->unique(['enrollment_id', 'module_id']);
            $table->index('module_id');
            $table->foreign('enrollment_id')->references('id')->on('enrollments')->cascadeOnDelete();
            $table->foreign('module_id')->references('id')->on('modules')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_marks');
    }
};
