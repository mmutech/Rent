<?php

namespace App\Actions\Payments;

use Carbon\CarbonInterface;

class GatewayVerification
{
    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PENDING = 'pending';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $status,
        public ?int $amountKobo = null,
        public ?string $reference = null,
        public ?CarbonInterface $paidAt = null,
        public array $raw = [],
    ) {}

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}
