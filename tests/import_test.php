<?php
// ทดสอบการนำเข้านักเรียนด้วยข้อมูลสมมติ: php tests/import_test.php
// ต้องใช้ฐานข้อมูลที่ชื่อลงท้าย _test (ตาราง students จะถูกลบ)
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../functions/Auth.php';
require __DIR__ . '/../functions/Plan.php';

if (!str_ends_with($_ENV['DB_NAME'], '_test')) {
    fwrite(STDERR, "DB_NAME must end with _test\n");
    exit(1);
}

$failed = 0;
$allOutput = '';
function check(string $name, bool $ok): void {
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}

// เลขสมมติ ขึ้นต้นด้วย 0 (เลขประชาชนจริงไม่ขึ้นต้นด้วย 0) แต่เลขตรวจสอบถูกต้อง
function fakeCid(int $n): string {
    $body = '000000' . sprintf('%06d', $n);
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int)$body[$i] * (13 - $i);
    }
    return $body . ((11 - $sum % 11) % 10);
}

// นักเรียน 20 คน 3 ห้อง: คนที่ i%4==0 เกรดไม่ถึงเกณฑ์วิทย์, คนที่ 7 ติด 0, คนที่ 11 ความประพฤติไม่ผ่าน
function fakeData(): array {
    $identity = [];
    $grades = [];
    for ($i = 1; $i <= 20; $i++) {
        $id = (string)(90000 + $i);
        $room = (string)(1 + $i % 3);
        $low = $i % 4 === 0;
        $behavior = $i === 11 ? '0' : '1';
        $clear = $i === 7 ? '0' : '1';
        $arts = $behavior === '1' && $clear === '1';
        $identity[] = ['student_id' => $id, 'citizen_id' => fakeCid($i), 'prefix' => 'เด็กชาย', 'first_name' => 'ทดสอบนำเข้า',
            'last_name' => $i === 2 ? 'ณ สมมติ สามคำ' : "สมมติ$i", 'room' => $room, 'seat_no' => (string)$i];
        $grades[] = ['student_id' => $id, 'room' => $room, 'seat_no' => (string)$i, 'gpa' => $low ? '2.74' : '3.17', 'behavior' => $behavior,
            'no_fail' => $clear, 'mgpa' => '3.33', 'scgpa' => '2.5', 'engpa' => '1.83',
            'sci_result' => $arts && !$low ? 'ผ่าน' : 'ไม่ผ่าน', 'art_result' => $arts ? 'ผ่าน' : 'ไม่ผ่าน'];
    }
    return [$identity, $grades];
}

function csv(array $rows, array $header): string {
    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, $header, ',', '"', '');
    foreach ($rows as $row) {
        fputcsv($handle, array_values($row), ',', '"', '');
    }
    rewind($handle);
    return stream_get_contents($handle);
}

const IDENTITY_COLUMNS = ['student_id', 'citizen_id', 'prefix', 'first_name', 'last_name', 'room', 'seat_no'];
const GRADE_COLUMNS_CSV = ['student_id', 'room', 'seat_no', 'gpa', 'behavior', 'no_fail', 'mgpa', 'scgpa', 'engpa', 'sci_result', 'art_result'];

