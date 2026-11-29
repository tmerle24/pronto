<?php

namespace Tests\Feature;

use App\Enums\EventKind;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Pickup\PickupSlot;
use App\Services\Pickup\PickupSlots;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PickupOrderTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private MenuItem $pizza;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday afternoon
        $this->travelTo(CarbonImmutable::parse('2026-12-02 17:10'));
        $this->event = Event::factory()->pickup()->create();
        $this->pizza = MenuItem::factory()->create(['oven_units' => '1.00']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $pizzas, ?string $pickupAt, string $method = 'cash'): array
    {
        return [
            'lines' => [['id' => $this->pizza->id, 'quantity' => $pizzas]],
            'payment_method' => $method,
            'pickup_at' => $pickupAt,
        ];
    }

    /**
     * @return list<string>
     */
    private function getSlotKeys(): array
    {
        return array_map(
            fn (PickupSlot $slot) => $slot->startsAt->format(PickupSlots::SLOT_FORMAT),
            app(PickupSlots::class)->getAvailableSlots($this->event, CarbonImmutable::now()),
        );
    }

    public function test_slots_follow_opening_hours_lead_time_and_weekdays(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 18:20'));
        $slotKeys = $this->getSlotKeys();

        // 18:20 + 30 min lead: first slot 18:50 rounded up to 19:00, last 20:45
        $this->assertSame('2026-12-02 19:00', $slotKeys[0]);
        $this->assertContains('2026-12-02 20:45', $slotKeys);
        $this->assertNotContains('2026-12-02 21:00', $slotKeys);
        // Mon 7.12. and Tue 8.12. closed, Wed 9.12. is 7 days ahead (only 6 allowed)
        $this->assertSame(
            ['2026-12-02', '2026-12-03', '2026-12-04', '2026-12-05', '2026-12-06'],
            array_values(array_unique(array_map(fn (string $key) => substr($key, 0, 10), $slotKeys))),
        );
        $this->assertCount(8 + 4 * 12, $slotKeys);
    }

    public function test_market_days_close_the_pickup(): void
    {
        Event::factory()->inactive()->create(['kind' => EventKind::Market, 'starts_on' => '2026-12-05', 'ends_on' => '2026-12-06']);

        $slotDays = array_unique(array_map(fn (string $key) => substr($key, 0, 10), $this->getSlotKeys()));

        $this->assertSame(['2026-12-02', '2026-12-03', '2026-12-04'], array_values($slotDays));
    }

    public function test_guest_order_keeps_the_pickup_time(): void
    {
        $this->post('/e/al-casa/orders', $this->payload(2, '2026-12-02 19:30'))->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame('2026-12-02 19:30:00', $order->pickup_at?->format('Y-m-d H:i:s'));
        $this->assertTrue($order->isQueued());
        $this->assertSame('2026-12-02 19:30', $order->events()->first()?->meta['pickup_at'] ?? null);
    }

    public function test_pickup_time_is_required_and_must_be_a_real_slot(): void
    {
        $this->post('/e/al-casa/orders', $this->payload(1, null))->assertSessionHasErrors('order');
        $this->post('/e/al-casa/orders', $this->payload(1, '2026-12-02 19:40'))->assertSessionHasErrors('order');
        $this->post('/e/al-casa/orders', $this->payload(1, '2026-12-02 17:15'))->assertSessionHasErrors('order');
        $this->post('/e/al-casa/orders', $this->payload(1, '2026-12-07 19:00'))->assertSessionHasErrors('order');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_full_slot_rejects_further_orders_until_one_is_cancelled(): void
    {
        $this->post('/e/al-casa/orders', $this->payload(4, '2026-12-02 19:30'))->assertSessionHasNoErrors();
        $this->post('/e/al-casa/orders', $this->payload(3, '2026-12-02 19:30'))->assertSessionHasErrors('order');
        $this->post('/e/al-casa/orders', $this->payload(2, '2026-12-02 19:30'))->assertSessionHasNoErrors();

        Order::query()->orderBy('id')->firstOrFail()->update(['status' => OrderStatus::Cancelled]);

        $this->post('/e/al-casa/orders', $this->payload(3, '2026-12-02 19:30'))->assertSessionHasNoErrors();
    }

    public function test_market_events_take_no_pickup_time(): void
    {
        $market = Event::factory()->create();

        $this->post("/e/{$market->slug}/orders", $this->payload(1, '2026-12-02 19:30'))->assertSessionHasErrors('order');
    }

    public function test_menu_offers_slots_with_free_room(): void
    {
        $this->post('/e/al-casa/orders', $this->payload(5, '2026-12-02 18:00'));

        $this->withHeader('Accept-Language', 'de-DE')->get('/e/al-casa')->assertOk()->assertInertia(fn ($page) => $page
            ->where('event.kind', 'pickup')
            ->where('event.pickup_address', 'Birkenstr. 19, 61440 Oberursel')
            ->where('event.pickup_slots.0.at', '2026-12-02 18:00')
            ->where('event.pickup_slots.0.day_label', 'Heute')
            ->where('event.pickup_slots.0.free_oven_units', 1)
            ->where('event.pickup_slots.1.free_oven_units', 6));
    }

    public function test_queue_shows_only_todays_pickup_orders_by_pickup_time(): void
    {
        $this->post('/e/al-casa/orders', $this->payload(1, '2026-12-02 20:00'));
        $this->post('/e/al-casa/orders', $this->payload(1, '2026-12-03 18:00'));
        $this->post('/e/al-casa/orders', $this->payload(1, '2026-12-02 18:30'));

        $this->actingAs(User::factory()->create())
            ->getJson('/team/queue/state')
            ->assertOk()
            ->assertJsonCount(2, 'orders')
            ->assertJsonPath('orders.0.pickup_time', '18:30')
            ->assertJsonPath('orders.1.pickup_time', '20:00');
    }
}
