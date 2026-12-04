<?php

declare(strict_types=1);

namespace Modules\Opportunities\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Modules\Opportunities\Models\Opportunity;
use Modules\Opportunities\Models\OpportunityEvaluation;
use Modules\Opportunities\Models\OpportunityNotice;

/**
 * The weekly "qualified pipeline" digest. Plain Mailable, synchronous send
 * (same transport pattern as Modules\Performance\Emails\WatchdogRiskReportMail)
 * -- never routed through Modules\Mailing's campaign contract.
 */
class WeeklyPipelineDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{opportunity: Opportunity, evaluation: OpportunityEvaluation, notice: OpportunityNotice}>  $items
     */
    public function __construct(public array $items) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address('hostmaster@claesen-verlichting.be', 'Claesen Outdoor Lighting Platform'),
            subject: 'Weekly qualified pipeline — Claesen Outdoor Lighting Platform',
            replyTo: [
                new Address('no-reply@claesen-verlichting.be', 'No-Reply'),
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'opportunities::emails.weekly-digest',
            with: ['items' => $this->items],
        );
    }
}
