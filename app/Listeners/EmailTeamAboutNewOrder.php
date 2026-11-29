<?php

namespace App\Listeners;

use App\Enums\OrderSource;
use App\Events\OrderQueued;
use App\Mail\NewOrderMail;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Guest orders of events with "notify_team_by_email" go to the team mailbox (e.g. Al Casa).
 */
class EmailTeamAboutNewOrder implements ShouldHandleEventsAfterCommit
{
    public function handle(OrderQueued $event): void
    {
        $order = $event->order;
        $recipient = config('pronto.order_mail.to');

        if ($order->source !== OrderSource::Qr || ! $order->event->notify_team_by_email || blank($recipient)) {
            return;
        }
        if (! $this->isWithinDailyLimit()) {
            Log::warning('Order mail daily limit reached, mail skipped', ['order_id' => $order->id]);

            return;
        }

        // team mails always German
        Mail::to($recipient)->locale('de')->queue(new NewOrderMail($order->id));
    }

    /**
     * Guards the mailbox against loops: counts today's mails, false above the limit.
     */
    private function isWithinDailyLimit(): bool
    {
        $counterKey = 'order-mail-count:'.now()->toDateString();
        Cache::add($counterKey, 0, now()->endOfDay());

        return Cache::increment($counterKey) <= (int) config('pronto.order_mail.daily_limit');
    }
}
