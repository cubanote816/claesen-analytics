<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * CLA-576 — Vertex AI is used as the Gemini access layer specifically for
 * EU data residency (CLA-442). A hardcoded non-EU region anywhere in the
 * codebase would silently defeat that the moment the env variable goes
 * missing. CLA-773 (S5, taking main's design): there is NO default endpoint at
 * all, so a missing GEMINI_API_URL fails closed instead of reaching any
 * region; whatever URL IS configured must still be europe-west1, and no
 * source literal may name another region.
 */
class GeminiEuResidencyTest extends TestCase
{
    // CLAUDE.md rule 16 / CLA-732 S3 — only europe-west1 (St. Ghislain, BE):
    // not europe-west2 (London), not europe-west6 (Zurich), not any other region.
    private const REQUIRED_HOST = 'europe-west1-aiplatform.googleapis.com';

    // The Vertex project-location shape: /v1/projects/<project>/locations/europe-west1/...
    private const REQUIRED_PATH_PATTERN = '#^/v1/projects/[^/]+/locations/europe-west1/#';

    private const CONFIG_DEFAULT_PATTERN = "#env\(\s*'GEMINI_API_URL'\s*,\s*'([^']*)'#";

    private const FOREIGN_HOST_PATTERN = '#https?://(?!europe-west1-aiplatform\.googleapis\.com)[a-z0-9-]+-aiplatform\.googleapis\.com#i';

    /**
     * The endpoint is parsed, not pattern-matched: a query string or fragment
     * can never satisfy the host or the region path.
     */
    private static function isEuropeWest1Endpoint(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return false;
        }

        // Independent checks: any one of user, pass or port rejects the URL.
        if (($parts['scheme'] ?? null) !== 'https'
            || ($parts['host'] ?? null) !== self::REQUIRED_HOST
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])) {
            return false;
        }

        $path = $parts['path'] ?? '';

        // The region sits in the project-location position and no other
        // /locations/ segment appears anywhere in the path.
        $segments = array_filter(explode('/', $path), static fn (string $segment): bool => $segment !== '');
        $locations = count(array_filter($segments, static fn (string $segment): bool => $segment === 'locations'));

        return preg_match(self::REQUIRED_PATH_PATTERN, $path) === 1
            && $locations === 1;
    }

    /**
     * The URL literal used as the GEMINI_API_URL default in a config source.
     */
    private static function configDefaultUrl(string $source): ?string
    {
        return preg_match(self::CONFIG_DEFAULT_PATTERN, $source, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonWest1Urls(): array
    {
        return [
            'us-central1' => ['https://us-central1-aiplatform.googleapis.com/v1/projects/p/locations/us-central1/publishers/google/models/m:generateContent'],
            'europe-west2' => ['https://europe-west2-aiplatform.googleapis.com/v1/projects/p/locations/europe-west2/publishers/google/models/m:generateContent'],
            'europe-west6' => ['https://europe-west6-aiplatform.googleapis.com/v1/projects/p/locations/europe-west6/publishers/google/models/m:generateContent'],
            'west1 host, west2 path' => ['https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west2/publishers/google/models/m:generateContent'],
            'west2 path, west1 only in the query' => ['https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west2/publishers/google/models/m:generateContent?x=/locations/europe-west1/'],
            'west2 path, west1 only in the fragment' => ['https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west2/m:generateContent#/locations/europe-west1/'],
            'http scheme' => ['http://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent'],
            'explicit :443 port' => ['https://europe-west1-aiplatform.googleapis.com:443/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent'],
            'user only' => ['https://user@europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent'],
            'user and pass' => ['https://user:pw@europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent'],
            'uppercase foreign host' => ['https://EUROPE-WEST2-AIPLATFORM.GOOGLEAPIS.COM/v1/projects/p/locations/europe-west2/publishers/google/models/m:generateContent'],
            'west1 segment not in the project-location position' => ['https://europe-west1-aiplatform.googleapis.com/v1/x/locations/europe-west1/projects/p/locations/europe-west2/publishers/google/models/m:generateContent'],
            'west1 first, a second locations segment follows' => ['https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/locations/europe-west2/m:generateContent'],
            'two adjacent locations segments' => ['https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/locations/europe-west1/publishers/google/models/m:generateContent'],
            // The region pattern alone accepts this; only a real segment count rejects it.
            'project named locations before the region' => ['https://europe-west1-aiplatform.googleapis.com/v1/projects/locations/locations/europe-west1/publishers/google/models/m:generateContent'],
            'path not starting with the v1 project shape' => ['https://europe-west1-aiplatform.googleapis.com/other/locations/europe-west1/m:generateContent'],
        ];
    }

    #[DataProvider('nonWest1Urls')]
    public function test_the_patterns_reject_every_region_other_than_europe_west1(string $url): void
    {
        $this->assertFalse(self::isEuropeWest1Endpoint($url));
        $default = self::configDefaultUrl("env('GEMINI_API_URL', '{$url}')");
        $this->assertSame($url, $default);
        $this->assertFalse(self::isEuropeWest1Endpoint((string) $default));
    }

    public function test_the_foreign_host_pattern_flags_other_regions_but_not_europe_west1(): void
    {
        $this->assertSame(0, preg_match(self::FOREIGN_HOST_PATTERN, 'https://europe-west1-aiplatform.googleapis.com/v1'));
        $this->assertSame(1, preg_match(self::FOREIGN_HOST_PATTERN, 'https://europe-west2-aiplatform.googleapis.com/v1'));
        $this->assertSame(1, preg_match(self::FOREIGN_HOST_PATTERN, 'https://europe-west6-aiplatform.googleapis.com/v1'));
        $this->assertSame(1, preg_match(self::FOREIGN_HOST_PATTERN, 'https://us-central1-aiplatform.googleapis.com/v1'));
        $this->assertSame(1, preg_match(self::FOREIGN_HOST_PATTERN, "\$u = 'http://us-central1-aiplatform.googleapis.com/v1';"));
        $this->assertSame(0, preg_match(self::FOREIGN_HOST_PATTERN, 'http://europe-west1-aiplatform.googleapis.com/v1'));
        $this->assertSame(1, preg_match(self::FOREIGN_HOST_PATTERN, 'https://US-CENTRAL1-AIPLATFORM.GOOGLEAPIS.COM/v1'));
        $this->assertSame(1, preg_match(self::FOREIGN_HOST_PATTERN, 'https://Europe-West2-aiplatform.googleapis.com/v1'));
        $this->assertSame(0, preg_match(self::FOREIGN_HOST_PATTERN, 'https://EUROPE-WEST1-AIPLATFORM.GOOGLEAPIS.COM/v1'));
    }

    public function test_the_endpoint_check_accepts_the_valid_europe_west1_url(): void
    {
        $this->assertTrue(self::isEuropeWest1Endpoint('https://europe-west1-aiplatform.googleapis.com/v1/projects/p/locations/europe-west1/publishers/google/models/m:generateContent'));
    }

    public function test_the_configured_gemini_endpoint_when_present_is_europe_west1(): void
    {
        $url = (string) config('services.gemini.url');

        // No default: an unset GEMINI_API_URL is empty (the gate fails closed on it).
        if ($url === '') {
            $this->assertSame('', $url);

            return;
        }

        $this->assertTrue(self::isEuropeWest1Endpoint($url), 'services.gemini.url must be https://'.self::REQUIRED_HOST.'.../locations/europe-west1/...');
    }

    public function test_the_documented_example_endpoint_is_europe_west1(): void
    {
        $example = File::get(base_path('.env.example'));

        $this->assertSame(1, preg_match('/^GEMINI_API_URL=(\S+)$/m', $example, $matches), '.env.example has no GEMINI_API_URL');
        $this->assertTrue(self::isEuropeWest1Endpoint($matches[1]));
    }

    public function test_there_is_no_hard_coded_default_endpoint_in_the_config(): void
    {
        $contents = File::get(base_path('config/services.php'));

        $this->assertSame(1, preg_match("#'url'\s*=>\s*env\(\s*'GEMINI_API_URL'\s*\)#", $contents), "config/services.php must read env('GEMINI_API_URL') with no second argument");
        $this->assertNull(self::configDefaultUrl($contents), 'config/services.php must not carry a GEMINI_API_URL default');
        $this->assertSame(0, preg_match('#aiplatform\.googleapis\.com#i', $contents), 'config/services.php must not name a Vertex host');
    }

    public function test_no_php_source_references_a_vertex_host_other_than_europe_west1(): void
    {
        $offenders = [];

        foreach (['app', 'config', 'Modules', 'routes'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR)) {
                    continue;
                }

                if (preg_match(self::FOREIGN_HOST_PATTERN, $file->getContents()) === 1) {
                    $offenders[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                }
            }
        }

        $this->assertSame([], $offenders, 'Vertex AI hosts other than europe-west1 found in: '.implode(', ', $offenders));
    }
}
