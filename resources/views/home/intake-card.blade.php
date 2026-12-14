{{-- The hero's intake card. Facts only, from HomeController::intakeCard(). --}}
@php
  $k = fn ($v) => 'K' . number_format($v, fmod($v, 1) ? 2 : 0);
@endphp
<div class="hx-intake" role="region" aria-labelledby="hx-intake-title-{{ $id }}">
  <div class="hx-intake-head">
    <span class="hx-dot" aria-hidden="true"></span>
    <h2 id="hx-intake-title-{{ $id }}" class="hx-intake-title">
      @if ($intakeCard['date'])
        Next intake {{ $intakeCard['date']->format('l j F Y') }}
      @else
        Enrolment is open now
      @endif
    </h2>
  </div>
  @if ($intakeCard['label'])
    <p class="hx-intake-label">{{ $intakeCard['label'] }}</p>
  @endif

  <dl class="hx-facts">
    @if ($intakeCard['from_fee'])
      <div>
        <dt>Course fees</dt>
        <dd>from {{ $k($intakeCard['from_fee']) }}</dd>
      </div>
    @endif
    <div>
      <dt>Registration</dt>
      <dd>{{ $k($intakeCard['registration_fee']) }}, once</dd>
    </div>
    <div>
      <dt>To start</dt>
      <dd>pay 30% of the fee, the rest in instalments</dd>
    </div>
  </dl>

  <div class="hx-actions">
    @auth
      <a href="{{ route('dashboard') }}" class="hx-btn hx-btn-main">Go to my dashboard</a>
      <a href="{{ route('courses.index') }}" class="hx-btn hx-btn-plain">See courses and fees</a>
    @else
      <a href="{{ route('register') }}" class="hx-btn hx-btn-main">Apply now</a>
      <a href="{{ route('courses.index') }}" class="hx-btn hx-btn-plain">See courses and fees</a>
    @endauth
  </div>
</div>
