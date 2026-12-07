<?php

use App\Models\AcceptanceLetter;
use App\Models\Course;
use App\Services\AcceptanceLetterService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paperwork fixes of 7 Dec 2026.
 *
 * 1. CDF Computer Studies courses get the new fee tables: accommodation K500 a
 *    month (K1,500 a three-month term) instead of a K500 "Boarding fee", and
 *    Level I (12 months) has four terms. The course price becomes the
 *    day-school total on the letter, so "fully paid" matches the letter.
 * 2. Acceptance letters still carrying the old "Boarding fee" are refreshed
 *    from their course, so a reprint shows the current fees and duration.
 * 3. The payment email shows the balance still to pay, and the certificate
 *    email gives the address where a certificate can be checked.
 */
return new class extends Migration
{
    public function up(): void
    {
        $service = new AcceptanceLetterService();

        // 1. CDF course fee tables and prices
        if (Schema::hasColumn('courses', 'fee_structure')) {
            Course::query()
                ->where('title', 'like', '%Computer Studies Level%')
                ->get()
                ->each(function (Course $course) {
                    $structure = AcceptanceLetterService::cdfFeeStructureForWeeks((int) $course->duration_weeks);
                    if (!$structure) {
                        return;
                    }
                    $course->fee_structure = $structure;
                    $course->price = AcceptanceLetterService::dayTotal($structure);
                    $course->saveQuietly();
                });
        }

        // 2. Issued letters with the old boarding fee
        if (Schema::hasTable('acceptance_letters')) {
            AcceptanceLetter::query()
                ->where('fee_snapshot', 'like', '%Boarding fee%')
                ->with('enrollment.course')
                ->get()
                ->each(function (AcceptanceLetter $letter) use ($service) {
                    $course = $letter->enrollment?->course;
                    if (!$course) {
                        return;
                    }
                    $letter->update($service->snapshotForCourse($course));
                });
        }

        // 3. Email templates (only where the expected markup is present, so a
        //    template an admin has rewritten is left alone)
        if (Schema::hasTable('email_templates')) {
            $this->patchTemplate(
                'Payment',
                '{{balance_row}}',
                '<tr><td>Date</td><td>{{date}}</td></tr></table>',
                '<tr><td>Date</td><td>{{date}}</td></tr>{{balance_row}}</table>'
            );
            $this->patchTemplate(
                'Certificate',
                '{{verify_url}}',
                'copy and paste this link into your browser: {{download_url}}</p>',
                'copy and paste this link into your browser: {{download_url}}</p>'
                . '<p class="small">Anyone can check that this certificate is genuine at {{verify_url}}</p>'
            );
        }
    }

    protected function patchTemplate(string $type, string $marker, string $find, string $replace): void
    {
        DB::table('email_templates')->where('template_type', $type)->get()->each(
            function ($row) use ($marker, $find, $replace) {
                $body = (string) $row->body;
                if (str_contains($body, $marker) || substr_count($body, $find) !== 1) {
                    return;
                }
                DB::table('email_templates')
                    ->where('template_id', $row->template_id)
                    ->update(['body' => str_replace($find, $replace, $body), 'updated_at' => now()]);
            }
        );
    }

    public function down(): void
    {
        // Data fix: nothing to undo. Restore from the pre-deploy backup if needed.
    }
};
