<?php

namespace Tests\Feature;

use App\Concerns\GroupsPermissions;
use App\Models\Booking;
use App\Models\Compound;
use App\Models\Lease;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LeasePrintingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function makeUser(array $permissions = [], ?string $role = null): User
    {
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

    /**
     * @param  array<string, mixed>  $leaseAttributes
     * @param  array<string, mixed>  $bookingAttributes
     * @param  array<string, mixed>  $propertyAttributes
     * @param  array<string, mixed>  $compoundAttributes
     */
    private function makeLease(
        array $leaseAttributes = [],
        array $bookingAttributes = [],
        array $propertyAttributes = [],
        array $compoundAttributes = [],
    ): Lease {
        $compound = Compound::factory()->create(array_merge([
            'address' => '12 Admiralty Way',
            'city' => 'Lekki',
            'state' => 'Lagos',
            'zip_code' => '105102',
        ], $compoundAttributes));

        $property = Property::factory()->create(array_merge([
            'compound_id' => $compound->id,
            'category_id' => PropertyCategory::factory()->create(['name' => 'Apartment'])->id,
            'title' => 'Sunrise Court Flat 4B',
            'amount' => 250000.00,
            'bedrooms' => 2,
            'bathrooms' => 3,
        ], $propertyAttributes));

        $booking = Booking::factory()->create(array_merge([
            'property_id' => $property->id,
            'start_date' => '2026-03-01',
            'end_date' => '2027-03-01',
            'total_price' => 3000000.00,
            'status' => Booking::STATUS_CONFIRMED,
            'agent_id' => null,
        ], $bookingAttributes));

        return Lease::factory()->create(array_merge([
            'booking_id' => $booking->id,
            'lease_type' => 'Residential',
            'status' => 'Completed',
            'payment_frequency' => 'Quarterly',
            'terms_and_conditions' => "1. Rent is payable quarterly in advance.\n2. No subletting without written consent.",
            'notes' => 'Two months security deposit required.',
            'signed_by_tenant' => true,
            'signed_by_landlord' => false,
            'signed_by_agent' => false,
        ], $leaseAttributes));
    }

    public function test_default_permissions_include_print_lease_with_expected_role_grants(): void
    {
        $defaults = RolePermissionSeeder::defaultPermissions();

        $this->assertContains('print-lease', $defaults);
        $this->assertCount(count(array_unique($defaults)), $defaults);
        $this->assertSame(61, Permission::query()->where('guard_name', 'web')->count());

        $this->assertTrue(Role::findByName('Admin')->hasPermissionTo('print-lease'));
        $this->assertTrue(Role::findByName('Landlord')->hasPermissionTo('print-lease'));
        $this->assertFalse(Role::findByName('Tenant')->hasPermissionTo('print-lease'));
        $this->assertFalse(Role::findByName('Agent')->hasPermissionTo('print-lease'));
    }

    public function test_print_permission_is_grouped_under_leases(): void
    {
        $this->assertSame('lease', GroupsPermissions::permissionGroupKey('print-lease'));
        $this->assertSame('Print', GroupsPermissions::permissionActionLabel('print-lease', 'lease'));

        $permission = Permission::findByName('print-lease');
        $groups = GroupsPermissions::groupPermissions(collect([$permission]));

        $this->assertArrayHasKey('lease', $groups);
        $this->assertSame('Leases', $groups['lease']['label']);
    }

    public function test_print_route_requires_authentication(): void
    {
        $lease = $this->makeLease();

        $this->get(route('lease.print', $lease))->assertRedirect(route('login'));
    }

    public function test_print_route_requires_print_lease_permission_independently_of_view_lease(): void
    {
        $lease = $this->makeLease();

        $viewer = $this->makeUser(['view-lease']);
        $this->actingAs($viewer)->get(route('lease.show', $lease))->assertOk();
        $this->get(route('lease.print', $lease))->assertForbidden();

        $printer = $this->makeUser(['print-lease']);
        $this->actingAs($printer)->get(route('lease.print', $lease))->assertOk();
        $this->get(route('lease.show', $lease))->assertForbidden();

        $both = $this->makeUser(['view-lease', 'print-lease']);
        $this->actingAs($both)->get(route('lease.print', $lease))->assertOk();
        $this->get(route('lease.show', $lease))->assertOk();
    }

    public function test_revoking_print_permission_blocks_livewire_component_on_subsequent_requests(): void
    {
        $lease = $this->makeLease();
        $user = $this->makeUser(['print-lease']);

        $this->actingAs($user);

        Livewire::test('pages::lease.print', ['lease' => $lease])
            ->assertOk()
            ->assertSee($lease->reference_number, false);

        $user->revokePermissionTo('print-lease');

        Livewire::test('pages::lease.print', ['lease' => $lease])
            ->assertForbidden();
    }

    public function test_print_page_renders_agreement_details_parties_terms_and_signature_states(): void
    {
        $landlord = $this->makeUser([], 'Landlord');
        $landlord->update(['phone' => '+2348001112222', 'address' => '5 Bourdillon Road, Ikoyi']);

        $tenant = $this->makeUser([], 'Tenant');
        $tenant->update(['phone' => '+2348003334444', 'address' => '10 Admiralty Way']);

        $agent = $this->makeUser([], 'Agent');
        $agent->update(['phone' => '+2348005556666']);

        $lease = $this->makeLease(
            [
                'signed_by_tenant' => true,
                'signed_by_landlord' => false,
                'signed_by_agent' => true,
            ],
            [
                'user_id' => $tenant->id,
                'agent_id' => $agent->id,
                'booking_reference' => 'BK-TEST123456',
            ],
            [
                'created_by' => $landlord->id,
            ],
            [
                'created_by' => $landlord->id,
            ],
        );

        $printer = $this->makeUser(['view-lease', 'print-lease']);
        $response = $this->actingAs($printer)->get(route('lease.print', $lease));

        $response->assertOk();
        $response->assertSee('LEASE AGREEMENT', false);
        $response->assertSee($lease->reference_number, false);
        $response->assertSee('Residential', false);
        $response->assertSee('Completed', false);
        $response->assertSee($landlord->name);
        $response->assertSee('+2348001112222', false);
        $response->assertSee('5 Bourdillon Road, Ikoyi', false);
        $response->assertSee($tenant->name);
        $response->assertSee('+2348003334444', false);
        $response->assertSee($agent->name);
        $response->assertSee('Sunrise Court Flat 4B', false);
        $response->assertSee('Apartment', false);
        $response->assertSee('12 Admiralty Way, Lekki, Lagos, 105102', false);
        $response->assertSee('2 bedrooms, 3 bathrooms', false);
        $response->assertSee('BK-TEST123456', false);
        $response->assertSee('March 1, 2026', false);
        $response->assertSee('March 1, 2027', false);
        $response->assertSee('12 months', false);
        $response->assertSee('₦250,000.00', false);
        $response->assertSee('₦3,000,000.00', false);
        $response->assertSee('Quarterly', false);
        $response->assertSee('1. Rent is payable quarterly in advance.', false);
        $response->assertSee('2. No subletting without written consent.', false);
        $response->assertSee('Two months security deposit required.', false);
        $response->assertSee('Tenant / Lessee', false);
        $response->assertSee('Landlord / Lessor', false);
        $response->assertSee('Agent / Representative', false);
        $response->assertSee('Signed', false);
        $response->assertSee('Pending signature', false);
        $response->assertSee('@media print', false);
        $response->assertSee('window.print()', false);
        $response->assertSee(route('lease.show', $lease), false);
    }

    public function test_print_page_handles_empty_terms_missing_notes_and_omits_agent_signature_when_no_agent(): void
    {
        $landlord = $this->makeUser([], 'Landlord');

        $lease = $this->makeLease(
            [
                'terms_and_conditions' => null,
                'notes' => null,
                'payment_frequency' => 'Monthly',
            ],
            [
                'agent_id' => null,
                'start_date' => '2026-03-01',
                'end_date' => '2026-04-01',
            ],
            [
                'created_by' => $landlord->id,
                'bedrooms' => 1,
                'bathrooms' => 1,
            ],
            [
                'created_by' => $landlord->id,
                'address' => '',
                'city' => null,
                'state' => null,
                'zip_code' => null,
            ],
        );

        $printer = $this->makeUser(['print-lease']);
        $response = $this->actingAs($printer)->get(route('lease.print', $lease));

        $response->assertOk();
        $response->assertSee('No specific terms and conditions have been recorded for this lease agreement.', false);
        $response->assertDontSee('Additional Notes', false);
        $response->assertDontSee('Agent / Broker', false);
        $response->assertDontSee('Agent / Representative', false);
        $response->assertSee('1 month', false);
        $response->assertSee('1 bedroom, 1 bathroom', false);
        $response->assertSee('Address not specified', false);
        $response->assertDontSee(route('lease.show', $lease), false);
        $response->assertSee(route('profile.edit'), false);
    }

    public function test_print_page_falls_back_to_compound_creator_then_lease_creator_for_landlord(): void
    {
        $compoundOwner = $this->makeUser([], 'Landlord');
        $nonLandlordCreator = $this->makeUser([], 'Admin');

        $compoundFallbackLease = $this->makeLease(
            [],
            [],
            ['created_by' => $nonLandlordCreator->id],
            ['created_by' => $compoundOwner->id],
        );

        $printer = $this->makeUser(['print-lease']);
        $this->actingAs($printer)->get(route('lease.print', $compoundFallbackLease))
            ->assertOk()
            ->assertSee('Landlord / Lessor', false)
            ->assertSee($compoundOwner->name);

        $leaseCreatorLandlord = $this->makeUser([], 'Landlord');
        $creatorFallbackLease = $this->makeLease(
            ['created_by' => $leaseCreatorLandlord->id],
            ['end_date' => '2026-02-01'],
            ['created_by' => $nonLandlordCreator->id],
            ['created_by' => $nonLandlordCreator->id],
        );

        $this->get(route('lease.print', $creatorFallbackLease))
            ->assertOk()
            ->assertSee($leaseCreatorLandlord->name)
            ->assertSee('Not specified', false);
    }

    public function test_print_page_formats_non_whole_month_terms_in_days(): void
    {
        $lease = $this->makeLease(
            [],
            [
                'start_date' => '2026-01-10',
                'end_date' => '2026-02-24',
            ],
        );

        $printer = $this->makeUser(['print-lease']);
        $this->actingAs($printer)->get(route('lease.print', $lease))
            ->assertOk()
            ->assertSee('45 days', false);
    }

    public function test_lease_show_and_index_show_print_controls_only_with_print_permission(): void
    {
        $lease = $this->makeLease();
        $printUrl = route('lease.print', $lease);

        $viewerOnly = $this->makeUser(['view-lease']);
        $this->actingAs($viewerOnly)->get(route('lease.show', $lease))
            ->assertOk()
            ->assertDontSee($printUrl, false);
        $this->get(route('lease.index'))
            ->assertOk()
            ->assertDontSee($printUrl, false);

        $viewerAndPrinter = $this->makeUser(['view-lease', 'print-lease']);
        $this->actingAs($viewerAndPrinter)->get(route('lease.show', $lease))
            ->assertOk()
            ->assertSee($printUrl, false);
        $this->get(route('lease.index'))
            ->assertOk()
            ->assertSee($printUrl, false);
    }

    public function test_print_template_is_responsive_on_small_screens_and_keeps_print_layout_rules(): void
    {
        $lease = $this->makeLease();
        $printer = $this->makeUser(['view-lease', 'update-lease', 'print-lease']);

        $response = $this->actingAs($printer)->get(route('lease.print', $lease));
        $response->assertOk();

        // Fluid document width and progressively roomier padding on larger screens.
        $response->assertSee('lease-document mx-auto w-full max-w-4xl', false);
        $response->assertSee('p-4 text-neutral-900 shadow-sm sm:p-6 md:p-8 lg:p-10', false);
        $response->assertSee('overflow-wrap: anywhere;', false);

        // Stacked detail rows on phones, restored table rows from sm upwards and in print.
        $response->assertSee('@media screen and (max-width: 639px)', false);
        $response->assertSee('lease-detail-table', false);
        $response->assertSee('block border-b border-neutral-200 sm:table-row', false);
        $response->assertSee('.lease-detail-table tr {', false);
        $response->assertSee('display: table !important;', false);
        $response->assertSee('table-layout: fixed;', false);

        // Two-column grids in print even when printing from a narrow viewport.
        $response->assertSee('grid-template-columns: repeat(2, minmax(0, 1fr)) !important;', false);
        $response->assertSee('lease-grid-2', false);
        $response->assertSee('lease-section-title', false);

        // Wrapping toolbar and stacked footer/header on narrow screens.
        $response->assertSee('w-full justify-center sm:w-auto', false);
        $response->assertSee('flex flex-col gap-1 border-t border-neutral-200', false);
    }
}
