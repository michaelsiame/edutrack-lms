<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AssignmentController extends Controller
{
    /**
     * List assignments for student's enrolled courses.
     */
    public function index()
    {
        $user = auth()->user();
        $studentId = $user->student?->id;

        $enrollments = Enrollment::where('user_id', $user->id)
            ->whereIn('enrollment_status', ['Enrolled', 'In Progress', 'Completed'])
            ->with('course.assignments')
            ->get();

        // Collect all assignment IDs to load submissions in a single query
        $assignmentIds = [];
        foreach ($enrollments as $enrollment) {
            foreach ($enrollment->course->assignments as $assignment) {
                $assignmentIds[] = $assignment->id;
            }
        }

        $allSubmissions = $studentId
            ? AssignmentSubmission::whereIn('assignment_id', $assignmentIds)
                ->where('student_id', $studentId)
                ->get()
                ->keyBy('assignment_id')
            : collect();

        $assignments = collect();
        foreach ($enrollments as $enrollment) {
            foreach ($enrollment->course->assignments as $assignment) {
                $assignment->enrollment = $enrollment;
                $assignment->submission = $allSubmissions->get($assignment->id);
                $assignments->push($assignment);
            }
        }

        return view('student.assignments.index', compact('assignments'));
    }

    /**
     * Show assignment detail and submission form.
     */
    public function show(Course $course, Assignment $assignment)
    {
        $user = auth()->user();

        if ($assignment->course_id !== $course->id) {
            abort(404);
        }

        // Verify enrollment
        $enrollment = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->firstOrFail();

        if (!$enrollment->canAccessContent()) {
            return redirect()->route('checkout.show', $course)
                ->with('warning', 'Please complete at least a 30% deposit to access assignments.');
        }

        $submission = AssignmentSubmission::where('assignment_id', $assignment->id)
            ->where('student_id', $user->student?->id)
            ->latest('submitted_at')
            ->first();

        return view('student.assignments.show', compact('course', 'assignment', 'submission'));
    }

    /**
     * Submit an assignment.
     */
    public function submit(Request $request, Course $course, Assignment $assignment)
    {
        $user = auth()->user();

        if ($assignment->course_id !== $course->id) {
            abort(404);
        }

        // Verify enrollment
        $enrollment = Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->firstOrFail();

        if (!$enrollment->canAccessContent()) {
            abort(403, 'Please complete at least a 30% deposit to submit assignments.');
        }

        $isLate = $assignment->due_date && now()->isAfter($assignment->due_date);
        if ($isLate && !$assignment->allow_late_submission) {
            return $this->refuse($request, 'Late submissions are not accepted for this assignment.');
        }

        $allowedTypes = $assignment->allowed_file_types
            ? explode(',', $assignment->allowed_file_types)
            : ['pdf', 'doc', 'docx', 'txt', 'jpg', 'jpeg', 'png'];
        $maxSizeKb = ($assignment->max_file_size_mb ?? 50) * 1024;

        $validated = $request->validate([
            'submission_text' => 'nullable|string|max:10000',
            'submission_file' => ['nullable', 'file', 'max:' . $maxSizeKb, 'mimes:' . implode(',', $allowedTypes)],
        ]);

        if (empty($validated['submission_text']) && !$request->hasFile('submission_file')) {
            return $this->refuse($request, 'Type your answer or attach a file, then press Submit.');
        }

        $studentId = $user->student?->id;
        if (!$studentId) {
            abort(403, 'Student record not found.');
        }

        // A second press, or "send again" after a slow upload, must not become a second attempt
        // (standards 18.1): the same answer within two minutes lands on the first one.
        $last = AssignmentSubmission::where('assignment_id', $assignment->id)->where('student_id', $studentId)
            ->latest('submitted_at')->first();
        $file = $request->file('submission_file');
        if ($last && $last->submitted_at && $last->submitted_at->gt(now()->subMinutes(2))
            && (string) $last->submission_text === (string) ($validated['submission_text'] ?? '')
            && ($file ? ($last->file_url && \Illuminate\Support\Facades\Storage::disk('local')->exists($last->file_url)
                    && md5(\Illuminate\Support\Facades\Storage::disk('local')->get($last->file_url)) === md5_file($file->getRealPath()))
                : !$last->file_url)) {
            return $this->done($request, $course, $assignment, 'Your work was already received. Nothing was sent twice.');
        }

        $fileUrl = null;
        if ($request->hasFile('submission_file')) {
            $file = $request->file('submission_file');
            $fileUrl = $file->store('assignment-submissions/' . $assignment->id, 'local');
        }

        DB::transaction(function () use ($assignment, $studentId, $validated, $fileUrl, $isLate) {
            $maxAttempt = AssignmentSubmission::where('assignment_id', $assignment->id)
                ->where('student_id', $studentId)
                ->lockForUpdate()
                ->max('attempt_number') ?? 0;

            AssignmentSubmission::create([
                'assignment_id' => $assignment->id,
                'student_id' => $studentId,
                'submission_text' => $validated['submission_text'] ?? null,
                'file_url' => $fileUrl,
                'submitted_at' => now(),
                'status' => $isLate ? 'Late' : 'Submitted',
                'is_late' => $isLate,
                'attempt_number' => $maxAttempt + 1,
            ]);
        });

        return $this->done($request, $course, $assignment, 'Your work was received. Your teacher will mark it.');
    }

    /** The upload-progress script (feedback.js, data-upload-progress) asks for JSON; a plain form gets a redirect. */
    private function done(Request $request, Course $course, Assignment $assignment, string $message)
    {
        $url = route('student.assignments.show', [$course, $assignment]);
        session()->flash('assignment_done', $message);
        if ($request->expectsJson()) {
            return response()->json(['redirect' => $url]);
        }

        return redirect($url);
    }

    private function refuse(Request $request, string $message)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return back()->withInput()->with('assignment_error', $message);
    }

    /**
     * Download a student's own submission.
     */
    public function downloadSubmission(Course $course, Assignment $assignment, AssignmentSubmission $submission)
    {
        if ($assignment->course_id !== $course->id) {
            abort(404);
        }

        if ($submission->assignment_id !== $assignment->id) {
            abort(404);
        }

        if ($submission->student_id !== auth()->user()->student?->id) {
            abort(403);
        }

        if (empty($submission->file_url)) {
            abort(404);
        }

        if (Storage::disk('local')->exists($submission->file_url)) {
            return Storage::disk('local')->download($submission->file_url);
        }

        if (str_starts_with($submission->file_url, '/storage/')) {
            $legacyPath = str_replace('/storage/', '', $submission->file_url);
            if (Storage::disk('public')->exists($legacyPath)) {
                return Storage::disk('public')->download($legacyPath);
            }
        }

        abort(404);
    }
}
