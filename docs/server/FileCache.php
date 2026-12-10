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

        if ($this->read($file, $value)) {
            return $value;
        }

        // Only one request computes a missing value; concurrent requests for
        // the same key wait here and then read the stored result instead of
        // repeating seconds of work on a small CPU.
        $lock = @fopen($file.'.lock', 'c');
        if ($lock !== false) {
            flock($lock, LOCK_EX);
        }

        try {
            if ($this->read($file, $value)) {
                return $value;
            }

            $value = $callback();

            $tmp = $file.'.'.bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, serialize($value)) !== false) {
                @rename($tmp, $file);
            }

            return $value;
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    private function read(string $file, mixed &$value): bool
    {
        if (! is_file($file)) {
            return false;
        }

        $raw = @file_get_contents($file);
        if ($raw === false) {
            return false;
        }

        $value = @unserialize($raw);

        return $value !== false || $raw === serialize(false);
    }

    private function path(string $key): string
    {
        return $this->dir.'/'.sha1($key).'.cache';
    }
}
