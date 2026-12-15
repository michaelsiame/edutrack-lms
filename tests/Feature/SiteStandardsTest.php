<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Spindle standards audit, 15 Dec 2026: search files, security headers, one money format,
 * live password rules, and the feedback script on error pages.
 */
class SiteStandardsTest extends TestCase
{
    public function test_the_sitemap_lists_the_public_pages_as_xml(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));
        $this->assertNotFalse(simplexml_load_string($response->getContent()));
        $all = $response->getContent();
        foreach (['/courses', '/about', '/contact', '/privacy', '/terms'] as $path) {
            $this->assertStringContainsString(url($path).'</loc>', $all);
        }
        $this->assertStringNotContainsString('/admin', $all);
    }

    public function test_robots_points_to_the_sitemap_and_keeps_out_of_private_areas(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Sitemap: https://edutrackzambia.com/sitemap.xml', $robots);
        foreach (['/admin', '/student', '/instructor', '/finance'] as $path) {
            $this->assertStringContainsString('Disallow: '.$path, $robots);
        }
    }

    public function test_every_page_sends_the_security_headers_and_a_canonical_link(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        $this->get('/courses')->assertSee('<link rel="canonical" href="'.url('/courses').'">', false);
    }

    public function test_money_reads_the_same_everywhere(): void
    {
        $this->assertSame('K4,500', kwacha(4500));
        $this->assertSame('K4,500', kwacha('4,500.00'));
        $this->assertSame('K150.50', kwacha(150.5));
        $this->assertSame('K0', kwacha(null));
    }

    public function test_password_rules_tick_off_on_register(): void
    {
        $this->get('/register')->assertOk()->assertSee('data-password-rules', false)
            ->assertSee('A capital letter (A-Z)')->assertSee('Both passwords are the same');
    }

    public function test_error_pages_load_the_feedback_script(): void
    {
        $this->get('/no-such-page-'.uniqid())->assertNotFound()->assertSee('/assets/js/feedback.js?v=', false);
    }
}
