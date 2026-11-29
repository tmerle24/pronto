<?php

namespace Database\Seeders;

use App\Enums\EventKind;
use App\Enums\MenuEdition;
use App\Models\Event;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    public function run(): void
    {
        Event::query()->firstOrCreate(['slug' => 'weihnachtsmarkt-stierstadt-2026'], [
            'name' => 'Weihnachtsmarkt Stierstadt',
            'location' => 'Oberursel-Stierstadt',
            'starts_on' => '2026-12-05',
            'ends_on' => '2026-12-06',
            'is_active' => true,
            'editions' => [MenuEdition::Pizza],
            'accepting_orders' => true,
            'cash_allowed' => true,
            'oven_slots' => 2,
            'minutes_per_bake' => 4,
            'buffer_minutes' => 3,
        ]);

        // pickup at home, inactive until the team switches it on in the admin
        Event::query()->firstOrCreate(['slug' => 'al-casa'], [
            'name' => 'TIAMO Al Casa',
            'kind' => EventKind::Pickup,
            'location' => 'Oberursel',
            'starts_on' => '2026-12-02',
            'ends_on' => '2027-12-31',
            'is_active' => false,
            'editions' => [MenuEdition::Pizza, MenuEdition::Flammkuchen],
            'accepting_orders' => true,
            'cash_allowed' => true,
            'oven_slots' => 2,
            'minutes_per_bake' => 4,
            'buffer_minutes' => 3,
            'notify_team_by_email' => true,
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
}
