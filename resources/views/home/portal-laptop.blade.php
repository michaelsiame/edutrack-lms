{{-- A laptop showing the real student portal: a lesson, an exam, a certificate. Demo data only,
     never a real student's name. Driven by public/assets/js/home-portal.js; without JS it shows
     the first screen. --}}
<figure class="hx-portal" data-portal aria-label="The Edutrack student portal">
  <div class="hx-laptop">
    <div class="hx-lid">
      <span class="hx-cam" aria-hidden="true"></span>
      <div class="hx-screen" aria-hidden="true">
        <div class="hx-app">
          {{-- Real screens from the student portal, taken with a demo student (Mwila Banda) on a test copy.
               The certificate is the real PDF with the signature lines left blank. Retake with
               marketing/video/production/stage-home.php when the portal changes. --}}
          <section class="hx-view is-on" data-view="0">
            <img src="{{ asset('assets/images/home/portal-lessons.webp') }}" alt="" width="1920" height="1200" loading="lazy" decoding="async">
          </section>
          <section class="hx-view" data-view="1">
            <img src="{{ asset('assets/images/home/portal-exam.webp') }}" alt="" width="1920" height="1200" loading="lazy" decoding="async">
          </section>
          <section class="hx-view" data-view="2">
            <img src="{{ asset('assets/images/home/portal-certificate.webp') }}" alt="" width="1920" height="1200" loading="lazy" decoding="async">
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
