<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The e-Office as an installable app: manifest, icons, service worker and the install button. */
class AppInstallTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manifest_describes_an_installable_app(): void
    {
        $response = $this->get('/manifest.webmanifest')->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json');

        $manifest = $response->json();
        $this->assertSame(Setting::get('org_short_name').' e-Office', $manifest['name']);
        $this->assertSame('e-Office', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame('/', $manifest['scope']);

        $sizes = collect($manifest['icons'])->where('purpose', 'any')->pluck('sizes')->all();
        $this->assertContains('192x192', $sizes);
        $this->assertContains('512x512', $sizes);
        $this->assertTrue(collect($manifest['icons'])->contains('purpose', 'maskable'));

        foreach ($manifest['icons'] as $icon) {
            $file = public_path(ltrim(parse_url($icon['src'], PHP_URL_PATH), '/'));
            $this->assertFileExists($file);
            [$w, $h] = getimagesize($file);
            $this->assertSame($icon['sizes'], $w.'x'.$h);
        }
    }

    public function test_the_manifest_follows_the_short_name_in_settings_and_sets_no_cookies(): void
    {
        Setting::put('org_short_name', 'TESTIRS');

        $response = $this->get('/manifest.webmanifest')->assertOk();
        $this->assertSame('TESTIRS e-Office', $response->json('name'));
        $this->assertEmpty($response->headers->getCookies());
    }

    public function test_the_pages_link_the_manifest_and_the_service_worker(): void
    {
        foreach ([$this->get('/'), $this->get('/login')] as $response) {
            $response->assertOk()
                ->assertSee('rel="manifest"', false)
                ->assertSee('apple-touch-icon', false)
                ->assertSee('name="eoffice-service-worker"', false)
                ->assertSee('data-install-app', false)
                ->assertSee('data-install-ios', false);
        }

        $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('Install the e-Office app');
    }

    public function test_the_service_worker_never_stores_pages(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("request.mode === 'navigate'", $sw);
        $this->assertStringContainsString('fetch(request).catch(offlinePage)', $sw);
        $this->assertStringNotContainsString('cache.put(request, response', $sw);
        $this->assertFileExists(public_path('offline.html'));
        $this->assertStringNotContainsString('<script', file_get_contents(public_path('offline.html')));
    }
}
