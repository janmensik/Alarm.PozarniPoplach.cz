<?php

use Janmensik\Jmlib\AppData;
use Janmensik\Jmlib\Database;

beforeEach(function () {
    clearAppData();
    $this->db = $this->createMock(Database::class);
    $this->db->db = new class extends mysqli {
        public function __construct()
        {
        }
        public function real_escape_string(string $string): string
        {
            return addslashes($string);
        }
    };
});

beforeEach(function () {
    putenv('DISPATCH_STREAM=1');
});

afterEach(function () {
    putenv('DISPATCH_STREAM');
});

test('dispatch stream returns 401 without valid device credentials', function () {
    $_SERVER['HTTP_X_DEVICE_UUID'] = '';
    $_SERVER['HTTP_X_DEVICE_TOKEN'] = '';

    $APPD = AppData::getInstance();
    $DB = $this->db;

    include __DIR__ . '/../../view/api/dispatch-stream.php';

    expect(http_response_code())->toBe(401);
    $output = json_decode($APPD->getData('OUTPUT_JSON'), true);
    expect($output['success'])->toBeFalse();
    expect($output['error'])->toBe('Unauthorized');
});

test('dispatch stream returns 503 when disabled (default)', function () {
    putenv('DISPATCH_STREAM');

    $APPD = AppData::getInstance();
    $DB = $this->db;

    include __DIR__ . '/../../view/api/dispatch-stream.php';

    expect(http_response_code())->toBe(503);
    $output = json_decode($APPD->getData('OUTPUT_JSON'), true);
    expect($output['error'])->toBe('Stream disabled');
});
