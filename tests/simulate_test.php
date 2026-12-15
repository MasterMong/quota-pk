<?php
// ไม่ใช้ฐานข้อมูล: php tests/simulate_test.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require __DIR__ . '/../functions/Plan.php';
require __DIR__ . '/../functions/View.php';
require __DIR__ . '/../functions/Simulate.php';

$failed = 0;
function check(string $name, bool $ok): void {
    global $failed;
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    $failed += $ok ? 0 : 1;
}

function plan(float $min = 0): array {
    return ['min_GPAX' => $min, 'min_GPA_MAT' => 0, 'min_GPA_SCI' => 0];
}

function student(int $id, float $gpax, array $choices, array $extra = []): array {
    return array_merge([
        'id' => $id, 'student_id' => sprintf('S%04d', $id), 'room' => 'ม.3/' . ($id % 9 + 1), 'student_number' => (string)($id % 40 + 1),
        'GPAX' => $gpax, 'GPA_MAT' => $gpax, 'GPA_SCI' => $gpax, 'GPA_Fail' => 0, 'behavior_pass' => 1,
        'plan' => $choices[0] ?? '', 'plan2' => $choices[1] ?? '', 'plan3' => $choices[2] ?? '',
    ], $extra);
}

function seatOf(array $placement, int $id): ?string {
    return $placement[$id]['plan'] ?? null;
}

// C1 ตัวอย่างคำนวณมือ
$plans = ['a' => plan(), 'b' => plan()];
$one = ['a' => 1, 'b' => 1];
$three = [student(1, 4.00, ['a']), student(2, 3.80, ['a', 'b']), student(3, 3.00, ['b'])];
$r = simulatePlacement($three, $plans, $one, 'score', 'gpax', 1);
check('C1 score', [seatOf($r, 1), seatOf($r, 2), seatOf($r, 3)] === ['a', 'b', null]);
$r = simulatePlacement($three, $plans, $one, 'choice', 'gpax', 1);
check('C1 choice', [seatOf($r, 1), seatOf($r, 2), seatOf($r, 3)] === ['a', null, 'b']);

// C2 คนถูกเบียดออกเมื่อแผนวิทย์ใช้คะแนนคณิต-วิทย์
$plans = ['p10sci' => plan(), 'artmath' => plan()];
$xyz = [
    student(1, 3.50, ['artmath', 'p10sci'], ['GPA_MAT' => 3.0, 'GPA_SCI' => 3.0]),
    student(2, 3.00, ['artmath', 'p10sci'], ['GPA_MAT' => 3.5, 'GPA_SCI' => 3.5]),
    student(3, 3.10, ['p10sci'], ['GPA_MAT' => 3.2, 'GPA_SCI' => 3.2]),
];
$r = simulatePlacement($xyz, $plans, ['p10sci' => 1, 'artmath' => 1], 'score', 'subject', 1);
check('C2 displacement', [seatOf($r, 1), seatOf($r, 2), seatOf($r, 3)] === ['artmath', 'p10sci', null]);

// C3 ข้อมูลสุ่ม 500 คน
mt_srand(20261215);
$plans = ['p10sci' => plan(2.75), 'comai' => plan(2.75), 'scimath' => plan(2.5), 'artmath' => plan(), 'chinese' => plan(), 'cpall' => plan()];
$capacity = ['p10sci' => 30, 'comai' => 30, 'scimath' => 90, 'artmath' => 25, 'chinese' => 40, 'cpall' => 35];
$many = [];
for ($i = 1; $i <= 500; $i++) {
    $codes = array_keys($plans);
    shuffle($codes);
    $grade = fn() => mt_rand(150, 400) / 100;
    $many[] = student($i, $grade(), array_slice($codes, 0, mt_rand(1, 3)), ['GPA_MAT' => $grade(), 'GPA_SCI' => $grade(), 'GPA_Fail' => (int)(mt_rand(1, 25) === 1)]);
}
$byId = array_column($many, null, 'id');
foreach (SIMULATE_METHODS as $method) {
    foreach (SIMULATE_BASES as $basis) {
        $r = simulatePlacement($many, $plans, $capacity, $method, $basis, 7);
        $used = array_count_values(array_column(array_filter($r), 'plan'));
        $ok = count($r) === 500 && !array_diff_key($byId, $r) && array_sum(simulateCounts($r)) === 500;
        foreach ($used as $code => $n) {
            $ok = $ok && $n <= $capacity[$code];
        }
        foreach ($r as $id => $seat) {
            $choices = simulateChoices($byId[$id], $plans);
            if ($seat !== null) {
                $ok = $ok && in_array($seat, $choices, true);
                continue;
            }
            foreach ($choices as $choice) {
                $ok = $ok && ($used[$choice['plan']] ?? 0) >= $capacity[$choice['plan']];
            }
        }
        check("C3 $method/$basis: once each, within seats, chosen and met, no free seat wanted", $ok);

        if ($method === 'score') {
            $lowest = [];
            foreach ($r as $id => $seat) {
                if ($seat !== null) {
                    $score = simulateScore($byId[$id], $seat['plan'], $basis);
                    $lowest[$seat['plan']] = min($lowest[$seat['plan']] ?? INF, $score);
                }
            }
            $envy = 0;
            foreach ($r as $id => $seat) {
                foreach (simulateChoices($byId[$id], $plans) as $choice) {
                    if ($seat !== null && $choice['rank'] >= $seat['rank']) {
                        break;
                    }
                    $envy += ($lowest[$choice['plan']] ?? INF) < simulateScore($byId[$id], $choice['plan'], $basis) ? 1 : 0;
                }
            }
            check("C3 score/$basis: nobody misses a preferred plan that holds a lower score", $envy === 0);
        }
    }
}

