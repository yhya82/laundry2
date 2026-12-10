<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WashingMachine;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MachinesPageRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $admin = User::factory()->create();
        $admin->syncRoles(['Admin']);
        $this->actingAs($admin);
    }

    public function test_tiles_count_and_filter_the_machines(): void
    {
        WashingMachine::create(['name' => 'Machine 1', 'is_active' => true]);
        WashingMachine::create(['name' => 'Old Samsung', 'is_active' => false]);

        $this->get(route('catalog.machines'))
            ->assertOk()
            ->assertSee('data-machine-tiles', false)
            ->assertSee('data-tile="idle"', false)
            ->assertSee('data-add-machine', false)
            ->assertSee('Free')
            ->assertSee('Not offered at the Terminal');

        $this->get(route('catalog.machines', ['status' => 'retired']))
            ->assertOk()
            ->assertSee('data-status-filter', false)
            ->assertSeeInOrder(['data-machine-grid', 'Old Samsung', 'data-machine-panel'], false)
            ->assertDontSee('data-machine="1"', false);
    }

    public function test_the_machine_drawing_is_still_used(): void
    {
        WashingMachine::create(['name' => 'Machine 1', 'is_active' => true]);

        $this->get(route('catalog.machines'))
            ->assertOk()
            ->assertSee('Retire machine')
            ->assertSee('Rename')
            ->assertSee('Not currently washing anything.');
    }
}
