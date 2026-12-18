@extends('layouts.dashboard')

@section('title', $quiz->title . ' - Edutrack LMS')
@section('page_title', $quiz->title)

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/student-design.css') }}?v={{ filemtime(public_path('assets/css/student-design.css')) }}">
<style>
    .od-option {
        display: flex;
        align-items: center;
        padding: 14px;
        border-radius: 10px;
        border: 1px solid var(--od-border);
        background: var(--od-surface);
        cursor: pointer;
        transition: all 0.2s ease;
    }
    .od-option:hover {
        border-color: var(--od-navy);
        background: var(--od-navy-soft);
    }
    .od-option input {
        margin-right: 12px;
        accent-color: var(--od-navy);
    }
    .exam-protected .question-card h3, .exam-protected .od-option span { -webkit-user-select: none; user-select: none; }
    @media print { .exam-protected { display: none !important; } }
    .od-progress-bar {
        height: 6px;
        background: var(--od-fg-soft);
        border-radius: 999px;
        overflow: hidden;
    }
    .od-progress-bar-fill {
        height: 100%;
        background: var(--od-navy);
        border-radius: 999px;
        transition: width 0.3s ease;
    }
</style>
@endpush

@section('content')
@php
    $preview = $preview ?? false;
    $total = $questions->count();
    $passMark = rtrim(rtrim((string) ($quiz->passing_score ?? 60), '0'), '.');
