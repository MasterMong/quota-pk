<?php
// นำเข้านักเรียน ม.3 ของปีนี้ ใช้จาก command line เท่านั้น
//   php tools/import_students.php --dry-run|--commit
// รับข้อมูลทั้งสองชุดทาง stdin เท่านั้น (ไม่อ่านไฟล์): บรรทัด #GRADES ตามด้วย CSV ผลการเรียน แล้วบรรทัด #IDENTITY ตามด้วย CSV ข้อมูลตัวตน
// ผลลัพธ์บนจอต้องไม่มีเลขประชาชน ชื่อ หรือเกรด
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

// config/db.php ใช้ die() เมื่อต่อฐานข้อมูลไม่ได้ ซึ่งได้ exit code 0 จึงบังคับให้เป็น 1
$finished = false;
register_shutdown_function(function () use (&$finished) {
    if (!$finished) {
        exit(1);
    }
});
// ข้อความ error ของฐานข้อมูลอาจมีข้อมูลนักเรียนติดมา จึงพิมพ์แค่รหัส
set_exception_handler(function (Throwable $e) {
    echo 'FAILED: ' . get_class($e) . ' ' . $e->getCode() . ", nothing written\n";
    exit(1);
});

const IDENTITY_HEADER = ['student_id', 'citizen_id', 'prefix', 'first_name', 'last_name', 'room', 'seat_no'];
// ชื่อคอลัมน์ใน CSV => คอลัมน์ในชีตของโรงเรียน
const GRADE_COLUMNS = ['student_id' => 'A', 'room' => 'C', 'seat_no' => 'D', 'gpa' => 'E', 'behavior' => 'F', 'no_fail' => 'G',
    'mgpa' => 'O', 'scgpa' => 'AE', 'engpa' => 'AM', 'sci_result' => 'AR', 'art_result' => 'AT'];
// ช่องเกรดว่างหรือเป็น error ของชีต (นักเรียนมีผลการเรียนตกค้าง) นับเป็น 0 ตามที่ผู้ใช้ตัดสิน
const ZERO_FILL = ['gpa', 'behavior', 'mgpa', 'scgpa', 'engpa'];
const RESULT_PLANS = ['sci_result' => ['p10sci', 'comai', 'scimath'], 'art_result' => ['artmath', 'chinese', 'career', 'cpall']];

// แยก stdin เป็นสองส่วน คืนค่า ['#GRADES' => ระเบียน CSV, '#IDENTITY' => ระเบียน CSV] หรือ null ถ้าเครื่องหมายขาด ซ้ำ หรือสลับ
function readSections(string $text): ?array {
    $handle = fopen('php://memory', 'r+');
    fwrite($handle, preg_replace('/^\xEF\xBB\xBF/m', '', $text));
    rewind($handle);
    $sections = [];
    $current = null;
    while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
        $cells = array_map(fn($cell) => trim((string)$cell), $cells);
        if (count($cells) === 1 && ($cells[0] === '#GRADES' || $cells[0] === '#IDENTITY')) {
            if (isset($sections[$cells[0]])) {
                return null;
            }
            $current = $cells[0];
            $sections[$current] = [];
        } elseif ($current === null) {
            return null;
        } else {
            $sections[$current][] = $cells;
        }
    }
    return array_keys($sections) === ['#GRADES', '#IDENTITY'] ? $sections : null;
}

// คืนค่า [ลำดับแถวข้อมูล (เริ่มที่ 1) => แถว]
function readCsv(array $records, array $header, string $label, array &$errors): array {
    if (($records[0] ?? null) !== $header) {
        $errors[] = "$label: the header line must be " . implode(',', $header);
        return [];
    }
    $rows = [];
    foreach (array_slice($records, 1, null, true) as $n => $cells) {
        if (implode('', $cells) === '') {
            continue;
        }
        if (count($cells) !== count($header)) {
            $errors[] = "$label data row $n: wrong number of columns";
            continue;
        }
        $rows[$n] = array_combine($header, $cells);
    }
    if (!$rows) {
        $errors[] = "$label: no data rows";
    }
    return $rows;
}

function isStudentId(string $value): bool {
    return preg_match('/^\d{5}$/D', $value) === 1;
}

function validCid(string $cid): bool {
    if (preg_match('/^\d{13}$/D', $cid) !== 1) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int)$cid[$i] * (13 - $i);
    }
    return (11 - $sum % 11) % 10 === (int)$cid[12];
}

// ห้อง 1-13 รับทั้ง "5" และ "ม.3/5"
function roomNumber(string $value): ?int {
    if (preg_match('#^(?:ม\.3/)?(\d{1,2})$#uD', $value, $match) !== 1) {
        return null;
    }
    $room = (int)$match[1];
    return $room >= 1 && $room <= 13 ? $room : null;
}

function isBlankOrSheetError(string $value): bool {
    return $value === '' || $value[0] === '#';
}

if (count($argv) !== 2 || ($argv[1] !== '--dry-run' && $argv[1] !== '--commit')) {
    echo "Usage: { echo '#GRADES'; cat grades.csv; echo; echo '#IDENTITY'; <identity export>; } | php tools/import_students.php --dry-run|--commit\n";
    exit(1);
}
$commit = $argv[1] === '--commit';

