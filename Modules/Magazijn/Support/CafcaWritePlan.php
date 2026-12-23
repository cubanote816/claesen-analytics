<?php

namespace Modules\Magazijn\Support;

use Illuminate\Support\Carbon;

/** KNX-85: everything CafcaWriteBack will write for one product, worked out before anything is sent. */
final readonly class CafcaWritePlan
{
    public function __construct(
        /** 'stock' (Operation A) or 'location' (Operation B). */
        public string $operation,
        public int $artId,
        public int $artType,
        public string $login,
        public ?int $locationId,
        public ?string $warehouse,
        public string $position,
        /** The quantity the user saw in CAFCA (null for a location that does not exist yet). */
        public ?string $before,
        public string $after,
        public Carbon $countedAt,
        public int $version,
        public bool $force,
    ) {}

    public function withLocationId(?int $locationId): self
    {
        return new self($this->operation, $this->artId, $this->artType, $this->login, $locationId, $this->warehouse, $this->position, $this->before, $this->after, $this->countedAt, $this->version, $this->force);
    }

    public function outcome(string $status, ?string $reason = null, ?int $historyId = null, bool $forced = false): CafcaOutcome
    {
        return new CafcaOutcome($status, $reason, $this->operation, $this->login, $this->warehouse, $this->locationId, $this->position, $this->before, $this->after, $historyId, $forced);
    }
}
