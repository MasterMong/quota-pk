<?php
// จำลองการจัดห้อง: ใช้ทดสอบเท่านั้น อ่านข้อมูลอย่างเดียว (SELECT) ไม่บันทึกอะไร
// ไม่มีเมนูหรือลิงก์มาหน้านี้ ไม่ใช้ session ด่านเดียวคือลิงก์ ?key= ตรงกับ SIMULATE_KEY ใน .env
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

require './config/db.php';
require './functions/Html.php';
require './functions/Plan.php';
require './functions/Setting.php';
require './functions/View.php';
require './functions/Simulate.php';

$secret = (string)($_ENV['SIMULATE_KEY'] ?? '');
$key = $_GET['key'] ?? null;
if (strlen($secret) < 24 || !is_string($key) || !hash_equals($secret, $key)) {
    http_response_code(404);
    exit('404 Not Found');
}

$plans = array_column(getPlans($conn), null, 'code');
$settings = simulateSettings($_GET, array_keys($plans));
if (isset($_GET['reroll'])) {
    // ส่งต่อไปยัง URL ที่มีเลขสุ่มใหม่ เพื่อให้เปิดซ้ำแล้วได้ผลเดิม
    $next = array_replace($settings, ['method' => 'random', 'seed' => random_int(1, 999999)]);
    header('Location: simulate.php?' . http_build_query(['key' => $key] + $next), true, 303);
    exit();
}
['method' => $method, 'basis' => $basis, 'split' => $split, 'seed' => $seed] = $settings;

