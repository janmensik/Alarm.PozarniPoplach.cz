<?php

require_once __DIR__ . '/../../include/class.DispatchStream.php';

use PozarniPoplach\DispatchStream;

afterEach(function () {
    putenv('DISPATCH_STREAM');
    putenv('DISPATCH_STREAM_SECONDS');
});

test('stateSignature is alarm with id inside the alarm window', function () {
    $now = 1_700_000_000;
    expect(DispatchStream::stateSignature(['id' => 5, 'dispatched_at_ts' => $now - 60], $now, 60))->toBe('alarm:5');
    expect(DispatchStream::stateSignature(['id' => 5, 'dispatched_at_ts' => $now - 3600], $now, 60))->toBe('alarm:5');
});

test('stateSignature is peacetime outside the window or without dispatch', function () {
    $now = 1_700_000_000;
    expect(DispatchStream::stateSignature(['id' => 5, 'dispatched_at_ts' => $now - 3601], $now, 60))->toBe('peacetime');
    expect(DispatchStream::stateSignature(null, $now, 60))->toBe('peacetime');
    expect(DispatchStream::stateSignature(['id' => null], $now, 60))->toBe('peacetime');
});

test('formatEvent builds a valid SSE message', function () {
    expect(DispatchStream::formatEvent('state', ['state' => 'alarm:1']))
        ->toBe("event: state\ndata: {\"state\":\"alarm:1\"}\n\n");
    expect(DispatchStream::formatEvent("bad\nname", []))->toStartWith("event: badname\n");
});

test('envInt clamps and falls back to default', function () {
    putenv('DISPATCH_STREAM_SECONDS=1000');
    expect(DispatchStream::envInt('DISPATCH_STREAM_SECONDS', 55, 10, 300))->toBe(300);
    putenv('DISPATCH_STREAM_SECONDS=abc');
    expect(DispatchStream::envInt('DISPATCH_STREAM_SECONDS', 55, 10, 300))->toBe(55);
    putenv('DISPATCH_STREAM_SECONDS');
    expect(DispatchStream::envInt('DISPATCH_STREAM_SECONDS', 55, 10, 300))->toBe(55);
});

test('stream is disabled by default and only enabled by DISPATCH_STREAM=1/true', function () {
    expect(DispatchStream::isEnabled())->toBeFalse();
    putenv('DISPATCH_STREAM=0');
    expect(DispatchStream::isEnabled())->toBeFalse();
    putenv('DISPATCH_STREAM=1');
    expect(DispatchStream::isEnabled())->toBeTrue();
    putenv('DISPATCH_STREAM=true');
    expect(DispatchStream::isEnabled())->toBeTrue();
});