// C4 เลขสุ่ม
$first = simulatePlacement($many, $plans, $capacity, 'random', 'gpax', 7);
check('C4 same seed, same result', $first === simulatePlacement($many, $plans, $capacity, 'random', 'gpax', 7));
check('C4 other seed, other result', $first !== simulatePlacement($many, $plans, $capacity, 'random', 'gpax', 8));
check('C4 input order does not matter', $first == simulatePlacement(array_reverse($many), $plans, $capacity, 'random', 'gpax', 7));

// C5 แบ่งห้อง
$labels = simulateRooms('วิทยาศาสตร์ – คณิตศาสตร์ (ห้อง 5-7)');
check('C5 rooms from name', $labels === ['ห้อง 5', 'ห้อง 6', 'ห้อง 7']
    && simulateRooms('ศิลป์ – จีน (ห้อง 10)') === ['ห้อง 10'] && simulateRooms('แผนไม่มีเลขห้อง') === ['แผนไม่มีเลขห้อง']);
foreach (SIMULATE_SPLITS as $split) {
    $ok = true;
    foreach ([0, 1, 2, 7, 100, 120] as $n) {
        $result = simulateSplit(array_slice($many, 0, $n), $labels, $split, 'scimath', 'gpax');
        $sizes = array_map('count', array_values($result));
        $sorted = $sizes;
        rsort($sorted);
        $ids = array_column(array_merge(...array_values($result)), 'id');
        $ok = $ok && array_keys($result) === $labels && max($sizes) - min($sizes) <= 1 && $sizes === $sorted
            && count($ids) === $n && count(array_unique($ids)) === $n;
    }
    check("C5 $split: sizes differ by at most 1, extras in low rooms, nobody lost", $ok);
}
$group = array_slice($many, 0, 120);
$scores = fn(array $members) => array_map(fn($s) => simulateScore($s, 'scimath', 'gpax'), $members);
$spreadOfAverages = function (string $split) use ($group, $labels, $scores): float {
    $averages = array_map(fn($members) => array_sum($scores($members)) / count($members), array_values(simulateSplit($group, $labels, $split, 'scimath', 'gpax')));
    return max($averages) - min($averages);
};
$byRank = simulateSplit($group, $labels, 'rank', 'scimath', 'gpax');
check('C5 rank: room 5 >= room 6 >= room 7', min($scores($byRank['ห้อง 5'])) >= max($scores($byRank['ห้อง 6']))
    && min($scores($byRank['ห้อง 6'])) >= max($scores($byRank['ห้อง 7'])));
check('C5 mixed averages closer than rank', $spreadOfAverages('mixed') < $spreadOfAverages('rank'));
$ladder = array_map(fn($i) => student($i, 4 - $i / 10, ['scimath']), range(1, 8));
$ids = fn(array $result) => array_map(fn($members) => array_column($members, 'id'), array_values($result));
check('C5 mixed deals back and forth, last short round from the low room', $ids(simulateSplit($ladder, $labels, 'mixed', 'scimath', 'gpax')) === [[1, 6, 7], [2, 5, 8], [3, 4]]);

// C6 ที่นั่ง 0
$r = simulatePlacement($many, $plans, array_replace($capacity, ['artmath' => 0]), 'score', 'gpax', 1);
check('C6 no seats in one plan', !in_array('artmath', array_column(array_filter($r), 'plan'), true));
foreach (SIMULATE_METHODS as $method) {
    $r = simulatePlacement($many, $plans, array_fill_keys(array_keys($plans), 0), $method, 'gpax', 1);
    check("C6 no seats anywhere ($method)", count($r) === 500 && array_filter($r) === []);
}

// C7 อันดับเดิมเมื่ออันดับ 1 ไม่ผ่านเกณฑ์
foreach (SIMULATE_METHODS as $method) {
    $r = simulatePlacement([student(1, 2.00, ['p10sci', 'artmath'])], $plans, $capacity, $method, 'gpax', 1);
    check("C7 second choice stays rank 2 ($method)", $r[1] === ['plan' => 'artmath', 'rank' => 2]);
}

// ค่าจากฟอร์ม และกลุ่มเล็ก
$codes = ['p10sci'];
$default = ['method' => 'score', 'basis' => 'gpax', 'split' => 'mixed', 'seats' => ['p10sci' => 40], 'seed' => 1];
check('no input gives defaults', simulateSettings([], $codes) === $default);
$bad = true;
foreach ([['method' => 'x'], ['method' => ['x']], ['basis' => 'x'], ['split' => []], ['seats' => '5'], ['seats' => ['p10sci' => '-1']],
    ['seats' => ['p10sci' => 'abc']], ['seats' => ['p10sci' => '999']], ['seats' => ['p10sci' => ['1']]], ['seed' => '0'], ['seed' => ['1']], ['seed' => '1000000']] as $input) {
    $bad = $bad && simulateSettings($input, $codes) === $default;
}
check('invalid input falls back to defaults', $bad);
$good = simulateSettings(['method' => 'random', 'basis' => 'subject', 'split' => 'rank', 'seats' => ['p10sci' => '0'], 'seed' => '999999'], $codes);
check('valid input kept', $good === ['method' => 'random', 'basis' => 'subject', 'split' => 'rank', 'seats' => ['p10sci' => 0], 'seed' => 999999]);
check('groups under 5 hide average and lowest', simulateAverage([4, 4, 4, 4]) === null && simulateLowest([1, 2, 3, 4]) === null
    && simulateAverage([1, 2, 3, 4, 5]) == 3 && simulateLowest([5, 4, 3, 2, 1]) == 1);

exit($failed ? 1 : 0);
