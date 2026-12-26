<?php
/**
 * Claesen Outdoor Lighting Platform - Microsoft Graph Mailer Transport
 * Path: Modules/Mailing/Mail/Transport/MicrosoftGraphTransport.php
 * 
 * Custom Symfony Mailer transport that uses Microsoft Graph API for email sending.
 */

namespace Modules\Mailing\Mail\Transport;

use Modules\Mailing\Exceptions\MailDeliveryException;
use Modules\Mailing\Services\MicrosoftGraphService;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Illuminate\Support\Facades\Log;

class MicrosoftGraphTransport extends AbstractTransport
{
    protected MicrosoftGraphService $graphService;

    public function __construct(MicrosoftGraphService $graphService)
    {
        parent::__construct();
        $this->graphService = $graphService;
    }

    /**
     * Send the message using Microsoft Graph API.
     */
    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $payload = $this->getPayload($email);
        $mailbox = $this->resolveMailbox($this->getSenderEmail($email));

        if (!$this->graphService->sendMail($mailbox, $payload)) {
            Log::error("Microsoft Graph Transport: Failed to send email via Graph API.");
            // CLA-681: carry the structured Graph reason (status + code) up to the caller.
            $reason = $this->graphService->lastFailureReason();
            if ($reason !== null) {
                throw new MailDeliveryException($reason);
            }
            throw new \Exception("Failed to send email via Microsoft Graph API.");
        }
    }

    /**
     * Convert Symfony Email to Microsoft Graph API payload.
     */
    protected function getPayload(Email $email): array
    {
        $bodyType = $email->getHtmlBody() ? 'html' : 'text';
        $bodyContent = $email->getHtmlBody() ?: $email->getTextBody();

        $payload = [
            'message' => [
                'subject' => $email->getSubject(),
                'body' => [
                    'contentType' => $bodyType,
                    'content' => $bodyContent,
                ],
                'toRecipients' => [],
                'replyTo' => [],
                // F4/CLA-473: the sender NAME used to always be the global
                // config('mail.from.name'), even when the Mailable's own
                // From already carried a different one (e.g. a per-site
                // name — see Modules\Website\Mail\NewConsultationRequestMail)
                // — only the address respected the Mailable. Both fields
                // now respect it the same way.
                'from' => [
                    'emailAddress' => [
                        'address' => $email->getFrom()[0]->getAddress() ?? config('mail.from.address'),
                        'name' => $email->getFrom()[0]->getName() ?: config('mail.from.name'),
                    ],
                ],
                'sender' => [
                    'emailAddress' => [
                        'address' => $email->getFrom()[0]->getAddress() ?? config('mail.from.address'),
                        'name' => $email->getFrom()[0]->getName() ?: config('mail.from.name'),
                    ],
                ],
            ],
            'saveToSentItems' => 'true',
        ];

        // Add To Recipients
        foreach ($email->getTo() as $to) {
            $payload['message']['toRecipients'][] = [
                'emailAddress' => ['address' => $to->getAddress(), 'name' => $to->getName()],
            ];
        }

        // Add Reply-To Recipients
        foreach ($email->getReplyTo() as $replyTo) {
            $payload['message']['replyTo'][] = [
                'emailAddress' => ['address' => $replyTo->getAddress(), 'name' => $replyTo->getName()],
            ];
        }

        // Add Carbon Copy (CC) if present
        if ($email->getCc()) {
            foreach ($email->getCc() as $cc) {
                $payload['message']['ccRecipients'][] = [
                    'emailAddress' => ['address' => $cc->getAddress()],
                ];
            }
        }

        // Add attachments (incluye tanto adjuntos normales como imagenes
        // embebidas via $message->embed() — sin isInline/contentId, Graph
        // las manda como adjunto descargable suelto y el <img src="cid:...">
        // del HTML queda roto en el cliente de correo).
        $attachments = $email->getAttachments();
        if (!empty($attachments)) {
            $payload['message']['attachments'] = [];
            foreach ($attachments as $attachment) {
                $item = [
                    '@odata.type'  => '#microsoft.graph.fileAttachment',
                    'name'         => $attachment->getFilename() ?? 'attachment',
                    'contentType'  => $attachment->getMediaType() . '/' . $attachment->getMediaSubType(),
                    'contentBytes' => base64_encode($attachment->getBody()),
                ];

                if ($attachment->hasContentId()) {
                    $item['isInline'] = true;
                    $item['contentId'] = $attachment->getContentId();
                }

                $payload['message']['attachments'][] = $item;
            }
        }

        // List-Unsubscribe: Graph JSON `internetMessageHeaders` only accepts
        // `x-` names and MIME sendMail strips custom headers, so the header is
        // delivered through the MAPI property PidTagListUnsubscribe (0x1045),
        // which Exchange emits as the List-Unsubscribe header
        // (Microsoft Q&A 2128545). List-Unsubscribe-Post cannot be sent via Graph.
        $headers = $email->getHeaders();
        if ($headers->has('List-Unsubscribe')) {
            $payload['message']['singleValueExtendedProperties'] = [
                ['id' => 'String 0x1045', 'value' => $headers->get('List-Unsubscribe')->getBodyAsString()],
            ];
        }

        return $payload;
    }

    /**
     * Get the sender email address.
     */
    protected function getSenderEmail(Email $email): string
    {
        $from = $email->getFrom();
        return count($from) > 0 ? $from[0]->getAddress() : config('mail.from.address');
    }

    /**
     * CLA-699: mailbox used in /users/{mailbox}/sendMail. A configured alias
     * (case-insensitive) maps to its real mailbox; message.from/sender keep the
     * alias. Unmapped senders use their own address.
     */
    protected function resolveMailbox(string $from): string
    {
        $aliases = config('mail.mailers.microsoft-graph.mailbox_aliases');

        if (!is_array($aliases) || $aliases === []) {
            return $from;
        }

        return $aliases[strtolower($from)] ?? $from;
    }

    /**
     * String representation of the transport.
     */
    public function __toString(): string
    {
        return 'microsoft-graph';
    }
}
