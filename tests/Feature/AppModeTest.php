<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_user_agent_switches_on_the_app_mode(): void
    {
        Event::factory()->create();

        $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 15) TiamoApp/android')
            ->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('isApp', true)
                ->where('brand.website', 'https://www.tiamo-pizza.de'));
    }

    public function test_browsers_get_no_app_mode(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('isApp', false));
    }
}
