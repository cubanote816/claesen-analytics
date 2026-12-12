<?php

declare(strict_types=1);

namespace Modules\Mailing\Tests\Unit;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Mail\Mailer;
use Modules\Mailing\Mail\Transport\MicrosoftGraphTransport;
use Modules\Mailing\Services\MicrosoftGraphService;
use Tests\TestCase;

/**
 * S3a/S3c end to end: a Mailable's List-Unsubscribe header travels Laravel ->
 * Symfony -> MicrosoftGraphTransport and reaches Graph unfolded as the
 * PidTagListUnsubscribe extended property; List-Unsubscribe-Post never does.
 */
class MicrosoftGraphTransportHeaderPipelineTest extends TestCase
{
    public function test_long_list_unsubscribe_header_survives_the_mailable_pipeline(): void
    {
        config(['mail.mailers.microsoft-graph.mailbox_aliases' => []]);

        $value = '<https://example.test/unsubscribe/'.str_repeat('a', 250)
            .'>, <mailto:afmelden@example.test?subject=afmelden>';

        $graph = $this->createMock(MicrosoftGraphService::class);
        $graph->expects($this->once())->method('sendMail')
            ->with('sender@example.test', $this->callback(function (array $payload) use ($value): bool {
                $this->assertSame(
                    [['id' => 'String 0x1045', 'value' => $value]],
                    $payload['message']['singleValueExtendedProperties'],
                );
                $this->assertArrayNotHasKey('internetMessageHeaders', $payload['message']);
                $this->assertStringNotContainsString('List-Unsubscribe=One-Click', (string) json_encode($payload));

                return true;
            }))
            ->willReturn(true);

        $mail = new class($value) extends Mailable
        {
            public function __construct(private string $value) {}

            public function headers(): Headers
            {
                return new Headers(text: [
                    'List-Unsubscribe' => $this->value,
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                ]);
            }
        };

        $mail->from('sender@example.test', 'Sender')
            ->to('recipient@example.test')
            ->subject('Header pipeline')
            ->html('<p>Body</p>')
            ->send(new Mailer('probe', app('view'), new MicrosoftGraphTransport($graph)));
    }
}
