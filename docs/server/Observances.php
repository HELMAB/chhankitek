<?php

declare(strict_types=1);

namespace Playground;

use Asorasoft\Chhankitek\Calendar\Constant;
use Asorasoft\Chhankitek\Calendar\SoriyatraLerngSak;
use Asorasoft\Chhankitek\Chhankitek;
use Carbon\CarbonImmutable;

/**
 * Khmer observances for the playground calendar, derived from the package:
 *
 * - Khmer New Year: 3 or 4 days from Moha Songkran (package New Year time).
 * - Pchum Ben: Kan Ben runs from 1 រោច ភទ្របទ; Pchum Ben day is the last day
 *   of ភទ្របទ; the public holiday is the day before, that day and the day after.
 * - Thngai Sel (ថ្ងៃសីល): 8 កើត, 15 កើត, 8 រោច and the last day of every month.
 *
 * Lunar day indexes come from Chhankitek::findLunarDate(): 0-14 = 1-15 កើត,
 * 15-29 = 1-15 រោច.
 */
final class Observances
{
    private const EVENTS = [
        'khmer_new_year' => ['km' => 'បុណ្យចូលឆ្នាំខ្មែរ', 'en' => 'Khmer New Year'],
        'pchum_ben' => ['km' => 'ថ្ងៃភ្ជុំបិណ្ឌ', 'en' => 'Pchum Ben'],
        'pchum_ben_holiday' => ['km' => 'ថ្ងៃឈប់សម្រាកបុណ្យភ្ជុំបិណ្ឌ', 'en' => 'Pchum Ben holiday'],
        'kan_ben' => ['km' => 'កាន់បិណ្ឌ', 'en' => 'Kan Ben'],
        'sila' => ['km' => 'ថ្ងៃសីល', 'en' => 'Buddhist holy day (Thngai Sel)'],
    ];

    private const NEW_YEAR_DAYS = [
        ['km' => 'ថ្ងៃមហាសង្រ្កាន្ត', 'en' => 'Moha Songkran'],
        ['km' => 'ថ្ងៃវនបត', 'en' => 'Virak Vanabat'],
        ['km' => 'ថ្ងៃវនបត', 'en' => 'Virak Vanabat'],
        ['km' => 'ថ្ងៃឡើងស័ក', 'en' => 'Vearak Loeng Sak'],
    ];

    private Chhankitek $calendar;

    private int $phatrabot;

    public function __construct(private readonly FileCache $cache)
    {
        $this->calendar = new Chhankitek(CarbonImmutable::create(2000, 1, 1, 0, 0, 0, 'Asia/Phnom_Penh'), $cache);
        $this->phatrabot = (new Constant)->getLunarMonths()['ភទ្របទ'];
    }

    /**
     * @return array<string, list<array{key: string, km: string, en: string}>> events keyed by Y-m-d
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        // One extra day on each side: "last day of the month" and the Pchum Ben
        // holiday both depend on the neighbouring days.
        $lunar = [];
        for ($d = $from->subDays(2); $d->lessThanOrEqualTo($to->addDays(2)); $d = $d->addDay()) {
            $lunar[$d->format('Y-m-d')] = $d->year >= 1900 ? $this->calendar->findLunarDate($d) : null;
        }

        $newYear = [];
        foreach (array_unique([$from->year, $to->year]) as $year) {
            foreach ($this->newYearDays($year) as $date => $i) {
                $newYear[$date] = $i;
            }
        }

        $result = [];
        for ($d = $from; $d->lessThanOrEqualTo($to); $d = $d->addDay()) {
            $key = $d->format('Y-m-d');
            $events = [];

            if (isset($newYear[$key])) {
                $day = self::NEW_YEAR_DAYS[$newYear[$key]];
                $events[] = ['key' => 'khmer_new_year', 'km' => self::EVENTS['khmer_new_year']['km'].' · '.$day['km'], 'en' => self::EVENTS['khmer_new_year']['en'].' · '.$day['en']];
            }

            $today = $lunar[$key];
            $prev = $lunar[$d->subDay()->format('Y-m-d')];
            $next = $lunar[$d->addDay()->format('Y-m-d')];

            if ($today !== null) {
                $isLastOfMonth = $next !== null && $next->getMonth() !== $today->getMonth();
                $isPchum = $today->getMonth() === $this->phatrabot && $isLastOfMonth;
                $dayAfterPchum = $prev !== null && $prev->getMonth() === $this->phatrabot && $prev->getMonth() !== $today->getMonth();
                $dayBeforePchum = $next !== null && $next->getMonth() === $this->phatrabot
                    && ($lunar[$d->addDays(2)->format('Y-m-d')]?->getMonth() ?? $this->phatrabot) !== $this->phatrabot;

                if ($isPchum) {
                    $events[] = $this->event('pchum_ben');
                } elseif ($dayBeforePchum || $dayAfterPchum) {
                    $events[] = $this->event('pchum_ben_holiday');
                }
                if ($today->getMonth() === $this->phatrabot && $today->getDay() >= 15 && ! $isPchum) {
                    $events[] = $this->event('kan_ben');
                }
                if (in_array($today->getDay(), [7, 14, 22], true) || $isLastOfMonth) {
                    $events[] = $this->event('sila');
                }
            }

            $result[$key] = $events;
        }

        return $result;
    }

    /** @return array<string, int> Y-m-d => index of the New Year day (0 = Moha Songkran) */
    private function newYearDays(int $year): array
    {
        return $this->cache->remember("playground_new_year_{$year}", 0, function () use ($year) {
            $start = $this->calendar->getKhmerNewYearDateTime($year)->startOfDay();
            $count = (new SoriyatraLerngSak(($year + 544) - 1182))->getNewYearDaySotins()[0]->getAngsar() === 0 ? 4 : 3;

            $days = [];
            for ($i = 0; $i < $count; $i++) {
                // 3-day years: Songkran, Vanabat, Loeng Sak; 4-day years have two Vanabat days.
                $days[$start->addDays($i)->format('Y-m-d')] = $count === 3 && $i === 2 ? 3 : $i;
            }

            return $days;
        });
    }

    /** @return array{key: string, km: string, en: string} */
    private function event(string $key): array
    {
        return ['key' => $key] + self::EVENTS[$key];
    }
}
