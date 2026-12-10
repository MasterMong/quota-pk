<?php
// ทดสอบกับฐานข้อมูลทดสอบเท่านั้น: php tests/choices_test.php
// โหลด quota.sql ลงฐานข้อมูลที่ชื่อลงท้าย _test ก่อน แล้วตั้ง .env ให้ชี้ไปที่นั่น
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../functions/Plan.php';
require __DIR__ . '/../functions/Auth.php';
require __DIR__ . '/../functions/Html.php';
require __DIR__ . '/../functions/Setting.php';
require __DIR__ . '/../functions/StaffLogin.php';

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

// เลือกแผนที่ผ่านเกณฑ์ได้ และลำดับต้องคงเดิม
check('student applies to plans it meets', submitChoices($conn, $id, ['artmath', 'cpall', 'chinese'], [$required => '1', 999999 => '1']) === null);
check('order kept', studentChoices(readStudent($conn, $id)) === ['artmath', 'cpall', 'chinese']);
$count = $conn->prepare('SELECT COUNT(*) FROM student_question_answers WHERE student_id = ?');
$count->execute([$id]);
check('only answers for chosen plans saved', (int)$count->fetchColumn() === 1);
check('second submit rejected', submitChoices($conn, $id, ['career'], []) !== null);
check('first submit unchanged', studentChoices(readStudent($conn, $id)) === ['artmath', 'cpall', 'chinese']);
check('one choice is allowed', submitChoices($conn, (int)$edge['id'], ['scimath'], []) === null);

$after = array_column(getPlans($conn), null, 'code');
check('first-choice count', (int)$after['scimath']['num_first'] - (int)$plans['scimath']['num_first'] === 1
    && (int)$after['artmath']['num_first'] - (int)$plans['artmath']['num_first'] === 1);
check('all-choice count', (int)$after['chinese']['num_all'] - (int)$plans['chinese']['num_all'] === 1);

$on = ['registration_enabled' => 1, 'registration_start_date' => '2000-01-01 00:00:00', 'registration_end_date' => '2999-01-01 00:00:00'];
check('window open', registrationOpen($on));
check('window disabled', !registrationOpen(['registration_enabled' => 0] + $on));
check('window ended', !registrationOpen(['registration_end_date' => '2001-01-01 00:00:00'] + $on));

// คำถามของสองแผนต้องถูกบันทึกครบทั้งคู่
$conn->exec("INSERT INTO plan_questions (plan_code, question, `order`, required) VALUES ('chinese', 'TEST second', 1, 1)");
$second = (int)$conn->lastInsertId();
$two = (int)addStudent($conn)['id'];
check('two plans with questions accepted', submitChoices($conn, $two, ['cpall', 'chinese'], [$required => '1', $second => '0']) === null);
$saved = $conn->query("SELECT question_id, answer FROM student_question_answers WHERE student_id = $two")->fetchAll(PDO::FETCH_KEY_PAIR);
check('answers for both plans saved', count($saved) === 2 && (int)$saved[$required] === 1 && (int)$saved[$second] === 0);
$conn->exec("DELETE FROM plan_questions WHERE id IN ($required, $second)");

