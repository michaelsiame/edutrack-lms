<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mark schedule: {{ $quiz->title }}</title>
<link rel="stylesheet" href="{{ asset('assets/css/inter-font.css') }}">
<style>
    body { font-family: Inter, system-ui, sans-serif; color: #0f172a; margin: 0; padding: 24px; background: #fff; }
    .bar { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
    .btn { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border-radius: 8px; border: 1px solid #1e3a8a; color: #1e3a8a; background: #fff; font: inherit; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; }
    .btn.primary { background: #1e3a8a; color: #fff; }
    .head { display: flex; gap: 16px; align-items: center; border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 16px; }
    .head img { height: 56px; width: auto; }
    h1 { font-size: 20px; margin: 0 0 4px; }
    .meta { font-size: 13px; color: #334155; margin: 0; }
    .summary { display: flex; flex-wrap: wrap; gap: 24px; font-size: 13px; margin: 0 0 16px; padding: 0; list-style: none; }
    .summary strong { display: block; font-size: 18px; font-variant-numeric: tabular-nums; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th, td { border: 1px solid #94a3b8; padding: 6px 8px; text-align: left; vertical-align: top; }
    th { background: #f1f5f9; }
    td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
    .fail { color: #b91c1c; font-weight: 600; }
    .muted { color: #475569; }
    .sign { display: flex; gap: 48px; margin-top: 40px; font-size: 13px; }
    .sign div { flex: 1; border-top: 1px solid #0f172a; padding-top: 4px; }
    @media print { .bar { display: none; } body { padding: 0; } @page { margin: 14mm; } }
</style>
</head>
<body>
<div class="bar">
    <a class="btn" href="{{ route('instructor.quizzes.show', $quiz) }}">Back to the quiz</a>
    <button type="button" class="btn primary" onclick="window.print()">Print</button>
    <a class="btn" href="{{ route('instructor.quizzes.mark-schedule', [$quiz, 'format' => 'csv']) }}">Download for Excel (CSV)</a>
</div>

<div class="head">
    <img src="{{ asset('assets/images/logo.png') }}" alt="EduTrack Computer Training College">
    <div>
        <h1>Mark schedule: {{ $quiz->title }}</h1>
        <p class="meta">{{ $quiz->course->title }}@if($quiz->available_from) · {{ $quiz->available_from->format('l j F Y') }}@endif · Out of {{ $totalMarks }} marks · Pass mark {{ rtrim(rtrim((string) $quiz->passing_score, '0'), '.') }}%</p>
        <p class="meta">Printed {{ now()->format('j F Y, H:i') }}</p>
    </div>
</div>

<ul class="summary">
    <li><strong>{{ $summary['written'] }} of {{ $summary['students'] }}</strong>wrote it</li>
    <li><strong>{{ $summary['passed'] }}</strong>passed</li>
    <li><strong>{{ $summary['average'] !== null ? $summary['average'].'%' : 'None yet' }}</strong>average</li>
    <li><strong>{{ $summary['highest'] !== null ? rtrim(rtrim(number_format($summary['highest'], 2), '0'), '.').'%' : 'None yet' }}</strong>highest</li>
    <li><strong>{{ $summary['lowest'] !== null ? rtrim(rtrim(number_format($summary['lowest'], 2), '0'), '.').'%' : 'None yet' }}</strong>lowest</li>
</ul>

@if($rows->isEmpty())
    <p>No students are on this course yet.</p>
@else
<table>
    <thead>
        <tr>
            <th class="num">No.</th>
            <th>Student number</th>
            <th>Name</th>
            <th class="num">Marks /{{ $totalMarks }}</th>
            <th class="num">Score</th>
            <th>Result</th>
            <th class="num">Minutes</th>
            <th class="num">Left the page</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $i => $r)
        <tr>
            <td class="num">{{ $i + 1 }}</td>
            <td>{{ $r['student_number'] }}</td>
            <td>{{ $r['name'] }}</td>
            <td class="num">{{ $r['marks'] ?? '' }}</td>
            <td class="num">{{ $r['score'] !== null ? rtrim(rtrim(number_format($r['score'], 2), '0'), '.').'%' : '' }}</td>
            <td class="{{ $r['result'] === 'Fail' ? 'fail' : ($r['score'] === null ? 'muted' : '') }}">{{ $r['result'] }}</td>
            <td class="num">{{ $r['minutes'] ?? '' }}</td>
            <td class="num">{{ $r['left_page'] }}@if($r['locked_out']) (submitted for leaving)@endif</td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

<div class="sign">
    <div>Lecturer</div>
    <div>Head of department</div>
    <div>Date</div>
</div>
</body>
</html>
