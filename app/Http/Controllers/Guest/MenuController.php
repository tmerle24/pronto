<?php

namespace App\Http\Controllers\Guest;

use App\Enums\MenuEdition;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\MenuItem;
use App\Services\Payments\OnlinePayments;
use App\Services\Pickup\PickupSlot;
use App\Services\Pickup\PickupSlots;
use App\Services\WaitTime\EventWaitTimes;
use App\Support\PickupDayLabel;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class MenuController extends Controller
{
    public function show(OnlinePayments $online, PickupSlots $pickupSlots, ?Event $event = null): Response
    {
        $event ??= Event::current();
        $locale = app()->getLocale();

        $items = $event === null ? collect() : MenuItem::query()
            ->forEditions($event->editions)
            ->get()
            ->map(fn (MenuItem $item) => [
                'id' => $item->id,
                'name' => $item->localizedName($locale),
                'description' => $item->localizedDescription($locale),
                'category' => $item->category->value,
                'edition' => $item->edition?->value,
                'variant' => $item->variant?->value,
                'icon' => $item->icon,
                'price_cents' => $item->price_cents,
                'oven_units' => (float) $item->oven_units,
                'deposit_cents' => $item->deposit_cents,
                'allergens' => $item->allergens,
                'additives' => $item->additives,
                'sold_out' => $item->is_sold_out,
            ]);

        return Inertia::render('Guest/Menu', [
            'event' => $event === null ? null : [
                'id' => $event->id,
                'name' => $event->name,
                'slug' => $event->slug,
                'kind' => $event->kind->value,
                'pickup_address' => $event->pickup_address,
                'pickup_slots' => $event->isPickup() ? $this->getPickupSlotViews($pickupSlots, $event) : [],
                'editions' => $event->editions->map(fn (MenuEdition $e) => $e->value)->values(),
                'open' => $event->isOpenForOrders(),
                'paused_minutes' => $event->pauseMinutesLeft(),
                'pause_message' => $event->pause_message,
                'cash_allowed' => $event->cash_allowed,
                'online_allowed' => $online->enabled(),
                'wait' => (new EventWaitTimes($event))->general()->toArray(),
            ],
            'items' => $items,
        ]);
    }

    /**
     * Example: [['at' => '2026-12-02 18:00', 'day' => '2026-12-02', 'day_label' => 'Heute', 'time' => '18:00', 'free_oven_units' => 6.0], ...]
     *
     * @return list<array<string, mixed>>
     */
    private function getPickupSlotViews(PickupSlots $pickupSlots, Event $event): array
    {
        return array_map(fn (PickupSlot $slot) => [
            'at' => $slot->startsAt->format(PickupSlots::SLOT_FORMAT),
            'day' => $slot->startsAt->toDateString(),
            'day_label' => PickupDayLabel::make($slot->startsAt),
            'time' => $slot->startsAt->format('H:i'),
            'free_oven_units' => $slot->freeOvenUnits,
        ], $pickupSlots->getAvailableSlots($event, CarbonImmutable::now()));
    }
}
