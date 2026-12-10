<?php

declare(strict_types=1);

/*
 * Pre-computes the expensive per-year values (Visakha Bochea, New Year time)
 * so the first visitor of a year doesn't wait ~10 s. Run at image build time:
 *
 *   php docs/server/warm-cache.php 2015 2035
 */

use Asorasoft\Chhankitek\Chhankitek;
use Carbon\CarbonImmutable;
use Playground\FileCache;

require dirname(__DIR__, 2).'/vendor/autoload.php';
require __DIR__.'/FileCache.php';

$from = (int) ($argv[1] ?? date('Y') - 2);
$to = (int) ($argv[2] ?? date('Y') + 2);
$cache = new FileCache(getenv('CHHANKITEK_CACHE_DIR') ?: sys_get_temp_dir().'/chhankitek-cache');

for ($year = $from; $year <= $to; $year++) {
    $t = microtime(true);
    // Two dates per year: one before and one after Khmer New Year / Visakha Bochea.
    foreach (["{$year}-01-01", "{$year}-12-31"] as $day) {
        (new Chhankitek(CarbonImmutable::parse($day, 'Asia/Phnom_Penh'), $cache))->formatKhmerDate;
    }
    fprintf(STDOUT, "warmed %d in %.1fs\n", $year, microtime(true) - $t);
}
