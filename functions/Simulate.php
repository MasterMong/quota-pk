<?php
// จำลองการจัดห้อง (simulate.php): ฟังก์ชันคำนวณล้วน ไม่แตะฐานข้อมูล ไม่พิมพ์ ไม่อ่าน superglobal
// ต้อง require Plan.php (meetsPlan, studentChoices) และ View.php (PLANS_SCIENCE, planRoom) ก่อน

const SIMULATE_METHODS = ['score', 'choice', 'random'];
const SIMULATE_BASES = ['gpax', 'subject'];
const SIMULATE_SPLITS = ['rank', 'mixed', 'spread'];
const SIMULATE_SEATS = 40;       // ต่อห้อง เป็นตัวเลขสมมติ
const SIMULATE_MAX_SEATS = 60;
const SIMULATE_MIN_GROUP = 5;    // กลุ่มเล็กกว่านี้ไม่แสดงค่าเฉลี่ยหรือคะแนนต่ำสุด

// ค่าตั้งจากฟอร์ม ค่าที่ผิด ขาด หรือเป็น array ใช้ค่าเริ่มต้น
function simulateSettings(array $input, array $planCodes): array {
    $pick = fn(string $name, array $allowed) => in_array($input[$name] ?? null, $allowed, true) ? $input[$name] : null;
    $number = function ($value, int $min, int $max, int $default): int {
        if (!is_string($value) || !ctype_digit($value) || strlen($value) > 6) {
            return $default;
        }
        $n = (int)$value;
        return $n >= $min && $n <= $max ? $n : $default;
    };
    $seats = is_array($input['seats'] ?? null) ? $input['seats'] : [];
    $perRoom = [];
    foreach ($planCodes as $code) {
        $perRoom[$code] = $number($seats[$code] ?? null, 0, SIMULATE_MAX_SEATS, SIMULATE_SEATS);
    }
    return [
        'method' => $pick('method', SIMULATE_METHODS) ?? 'score',
        'basis' => $pick('basis', SIMULATE_BASES) ?? 'gpax',
        'split' => $pick('split', SIMULATE_SPLITS) ?? 'mixed',
        'seats' => $perRoom,
        'seed' => $number($input['seed'] ?? null, 1, 999999, 1),
    ];
}

// ห้องของแผนจากชื่อ: "(ห้อง 5-7)" = 3 ห้อง ชื่อที่ไม่มีเลขห้อง = กลุ่มเดียว
function simulateRooms(string $planName): array {
    $room = planRoom($planName);
    if (preg_match('/^ห้อง (\d{1,3})\s*[-–]\s*(\d{1,3})$/u', $room, $m) && $m[1] <= $m[2]) {
        return array_map(fn($n) => 'ห้อง ' . $n, range((int)$m[1], (int)$m[2]));
    }
    return [$room !== '' ? $room : planShortName($planName)];
}

function simulateScore(array $student, string $planCode, string $basis): float {
    if ($basis === 'subject' && in_array($planCode, PLANS_SCIENCE, true)) {
        return round(((float)$student['GPA_MAT'] + (float)$student['GPA_SCI']) / 2, 4);
    }
    return round((float)$student['GPAX'], 4);
}

// คนที่ได้ก่อนอยู่หน้า: คะแนน, GPAX, คณิต, วิทย์ (มากก่อน) แล้วรหัสนักเรียน (น้อยก่อน)
function simulateCompare(array $a, array $b, string $planCode, string $basis): int {
    $key = fn(array $s) => [simulateScore($s, $planCode, $basis), (float)$s['GPAX'], (float)$s['GPA_MAT'], (float)$s['GPA_SCI']];
    return ($key($b) <=> $key($a)) ?: simulateById($a, $b);
}

function simulateById(array $a, array $b): int {
    return strnatcmp((string)$a['student_id'], (string)$b['student_id']) ?: ($a['id'] <=> $b['id']);
}

// อันดับที่นับได้: แผนเปิดรับและผ่านเกณฑ์ เลขอันดับเป็นอันดับเดิมที่นักเรียนเลือก
function simulateChoices(array $student, array $plans): array {
    $choices = [];
    $seen = [];
    foreach (studentChoices($student) as $i => $code) {
        if (!isset($seen[$code]) && isset($plans[$code]) && meetsPlan($student, $plans[$code])) {
            $choices[] = ['plan' => (string)$code, 'rank' => $i + 1];
        }
        $seen[$code] = true;
    }
    return $choices;
}

