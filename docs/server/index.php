<?php

declare(strict_types=1);

/*
 * Chhankitek public API (and local dev router).
 *
 * Production (Render): FrankenPHP serves docs/ and sends only /api/* here
 * (see docs/Caddyfile).
 *
 * Local development, with PHP's built-in server:
 *   php -S localhost:8000 -t docs docs/server/index.php
 * In that mode this file also serves the static site, except server/deploy
 * files, which are never exposed.
 */

use Asorasoft\Chhankitek\Calendar\KhmerLunarDate;
use Asorasoft\Chhankitek\Chhankitek;
use Asorasoft\Chhankitek\Traits\HasKhmerNumberConversion;
use Carbon\CarbonImmutable;
use Playground\FileCache;
use Playground\Observances;
use Playground\RateLimiter;

$docs = dirname(__DIR__);
$root = dirname($docs);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

// ------------------------------------------------- static site (php -S only)
if (! str_starts_with($path, '/api/')) {
    if (preg_match('#^/(server(/|$)|Dockerfile|Caddyfile|render\.ya?ml$|netlify\.toml$|_redirects$)#i', $path)) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        readfile($docs.'/404.html');

        return true;
    }

    $file = realpath($docs.$path);
    if ($file !== false && str_starts_with($file, $docs) && (is_file($file) || is_file($file.'/index.html'))) {
        return false; // let the built-in server stream it
    }
    if (is_file($docs.rtrim($path, '/').'.html')) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($docs.rtrim($path, '/').'.html');

        return true;
    }

    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    readfile($docs.'/404.html');

    return true;
}

// ----------------------------------------------------------------------- API
require $root.'/vendor/autoload.php';
require __DIR__.'/FileCache.php';
require __DIR__.'/RateLimiter.php';
require __DIR__.'/Observances.php';

const MIN_YEAR = 1900;
const MAX_YEAR = 2100;
const MAX_RANGE_DAYS = 62;
const ONE_YEAR = 31536000;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Public API: any website may call it. Safe because there are no cookies,
// sessions or private data involved.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Expose-Headers: X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, Retry-After');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    header('Access-Control-Max-Age: 86400');
    http_response_code(204);
    exit;
}
if ($method !== 'GET' && $method !== 'HEAD') {
    respond(405, ['error' => 'Method not allowed. Use GET.']);
}

// /api/v1/convert is canonical; /api/convert is kept as an alias.
$endpoint = preg_replace('#^/api/(v1/)?#', '', $path);

if ($endpoint === 'health') {
    respond(200, ['status' => 'ok', 'version' => 'v1', 'php' => PHP_VERSION]);
}

$cacheDir = getenv('CHHANKITEK_CACHE_DIR') ?: sys_get_temp_dir().'/chhankitek-cache';
$cache = new FileCache($cacheDir);
$limiter = new RateLimiter($cacheDir.'/ratelimit');
$ip = clientIp();

// General limit: every request counts.
limitOrFail($limiter->hit('ip:'.$ip, envInt('RATE_LIMIT_PER_MINUTE', 60), 60), true);

