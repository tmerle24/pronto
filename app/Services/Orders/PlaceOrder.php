<?php

namespace App\Services\Orders;

use App\Enums\OrderEventType;
use App\Enums\OrderSource;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Event;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\CardTerminal;
use App\Services\Payments\PaymentGateway;
use App\Services\Pickup\PickupSlots;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates an order from cart lines. Prices come from the database; only the
 * counter may set an individual price per line (logged in the order events).
 */
class PlaceOrder
{
    public const MAX_QUANTITY_PER_LINE = 20;

    public const MAX_CUSTOM_PRICE_CENTS = 100000;

    // Stripe's minimum charge in EUR
    private const MIN_TAP_TO_PAY_CENTS = 50;

    // no 0/O, 1/I/L, 2/Z, 5/S, 8/B
    private const SHORT_CODE_ALPHABET = 'ACDEFHJKMNPRTUVWXY34679';

    public function __construct(
        private readonly PaymentGateway $payments,
        private readonly OrderQueue $queue,
        private readonly OrderPayments $orderPayments,
        private readonly CardTerminal $terminal,
        private readonly PickupSlots $pickupSlots,
    ) {}

    /**
     * @param  list<OrderLine>  $lines
     */
    public function __invoke(
        Event $event,
        array $lines,
        PaymentMethod $method,
        OrderSource $source = OrderSource::Qr,
        string $locale = 'de',
        ?User $user = null,
        // counter only: handed over the counter right away, skips the queue
        bool $handedOver = false,
        // pickup events (guest orders): chosen slot start
        ?CarbonImmutable $pickupAt = null,
    ): Order {
        $this->guard($event, $method, $source, $lines);
        $this->guardPickupTime($event, $source, $pickupAt);
        $items = $this->resolveItems($event, $lines);
        $ovenUnits = $this->getOvenUnits($lines, $items);

        $order = DB::transaction(function () use ($event, $lines, $items, $ovenUnits, $method, $source, $locale, $user, $handedOver, $pickupAt): Order {
            if ($pickupAt !== null) {
                $this->reservePickupSlot($event, $pickupAt, $ovenUnits);
            }

            $order = new Order([
                'event_id' => $event->id,
                'public_token' => Str::random(40),
                'short_code' => $this->uniqueShortCode($event),
                'payment_method' => $method,
                'payment_status' => PaymentStatus::Pending,
                'source' => $source,
                'total_cents' => 0,
                'locale' => $locale,
                'created_by_user_id' => $user?->id,
            ]);
            $order->pickup_at = $pickupAt;
            $order->save();

            $total = 0;
            $overrides = [];
            foreach ($lines as $line) {
                $item = $items[$line->menuItemId];
                $price = $line->unitPriceCents ?? $item->price_cents;
                if ($price !== $item->price_cents) {
                    $overrides[] = ['menu_item_id' => $item->id, 'menu_cents' => $item->price_cents, 'charged_cents' => $price];
                }
                $order->items()->create([
                    'menu_item_id' => $item->id,
                    'name' => $item->name,
                    'variant' => $item->variant,
                    'unit_price_cents' => $price,
                    'unit_deposit_cents' => $item->deposit_cents,
                    'vat_rate_bp' => $item->vat_rate_bp,
                    'unit_oven_units' => $item->oven_units,
                    'quantity' => $line->quantity,
                ]);
                $total += ($price + $item->deposit_cents) * $line->quantity;
            }

            if ($method === PaymentMethod::TapToPay && $total < self::MIN_TAP_TO_PAY_CENTS) {
                throw new OrderRejected('Unter 0,50 € geht keine Kartenzahlung. Bitte bar.');
            }

            $order->total_cents = $total;
            $order->oven_units = number_format($ovenUnits, 2, '.', '');
            $order->save();

            $order->events()->create([
                'type' => OrderEventType::Created,
                'user_id' => $user?->id,
                // handed_over: read again when a later payment finishes the order (Tap to Pay)
                'meta' => ['method' => $method->value, 'source' => $source->value, 'total_cents' => $total]
                    + ($handedOver && $source === OrderSource::Counter ? ['handed_over' => true] : [])
                    + ($overrides !== [] ? ['custom_prices' => $overrides] : [])
                    + ($pickupAt !== null ? ['pickup_at' => $pickupAt->format(PickupSlots::SLOT_FORMAT)] : []),
            ]);

            return $order;
        });

        return match ($method) {
            PaymentMethod::Online => $this->startOnlinePayment($order),
            // at the counter cash is paid on the spot, from the QR page at pickup
            PaymentMethod::Cash => $this->finish(
                $source === OrderSource::Counter ? $this->orderPayments->markPaid($order, $user, 'counter_cash') : $order,
                $handedOver && $source === OrderSource::Counter,
                $user,
            ),
            PaymentMethod::CounterCard => $this->finish($this->orderPayments->markPaid($order, $user, 'counter_card'), $handedOver, $user),
            // finished once the tap went through (TapToPayCheckout::complete or webhook)
            PaymentMethod::TapToPay => $this->startTerminalPayment($order),
        };
    }