@endphp
<div class="od-page -m-4 md:-m-6 lg:-m-8 p-4 md:p-6 lg:p-8 min-h-full">
    @if($preview)
        <div class="od-card mb-4" role="status" style="border-color: var(--od-navy);">
            <p class="text-sm" style="color: var(--od-fg);"><strong>Staff preview.</strong> This is what students see. Nothing you do here is saved or counted, and the dates do not apply. Submit to see your mark and which answers were right.</p>
            <a href="{{ route('instructor.quizzes.show', $quiz) }}" class="inline-flex items-center min-h-[44px] text-sm font-medium" style="color: var(--od-navy);">Back to the quiz</a>
        </div>
    @elseif(!$quiz->exam_mode)
        <x-back-link route="enrollments.show" :routeParams="[$quiz->course]" label="Back to Course" class="mb-4" variant="od" />
    @endif

    {{-- Phone: timer and progress stay pinned at the top while scrolling --}}
    <div class="lg:hidden sticky -top-4 md:-top-6 z-30 -mx-4 md:-mx-6 px-4 md:px-6 py-2 mb-4 flex items-center justify-between gap-3" style="background: var(--od-surface); border-bottom: 1px solid var(--od-border);">
        <span class="text-sm" style="color: var(--od-fg);"><span class="js-answered od-num font-semibold">0</span> of {{ $total }} answered <span class="js-saved block text-xs" style="color: var(--od-fg-soft);" aria-live="polite"></span></span>
        @if($quiz->time_limit_minutes)
            <span class="inline-flex items-center gap-2 text-base font-bold tabular-nums od-num js-timer" style="color: var(--od-danger);" aria-label="Time remaining">
                <i class="fas fa-clock text-sm" aria-hidden="true"></i><span>{{ floor($remainingSeconds / 60) }}:{{ str_pad($remainingSeconds % 60, 2, '0', STR_PAD_LEFT) }}</span>
            </span>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-[minmax(0,1fr)_22rem] items-start">
        <div class="min-w-0 space-y-5">
            <div class="od-card">
                <p class="od-meta mb-1">{{ $quiz->course->title }} &bull; {{ $total }} questions &bull; Pass mark {{ $passMark }}%</p>
                <h1 class="od-h2">{{ $quiz->title }}</h1>
                @if($quiz->description)
                    <p class="od-lead mt-2" style="margin-left: 0; max-width: 70ch;">{{ $quiz->description }}</p>
                @endif
            </div>

            @if($quiz->exam_mode)
                <div class="od-card" id="exam-rules" style="border-color: var(--od-danger);">
                    <h2 class="text-base font-semibold mb-1" style="color: var(--od-fg);">Exam rules</h2>
                    <p class="text-sm max-w-[70ch]" style="color: var(--od-fg);">Stay on this page until you submit. If you switch to another tab or app, you get a warning. You have {{ \App\Models\Quiz::EXAM_WARNINGS }} warnings. The next time you leave, your exam is submitted with the answers you have so far. Copying and pasting are switched off. You can submit once.</p>
                </div>
            @endif

            <form action="{{ $preview ? route('instructor.quizzes.preview.check', $quiz) : route('student.quizzes.submit', $quiz) }}" method="POST" id="quiz-form" class="space-y-5{{ $quiz->exam_mode ? ' exam-protected' : '' }}">
                @csrf
                @unless($preview)
                    <input type="hidden" name="attempt_id" value="{{ $attempt->id }}">
                @endunless

                @foreach($questions as $index => $question)
                    <div class="od-card question-card relative scroll-mt-20" id="q-{{ $index + 1 }}" data-index="{{ $index }}">
                        <div class="flex items-start gap-3 mb-4">
                            <span class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center font-semibold text-sm od-num" style="background: var(--od-navy-soft); color: var(--od-navy);">{{ $index + 1 }}</span>
                            <div class="min-w-0">
                                <h3 class="text-base font-medium pt-1 leading-relaxed" style="color: var(--od-fg);">{{ $question->question_text }}</h3>
                                <p class="od-meta mt-1">{{ $question->points }} {{ $question->points == 1 ? 'mark' : 'marks' }}</p>
                            </div>
                        </div>

                        <div class="sm:ml-11">
                            @if($question->question_type === 'Multiple Choice')
                                <div class="grid gap-2.5 md:grid-cols-2">
                                    @foreach($question->options as $option)
                                        <label class="od-option">
                                            <input type="radio" name="answers[{{ $question->question_id }}]" value="{{ $option->id }}">
                                            <span class="text-sm" style="color: var(--od-fg);">{{ $option->option_text }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            @elseif($question->question_type === 'True/False')
                                <div class="grid gap-2.5 md:grid-cols-2">
                                    @foreach($question->options as $option)
                                        <label class="od-option">
                                            <input type="radio" name="answers[{{ $question->question_id }}]" value="{{ $option->option_text }}">
                                            <span class="text-sm" style="color: var(--od-fg);">{{ $option->option_text }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            @elseif($question->question_type === 'Short Answer' || $question->question_type === 'Fill in Blank')
                                <label class="sr-only" for="a-{{ $question->question_id }}">Your answer to question {{ $index + 1 }}</label>
                                <input type="text" id="a-{{ $question->question_id }}" name="answers[{{ $question->question_id }}]" autocomplete="off" autocapitalize="off" spellcheck="false" class="block w-full md:max-w-md rounded-xl border p-3.5 shadow-sm" style="font-size: 16px; border-color: var(--od-border); background: var(--od-surface); color: var(--od-fg);" placeholder="Type one word or term">
                            @elseif($question->question_type === 'Essay')
                                <textarea name="answers[{{ $question->question_id }}]" rows="6" class="block w-full rounded-xl border p-3.5 shadow-sm resize-y" style="font-size: 16px; border-color: var(--od-border); background: var(--od-surface); color: var(--od-fg);" placeholder="Write your answer here"></textarea>
                            @endif
                        </div>
                    </div>
                @endforeach

                <div class="od-card lg:hidden">
                    <p class="text-sm mb-3" style="color: var(--od-fg);"><span class="js-answered od-num font-semibold">0</span> of {{ $total }} answered. Check your answers before you submit. You can submit once.</p>
                    <button type="submit" class="od-btn od-btn-navy od-btn-lg w-full justify-center" style="min-height: 48px;">
                        <i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $quiz->exam_mode ? 'Submit exam' : 'Submit quiz' }}
                    </button>
                </div>
            </form>
        </div>

        {{-- Computer: side panel stays in view --}}
        <aside class="hidden lg:block sticky top-4 space-y-4" aria-label="Exam progress">
            @if($quiz->time_limit_minutes)
                <div id="timer-card" class="od-card">
                    <p class="text-xs font-medium uppercase tracking-wide" style="color: var(--od-danger);">Time left</p>
                    <p id="timer" class="text-3xl font-bold tabular-nums od-num js-timer" style="color: var(--od-danger);" data-seconds="{{ $remainingSeconds }}"><span>{{ floor($remainingSeconds / 60) }}:{{ str_pad($remainingSeconds % 60, 2, '0', STR_PAD_LEFT) }}</span></p>
                </div>
            @endif

            <div class="od-card">
                <div class="flex items-center justify-between text-sm mb-2" style="color: var(--od-fg);">
                    <span><span class="js-answered od-num font-semibold" id="current-q">0</span> of {{ $total }} answered <span class="js-saved block text-xs" style="color: var(--od-fg-soft);" aria-live="polite"></span></span>
                </div>
                <div class="od-progress-bar mb-4"><div id="quiz-progress" class="od-progress-bar-fill" style="width: 0%"></div></div>
                <p class="od-meta mb-2">Go to a question</p>
                <nav class="grid grid-cols-6 gap-1.5" aria-label="Questions">
                    @foreach($questions as $index => $question)
                        <a href="#q-{{ $index + 1 }}" class="js-qnav flex items-center justify-center h-9 rounded-md text-xs font-semibold od-num" data-index="{{ $index }}" style="border: 1px solid var(--od-border); color: var(--od-fg);" aria-label="Question {{ $index + 1 }}">{{ $index + 1 }}</a>
                    @endforeach
                </nav>
                <p class="od-meta mt-2">Filled squares are answered.</p>
            </div>

            @if($quiz->exam_mode)
                <div class="od-card" id="exam-warning-count">
                    <p class="text-sm font-medium" style="color: var(--od-danger);">Warnings used: <span id="exam-leaves" class="od-num">{{ $preview ? 0 : min((int) $attempt->leave_count, \App\Models\Quiz::EXAM_WARNINGS) }}</span> of {{ \App\Models\Quiz::EXAM_WARNINGS }}</p>
                </div>
            @endif

            <button type="submit" form="quiz-form" class="od-btn od-btn-navy od-btn-lg w-full justify-center" style="min-height: 48px;">
                <i class="fas fa-paper-plane" aria-hidden="true"></i> {{ $quiz->exam_mode ? 'Submit exam' : 'Submit quiz' }}
            </button>
        </aside>
    </div>
