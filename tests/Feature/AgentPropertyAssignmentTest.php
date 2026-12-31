<?php

namespace Tests\Feature;

use App\Models\Compound;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AgentPropertyAssignmentTest extends TestCase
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
     * @param  array<string, mixed>  $overrides
     */
    private function makeAgent(array $overrides = []): User
    {
        return User::factory()->agent()->create($overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function propertyPayload(array $overrides = []): array
    {
        return [
            'title' => 'Managed Unit '.fake()->unique()->numberBetween(1000, 9999),
            'description' => 'A well-kept rental unit.',
            'amount' => 250000,
            'bedrooms' => 2,
            'bathrooms' => 2,
            'kitchens' => 1,
            'living_rooms' => 1,
            'parking_spaces' => 1,
            'status' => Property::STATUS_AVAILABLE,
            'compound_id' => Compound::factory()->create(['is_active' => true])->id,
            'category_id' => PropertyCategory::factory()->create()->id,
            ...$overrides,
        ];
    }

    public function test_property_create_assigns_multiple_agents_and_agent_can_manage_multiple_properties(): void
    {
        Storage::fake('public');

        $creator = $this->makeUser(['create-property', 'view-property']);
        $agentA = $this->makeAgent();
        $agentB = $this->makeAgent();

        Livewire::actingAs($creator)
            ->test('pages::property.create')
            ->set($this->propertyPayload([
                'agent_ids' => [(string) $agentA->id, (string) $agentB->id],
                'images' => [UploadedFile::fake()->image('unit.jpg')],
            ]))
            ->call('createProperty')
            ->assertHasNoErrors();

        $property = Property::query()->latest('id')->firstOrFail();

        $this->assertEqualsCanonicalizing(
            [$agentA->id, $agentB->id],
            $property->agents()->pluck('users.id')->all()
        );

        Livewire::actingAs($creator)
            ->test('pages::property.create')
            ->set($this->propertyPayload([
                'agent_ids' => [(string) $agentA->id],
                'images' => [UploadedFile::fake()->image('unit2.jpg')],
            ]))
            ->call('createProperty')
            ->assertHasNoErrors();

        $secondProperty = Property::query()->latest('id')->firstOrFail();
        $this->assertNotSame($property->id, $secondProperty->id);

        $agentA->loadCount('managedProperties');
        $this->assertSame(2, $agentA->managed_properties_count);
        $this->assertEqualsCanonicalizing(
            [$property->id, $secondProperty->id],
            $agentA->managedProperties()->pluck('properties.id')->all()
        );
    }

    public function test_property_edit_syncs_agents_without_duplicates_and_keeps_inactive_assignee_visible(): void
    {
        Storage::fake('public');

        $editor = $this->makeUser(['update-property', 'view-property']);
        $property = Property::factory()->create();
        $agentA = $this->makeAgent();
        $inactiveAgent = $this->makeAgent(['is_active' => false]);
        $agentC = $this->makeAgent();

        $property->agents()->attach([$agentA->id, $inactiveAgent->id]);

        $component = Livewire::actingAs($editor)
            ->test('pages::property.edit', ['property' => $property]);

        $this->assertEqualsCanonicalizing(
            [(string) $agentA->id, (string) $inactiveAgent->id],
            $component->get('agent_ids')
        );

        $rendered = $component->html();
        $this->assertStringContainsString($inactiveAgent->name, $rendered);
        $this->assertStringContainsString('Inactive', $rendered);

        $component
            ->set('agent_ids', [(string) $inactiveAgent->id, (string) $agentC->id, (string) $agentC->id])
            ->call('updateProperty')
            ->assertHasNoErrors();

        $this->assertSame(2, $property->fresh()->agents()->count());
        $this->assertEqualsCanonicalizing(
            [$inactiveAgent->id, $agentC->id],
            $property->fresh()->agents()->pluck('users.id')->all()
        );

        $this->assertDatabaseCount('agent_property', 2);
    }

    public function test_property_create_and_edit_reject_non_agent_users(): void
    {
        Storage::fake('public');

        $tenant = $this->makeUser([], 'Tenant');
        $creator = $this->makeUser(['create-property', 'update-property', 'view-property']);

        Livewire::actingAs($creator)
            ->test('pages::property.create')
            ->set($this->propertyPayload([
                'agent_ids' => [(string) $tenant->id],
                'images' => [UploadedFile::fake()->image('unit.jpg')],
            ]))
            ->call('createProperty')
            ->assertHasErrors(['agent_ids']);

        $this->assertSame(0, Property::query()->count());
        $this->assertDatabaseCount('agent_property', 0);

        $property = Property::factory()->create();
        $realAgent = $this->makeAgent();
        $property->agents()->attach($realAgent->id);

        Livewire::actingAs($creator)
            ->test('pages::property.edit', ['property' => $property])
            ->set('agent_ids', [(string) $tenant->id])
            ->call('updateProperty')
            ->assertHasErrors(['agent_ids']);

        $this->assertSame([$realAgent->id], $property->fresh()->agents()->pluck('users.id')->all());
    }

    public function test_agent_create_assigns_multiple_properties_and_edit_syncs_them(): void
    {
        $manager = $this->makeUser(['create-agent', 'update-agent', 'view-agent']);
        [$p1, $p2, $p3] = Property::factory()->count(3)->create()->all();

        $createComponent = Livewire::actingAs($manager)
            ->test('pages::agent.create')
            ->set('name', 'Multi Property Agent')
            ->set('email', 'multi.agent@example.com')
            ->set('property_ids', [(string) $p1->id, (string) $p2->id])
            ->call('save');

        $createComponent->assertHasNoErrors();

        $agent = User::where('email', 'multi.agent@example.com')->firstOrFail();
        $createComponent->assertRedirect(route('agent.index'));

        $this->assertTrue($agent->hasRole('Agent'));
        $this->assertEqualsCanonicalizing(
            [$p1->id, $p2->id],
            $agent->managedProperties()->pluck('properties.id')->all()
        );
        $this->assertTrue($p1->fresh()->agents()->whereKey($agent->id)->exists());

        $editComponent = Livewire::actingAs($manager)
            ->test('pages::agent.edit', ['agent' => $agent]);

        $this->assertEqualsCanonicalizing(
            [(string) $p1->id, (string) $p2->id],
            $editComponent->get('property_ids')
        );

        $editComponent
            ->set('property_ids', [(string) $p2->id, (string) $p3->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [$p2->id, $p3->id],
            $agent->fresh()->managedProperties()->pluck('properties.id')->all()
        );
        $this->assertDatabaseCount('agent_property', 2);
        $this->assertFalse($p1->fresh()->agents()->whereKey($agent->id)->exists());
        $this->assertTrue($p3->fresh()->agents()->whereKey($agent->id)->exists());
    }

    public function test_agent_create_and_edit_validate_property_ids(): void
    {
        $manager = $this->makeUser(['create-agent', 'update-agent']);
        $agent = $this->makeAgent();
        $property = Property::factory()->create();

        Livewire::actingAs($manager)
            ->test('pages::agent.create')
            ->set('name', 'Invalid Property Agent')
            ->set('email', 'invalid.property.agent@example.com')
            ->set('property_ids', [999999])
            ->call('save')
            ->assertHasErrors(['property_ids.0']);

        $this->assertFalse(User::where('email', 'invalid.property.agent@example.com')->exists());

        Livewire::actingAs($manager)
            ->test('pages::agent.edit', ['agent' => $agent])
            ->set('property_ids', [$property->id, 999999])
            ->call('save')
            ->assertHasErrors(['property_ids.1']);

        $this->assertDatabaseCount('agent_property', 0);
    }

    public function test_show_pages_display_assignments_with_permission_aware_links(): void
    {
        $agent = $this->makeAgent();
        $p1 = Property::factory()->create(['title' => 'Sunrise Villa Alpha', 'amount' => 500000]);
        $p2 = Property::factory()->create(['title' => 'Sunset Flat Beta', 'amount' => 300000]);

        $agent->managedProperties()->attach([$p1->id, $p2->id]);

        $agentViewerOnly = $this->makeUser(['view-agent']);
        $this->actingAs($agentViewerOnly)
            ->get(route('agent.show', $agent))
            ->assertOk()
            ->assertSee('data-test="agent-managed-properties"', false)
            ->assertSee('Sunrise Villa Alpha')
            ->assertSee('Sunset Flat Beta')
            ->assertSee('Managed Properties (2)', false)
            ->assertDontSee(route('property.show', $p1), false)
            ->assertDontSee(route('agent.edit', $agent), false);

        $agentAndPropertyViewer = $this->makeUser(['view-agent', 'view-property']);
        $this->actingAs($agentAndPropertyViewer)
            ->get(route('agent.show', $agent))
            ->assertOk()
            ->assertSee(route('property.show', $p1), false)
            ->assertSee(route('property.show', $p2), false);

        $propertyViewerOnly = $this->makeUser(['view-property']);
        $this->actingAs($propertyViewerOnly)
            ->get(route('property.show', $p1))
            ->assertOk()
            ->assertSee('data-test="property-assigned-agents"', false)
            ->assertSee($agent->name)
            ->assertDontSee(route('agent.show', $agent), false);

        $propertyAndAgentViewer = $this->makeUser(['view-property', 'view-agent']);
        $this->actingAs($propertyAndAgentViewer)
            ->get(route('property.show', $p1))
            ->assertOk()
            ->assertSee(route('agent.show', $agent), false);
    }

    public function test_agent_index_shows_managed_property_count(): void
    {
        $agent = $this->makeAgent(['name' => 'Counted Agent Person']);
        $properties = Property::factory()->count(3)->create();
        $agent->managedProperties()->attach($properties->pluck('id')->all());

        Livewire::actingAs($this->makeUser(['view-agent']))
            ->test('pages::agent.index')
            ->assertOk()
            ->assertSee('Counted Agent Person')
            ->assertSeeHtml('>3</td>');
    }

    public function test_deleting_property_or_agent_removes_pivot_rows(): void
    {
        $propertyDeleter = $this->makeUser(['delete-property', 'view-property']);
        $agentDeleter = $this->makeUser(['delete-agent', 'view-agent']);

        $p1 = Property::factory()->create();
        $p2 = Property::factory()->create();
        $agentA = $this->makeAgent();
        $agentB = $this->makeAgent();

        $agentA->managedProperties()->attach([$p1->id, $p2->id]);
        $agentB->managedProperties()->attach([$p1->id]);
        $this->assertDatabaseCount('agent_property', 3);

        Livewire::actingAs($propertyDeleter)
            ->test('pages::property.index')
            ->call('confirmDelete', $p1->id)
            ->call('delete')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('properties', ['id' => $p1->id]);
        $this->assertDatabaseCount('agent_property', 1);
        $this->assertDatabaseHas('agent_property', [
            'property_id' => $p2->id,
            'agent_id' => $agentA->id,
        ]);

        Livewire::actingAs($agentDeleter)
            ->test('pages::agent.index')
            ->call('confirmDelete', $agentA->id)
            ->call('delete')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $agentA->id]);
        $this->assertDatabaseCount('agent_property', 0);
        $this->assertDatabaseHas('properties', ['id' => $p2->id]);
    }

    public function test_assignment_forms_enforce_permissions(): void
    {
        $property = Property::factory()->create();
        $agent = $this->makeAgent();

        Livewire::actingAs($this->makeUser(['view-property']))
            ->test('pages::property.create')
            ->assertForbidden();

        Livewire::actingAs($this->makeUser(['view-property']))
            ->test('pages::property.edit', ['property' => $property])
            ->assertForbidden();

        Livewire::actingAs($this->makeUser(['view-agent']))
            ->test('pages::agent.create')
            ->assertForbidden();

        Livewire::actingAs($this->makeUser(['view-agent']))
            ->test('pages::agent.edit', ['agent' => $agent])
            ->assertForbidden();
    }
}
