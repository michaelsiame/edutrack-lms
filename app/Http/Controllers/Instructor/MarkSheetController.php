<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ModuleMark;
use App\Services\GradeAggregationService;
use App\Support\TevetaGrade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The course mark sheet: one mark out of 100 per module for each student, for
 * students marked in class. Open to admins and to the course's own instructor.
 * Saving works out each student's final grade (the average once every module
 * has a mark), which the certificate and the transcript then use.
 */
class MarkSheetController extends Controller
{
    public function show(Request $request, Course $course, GradeAggregationService $grades)
    {
        $this->authorizeCourse($course);

        $modules = $course->modules()->orderBy('display_order')->orderBy('id')->get(['id', 'title', 'display_order']);
        $intakes = $course->intakes()->orderBy('name')->get(['id', 'name']);
        $intakeId = $request->integer('intake') ?: null;

        $enrollments = $this->enrollments($course, $intakeId)->with(['user', 'moduleMarks'])->get()
            ->sortBy(fn ($e) => mb_strtolower($e->user->full_name))->values();

        $rows = $enrollments->map(function (Enrollment $e) use ($grades) {
            $sheet = $grades->moduleMarkSummary($e);
            return [
                'enrollment' => $e,
                'marks' => $e->moduleMarks->pluck('score', 'module_id')->map(fn ($s) => rtrim(rtrim((string) $s, '0'), '.')),
                'sheet' => $sheet,
                'grade' => $sheet && $sheet['average'] !== null ? TevetaGrade::for($sheet['average']) : null,
                // A grade from online work or typed by the office, with nothing on this sheet yet
                'other_grade' => !$sheet && $e->final_grade !== null ? (float) $e->final_grade : null,
            ];
        });

        return view('instructor.mark-sheet', compact('course', 'modules', 'intakes', 'intakeId', 'rows'));
    }

    public function update(Request $request, Course $course, GradeAggregationService $grades)
    {
        $this->authorizeCourse($course);

        $request->validate([
            'marks' => 'nullable|array',
            'marks.*' => 'array',
            'marks.*.*' => 'nullable|numeric|min:0|max:100',
        ], [
            'marks.*.*.numeric' => 'Marks are numbers from 0 to 100.',
            'marks.*.*.min' => 'Marks are numbers from 0 to 100.',
            'marks.*.*.max' => 'Marks are numbers from 0 to 100.',
        ]);

        $moduleIds = $course->modules()->pluck('id')->all();
        $input = $request->input('marks', []);
        // Only this course's enrolments, whatever ids were posted
        $enrollments = $this->enrollments($course, null)->whereIn('id', array_keys($input))->get();

        $changed = 0;
        DB::transaction(function () use ($enrollments, $input, $moduleIds, $grades, &$changed) {
            foreach ($enrollments as $enrollment) {
                $before = $changed;
                $hadMarks = $enrollment->moduleMarks()->exists();
                foreach ($moduleIds as $moduleId) {
                    $value = $input[$enrollment->id][$moduleId] ?? null;
                    $existing = ModuleMark::where('enrollment_id', $enrollment->id)->where('module_id', $moduleId)->first();
                    if ($value === null || $value === '') {
                        if ($existing) { $existing->delete(); $changed++; }
                        continue;
                    }
                    $score = round((float) $value, 2);
                    if ($existing && (float) $existing->score === $score) {
                        continue;
                    }
                    ModuleMark::updateOrCreate(
                        ['enrollment_id' => $enrollment->id, 'module_id' => $moduleId],
                        ['score' => $score, 'entered_by' => Auth::id()]
                    );
                    $changed++;
                }
                if ($changed === $before) {
                    continue; // this student's marks are as they were
                }

                if ($grades->hasRecordedMarks($enrollment)) {
                    $grades->recalculateFinalGrade($enrollment);
                } elseif ($hadMarks) {
                    // Every sheet mark was cleared and there is no other marked work: no grade
                    $enrollment->update(['final_grade' => null]);
                }
                // An issued certificate shows the score on its public check page
                $grade = $enrollment->fresh()->final_grade;
                if ($grade !== null) {
                    $enrollment->certificate?->update(['final_score' => $grade]);
                }
            }
        });

        return redirect()->route('instructor.courses.marks', array_filter(['course' => $course->id, 'intake' => $request->integer('intake') ?: null]))
            ->with('success', $changed ? 'Marks saved.' : 'No marks changed.');
    }

    private function enrollments(Course $course, ?int $intakeId)
    {
        return $course->enrollments()
            ->where('enrollment_status', '!=', 'Dropped')
            ->whereHas('user')
            ->when($intakeId, fn ($q) => $q->where('intake_id', $intakeId));
    }

    private function authorizeCourse(Course $course): void
    {
        $user = Auth::user();
        if ($user?->isAdmin()) {
            return;
        }
        $instructor = $user?->instructor;
        if (!$instructor || $course->instructor_id !== $instructor->id) {
            abort(403, 'You do not have access to this course.');
        }
    }
}
