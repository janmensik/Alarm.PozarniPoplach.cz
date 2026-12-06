<?php

use Janmensik\Jmlib\AppData;
use Janmensik\Jmlib\Database;
use PozarniPoplach\DeviceAuth;
use PozarniPoplach\Unit;

require_once __DIR__ . '/../Pest.php';

beforeEach(function () {
    $this->db = $this->createMock(Database::class);
    // Mock the mysqli object for escape string
    $this->mysqli = new class {
        public function real_escape_string(string $string): string {
            return addslashes($string);
        }
    };
    $this->db->db = $this->mysqli;
    $this->appd = clearAppData();

    // Clear credentials
    unset($_SERVER['HTTP_X_DEVICE_UUID']);
    unset($_SERVER['HTTP_X_DEVICE_TOKEN']);

    // Reset global HTTP response code state for CLI environment
    http_response_code(200);
});

test('calendar api returns 401 if unauthorized', function () {
    $this->db->method('getRow')->willReturn(null);
    $DB = $this->db;

    ob_start();
    include __DIR__ . '/../../view/api/calendar.php';
    ob_end_clean();

    expect(http_response_code())->toBe(401);
    $output = json_decode($this->appd->getData('OUTPUT_JSON'), true);
    expect($output['success'])->toBeFalse();
    expect($output['error'])->toBe('Unauthorized');
});

test('calendar api returns calendar events for authorized device', function () {
    $unit_row = ['id' => 1, 'fullname' => 'Test Unit', 'calendar_url' => "BEGIN:VCALENDAR\nVERSION:2.0\nEND:VCALENDAR"];

    // 1. Mock DeviceAuth validation (getRow called in validateDevice)
    $this->db->method('getRow')
        ->willReturnOnConsecutiveCalls(
            ['unit_id' => 1, 'refresh_token_hash' => hash('sha256', 'valid_token'), 'last_seen_ts' => null, 'calendar_show' => 1]
        );

    $this->db->method('query')->willReturn(true);

    $_SERVER['HTTP_X_DEVICE_UUID'] = 'test-uuid';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = 'valid_token';

    $DB = $this->db;

    // Pre-populate the Unit object's Modul cache so getId() returns via the
    // cache branch, bypassing the deprecated `@$data[$this->id_format]`
    // expression in vendor/janmensik/jmlib/src/Modul.php:675.
    // The view checks `if (!isset($Unit))`, so we inject a pre-warmed instance.
    require_once __DIR__ . '/../../include/class.Unit.php';
    $Unit = new Unit($DB);
    $Unit->cache[1] = $unit_row;

    ob_start();
    include __DIR__ . '/../../view/api/calendar.php';
    ob_end_clean();

    expect(http_response_code() === false || http_response_code() === 200)->toBeTrue();
    $output = json_decode($this->appd->getData('OUTPUT_JSON'), true);
    expect($output)->toBeArray();
});

test('calendar api returns 404 if unit has no calendar URL', function () {
    $unit_row = ['id' => 2, 'fullname' => 'Unit Without Calendar', 'calendar_url' => ''];

    $this->db->method('getRow')
        ->willReturnOnConsecutiveCalls(
            ['unit_id' => 2, 'refresh_token_hash' => hash('sha256', 'valid_token'), 'last_seen_ts' => null, 'calendar_show' => 1]
        );

    $this->db->method('query')->willReturn(true);

    $_SERVER['HTTP_X_DEVICE_UUID'] = 'test-uuid-2';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = 'valid_token';

    $DB = $this->db;

    require_once __DIR__ . '/../../include/class.Unit.php';
    $Unit = new Unit($DB);
    $Unit->cache[2] = $unit_row;

    ob_start();
    include __DIR__ . '/../../view/api/calendar.php';
    ob_end_clean();

    expect(http_response_code())->toBe(404);
    $output = json_decode($this->appd->getData('OUTPUT_JSON'), true);
    expect($output['success'])->toBeFalse();
    expect($output['error'])->toBe('No calendar found for this unit');
});

test('calendar api returns 403 if calendar_show is disabled for device', function () {
    $this->db->method('getRow')
        ->willReturnOnConsecutiveCalls(
            ['unit_id' => 3, 'refresh_token_hash' => hash('sha256', 'valid_token'), 'last_seen_ts' => null, 'calendar_show' => 0]
        );

    $this->db->method('query')->willReturn(true);

    $_SERVER['HTTP_X_DEVICE_UUID'] = 'test-uuid-3';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = 'valid_token';

    $DB = $this->db;

    ob_start();
    include __DIR__ . '/../../view/api/calendar.php';
    ob_end_clean();

    expect(http_response_code())->toBe(403);
    $output = json_decode($this->appd->getData('OUTPUT_JSON'), true);
    expect($output['success'])->toBeFalse();
    expect($output['error'])->toBe('Calendar is disabled for this device');
});
