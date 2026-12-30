<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Jours et créneaux de livraison (ou de retrait) que le client peut choisir, à l'heure de Conakry.
 * $config : ['days' => [1, …, 6], 'slots' => [['from' => '09:00', 'to' => '12:00']], 'notice' => 2, 'required' => false]
 * (1 = lundi ; notice = heures avant le début du créneau). Null : la boutique ne propose pas de choix.
 */
class DeliverySlots
{
    public const MAX = 4;

    /** Heures avant le début du créneau => libellé. */
    public const NOTICES = [
        0 => 'Jusqu\'au début du créneau',
        1 => '1 heure avant',
        2 => '2 heures avant',
        4 => '4 heures avant',
        24 => '1 jour avant',
        48 => '2 jours avant',
    ];

    /** Proposé au commerçant la première fois. */
    public const DEFAULT = [
        'days' => [1, 2, 3, 4, 5, 6],
        'slots' => [['from' => '09:00', 'to' => '12:00'], ['from' => '14:00', 'to' => '18:00']],
        'notice' => 2,
        'required' => false,
    ];

    /** Le client voit au plus 7 jours, cherchés dans les 2 semaines à venir. */
    private const DAYS_SHOWN = 7;

    private const LOOK_AHEAD = 14;

    public function __construct(private readonly ?array $config) {}

    public function isSet(): bool
    {
        return $this->config !== null;
    }

    public function isRequired(): bool
    {
        return $this->isSet() && $this->config['required'];
    }

    /** Ce que montre l'écran de réglage : la configuration, ou l'exemple de départ. */
    public function settings(): array
    {
        return $this->config ?? self::DEFAULT;
    }

    /**
     * Les choix encore possibles à $now : [« Demain, jeudi 31 décembre » => ['2026-12-31|09:00|12:00' => « 9 h – 12 h »]].
     *
     * @return array<string, array<string, string>>
     */
    public function options(CarbonImmutable $now): array
    {
        if (! $this->isSet()) {
            return [];
        }
        $now = $now->setTimezone(Period::TZ);
        $earliest = $now->addHours($this->config['notice']);
        $options = [];
        for ($i = 0; $i <= self::LOOK_AHEAD && count($options) < self::DAYS_SHOWN; $i++) {
            $day = $now->startOfDay()->addDays($i);
            if (! in_array($day->dayOfWeekIso, $this->config['days'], true)) {
                continue;
            }
            $date = $day->toDateString();
            $slots = [];
            foreach ($this->config['slots'] as $slot) {
                if ($day->setTimeFromTimeString($slot['from']) >= $earliest) {
                    $slots[$date.'|'.$slot['from'].'|'.$slot['to']] = self::hours($slot['from'], $slot['to']);
                }
            }
            if ($slots) {
                $prefix = [0 => 'Aujourd\'hui, ', 1 => 'Demain, '][$i] ?? '';
                $options[$prefix.($prefix ? self::day($date) : ucfirst(self::day($date)))] = $slots;
            }
        }

        return $options;
    }

    /** Le choix du client, s'il est encore proposé. @return array{deliver_on: string, deliver_from: string, deliver_to: string}|null */
    public function find(string $value, CarbonImmutable $now): ?array
    {
        foreach ($this->options($now) as $slots) {
            if (isset($slots[$value])) {
                return array_combine(['deliver_on', 'deliver_from', 'deliver_to'], explode('|', $value));
            }
        }

        return null;
    }

    /** Règles des champs « jour, de, à » quand le commerçant fixe lui-même le rendez-vous. */
    public static function rules(): array
    {
        return [
            'deliver_on' => ['nullable', 'date_format:Y-m-d'],
            'deliver_from' => ['nullable', 'date_format:H:i'],
            'deliver_to' => ['nullable', 'date_format:H:i'],
        ];
    }

    /** Rendez-vous fixé par le commerçant : un jour à venir, avec ou sans heures. */
    public static function fromInput(array $data): array
    {
        [$on, $from, $to] = [$data['deliver_on'] ?? null, $data['deliver_from'] ?? null, self::closing($data['deliver_to'] ?? null)];
        $today = CarbonImmutable::now(Period::TZ)->startOfDay();
        $error = match (true) {
            ! $on => $from || $to ? 'Choisissez aussi le jour.' : null,
            $on < $today->toDateString() => 'Ce jour est déjà passé.',
            $on > $today->addYear()->toDateString() => 'Choisissez un jour dans l\'année à venir.',
            $to && ! $from => 'Indiquez aussi l\'heure de début.',
            $to && $to <= $from => 'L\'heure de fin doit venir après l\'heure de début.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['deliver_on' => $error]);
        }

        return ['deliver_on' => $on, 'deliver_from' => $from, 'deliver_to' => $to];
    }

    /** Fin à 00:00 = minuit, gardée comme « 24:00 » (même règle que les horaires d'ouverture). */
    public static function closing(?string $time): ?string
    {
        return $time === '00:00' ? '24:00' : $time;
    }

    /** « jeudi 31 décembre, 9 h – 12 h » : une vraie date, juste même lue plus tard. */
    public static function long(string $date, ?string $from, ?string $to): string
    {
        return self::day($date).($from ? ', '.self::hours($from, $to) : '');
    }

    /** « Aujourd'hui 9 h – 12 h », « Demain », « Jeu. 31 déc. 9 h – 12 h » : pour les listes. */
    public static function short(string $date, ?string $from, ?string $to): string
    {
        $today = CarbonImmutable::now(Period::TZ)->startOfDay();
        $day = match ($date) {
            $today->toDateString() => 'Aujourd\'hui',
            $today->addDay()->toDateString() => 'Demain',
            default => ucfirst(CarbonImmutable::parse($date)->locale('fr')->isoFormat('ddd D MMM')),
        };

        return $day.($from ? ' '.self::hours($from, $to) : '');
    }

    /** « 9 h – 12 h », ou « à partir de 9 h » sans heure de fin. */
    public static function hours(string $from, ?string $to): string
    {
        return $to ? OpeningHours::time($from).' – '.OpeningHours::time($to) : 'à partir de '.OpeningHours::time($from);
    }

    private static function day(string $date): string
    {
        return CarbonImmutable::parse($date)->locale('fr')->isoFormat('dddd Do MMMM');
    }
}
