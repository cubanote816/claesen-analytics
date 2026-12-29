<?php

namespace Modules\Core\Tests\Feature;

use Illuminate\Support\Facades\Config;
use Modules\Core\Services\Auth\FrontendRedirectService;
use Tests\TestCase;

/**
 * CLA-835: the field app (LightAtlas at service.claesen-verlichting.be) and Safety
 * each have their own URL. CORS and the Microsoft return URLs must accept both,
 * whatever FRONTEND_URL points to, so FRONTEND_URL can move to the field app
 * without breaking Safety.
 */
class AppUrlConfigTest extends TestCase
{
    private const SERVICE = 'https://service.claesen-verlichting.be';

    private const SAFETY = 'https://safety.claesen-verlichting.be';

    public function test_cors_allows_the_field_app_origin_whatever_frontend_url_is(): void
    {
        $cors = $this->loadConfig('config/cors.php', ['FRONTEND_URL' => self::SAFETY, 'SAFETY_URL' => null]);

        $this->assertContains(self::SERVICE, $cors['allowed_origins']);
    }

    public function test_cors_allows_the_safety_url_when_it_is_set(): void
    {
        $cors = $this->loadConfig('config/cors.php', ['FRONTEND_URL' => self::SERVICE, 'SAFETY_URL' => self::SAFETY]);

        $this->assertContains(self::SAFETY, $cors['allowed_origins']);
        $this->assertContains(self::SERVICE, $cors['allowed_origins']);
        // FRONTEND_URL equals the fixed field-app origin here: listed once.
        $this->assertSame(array_values(array_unique($cors['allowed_origins'])), $cors['allowed_origins']);
    }

    public function test_cors_still_allows_frontend_url_and_drops_unset_entries(): void
    {
        $cors = $this->loadConfig('config/cors.php', ['FRONTEND_URL' => 'https://frontend.example', 'SAFETY_URL' => null]);

        $this->assertContains('https://frontend.example', $cors['allowed_origins']);
        $this->assertNotContains('', $cors['allowed_origins']);
        $this->assertNotContains(null, $cors['allowed_origins']);
        $this->assertSame(array_values(array_unique($cors['allowed_origins'])), $cors['allowed_origins']);
    }

    public function test_microsoft_return_urls_include_the_safety_url_when_it_is_set(): void
    {
        $core = $this->loadConfig('Modules/Core/config/config.php', ['FRONTEND_URL' => self::SERVICE, 'SAFETY_URL' => self::SAFETY]);

        $this->assertContains(self::SAFETY, $core['frontend_redirect_urls']);
        $this->assertContains(self::SERVICE, $core['frontend_redirect_urls']);
    }

    public function test_microsoft_return_urls_still_include_frontend_url_and_drop_unset_entries(): void
    {
        $core = $this->loadConfig('Modules/Core/config/config.php', ['FRONTEND_URL' => 'https://frontend.example', 'SAFETY_URL' => null]);

        $this->assertContains('https://frontend.example', $core['frontend_redirect_urls']);
        $this->assertNotContains('', $core['frontend_redirect_urls']);
        $this->assertNotContains(null, $core['frontend_redirect_urls']);
    }

    public function test_safety_return_url_is_accepted_after_frontend_url_moves_to_the_field_app(): void
    {
        $core = $this->loadConfig('Modules/Core/config/config.php', ['FRONTEND_URL' => self::SERVICE, 'SAFETY_URL' => self::SAFETY]);
        Config::set('core.frontend_redirect_urls', $core['frontend_redirect_urls']);

        $redirects = app(FrontendRedirectService::class);

        $this->assertNotNull($redirects->resolve(self::SAFETY.'/inspections/5'));
        $this->assertTrue($redirects->sameOrigin($redirects->resolve(self::SAFETY.'/inspections/5'), self::SAFETY));
        $this->assertNotNull($redirects->resolve(self::SERVICE.'/'));
        $this->assertNull($redirects->resolve('https://evil.example/'));
    }

    /**
     * Evaluate a config file with the given environment values, then restore them.
     *
     * @param  array<string, string|null>  $env
     * @return array<string, mixed>
     */
    private function loadConfig(string $relativePath, array $env): array
    {
        $saved = [];

        foreach ($env as $key => $value) {
            $saved[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];

            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $_SERVER[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        try {
            return require base_path($relativePath);
        } finally {
            foreach ($saved as $key => [$envValue, $serverValue, $process]) {
                unset($_ENV[$key], $_SERVER[$key]);
                putenv($key);
                $envValue === null || $_ENV[$key] = $envValue;
                $serverValue === null || $_SERVER[$key] = $serverValue;
                $process === false || putenv("{$key}={$process}");
            }
        }
    }
}
