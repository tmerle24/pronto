<?php

namespace Tests\Feature;

use App\Mail\NewOrderMail;
use App\Models\Event;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrderMailTest extends TestCase
{
    use RefreshDatabase;

    private MenuItem $pizza;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-02 17:10'));
        config(['pronto.order_mail.to' => 'team@example.test', 'pronto.order_mail.daily_limit' => 2]);
        Mail::fake();
        $this->pizza = MenuItem::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?string $pickupAt = '2026-12-02 19:30', string $method = 'cash'): array
    {
        return [
            'lines' => [['id' => $this->pizza->id, 'quantity' => 2]],
            'payment_method' => $method,
            'pickup_at' => $pickupAt,
        ];
    }

    public function test_queued_guest_order_is_mailed_to_the_team(): void
    {
        Event::factory()->pickup()->create(['notify_team_by_email' => true]);

        $this->post('/e/al-casa/orders', $this->payload())->assertSessionHasNoErrors();

        Mail::assertQueued(NewOrderMail::class, fn (NewOrderMail $mail) => $mail->hasTo('team@example.test') && $mail->locale === 'de');
    }

    public function test_mail_shows_number_pickup_time_items_and_open_cash(): void
    {
        Event::factory()->pickup()->create(['notify_team_by_email' => true]);
        $this->post('/e/al-casa/orders', $this->payload());
        $mail = (new NewOrderMail(Order::query()->sole()->id))->locale('de');

        $mail->assertHasSubject('Neue Bestellung Nr. 1 - Abholung Mi, 2.12., 19:30');
        $mail->assertSeeInText('2 x Margherita (ganz) - 20,00 €');
        $mail->assertSeeInText('bar bei Abholung (noch offen)');
    }

    public function test_unpaid_online_order_is_mailed_only_after_payment(): void
    {
        Event::factory()->pickup()->create(['notify_team_by_email' => true]);

        $this->post('/e/al-casa/orders', $this->payload(method: 'online'));
        Mail::assertNothingQueued();

        $this->post(route('guest.order.simulate', Order::query()->sole()));
        Mail::assertQueued(NewOrderMail::class);
    }

    public function test_events_without_the_switch_and_counter_orders_send_nothing(): void
    {
        $market = Event::factory()->create(['notify_team_by_email' => false]);
        $this->post("/e/{$market->slug}/orders", $this->payload(null));

        $market->update(['notify_team_by_email' => true]);
        $this->actingAs(User::factory()->create())->post('/team/counter', [
            'lines' => [['id' => $this->pizza->id, 'quantity' => 1]],
            'payment_method' => 'cash',
        ]);

        Mail::assertNothingQueued();
    }

    public function test_daily_limit_stops_mails(): void
    {
        Event::factory()->pickup()->create(['notify_team_by_email' => true]);

        foreach (['19:00', '19:15', '19:30'] as $time) {
            $this->post('/e/al-casa/orders', $this->payload("2026-12-02 {$time}"));
        }

        Mail::assertQueuedCount(2);
    }
}
