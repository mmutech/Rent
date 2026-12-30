<?php

namespace App\Actions\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\PaymentProvider;
use Illuminate\Support\Collection;

class PaymentGatewayManager
{
    /** @var array<string, class-string<PaymentGateway>> */
    private array $drivers = [
        PaymentProvider::DRIVER_TOPIFY => TopifyGateway::class,
        PaymentProvider::DRIVER_PAYSTACK => PaystackGateway::class,
        PaymentProvider::DRIVER_MANUAL => ManualGateway::class,
    ];

    /** @var array<string, string> */
    private array $labels = [
        PaymentProvider::DRIVER_TOPIFY => 'Topify Gateway (Bank Transfer)',
        PaymentProvider::DRIVER_PAYSTACK => 'Paystack (Card, Transfer & USSD)',
        PaymentProvider::DRIVER_MANUAL => 'Manual Bank Transfer (Offline)',
    ];

    /**
     * Register an additional payment driver.
     *
     * @param  class-string<PaymentGateway>  $gatewayClass
     */
    public function register(string $driver, string $gatewayClass, ?string $label = null): void
    {
        $this->drivers[$driver] = $gatewayClass;

        if ($label !== null) {
            $this->labels[$driver] = $label;
        }
    }

    public function for(PaymentProvider $provider): PaymentGateway
    {
        return $this->forDriver((string) $provider->driver);
    }

    public function forDriver(string $driver): PaymentGateway
    {
        $class = $this->drivers[$driver] ?? null;

        if ($class === null) {
            throw new PaymentGatewayException("Unsupported payment gateway driver [{$driver}].");
        }

        return app($class);
    }

    /**
     * @return array<string, string>
     */
    public function driverOptions(): array
    {
        return $this->labels;
    }

    /**
     * Active providers that have all required credentials and can be offered at checkout.
     *
     * @return Collection<int, PaymentProvider>
     */
    public function selectableProviders(): Collection
    {
        return PaymentProvider::query()
            ->active()
            ->ordered()
            ->get()
            ->filter(fn (PaymentProvider $provider): bool => $provider->hasCredentials())
            ->values();
    }

    public function defaultProvider(): ?PaymentProvider
    {
        $providers = $this->selectableProviders();

        return $providers->firstWhere('is_default', true) ?? $providers->first();
    }
}
