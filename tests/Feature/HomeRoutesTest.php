<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeRoutesTest extends TestCase
{
    public function test_the_site_root_serves_the_built_landing_page(): void
    {
        $page = public_path('landing/index.html');
        $this->assertFileExists($page, 'Build the landing first: npm run landing:build');

        $response = $this->get('/')->assertOk();

        $this->assertSame(realpath($page), $response->baseResponse->getFile()->getRealPath());
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
    }

    public function test_every_dashboard_link_on_the_landing_leads_to_a_route_the_app_serves(): void
    {
        $html = (string) file_get_contents(public_path('landing/index.html'));
        preg_match_all('~href="(/dashboard[^"]*)"~', $html, $found);

        $paths = array_values(array_unique(array_map(fn (string $href) => strtok($href, '#'), $found[1])));
        $this->assertContains('/dashboard', $paths);
        $this->assertContains('/dashboard/cctv', $paths);

        foreach ($paths as $path) {
            $this->get($path)->assertOk()->assertViewIs('app');
        }
    }

    public function test_the_landing_loads_only_files_that_exist(): void
    {
        $html = (string) file_get_contents(public_path('landing/index.html'));
        preg_match_all('~(?:src|href)="(/landing/[^"]+)"~', $html, $found);

        $this->assertNotEmpty($found[1]);
        foreach (array_unique($found[1]) as $url) {
            $this->assertFileExists(public_path(ltrim($url, '/')), $url);
        }
    }

    public function test_the_dashboard_is_served_under_its_own_path(): void
    {
        $this->get('/dashboard')->assertOk()->assertViewIs('app');
        $this->get('/dashboard/cctv')->assertOk()->assertViewIs('app');
    }

    public function test_the_old_cctv_address_redirects_to_the_dashboard(): void
    {
        $this->get('/cctv')->assertRedirect('/dashboard/cctv');
    }

    public function test_the_root_falls_back_to_the_dashboard_when_the_landing_is_not_built(): void
    {
        $this->app->usePublicPath(sys_get_temp_dir().'/airscope-no-landing-'.bin2hex(random_bytes(4)));

        $this->get('/')->assertRedirect('/dashboard');
    }
}