</div>

<div id="blank-dialog" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="background: rgba(15, 23, 42, .6);" role="alertdialog" aria-modal="true" aria-labelledby="blank-dialog-title" aria-describedby="blank-dialog-text">
    <div class="od-card max-w-md w-full">
        <h2 id="blank-dialog-title" class="text-lg font-semibold mb-2" style="color: var(--od-fg);">Some questions have no answer</h2>
        <p id="blank-dialog-text" class="text-sm mb-4" style="color: var(--od-fg);"></p>
        <div class="flex flex-wrap gap-2">
            <button type="button" id="blank-dialog-back" class="od-btn od-btn-primary" style="min-height: 44px;">Go to the first one</button>
            <button type="button" id="blank-dialog-submit" class="od-btn" style="min-height: 44px;">Submit anyway</button>
        </div>
    </div>
</div>

{{-- Shown from the moment the answers are sent until the result page opens. Students used to see only the
     browser's own spinner, tapped again, and the timer kept re-sending, so it looked like it never finished. --}}
<div id="sending-screen" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="background: rgba(15, 23, 42, .7);" role="alertdialog" aria-modal="true" aria-labelledby="sending-title" aria-describedby="sending-text">
    <div class="od-card max-w-md w-full text-center">
        <div class="mx-auto mb-4 h-10 w-10 rounded-full animate-spin" style="border: 4px solid var(--od-border); border-top-color: var(--od-navy);" aria-hidden="true"></div>
        <h2 id="sending-title" class="text-lg font-semibold mb-2" style="color: var(--od-fg);">Sending your answers</h2>
        <p id="sending-text" class="text-sm" style="color: var(--od-fg);">Stay on this page. Your result opens here when it is done.</p>
        <p id="sending-slow" class="text-sm mt-3 hidden" style="color: var(--od-muted);"></p>
        <button type="button" id="sending-again" class="od-btn od-btn-primary mt-4 hidden" style="min-height: 44px;">Send again</button>
    </div>
</div>

@if($quiz->exam_mode)
<div id="exam-dialog" class="fixed inset-0 z-50 hidden items-center justify-center p-4" style="background: rgba(15, 23, 42, .6);" role="alertdialog" aria-modal="true" aria-labelledby="exam-dialog-title">
    <div class="od-card max-w-md w-full">
        <h2 id="exam-dialog-title" class="text-lg font-semibold mb-2" style="color: var(--od-fg);">You left the exam page</h2>
        <p id="exam-dialog-text" class="text-sm mb-4" style="color: var(--od-fg);"></p>
        <button type="button" id="exam-dialog-ok" class="od-btn od-btn-primary" style="min-height: 44px;">Back to my exam</button>
    </div>
</div>
@endif

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const timerEls = document.querySelectorAll('.js-timer span');
    const timerCard = document.getElementById('timer-card');
    const form = document.getElementById('quiz-form');
    const quizId = {{ $quiz->id }};
    const attemptId = {{ $preview ?? false ? 0 : $attempt->id }};
    const storageKey = ({{ ($preview ?? false) ? 'true' : 'false' }} ? 'quiz_preview_' + quizId : 'quiz_draft_' + quizId + '_' + attemptId);
    let submitting = false;
    let sent = false;          // the answers have gone: nothing may send them again except "Send again"
    let timerHandle = null;

    // Timer
    @if($remainingSeconds)
    let totalSeconds = {{ (int) $remainingSeconds }};
    function updateTimer() {
        if (totalSeconds <= 0) {
            // Stop the clock: it used to call submit every second from here on, restarting the send each time.
            clearInterval(timerHandle);
            sendNow('Time is up. Sending your answers.');
            return;
        }
        totalSeconds--;
        const m = Math.floor(totalSeconds / 60);
        const s = totalSeconds % 60;
        timerEls.forEach(el => el.textContent = m + ':' + s.toString().padStart(2, '0'));
        if (totalSeconds < 60 && timerCard) {
            timerCard.style.animation = 'pulse 1s infinite';
        }
    }
    timerHandle = setInterval(updateTimer, 1000);
    @endif

    // Progress tracking
    const progressBar = document.getElementById('quiz-progress');
    const totalQuestions = {{ $questions->count() }};

    function cardHasAnswer(card) {
        const inputs = card.querySelectorAll('input[type="radio"]:checked, input[type="text"], textarea');
        return Array.from(inputs).some(i => i.checked || (i.value && i.value.trim()));
    }

    /** Numbers of the questions still without an answer, as shown on the page (1, 2, 3...). */
    function blankQuestions() {
        return Array.from(document.querySelectorAll('.question-card'))
            .filter(card => !cardHasAnswer(card))
            .map(card => parseInt(card.dataset.index, 10) + 1);
    }

    function updateProgress() {
        let answered = 0;
        document.querySelectorAll('.question-card').forEach((card) => {
            const hasAnswer = cardHasAnswer(card);
            if (hasAnswer) answered++;
            const nav = document.querySelector('.js-qnav[data-index="' + card.dataset.index + '"]');
            if (nav) {
                nav.style.background = hasAnswer ? 'var(--od-navy)' : '';
                nav.style.color = hasAnswer ? '#fff' : 'var(--od-fg)';
                nav.style.borderColor = hasAnswer ? 'var(--od-navy)' : 'var(--od-border)';
            }
        });
        if (progressBar) progressBar.style.width = (answered / totalQuestions * 100) + '%';
        document.querySelectorAll('.js-answered').forEach(el => el.textContent = answered);
    }

    form.addEventListener('change', updateProgress);
    form.addEventListener('input', updateProgress);

    // Auto-save to localStorage every 30 seconds
    function saveDraft() {
        const data = {};
        const formData = new FormData(form);
        for (let [key, value] of formData.entries()) {
            if (key.startsWith('answers[')) {
                data[key] = value;
            }
        }
        localStorage.setItem(storageKey, JSON.stringify(data));
        localStorage.setItem(storageKey + '_time', new Date().toISOString());
    }

    function restoreDraft() {
        const saved = localStorage.getItem(storageKey);
        if (!saved) return;
        try {
            const data = JSON.parse(saved);
            const savedTime = localStorage.getItem(storageKey + '_time');
            for (let key in data) {
                const input = form.querySelector('[name="' + key + '"]');
                if (input) {
                    if (input.type === 'radio') {
                        const radio = form.querySelector('[name="' + key + '"][value="' + data[key] + '"]');
                        if (radio) radio.checked = true;
                    } else {
                        input.value = data[key];
                    }
                }
            }
            updateProgress();
            const notice = document.createElement('div');
            notice.className = 'mb-4 p-3 rounded-lg text-sm flex items-center justify-between';
            notice.style.cssText = 'background: var(--od-navy-soft); border: 1px solid color-mix(in oklch, var(--od-navy) 20%, transparent); color: var(--od-navy);';
            notice.innerHTML = '<span><i class="fas fa-info-circle mr-1"></i>Your previous answers have been restored from ' + new Date(savedTime).toLocaleTimeString() + '.</span><button type="button" class="font-medium hover:opacity-70" onclick="this.parentElement.remove();">Dismiss</button>';
            form.parentElement.insertBefore(notice, form);
        } catch (e) {
            console.error('Failed to restore quiz draft', e);
        }
    }

    // Save to the server as the student goes, so a phone that loses its copy, or a page reopened
    // after the time ran out, still has every answer counted (18 Dec 2026: an exam arrived blank).
    const saveUrl = {!! json_encode($preview ?? false ? null : route('student.quizzes.save', [$quiz, $attempt])) !!};
    let serverTimer = null;
    let lastSent = '';
    function answersBody() {
        const body = new FormData();
        body.append('_token', document.querySelector('input[name=_token]').value);
        for (const [key, value] of new FormData(form).entries()) {
            if (key.startsWith('answers[')) body.append(key, value);
        }
        return body;
    }
    function bodyKey(body) {
        return JSON.stringify([...body.entries()].filter(([k]) => k !== '_token'));
    }
    function showSaved(text) {
        document.querySelectorAll('.js-saved').forEach(el => el.textContent = text);
    }
    function saveToServer(force) {
        if (!saveUrl || sent) return;
        const body = answersBody();
        const key = bodyKey(body);
        if (!force && key === lastSent) return;
        fetch(saveUrl, { method: 'POST', body, headers: { 'Accept': 'application/json' }, credentials: 'same-origin', keepalive: true })
            .then(r => r.ok ? r.json() : null)
            .then(d => {
                if (d && d.saved) { lastSent = key; showSaved('Saved at ' + d.at); }
                else showSaved('Not saved yet. Keep going; we will try again.');
            })
            .catch(() => showSaved('Not saved yet. Check your data or Wi-Fi.'));
    }
    function queueServerSave() {
        clearTimeout(serverTimer);
        serverTimer = setTimeout(() => saveToServer(false), 1500);
    }
    form.addEventListener('change', () => { saveDraft(); queueServerSave(); });
    form.addEventListener('input', queueServerSave);
    // Leaving the page (another app, screen off): send what there is straight away.
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden' && saveUrl && !sent) {
            const body = answersBody();
            if (bodyKey(body) !== lastSent && navigator.sendBeacon(saveUrl, body)) lastSent = bodyKey(body);
        }
    });

    restoreDraft();
    // Answers brought back from this phone go to the server too.
    saveToServer(true);
    setInterval(saveDraft, 30000);
    setInterval(() => saveToServer(false), 30000);

    function finishSubmit() {
        submitting = true;
        // Keep the saved copy until the result page opens: if the send fails, the answers are still on this phone.
        saveDraft();
    }

    const sendingScreen = document.getElementById('sending-screen');
    const sendingSlow = document.getElementById('sending-slow');
    const sendingAgain = document.getElementById('sending-again');
    let slowTimers = [];

    /** Show that the answers are on their way, lock every submit button, and say so again if it is slow. */
    function showSending(message) {
        if (message) document.getElementById('sending-text').textContent = message + ' Stay on this page. Your result opens here when it is done.';
        sendingScreen.classList.remove('hidden'); sendingScreen.classList.add('flex');
        document.querySelectorAll('button[type="submit"], #blank-dialog-submit').forEach(b => { b.disabled = true; b.setAttribute('aria-busy', 'true'); });
        slowTimers.forEach(clearTimeout);
        sendingSlow.classList.add('hidden'); sendingAgain.classList.add('hidden');
        slowTimers = [
            setTimeout(() => { sendingSlow.textContent = 'Still sending. The connection is slow, so this can take a minute. Do not close the page.'; sendingSlow.classList.remove('hidden'); }, 15000),
            setTimeout(() => { sendingSlow.textContent = 'This is taking very long. Check that your data or Wi-Fi is on, then press Send again. Your answers are kept, and they can only be counted once.'; sendingAgain.classList.remove('hidden'); }, 60000),
        ];
    }

    /** Send the answers once. Every path (button, timer, lock-out) comes through here. */
    function sendNow(message) {
        if (sent) return;
        sent = true;
        clearInterval(timerHandle);
        finishSubmit();
        showSending(message);
        form.submit();
    }

    // Sending the same attempt twice is safe on the server (the second one shows the first result).
    sendingAgain.addEventListener('click', function () {
        showSending('Sending again.');
        form.submit();
    });

    // Pressing Submit with questions left empty asks first: there is only one
    // try. When time runs out or the exam is locked, the page calls
    // form.submit(), which does not come through here, so it is never held up.
    const blankDialog = document.getElementById('blank-dialog');
    function closeBlankDialog() { blankDialog.classList.add('hidden'); blankDialog.classList.remove('flex'); }
    form.addEventListener('submit', function (e) {
        // A second tap while the first send is on its way does nothing.
        if (sent) { e.preventDefault(); return; }
        const blanks = blankQuestions();
        if (blanks.length && form.dataset.blanksOk !== '1') {
            e.preventDefault();
            const list = blanks.length > 12 ? blanks.slice(0, 12).join(', ') + ' and ' + (blanks.length - 12) + ' more' : blanks.join(', ');
            document.getElementById('blank-dialog-text').textContent =
                (blanks.length === 1 ? 'Question ' + list + ' has' : blanks.length + ' questions have') + ' no answer'
                + (blanks.length === 1 ? '' : ': ' + list) + '. You can only submit once, so check before you do.';
            blankDialog.classList.remove('hidden'); blankDialog.classList.add('flex');
            document.getElementById('blank-dialog-back').focus();
            return;
        }
        sent = true;
        clearInterval(timerHandle);
        finishSubmit();
        showSending();
    });
    document.getElementById('blank-dialog-back').addEventListener('click', function () {
        closeBlankDialog();
        const first = blankQuestions()[0];
        const card = first ? document.getElementById('q-' + first) : null;
        if (card) {
            card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            const input = card.querySelector('input, textarea');
            if (input) setTimeout(() => input.focus({ preventScroll: true }), 400);
        }
    });
    document.getElementById('blank-dialog-submit').addEventListener('click', function () {
        closeBlankDialog();
        form.dataset.blanksOk = '1';
        sendNow();
    });

    @if($quiz->exam_mode)
    // Exam mode: count each time the student leaves the page for 2 seconds
    // or more, warn the first {{ \App\Models\Quiz::EXAM_WARNINGS }} times, then submit.
    (function () {
        const warnings = {{ \App\Models\Quiz::EXAM_WARNINGS }};
        const preview = {{ ($preview ?? false) ? 'true' : 'false' }};
        const leftUrl = {!! json_encode($preview ?? false ? null : route('student.quizzes.left', [$quiz, $attempt])) !!};
        const csrf = document.querySelector('input[name=_token]').value;
        const dialog = document.getElementById('exam-dialog');
        const dialogText = document.getElementById('exam-dialog-text');
        const leavesEl = document.getElementById('exam-leaves');
        let count = {{ ($preview ?? false) ? 0 : (int) $attempt->leave_count }};
        let awaySince = null;

        function lockAndSubmit(message) {
            if (sent) return;
            dialog.classList.add('hidden'); dialog.classList.remove('flex');
            sendNow(message);
        }

        // Locked out earlier (for example the page was reloaded): submit what is saved.
        if (!preview && {{ ($preview ?? false) ? 'false' : ($attempt->locked_out ? 'true' : 'false') }}) {
            lockAndSubmit('You left the exam page more than ' + warnings + ' times, so your answers were submitted.');
            return;
        }

        function away() { if (!submitting && awaySince === null) awaySince = Date.now(); }
        function back() {
            if (submitting || awaySince === null) return;
            const seconds = (Date.now() - awaySince) / 1000;
            awaySince = null;
            if (seconds < 2) return;
            saveDraft();
            const counted = preview
                ? Promise.resolve({ count: count + 1, locked: count + 1 > warnings })
                : fetch(leftUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(r => r.ok ? r.json() : { count: count + 1, locked: count + 1 > warnings })
                    .catch(() => ({ count: count + 1, locked: count + 1 > warnings }));
            counted.then(function (res) {
                count = res.count;
                leavesEl.textContent = Math.min(count, warnings);
                if (res.locked) {
                    lockAndSubmit('You left the exam page more than ' + warnings + ' times, so your answers have been submitted.');
                    return;
                }
                const left = warnings - count;
                dialogText.textContent = 'Warning ' + count + ' of ' + warnings + '. Stay on this page until you submit. '
                    + (left > 0 ? 'You have ' + left + ' warning' + (left === 1 ? '' : 's') + ' left. ' : 'This was your last warning. ')
                    + 'If you leave again after your last warning, your exam is submitted with the answers you have so far.';
                dialog.classList.remove('hidden'); dialog.classList.add('flex');
                document.getElementById('exam-dialog-ok').focus();
            });
        }
        document.addEventListener('visibilitychange', () => document.hidden ? away() : back());
        window.addEventListener('blur', away);
        window.addEventListener('focus', back);
        document.getElementById('exam-dialog-ok').addEventListener('click', function () {
            dialog.classList.add('hidden'); dialog.classList.remove('flex');
        });

        // No copying of questions, no pasting answers in, no right-click menu.
        ['copy', 'cut', 'paste', 'contextmenu', 'dragstart'].forEach(function (type) {
            document.addEventListener(type, function (e) { e.preventDefault(); });
        });
        document.addEventListener('keydown', function (e) {
            const k = (e.key || '').toLowerCase();
            if ((e.ctrlKey || e.metaKey) && ['c', 'x', 'v', 'p', 's', 'u', 'a'].includes(k)) e.preventDefault();
        });
        window.addEventListener('beforeunload', function (e) {
            if (!submitting) { saveDraft(); e.preventDefault(); e.returnValue = ''; }
        });
    })();
    @endif
});
</script>
@endpush
@endsection
