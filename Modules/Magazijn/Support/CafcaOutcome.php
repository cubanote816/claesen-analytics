<?php

namespace Modules\Magazijn\Support;

/**
 * KNX-85: the answer of CafcaWriteBack for a preview or a send, for the API and the panel.
 *
 * status: ready (preview only) | sent | changed (CAFCA no longer holds what the user saw) | moved
 * (a CAFCA movement after the count) | no_signature | refused | failed | disabled | already_sent.
 */
final readonly class CafcaOutcome
{
    public function __construct(
        public string $status,
        public ?string $reason = null,
        public ?string $operation = null,
        public ?string $login = null,
        public ?string $warehouse = null,
        public ?int $locationId = null,
        public ?string $position = null,
        public ?string $quantityBefore = null,
        public ?string $quantityAfter = null,
        public ?int $historyId = null,
        public bool $forced = false,
    ) {}

    public function with(string $status, ?string $reason = null, ?int $historyId = null): self
    {
        return new self($status, $reason, $this->operation, $this->login, $this->warehouse, $this->locationId, $this->position, $this->quantityBefore, $this->quantityAfter, $historyId, $this->forced);
    }

    public function withLocation(?int $locationId): self
    {
        return new self($this->status, $this->reason, $this->operation, $this->login, $this->warehouse, $locationId, $this->position, $this->quantityBefore, $this->quantityAfter, $this->historyId, $this->forced);
    }

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }

    public function wasSent(): bool
    {
        return $this->status === 'sent';
    }

    /** The user-facing sentence (current locale). */
    public function message(): string
    {
        $text = __("magazijn.cafca.status.{$this->status}");

        return $this->reason === null ? $text : $text.' '.__("magazijn.cafca.reason.{$this->reason}");
    }

    /** MAG-12 S6: what the app shows after a guest count. @return array{status: string, reason: ?string, message: string} */
    public function only(): array
    {
        return ['status' => $this->status, 'reason' => $this->reason, 'message' => $this->message()];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'reason' => $this->reason,
            'operation' => $this->operation,
            'cafca_login' => $this->login,
            'warehouse' => $this->warehouse,
            'position' => $this->position,
            'quantity_before' => $this->quantityBefore === null ? null : (float) $this->quantityBefore,
            'quantity_after' => $this->quantityAfter === null ? null : (float) $this->quantityAfter,
            'history_id' => $this->historyId,
            'forced' => $this->forced,
            'message' => $this->message(),
        ];
    }
}
