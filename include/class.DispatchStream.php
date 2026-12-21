<?php

namespace PozarniPoplach;

/**
 * Helpers for the live dispatch stream (/api/dispatch/stream).
 *
 * The stream only tells the kiosk *that* something changed. The kiosk then
 * loads the full data from /api/dispatch as before, so the stream stays
 * cheap (one lightweight indexed query every few seconds) and all alarm,
 * ad and calendar logic stays in one place.
 */
class DispatchStream
{
    public const DEFAULT_STREAM_SECONDS = 55;
    public const DEFAULT_CHECK_SECONDS = 2;
    public const PING_SECONDS = 20;

    # ...................................................................
    /**
     * Short string describing what the kiosk should show.
     * "alarm:<dispatch id>" while a dispatch is inside the alarm window,
     * otherwise "peacetime".
     */
    public static function stateSignature(?array $last_dispatch, int $now, int $alarm_minutes): string
    {
        if (
            !empty($last_dispatch['id'])
            && isset($last_dispatch['dispatched_at_ts'])
            && $now - (int) $last_dispatch['dispatched_at_ts'] <= $alarm_minutes * 60
        ) {
            return 'alarm:' . (int) $last_dispatch['id'];
        }

        return 'peacetime';
    }

    # ...................................................................
    /** One Server-Sent Events message. */
    public static function formatEvent(string $event, array $data): string
    {
        $event = preg_replace('/[^a-z0-9_-]/i', '', $event);
        return 'event: ' . $event . "\n" . 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
    }

    # ...................................................................
    /** Read an integer setting from the environment, clamped to a safe range. */
    public static function envInt(string $name, int $default, int $min, int $max): int
    {
        $value = getenv($name);
        if ($value === false || $value === '' || !is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    # ...................................................................
    /**
     * Stream is OFF by default (each open stream holds a PHP worker).
     * Turn it on with DISPATCH_STREAM=1 (or true) once the server has enough workers.
     */
    public static function isEnabled(): bool
    {
        $value = getenv('DISPATCH_STREAM');
        return is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
    }
}
