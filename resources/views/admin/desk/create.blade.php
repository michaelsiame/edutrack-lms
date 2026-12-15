@extends('layouts.dashboard')

@section('title','Register at the desk - Admin')
@section('page_title','Register at the desk')

@section('content')
@php
    $oldWho = old('who', $selected ? 'existing' : 'new');
@endphp
<div class="max-w-3xl" x-data="deskForm()">
    @if(session('error'))
        <div role="alert" class="mb-4 p-4 od-toast-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div role="alert" class="mb-4 p-4 od-toast-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.desk.store') }}" class="space-y-5">
        @csrf

        {{-- 1. Who --}}
        <section class="od-card p-5 space-y-4">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">1. The student</h2>
            <div class="grid grid-cols-2 gap-2" role="radiogroup">
                <label class="od-btn w-full justify-center cursor-pointer" style="min-height:44px;" :class="who === 'existing' ? 'od-btn-primary' : 'od-btn-secondary'">
                    <input type="radio" name="who" value="existing" x-model="who" class="sr-only"> Already has an account
                </label>
                <label class="od-btn w-full justify-center cursor-pointer" style="min-height:44px;" :class="who === 'new' ? 'od-btn-primary' : 'od-btn-secondary'">
                    <input type="radio" name="who" value="new" x-model="who" class="sr-only"> New student
                </label>
            </div>

            <div x-show="who === 'existing'" x-cloak>
                <input type="hidden" name="user_id" :value="student ? student.id : ''">
                <template x-if="student">
                    <div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 dark:border-gray-700 p-3">
                        <div>
                            <p class="font-medium text-gray-900 dark:text-white" x-text="student.name"></p>
                            <p class="text-sm text-gray-500 dark:text-gray-400 break-all" x-text="student.detail"></p>
                        </div>
                        <button type="button" class="od-btn od-btn-secondary od-btn-sm" style="min-height:44px;" @click="student = null; $nextTick(() => $refs.search.focus())">Change</button>
                    </div>
                </template>
                <div x-show="!student">
                    <label for="desk-search" class="od-form-label">Find by name, phone or email</label>
                    <input id="desk-search" x-ref="search" type="text" class="od-input w-full" autocomplete="off" x-model="search" placeholder="Type at least 2 letters or numbers">
                    <ul class="mt-2 divide-y divide-gray-100 dark:divide-gray-700 rounded-lg border border-gray-200 dark:border-gray-700" x-show="matches.length">
                        <template x-for="s in matches" :key="s.id">
                            <li><button type="button" class="w-full text-left p-3 hover:bg-gray-50 dark:hover:bg-gray-800" style="min-height:44px;" @click="pick(s)">
                                <span class="font-medium text-gray-900 dark:text-white" x-text="s.name"></span>
                                <span class="block text-sm text-gray-500 dark:text-gray-400 break-all" x-text="s.detail"></span>
                            </button></li>
                        </template>
                    </ul>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400" x-show="search.length >= 2 && !matches.length">Nobody found. Check the spelling, or choose New student.</p>
                </div>
            </div>

            <div x-show="who === 'new'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="first_name" class="od-form-label">First name</label>
                    <input id="first_name" name="first_name" type="text" class="od-input w-full" value="{{ old('first_name') }}" :required="who === 'new'">
                </div>
                <div>
                    <label for="last_name" class="od-form-label">Last name</label>
                    <input id="last_name" name="last_name" type="text" class="od-input w-full" value="{{ old('last_name') }}" :required="who === 'new'">
                </div>
                <div>
                    <label for="phone" class="od-form-label">Phone number</label>
                    <input id="phone" name="phone" type="tel" inputmode="tel" class="od-input w-full" placeholder="0977 123 456" value="{{ old('phone') }}" :required="who === 'new'">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">They sign in with this number.</p>
                    @error('phone')<p class="mt-1 text-sm" style="color:var(--od-danger);">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="od-form-label">Email <span class="text-gray-400">(if they have one)</span></label>
                    <input id="email" name="email" type="email" class="od-input w-full" placeholder="name@gmail.com" value="{{ old('email') }}">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Leave empty if they have none. Receipts are then printed, not emailed.</p>
                    @error('email')<p class="mt-1 text-sm" style="color:var(--od-danger);">{{ $message }}</p>@enderror
                </div>
            </div>

            @if(session('desk_warnings'))
                <div role="alert" class="rounded-lg p-4 text-sm" style="background:#fff8e6;border:1px solid #e8c873;color:#5c4400;">
                    <p class="font-semibold mb-1">Please check</p>
                    <ul class="list-disc pl-5 space-y-1">@foreach(session('desk_warnings') as $w)<li>{{ $w }}</li>@endforeach</ul>
                    <label class="flex items-start gap-2 mt-3 font-medium cursor-pointer" style="min-height:44px;">
                        <input type="checkbox" name="confirmed_details" value="1" required class="mt-1 h-5 w-5" style="accent-color:var(--od-navy);">
                        <span>I have checked. This is a different person with no account yet.</span>
                    </label>
                </div>
            @endif
        </section>

        {{-- 2. Course --}}
        <section class="od-card p-5 space-y-4">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">2. The course</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label for="course_id" class="od-form-label">Course</label>
                    <select id="course_id" name="course_id" class="od-input w-full" x-model.number="courseId" required>
                        <option value="">Choose a course</option>
                        <template x-for="c in courses" :key="c.id"><option :value="c.id" x-text="c.title" :selected="c.id === courseId"></option></template>
                    </select>
                </div>
                <div x-show="course && course.intakes.length">
                    <label for="intake_id" class="od-form-label">Intake</label>
                    <select id="intake_id" name="intake_id" class="od-input w-full" x-model.number="intakeId">
                        <option value="">The course's usual intake</option>
                        <template x-for="i in (course ? course.intakes : [])" :key="i.id"><option :value="i.id" x-text="i.name" :selected="i.id === intakeId"></option></template>
                    </select>
                </div>
                <div>
                    <label for="mode" class="od-form-label">Attends</label>
                    <select id="mode" name="mode" class="od-input w-full">
                        @foreach(['in_person' => 'In person', 'online' => 'Online', 'hybrid' => 'Both'] as $k => $label)
                            <option value="{{ $k }}" @selected(old('mode', 'in_person') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="funding_source" class="od-form-label">Who pays</label>
                    <select id="funding_source" name="funding_source" class="od-input w-full">
                        @foreach(['self' => 'The student', 'cdf' => 'CDF', 'bursary' => 'Bursary', 'employer' => 'Employer'] as $k => $label)
                            <option value="{{ $k }}" @selected(old('funding_source', 'self') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-300" x-show="course">Course fee: <strong x-text="money(price)"></strong></p>
        </section>

        {{-- 3. Money --}}
        <section class="od-card p-5 space-y-5">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">3. Money</h2>

            <fieldset>
                <legend class="od-form-label">Registration fee (K{{ number_format($regFee, 0) }})</legend>
                <p class="text-sm text-gray-600 dark:text-gray-300" x-show="student && student.regPaid">Already paid. Nothing to record.</p>
                <input type="hidden" name="registration" value="already" :disabled="!(student && student.regPaid)">
                <div class="flex flex-wrap gap-x-6" x-show="!(student && student.regPaid)">
                    @foreach(['paid' => 'Paid now', 'already' => 'Paid before', 'waived' => 'Waived'] as $k => $label)
                        <label class="inline-flex items-center gap-2 cursor-pointer" style="min-height:44px;">
                            <input type="radio" name="registration" value="{{ $k }}" @checked(old('registration', 'paid') === $k) :disabled="student && student.regPaid" class="h-5 w-5" style="accent-color:var(--od-navy);"> {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label for="amount" class="od-form-label">Course fee paid now (K)</label>
                    <input id="amount" name="amount" type="number" min="0" step="0.01" inputmode="decimal" class="od-input w-full" x-model.number="amount" placeholder="0">
                </div>
                <div>
                    <label for="payment_method_id" class="od-form-label">Paid by</label>
                    <select id="payment_method_id" name="payment_method_id" class="od-input w-full" required>
                        @foreach($methods as $m)
                            <option value="{{ $m->payment_method_id }}" @selected((string) old('payment_method_id', $methods->firstWhere('method_name', 'Cash')?->payment_method_id) === (string) $m->payment_method_id)>{{ $m->method_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="reference" class="od-form-label">Reference <span class="text-gray-400">(optional)</span></label>
                    <input id="reference" name="reference" type="text" class="od-input w-full" value="{{ old('reference') }}" placeholder="Mobile money or bank ref">
                </div>
            </div>

            <fieldset>
                <legend class="od-form-label">Discount</legend>
                <div class="flex flex-wrap gap-x-6">
                    <label class="inline-flex items-center gap-2 cursor-pointer" style="min-height:44px;"><input type="radio" name="discount" value="none" x-model="discount" class="h-5 w-5" style="accent-color:var(--od-navy);"> None</label>
                    <label class="inline-flex items-center gap-2 cursor-pointer" style="min-height:44px;"><input type="radio" name="discount" value="rest" x-model="discount" class="h-5 w-5" style="accent-color:var(--od-navy);"> Waive the rest of the fee</label>
                    <label class="inline-flex items-center gap-2 cursor-pointer" style="min-height:44px;"><input type="radio" name="discount" value="amount" x-model="discount" class="h-5 w-5" style="accent-color:var(--od-navy);"> A discount of</label>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-2" x-show="discount !== 'none'" x-cloak>
                    <div x-show="discount === 'amount'">
                        <label for="discount_amount" class="od-form-label">Discount (K)</label>
                        <input id="discount_amount" name="discount_amount" type="number" min="0" step="0.01" inputmode="decimal" class="od-input w-full" x-model.number="discountAmount">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="discount_reason" class="od-form-label">Why</label>
                        <input id="discount_reason" name="discount_reason" type="text" class="od-input w-full" value="{{ old('discount_reason') }}" placeholder="December promotion" :required="discount !== 'none'">
                    </div>
                </div>
            </fieldset>

            <div class="rounded-lg p-4 text-sm bg-gray-50 dark:bg-gray-800" x-show="course">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div><p class="text-gray-500 dark:text-gray-400">Course fee</p><p class="font-semibold text-gray-900 dark:text-white" x-text="money(price)"></p></div>
                    <div><p class="text-gray-500 dark:text-gray-400">Paid now</p><p class="font-semibold text-gray-900 dark:text-white" x-text="money(amount || 0)"></p></div>
                    <div><p class="text-gray-500 dark:text-gray-400">Discount</p><p class="font-semibold text-gray-900 dark:text-white" x-text="money(discountValue)"></p></div>
                    <div><p class="text-gray-500 dark:text-gray-400">Still to pay</p><p class="font-semibold text-gray-900 dark:text-white" x-text="money(Math.max(0, price - (amount || 0) - discountValue))"></p></div>
                </div>
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">For a student already enrolled, anything paid before is also taken off.</p>
            </div>
        </section>

        <button type="submit" class="od-btn od-btn-primary od-btn-lg w-full sm:w-auto" style="min-height:48px;">Register and record payment</button>
    </form>
</div>

<script>
function deskForm() {
    const students = @json($students);
    return {
        who: @json($oldWho),
        students,
        courses: @json($courses),
        search: '',
        student: students.find(s => s.id === {{ (int) old('user_id', $selected) }}) || null,
        courseId: {{ (int) old('course_id', 0) }} || '',
        intakeId: {{ (int) old('intake_id', 0) }} || '',
        amount: {{ (float) old('amount', 0) }} || '',
        discount: @json(old('discount', 'none')),
        discountAmount: {{ (float) old('discount_amount', 0) }} || '',
        get course() { return this.courses.find(c => c.id === this.courseId) || null; },
        get price() {
            if (!this.course) return 0;
            const i = this.course.intakes.find(x => x.id === this.intakeId);
            return (i && i.price !== null) ? i.price : this.course.price;
        },
        get discountValue() {
            const left = Math.max(0, this.price - (this.amount || 0));
            if (this.discount === 'rest') return left;
            if (this.discount === 'amount') return Math.min(this.discountAmount || 0, left);
            return 0;
        },
        get matches() {
            const q = this.search.trim().toLowerCase();
            if (q.length < 2) return [];
            const digits = q.replace(/\D/g, '');
            return this.students.filter(s => s.name.toLowerCase().includes(q) || s.detail.toLowerCase().includes(q)
                || (digits.length >= 4 && s.detail.replace(/\D/g, '').includes(digits.replace(/^(260|0)/, '')))).slice(0, 8);
        },
        pick(s) { this.student = s; this.search = ''; },
        money(n) { return 'K' + Number(n || 0).toLocaleString('en-ZM', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    };
}
</script>
@endsection
