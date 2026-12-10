<?php

declare(strict_types=1);

namespace Playground;

use Asorasoft\Chhankitek\Cache\CacheRepository;

/**
 * Persistent file cache for the playground server.
 *
 * The package's default ArrayCache lives only for one request, and a cold
 * conversion costs seconds (Visakha Bochea search), so the playground keeps
 * results on disk between requests.
 *
 * Calendar results are deterministic (a date always converts the same way),
 * so entries never expire: the TTL the package passes is ignored on purpose.
 * Otherwise values pre-computed at build time would silently go cold a year
 * after the image was built.
 */
final class FileCache implements CacheRepository
{
    public function __construct(private readonly string $dir)
    {
        if (! is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    public function has(string $key): bool
    {
        return is_file($this->path($key));
    }

    public function remember(string $key, int $ttl, callable $callback): mixed
    {
        $file = $this->path($key);

        if (is_file($file)) {
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                $value = @unserialize($raw);
                if ($value !== false || $raw === serialize(false)) {
                    return $value;
                }
            }
        }

        $value = $callback();

        $tmp = $file.'.'.bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, serialize($value)) !== false) {
            @rename($tmp, $file);
        }

        return $value;
    }

    private function path(string $key): string
    {
        return $this->dir.'/'.sha1($key).'.cache';
    }
}