// ส่ง stdin ให้สคริปต์โดยรันจากโฟลเดอร์อื่น คืนค่า [exit code, ผลลัพธ์]
function run(string $input, array $args): array {
    global $allOutput;
    $process = proc_open(array_merge([PHP_BINARY, __DIR__ . '/../tools/import_students.php'], $args),
        [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes, sys_get_temp_dir());
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $code = proc_close($process);
    $allOutput .= $output;
    return [$code, $output];
}

function import(array $identity, array $grades, string $mode, array $identityHeader = IDENTITY_COLUMNS): array {
    return run("#GRADES\n" . csv($grades, GRADE_COLUMNS_CSV) . "#IDENTITY\n" . csv($identity, $identityHeader), [$mode]);
}

function snapshot(PDO $conn): string {
    return json_encode($conn->query('SELECT * FROM students ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
}

$conn->exec('DELETE FROM students');
[$identity, $grades] = fakeData();

// 1. ทางปกติ
[$code, $out] = import($identity, $grades, '--dry-run');
check('output names the database', str_contains($out, 'database: ' . $_ENV['DB_NAME'] . "\n"));
check('dry run succeeds', $code === 0 && str_contains($out, 'students ready to insert: 20') && str_contains($out, 'DRY RUN'));
check('dry run writes nothing', (int)$conn->query('SELECT COUNT(*) FROM students')->fetchColumn() === 0);
check('clean data has no warnings, nobody zero-filled', !str_contains($out, 'WARNING') && str_contains($out, "zero-filled students: 0\n") && str_contains($out, "consistency skipped: 0\n"));
check('counts: per room, science, arts', str_contains($out, 'per room: ม.3/1=6, ม.3/2=7, ม.3/3=7') && str_contains($out, 'meets science criteria: 13') && str_contains($out, 'meets arts criteria: 18'));
[$code, $first] = import($identity, $grades, '--commit');
check('commit inserts 20', $code === 0 && str_contains($first, 'inserted: 20') && (int)$conn->query('SELECT COUNT(*) FROM students')->fetchColumn() === 20);
$signedIn = Auth($conn, '90002', fakeCid(2));
check('sign-in with student ID and national ID', $signedIn !== null);
check('mapping: name, room, seat, empty plans', $signedIn && $signedIn['name'] === 'เด็กชายทดสอบนำเข้า ณ สมมติ สามคำ' && $signedIn['room'] === 'ม.3/3'
    && $signedIn['student_number'] === '2' && $signedIn['plan'] === '' && $signedIn['plan2'] === '' && $signedIn['plan3'] === '' && $signedIn['assigned_plan'] === '');
check('mapping: grades', $signedIn && (float)$signedIn['GPAX'] === 3.17 && (float)$signedIn['GPA_MAT'] === 3.33 && (float)$signedIn['GPA_SCI'] === 2.5 && (float)$signedIn['GPA_ENG'] === 1.83);
$seven = Auth($conn, '90007', fakeCid(7));
$eleven = Auth($conn, '90011', fakeCid(11));
check('mapping: no_fail 0 becomes GPA_Fail 1, behavior copied', $seven && (int)$seven['GPA_Fail'] === 1 && (int)$seven['behavior_pass'] === 1 && (int)$eleven['GPA_Fail'] === 0 && (int)$eleven['behavior_pass'] === 0);

// 2. ข้อผิดพลาดแต่ละแบบ: ต้อง exit 1 และไม่เปลี่ยนข้อมูล (รันแบบ --commit)
$before = snapshot($conn);
$set = fn(string $file, string $column, string $value) => function (array &$i, array &$g) use ($file, $column, $value) {
    if ($file === 'identity') {
        $i[4][$column] = $value;
    } else {
        $g[4][$column] = $value;
    }
};
$cases = [
    'student_id not 5 digits' => [$set('identity', 'student_id', '123'), 'column student_id'],
    'bad checksum' => [$set('identity', 'citizen_id', substr(fakeCid(5), 0, 12) . ((int)(fakeCid(5)[12] + 1) % 10)), 'column citizen_id'],
    'cid not 13 digits' => [$set('identity', 'citizen_id', '12345'), 'column citizen_id'],
    'empty first name' => [$set('identity', 'first_name', ''), 'column first_name'],
    'empty last name' => [$set('identity', 'last_name', ' '), 'column last_name'],
    'room 14' => [$set('identity', 'room', '14'), 'column room'],
    'seat not a number' => [$set('identity', 'seat_no', 'x'), 'column seat_no'],
    'duplicate in identity' => [function (&$i, &$g) { $i[] = $i[0]; }, 'duplicate student_id'],
    'same cid twice' => [$set('identity', 'citizen_id', fakeCid(1)), 'same as another row'],
    'duplicate in grades' => [function (&$i, &$g) { $g[] = $g[0]; }, 'duplicate student_id'],
    'identity without grades' => [function (&$i, &$g) { array_pop($g); }, 'student 90020: in identity but has no grades'],
    'grades without identity' => [function (&$i, &$g) { array_pop($i); }, 'student 90020: has grades but is not in identity'],
    'gpa above 4' => [$set('grades', 'gpa', '4.5'), 'sheet row 7 (student 90005), column E gpa: invalid value'],
    'gpa not a number' => [$set('grades', 'engpa', 'abc'), 'column AM engpa: invalid value'],
    'gpa negative' => [$set('grades', 'mgpa', '-1'), 'column O mgpa: invalid value'],
    'text in the science grade' => [$set('grades', 'scgpa', 'ติด ร'), 'column AE scgpa: invalid value'],
    'behavior 2' => [$set('grades', 'behavior', '2'), 'column F behavior: invalid value'],
    '#N/A in no_fail' => [$set('grades', 'no_fail', '#N/A'), 'column G no_fail: sheet error'],
    'blank no_fail' => [$set('grades', 'no_fail', ''), 'column G no_fail: blank'],
    'blank seat in sheet' => [$set('grades', 'seat_no', ''), 'column D seat_no: blank'],
    'blank room in sheet' => [$set('grades', 'room', ''), 'column C room: blank'],
    'error in sheet student_id' => [$set('grades', 'student_id', '#N/A'), 'column A student_id: sheet error'],
    'room mismatch' => [$set('grades', 'room', '9'), 'column C room: differs from identity'],
    'columns swapped (national ID in student_id)' => [function (&$i, &$g) { [$i[4]['student_id'], $i[4]['citizen_id']] = [$i[4]['citizen_id'], $i[4]['student_id']]; }, 'column student_id'],
    'empty identity file' => [function (&$i, &$g) { $i = []; }, 'identity: no data rows'],
    'empty grades file' => [function (&$i, &$g) { $g = []; }, 'grades: no data rows'],
];
foreach ($cases as $name => [$break, $expected]) {
    [$i, $g] = fakeData();
    $break($i, $g);
    [$code, $out] = import($i, $g, '--commit');
    check("rejected, nothing written: $name", $code === 1 && str_contains($out, $expected) && snapshot($conn) === $before);
}
[$code, $out] = import($identity, $grades, '--commit', ['student_id', 'cid', 'prefix', 'first_name', 'last_name', 'room', 'seat_no']);
check('rejected, nothing written: wrong header', $code === 1 && str_contains($out, 'header line must be') && snapshot($conn) === $before);
[$code, $out] = import($identity, $grades, '--comit');
check('rejected, nothing written: misspelt option', $code === 1 && str_contains($out, 'Usage:') && snapshot($conn) === $before);

// ส่วน #GRADES / #IDENTITY ขาด ซ้ำ หรือผิดที่
$g = "#GRADES\n" . csv($grades, GRADE_COLUMNS_CSV);
$i = "#IDENTITY\n" . csv($identity, IDENTITY_COLUMNS);
foreach ([
    'no #GRADES section' => $i,
    'no #IDENTITY section' => $g,
    'no markers at all' => csv($identity, IDENTITY_COLUMNS),
    'empty input' => '',
    '#GRADES twice' => $g . $g . $i,
    '#IDENTITY twice' => $g . $i . $i,
    'sections in the wrong order' => $i . $g,
    'text before #GRADES' => "hello\n" . $g . $i,
    'grades file without a final newline glued to #IDENTITY' => rtrim($g, "\n") . $i,
] as $name => $input) {
    [$code, $out] = run($input, ['--commit']);
    check("rejected, nothing written: $name", $code === 1 && str_contains($out, 'ERROR input:') && snapshot($conn) === $before);
}
foreach (['no option' => [], 'both options' => ['--dry-run', '--commit'], 'a file argument' => ['--grades=x.csv', '--commit']] as $name => $args) {
    [$code, $out] = run($g . $i, $args);
    check("rejected, nothing written: $name", $code === 1 && str_contains($out, 'Usage:') && snapshot($conn) === $before);
}

// ไฟล์จาก Excel/sqlite: มี BOM หัวตารางใส่เครื่องหมายคำพูด ขึ้นบรรทัดแบบ CRLF และมีบรรทัดว่างคั่น
$quoted = '"' . implode('","', GRADE_COLUMNS_CSV) . '"';
$messy = "#GRADES\n\xEF\xBB\xBF" . preg_replace('/^.*$/m', $quoted, csv($grades, GRADE_COLUMNS_CSV), 1) . "\n#IDENTITY\n" . csv($identity, IDENTITY_COLUMNS);
[$code, $out] = run(str_replace("\n", "\r\n", $messy), ['--dry-run']);
check('BOM, quoted header, CRLF and a blank line are accepted', $code === 0 && str_contains($out, 'students ready to insert: 20') && !str_contains($out, 'WARNING'));

// คำเตือน (ไม่หยุดการนำเข้า)
[$i, $g] = fakeData();
$g[0]['seat_no'] = '40';
$g[1]['sci_result'] = '#N/A';
$g[2]['art_result'] = '';
$g[3]['room'] = 'ม.3/' . $g[3]['room'];
[$code, $out] = import($i, $g, '--dry-run');
check('seat mismatch and blank result columns only warn', $code === 0 && str_contains($out, 'column D seat_no: differs') && str_contains($out, 'column AR sci_result') && str_contains($out, 'column AT art_result') && str_contains($out, 'warnings above: 3') && str_contains($out, "consistency skipped: 2\n"));

// 5. ผลเทียบกับชีตไม่ตรง
[$i, $g] = fakeData();
$g[0]['sci_result'] = 'ไม่ผ่าน';
$g[6]['art_result'] = 'ผ่าน';
[$code, $out] = import($i, $g, '--dry-run');
check('planted mismatches are reported by student_id', $code === 0 && str_contains($out, 'science (AR): 1 -> 90001') && str_contains($out, 'arts (AT): 1 -> 90007'));

// ผลการเรียนตกค้าง: ช่องว่างหรือ error ของชีตใน E, O, AE, AM, F นับเป็น 0 (ผู้ใช้ตัดสิน 9 ธ.ค.)
[$i, $g] = fakeData();
$g[4]['gpa'] = '#N/A';       // นักเรียน 90005 แถวชีต 7
$g[4]['scgpa'] = '#VALUE!';
$g[4]['mgpa'] = '';
$g[4]['behavior'] = '#REF!';
$g[8]['behavior'] = '';      // 90009 แถวชีต 11: พฤติกรรมอย่างเดียว
$g[12]['engpa'] = '#DIV/0!'; // 90013 แถวชีต 15
[$code, $out] = import($i, $g, '--dry-run');
check('zero-fill: dry run passes, listed by sheet row and column letters only', $code === 0 && str_contains($out, "zero-filled students: 3\n")
    && str_contains($out, "row 7: E, F, O, AE\n") && str_contains($out, "row 11: F\n") && str_contains($out, "row 15: AM\n") && !str_contains($out, 'ERROR'));
[$code, $out] = import($i, $g, '--commit');
check('zero-fill: commit inserts all 20', $code === 0 && str_contains($out, 'inserted: 20') && (int)$conn->query('SELECT COUNT(*) FROM students')->fetchColumn() === 20);
$zero = Auth($conn, '90005', fakeCid(5));
check('zero-fill: grades stored as 0, behavior 0, GPA_Fail 1 (although no_fail says clear)', $zero && (float)$zero['GPAX'] === 0.0 && (float)$zero['GPA_MAT'] === 0.0
    && (float)$zero['GPA_SCI'] === 0.0 && (float)$zero['GPA_ENG'] === 1.83 && (int)$zero['behavior_pass'] === 0 && (int)$zero['GPA_Fail'] === 1);
$onlyBehavior = Auth($conn, '90009', fakeCid(9));
check('zero-fill: behavior only keeps GPA_Fail from no_fail', $onlyBehavior && (int)$onlyBehavior['behavior_pass'] === 0 && (int)$onlyBehavior['GPA_Fail'] === 0 && (float)$onlyBehavior['GPAX'] > 0);
$engOnly = Auth($conn, '90013', fakeCid(13));
check('zero-fill: AM zero makes GPA_Fail 1', $engOnly && (float)$engOnly['GPA_ENG'] === 0.0 && (int)$engOnly['GPA_Fail'] === 1 && (float)$engOnly['GPAX'] > 0);
check('zero-fill: others untouched', (int)$conn->query("SELECT COUNT(*) FROM students WHERE GPAX = 0 OR behavior_pass = 0 OR GPA_ENG = 0")->fetchColumn() === 4);
check('zero-fill: the student meets no plan, so cannot apply', $zero && submitChoices($conn, (int)$zero['id'], ['scimath', 'cpall', 'chinese'], []) === 'เลือกได้เฉพาะแผนการเรียนที่ผ่านเงื่อนไข'
    && studentChoices(getStudent($conn, (int)$zero['id'])) === []);
$conn->exec("UPDATE students SET plan = '', plan2 = '', plan3 = ''");

// 4. รันซ้ำก่อนมีคนสมัคร
[$code, $second] = import($identity, $grades, '--commit');
check('re-run replaces the rows with identical counts', $code === 0 && $second === $first && (int)$conn->query('SELECT COUNT(*) FROM students')->fetchColumn() === 20);

// 3. มีคนสมัครแล้วต้องไม่ยอมนำเข้าทับ
$conn->exec("UPDATE students SET plan = 'scimath' WHERE student_id = '90003'");
$before = snapshot($conn);
[$code, $out] = import($identity, $grades, '--commit');
check('commit refused once someone applied', $code === 1 && str_contains($out, 'REFUSED: 1 student(s)') && snapshot($conn) === $before);

// 7. ผลลัพธ์ทั้งหมดต้องไม่มีเลข 13 หลักหรือชื่อ
check('no 13-digit number in any output', preg_match('/\d{13}/', $allOutput) === 0);
check('no names in any output', !str_contains($allOutput, 'ทดสอบนำเข้า') && !str_contains($allOutput, 'สมมติ'));
check('no grade values in any output', preg_match('/\b(3\.17|3\.33|2\.74|1\.83|4\.5)\b/', $allOutput) === 0);

$conn->exec('DELETE FROM students');
echo $failed ? "$failed FAILED\n" : "PASS\n";
exit($failed ? 1 : 0);