// ผู้สมัครชุดเดียวกับหน้าคณะกรรมการ ไม่อ่านเลขประจำตัวประชาชน
$students = $conn->query('
    SELECT s.id, s.student_id, s.name, s.room, s.student_number,
           s.GPAX, s.GPA_MAT, s.GPA_SCI, s.GPA_Fail, s.behavior_pass,
           s.plan, s.plan2, s.plan3
    FROM students s
    JOIN plans p ON p.code = s.plan AND p.active = 1
')->fetchAll(PDO::FETCH_ASSOC);
usort($students, 'simulateListCompare');
$total = count($students);
$open = registrationOpen(getSystemSettings($conn));

$methods = [
    'score' => ['ยึดคะแนนเป็นหลัก', 'คนคะแนนสูงได้แผนที่อยากเรียนที่สุดก่อน คนที่ไม่ได้อันดับ 1 ยังใช้คะแนนแข่งในอันดับ 2 และ 3 ได้เต็มที่'],
    'choice' => ['ยึดอันดับที่เลือกเป็นหลัก', 'เติมคนที่เลือกเป็นอันดับ 1 ก่อน ที่นั่งเหลือจึงให้อันดับ 2 และ 3 คนพลาดอันดับ 1 อาจเสียที่ให้คนคะแนนน้อยกว่า'],
    'random' => ['สุ่มลำดับ', 'จับสลากลำดับการเลือก ใช้เป็นตัวเปรียบเทียบ ไม่ดูคะแนน'],
];
$bases = ['gpax' => 'GPAX ทุกแผน', 'subject' => 'คณิต-วิทย์ (แผนวิทย์)'];
$splits = ['rank' => 'เรียงตามคะแนน', 'mixed' => 'คละความสามารถ', 'spread' => 'กระจายเพื่อนห้องเดิม'];
$outcomes = [1 => 'ได้อันดับ 1', 2 => 'ได้อันดับ 2', 3 => 'ได้อันดับ 3', 0 => 'ยังไม่ได้ที่นั่ง'];

$rooms = [];
$capacity = [];
foreach ($plans as $code => $plan) {
    $rooms[$code] = simulateRooms($plan['name']);
    $capacity[$code] = $settings['seats'][$code] * count($rooms[$code]);
}

$counts = [];
$placements = [];
$planRows = [];
$roomCards = [];
$unplaced = [];
if ($total > 0) {
    foreach (SIMULATE_METHODS as $name) {
        $placements[$name] = simulatePlacement($students, $plans, $capacity, $name, $basis, $seed);
        $counts[$name] = simulateCounts($placements[$name]);
    }
    $placement = $placements[$method];
    $unplaced = array_values(array_filter($students, fn($s) => $placement[$s['id']] === null));

    foreach ($plans as $code => $plan) {
        $placed = array_values(array_filter($students, fn($s) => ($placement[$s['id']]['plan'] ?? null) === (string)$code));
        $planRows[$code] = [
            'placed' => count($placed),
            'ranks' => simulateCounts(array_map(fn($s) => $placement[$s['id']], $placed)),
            'lowest' => simulateLowest(array_map(fn($s) => simulateScore($s, (string)$code, $basis), $placed)),
        ];
        foreach (simulateSplit($placed, $rooms[$code], $split, (string)$code, $basis) as $label => $members) {
            usort($members, 'simulateListCompare');
            $roomCards[] = [
                'code' => (string)$code,
                'label' => $label,
                'students' => $members,
                'average' => simulateAverage(array_map(fn($s) => (float)$s['GPAX'], $members)),
            ];
        }
    }
    // เรียงการ์ดตามเลขห้อง ม.4 กลุ่มที่ไม่มีเลขห้องอยู่ท้าย
    $number = fn(string $label) => preg_match('/^ห้อง (\d+)$/u', $label, $m) ? (int)$m[1] : PHP_INT_MAX;
    usort($roomCards, fn($a, $b) => $number($a['label']) <=> $number($b['label']));
}

// ค่าเฉลี่ยหรือคะแนนต่ำสุดของกลุ่มเล็กแสดงเป็นขีด
$gpa = fn(?float $value) => $value === null ? '–' : formatGpa($value);
$chartData = [
    'labels' => array_map(fn($name) => $name === $method ? [$methods[$name][0], '(กำลังแสดง)'] : $methods[$name][0], array_keys($counts)),
    'series' => array_map(fn($rank, $color) => [
        'label' => $outcomes[$rank],
        'color' => $color,
        'data' => array_values(array_column($counts, $rank)),
    ], array_keys($outcomes), ['#1D3F7A', '#5B8BD9', '#F2B705', '#B42318']),
];

// ตารางรายชื่อของการ์ดห้องและกลุ่มที่ยังไม่ได้ที่นั่ง คอลัมน์สุดท้ายต่างกัน
$studentList = function (array $members, string $lastLabel, callable $lastCell): void { ?>
    <details class="sim-list">
        <summary>รายชื่อ <?= count($members) ?> คน</summary>
        <div class="table-responsive">
            <table class="table-students">
                <thead>
                    <tr><th>รหัส</th><th>ชื่อ - สกุล</th><th>ห้องเดิม</th><th>เลขที่</th><th><?= h($lastLabel) ?></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $s) : ?>
                        <tr>
                            <td data-label="รหัส"><?= h($s['student_id']) ?></td>
                            <td class="col-name" data-label="ชื่อ - สกุล"><?= h($s['name']) ?></td>
                            <td data-label="ห้องเดิม"><?= h($s['room']) ?></td>
                            <td data-label="เลขที่"><?= h($s['student_number']) ?></td>
                            <td data-label="<?= h($lastLabel) ?>"><span class="cell-value"><?= $lastCell($s) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </details>
<?php };

