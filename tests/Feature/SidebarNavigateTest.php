<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\NavItems;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sidebar tabs swap the page in place (wire:navigate) instead of a full
 * reload, and the Echo channels are left before each swap so listeners don't
 * stack up across visits.
 */
class SidebarNavigateTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_sidebar_link_navigates_in_place(): void
    {
        $this->seed(PermissionsAndRolesSeeder::class);
        $admin = User::factory()->create();
        $admin->syncRoles(['Admin']);

        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

        $routes = collect(NavItems::all())
            ->flatMap(fn ($item) => isset($item['children']) ? array_column($item['children'], 'route') : [$item['route']])
            ->merge(array_column(NavItems::adminOnly(), 'route'));

        foreach ($routes as $route) {
            $this->assertMatchesRegularExpression(
                '#<a\s+href="'.preg_quote(route($route), '#').'"\s+wire:navigate#',
                $html,
                "Sidebar link to {$route} should use wire:navigate.",
            );
        }
    }

    public function test_echo_channels_are_left_before_each_in_place_navigation(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString("addEventListener('livewire:navigating'", $js);
        $this->assertStringContainsString('leaveAllChannels()', $js);
    }
}
