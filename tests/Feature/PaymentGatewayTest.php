<?php

namespace Tests\Feature;

use App\Actions\Bookings\ManageBookingReservation;
use App\Actions\Payments\PaymentGatewayManager;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentProvider;
use App\Models\Property;
use App\Models\User;
use Database\Seeders\PaymentProviderSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'services.topify.secret_key' => null,
            'services.topify.public_key' => null,
            'services.topify.webhook_secret' => null,
            'services.paystack.secret_key' => null,
            'services.paystack.public_key' => null,
            'services.paystack.webhook_secret' => null,
        ]);
    }

    private function makeUserWithPermissions(array $permissions, ?string $role = null): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create([
            'email_verified_at' => now(),
            'is_verified' => true,
            'is_active' => true,
        ]);

        if ($role !== null) {
            $user->assignRole($role);
        }

        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    private function makeAdmin(): User
    {
        return $this->makeUserWithPermissions([], 'Admin');
    }

    private function makeTenant(): User
    {
        return $this->makeUserWithPermissions([], 'Tenant');
    }

    private function makeAvailableProperty(float $amount = 2500.00): Property
    {
        return Property::factory()->create([
            'status' => Property::STATUS_AVAILABLE,
            'amount' => $amount,
        ]);
    }

    private function makeReservation(Property $property, User $tenant, ?float $totalPrice = null): Booking
    {
        return app(ManageBookingReservation::class)->createReservation([
            'user_id' => $tenant->id,
            'property_id' => $property->id,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'total_price' => $totalPrice ?? (float) $property->amount,
        ]);
    }

    private function makeTopifyProvider(array $overrides = []): PaymentProvider
    {
        return PaymentProvider::factory()->create([
            'name' => 'Topify',
            'slug' => 'topify-'.uniqid(),
            'driver' => PaymentProvider::DRIVER_TOPIFY,
            'is_active' => true,
            'is_default' => false,
            'mode' => 'sandbox',
            'base_url' => 'https://apipay.topify.ng',
            'public_key' => 'pk_test_1234567890',
            'secret_key' => 'sk_test_topifysecret123456',
            'webhook_secret' => 'whsec_topifywebhooksecret',
            ...$overrides,
        ]);
    }

    private function topifyInitializePayload(string $reference): array
    {
        return [
            'status' => true,
            'message' => 'Transfer payment account generated successfully.',
            'data' => [
                'reference' => $reference,
                'access_code' => 'chk_ABC123XYZ',
                'checkout_url' => '{{API_HOST}}/checkout/chk_ABC123XYZ',
                'account_number' => '9988776655',
                'account_name' => 'John Doe - Topify',
                'bank_name' => 'PalmPay MFB',
                'expires_at' => now()->addMinutes(30)->format('Y-m-d H:i:s'),
            ],
            'errors' => null,
        ];
    }

    private function createPendingTopifyPayment(Booking $booking, PaymentProvider $provider, float $amount): Payment
    {
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'payment_provider_id' => $provider->id,
            'payment_method' => $provider->name,
            'amount' => $amount,
            'status' => Payment::STATUS_PENDING,
        ]);

        $payment->forceFill([
            'gateway_reference' => $payment->reference_number,
            'gateway_response' => [
                'reference' => $payment->reference_number,
                'mode' => 'transfer',
                'account_number' => '9988776655',
                'account_name' => 'John Doe - Topify',
                'bank_name' => 'PalmPay MFB',
                'access_code' => 'chk_ABC123XYZ',
                'checkout_url' => 'https://apipay.topify.ng/checkout/chk_ABC123XYZ',
            ],
        ])->save();

        return $payment;
    }

    private function postTopifyWebhook(PaymentProvider $provider, array $payload, ?string $signature = null)
    {
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $secret = (string) $provider->webhook_secret;

        return $this->call(
            'POST',
            route('webhooks.payment', ['provider' => $provider->slug]),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_TOPIFY_SIGNATURE' => $signature ?? hash_hmac('sha512', $raw, $secret),
                'HTTP_X_TOPIFY_EVENT' => (string) ($payload['event'] ?? ''),
            ],
            $raw,
        );
    }

    public function test_payment_providers_seeder_is_idempotent_and_encrypts_secrets(): void
    {
        config([
            'services.topify.secret_key' => 'sk_test_envtopify',
            'services.topify.public_key' => 'pk_test_envtopify',
            'services.topify.webhook_secret' => 'whsec_envtopify',
        ]);

        $this->seed(PaymentProviderSeeder::class);
        $this->seed(PaymentProviderSeeder::class);

        $this->assertSame(3, PaymentProvider::count());
        $this->assertSame(1, PaymentProvider::where('slug', 'topify')->count());

        $topify = PaymentProvider::where('slug', 'topify')->firstOrFail();
        $this->assertTrue($topify->is_active);
        $this->assertSame('sk_test_envtopify', $topify->secret_key);

        $rawSecret = DB::table('payment_providers')->where('id', $topify->id)->value('secret_key');
        $this->assertNotSame('sk_test_envtopify', $rawSecret);
        $this->assertStringNotContainsString('sk_test_envtopify', (string) $rawSecret);
    }

    public function test_manager_selects_only_active_credentialed_providers_in_order(): void
    {
        $default = $this->makeTopifyProvider(['name' => 'Topify Default', 'is_default' => true, 'sort_order' => 2]);
        $secondary = $this->makeTopifyProvider(['name' => 'Topify Backup', 'sort_order' => 5, 'is_default' => false]);
        $this->makeTopifyProvider(['name' => 'Inactive Topify', 'is_active' => false, 'sort_order' => 1]);
        $this->makeTopifyProvider(['name' => 'Missing Key Topify', 'secret_key' => null, 'sort_order' => 0]);

        $manager = app(PaymentGatewayManager::class);
        $selectable = $manager->selectableProviders();

        $this->assertSame(
            [$default->id, $secondary->id],
            $selectable->pluck('id')->all(),
        );
        $this->assertSame($default->id, $manager->defaultProvider()?->id);
    }

    public function test_setting_new_default_provider_unsets_previous_default(): void
    {
        $first = $this->makeTopifyProvider(['is_default' => true]);
        $second = $this->makeTopifyProvider(['is_default' => false]);

        $second->forceFill(['is_default' => true])->save();

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);
    }

    public function test_admin_can_manage_multiple_payment_providers_and_requires_permission(): void
    {
        $stranger = $this->makeUserWithPermissions(['create-payment', 'view-payment']);
        $this->actingAs($stranger)->get(route('settings.payment-providers'))->assertForbidden();

        Livewire::actingAs($stranger)
            ->test('pages::settings.payment-providers')
            ->assertForbidden();

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('settings.payment-providers'))->assertOk();

        Livewire::actingAs($admin)
            ->test('pages::settings.payment-providers')
            ->set('name', 'Topify Main')
            ->set('driver', 'topify')
            ->set('slug', 'topify-main')
            ->set('secret_key', 'sk_test_primarysecret')
            ->set('webhook_secret', 'whsec_primary')
            ->set('base_url', 'https://apipay.topify.ng')
            ->set('is_active', true)
            ->set('is_default', true)
            ->set('mode', 'sandbox')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test('pages::settings.payment-providers')
            ->set('name', 'Topify Backup Account')
            ->set('driver', 'topify')
            ->set('slug', 'topify-backup')
            ->set('secret_key', 'sk_test_backupsecret')
            ->set('webhook_secret', 'whsec_backup')
            ->set('base_url', 'https://apipay.topify.ng')
            ->set('is_active', true)
            ->set('is_default', true)
            ->set('mode', 'sandbox')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test('pages::settings.payment-providers')
            ->set('name', 'Company Bank Account')
            ->set('driver', 'manual')
            ->set('slug', 'company-bank')
            ->set('bank_name', 'GTBank')
            ->set('account_number', '0123456789')
            ->set('account_name', 'Rent Manager Ltd')
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(3, PaymentProvider::count());
        $this->assertSame(1, PaymentProvider::where('is_default', true)->count());
        $this->assertSame('topify-backup', PaymentProvider::where('is_default', true)->firstOrFail()->slug);

        $primary = PaymentProvider::where('slug', 'topify-main')->firstOrFail();
        Livewire::actingAs($admin)
            ->test('pages::settings.payment-providers')
            ->call('editProvider', $primary->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('sk_test_primarysecret', $primary->fresh()->secret_key);
    }

    public function test_provider_requires_secret_key_to_activate_and_delete_preserves_payments(): void
    {
        $admin = $this->makeAdmin();
        $tenant = $this->makeTenant();

        $provider = $this->makeTopifyProvider([
            'secret_key' => null,
            'is_active' => false,
            'is_default' => false,
        ]);

        Livewire::actingAs($admin)
            ->test('pages::settings.payment-providers')
            ->call('toggleActive', $provider->id);

        $this->assertFalse($provider->fresh()->is_active);

        $provider->forceFill(['secret_key' => 'sk_test_configured'])->save();

        Livewire::actingAs($admin)
            ->test('pages::settings.payment-providers')
            ->call('toggleActive', $provider->id);

        $this->assertTrue($provider->fresh()->is_active);

        $property = $this->makeAvailableProperty();
        $booking = $this->makeReservation($property, $tenant);
        $payment = $this->createPendingTopifyPayment($booking, $provider, 500.00);

        Livewire::actingAs($admin)
            ->test('pages::settings.payment-providers')
            ->call('confirmDelete', $provider->id)
            ->call('delete');

        $this->assertNull($provider->fresh());
        $this->assertNotNull($payment->fresh());
        $this->assertNull($payment->fresh()->payment_provider_id);
    }

    public function test_checkout_lists_multiple_active_providers_and_initializes_topify_transfer(): void
    {
        $user = $this->makeUserWithPermissions(['create-payment', 'view-payment']);
        $tenant = $this->makeTenant();
        $property = $this->makeAvailableProperty(2500.50);
        $booking = $this->makeReservation($property, $tenant);

        $topify = $this->makeTopifyProvider(['is_default' => true, 'sort_order' => 1]);
        $paystack = PaymentProvider::factory()->create([
            'name' => 'Paystack',
            'slug' => 'paystack',
            'driver' => PaymentProvider::DRIVER_PAYSTACK,
            'is_active' => true,
            'base_url' => 'https://api.paystack.co',
            'secret_key' => 'sk_test_paystack123',
            'sort_order' => 2,
        ]);
        $manual = PaymentProvider::factory()->manual()->create([
            'name' => 'Office Bank',
            'slug' => 'office-bank',
            'is_default' => false,
            'sort_order' => 3,
        ]);

        Http::fake([
            'https://apipay.topify.ng/api/v1/transaction/initialize' => fn (Request $request) => Http::response(
                $this->topifyInitializePayload((string) $request['reference']),
                200,
            ),
        ]);

        $this->actingAs($user)
            ->get(route('payment.checkout', ['booking' => $booking->id]))
            ->assertOk()
            ->assertSee('Topify')
            ->assertSee('Paystack')
            ->assertSee('Office Bank');

        $component = Livewire::actingAs($user)
            ->withQueryParams(['booking' => (string) $booking->id, 'provider' => $topify->slug])
            ->test('pages::payment.checkout')
            ->assertSet('booking_id', $booking->id)
            ->assertSet('payment_provider_id', $topify->id);

        $this->assertEqualsWithDelta(2500.50, (float) $component->get('amount'), 0.001);

        $component->call('pay')->assertHasNoErrors()->assertRedirect();

        $payment = Payment::query()->where('booking_id', $booking->id)->sole();

        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame($topify->id, $payment->payment_provider_id);
        $this->assertSame('Topify', $payment->payment_method);
        $this->assertEqualsWithDelta(2500.50, (float) $payment->amount, 0.001);
        $this->assertSame('9988776655', $payment->gateway_response['account_number']);
        $this->assertSame('PalmPay MFB', $payment->gateway_response['bank_name']);
        $this->assertSame('https://apipay.topify.ng/checkout/chk_ABC123XYZ', $payment->gateway_response['checkout_url']);

        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->reservation_expires_at);

        Http::assertSent(function (Request $request) use ($payment, $tenant, $topify): bool {
            $body = $request->data();

            return $request->url() === 'https://apipay.topify.ng/api/v1/transaction/initialize'
                && $request->hasHeader('Authorization', 'Bearer '.$topify->secret_key)
                && $body['amount'] === 250050
                && is_int($body['amount'])
                && $body['reference'] === $payment->reference_number
                && $body['customer_email'] === $tenant->email
                && str_contains($body['callback_url'], '/payment/callback/'.$topify->slug);
        });
    }

    public function test_checkout_rejects_expired_cancelled_or_overpaid_bookings_and_failed_gateway_init(): void
    {
        $user = $this->makeUserWithPermissions(['create-payment', 'view-payment']);
        $tenant = $this->makeTenant();
        $topify = $this->makeTopifyProvider();

        $expiredBooking = $this->makeReservation($this->makeAvailableProperty(), $tenant, 2000);
        $this->travel(31)->minutes();

        Livewire::actingAs($user)
            ->test('pages::payment.checkout')
            ->set('booking_id', $expiredBooking->id)
            ->set('payment_provider_id', $topify->id)
            ->set('amount', 2000)
            ->call('pay')
            ->assertHasErrors(['booking_id']);

        $this->assertSame(0, Payment::count());
        Http::assertNothingSent();

        $this->travelBack();
        $cancelledBooking = $this->makeReservation($this->makeAvailableProperty(), $tenant, 2000);
        app(ManageBookingReservation::class)->cancel($cancelledBooking);

        Livewire::actingAs($user)
            ->test('pages::payment.checkout')
            ->set('booking_id', $cancelledBooking->id)
            ->set('payment_provider_id', $topify->id)
            ->set('amount', 2000)
            ->call('pay')
            ->assertHasErrors(['booking_id']);

        $validBooking = $this->makeReservation($this->makeAvailableProperty(), $tenant, 2000);

        Livewire::actingAs($user)
            ->test('pages::payment.checkout')
            ->set('booking_id', $validBooking->id)
            ->set('payment_provider_id', $topify->id)
            ->set('amount', 2500)
            ->call('pay')
            ->assertHasErrors(['amount']);

        Http::fake([
            'https://apipay.topify.ng/api/v1/transaction/initialize' => Http::response([
                'status' => false,
                'message' => 'Invalid secret key',
                'data' => null,
            ], 401),
        ]);

        Livewire::actingAs($user)
            ->test('pages::payment.checkout')
            ->set('booking_id', $validBooking->id)
            ->set('payment_provider_id', $topify->id)
            ->set('amount', 1000)
            ->call('pay')
            ->assertHasNoErrors()
            ->assertNoRedirect();

        $payment = Payment::query()->where('booking_id', $validBooking->id)->sole();
        $this->assertSame(Payment::STATUS_FAILED, $payment->status);
        $this->assertSame(Booking::STATUS_PENDING, $validBooking->fresh()->status);
    }

    public function test_topify_webhook_with_valid_signature_verifies_server_side_and_secures_booking(): void
    {
        $tenant = $this->makeTenant();
        $property = $this->makeAvailableProperty(1500.00);
        $booking = $this->makeReservation($property, $tenant);
        $provider = $this->makeTopifyProvider(['slug' => 'topify-hook']);

        $payment = $this->createPendingTopifyPayment($booking, $provider, 1500.00);

        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/'.$payment->reference_number => Http::response([
                'status' => true,
                'message' => 'Payment status retrieved successfully.',
                'data' => [
                    'reference' => $payment->reference_number,
                    'status' => 'successful',
                    'amount' => 150000,
                ],
            ], 200),
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => [
                'reference' => $payment->reference_number,
                'amount' => 150000,
                'status' => 'success',
                'paid_at' => now()->subSeconds(5)->toIso8601String(),
            ],
        ];

        $this->postTopifyWebhook($provider, $payload)
            ->assertOk()
            ->assertJsonPath('received', true);

        $payment->refresh();
        $booking->refresh();

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertNull($booking->reservation_expires_at);
        $this->assertSame(Property::STATUS_RESERVED, $property->fresh()->status);

        $this->postTopifyWebhook($provider, $payload)->assertOk();

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_topify_webhook_rejects_invalid_or_missing_signature(): void
    {
        $tenant = $this->makeTenant();
        $property = $this->makeAvailableProperty(1000);
        $booking = $this->makeReservation($property, $tenant);
        $provider = $this->makeTopifyProvider();
        $payment = $this->createPendingTopifyPayment($booking, $provider, 1000);

        $payload = [
            'event' => 'charge.success',
            'data' => ['reference' => $payment->reference_number, 'amount' => 100000, 'status' => 'success'],
        ];

        $this->postTopifyWebhook($provider, $payload, signature: str_repeat('a', 128))->assertStatus(401);

        $raw = json_encode($payload);
        $this->call('POST', route('webhooks.payment', ['provider' => $provider->slug]), [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw)
            ->assertStatus(401);

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_topify_webhook_does_not_complete_payment_when_server_verification_says_pending(): void
    {
        $tenant = $this->makeTenant();
        $booking = $this->makeReservation($this->makeAvailableProperty(), $tenant);
        $provider = $this->makeTopifyProvider();
        $payment = $this->createPendingTopifyPayment($booking, $provider, 1000);

        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/*' => Http::response([
                'status' => true,
                'data' => ['reference' => $payment->reference_number, 'status' => 'pending', 'amount' => 100000],
            ], 200),
        ]);

        $payload = [
            'event' => 'charge.success',
            'data' => ['reference' => $payment->reference_number, 'amount' => 100000, 'status' => 'success'],
        ];

        $this->postTopifyWebhook($provider, $payload)
            ->assertOk()
            ->assertJsonPath('received', true);

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);
    }

    public function test_topify_verify_rejects_underpaid_kobo_amount_and_failed_webhook_events(): void
    {
        $tenant = $this->makeTenant();
        $booking = $this->makeReservation($this->makeAvailableProperty(), $tenant);
        $provider = $this->makeTopifyProvider();
        $payment = $this->createPendingTopifyPayment($booking, $provider, 1000);

        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/*' => Http::response([
                'status' => true,
                'data' => ['reference' => $payment->reference_number, 'status' => 'successful', 'amount' => 40000],
            ], 200),
        ]);

        $this->postTopifyWebhook($provider, [
            'event' => 'charge.success',
            'data' => ['reference' => $payment->reference_number, 'amount' => 40000, 'status' => 'success'],
        ])->assertOk();

        $this->assertSame(Payment::STATUS_FAILED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        $secondBooking = $this->makeReservation($this->makeAvailableProperty(), $tenant);
        $secondPayment = $this->createPendingTopifyPayment($secondBooking, $provider, 1000);

        $this->postTopifyWebhook($provider, [
            'event' => 'charge.failed',
            'data' => ['reference' => $secondPayment->reference_number, 'amount' => 100000, 'status' => 'failed'],
        ])->assertOk()->assertJsonPath('handled', false);

        $this->assertSame(Payment::STATUS_PENDING, $secondPayment->fresh()->status);
    }

    public function test_topify_webhook_settles_late_arriving_payment_before_running_expiry_sweep(): void
    {
        $tenant = $this->makeTenant();
        $property = $this->makeAvailableProperty(3000);
        $booking = $this->makeReservation($property, $tenant);
        $provider = $this->makeTopifyProvider();
        $payment = $this->createPendingTopifyPayment($booking, $provider, 3000);

        $otherBooking = $this->makeReservation($this->makeAvailableProperty(), $tenant);
        $this->travel(31)->minutes();

        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/*' => Http::response([
                'status' => true,
                'data' => ['reference' => $payment->reference_number, 'status' => 'successful', 'amount' => 300000],
            ], 200),
        ]);

        $this->postTopifyWebhook($provider, [
            'event' => 'charge.success',
            'data' => ['reference' => $payment->reference_number, 'amount' => 300000, 'status' => 'success'],
        ])->assertOk();

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertSame(Booking::STATUS_EXPIRED, $otherBooking->fresh()->status);
    }

    public function test_callback_ignores_query_status_and_verifies_with_gateway_secret_key(): void
    {
        $tenant = $this->makeTenant();
        $property = $this->makeAvailableProperty(800);
        $booking = $this->makeReservation($property, $tenant);
        $provider = $this->makeTopifyProvider(['slug' => 'topify-cb']);
        $payment = $this->createPendingTopifyPayment($booking, $provider, 800);

        $gatewayStatus = 'pending';
        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/*' => function () use (&$gatewayStatus, $payment) {
                return Http::response([
                    'status' => true,
                    'data' => ['reference' => $payment->reference_number, 'status' => $gatewayStatus, 'amount' => 80000],
                ], 200);
            },
        ]);

        $this->actingAs($tenant)
            ->get(route('payment.callback', ['provider' => $provider->slug]).'?reference='.$payment->reference_number.'&status=successful')
            ->assertRedirect(route('payment.gateway', $payment));

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_PENDING, $booking->fresh()->status);

        $gatewayStatus = 'successful';

        $this->actingAs($tenant)
            ->get(route('payment.callback', ['provider' => $provider->slug]).'?reference='.$payment->reference_number.'&status=failed')
            ->assertRedirect(route('payment.show', $payment))
            ->assertSessionHas('success');

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_gateway_status_page_displays_transfer_details_and_verifies_on_check(): void
    {
        $user = $this->makeUserWithPermissions(['view-payment', 'create-payment']);
        $tenant = $this->makeTenant();
        $property = $this->makeAvailableProperty(1200);
        $booking = $this->makeReservation($property, $tenant);
        $provider = $this->makeTopifyProvider();
        $payment = $this->createPendingTopifyPayment($booking, $provider, 1200);

        $gatewayStatus = 'pending';
        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/*' => function () use (&$gatewayStatus, $payment) {
                return Http::response([
                    'status' => true,
                    'data' => ['reference' => $payment->reference_number, 'status' => $gatewayStatus, 'amount' => 120000],
                ], 200);
            },
        ]);

        $this->actingAs($user)
            ->get(route('payment.gateway', $payment))
            ->assertOk()
            ->assertSee('9988776655')
            ->assertSee('PalmPay MFB')
            ->assertSee('1,200.00')
            ->assertDontSee('wire:click="markAsCompleted"', false);

        Livewire::actingAs($user)
            ->test('pages::payment.gateway', ['payment' => $payment])
            ->call('markAsCompleted')
            ->assertForbidden();

        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $gatewayStatus = 'successful';

        Livewire::actingAs($user)
            ->test('pages::payment.gateway', ['payment' => $payment->fresh()])
            ->call('checkStatus')
            ->assertSet('feedbackVariant', 'success');

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_manual_gateway_provider_initializes_offline_transfer_without_http_calls(): void
    {
        $user = $this->makeUserWithPermissions(['view-payment', 'create-payment', 'update-payment']);
        $tenant = $this->makeTenant();
        $booking = $this->makeReservation($this->makeAvailableProperty(5000), $tenant);

        $manual = PaymentProvider::factory()->manual()->create([
            'name' => 'Direct Bank',
            'slug' => 'direct-bank',
            'is_default' => true,
        ]);

        Livewire::actingAs($user)
            ->withQueryParams(['booking' => (string) $booking->id, 'provider' => $manual->slug])
            ->test('pages::payment.checkout')
            ->set('amount', 2000)
            ->call('pay')
            ->assertHasNoErrors()
            ->assertRedirect(route('payment.gateway', Payment::firstOrFail()));

        Http::assertNothingSent();

        $payment = Payment::firstOrFail();
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame('Direct Bank', $payment->payment_method);
        $this->assertSame('6600123456', $payment->gateway_response['account_number']);

        $this->actingAs($user)
            ->get(route('payment.gateway', $payment))
            ->assertOk()
            ->assertSee('6600123456')
            ->assertSee('PalmPay MFB');

        Livewire::actingAs($user)
            ->test('pages::payment.gateway', ['payment' => $payment])
            ->call('markAsCompleted')
            ->assertHasNoErrors();

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_paystack_provider_initializes_checkout_redirect_and_settles_via_webhook(): void
    {
        $user = $this->makeUserWithPermissions(['view-payment', 'create-payment']);
        $tenant = $this->makeTenant();
        $booking = $this->makeReservation($this->makeAvailableProperty(4500), $tenant);

        $paystack = PaymentProvider::factory()->create([
            'name' => 'Paystack',
            'slug' => 'paystack',
            'driver' => PaymentProvider::DRIVER_PAYSTACK,
            'is_active' => true,
            'base_url' => 'https://api.paystack.co',
            'secret_key' => 'sk_test_paystack_secret',
            'webhook_secret' => 'sk_test_paystack_secret',
        ]);

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/test-checkout',
                    'access_code' => 'ps_access_123',
                    'reference' => $booking->booking_reference,
                ],
            ], 200),
            'https://api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => ['status' => 'success', 'amount' => 450000, 'reference' => 'ignored'],
            ], 200),
        ]);

        $component = Livewire::actingAs($user)
            ->withQueryParams(['booking' => (string) $booking->id, 'provider' => 'paystack'])
            ->test('pages::payment.checkout')
            ->call('pay')
            ->assertHasNoErrors()
            ->assertRedirect('https://checkout.paystack.com/test-checkout');

        $payment = Payment::firstOrFail();
        $this->assertSame($paystack->id, $payment->payment_provider_id);

        $rawPayload = [
            'event' => 'charge.success',
            'data' => ['reference' => $payment->reference_number, 'amount' => 450000],
        ];
        $raw = json_encode($rawPayload);
        $signature = hash_hmac('sha512', $raw, 'sk_test_paystack_secret');

        $this->call(
            'POST',
            route('webhooks.payment', ['provider' => $paystack->slug]),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $signature],
            $raw,
        )->assertOk();

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
        $this->assertNotNull($component);
    }

    public function test_webhooks_from_two_topify_accounts_are_isolated_by_provider(): void
    {
        $tenant = $this->makeTenant();
        $accountA = $this->makeTopifyProvider(['slug' => 'topify-a', 'webhook_secret' => 'whsec_account_a']);
        $accountB = $this->makeTopifyProvider(['slug' => 'topify-b', 'webhook_secret' => 'whsec_account_b']);

        $bookingA = $this->makeReservation($this->makeAvailableProperty(), $tenant);
        $bookingB = $this->makeReservation($this->makeAvailableProperty(), $tenant);

        $paymentA = $this->createPendingTopifyPayment($bookingA, $accountA, 1000);
        $paymentB = $this->createPendingTopifyPayment($bookingB, $accountB, 1000);

        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/*' => Http::response([
                'status' => true,
                'data' => ['status' => 'successful', 'amount' => 100000],
            ], 200),
        ]);

        $this->postTopifyWebhook($accountB, [
            'event' => 'charge.success',
            'data' => ['reference' => $paymentA->reference_number, 'amount' => 100000],
        ])->assertOk();

        $this->assertSame(Payment::STATUS_PENDING, $paymentA->fresh()->status);
        $this->assertSame(Payment::STATUS_PENDING, $paymentB->fresh()->status);

        $this->postTopifyWebhook($accountB, [
            'event' => 'charge.success',
            'data' => ['reference' => $paymentB->reference_number, 'amount' => 100000],
        ])->assertOk();

        $this->assertSame(Payment::STATUS_PENDING, $paymentA->fresh()->status);
        $this->assertSame(Payment::STATUS_COMPLETED, $paymentB->fresh()->status);
    }

    public function test_scheduled_reconcile_command_settles_pending_online_payments(): void
    {
        $tenant = $this->makeTenant();
        $booking = $this->makeReservation($this->makeAvailableProperty(650), $tenant);
        $provider = $this->makeTopifyProvider();
        $payment = $this->createPendingTopifyPayment($booking, $provider, 650);

        Http::fake([
            'https://apipay.topify.ng/api/v1/payments/*' => Http::response([
                'status' => true,
                'data' => ['reference' => $payment->reference_number, 'status' => 'successful', 'amount' => 65000],
            ], 200),
        ]);

        $this->artisan('payments:reconcile-pending')->assertSuccessful();

        $this->assertSame(Payment::STATUS_COMPLETED, $payment->fresh()->status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_payment_pages_and_permissions_render_correctly_with_gateway_payments(): void
    {
        $tenant = $this->makeTenant();
        $admin = $this->makeAdmin();
        $provider = $this->makeTopifyProvider();
        $booking = $this->makeReservation($this->makeAvailableProperty(), $tenant);
        $payment = $this->createPendingTopifyPayment($booking, $provider, 500);

        $this->actingAs($tenant)->get(route('payment.checkout'))->assertOk();
        $this->actingAs($tenant)->get(route('payment.index'))->assertOk()->assertSee($provider->name);
        $this->actingAs($tenant)->get(route('payment.show', $payment))->assertOk()->assertSee('Continue Payment');
        $this->actingAs($tenant)->get(route('payment.create'))->assertOk()->assertSee('Pay Online (Gateways)', false);

        $this->actingAs($admin)->get(route('booking.show', $booking))->assertOk()->assertSee('Continue Pending Payment');

        $agent = $this->makeUserWithPermissions([], 'Agent');
        $this->actingAs($agent)->get(route('payment.checkout'))->assertForbidden();
        $this->actingAs($agent)->get(route('payment.index'))->assertOk();
        Livewire::actingAs($agent)
            ->test('pages::payment.gateway', ['payment' => $payment])
            ->call('markAsCompleted')
            ->assertForbidden();

        $limited = $this->makeUserWithPermissions([]);
        $this->actingAs($limited)->get(route('payment.checkout'))->assertForbidden();
        $this->actingAs($limited)->get(route('payment.index'))->assertForbidden();
        $this->actingAs($limited)->get(route('payment.gateway', $payment))->assertForbidden();
    }
}
