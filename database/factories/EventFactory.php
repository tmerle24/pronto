<?php

namespace Database\Factories;

use App\Enums\EventKind;
use App\Enums\MenuEdition;
use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Markt '.fake()->unique()->city();

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'location' => fake()->city(),
            'starts_on' => today(),
            'ends_on' => today(),
            'is_active' => true,
            'editions' => [MenuEdition::Pizza],
            'accepting_orders' => true,
            'cash_allowed' => true,
            'oven_slots' => 2,
            'minutes_per_bake' => 4,
            'buffer_minutes' => 3,
        ];
    }

    /** Al Casa like: Wed-Sun 18-21, 15 min slots, 6 pizzas each, 30 min lead */
    public function pickup(): static
    {
        return $this->state([
            'name' => 'Al Casa',
            'slug' => 'al-casa',
            'kind' => EventKind::Pickup,
            'starts_on' => today()->subMonth(),
            'ends_on' => today()->addYear(),
            'pickup_address' => 'Birkenstr. 19, 61440 Oberursel',
            'pickup_weekdays' => [3, 4, 5, 6, 7],
            'pickup_opens_at' => '18:00',
            'pickup_closes_at' => '21:00',
            'pickup_slot_minutes' => 15,
            'pickup_slot_capacity' => 6,
            'pickup_lead_minutes' => 30,
            'pickup_days_ahead' => 6,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