    private function finish(Order $order, bool $handedOver, ?User $user): Order
    {
        return $handedOver ? $this->queue->handOver($order, $user) : $this->queue->release($order);
    }

    /**
     * @param  list<OrderLine>  $lines
     */
    private function guard(Event $event, PaymentMethod $method, OrderSource $source, array $lines): void
    {
        if (! $event->is_active) {
            throw new OrderRejected('Gerade ist kein Markt geöffnet.');
        }
        // the counter may still take orders during a pause
        if ($source === OrderSource::Qr && ! $event->isOpenForOrders()) {
            throw new OrderRejected('Gerade nehmen wir keine Bestellungen an.');
        }
        if ($source === OrderSource::Counter && $method === PaymentMethod::Online) {
            throw new OrderRejected('Ungültige Bestellung.');
        }
        if ($source === OrderSource::Qr && in_array($method, [PaymentMethod::CounterCard, PaymentMethod::TapToPay], true)) {
            throw new OrderRejected('Diese Zahlungsart gibt es nur an der Theke.');
        }
        if ($source === OrderSource::Qr && $method === PaymentMethod::Cash && ! $event->cash_allowed) {
            throw new OrderRejected('Barzahlung ist gerade nicht möglich.');
        }
        foreach ($lines as $line) {
            if ($line->unitPriceCents !== null && ($source !== OrderSource::Counter
                || $line->unitPriceCents < 0 || $line->unitPriceCents > self::MAX_CUSTOM_PRICE_CENTS)) {
                throw new OrderRejected('Ungültige Bestellung.');
            }
        }
    }

    /**
     * Guests of a pickup event choose a time, the counter and market orders never do.
     */
    private function guardPickupTime(Event $event, OrderSource $source, ?CarbonImmutable $pickupAt): void
    {
        $needsPickupTime = $event->isPickup() && $source === OrderSource::Qr;
        if ($needsPickupTime && $pickupAt === null) {
            throw new OrderRejected('Bitte wähl eine Abholzeit.');
        }
        if (! $needsPickupTime && $pickupAt !== null) {
            throw new OrderRejected('Ungültige Bestellung.');
        }
    }

    /**
     * Event row lock: two guests never book the last room of a slot at the same time.
     */
    private function reservePickupSlot(Event $event, CarbonImmutable $pickupAt, float $ovenUnits): void
    {
        Event::query()->lockForUpdate()->findOrFail($event->id);

        $slot = $this->pickupSlots->findSlot($event, $pickupAt, CarbonImmutable::now());
        if ($slot === null) {
            throw new OrderRejected('Diese Abholzeit gibt es nicht mehr. Bitte wähl eine andere.');
        }
        if (! $slot->hasRoomFor($ovenUnits)) {
            throw new OrderRejected('Diese Abholzeit ist leider schon voll. Bitte wähl eine andere.');
        }
    }

    /**
     * @param  list<OrderLine>  $lines
     * @param  array<int, MenuItem>  $items
     */
    private function getOvenUnits(array $lines, array $items): float
    {
        $ovenUnits = 0.0;
        foreach ($lines as $line) {
            $ovenUnits += (float) $items[$line->menuItemId]->oven_units * $line->quantity;
        }

        return $ovenUnits;
    }

    /**
     * @param  list<OrderLine>  $lines
     * @return array<int, MenuItem>
     */
    private function resolveItems(Event $event, array $lines): array
    {
        if ($lines === []) {
            throw new OrderRejected('Dein Warenkorb ist leer.');
        }

        $ids = array_map(fn (OrderLine $l) => $l->menuItemId, $lines);
        if (count($ids) !== count(array_unique($ids))) {
            throw new OrderRejected('Ungültige Bestellung.');
        }

        $items = MenuItem::query()->forEditions($event->editions)->whereKey($ids)->get()->keyBy('id');

        foreach ($lines as $line) {
            $item = $items->get($line->menuItemId);
            if ($item === null) {
                throw new OrderRejected('Ungültige Bestellung.');
            }
            if (! $item->isOrderable()) {
                throw new OrderRejected('Leider ausverkauft: :name', ['name' => $item->name]);
            }
            if ($line->quantity < 1 || $line->quantity > self::MAX_QUANTITY_PER_LINE) {
                throw new OrderRejected('Ungültige Menge.');
            }
        }

        return $items->all();
    }

    private function startOnlinePayment(Order $order): Order
    {
        $order->stripe_payment_intent_id = $this->payments->createPayment($order);
        $order->save();

        return $order;
    }

    private function startTerminalPayment(Order $order): Order
    {
        $order->stripe_payment_intent_id = $this->terminal->createPayment($order);
        $order->save();

        return $order;
    }

    private function uniqueShortCode(Event $event): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 4; $i++) {
                $code .= self::SHORT_CODE_ALPHABET[random_int(0, strlen(self::SHORT_CODE_ALPHABET) - 1)];
            }
        } while (Order::query()->where('event_id', $event->id)->where('short_code', $code)->exists());

        return $code;
    }
}
