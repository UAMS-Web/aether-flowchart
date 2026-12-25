<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;
use Throwable;
use UAMSWeb\Aether\Flowchart\Model\Flowchart;

/**
 * A flowchart's chart as the page prints it: an `img` source, drawn once per steps and layout version.
 *
 * The chart is decorative, since the list beside it carries every step, so a
 * chart that cannot be drawn, or one too large to send, leaves the page with
 * the text version alone and a warning in the application log.
 */
final class Chart
{
    /**
     * The largest drawing the page sends, in bytes.
     */
    public const int MAX_BYTES = 200 * 1024;

    /**
     * The chart as a `data:image/svg+xml;base64` URI, or null when the page shows the text version alone.
     *
     * The drawing is cached under `ChartSvg::cacheKey()` of the stored steps'
     * fingerprint, so an unchanged flowchart is drawn once per layout version. A
     * drawing over `MAX_BYTES` is cached as an empty string, so it is not drawn
     * again on every page; a drawing that fails is not cached, so the next page
     * tries again.
     *
     * @param  Flowchart  $flowchart  The sanitized flowchart, which passes the checks.
     * @param  mixed  $steps  The steps as the field stores them, which the cache key is the fingerprint of.
     * @param  Repository  $cache  The application cache.
     * @param  LoggerInterface  $logger  The application log, for a chart that is not shown.
     * @param  ?Closure(Flowchart): string  $draw  The drawing routine; `ChartSvg::draw()` when null.
     * @param  int  $version  The layout version the key names.
     * @return ?string The URI, or null.
     */
    public static function uri(Flowchart $flowchart, mixed $steps, Repository $cache, LoggerInterface $logger, ?Closure $draw = null, int $version = ChartSvg::LAYOUT_VERSION): ?string
    {
        // Draw the chart on a miss, and keep it, or the mark of one too large, under the key
        $key = ChartSvg::cacheKey(Fingerprint::of($steps), $version);
        $svg = $cache->get($key);
        if (! is_string($svg)) {
            try {
                $svg = ($draw ?? ChartSvg::draw(...))($flowchart);
            } catch (Throwable $error) {
                // Any failure of the drawing leaves the text version, which carries every step
                $logger->warning('The flowchart chart could not be drawn, so the page shows the text version alone.', ['key' => $key, 'error' => $error->getMessage()]);

                return null;
            }

            if (strlen($svg) > self::MAX_BYTES) {
                $logger->warning('The flowchart chart is too large to send, so the page shows the text version alone.', ['key' => $key, 'bytes' => strlen($svg), 'limit' => self::MAX_BYTES]);
                $svg = '';
            }

            $cache->forever($key, $svg);
        }

        return $svg === '' ? null : 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
