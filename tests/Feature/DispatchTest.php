<?php

use Janmensik\Jmlib\AppData;
use Janmensik\Jmlib\Database;

beforeEach(function () {
    clearAppData();

    // Create a mock for Database
    $this->db = $this->createMock(Database::class);
    $this->mysqli = new class extends mysqli {
        public function __construct()
        {
        }
        public function real_escape_string(string $string): string
        {
            return addslashes($string);
        }
    };
    $this->db->db = $this->mysqli;
});

test('dispatch returns 401 if unauthorized', function () {
    $_SERVER['HTTP_X_DEVICE_UUID'] = '';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = '';

    $APPD = AppData::getInstance();
    $DB = $this->db;

    include __DIR__ . '/../../view/api/dispatch.php';

    $output = json_decode($APPD->getData('OUTPUT_JSON'), true);

    expect($output['success'])->toBeFalse();
    expect($output['error'])->toBe('Unauthorized');
});

test('dispatch returns peacetime data when no recent dispatch', function () {
    $_SERVER['HTTP_X_DEVICE_UUID'] = 'test-uuid';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = 'test-token';

    $APPD = AppData::getInstance();
    $DB = $this->db;

    $this->db->method('getRow')
        ->willReturnOnConsecutiveCalls(
            [
                'unit_id' => 123,
                'refresh_token_hash' => hash('sha256', 'test-token'),
                'last_seen_ts' => null,
                'ad_probability' => 100,
                'ad_sticky_duration' => 240,
                'current_ad_id' => null,
                'ad_expires_at' => null,
                'calendar_show' => 1
            ], // validateDevice
            false, // getLastDispatch
            ['fullname' => 'Test Unit'], // Fallback unit name
            ['id' => 1, 'status' => 'active', 'target_link' => 'https://example.com'], // getAdData lookup
            false // Modul::get loop end
        );

    $this->db->method('getAllRows')
        ->willReturn(
            [['id' => 1]] // getAdForDevice: random pick list
        );

    $this->db->method('query')->willReturn(true);

    include __DIR__ . '/../../view/api/dispatch.php';

    $output = json_decode($APPD->getData('OUTPUT_JSON'), true);

    expect($output['dispatch_status'])->toBe('peacetime');
    expect($output['unit'])->toBe('Test Unit');
    expect($output)->toHaveKey('ad');
    expect($output['ad'])->not->toBeNull();
    expect($output['ad']['id'])->toBe(1);
    expect($output['calendar_show'])->toBeTrue();
});

test('dispatch returns calendar_show false in peacetime when disabled for device', function () {
    $_SERVER['HTTP_X_DEVICE_UUID'] = 'test-uuid';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = 'test-token';

    $APPD = AppData::getInstance();
    $DB = $this->db;

    $this->db->method('getRow')
        ->willReturnOnConsecutiveCalls(
            [
                'unit_id' => 123,
                'refresh_token_hash' => hash('sha256', 'test-token'),
                'last_seen_ts' => null,
                'ad_probability' => 0,
                'ad_sticky_duration' => 240,
                'current_ad_id' => null,
                'ad_expires_at' => null,
                'calendar_show' => 0
            ], // validateDevice
            false, // getLastDispatch
            ['fullname' => 'Test Unit'] // Fallback unit name
        );

    $this->db->method('query')->willReturn(true);

    include __DIR__ . '/../../view/api/dispatch.php';

    $output = json_decode($APPD->getData('OUTPUT_JSON'), true);

    expect($output['dispatch_status'])->toBe('peacetime');
    expect($output['calendar_show'])->toBeFalse();
});

test('dispatch returns alarm data when recent dispatch exists', function () {
    $_SERVER['HTTP_X_DEVICE_UUID'] = 'test-uuid';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = 'test-token';
    $_ENV['GOOGLE_MAPS_API_KEY'] = 'fake-key';
    $_ENV['MAPBOX_API_KEY'] = 'fake-key';
    putenv('DEFAULT_ALARM_SHOWN=60');

    $APPD = AppData::getInstance();
    $DB = $this->db;

    $recent_ts = time() - 60;

    $this->db->method('getRow')
        ->willReturnOnConsecutiveCalls(
            ['unit_id' => 123, 'refresh_token_hash' => hash('sha256', 'test-token'), 'last_seen_ts' => null], // validateDevice
            [ // getLastDispatch base lookup
                'id' => 456,
                'dispatched_at_ts' => $recent_ts,
                'unit_fullname' => 'Test Unit',
            ],
            [ // getDispatch result inside getDispatch via getId (Modul cache hit or fetch)
                'id' => 456,
                'dispatched_at_ts' => $recent_ts,
                'unit_fullname' => 'Test Unit',
                'event_name' => 'Fire',
                'gps_latitude' => '50.0',
                'gps_longitude' => '14.0',
                'base_latitude' => '50.1',
                'base_longitude' => '14.1'
            ],
            false // Modul::get loop end
        );

    $this->db->method('query')->willReturn(true);

    include __DIR__ . '/../../view/api/dispatch.php';

    $output = json_decode($APPD->getData('OUTPUT_JSON'), true);

    expect($output['dispatch_status'])->toBe('alarm');
    expect($output['event'])->toBe('Fire');
});
