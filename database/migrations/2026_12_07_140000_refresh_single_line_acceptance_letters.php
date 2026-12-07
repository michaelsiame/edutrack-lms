<?php

use App\Models\AcceptanceLetter;
use App\Services\AcceptanceLetterService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Letters issued earlier on 7 Dec 2026 for courses without their own fee table
 * printed one "Course Fee" line. Every course now uses the standard split
 * (tuition, identity card, internet, exam fees) and, for physical students, a
 * with-accommodation table; refresh those letters from their course.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('acceptance_letters')) {
            return;
        }

        $service = new AcceptanceLetterService();

        AcceptanceLetter::query()
            ->where('fee_snapshot', 'like', '%"Course Fee"%')
            ->with('enrollment.course')
            ->get()
            ->each(function (AcceptanceLetter $letter) use ($service) {
                $course = $letter->enrollment?->course;
                if ($course) {
                    $letter->update($service->snapshotForCourse($course));
                }
            });
    }

    public function down(): void
    {
        // Data fix: restore from the pre-deploy backup if needed.
    }
};
