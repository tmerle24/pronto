Neue Bestellung bei {{ $order->event->name }}

Nummer: {{ $order->pickup_number }} (Code {{ $order->short_code }})
@if ($pickupLabel)
Abholung: {{ $pickupLabel }}
@endif

@foreach ($order->items as $item)
{{ $item->quantity }} x {{ $item->name }}{{ $item->variant ? ' ('.($item->variant->value === 'slice' ? 'Stück' : 'ganz').')' : '' }} - {{ number_format($item->lineTotalCents() / 100, 2, ',', '.') }} €
@endforeach

Summe: {{ number_format($order->total_cents / 100, 2, ',', '.') }} €
Zahlung: {{ $order->isCashOpen() ? 'bar bei Abholung (noch offen)' : 'bezahlt' }}

Küche: {{ $queueUrl }}
