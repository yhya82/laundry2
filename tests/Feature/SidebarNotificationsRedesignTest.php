<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DamageRecord;
use App\Models\DamageType;
use App\Models\Notification;
use App\Models\Order;
use App\Models\User;
use App\Support\NotificationPresenter;
use App\Support\Numbering;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sidebar: groups, work badges, user card with log out, collapse at the
 * bottom. Notifications: kinds from the title, tiles, open links.
 */
class SidebarNotificationsRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Binta Sanneh']);
        $this->admin->syncRoles(['Admin']);
    }

    public function test_profile_and_collapse_sit_in_the_top_bar_and_the_sidebar_has_groups(): void
    {
        $this->actingAs($this->admin)->get('/dashboard')
            ->assertOk()
            // Top bar: collapse by the title, then the profile menu (name, My profile, Log out).
            ->assertSeeInOrder(['data-navy-bar', 'data-collapse-toggle', 'data-user-menu', 'Binta Sanneh', 'My profile', 'Log out', '</header>'], false)
            ->assertSee('BS')
            ->assertSeeInOrder(['data-sidebar', 'data-nav-group="Work"', 'data-nav-group="Shop"', 'data-nav-group="Money"', 'data-nav-group="Admin"', '</aside>'], false)
            ->assertDontSee('data-sidebar-user', false);
    }

    public function test_a_collapsed_badge_is_pinned_to_the_icon(): void
    {
        $order = Order::create([
            'order_number' => Numbering::nextOrderNumber(),
            'customer_id' => Customer::factory()->create()->id,
            'order_source' => 'walk_in',
            'subtotal' => 100,
        ]);
        DamageRecord::create([
            'order_id' => $order->id, 'damage_type_id' => DamageType::factory()->create()->id,
            'item_description' => 'Shirt', 'reported_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertSee('data-nav-badge="Damage"', false)
            ->assertSeeInOrder(['data-nav-dot="Damage"', '>1</span>'], false);
    }

    public function test_groups_without_any_allowed_page_are_left_out(): void
    {
        $laundry = User::factory()->create();
        $laundry->syncRoles(['Laundry']);

        $this->actingAs($laundry)->get('/dashboard')
            ->assertOk()
            ->assertSee('data-nav-group="Work"', false)
            ->assertDontSee('data-nav-group="Admin"', false);
    }

    public function test_no_badge_when_nothing_is_waiting(): void
    {
        $this->actingAs($this->admin)->get('/dashboard')
            ->assertDontSee('data-nav-badge', false);
    }

    public function test_notification_kinds_come_from_the_title(): void
    {
        $this->assertSame('orders', NotificationPresenter::kind('Order completed'));
        $this->assertSame('damage', NotificationPresenter::kind('Damage report submitted'));
        $this->assertSame('security', NotificationPresenter::kind('Account locked'));
        $this->assertSame('other', NotificationPresenter::kind('Something else'));
        $this->assertSame('ORD-20261210-0012', NotificationPresenter::orderNumber('ORD-20261210-0012 for Fatou is ready.'));
    }

    public function test_the_kind_tiles_filter_the_page(): void
    {
        $make = fn (string $title, bool $read = false) => Notification::create(['user_id' => $this->admin->id, 'channel' => 'in_app', 'title' => $title, 'body' => "About {$title}", 'is_read' => $read]);
        $make('Order completed');
        $make('Damage report submitted', read: true);
        $make('Account locked');

        $this->actingAs($this->admin)->get(route('notifications.index', ['tile' => 'damage']))
            ->assertOk()
            ->assertSee('About Damage report submitted')
            ->assertViewHas('notifications', fn ($page) => $page->pluck('title')->all() === ['Damage report submitted'])
            ->assertViewHas('tileCounts', fn ($c) => $c['unread'] === 2 && $c['all'] === 3 && $c['orders'] === 1 && $c['damage'] === 1 && $c['security'] === 1);

        // Security links to Settings → Security for an Admin.
        $this->actingAs($this->admin)->get(route('notifications.index', ['tile' => 'security']))
            ->assertSee(route('settings.index', ['tab' => 'security']), false);

        // An unknown tile falls back to Unread.
        $this->actingAs($this->admin)->get(route('notifications.index', ['tile' => 'nope']))
            ->assertViewHas('tile', 'unread');
    }

    public function test_the_bell_carries_each_items_kind(): void
    {
        Notification::create(['user_id' => $this->admin->id, 'channel' => 'in_app', 'title' => 'Account locked', 'body' => 'Locked.']);

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertSee(sprintf('kind%1$s:%1$ssecurity', chr(92).'u0022'), false)
            ->assertSee('settings?tab=security', false)
            ->assertSee('View all notifications');
    }
}
