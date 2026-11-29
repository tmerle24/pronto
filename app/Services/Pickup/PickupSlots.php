<?php

namespace App\Services\Pickup;

use App\Enums\EventKind;
use App\Enums\OrderStatus;
use App\Models\Event;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Pickup times of a pickup event (e.g. Al Casa): opening days and hours from the event,
 * capacity in oven units per slot. Days with a market are closed.
 */
final class PickupSlots
{
    public const SLOT_FORMAT = 'Y-m-d H:i';

    /**
     * Bookable slots from now on, earliest first. Full slots are included with 0 free units.
     *
     * Example (Wed 17:10, opens 18:00, 15 min slots, lead 30 min):
     *   [Wed 18:00 (6.0 free), Wed 18:15 (4.5 free), ..., Wed 20:45, Thu 18:00, ...]
     *
     * @return list<PickupSlot>
     */
    public function getAvailableSlots(Event $event, CarbonImmutable $now): array
    {
        $slotStarts = $this->getSlotStarts($event, $now);
        if ($slotStarts === []) {
            return [];
        }

        $usedOvenUnits = $this->getUsedOvenUnitsBySlot($event, $slotStarts[0], end($slotStarts));

        return array_map(fn (CarbonImmutable $startsAt) => new PickupSlot(
            $startsAt,
            max(0.0, $event->pickup_slot_capacity - ($usedOvenUnits[$startsAt->format(self::SLOT_FORMAT)] ?? 0.0)),
        ), $slotStarts);
    }

    public function findSlot(Event $event, CarbonImmutable $pickupAt, CarbonImmutable $now): ?PickupSlot
    {
        foreach ($this->getAvailableSlots($event, $now) as $slot) {
            if ($slot->startsAt->equalTo($pickupAt)) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function getSlotStarts(Event $event, CarbonImmutable $now): array
    {
        if (! $event->isPickup() || $event->pickup_opens_at === null || $event->pickup_closes_at === null || $event->pickup_slot_minutes < 1) {
            return [];
        }

        $earliestStart = $now->addMinutes($event->pickup_lead_minutes);
        $marketDays = $this->getMarketDays($event, $now->startOfDay(), $now->addDays($event->pickup_days_ahead)->startOfDay());
        $slotStarts = [];

        for ($offset = 0; $offset <= $event->pickup_days_ahead; $offset++) {
            $day = $now->startOfDay()->addDays($offset);
            if (! $this->isOpenOn($event, $day) || $marketDays->contains($day->toDateString())) {
                continue;
            }

            foreach ($this->getSlotStartsOfDay($event, $day) as $start) {
                if ($start->greaterThanOrEqualTo($earliestStart)) {
                    $slotStarts[] = $start;
                }
            }
        }

        return $slotStarts;
    }

    /**
     * Example (18:00-21:00, 15 min): 18:00, 18:15, ..., 20:45 - the last slot ends at closing time.
     *
     * @return list<CarbonImmutable>
     */
    private function getSlotStartsOfDay(Event $event, CarbonImmutable $day): array
    {
        $closesAt = $day->setTimeFromTimeString((string) $event->pickup_closes_at);
        $start = $day->setTimeFromTimeString((string) $event->pickup_opens_at);
        $slotStarts = [];

        while ($start->addMinutes($event->pickup_slot_minutes)->lessThanOrEqualTo($closesAt)) {
            $slotStarts[] = $start;
            $start = $start->addMinutes($event->pickup_slot_minutes);
        }

        return $slotStarts;
    }

    private function isOpenOn(Event $event, CarbonImmutable $day): bool
    {
        return in_array($day->dayOfWeekIso, $event->pickup_weekdays ?? [], true)
            && $day->betweenIncluded($event->starts_on->startOfDay(), $event->ends_on->startOfDay());
    }

    /**
     * Dates (Y-m-d) on which the team stands at a market.
     *
     * @return Collection<int, string>
     */
    private function getMarketDays(Event $event, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        return Event::query()
            ->whereKeyNot($event->id)
            ->where('kind', EventKind::Market)
            ->where('starts_on', '<=', $until->toDateString())
            ->where('ends_on', '>=', $from->toDateString())
            ->get(['starts_on', 'ends_on'])
            ->flatMap(function (Event $market): array {
                $days = [];
                for ($day = $market->starts_on; $day->lessThanOrEqualTo($market->ends_on); $day = $day->addDay()) {
                    $days[] = $day->toDateString();
                }

                return $days;
            })
            ->unique()
            ->values();
    }

    /**
     * Example: ['2026-12-02 18:00' => 2.5, '2026-12-02 19:30' => 6.0]
     *
     * @return array<string, float>
     */
    private function getUsedOvenUnitsBySlot(Event $event, CarbonImmutable $firstSlot, CarbonImmutable $lastSlot): array
    {
        $usedOvenUnits = [];
        Order::query()
            ->where('event_id', $event->id)
            ->whereBetween('pickup_at', [$firstSlot, $lastSlot])
            ->where('status', '!=', OrderStatus::Cancelled)
            ->get(['pickup_at', 'oven_units'])
            ->each(function (Order $order) use (&$usedOvenUnits): void {
                $slotKey = $order->pickup_at?->format(self::SLOT_FORMAT) ?? '';
                $usedOvenUnits[$slotKey] = ($usedOvenUnits[$slotKey] ?? 0.0) + (float) $order->oven_units;
            });

        return $usedOvenUnits;
    }
}
