{{-- A laptop showing the student portal: lessons, an exam, a certificate. Drawn in HTML and CSS
     (no screenshots), with demo data only: never a real student's name. Driven by
     public/assets/js/home-portal.js; without JS it shows the first screen. --}}
<figure class="hx-portal" data-portal aria-label="The Edutrack student portal">
  <div class="hx-laptop">
    <div class="hx-lid">
      <span class="hx-cam" aria-hidden="true"></span>
      <div class="hx-screen" aria-hidden="true">
        <div class="hx-app">
          <div class="hx-bar">
            <img src="{{ asset('assets/images/logo.png') }}" alt="" class="hx-bar-logo" width="18" height="18">
            <span class="hx-bar-name">Student portal</span>
            <span class="hx-bar-user">MB</span>
          </div>

          {{-- 1. Lessons --}}
          <section class="hx-view is-on" data-view="0">
            <div class="hx-lesson">
              <ol class="hx-outline">
                <li class="hx-done">Entering data</li>
                <li class="hx-done">Formatting cells</li>
                <li class="hx-now">SUM and AVERAGE</li>
                <li>Making charts</li>
                <li>Practice test</li>
              </ol>
              <div class="hx-lesson-main">
                <div class="hx-video">
                  <span class="hx-play"></span>
                  <span class="hx-video-bar"><span></span></span>
                </div>
                <p class="hx-lesson-title">Lesson 3: SUM and AVERAGE</p>
                <p class="hx-lesson-sub">Microsoft Office and Internet</p>
                <div class="hx-progress"><span>Course progress</span><b>62%</b></div>
                <div class="hx-meter"><span style="width:62%"></span></div>
              </div>
            </div>
          </section>

          {{-- 2. Exam --}}
          <section class="hx-view" data-view="1">
            <div class="hx-exam">
              <div class="hx-exam-head">
                <span class="hx-exam-name">Excel and Publisher exam</span>
                <span class="hx-timer"><span data-timer>41:20</span> left</span>
              </div>
              <div class="hx-exam-body">
                <div>
                  <p class="hx-qno">Question 7 of 60</p>
                  <p class="hx-q">Which formula adds up the numbers in cells A1 to A10?</p>
                  <ul class="hx-opts">
                    <li><i>A</i>=AVERAGE(A1:A10)</li>
                    <li class="hx-picked"><i>B</i>=SUM(A1:A10)</li>
                    <li><i>C</i>=COUNT(A1:A10)</li>
                    <li><i>D</i>=MAX(A1:A10)</li>
                  </ul>
                </div>
                <div class="hx-qnav">
                  @for ($n = 1; $n <= 20; $n++)
                    <span class="{{ $n < 7 ? 'hx-a' : ($n === 7 ? 'hx-c' : '') }}">{{ $n }}</span>
                  @endfor
                </div>
              </div>
              <div class="hx-exam-foot">
                <span>6 of 60 answered</span>
                <span class="hx-exam-btns"><span class="hx-ghost">Back</span><span class="hx-next">Next question</span></span>
              </div>
            </div>
          </section>

          {{-- 3. Certificate --}}
          <section class="hx-view" data-view="2">
            <div class="hx-cert-wrap">
              <div class="hx-cert">
                <img src="{{ asset('assets/images/logo.png') }}" alt="" class="hx-cert-logo" width="28" height="28">
                <p class="hx-cert-kind">Certificate of completion</p>
                <p class="hx-cert-small">This is to certify that</p>
                <p class="hx-cert-name">Mwila Banda</p>
                <p class="hx-cert-small">has completed</p>
                <p class="hx-cert-course">Microsoft Office and Internet</p>
                <div class="hx-cert-foot">
                  <span>Edutrack Computer Training College</span>
                  <span class="hx-verified">Verified</span>
                </div>
              </div>
              <span class="hx-download">Download PDF</span>
            </div>
          </section>
        </div>
      </div>
      <span class="hx-glare" aria-hidden="true"></span>
    </div>
    <div class="hx-base" aria-hidden="true"><span class="hx-notch"></span></div>
    <span class="hx-shadow" aria-hidden="true"></span>
  </div>

  <figcaption class="hx-tabs" role="group" aria-label="Show a part of the student portal">
    <button type="button" class="hx-tab" data-tab="0" aria-pressed="true">Lessons</button>
    <button type="button" class="hx-tab" data-tab="1" aria-pressed="false">Exams</button>
    <button type="button" class="hx-tab" data-tab="2" aria-pressed="false">Certificates</button>
  </figcaption>
</figure>
