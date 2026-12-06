<?php

declare(strict_types=1);

namespace Modules\Website\Tests\Unit;

use Illuminate\Support\Facades\Validator;
use Modules\Website\Rules\AnnouncementCtaUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AnnouncementCtaUrlTest extends TestCase
{
    /** @return array<string, array{0: string, 1: bool}> */
    public static function urls(): array
    {
        return [
            ['https://claesen.be/x', true],
            ['http://a.be', true],
            ['mailto:info@claesen.be', true],
            ['/contact/', true],
            ['/', true],
            ['mailto:nope', false],
            ['javascript:alert(1)', false],
            ['//evil.com', false],
            ['contact', false],
            ['data:text/html,x', false],
            ['ftp://x.be', false],
            ['/con tact', false],
            ['https://', false],
        ];
    }

    #[DataProvider('urls')]
    public function test_rule(string $url, bool $valid): void
    {
        $v = Validator::make(['u' => $url], ['u' => [new AnnouncementCtaUrl]]);

        $this->assertSame($valid, $v->passes(), $url);
    }
}
