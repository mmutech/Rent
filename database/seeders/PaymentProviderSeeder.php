<?php

namespace Database\Seeders;

use App\Models\PaymentProvider;
use Illuminate\Database\Seeder;

class PaymentProviderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $topify = $this->seedProvider('topify', [
            'name' => 'Topify',
            'driver' => PaymentProvider::DRIVER_TOPIFY,
            'description' => 'Instant bank transfer via dynamic NUBAN account (NIP / PalmPay rails). Auto-verifies payment within seconds.',
            'sort_order' => 1,
            'public_key' => config('services.topify.public_key'),
            'secret_key' => config('services.topify.secret_key'),
            'webhook_secret' => config('services.topify.webhook_secret'),
            'base_url' => config('services.topify.base_url'),
            'mode' => config('services.topify.mode', 'sandbox'),
            'is_active' => filled(config('services.topify.secret_key')),
        ]);

        $paystack = $this->seedProvider('paystack', [
            'name' => 'Paystack',
            'driver' => PaymentProvider::DRIVER_PAYSTACK,
            'description' => 'Pay online with card, bank transfer, or USSD via Paystack hosted checkout.',
            'sort_order' => 2,
            'public_key' => config('services.paystack.public_key'),
            'secret_key' => config('services.paystack.secret_key'),
            'webhook_secret' => config('services.paystack.webhook_secret'),
            'base_url' => config('services.paystack.base_url'),
            'mode' => config('services.paystack.mode', 'sandbox'),
            'is_active' => filled(config('services.paystack.secret_key')),
        ]);

        $bankConfig = array_filter(config('services.manual.config', []), fn ($value): bool => filled($value));

        $manual = $this->seedProvider('bank-transfer', [
            'name' => 'Bank Transfer (Manual)',
            'driver' => PaymentProvider::DRIVER_MANUAL,
            'description' => 'Transfer to our company bank account. Confirmed by staff once received.',
            'sort_order' => 3,
            'config' => $bankConfig,
            'is_active' => true,
        ]);

        $topify->refresh();
        $paystack->refresh();
        $manual->refresh();

        if (PaymentProvider::query()->where('is_default', true)->where('is_active', true)->exists()) {
            return;
        }

        $default = collect([$topify, $paystack, $manual])->first(fn (PaymentProvider $provider): bool => $provider->isAvailable());

        if ($default) {
            $default->forceFill(['is_default' => true])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedProvider(string $slug, array $attributes): PaymentProvider
    {
        $provider = PaymentProvider::query()->firstOrNew(['slug' => $slug]);

        $defaults = [
            'is_active' => false,
            'is_default' => false,
            'sort_order' => 0,
            'config' => null,
            ...$attributes,
        ];

        foreach ($defaults as $key => $value) {
            if (! $provider->exists || in_array($key, ['name', 'driver', 'description', 'sort_order', 'base_url', 'mode'], true)) {
                $provider->{$key} = $value;
            }
        }

        foreach (['public_key', 'secret_key', 'webhook_secret'] as $key) {
            if (blank($provider->{$key}) && filled($attributes[$key] ?? null)) {
                $provider->{$key} = $attributes[$key];
            }
        }

        if (! $provider->exists && array_key_exists('config', $attributes)) {
            $provider->config = $attributes['config'] ?: null;
        }

        if (blank($provider->config) && ! empty($attributes['config'])) {
            $provider->config = $attributes['config'];
        }

        $provider->save();

        return $provider;
    }
}
