<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Unit;

use Modules\Website\Support\AnnouncementCtaUrlNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * odd/tasks/announcement-cta-tab-ai-translation.md S9 — a button URL that points
 * at the site itself is stored as an internal path.
 */
final class AnnouncementCtaUrlNormalizerTest extends TestCase
{
    private const OWN = ['claesen.be', 'www.claesen.be', 'stage.claesen.test'];

    /** @return array<string, array{0: ?string, 1: ?string}> */
    public static function urls(): array
    {
        return [
            'query and fragment kept' => ['https://www.claesen.be/contact/?a=1#x', '/contact/?a=1#x'],
            'apex host' => ['https://claesen.be/projecten/', '/projecten/'],
            'http scheme' => ['http://claesen.be/contact/', '/contact/'],
            'bare host' => ['https://claesen.be', '/'],
            'bare host with slash' => ['https://www.claesen.be/', '/'],
            'bare host with query' => ['https://claesen.be?a=1', '/?a=1'],
            'uppercase host' => ['https://WWW.Claesen.BE/Contact/', '/Contact/'],
            'trailing dot' => ['https://claesen.be./contact/', '/contact/'],
            'port 443' => ['https://claesen.be:443/contact/', '/contact/'],
            'port 80' => ['http://claesen.be:80/contact/', '/contact/'],
            'extra configured host' => ['https://stage.claesen.test/contact/', '/contact/'],
            'other port is another origin' => ['https://claesen.be:8443/contact/', 'https://claesen.be:8443/contact/'],
            'external host' => ['https://example.com/contact/', 'https://example.com/contact/'],
            'look-alike host' => ['https://claesen.be.evil.test/', 'https://claesen.be.evil.test/'],
            'credentials in url' => ['https://claesen.be@evil.test/', 'https://claesen.be@evil.test/'],
            'mailto' => ['mailto:info@claesen.be', 'mailto:info@claesen.be'],
            'path' => ['/contact/?a=1#x', '/contact/?a=1#x'],
            'null' => [null, null],
            'empty' => ['', ''],
        ];
    }

    #[DataProvider('urls')]
    public function test_normalize(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, AnnouncementCtaUrlNormalizer::normalize($input, self::OWN));
    }

    public function test_no_own_hosts_changes_nothing(): void
    {
        $this->assertSame('https://claesen.be/x', AnnouncementCtaUrlNormalizer::normalize('https://claesen.be/x', []));
    }

    /** @return array<string, array{0: ?string, 1: array<int, string>, 2: array<int, string>}> */
    public static function hostSets(): array
    {
        return [
            'bare domain' => ['claesen.be', [], ['claesen.be', 'www.claesen.be']],
            'www domain' => ['www.claesen.be', [], ['claesen.be', 'www.claesen.be']],
            'domain with scheme and path' => ['https://Claesen.be/', ['stage.x.test'], ['claesen.be', 'www.claesen.be', 'stage.x.test']],
            'no domain' => [null, ['stage.x.test'], ['stage.x.test']],
            'empty domain' => ['', [], []],
        ];
    }

    /**
     * @param  array<int, string>  $extra
     * @param  array<int, string>  $expected
     */
    #[DataProvider('hostSets')]
    public function test_own_hosts(?string $domain, array $extra, array $expected): void
    {
        $this->assertEqualsCanonicalizing($expected, AnnouncementCtaUrlNormalizer::ownHosts($domain, $extra));
    }
}
