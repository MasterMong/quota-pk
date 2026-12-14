<?php
// ไม่ใช้ฐานข้อมูล: php tests/rooms_test.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require __DIR__ . '/../functions/Student.php';

$failed = 0;
function check(string $name, bool $ok): void {
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}

$options = roomOptions(['ม.3/10', 'ม.3/2', 'ม.3/13', 'ม.3/2', 'ม.3/1', 'junk', '']);
check('numeric order, no duplicates, other values left out', array_column($options, 'value') === ['1', '2', '10', '13']);
check('labels', array_column($options, 'label') === ['ห้อง 1', 'ห้อง 2', 'ห้อง 10', 'ห้อง 13']);
check('no rooms, empty menu', roomOptions([]) === []);

exit($failed ? 1 : 0);
