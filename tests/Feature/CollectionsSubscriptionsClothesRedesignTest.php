<?php

namespace Tests\Feature;

use App\Models\ClothesCategory;
use App\Models\Customer;
use App\Models\LaundryPackage;
use App\Models\Subscription;
use App\Models\SubscriptionCycle;
use App\Models\SubscriptionPackage;
use App\Models\User;
use App\Support\CollectionScheduler;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionsSubscriptionsClothesRedesignTest extends TestCase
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

    private function subscribe(string $name, string $type = 'scheduled', int $visits = 4, string $status = 'active', ?string $endDate = null): Subscription
    {
        $customer = Customer::factory()->subscription()->create(['full_name' => $name]);
        $package = SubscriptionPackage::factory()->create();

        $subscription = Subscription::create([
            'customer_id' => $customer->id,
            'subscription_package_id' => $package->id,
            'status' => $status,
            'start_date' => today(),
            'end_date' => $endDate,
            'collections_per_month' => $visits,
            'collection_type' => $type,
            'max_clothes_per_cycle' => 40,
        ]);

        $cycle = SubscriptionCycle::create([
            'subscription_id' => $subscription->id,
            'starts_on' => today(),
            'monthly_price_snapshot' => (float) $package->monthly_price,
            'max_clothes_snapshot' => 40,
        ]);

        CollectionScheduler::generateCollections($subscription, $cycle, $type, today(), $visits);

        // The scheduler sets its own end date; a test that needs one sets it after.
        if ($endDate) {
            $subscription->update(['end_date' => $endDate]);
        }

        return $subscription;
    }

    public function test_collections_list_has_tiles_and_today_filter(): void
    {
        $this->subscribe('Fatou Jallow');
        $this->subscribe('Isatou Bah', 'non_scheduled', 3);

        $this->get(route('collections.index'))
            ->assertOk()
            ->assertSee('data-collection-tiles', false)
            ->assertSee('data-tile="today"', false)
            ->assertSee('data-tile="anytime"', false)
            ->assertSee('Visit 1 of 4')
            ->assertSee('data-collect', false);

        $this->get(route('collections.index', ['status' => 'today']))
            ->assertOk()
            ->assertSee('data-status-filter', false)
            ->assertSee('Fatou Jallow')
            ->assertDontSee('Isatou Bah');

        $this->get(route('collections.index', ['status' => 'anytime']))
            ->assertOk()
            ->assertSee('Isatou Bah')
            ->assertDontSee('Fatou Jallow');
    }

    public function test_collections_search_and_customer_scope(): void
    {
        $fatou = $this->subscribe('Fatou Jallow');
        $this->subscribe('Lamin Ceesay');

        $this->get(route('collections.index', ['q' => 'Lamin']))
            ->assertOk()
            ->assertSee('Lamin Ceesay')
            ->assertDontSee('Fatou Jallow');

        $this->get(route('collections.index', ['customer' => $fatou->customer_id]))
            ->assertOk()
            ->assertSee('data-back-to-profile', false)
            ->assertSee('data-customer-scope', false)
            ->assertDontSee('Lamin Ceesay');
    }

    public function test_paused_subscription_blocks_the_actions(): void
    {
        $this->subscribe('Lamin Ceesay', status: 'paused');

        $this->get(route('collections.index'))
            ->assertOk()
            ->assertSee('Subscription paused')
            ->assertDontSee('data-collect class', false)
            ->assertDontSee('data-skip-panel', false);
    }

    public function test_skip_panel_offers_dont_combine_and_the_other_pickups(): void
    {
        $subscription = $this->subscribe('Fatou Jallow', visits: 2);
        [$first, $second] = $subscription->collections()->orderBy('scheduled_date')->get()->all();

        $this->get(route('collections.index'))
            ->assertOk()
            ->assertSee('data-skip-panel', false)
            ->assertSee('data-combine-option="none"', false)
            ->assertSee('data-combine-option="'.$second->id.'"', false);

        $this->post(route('collections.cancel', $first), ['reason' => 'Travelling', 'combined_into_collection_id' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $first->refresh()->status);
        $this->assertNull($first->combined_into_collection_id);
    }

    public function test_subscriptions_list_tiles_type_filter_and_cycle_use(): void
    {
        $this->subscribe('Fatou Jallow', endDate: today()->addDays(3)->toDateString());
        $this->subscribe('Isatou Bah', 'non_scheduled', 3, endDate: today()->addDays(30)->toDateString());
        $this->subscribe('Lamin Ceesay', status: 'paused');

        $this->get(route('subscriptions.index'))
            ->assertOk()
            ->assertSee('data-subscription-tiles', false)
            ->assertSee('data-tile="ending"', false)
            ->assertSee('0 of 4 visits')
            ->assertSee('Anytime · 3 visits')
            ->assertSee('3 days left');

        $this->get(route('subscriptions.index', ['status' => 'ending']))
            ->assertOk()
            ->assertSee('Fatou Jallow')
            ->assertDontSee('Isatou Bah')
            ->assertDontSee('Lamin Ceesay');

        $this->get(route('subscriptions.index', ['type' => 'non_scheduled']))
            ->assertOk()
            ->assertSee('Isatou Bah')
            ->assertDontSee('Fatou Jallow');

        $this->get(route('subscriptions.index', ['status' => 'paused']))
            ->assertOk()
            ->assertSee('Lamin Ceesay')
            ->assertDontSee('Fatou Jallow');
    }

    public function test_subscriptions_list_has_no_new_subscription_button(): void
    {
        $this->get(route('subscriptions.index'))
            ->assertOk()
            ->assertDontSee('+ New subscription');
    }

    public function test_packages_page_shows_cards_for_both_kinds(): void
    {
        LaundryPackage::create(['name' => 'Express Wash', 'base_price' => 250, 'priority' => 'high', 'clothes_allowed' => 10, 'is_active' => true]);
        LaundryPackage::create(['name' => 'Wash & Fold', 'base_price' => 150, 'priority' => 'normal', 'is_active' => false]);
        SubscriptionPackage::factory()->create(['name' => 'Family Plan', 'clothes_allowance' => 20]);

        $this->get(route('catalog.packages'))
            ->assertOk()
            ->assertSee('data-laundry-packages', false)
            ->assertSee('data-subscription-packages', false)
            ->assertSee('data-new-subscription-package', false)
            ->assertSee('data-express', false)
            ->assertSee('Up to 10 clothes')
            ->assertSee('No clothes limit')
            ->assertSee('Inactive')
            ->assertSee('Family Plan')
            ->assertSee('20 clothes a pickup');
    }

    public function test_package_buttons_sit_on_the_page_not_in_the_top_bar(): void
    {
        $this->get(route('catalog.packages'))
            ->assertOk()
            ->assertSeeInOrder(['data-navy-bar', '</header>', 'data-package-actions', 'data-new-laundry-package', 'data-new-subscription-package'], false);
    }

    public function test_subscription_page_has_header_tiles_and_rows(): void
    {
        $subscription = $this->subscribe('Fatou Jallow', visits: 2);

        $this->get(route('subscriptions.show', $subscription))
            ->assertOk()
            ->assertSee('data-subscription-header', false)
            ->assertSee('data-subscription-tiles', false)
            ->assertSee('0 <span class="text-sm font-bold text-ink-muted">completed of 2 planned', false)
            ->assertSee('/ 40</span>', false)
            ->assertSee('data-row-pickups', false)
            ->assertSee('data-row-billing', false)
            ->assertSee('Visit 1 of 2')
            ->assertSee('data-skip-panel', false)
            ->assertSee('data-combine-option="none"', false)
            ->assertSee('data-cycle-pay', false)
            ->assertSee('Pause');
    }

    public function test_item_photo_is_shown_whole_in_a_bigger_box(): void
    {
        $tops = ClothesCategory::create(['name' => 'Tops']);
        $tops->clothingItems()->create(['name' => 'Shirt']);

        $this->get(route('catalog.categories'))
            ->assertOk()
            ->assertSee('data-item-photo class="relative aspect-[4/3]', false);
    }

    public function test_clothes_catalog_filters_by_category_and_search(): void
    {
        $tops = ClothesCategory::create(['name' => 'Tops']);
        $bedding = ClothesCategory::create(['name' => 'Bedding']);
        $tops->clothingItems()->create(['name' => 'Shirt']);
        $bedding->clothingItems()->create(['name' => 'Duvet']);

        $this->get(route('catalog.categories'))
            ->assertOk()
            ->assertSee('data-category-rail', false)
            ->assertSee('data-clothes-grid', false)
            ->assertSee('Shirt')
            ->assertSee('Duvet')
            ->assertSee('data-category-option="'.$tops->id.'"', false);

        $this->get(route('catalog.categories', ['category' => $bedding->id]))
            ->assertOk()
            ->assertSeeInOrder(['data-category-filter="'.$bedding->id.'"', 'aria-current="true"', 'data-clothes-grid'], false)
            ->assertSeeInOrder(['data-clothes-grid', 'Duvet'], false)
            ->assertDontSee('Shirt');

        $this->get(route('catalog.categories', ['q' => 'shi']))
            ->assertOk()
            ->assertSee('1 item');
    }
}
