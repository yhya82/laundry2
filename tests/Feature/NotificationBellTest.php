<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

/**
 * The notification bell shows UNREAD only (with the true unread count), a
 * "View all" page keeps the full history, and every live channel is
 * private.
 */
class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionsAndRolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->syncRoles(['Admin']);
    }

    protected function notify(User $user, string $title, bool $read = false): Notification
    {
        return Notification::create(['user_id' => $user->id, 'channel' => 'in_app', 'title' => $title, 'body' => "Body of {$title}", 'is_read' => $read]);
    }

    // ---- The bell ------------------------------------------------------------

    public function test_the_bell_lists_only_unread_notifications(): void
    {
        $this->notify($this->admin, 'Still unread');
        $this->notify($this->admin, 'Already read', read: true);

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('Still unread')
            ->assertDontSee('Already read')
            ->assertSee('View all notifications');
    }

    public function test_the_badge_counts_every_unread_notification_not_just_the_ones_loaded(): void
    {
        foreach (range(1, 25) as $i) {
            $this->notify($this->admin, "Alert {$i}");
        }

        $html = $this->actingAs($this->admin)->get('/dashboard')->getContent();

        // The badge gets the real total (25)...
        $this->assertStringContainsString('unread: 25,', $html);
        // ...while the list carries the newest 20 (Alert 25 down to Alert 6).
        $this->assertStringContainsString('Alert 25', $html);
        $this->assertStringContainsString('Alert 6', $html);
        $this->assertStringNotContainsString('"Alert 5"', $html);
    }

    public function test_the_bell_never_shows_someone_elses_notifications(): void
    {
        $this->notify(User::factory()->create(), 'Someone else');

        $this->actingAs($this->admin)->get('/dashboard')
            ->assertDontSee('Someone else')
            ->assertSee('unread: 0,', false)
            ->assertSee("You're all caught up", false);
    }

    // ---- View all page ----------------------------------------------------------

    public function test_view_all_shows_the_full_history_but_only_your_own(): void
    {
        $this->notify($this->admin, 'Mine unread');
        $this->notify($this->admin, 'Mine read', read: true);
        $this->notify(User::factory()->create(), 'Not mine');

        // Opens on Unread; the All tile keeps the full history.
        $this->actingAs($this->admin)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Mine unread')
            ->assertDontSee('Mine read')
            ->assertDontSee('Not mine')
            ->assertSee('Mark all read');

        $this->actingAs($this->admin)->get(route('notifications.index', ['tile' => 'all']))
            ->assertOk()
            ->assertSee('Mine unread')
            ->assertSee('Mine read')
            ->assertDontSee('Not mine')
            ->assertViewHas('tileCounts', fn ($c) => $c['unread'] === 1 && $c['all'] === 2);
    }

    public function test_view_all_is_paginated_and_needs_sign_in(): void
    {
        foreach (range(1, 25) as $i) {
            $this->notify($this->admin, sprintf('Note %02d', $i));
        }

        $this->actingAs($this->admin)->get(route('notifications.index'))
            ->assertViewHas('notifications', fn ($page) => $page->count() === 20 && $page->total() === 25);

        auth()->logout();
        $this->get(route('notifications.index'))->assertRedirect('/login');
    }

    public function test_mark_all_read_from_the_page_clears_the_bell(): void
    {
        $this->notify($this->admin, 'One');
        $this->notify($this->admin, 'Two');

        $this->actingAs($this->admin)->post(route('notifications.readAll'));

        $this->actingAs($this->admin)->get('/dashboard')->assertSee('unread: 0,', false);
    }

    // ---- Private live channels ----------------------------------------------

    public function test_only_the_owner_may_listen_to_their_notifications(): void
    {
        $rule = Broadcast::driver()->getChannels()['notifications.{userId}'];
        $other = User::factory()->create();

        $this->assertTrue($rule($this->admin, $this->admin->id));
        $this->assertFalse($rule($other, $this->admin->id));
    }

    public function test_each_live_channel_needs_the_same_permission_as_its_page(): void
    {
        $channels = Broadcast::driver()->getChannels();
        $nobody = User::factory()->create();
        $laundry = User::factory()->create();
        $laundry->syncRoles(['Laundry']);

        foreach (['dashboard', 'payments', 'orders', 'collections', 'subscriptions'] as $name) {
            $this->assertTrue($channels[$name]($this->admin), "an Admin was refused '{$name}'");
            $this->assertFalse($channels[$name]($nobody), "a user with no permissions could listen to '{$name}'");
        }

        // Laundry staff see orders but not the takings.
        $this->assertTrue($channels['orders']($laundry));
        $this->assertFalse($channels['dashboard']($laundry));
    }

    public function test_no_event_or_page_uses_a_public_channel(): void
    {
        foreach (glob(app_path('Events/*.php')) as $file) {
            $this->assertStringNotContainsString('new Channel(', file_get_contents($file), basename($file).' broadcasts publicly');
        }

        $views = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($views as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $this->assertStringNotContainsString('Echo.channel(', file_get_contents($file->getPathname()), $file->getFilename().' listens on a public channel');
            }
        }
    }
}
