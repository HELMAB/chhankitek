<?php

declare(strict_types=1);

namespace Playground;

/**
 * Fixed-window rate limiter backed by small files (shared by all PHP threads).
 */
final class RateLimiter
{
    public function __construct(private readonly string $dir)
    {
        if (! is_dir($this->dir)) {
            @mkdir($this->dir, 0775, true);
        }
    }

    /**
     * Count one hit for $key in a window of $seconds.
     *
     * @return array{allowed: bool, limit: int, remaining: int, reset: int}
     */
    public function hit(string $key, int $limit, int $seconds): array
    {
        $window = intdiv(time(), $seconds);
        $reset = ($window + 1) * $seconds;
        $file = $this->dir.'/'.sha1($key.'|'.$seconds.'|'.$window);

        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            // Fail open: a broken limiter must not take the API down.
            return ['allowed' => true, 'limit' => $limit, 'remaining' => $limit, 'reset' => $reset];
        }

        flock($fh, LOCK_EX);
        $count = (int) stream_get_contents($fh) + 1;
        if ($count <= $limit) {
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) $count);
        }
        flock($fh, LOCK_UN);
        fclose($fh);

        if (random_int(1, 200) === 1) {
            $this->purge();
        }

        return ['allowed' => $count <= $limit, 'limit' => $limit, 'remaining' => max(0, $limit - $count), 'reset' => $reset];
    }

    /** Remove counters from windows that ended more than a day ago. */
    private function purge(): void
    {
        foreach (glob($this->dir.'/*') ?: [] as $file) {
            if (@filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }
}