// คืนค่า [id นักเรียน => ['plan' => รหัสแผน, 'rank' => อันดับที่ได้] หรือ null เมื่อยังไม่ได้ที่นั่ง]
function simulatePlacement(array $students, array $plans, array $capacity, string $method, string $basis, int $seed): array {
    $byId = array_column($students, null, 'id');
    $choices = array_map(fn($s) => simulateChoices($s, $plans), $byId);
    $result = array_fill_keys(array_keys($byId), null);
    $left = [];
    foreach ($plans as $code => $plan) {
        $left[$code] = $capacity[$code] ?? 0;
    }

    if ($method === 'choice') {
        for ($rank = 1; $rank <= MAX_CHOICES; $rank++) {
            $asking = [];
            foreach ($choices as $id => $list) {
                foreach ($list as $choice) {
                    if ($result[$id] === null && $choice['rank'] === $rank) {
                        $asking[$choice['plan']][] = $byId[$id];
                    }
                }
            }
            foreach ($asking as $code => $group) {
                usort($group, fn($a, $b) => simulateCompare($a, $b, (string)$code, $basis));
                foreach (array_slice($group, 0, $left[$code]) as $student) {
                    $result[$student['id']] = ['plan' => (string)$code, 'rank' => $rank];
                    $left[$code]--;
                }
            }
        }
        return $result;
    }

    if ($method === 'random') {
        $order = array_values($byId);
        usort($order, 'simulateById');
        mt_srand($seed);
        shuffle($order);
        foreach ($order as $student) {
            foreach ($choices[$student['id']] as $choice) {
                if ($left[$choice['plan']] > 0) {
                    $result[$student['id']] = $choice;
                    $left[$choice['plan']]--;
                    break;
                }
            }
        }
        return $result;
    }

    // score: นักเรียนขอแผนที่อยากได้ที่สุดที่ยังไม่ถูกปล่อย แผนเก็บคนคะแนนสูงไว้ตามจำนวนที่นั่ง (deferred acceptance)
    $held = [];
    $next = array_fill_keys(array_keys($byId), 0);
    $queue = array_keys($byId);
    while ($queue) {
        $id = array_pop($queue);
        $choice = $choices[$id][$next[$id]++] ?? null;
        if ($choice === null) {
            continue;
        }
        $code = $choice['plan'];
        $held[$code][] = $id;
        $result[$id] = $choice;
        if (count($held[$code]) > $left[$code]) {
            usort($held[$code], fn($a, $b) => simulateCompare($byId[$a], $byId[$b], $code, $basis));
            $out = array_pop($held[$code]);
            $result[$out] = null;
            $queue[] = $out;
        }
    }
    return $result;
}

// จำนวนคนที่ได้อันดับ 1, 2, 3 และช่อง 0 = ยังไม่ได้ที่นั่ง
function simulateCounts(array $placement): array {
    $counts = [1 => 0, 2 => 0, 3 => 0, 0 => 0];
    foreach ($placement as $seat) {
        $counts[$seat['rank'] ?? 0]++;
    }
    return $counts;
}

// เลขห้อง ม.3 จาก "ม.3/12"
function simulateHomeRoom(array $student): int {
    return preg_match('/(\d+)$/', trim((string)$student['room']), $m) ? (int)$m[1] : PHP_INT_MAX;
}

// ลำดับในรายชื่อที่แสดง: ห้อง ม.3 แล้วเลขที่ (ไม่เรียงตามคะแนน)
function simulateListCompare(array $a, array $b): int {
    return (simulateHomeRoom($a) <=> simulateHomeRoom($b))
        ?: ((int)$a['student_number'] <=> (int)$b['student_number'])
        ?: simulateById($a, $b);
}

// แบ่งนักเรียนของแผนลงห้อง ขนาดห้องต่างกันไม่เกิน 1 คน คนที่เกินอยู่ห้องเลขน้อย
function simulateSplit(array $students, array $rooms, string $split, string $planCode, string $basis): array {
    $byScore = fn($a, $b) => simulateCompare($a, $b, $planCode, $basis);
    usort($students, $split === 'spread'
        ? fn($a, $b) => (simulateHomeRoom($a) <=> simulateHomeRoom($b)) ?: $byScore($a, $b)
        : $byScore);

    $count = count($rooms);
    $total = count($students);
    $base = intdiv($total, $count);
    $result = array_fill(0, $count, []);
    if ($split === 'rank') {
        $offset = 0;
        for ($room = 0; $room < $count; $room++) {
            $size = $base + ($room < $total % $count ? 1 : 0);
            $result[$room] = array_slice($students, $offset, $size);
            $offset += $size;
        }
    } else {
        foreach ($students as $i => $student) {
            $round = intdiv($i, $count);
            $room = $i % $count;
            // คละ: สลับไปกลับ รอบสุดท้ายที่ไม่เต็มแจกจากห้องเลขน้อย
            if ($split === 'mixed' && $round % 2 === 1 && $round < $base) {
                $room = $count - 1 - $room;
            }
            $result[$room][] = $student;
        }
    }
    return array_combine($rooms, $result);
}

// ค่าเฉลี่ยและค่าต่ำสุดของกลุ่ม คืน null เมื่อกลุ่มเล็กเกินไป (ไม่ให้เดาเกรดรายคนได้จากกลุ่มเล็ก)
function simulateAverage(array $values): ?float {
    return count($values) < SIMULATE_MIN_GROUP ? null : array_sum($values) / count($values);
}

function simulateLowest(array $values): ?float {
    return count($values) < SIMULATE_MIN_GROUP ? null : min($values);
}
