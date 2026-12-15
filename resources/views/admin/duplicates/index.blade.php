@extends('layouts.dashboard')

@section('title','Duplicate accounts - Admin')
@section('page_title','Duplicate accounts')

@section('content')
<div class="space-y-5">
    @if(session('success'))
        <div role="status" class="p-4 rounded-lg text-sm" style="background:#eaf6ee;border:1px solid #a7d7b5;color:#1d5a2e;">{{ session('success') }}</div>
    @endif
    @if(session('error') || $errors->any())
        <div role="alert" class="p-4 od-toast-danger">{{ session('error') ?? $errors->first() }}</div>
    @endif

    <div class="od-card p-5">
        <p class="text-sm text-gray-600 dark:text-gray-300 max-w-3xl">
            These look like one person with more than one account: the same phone number, or the same name. Choose the account to keep
            and tick the ones to fold into it. Enrolments, payments, exam results, marks and certificates move to the kept account.
            The person can still sign in with any old email and password.
        </p>
    </div>

    @forelse($groups as $group)
        @php $first = $group['rows']->first()['user']; @endphp
        <form method="POST" action="{{ route('admin.duplicates.merge') }}" class="od-card p-5"
              x-data="{ keep: {{ $group['suggested'] }} }"
              onsubmit="return confirm('Fold the ticked accounts into the one marked Keep? This cannot be undone from the screen.')">
            @csrf
            <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ $first->full_name }}</h2>
                <span class="text-sm {{ $group['reason'] === 'Same name' ? 'text-amber-700 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400' }}">
                    {{ $group['reason'] }}@if($group['reason'] === 'Same name'): check these are the same person before you merge @endif
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                @foreach($group['rows'] as $row)
                    @php $u = $row['user']; @endphp
                    <div class="rounded-lg border p-4 text-sm" :class="keep === {{ $u->id }} ? 'border-[color:var(--od-navy)] ring-1 ring-[color:var(--od-navy)]' : 'border-gray-200 dark:border-gray-700'">
                        <p class="font-medium text-gray-900 dark:text-white break-all">{{ $u->email }}</p>
                        @unless($row['real_email'])<p class="text-xs text-amber-700 dark:text-amber-400">Made-up address, no email reaches it</p>@endunless
                        <dl class="mt-2 grid grid-cols-[auto,1fr] gap-x-3 gap-y-1 text-gray-600 dark:text-gray-300">
                            <dt class="text-gray-400">Phone</dt><dd>{{ $u->phone ?: 'none' }}</dd>
                            <dt class="text-gray-400">Made</dt><dd>{{ $u->created_at?->format('j M Y') }}</dd>
                            <dt class="text-gray-400">Signed in</dt><dd>{{ $u->last_login?->format('j M Y') ?? 'never' }}{{ $u->google_id ? ' · Google' : '' }}</dd>
                            <dt class="text-gray-400">Courses</dt><dd>{{ $row['courses'] ?: 'none' }}</dd>
                            <dt class="text-gray-400">Paid</dt><dd>K{{ number_format($row['paid'], 2) }}@if($row['discount'] > 0) + K{{ number_format($row['discount'], 2) }} discount @endif</dd>
                            <dt class="text-gray-400">Exams</dt><dd>{{ $row['attempts'] }}</dd>
                        </dl>
                        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2">
                            <label class="inline-flex items-center gap-2 cursor-pointer" style="min-height:44px;">
                                <input type="radio" name="keep_id" value="{{ $u->id }}" x-model.number="keep" class="h-5 w-5" style="accent-color:var(--od-navy);">
                                <span class="font-medium">Keep</span>
                            </label>
                            <label class="inline-flex items-center gap-2 cursor-pointer" style="min-height:44px;" x-show="keep !== {{ $u->id }}">
                                <input type="checkbox" name="merge_ids[]" value="{{ $u->id }}" :disabled="keep === {{ $u->id }}" checked class="h-5 w-5" style="accent-color:var(--od-navy);">
                                <span>Fold into kept account</span>
                            </label>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">
                <button type="submit" class="od-btn od-btn-primary" style="min-height:44px;">Merge</button>
            </div>
        </form>
    @empty
        <div class="od-card p-8 text-center text-gray-500 dark:text-gray-400">No duplicate student accounts. Everyone has one account.</div>
    @endforelse
</div>
@endsection