$sections = readSections((string)stream_get_contents(STDIN));
if ($sections === null) {
    echo "ERROR input: stdin must be a line #GRADES, the grades CSV, a line #IDENTITY, the identity CSV (each section once)\n";
    echo "FAILED: 1 error(s), nothing written\n";
    exit(1);
}

$errors = [];
$warnings = [];

// ตรวจข้อมูลตัวตน (พิมพ์รหัสนักเรียนเฉพาะเมื่อเป็นเลข 5 หลัก กันกรณีคอลัมน์สลับแล้วเลขประชาชนหลุดออกจอ)
$identity = [];
$cids = [];
foreach (readCsv($sections['#IDENTITY'], IDENTITY_HEADER, 'identity', $errors) as $n => $row) {
    $id = $row['student_id'];
    $at = 'identity data row ' . $n . (isStudentId($id) ? " (student $id)" : '');
    $checks = [
        'student_id' => isStudentId($id),
        'citizen_id' => validCid($row['citizen_id']),
        'prefix' => preg_match('//u', $row['prefix']) === 1,
        'first_name' => $row['first_name'] !== '' && preg_match('//u', $row['first_name']) === 1,
        'last_name' => $row['last_name'] !== '' && preg_match('//u', $row['last_name']) === 1,
        'room' => preg_match('/^([1-9]|1[0-3])$/D', $row['room']) === 1,
        'seat_no' => preg_match('/^\d+$/D', $row['seat_no']) === 1,
    ];
    foreach (array_keys($checks, false, true) as $column) {
        $errors[] = "$at, column $column: invalid or blank";
    }
    if ($checks['citizen_id']) {
        if (isset($cids[$row['citizen_id']])) {
            $errors[] = "$at, column citizen_id: same as another row";
        }
        $cids[$row['citizen_id']] = true;
    }
    if ($checks['student_id']) {
        if (isset($identity[$id])) {
            $errors[] = "$at: duplicate student_id";
        }
        $identity[$id] = $row;
    }
}

// ตรวจผลการเรียนจากชีต (ชีตมีหัวตาราง 2 แถว แถวข้อมูลที่ 1 จึงเป็นแถวที่ 3)
$grades = [];
$zeroFilled = [];
foreach (readCsv($sections['#GRADES'], array_keys(GRADE_COLUMNS), 'grades', $errors) as $n => $row) {
    $id = $row['student_id'];
    $at = 'grades sheet row ' . ($n + 2) . (isStudentId($id) ? " (student $id)" : '');
    $zeroCells = [];
    foreach (GRADE_COLUMNS as $name => $letter) {
        $value = $row[$name];
        if (in_array($name, ZERO_FILL, true) && isBlankOrSheetError($value)) {
            $row[$name] = $value = '0';
            $zeroCells[] = $letter;
        }
        if (isset(RESULT_PLANS[$name])) {
            if (isBlankOrSheetError($value)) {
                $warnings[] = "$at, column $letter $name: blank or sheet error, not compared";
            }
            continue;
        }
        $number = is_numeric($value) ? (float)$value : null;
        $ok = match ($name) {
            'student_id' => isStudentId($value),
            'room' => roomNumber($value) !== null,
            'seat_no' => preg_match('/^\d+$/D', $value) === 1,
            'behavior', 'no_fail' => $number === 0.0 || $number === 1.0,
            default => $number !== null && $number >= 0 && $number <= 4,
        };
        if (!$ok) {
            $problem = $value === '' ? 'blank' : ($value[0] === '#' ? 'sheet error' : 'invalid value');
            $errors[] = "$at, column $letter $name: $problem";
        }
    }
    if ($zeroCells) {
        $zeroFilled[$n + 2] = $zeroCells;
    }
    if (isStudentId($id)) {
        if (isset($grades[$id])) {
            $errors[] = "$at: duplicate student_id";
        }
        $grades[$id] = $row + ['at' => $at, 'zero' => $zeroCells];
    }
}

// จับคู่สองแหล่ง
if ($identity && $grades) {
    foreach (array_keys(array_diff_key($identity, $grades)) as $id) {
        $errors[] = "student $id: in identity but has no grades";
    }
    foreach (array_keys(array_diff_key($grades, $identity)) as $id) {
        $errors[] = "student $id: has grades but is not in identity";
    }
}
foreach (array_intersect_key($grades, $identity) as $id => $grade) {
    $room = roomNumber($grade['room']);
    if ($room !== null && $room !== (int)$identity[$id]['room']) {
        $errors[] = "{$grade['at']}, column C room: differs from identity";
    }
    if ((int)$grade['seat_no'] !== (int)$identity[$id]['seat_no']) {
        $warnings[] = "{$grade['at']}, column D seat_no: differs from identity (identity is used)";
    }
}

