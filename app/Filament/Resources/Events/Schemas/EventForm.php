<?php

namespace App\Filament\Resources\Events\Schemas;

use App\Enums\EventKind;
use App\Enums\MenuEdition;
use App\Models\Event;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class EventForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Event')->columns(2)->schema([
                    TextInput::make('name')->label('Name')->required()->maxLength(120)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, callable $set, ?Event $record) => $record === null ? $set('slug', Str::slug((string) $state)) : null),
                    TextInput::make('slug')->label('Kurzname in der Adresse')->required()->alphaDash()->unique(ignoreRecord: true)
                        ->helperText('Gäste-Link: /e/kurzname'),
                    Select::make('kind')->label('Art')->required()->default(EventKind::Market->value)->live()
                        ->options(collect(EventKind::cases())->mapWithKeys(fn (EventKind $k) => [$k->value => $k->label()]))
                        ->helperText('Abholung: Gäste wählen vorab eine Abholzeit (z. B. Al Casa).'),
                    TextInput::make('location')->label('Ort'),
                    CheckboxList::make('editions')->label('Karte')->required()
                        ->options(collect(MenuEdition::cases())->mapWithKeys(fn (MenuEdition $e) => [$e->value => $e->label()]))
                        ->helperText('Beide angehakt: Gäste sehen einen Umschalter.'),
                    DatePicker::make('starts_on')->label('Von')->required(),
                    DatePicker::make('ends_on')->label('Bis')->required()->afterOrEqual('starts_on'),
                    Toggle::make('is_active')->label('Aktiv (es kann nur ein Event aktiv sein)'),
                ]),
                Section::make('Bestellungen')->columns(2)->schema([
                    Toggle::make('accepting_orders')->label('Bestellannahme an')->default(true),
                    Toggle::make('cash_allowed')->label('Bar bei Abholung erlaubt')->default(true),
                    Toggle::make('notify_team_by_email')->label('Neue Bestellungen per E-Mail ans Team')
                        ->helperText('Für Abholung sinnvoll, wenn niemand am Tablet steht.'),
                    TextInput::make('pause_message')->label('Hinweis bei Pause')->maxLength(160)->columnSpanFull(),
                ]),
                Section::make('Abholung')->columns(3)
                    ->visible(fn (Get $get) => self::isPickup($get('kind')))
                    ->schema([
                        TextInput::make('pickup_address')->label('Abholadresse')->required()->maxLength(160)->columnSpanFull(),
                        CheckboxList::make('pickup_weekdays')->label('Abholtage')->required()->columns(7)->columnSpanFull()
                            ->options([1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So']),
                        TextInput::make('pickup_opens_at')->label('Von (Uhrzeit)')->required()->placeholder('18:00')->regex('/^([01]\d|2[0-3]):[0-5]\d$/'),
                        TextInput::make('pickup_closes_at')->label('Bis (Uhrzeit)')->required()->placeholder('21:00')->regex('/^([01]\d|2[0-3]):[0-5]\d$/'),
                        Select::make('pickup_slot_minutes')->label('Zeitfenster')->required()->default(15)
                            ->options([10 => '10 Min', 15 => '15 Min', 20 => '20 Min', 30 => '30 Min']),
                        TextInput::make('pickup_slot_capacity')->label('Pizzen pro Zeitfenster')->numeric()->minValue(1)->maxValue(50)->required()->default(6),
                        TextInput::make('pickup_lead_minutes')->label('Vorlauf (Min)')->numeric()->minValue(0)->maxValue(240)->required()->default(30),
                        TextInput::make('pickup_days_ahead')->label('Tage im Voraus')->numeric()->minValue(0)->maxValue(30)->required()->default(6),
                        Text::make('An Tagen mit einem Markt-Event ist die Abholung automatisch geschlossen.')->columnSpanFull(),
                    ]),
                Section::make('Wartezeit (Startwerte)')->columns(3)->schema([
                    TextInput::make('oven_slots')->label('Ofenplätze')->numeric()->minValue(1)->maxValue(20)->required()->default(2),
                    TextInput::make('minutes_per_bake')->label('Minuten pro Durchgang')->numeric()->minValue(1)->maxValue(30)->required()->default(4),
                    TextInput::make('buffer_minutes')->label('Puffer (Min)')->numeric()->minValue(0)->maxValue(30)->required()->default(3),
                    Text::make('Ab 5 gemessenen Bestellungen lernt das System die echte Backzeit.')->columnSpanFull(),
                ]),
            ]);
    }

    private static function isPickup(mixed $kind): bool
    {
        return ($kind instanceof EventKind ? $kind : EventKind::tryFrom((string) $kind)) === EventKind::Pickup;
    }
}
