<?php

namespace App\Models;

use Database\Factories\PaymentProviderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PaymentProvider extends Model
{
    /** @use HasFactory<PaymentProviderFactory> */
    use HasFactory;

    public const DRIVER_TOPIFY = 'topify';

    public const DRIVER_PAYSTACK = 'paystack';

    public const DRIVER_MANUAL = 'manual';

    protected $fillable = [
        'name',
        'slug',
        'driver',
        'description',
        'is_active',
        'is_default',
        'sort_order',
        'mode',
        'public_key',
        'secret_key',
        'webhook_secret',
        'base_url',
        'config',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
            'secret_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'config' => 'array',
        ];
    }

    /**
     * @var list<string>
     */
    protected $hidden = [
        'secret_key',
        'webhook_secret',
    ];

    protected static function booted(): void
    {
        static::saved(function (self $provider): void {
            if ($provider->is_default) {
                static::query()
                    ->whereKeyNot($provider->getKey())
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });

        static::deleted(function (self $provider): void {
            if (! $provider->is_default) {
                return;
            }

            $replacement = static::query()->active()->ordered()->first();

            if ($replacement) {
                $replacement->forceFill(['is_default' => true])->save();
            }
        });
    }

    /**
     * @param  Builder<PaymentProvider>  $query
     * @return Builder<PaymentProvider>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<PaymentProvider>  $query
     * @return Builder<PaymentProvider>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Merge database credentials with environment defaults for this driver.
     *
     * @return array<string, mixed>
     */
    public function driverConfig(): array
    {
        $defaults = config('services.'.$this->driver, []);

        return is_array($defaults) ? [
            ...$defaults,
            'public_key' => filled($this->public_key) ? $this->public_key : ($defaults['public_key'] ?? null),
            'secret_key' => filled($this->secret_key) ? $this->secret_key : ($defaults['secret_key'] ?? null),
            'webhook_secret' => filled($this->webhook_secret) ? $this->webhook_secret : ($defaults['webhook_secret'] ?? null),
            'base_url' => filled($this->base_url) ? $this->base_url : ($defaults['base_url'] ?? null),
            'mode' => $this->mode ?: ($defaults['mode'] ?? 'sandbox'),
            'config' => is_array($this->config) && $this->config !== []
                ? $this->config
                : (is_array($defaults['config'] ?? null) ? $defaults['config'] : []),
        ] : [
            'public_key' => $this->public_key,
            'secret_key' => $this->secret_key,
            'webhook_secret' => $this->webhook_secret,
            'base_url' => $this->base_url,
            'mode' => $this->mode ?: 'sandbox',
            'config' => is_array($this->config) ? $this->config : [],
        ];
    }

    public function hasCredentials(): bool
    {
        $settings = $this->driverConfig();

        if (in_array($this->driver, [self::DRIVER_TOPIFY, self::DRIVER_PAYSTACK], true)) {
            return filled($settings['secret_key']);
        }

        if ($this->driver === self::DRIVER_MANUAL) {
            $details = is_array($settings['config']) ? $settings['config'] : [];

            return filled($details['bank_name'] ?? null) && filled($details['account_number'] ?? null);
        }

        return true;
    }

    public function isAvailable(): bool
    {
        return $this->is_active && $this->hasCredentials();
    }

    public function maskedSecretKey(): ?string
    {
        $secret = $this->driverConfig()['secret_key'];

        if (! is_string($secret) || $secret === '') {
            return null;
        }

        $prefix = str_contains($secret, '_') ? Str::before($secret, '_').'_' : '';

        return strlen($secret) <= 8
            ? $prefix.'••••'
            : $prefix.str_repeat('•', 4).substr($secret, -4);
    }

    /**
     * @return array<string, mixed>
     */
    public function displayConfig(): array
    {
        $config = $this->driverConfig()['config'];
        $config = is_array($config) ? $config : [];

        return [
            'bank_name' => $config['bank_name'] ?? null,
            'account_number' => $config['account_number'] ?? null,
            'account_name' => $config['account_name'] ?? null,
            'instructions' => $config['instructions'] ?? null,
        ];
    }
}