// เซิร์ฟเวอร์รับเฉพาะแผนที่ผ่านเกณฑ์
$denied = 'เลือกได้เฉพาะแผนการเรียนที่ผ่านเงื่อนไข';
$outstanding = (int)addStudent($conn, ['GPA_Fail' => 1])['id'];
$refused = array_filter(array_keys($plans), fn($code) => submitChoices($conn, $outstanding, [$code], []) === $denied);
check('outstanding grade: all 7 plans rejected', count($refused) === 7 && studentChoices(readStudent($conn, $outstanding)) === []);
$conn->exec("INSERT INTO plan_questions (plan_code, question, `order`, required) VALUES ('artmath', 'TEST mixed', 1, 0)");
$mixed = (int)$conn->lastInsertId();
$lowTwo = (int)addStudent($conn, ['GPAX' => 2.74])['id'];
check('one eligible plus one ineligible rejected', submitChoices($conn, $lowTwo, ['artmath', 'scimath'], [$mixed => '1']) === $denied);
$row = readStudent($conn, $lowTwo);
$count->execute([$lowTwo]);
check('mixed rejection saves no plan and no answer', $row['plan'] === '' && (string)$row['plan2'] === '' && (string)$row['plan3'] === '' && (int)$count->fetchColumn() === 0);
check('the eligible plan alone then saves', submitChoices($conn, $lowTwo, ['artmath'], [$mixed => '1']) === null);
$conn->exec("DELETE FROM plan_questions WHERE id = $mixed");
check('eligible student saves 3 choices', submitChoices($conn, (int)addStudent($conn)['id'], ['p10sci', 'artmath', 'cpall'], []) === null);
$third = (int)addStudent($conn, ['GPAX' => 2.74])['id'];
check('ineligible plan at rank 3 rejected', submitChoices($conn, $third, ['artmath', 'cpall', 'scimath'], []) === $denied && studentChoices(readStudent($conn, $third)) === []);
$behaviour = (int)addStudent($conn, ['behavior_pass' => 0])['id'];
check('behaviour fail rejected', submitChoices($conn, $behaviour, ['cpall'], []) === $denied);

// ฐานข้อมูลที่ plan เป็น NULL (ยังไม่สมัคร) ต้องสมัครได้ครั้งเดียว
$conn->exec('ALTER TABLE students MODIFY plan text COLLATE utf8mb4_unicode_ci NULL');
$null = (int)addStudent($conn)['id'];
$conn->exec("UPDATE students SET plan = NULL WHERE id = $null");
check('NULL plan can apply', submitChoices($conn, $null, ['comai'], []) === null);
check('NULL plan cannot apply twice', submitChoices($conn, $null, ['cpall'], []) !== null);
check('NULL plan first submit kept', studentChoices(readStudent($conn, $null)) === ['comai']);
$conn->exec("DELETE FROM students WHERE student_id = 'TEST'");
$conn->exec('ALTER TABLE students MODIFY plan text COLLATE utf8mb4_unicode_ci NOT NULL');