try {
    match ($endpoint) {
        'convert' => (function () use ($cache, $limiter, $ip) {
            $date = parseDate($_GET['date'] ?? null, 'date');
            guardColdYears([$date->year], $cache, $limiter, $ip);
            respond(200, convert($date, $cache), cacheable: true);
        })(),
        'range' => (function () use ($cache, $limiter, $ip) {
            $from = parseDate($_GET['from'] ?? null, 'from');
            $to = parseDate($_GET['to'] ?? null, 'to');
            guardColdYears(array_unique([$from->year, $to->year]), $cache, $limiter, $ip);
            respond(200, range_($from, $to, $cache), cacheable: true);
        })(),
        'khmer-number' => respond(200, khmerNumber($_GET['value'] ?? null), cacheable: true),
        default => respond(404, ['error' => 'Unknown endpoint.', 'endpoints' => [
            'GET /api/v1/convert?date=YYYY-MM-DD',
            'GET /api/v1/range?from=YYYY-MM-DD&to=YYYY-MM-DD',
            'GET /api/v1/khmer-number?value=2569',
            'GET /api/v1/health',
        ]]),
    };
} catch (InvalidArgumentException $e) {
    respond(422, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[api] '.$e::class.': '.$e->getMessage());
    respond(500, ['error' => 'Conversion failed for this date.']);
}

// ------------------------------------------------------------------- helpers

function respond(int $status, array $body, bool $cacheable = false): never
{
    http_response_code($status);
    // A date always converts the same way, so successful results can be
    // cached by browsers and CDNs for a year. Everything else: never.
    header($cacheable && $status === 200
        ? 'Cache-Control: public, max-age='.ONE_YEAR.', immutable'
        : 'Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function envInt(string $name, int $default): int
{
    $value = getenv($name);

    return $value !== false && ctype_digit($value) ? (int) $value : $default;
}

/**
 * The visitor's IP. Behind a proxy (Render, Cloudflare) REMOTE_ADDR is the
 * proxy, so read X-Forwarded-For counting TRUSTED_PROXY_HOPS entries from the
 * right: entries further left are written by the client and can be faked.
 */
function clientIp(): string
{
    $hops = envInt('TRUSTED_PROXY_HOPS', 0);
    $remote = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

    if ($hops === 0 || empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $remote;
    }

    $chain = array_values(array_filter(array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']))));
    $candidate = $chain[count($chain) - $hops] ?? $chain[0] ?? $remote;

    return filter_var($candidate, FILTER_VALIDATE_IP) ? $candidate : $remote;
}

/** @param array{allowed: bool, limit: int, remaining: int, reset: int} $hit */
function limitOrFail(array $hit, bool $sendHeaders, string $message = 'Too many requests.'): void
{
    if ($sendHeaders) {
        header('X-RateLimit-Limit: '.$hit['limit']);
        header('X-RateLimit-Remaining: '.$hit['remaining']);
        header('X-RateLimit-Reset: '.$hit['reset']);
    }

    if (! $hit['allowed']) {
        header('Retry-After: '.max(1, $hit['reset'] - time()));
        respond(429, ['error' => $message, 'retry_after' => max(1, $hit['reset'] - time())]);
    }
}

/**
 * The first date of a year that is not cached yet costs ~5-10 s of CPU.
 * Those requests get a much stricter budget, per IP and for the whole server.
 *
 * @param  int[]  $years
 */
function guardColdYears(array $years, FileCache $cache, RateLimiter $limiter, string $ip): void
{
    foreach ($years as $year) {
        $jan1 = CarbonImmutable::createFromFormat('!d/m/Y', "1/1/{$year}", 'Asia/Phnom_Penh');
        if ($cache->has("chhakitek_visakha_bochea_{$jan1}")) {
            continue;
        }

        $msg = 'Too many first-time lookups for uncached years. Please retry later.';
        limitOrFail($limiter->hit('cold:'.$ip, envInt('RATE_LIMIT_COLD_PER_HOUR', 10), 3600), false, $msg);
        limitOrFail($limiter->hit('cold:all', envInt('RATE_LIMIT_COLD_GLOBAL_PER_HOUR', 60), 3600), false, $msg);
    }
}

function parseDate(mixed $value, string $field): CarbonImmutable
{
    if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        throw new InvalidArgumentException("`{$field}` must be a date in YYYY-MM-DD format.");
    }

    $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Phnom_Penh');
    if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
        throw new InvalidArgumentException("`{$field}` is not a valid calendar date.");
    }
    if ($date->year < MIN_YEAR || $date->year > MAX_YEAR) {
        throw new InvalidArgumentException('Dates must be between '.MIN_YEAR.' and '.MAX_YEAR.'.');
    }

    return $date;
}

function lunarArray(KhmerLunarDate $lunar): array
{
    return [
        'toString' => $lunar->toString(),
        'getDayOfWeek' => $lunar->getDayOfWeek(),
        'getLunarDay' => $lunar->getLunarDay(),
        'getLunarMonth' => $lunar->getLunarMonth(),
        'getLunarZodiac' => $lunar->getLunarZodiac(),
        'getLunarEra' => $lunar->getLunarEra(),
        'getLunarYear' => $lunar->getLunarYear(),
    ];
}

function convert(CarbonImmutable $date, FileCache $cache): array
{
    $started = hrtime(true);
    $events = (new Observances($cache))->between($date, $date);

    return [
        'date' => $date->format('Y-m-d'),
        'lunar' => lunarArray((new Chhankitek($date, $cache))->formatKhmerDate),
        'events' => $events[$date->format('Y-m-d')],
        'ms' => round((hrtime(true) - $started) / 1e6, 1),
    ];
}

function range_(CarbonImmutable $from, CarbonImmutable $to, FileCache $cache): array
{
    if ($to->lessThan($from)) {
        throw new InvalidArgumentException('`to` must be on or after `from`.');
    }
    $days = (int) $from->diffInDays($to) + 1;
    if ($days > MAX_RANGE_DAYS) {
        throw new InvalidArgumentException('A range can cover at most '.MAX_RANGE_DAYS.' days.');
    }

    $started = hrtime(true);
    $events = (new Observances($cache))->between($from, $to);
    $items = [];
    for ($i = 0; $i < $days; $i++) {
        $d = $from->addDays($i);
        $items[] = [
            'date' => $d->format('Y-m-d'),
            'lunar' => lunarArray((new Chhankitek($d, $cache))->formatKhmerDate),
            'events' => $events[$d->format('Y-m-d')],
        ];
    }

    return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'days' => $items, 'ms' => round((hrtime(true) - $started) / 1e6, 1)];
}

function khmerNumber(mixed $value): array
{
    if (! is_string($value) || $value === '' || strlen($value) > 64 || ! preg_match('/^[0-9\-\/.:, ]+$/', $value)) {
        throw new InvalidArgumentException('`value` must be up to 64 characters of digits and - / . : , or spaces.');
    }

    $converter = new class
    {
        use HasKhmerNumberConversion;
    };

    return ['value' => $value, 'khmer' => $converter->convertToKhmerNumber($value)];
}