$noindex = true;
$pageTitle = 'จำลองการจัดห้อง';
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page page-wide">
        <h1 class="page-title">จำลองการจัดห้อง</h1>
        <div class="notice notice-warn">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <div>
                <p><strong>หน้านี้ใช้ทดสอบเท่านั้น ไม่บันทึกและไม่มีผลต่อการจัดแผนจริง</strong></p>
                <p>ข้อมูล ณ <?= h(thaiDate(date('Y-m-d H:i:s'))) ?> · ผู้สมัคร <?= $total ?> คน</p>
                <?php if ($open) : ?>
                    <p>ยังเปิดรับสมัครอยู่ ตัวเลขจะเปลี่ยนได้</p>
                <?php endif; ?>
            </div>
        </div>

        <form method="get" action="simulate.php" class="card-x sim-form">
            <input type="hidden" name="key" value="<?= h($key) ?>">
            <fieldset>
                <legend>วิธีจัดเข้าแผน</legend>
                <div class="sim-methods">
                    <?php foreach ($methods as $name => [$label, $explain]) : ?>
                        <label class="tick-card">
                            <input class="tick-input" type="radio" name="method" value="<?= h($name) ?>" <?= $name === $method ? 'checked' : '' ?>>
                            <span><strong><?= h($label) ?></strong><br><span class="small muted"><?= h($explain) ?></span></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="sim-fields">
                <div>
                    <label class="field-label" for="basis">คะแนนที่ใช้เรียง</label>
                    <select class="form-select" id="basis" name="basis">
                        <?php foreach ($bases as $value => $label) : ?>
                            <option value="<?= h($value) ?>" <?= $value === $basis ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="field-hint">คณิต-วิทย์ = ค่าเฉลี่ยคณิตและวิทย์ เฉพาะแผนวิทย์ แผนอื่นใช้ GPAX วิธีสุ่มลำดับไม่ใช้คะแนนนี้จัดเข้าแผน ใช้เฉพาะตอนแบ่งห้อง</p>
                </div>
                <div>
                    <label class="field-label" for="split">วิธีแบ่งห้อง (แผนที่มีหลายห้อง)</label>
                    <select class="form-select" id="split" name="split">
                        <?php foreach ($splits as $value => $label) : ?>
                            <option value="<?= h($value) ?>" <?= $value === $split ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="field-label" for="seed">เลขสุ่ม</label>
                    <input class="form-control" id="seed" type="number" name="seed" min="1" max="999999" value="<?= (int)$seed ?>">
                    <p class="field-hint">ใช้กับวิธีสุ่มลำดับ เลขเดิมได้ผลเดิม</p>
                </div>
            </div>
            <fieldset>
                <legend>จำนวนคนต่อห้อง</legend>
                <p class="field-hint">ค่าเริ่มต้น <?= SIMULATE_SEATS ?> คนต่อห้องเป็นตัวเลขสมมติ แก้ไขได้</p>
                <div class="sim-fields sim-seats">
                    <?php foreach ($plans as $code => $plan) : ?>
                        <div>
                            <label class="field-label" for="seats-<?= h($code) ?>"><?= roomChip((string)$code, $plan['name']) ?> <?= planNameHtml(planShortName($plan['name'])) ?></label>
                            <input class="form-control" id="seats-<?= h($code) ?>" type="number" name="seats[<?= h($code) ?>]" min="0" max="<?= SIMULATE_MAX_SEATS ?>" value="<?= (int)$settings['seats'][$code] ?>">
                            <p class="field-hint">รวม <?= (int)$capacity[$code] ?> ที่นั่ง (<?= count($rooms[$code]) ?> ห้อง)</p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="sim-actions">
                <button class="btn btn-primary" type="submit">จำลอง</button>
                <button class="btn btn-outline-primary" type="submit" name="reroll" value="1">สุ่มใหม่</button>
                <a class="btn btn-outline-primary" href="simulate.php?<?= h(http_build_query(['key' => $key])) ?>">คืนค่าเริ่มต้น</a>
            </div>
            <p class="field-hint">คะแนนเท่ากันดู GPAX คณิต วิทย์ ตามลำดับ ถ้าเท่ากันหมดให้รหัสนักเรียนน้อยกว่าก่อน (ใช้เฉพาะการจำลองนี้)</p>
        </form>

        <?php if ($total === 0) : ?>
            <div class="notice notice-info"><i class="bi bi-info-circle" aria-hidden="true"></i><div>ยังไม่มีผู้สมัคร</div></div>
        <?php else : ?>
            <section class="block">
                <h2>เปรียบเทียบทั้ง 3 วิธี</h2>
                <div class="card-x">
                    <div class="sim-chart"><canvas id="compareChart" role="img" aria-label="กราฟแท่งซ้อนเปรียบเทียบผลของทั้ง 3 วิธี ตัวเลขเดียวกับตารางด้านล่าง"></canvas></div>
                </div>
                <div class="card-x table-card table-responsive">
                    <table class="table-students" id="compareTable">
                        <thead>
                            <tr>
                                <th>วิธี</th>
                                <?php foreach ($outcomes as $label) : ?><th><?= h($label) ?></th><?php endforeach; ?>
                                <th>% ได้อันดับ 1</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($counts as $name => $count) : ?>
                                <tr>
                                    <td class="col-name" data-label="วิธี"><span class="cell-value"><?= h($methods[$name][0]) ?><?= $name === $method ? ' <span class="chip chip-info">กำลังแสดง</span>' : '' ?></span></td>
                                    <?php foreach ($outcomes as $rank => $label) : ?>
                                        <td data-label="<?= h($label) ?>"><?= (int)$count[$rank] ?></td>
                                    <?php endforeach; ?>
                                    <td data-label="% ได้อันดับ 1"><?= h(number_format($count[1] * 100 / $total, 1)) ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="block">
                <h2>ผลแยกตามแผน <span class="page-sub">· <?= h($methods[$method][0]) ?></span></h2>
                <div class="card-x table-card table-responsive">
                    <table class="table-students" id="planTable">
                        <thead>
                            <tr>
                                <th>แผน</th><th>ที่นั่ง</th><th>ได้ที่นั่ง</th><th>ที่นั่งเหลือ</th>
                                <th>เลือกอันดับ 1</th><th>เลือกอันดับ 2</th><th>เลือกอันดับ 3</th><th>คะแนนต่ำสุดที่ได้</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($planRows as $code => $row) : ?>
                                <tr>
                                    <td class="col-name" data-label="แผน"><span class="cell-value"><?= roomChip((string)$code, $plans[$code]['name']) ?> <?= planNameHtml(planShortName($plans[$code]['name'])) ?></span></td>
                                    <td data-label="ที่นั่ง"><?= (int)$capacity[$code] ?></td>
                                    <td data-label="ได้ที่นั่ง"><?= (int)$row['placed'] ?></td>
                                    <td data-label="ที่นั่งเหลือ"><?= (int)($capacity[$code] - $row['placed']) ?></td>
                                    <td data-label="เลือกอันดับ 1"><?= (int)$row['ranks'][1] ?></td>
                                    <td data-label="เลือกอันดับ 2"><?= (int)$row['ranks'][2] ?></td>
                                    <td data-label="เลือกอันดับ 3"><?= (int)$row['ranks'][3] ?></td>
                                    <td data-label="คะแนนต่ำสุดที่ได้"><?= h($gpa($row['lowest'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="field-hint">– = มีไม่ถึง <?= SIMULATE_MIN_GROUP ?> คน จึงไม่แสดงคะแนน</p>
            </section>

            <section class="block">
                <h2>ผลแยกตามห้อง</h2>
                <?php foreach ($roomCards as $card) : ?>
                    <div class="card-x sim-room" style="<?= h(planStyle($card['code'])) ?>">
                        <h3><span class="chip chip-room"><?= h($card['label']) ?></span> <?= planNameHtml(planShortName($plans[$card['code']]['name'])) ?></h3>
                        <p class="stat-nums">
                            <span><strong><?= count($card['students']) ?></strong> คน</span>
                            <span>GPAX เฉลี่ย <strong><?= h($gpa($card['average'])) ?></strong></span>
                        </p>
                        <?php $studentList($card['students'], 'ได้อันดับที่', fn($s) => (int)$placement[$s['id']]['rank']); ?>
                    </div>
                <?php endforeach; ?>
                <div class="card-x sim-room sim-unplaced">
                    <h3>ยังไม่ได้ที่นั่ง</h3>
                    <p class="stat-nums"><span><strong><?= count($unplaced) ?></strong> คน</span></p>
                    <?php $studentList($unplaced, 'อันดับที่เลือก', function (array $s) use ($plans): string {
                        $lines = [];
                        foreach (studentChoices($s) as $i => $code) {
                            $lines[] = ($i + 1) . '. ' . (isset($plans[$code]) ? planNameHtml(planShortName($plans[$code]['name'])) : 'แผนที่ไม่ได้เปิดรับ');
                        }
                        return implode('<br>', $lines);
                    }); ?>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
    <?php if ($total > 0) : ?>
        <script src="helper/vendor/chartjs/chart.umd.min.js"></script>
        <script>
            const chartData = <?= json_encode($chartData, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
            Chart.defaults.font.family = "'Noto Sans Thai', sans-serif";
            Chart.defaults.font.size = 14;
            Chart.defaults.color = '#1B2430';

            new Chart(document.getElementById('compareChart'), {
                type: 'bar',
                data: {
                    labels: chartData.labels,
                    datasets: chartData.series.map(series => ({ label: series.label, data: series.data, backgroundColor: series.color })),
                },
                options: {
                    indexAxis: 'y',
                    maintainAspectRatio: false,
                    scales: {
                        x: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
                        y: { stacked: true, ticks: { autoSkip: false } }
                    }
                }
            });
        </script>
    <?php endif; ?>
</body>

</html>