// เกรดแสดง 2 ตำแหน่งแบบตัดทิ้ง แต่เกณฑ์เทียบกับค่าจริงที่เก็บไว้
check('formatGpa cuts, never rounds', array_map('formatGpa', [2.7499, 2.749999999, 3.16667, 2.3, 3, 0, null]) === ['2.74', '2.74', '3.16', '2.30', '3.00', '0.00', '']);
$short = (int)addStudent($conn, ['GPAX' => 2.7499, 'GPA_MAT' => 2.999, 'GPA_SCI' => 3.16666667])['id'];
$conn->exec("UPDATE students SET GPA_ENG = 1.999, plan = 'scimath' WHERE id = $short");
check('2.7499 does not meet 2.75', !meetsPlan(readStudent($conn, $short), $plans['scimath']));
$profile = (function () use ($conn, $short): string {
    $_SESSION = ['studentId' => $short];
    ob_start();
    include __DIR__ . '/../components/profileInfo.php';
    return ob_get_clean();
})();
check('student pages cut grades', str_contains($profile, '>2.74<') && str_contains($profile, '>2.99<') && str_contains($profile, '>3.16<'));
// หน้าคณะกรรมการ: รันในโปรเซสแยกโดยสร้าง session เจ้าหน้าที่ไว้ก่อน
$committee = function (string $export): string {
    $code = 'chdir($argv[1]); session_start(); $_SESSION["staff"] = time(); session_write_close();'
        . ' $_ENV["STAFF_PASSWORD_HASH"] = "test"; $_GET["export"] = $argv[2]; require "committee.php";';
    $process = proc_open([PHP_BINARY, '-r', $code, '--', dirname(__DIR__), $export], [1 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    proc_close($process);
    return $output;
};
check('committee CSV cuts grades', str_contains($committee('csv'), ',2.74,2.99,3.16,1.99,'));
$table = $committee('');
check('committee table cuts grades', str_contains($table, '<td>2.74</td>') && str_contains($table, '<td>2.99</td>') && str_contains($table, '<td>3.16</td>') && str_contains($table, '<td>1.99</td>'));
$conn->exec("DELETE FROM students WHERE student_id = 'TEST'");

// ลิงก์จาก .env: รับ http(s) ตัวพิมพ์ใดก็ได้ ค่าที่ไม่มี scheme ถือว่าว่าง
require_once __DIR__ . '/../functions/View.php';
$_ENV['FORM_NR011_URL'] = 'HTTPS://example.invalid/form.pdf';
check('env link: upper case HTTPS:// is accepted', envUrl('FORM_NR011_URL') === 'HTTPS://example.invalid/form.pdf');
$_ENV['FORM_NR011_URL'] = 'example.invalid/form.pdf';
check('env link: no scheme means no link', envUrl('FORM_NR011_URL') === '');

// ล็อกการเข้าสู่ระบบเจ้าหน้าที่ (ใช้ไฟล์ตัวนับของการทดสอบเอง และกำหนดเวลาเอง)
$hash = password_hash('right-password-for-test', PASSWORD_BCRYPT, ['cost' => 4]);
$file = tempnam(sys_get_temp_dir(), 'staff');
$try = fn(string $password, int $now) => staffLogin($password, $hash, $file, $now);
$wrong = function (int $times, int $now) use ($try): array {
    $results = [];
    for ($i = 0; $i < $times; $i++) {
        $results[] = $try('nope', $now);
    }
    return $results;
};
check('9 wrong are only wrong', $wrong(9, 1000) === array_fill(0, 9, 'wrong'));
check('success after 9 wrong', $try('right-password-for-test', 1000) === 'ok');
check('success resets the count', $wrong(9, 1000) === array_fill(0, 9, 'wrong'));
check('10th wrong locks', $try('nope', 1000) === 'locked');
check('11th refused with the right password', $try('right-password-for-test', 1001) === 'locked');
check('still locked just before 15 minutes', $try('right-password-for-test', 1899) === 'locked');
check('right password works after 15 minutes', $try('right-password-for-test', 1900) === 'ok');
$wrong(10, 2000);
check('count starts again after a lock ends', $try('nope', 2900) === 'wrong');
unlink($file);
$log = ini_set('error_log', '/dev/null');
check('unwritable counter fails closed', staffLogin('right-password-for-test', $hash, '/no-such-dir/counter.json', 1000) === 'error');
ini_set('error_log', (string)$log);

// คำขอพร้อมกัน 30 รายการ ต้องตรวจรหัสผิดได้ไม่เกิน 10 ครั้ง
$file = tempnam(sys_get_temp_dir(), 'staff');
$code = 'require $argv[1]; echo staffLogin("nope", $argv[2], $argv[3], 1000), PHP_EOL;';
$running = [];
for ($i = 0; $i < 30; $i++) {
    $process = proc_open([PHP_BINARY, '-r', $code, '--', __DIR__ . '/../functions/StaffLogin.php', $hash, $file], [1 => ['pipe', 'w']], $pipes);
    $running[] = [$process, $pipes[1]];
}
$results = [];
foreach ($running as [$process, $out]) {
    $results[] = trim(stream_get_contents($out));
    proc_close($process);
}
$tally = array_count_values($results);
check('parallel guesses: 9 wrong, 21 locked', ($tally['wrong'] ?? 0) === 9 && ($tally['locked'] ?? 0) === 21);
unlink($file);
echo $failed === 0 ? "PASS\n" : "$failed FAILED\n";
exit($failed === 0 ? 0 : 1);
