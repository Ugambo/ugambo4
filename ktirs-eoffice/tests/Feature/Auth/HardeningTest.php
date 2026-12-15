<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\CsvReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_carry_a_content_security_policy(): void
    {
        $csp = $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringNotContainsString('http', $csp, 'no outside host is allowed');
        $this->assertStringContainsString("script-src 'self';", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
    }

    public function test_views_have_no_inline_script_for_the_strict_policy(): void
    {
        // The policy runs only bundled scripts, so views may not carry inline handlers or <script> blocks,
        // and Alpine attributes take @jsv (a plain literal), not @js (JSON.parse, blocked by the CSP build).
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        $found = [];
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $text = file_get_contents($file->getPathname());
            if (preg_match('/\son(click|submit|change|input|load|keyup|keydown|focus|blur)\s*=/i', $text)
                || preg_match('/<script(?![^>]*\bsrc=)/i', $text)
                || str_contains($text, '@js(')) {
                $found[] = str_replace(resource_path('views').'/', '', $file->getPathname());
            }
        }
        $this->assertSame([], $found);
    }

    public function test_csv_cells_cannot_start_a_formula_but_numbers_stay_numbers(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", CsvReader::safe('=HYPERLINK("x")'));
        $this->assertSame("'+1+2", CsvReader::safe('+1+2'));
        $this->assertSame("'-2+3", CsvReader::safe('-2+3'));
        $this->assertSame("'@SUM(A1)", CsvReader::safe('@SUM(A1)'));
        $this->assertSame('-1,250.00', CsvReader::safe('-1,250.00'));
        $this->assertSame('-12.5%', CsvReader::safe('-12.5%'));
        $this->assertSame('42', CsvReader::safe(42));
    }

    public function test_a_new_password_or_deactivation_ends_the_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([[$user, 'a'], [$user, 'b'], [$other, 'c']] as [$u, $id]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $u->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);
        }

        $user->update(['phone' => '08000000000']);
        $this->assertSame(2, DB::table('sessions')->where('user_id', $user->id)->count(), 'other changes leave sessions alone');
        $user->forceFill(['password' => 'Another-password1'])->save();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());

        $other->update(['is_active' => false]);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $other->id)->count());
    }
}
