<?php
// ทดสอบกับฐานข้อมูลทดสอบเท่านั้น: php tests/choices_test.php
// โหลด quota.sql ลงฐานข้อมูลที่ชื่อลงท้าย _test ก่อน แล้วตั้ง .env ให้ชี้ไปที่นั่น
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../functions/Plan.php';
require __DIR__ . '/../functions/Setting.php';

if (!str_ends_with($_ENV['DB_NAME'], '_test')) {
    fwrite(STDERR, "DB_NAME must end with _test\n");
    exit(1);
}

$failed = 0;
function check(string $name, bool $ok): void {
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}

function addStudent(PDO $conn, array $grades = []): array {
    $row = array_merge(['GPAX' => 3.5, 'GPA_MAT' => 3.5, 'GPA_SCI' => 3.5, 'GPA_Fail' => 0, 'behavior_pass' => 1], $grades);
    $conn->prepare("INSERT INTO students (student_id, cid, name, student_number, room, plan, GPAX, GPA_MAT, GPA_SCI, GPA_Fail, behavior_pass)
        VALUES ('TEST', 'TEST', 'ทดสอบ อัตโนมัติ', '1', 'ม.3/1', '', ?, ?, ?, ?, ?)")
        ->execute([$row['GPAX'], $row['GPA_MAT'], $row['GPA_SCI'], $row['GPA_Fail'], $row['behavior_pass']]);
    return readStudent($conn, (int)$conn->lastInsertId());
}

function readStudent(PDO $conn, int $id): array {
    $stmt = $conn->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$conn->exec("DELETE FROM students WHERE student_id = 'TEST'");
$plans = array_column(getPlans($conn), null, 'code');
check('7 open plans', count($plans) === 7);

$edge = addStudent($conn, ['GPAX' => 2.75, 'GPA_MAT' => 2.5, 'GPA_SCI' => 2.5]);
check('exactly the minimum passes', meetsPlan($edge, $plans['scimath']));
$low = addStudent($conn, ['GPAX' => 2.74]);
check('just under the minimum fails science', !meetsPlan($low, $plans['scimath']));
check('same student passes rooms 9-12', meetsPlan($low, $plans['artmath']));
$bad = addStudent($conn, ['GPA_Fail' => 1]);
check('outstanding grade fails', !meetsPlan($bad, $plans['cpall']));

$id = (int)$low['id'];
check('no plan rejected', submitChoices($conn, $id, [], []) !== null);
check('4 plans rejected', submitChoices($conn, $id, ['p10sci', 'comai', 'scimath', 'cpall'], []) !== null);
check('duplicate rejected', submitChoices($conn, $id, ['cpall', 'cpall'], []) !== null);
check('unknown plan rejected', submitChoices($conn, $id, ['nope'], []) !== null);
check('non-text plan rejected', submitChoices($conn, $id, [['cpall']], []) !== null);

$conn->exec("INSERT INTO plan_questions (plan_code, question, `order`, required) VALUES ('cpall', 'TEST required', 1, 1)");
$required = (int)$conn->lastInsertId();
check('missing required answer rejected', submitChoices($conn, $id, ['cpall'], []) !== null);
check('nothing saved after rejections', studentChoices(readStudent($conn, $id)) === []);

// นักเรียนที่ไม่ผ่านเกณฑ์ยังสมัครได้ และลำดับต้องคงเดิม
check('ineligible student can apply', submitChoices($conn, $id, ['scimath', 'cpall', 'chinese'], [$required => '1', 999999 => '1']) === null);
check('order kept', studentChoices(readStudent($conn, $id)) === ['scimath', 'cpall', 'chinese']);
$count = $conn->prepare('SELECT COUNT(*) FROM student_question_answers WHERE student_id = ?');
$count->execute([$id]);
check('only answers for chosen plans saved', (int)$count->fetchColumn() === 1);
check('second submit rejected', submitChoices($conn, $id, ['comai'], []) !== null);
check('first submit unchanged', studentChoices(readStudent($conn, $id)) === ['scimath', 'cpall', 'chinese']);
check('one choice is allowed', submitChoices($conn, (int)$edge['id'], ['scimath'], []) === null);

$after = array_column(getPlans($conn), null, 'code');
check('first-choice count', (int)$after['scimath']['num_first'] - (int)$plans['scimath']['num_first'] === 2);
check('all-choice count', (int)$after['chinese']['num_all'] - (int)$plans['chinese']['num_all'] === 1);

$on = ['registration_enabled' => 1, 'registration_start_date' => '2000-01-01 00:00:00', 'registration_end_date' => '2999-01-01 00:00:00'];
check('window open', registrationOpen($on));
check('window disabled', !registrationOpen(['registration_enabled' => 0] + $on));
check('window ended', !registrationOpen(['registration_end_date' => '2001-01-01 00:00:00'] + $on));

$conn->exec("DELETE FROM plan_questions WHERE id = $required");
$conn->exec("DELETE FROM students WHERE student_id = 'TEST'");
echo $failed === 0 ? "PASS\n" : "$failed FAILED\n";
exit($failed === 0 ? 0 : 1);
