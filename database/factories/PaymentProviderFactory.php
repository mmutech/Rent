<?php

namespace Database\Factories;

use App\Models\PaymentProvider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentProvider>
 */
class PaymentProviderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->company().' Pay',
            'slug' => 'provider-'.$this->faker->unique()->slug(2),
            'driver' => PaymentProvider::DRIVER_TOPIFY,
            'description' => $this->faker->sentence(),
            'is_active' => true,
            'is_default' => false,
            'sort_order' => $this->faker->numberBetween(0, 10),
            'mode' => 'sandbox',
            'secret_key' => 'sk_test_'.$this->faker->bothify('????????????????'),
            'webhook_secret' => 'whsec_'.$this->faker->bothify('????????????????'),
            'public_key' => 'pk_test_'.$this->faker->bothify('????????????????'),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }

    public function manual(): static
    {
        return $this->state(fn (): array => [
            'driver' => PaymentProvider::DRIVER_MANUAL,
            'secret_key' => null,
            'webhook_secret' => null,
            'public_key' => null,
            'config' => [
                'bank_name' => 'PalmPay MFB',
                'account_number' => '6600123456',
                'account_name' => 'Rent Manager',
                'instructions' => 'Transfer the exact amount and quote your payment reference.',
            ],
        ]);
    }
}
