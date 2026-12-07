<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\SystemSetting;
use App\Services\CertificateService;
use App\Support\TevetaGrade;
use Carbon\Carbon;

class TranscriptController extends Controller
{
    /**
     * Preview the transcript in the browser.
     */
    public function preview()
    {
        $user = auth()->user();
        $data = $this->buildTranscriptData($user);
        return view('transcripts.preview', $data);
    }

    /**
     * Download the transcript as a PDF.
     */
    public function download()
    {
        return $this->pdfResponse(auth()->user());
    }

    /**
     * Admin: download any student's transcript, e.g. for a student taught in
     * class who never signs in.
     */
    public function forStudent(User $user)
    {
        return $this->pdfResponse($user);
    }

    protected function pdfResponse(User $user)
    {
        $data = $this->buildTranscriptData($user);

        $pdf = $this->generateTcpdf($data);

        $filename = 'Transcript_' . str_replace(' ', '_', $user->full_name) . '_' . Carbon::now()->format('Ymd') . '.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Build all transcript data from the database.
     */
    protected function buildTranscriptData($user): array
    {
        $student = $user->student;
        $studentId = $student?->id;

        $enrollments = Enrollment::where('user_id', $user->id)
            ->where(fn ($q) => $q->whereIn('enrollment_status', ['Completed', 'In Progress'])
                // A student marked in class may still be "Enrolled" while the marks go in
                ->orWhere(fn ($q) => $q->where('enrollment_status', 'Enrolled')->whereHas('moduleMarks')))
            ->with(['course', 'certificate', 'moduleMarks', 'course.modules.lessons', 'course.assignments.lesson', 'course.quizzes.lesson'])
            ->orderByRaw("CASE WHEN enrollment_status = 'Completed' THEN 0 ELSE 1 END")
            ->orderBy('enrolled_at', 'desc')
            ->get();

        $enrollmentData = [];
        $totalCredits = 0;
        $completedCount = 0;

        foreach ($enrollments as $enrollment) {
            $course = $enrollment->course;
            if (!$course) continue;

            $credits = $course->duration_weeks ?? 0;
            $totalCredits += $credits;

            $isCompleted = $enrollment->enrollment_status === 'Completed';
            if ($isCompleted) {
                $completedCount++;
            }

            // Lesson progress is not a mark: without a recorded grade there is no grade.
            $isGraded = $enrollment->final_grade !== null;
            $finalScore = (float) ($enrollment->final_grade ?? 0);
            if (!$isCompleted) {
                $grade = 'In Progress';
            } elseif ($isGraded) {
                $grade = TevetaGrade::for($finalScore);
            } else {
                $grade = 'Not graded';
            }

            $courseModules = $course->modules->sortBy('display_order')->values();
            $moduleCount = $courseModules->count();
            $moduleCredits = $moduleCount > 0 ? round($credits / $moduleCount, 1) : $credits;

            // Map each module id to a display code (M01, M02, …) in order.
            $moduleCodeById = [];
            foreach ($courseModules as $i => $module) {
                $moduleCodeById[$module->id] = 'M' . str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            }

            $sheetMarks = $enrollment->moduleMarks->keyBy('module_id');
            if ($sheetMarks->isNotEmpty()) {
                // Marked in class: one row per module, from the course mark sheet
                $modules = [];
                foreach ($courseModules as $module) {
                    $mark = $sheetMarks->get($module->id);
                    $score = $mark ? round((float) $mark->score, 1) : null;
                    $modules[] = [
                        'code' => $moduleCodeById[$module->id],
                        'title' => $module->title,
                        'type' => 'Module',
                        'score' => $score ?? '-',
                        'max' => 100,
                        'percentage' => $score !== null ? $score . '%' : '-',
                        'grade' => $score !== null ? TevetaGrade::for($score) : '-',
                        'credits' => $moduleCredits,
                    ];
                }
            } else {
                // Build assessment rows from EVERY assignment and quiz in the course
                // (not only lesson-linked ones), using the BEST score per item so the
                // breakdown reconciles with the weighted final grade.
                $rowsByCode = [];          // code => [rows]
                $assessedModuleIds = [];   // module ids that have at least one assessment

                $codeFor = function ($lesson) use ($moduleCodeById) {
                    $modId = $lesson?->module_id;
                    return ($modId && isset($moduleCodeById[$modId])) ? $moduleCodeById[$modId] : 'GEN';
                };

                foreach ($course->assignments as $assignment) {
                    $submission = $studentId
                        ? $assignment->submissions()
                            ->where('student_id', $studentId)
                            ->whereNotNull('points_earned')
                            ->orderByDesc('points_earned')
                            ->first()
                        : null;
                    $has = $submission !== null;
                    $max = $assignment->max_points ?: 100;
                    $pct = $has && $max > 0 ? round(($submission->points_earned / $max) * 100, 1) : 0;
                    $code = $codeFor($assignment->lesson);
                    if ($code !== 'GEN') { $assessedModuleIds[$assignment->lesson->module_id] = true; }
                    $prefix = $assignment->lesson?->title ? $assignment->lesson->title . ' — ' : '';
                    $rowsByCode[$code][] = [
                        'code' => $code,
                        'title' => $prefix . $assignment->title,
                        'type' => 'Assignment',
                        'score' => $has ? round($submission->points_earned, 1) : '-',
                        'max' => $max,
                        'percentage' => $has ? $pct . '%' : '-',
                        'grade' => $has ? TevetaGrade::for($pct) : '-',
                        'credits' => '-',
                    ];
                }

                foreach ($course->quizzes as $quiz) {
                    $attempt = $studentId
                        ? $quiz->attempts()
                            ->where('student_id', $studentId)
                            ->whereIn('status', ['Graded', 'Submitted'])
                            ->orderByDesc('score')
                            ->first()
                        : null;
                    $has = $attempt !== null;
                    $pct = $has ? round($attempt->score, 1) : 0;
                    $code = $codeFor($quiz->lesson);
                    if ($code !== 'GEN') { $assessedModuleIds[$quiz->lesson->module_id] = true; }
                    $prefix = $quiz->lesson?->title ? $quiz->lesson->title . ' — ' : '';
                    $rowsByCode[$code][] = [
                        'code' => $code,
                        'title' => $prefix . $quiz->title,
                        'type' => $quiz->quiz_type ?? 'Quiz',
                        'score' => $has ? round($attempt->score, 1) : '-',
                        'max' => 100,
                        'percentage' => $has ? $pct . '%' : '-',
                        'grade' => $has ? TevetaGrade::for($pct) : '-',
                        'credits' => '-',
                    ];
                }

                // Modules with no assessments at all: show a completion/progress row.
                foreach ($courseModules as $module) {
                    if (isset($assessedModuleIds[$module->id])) {
                        continue;
                    }
                    $lessonProgress = $studentId
                        ? \App\Models\LessonProgress::where('enrollment_id', $enrollment->id)
                            ->whereIn('lesson_id', $module->lessons->pluck('id'))
                            ->get()
                        : collect();
                    $completedLessons = $lessonProgress->where('status', 'Completed')->unique('lesson_id')->count();
                    $totalLessons = $module->lessons->count();
                    $progress = $totalLessons > 0 ? min(100, round(($completedLessons / $totalLessons) * 100, 1)) : 0;
                    // Lessons finished, not a mark, so no grade for these rows.
                    $grade = $progress >= 100 ? 'Done' : '-';

                    $rowsByCode[$moduleCodeById[$module->id]][] = [
                        'code' => $moduleCodeById[$module->id],
                        'title' => $module->title,
                        'type' => 'Module',
                        'score' => $progress,
                        'max' => 100,
                        'percentage' => $progress . '%',
                        'grade' => $grade,
                        'credits' => $moduleCredits,
                    ];
                }

                // Flatten in module order, with non-module (GEN) assessments last.
                $modules = [];
                foreach ($courseModules as $module) {
                    $code = $moduleCodeById[$module->id];
                    if (!empty($rowsByCode[$code])) {
                        $modules = array_merge($modules, $rowsByCode[$code]);
                    }
                }
                if (!empty($rowsByCode['GEN'])) {
                    $modules = array_merge($modules, $rowsByCode['GEN']);
                }

            }

            $enrollmentData[] = [
                'course_code' => $this->generateCourseCode($course->id),
                'course_title' => $course->title,
                'level' => $course->level,
                'credits' => $credits,
                'enrolled_at' => $enrollment->enrolled_at?->format('F Y') ?? 'N/A',
                'completion_date' => $enrollment->completion_date?->format('F Y') ?? 'In Progress',
                'status' => $enrollment->enrollment_status,
                'final_grade' => $grade,
                'final_score' => $isGraded ? round($finalScore, 1) . '%' : '-',
                'certificate_number' => $enrollment->certificate?->certificate_number ?? null,
                'assessments' => $modules,
            ];
        }

        return [
            'user' => $user,
            'student_name' => $user->full_name,
            'student_number' => $user->student?->student_number ?: $this->generateStudentNumber($user),
            'national_id' => $user->national_id ?? 'Not on record',
            'date_of_birth' => $user->date_of_birth ?? 'Not on record',
            'email' => $user->email,
            'phone' => $user->phone ?? 'N/A',
            'issue_date' => Carbon::now()->format('F d, Y'),
            'transcript_ref' => 'TRX-' . Carbon::now()->format('Ymd') . '-' . str_pad((string) $user->id, 4, '0', STR_PAD_LEFT),
            'total_courses' => $enrollments->count(),
            'completed_courses' => $completedCount,
            'total_credits' => $totalCredits,
            'enrollments' => $enrollmentData,
            'institution_name' => SystemSetting::get('institution_name', 'EduTrack Computer Training College'),
            'institution_address' => SystemSetting::get('site_address', 'Kalomo, Zambia'),
            'teveta_reg' => SystemSetting::get('teveta_registration_number', 'TVA/2064'),
        ];
    }

    /**
     * Generate a course code from the course ID.
     */
    protected function generateCourseCode(int $courseId): string
    {
        return 'ECTC-' . str_pad((string) $courseId, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Generate a student number.
     */
    protected function generateStudentNumber($user): string
    {
        $certService = new CertificateService();
        // Re-use the logic or create a simple one
        $yearSuffix = substr(date('Y'), -2);
        if ($user->national_id) {
            $numberPart = preg_replace('/[^0-9]/', '', $user->national_id);
            if (strlen($numberPart) > 6) $numberPart = substr($numberPart, -6);
        } else {
            $numberPart = str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
        }
        return $yearSuffix . 'Edu' . $numberPart;
    }

    /**
     * Generate a TCPDF transcript.
     */
    protected function generateTcpdf(array $data): string
    {
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Edutrack LMS');
        $pdf->SetAuthor($data['institution_name']);
        $pdf->SetTitle('Academic Transcript - ' . $data['student_name']);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(12, 12, 12);
        $pdf->setCellPaddings(1.6, 0, 1.6, 0);
        $pdf->SetAutoPageBreak(true, 12);
        $pdf->AddPage();

        $navy = [27, 58, 107];
        $lightGray = [247, 250, 252];
        $borderGray = [226, 232, 240];

        // ===== HEADER =====
        $logoPath = public_path('assets/images/logo.png');
        $hasLogo = is_file($logoPath);
        $headerY = $pdf->GetY();

        if ($hasLogo) {
            // Logo on the left
            $pdf->Image($logoPath, 12, $headerY, 0, 18);
            $pdf->SetXY(38, $headerY + 1);
        } else {
            $pdf->SetXY(12, $headerY);
        }

        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->SetTextColor(...$navy);
        $pdf->Cell(0, 8, $data['institution_name'], 0, 1, 'L');
        $pdf->SetX($hasLogo ? 38 : 12);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->Cell(0, 5, $data['institution_address'], 0, 1, 'L');
        $pdf->SetX($hasLogo ? 38 : 12);
        $pdf->Cell(0, 5, 'TEVETA Reg: ' . $data['teveta_reg'], 0, 1, 'L');

        $pdf->SetDrawColor(...$navy);
        $pdf->SetLineWidth(0.8);
        $lineY = max($pdf->GetY(), $headerY + 20) + 2;
        $pdf->Line(12, $lineY, 198, $lineY);
        $pdf->SetY($lineY + 4);

        // ===== TITLE =====
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(...$navy);
        $pdf->Cell(0, 8, 'OFFICIAL ACADEMIC TRANSCRIPT', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->Cell(0, 4, 'This document certifies the academic record of the named student', 0, 1, 'C');
        $pdf->Ln(4);

        // ===== STUDENT INFO =====
        $pdf->SetFillColor(...$lightGray);
        $pdf->SetDrawColor(...$borderGray);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(...$navy);

        $infoRows = [
            ['Student Name:', $data['student_name'], 'Student Number:',
             $data['student_number']],
            ['NRC Number:', $data['national_id'], 
            'Date of Birth:', $data['date_of_birth']],
            ['Email:', $data['email'], 
            'Phone:', $data['phone']],
            ['Date of Issue:',
             $data['issue_date'], 
             'Transcript Ref:', 
             $data['transcript_ref']],
        ];

        foreach ($infoRows as $row) {

            // First label
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetTextColor(...$navy);
            $pdf->Cell(30, 6, $row[0], 0, 0, 'L');

            // First value
            $pdf->SetFont('helvetica', '', 9);
            $pdf->SetTextColor(30, 30, 30);
            $pdf->Cell(65, 6, $row[1], 0, 0, 'L');

            // Second label
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetTextColor(...$navy);
            $pdf->Cell(30, 6, $row[2], 0, 0, 'L');

            // Second value
            $pdf->SetFont('helvetica', '', 9);
            $pdf->SetTextColor(30, 30, 30);
            $pdf->Cell(0, 6, $row[3], 0, 1, 'L');
        }
        $pdf->Ln(3);

        // ===== SUMMARY BAR =====
        $pdf->SetFillColor(...$navy);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont('helvetica', 'B', 10);
        $summaryItems = [
            'Total Courses: ' . $data['total_courses'],
            'Completed: ' . $data['completed_courses'],
            'Duration: ' . $data['total_credits'] . ' weeks',
        ];
        $cellW = 176 / count($summaryItems);
        foreach ($summaryItems as $item) {
            $pdf->Cell($cellW, 8, $item, 0, 0, 'C', true);
        }
        $pdf->Ln(10);

        // ===== COURSE SECTIONS =====
        $pdf->SetTextColor(0, 0, 0);
        foreach ($data['enrollments'] as $enrollment) {
            // Course header
            $pdf->SetFillColor(42, 74, 122);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->Cell(140, 7, $enrollment['course_code'] . ' — ' . $enrollment['course_title'], 0, 0, 'L', true);
            $pdf->Cell(36, 7, 'Level: ' . $enrollment['level'] . ' | ' . $enrollment['credits'] . ' weeks', 0, 1, 'R', true);

            // Meta bar
            $pdf->SetFillColor(237, 242, 247);
            $pdf->SetTextColor(80, 80, 80);
            $pdf->SetFont('helvetica', '', 8);
            $meta = 'Enrolled: ' . $enrollment['enrolled_at'] . ' | Completed: ' . $enrollment['completion_date'] . ' | Status: ' . $enrollment['status'];
            if ($enrollment['certificate_number']) {
                $meta .= ' | Cert: ' . $enrollment['certificate_number'];
            }
            $pdf->Cell(176, 6, $meta, 'LR', 1, 'L', true);

            // Assessment table
            $pdf->SetFillColor(...$navy);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('helvetica', 'B', 8);
            $cols = [18, 64, 22, 18, 18, 16, 20];
            $headers = ['Code', 'Module / Assessment', 'Type', 'Score', 'Max', '%', 'Grade'];
            foreach ($headers as $i => $h) {
                $pdf->Cell($cols[$i], 7, $h, 1, 0, 'C', true);
            }
            $pdf->Ln();

            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('helvetica', '', 8);
            $fill = false;
            foreach ($enrollment['assessments'] as $assessment) {
                if ($fill) {
                    $pdf->SetFillColor(250, 251, 252);
                } else {
                    $pdf->SetFillColor(255, 255, 255);
                }
                $pdf->Cell($cols[0], 6.5, $assessment['code'], 1, 0, 'C', true);
                $pdf->Cell($cols[1], 6.5, $assessment['title'], 1, 0, 'L', true);
                $pdf->Cell($cols[2], 6.5, $assessment['type'], 1, 0, 'L', true);
                $pdf->Cell($cols[3], 6.5, $assessment['score'], 1, 0, 'C', true);
                $pdf->Cell($cols[4], 6.5, $assessment['max'], 1, 0, 'C', true);
                $pdf->Cell($cols[5], 6.5, $assessment['percentage'], 1, 0, 'C', true);

                $grade = $assessment['grade'];
                $gradeColor = match ($grade) {
                    'Distinction' => [39, 103, 73],
                    'Merit' => [47, 133, 90],
                    'Credit', 'Pass' => [192, 86, 33],
                    'Fail' => [197, 48, 48],
                    default => [0, 0, 0],
                };
                $pdf->SetTextColor(...$gradeColor);
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->Cell($cols[6], 6.5, $grade, 1, 0, 'C', true);
                $pdf->SetTextColor(0, 0, 0);
                $pdf->SetFont('helvetica', '', 8);
                $pdf->Ln();
                $fill = !$fill;
            }

            // Course footer
            $pdf->SetFillColor(...$lightGray);
            $pdf->SetFont('helvetica', 'B', 9);
            $footerText = $enrollment['status'] === 'Completed'
                ? 'Final Grade: ' . $enrollment['final_grade'] . ' (' . $enrollment['final_score'] . ')'
                : 'Status: ' . $enrollment['status'] . ' (' . $enrollment['final_score'] . ')';
            $pdf->Cell(176, 7, $footerText, 1, 0, 'L', true);
            $pdf->SetTextColor(0, 0, 0);
            $pdf->Ln(10);
        }

        // ===== GRADING SCALE =====
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(...$navy);
        $pdf->Cell(0, 6, 'GRADING SCALE (TEVETA)', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(0, 0, 0);
        foreach (TevetaGrade::scale() as [$grade, $range]) {
            $pdf->Cell(45, 6, $grade, 1, 0, 'C');
            $pdf->Cell(45, 6, $range, 1, 1, 'C');
        }
        $pdf->Ln(6);

        // ===== FOOTER =====
        $pdf->SetDrawColor(...$navy);
        $pdf->SetLineWidth(0.5);
        $pdf->Line(12, $pdf->GetY(), 198, $pdf->GetY());
        $pdf->Ln(3);
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->MultiCell(120, 4, "This transcript is an official record of academic achievement issued by {$data['institution_name']}. It certifies that the above-named student has completed the listed modules and assessments to the standard indicated.", 0, 'L');
        $pdf->SetFont('helvetica', '', 7);
        $pdf->Cell(0, 4, 'Transcript Ref: ' . $data['transcript_ref'], 0, 1, 'L');

        // ===== SIGNATURE (the Director, as on the certificate and letters) =====
        $sig = public_path('assets/images/cert-signatures/director-signature.png');
        $pdf->Ln(6);
        if (is_file($sig)) {
            if ($pdf->GetY() + 26 > $pdf->getPageHeight() - 12) {
                $pdf->AddPage();
            }
            [$pxW, $pxH] = getimagesize($sig);
            $h = 13.0;
            $pdf->Image($sig, 12, $pdf->GetY(), $h * $pxW / $pxH, $h, 'PNG', '', '', false, 300);
            $pdf->SetY($pdf->GetY() + $h + 1);
        }
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(12, $pdf->GetY(), 72, $pdf->GetY());
        $pdf->Ln(1);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Cell(0, 5, 'Director', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->Cell(0, 4, $data['institution_name'], 0, 1, 'L');

        return $pdf->Output('', 'S');
    }
}
