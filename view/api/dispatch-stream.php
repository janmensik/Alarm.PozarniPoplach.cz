<?php

use Janmensik\Jmlib\AppData;

# *******************************************************************
# API: live dispatch stream (Server-Sent Events)
#
# Holds the connection open for DISPATCH_STREAM_SECONDS (default 55 s)
# and checks the unit's last dispatch every DISPATCH_STREAM_CHECK_SECONDS
# (default 2 s). It sends "state" when the alarm/peacetime state changes;
# the kiosk then reloads /api/dispatch. After the time is up it sends "bye"
# and the kiosk reconnects. Regular /api/dispatch polling keeps running as
# a fallback, so if this endpoint fails nothing is lost but speed.
# OFF by default (503) - enable with DISPATCH_STREAM=1.
# *******************************************************************

$APPD = AppData::getInstance();
$APPD->setData('API', true);
$APPD->setData('PAGE', 'alarm');

require_once(__DIR__ . '/../../include/class.Dispatch.php');
require_once(__DIR__ . '/../../include/class.DeviceAuth.php');
require_once(__DIR__ . '/../../include/class.DispatchStream.php');

use PozarniPoplach\DispatchStream;

if (!DispatchStream::isEnabled()) {
    http_response_code(503);
    $APPD->setData('OUTPUT_JSON', json_encode(['success' => false, 'error' => 'Stream disabled'], JSON_UNESCAPED_UNICODE));
    return;
}

if (!isset($Dispatch)) {
    $Dispatch = new \PozarniPoplach\Dispatch($DB);
}
if (!isset($DeviceAuth)) {
    $DeviceAuth = new \PozarniPoplach\DeviceAuth($DB);
}

# ...................................................................
# Access control (same headers as /api/dispatch)
$unit_id = null;
$credentials = $DeviceAuth->getRequestCredentials();
if (!empty($credentials['uuid']) && !empty($credentials['token'])) {
    $unit_id = $DeviceAuth->validateDevice($credentials['uuid'], $credentials['token']);
}

if (empty($unit_id)) {
    http_response_code(401);
    $APPD->setData('OUTPUT_JSON', json_encode(['success' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE));
    return;
}

# *******************************************************************
# STREAM
# *******************************************************************

$stream_seconds = DispatchStream::envInt('DISPATCH_STREAM_SECONDS', DispatchStream::DEFAULT_STREAM_SECONDS, 10, 300);
$check_seconds = DispatchStream::envInt('DISPATCH_STREAM_CHECK_SECONDS', DispatchStream::DEFAULT_CHECK_SECONDS, 1, 30);
$alarm_minutes = DispatchStream::envInt('DEFAULT_ALARM_SHOWN', 60, 1, 24 * 60);

# don't hold the session lock while streaming
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

@set_time_limit($stream_seconds + 15);
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, no-transform');
header('X-Accel-Buffering: no'); // nginx: don't buffer

$send = function (string $chunk): void {
    echo $chunk;
    flush();
};

# padding pushes the first bytes through proxies that buffer small responses
$send(':' . str_repeat(' ', 2048) . "\n" . "retry: 3000\n\n");

$started = time();
$last_signature = null;
$last_ping = $started;

while (true) {
    $now = time();

    $row = $Dispatch->getLastDispatch((int) $unit_id, false);
    $signature = DispatchStream::stateSignature($row, $now, $alarm_minutes);

    if ($signature !== $last_signature) {
        $send(DispatchStream::formatEvent('state', ['state' => $signature, 'ts' => $now]));
        $last_signature = $signature;
        $last_ping = $now;
    } elseif ($now - $last_ping >= DispatchStream::PING_SECONDS) {
        $send(": ping\n\n");
        $last_ping = $now;
    }

    if (connection_aborted() || $now - $started >= $stream_seconds) {
        break;
    }

    sleep($check_seconds);
}

if (!connection_aborted()) {
    $send(DispatchStream::formatEvent('bye', ['reconnect' => true]));
}

exit();