foreach ($warnings as $warning) {
    echo "WARNING $warning\n";
}
echo 'zero-filled students: ' . count($zeroFilled) . "\n";
foreach ($zeroFilled as $sheetRow => $letters) {
    echo "row $sheetRow: " . implode(', ', $letters) . "\n";
}
if ($errors) {
    foreach ($errors as $error) {
        echo "ERROR $error\n";
    }
    echo 'FAILED: ' . count($errors) . " error(s), nothing written\n";
    exit(1);
}

require __DIR__ . '/../config/db.php';
require __DIR__ . '/../functions/Plan.php';

// ให้ผู้รันเห็นว่ากำลังจะเขียนลงฐานข้อมูลไหน ก่อนสั่ง --commit
echo 'database: ' . $conn->query('SELECT DATABASE()')->fetchColumn() . "\n";

$plans = array_column(getPlans($conn), null, 'code');
foreach (array_merge(...array_values(RESULT_PLANS)) as $code) {
    if (!isset($plans[$code])) {
        echo "FAILED: plan $code is not open in this database (load quota.sql and the migration), nothing written\n";
        exit(1);
    }
}

$students = [];
$rooms = [];
$meets = ['sci_result' => 0, 'art_result' => 0];
$mismatches = ['sci_result' => [], 'art_result' => []];
$skipped = [];
foreach ($identity as $id => $who) {
    $grade = $grades[$id];
    $student = [
        'student_id' => (string)$id,
        'cid' => $who['citizen_id'],
        'name' => trim($who['prefix'] . $who['first_name'] . ' ' . $who['last_name']),
        'student_number' => (string)(int)$who['seat_no'],
        'room' => 'ม.3/' . (int)$who['room'],
        'GPAX' => $grade['gpa'],
        'GPA_MAT' => $grade['mgpa'],
        'GPA_SCI' => $grade['scgpa'],
        'GPA_ENG' => $grade['engpa'],
        // ช่องเกรดใดเป็น 0 เพราะไม่มีผล (ไม่นับพฤติกรรม) ถือว่ามีผลการเรียนตกค้าง
        'GPA_Fail' => array_diff($grade['zero'], ['F']) ? 1 : 1 - (int)(float)$grade['no_fail'],
        'behavior_pass' => (int)(float)$grade['behavior'],
    ];
    $students[] = $student;
    $rooms[(int)$who['room']] = ($rooms[(int)$who['room']] ?? 0) + 1;

    // คอลัมน์ FLOAT ของ MySQL ส่งค่ากลับมา 6 หลักนัยสำคัญ ตรวจด้วยค่าเดียวกับที่หน้าเว็บจะเห็น
    $stored = $student;
    foreach (['GPAX', 'GPA_MAT', 'GPA_SCI'] as $field) {
        $stored[$field] = (float)sprintf('%.6g', $student[$field]);
    }
    foreach (RESULT_PLANS as $column => $codes) {
        $passes = true;
        foreach ($codes as $code) {
            $passes = $passes && meetsPlan($stored, $plans[$code]);
        }
        $meets[$column] += $passes ? 1 : 0;
        if (isBlankOrSheetError($grade[$column])) {
            $skipped[$id] = true;
        }
        if (!isBlankOrSheetError($grade[$column]) && $passes !== ($grade[$column] === 'ผ่าน')) {
            $mismatches[$column][] = $id;
        }
    }
}

if ($commit) {
    $conn->beginTransaction();
    // FOR UPDATE กันไม่ให้มีคนสมัครแทรกระหว่างตรวจกับลบ
    $applied = (int)$conn->query("SELECT COUNT(*) FROM students WHERE COALESCE(plan,'') <> '' FOR UPDATE")->fetchColumn();
    if ($applied > 0) {
        $conn->rollBack();
        echo "REFUSED: $applied student(s) in this database already applied, nothing written\n";
        exit(1);
    }
    $conn->exec('DELETE FROM students');
    $columns = array_keys($students[0]);
    $insert = $conn->prepare('INSERT INTO students (' . implode(', ', $columns) . ", plan, plan2, plan3, assigned_plan)
        VALUES (" . str_repeat('?, ', count($columns)) . "'', '', '', '')");
    foreach ($students as $student) {
        $insert->execute(array_values($student));
    }
    $conn->commit();
}

ksort($rooms);
echo ($commit ? 'inserted: ' : 'students ready to insert: ') . count($students) . "\n";
echo 'per room: ' . implode(', ', array_map(fn($room, $count) => "ม.3/$room=$count", array_keys($rooms), $rooms)) . "\n";
echo "meets science criteria: {$meets['sci_result']}\n";
echo "meets arts criteria: {$meets['art_result']}\n";
foreach (['sci_result' => 'science (AR)', 'art_result' => 'arts (AT)'] as $column => $label) {
    $count = count($mismatches[$column]);
    echo ($count ? 'WARNING ' : '') . "differs from the sheet, $label: $count" . ($count ? ' -> ' . implode(' ', $mismatches[$column]) : '') . "\n";
}
echo 'consistency skipped: ' . count($skipped) . "\n";
echo 'warnings above: ' . count($warnings) . "\n";
echo $commit ? "DONE: committed\n" : "DRY RUN: nothing written\n";
$finished = true;
