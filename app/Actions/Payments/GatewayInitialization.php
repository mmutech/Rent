<?php

namespace App\Actions\Payments;

use Carbon\CarbonInterface;

class GatewayInitialization
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $reference,
        public string $mode = 'redirect',
        public ?string $accountNumber = null,
        public ?string $accountName = null,
        public ?string $bankName = null,
        public ?string $checkoutUrl = null,
        public ?string $accessCode = null,
        public ?CarbonInterface $expiresAt = null,
        public string $instructions = '',
        public array $raw = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toStorageArray(): array
    {
        return array_filter([
            'reference' => $this->reference,
            'mode' => $this->mode,
            'account_number' => $this->accountNumber,
            'account_name' => $this->accountName,
            'bank_name' => $this->bankName,
            'checkout_url' => $this->checkoutUrl,
            'access_code' => $this->accessCode,
            'expires_at' => $this->expiresAt?->toIso8601String(),
            'instructions' => $this->instructions,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
