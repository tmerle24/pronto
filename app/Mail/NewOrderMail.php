<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class NewOrderMail extends Mailable
{
    use Queueable;

    public function __construct(public readonly int $orderId) {}

    public function envelope(): Envelope
    {
        $order = $this->getOrder();

        return new Envelope(subject: 'Neue Bestellung Nr. '.$order->pickup_number.($order->pickup_at !== null ? ' - Abholung '.$this->getPickupLabel($order) : ''));
    }

    public function content(): Content
    {
        $order = $this->getOrder();

        return new Content(text: 'mail.new-order', with: [
            'order' => $order,
            'pickupLabel' => $order->pickup_at !== null ? $this->getPickupLabel($order) : null,
            'queueUrl' => route('team.queue'),
        ]);
    }

    private function getOrder(): Order
    {
        return Order::query()->with(['items', 'event'])->findOrFail($this->orderId);
    }

    /** Example: "Mi, 2.12., 19:30" - absolute date, the mail may be read later */
    private function getPickupLabel(Order $order): string
    {
        return (string) $order->pickup_at?->isoFormat('dd, D.M., HH:mm');
    }
}
