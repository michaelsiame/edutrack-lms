{{--
    Password rules that tick off as the person types (standards 18.1: say what is wrong before they press).
    @include('partials.password-rules', ['rules' => ['length', 'upper', 'lower', 'number']])
    List only the rules the server checks for this form. Watches #password and #password_confirmation.
--}}
@php
    $labels = [
        'length' => 'At least 8 characters',
        'upper' => 'A capital letter (A-Z)',
        'lower' => 'A small letter (a-z)',
        'number' => 'A number (0-9)',
        'match' => 'Both passwords are the same',
    ];
    $rules = array_merge($rules ?? ['length'], ['match']);
@endphp
<ul class="mt-2 space-y-1 text-xs" data-password-rules aria-live="polite">
    @foreach($rules as $rule)
        <li data-rule="{{ $rule }}" class="flex items-center gap-2" style="color: var(--od-muted);">
            <i class="far fa-circle w-3 text-center" aria-hidden="true"></i>
            <span>{{ $labels[$rule] }}</span>
        </li>
    @endforeach
</ul>
<script>
(function () {
    var list = document.currentScript.previousElementSibling;
    var pw = document.getElementById('password');
    var again = document.getElementById('password_confirmation');
    if (!pw || !list) return;
    var tests = {
        length: function (v) { return v.length >= 8; },
        upper: function (v) { return /[A-Z]/.test(v); },
        lower: function (v) { return /[a-z]/.test(v); },
        number: function (v) { return /[0-9]/.test(v); },
        match: function (v) { return v.length > 0 && again && again.value === v; }
    };
    function check() {
        var v = pw.value;
        list.querySelectorAll('[data-rule]').forEach(function (li) {
            var ok = tests[li.dataset.rule](v);
            li.querySelector('i').className = (ok ? 'fas fa-check-circle' : 'far fa-circle') + ' w-3 text-center';
            li.style.color = ok ? 'var(--od-green, #1d7a3a)' : 'var(--od-muted)';
            li.dataset.ok = ok ? '1' : '0';
        });
    }
    pw.addEventListener('input', check);
    if (again) again.addEventListener('input', check);
    check();
})();
</script>
