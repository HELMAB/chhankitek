<?php

declare(strict_types=1);

/*
 * Pre-computes calendar data at image build time so visitors don't wait:
 *
 *   php docs/server/warm-cache.php <yearFrom> <yearTo> [<daysFrom> <daysTo>]
 *
 * - Every year in yearFrom..yearTo: the expensive per-year values
 *   (Visakha Bochea, New Year), ~5 s each.
 * - Every single day in daysFrom..daysTo (years), with its observances:
 *   ~0.1 s per day here, but much slower on a small runtime CPU.
 */

use Asorasoft\Chhankitek\Chhankitek;
use Carbon\CarbonImmutable;
use Playground\FileCache;
use Playground\Observances;

require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/FileCache.php';
require __DIR__.'/Observances.php';

$from = (int) ($argv[1] ?? date('Y') - 2);
$to = (int) ($argv[2] ?? date('Y') + 2);
$daysFrom = isset($argv[3]) ? (int) $argv[3] : null;
$daysTo = isset($argv[4]) ? (int) $argv[4] : null;
$cache = new FileCache(getenv('CHHANKITEK_CACHE_DIR') ?: sys_get_temp_dir().'/chhankitek-cache');

for ($year = $from; $year <= $to; $year++) {
    $t = microtime(true);
    // Two dates per year: one before and one after Khmer New Year / Visakha Bochea.
    foreach (["{$year}-01-01", "{$year}-12-31"] as $day) {
        (new Chhankitek(CarbonImmutable::parse($day, 'Asia/Phnom_Penh'), $cache))->formatKhmerDate;
    }
    fprintf(STDOUT, "warmed %d in %.1fs\n", $year, microtime(true) - $t);
}

if ($daysFrom !== null && $daysTo !== null) {
    $observances = new Observances($cache);
    for ($year = $daysFrom; $year <= $daysTo; $year++) {
        $t = microtime(true);
        for ($month = 1; $month <= 12; $month++) {
            $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Phnom_Penh');
            $end = $start->endOfMonth()->startOfDay();
            $observances->between($start, $end);
            for ($d = $start; $d->lessThanOrEqualTo($end); $d = $d->addDay()) {
                (new Chhankitek($d, $cache))->formatKhmerDate;
            }
        }
        fprintf(STDOUT, "warmed every day of %d in %.1fs\n", $year, microtime(true) - $t);
    }
}
