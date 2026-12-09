<?php
// หน้าคณะกรรมการ: ดูอันดับที่นักเรียนเลือก ดาวน์โหลด CSV และบันทึกผลการจัดแผน
// ไม่อ่านและไม่แสดงเลขประจำตัวประชาชน
require './config/db.php';
require './functions/Html.php';
require './functions/Plan.php';
require './functions/StaffLogin.php';
require './functions/View.php';

$passwordHash = $_ENV['STAFF_PASSWORD_HASH'] ?? '';
if ($passwordHash === '') {
    http_response_code(404);
    exit('404 Not Found');
}

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Strict',
    'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('X-Frame-Options: DENY');

const STAFF_IDLE_SECONDS = 1800;
if (isset($_SESSION['staff']) && time() - $_SESSION['staff'] > STAFF_IDLE_SECONDS) {
    unset($_SESSION['staff']);
}

$action = $_POST['action'] ?? '';
$error = null;

if ($action === 'login') {
    $password = $_POST['password'] ?? '';
    // ฟอร์มจากเว็บอื่นหรือหมดอายุ ไม่นับเป็นการใส่รหัสผิด
    if (!csrfValid()) {
        $error = 'แบบฟอร์มหมดอายุ กรุณาลองใหม่อีกครั้ง';
    } else {
        $result = staffLogin(is_string($password) ? $password : '', $passwordHash, staffLockFile(), time());
        if ($result === 'ok') {
            session_regenerate_id(true);
            $_SESSION['staff'] = time();
            header('Location: ./committee.php');
            exit();
        }
        $error = [
            'wrong' => 'รหัสผ่านไม่ถูกต้อง',
            'locked' => 'ระบบปิดการเข้าสู่ระบบชั่วคราว 15 นาที เนื่องจากใส่รหัสผ่านผิดหลายครั้ง',
            'error' => 'เข้าสู่ระบบไม่ได้ในขณะนี้ กรุณาติดต่อผู้ดูแลระบบ',
        ][$result];
    }
}

$signedIn = isset($_SESSION['staff']);
if ($signedIn) {
    $_SESSION['staff'] = time();
}

if ($action === 'logout' && csrfValid()) {
    unset($_SESSION['staff']);
    header('Location: ./committee.php');
    exit();
}

if ($action === 'assign') {
    $plan = $_POST['plan'] ?? null;
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$signedIn || !csrfValid()) {
        http_response_code(403);
        exit('หมดเวลาการใช้งาน กรุณาเข้าสู่ระบบใหม่');
    }
    if ($id === false || !is_string($plan) || ($plan !== '' && !in_array($plan, array_column(getPlans($conn), 'code'), true))) {
        http_response_code(400);
        exit('ข้อมูลไม่ถูกต้อง');
    }
    $conn->prepare("UPDATE students SET assigned_plan = ? WHERE id = ? AND COALESCE(plan,'') <> ''")->execute([$plan, $id]);
    exit('ok');
}

$plans = [];
$students = [];
$answers = [];
if ($signedIn) {
    $plans = array_column(getPlans($conn), null, 'code');
    // เฉพาะผู้ที่สมัครแผนของปีนี้
    $students = $conn->query("
        SELECT s.id, s.student_id, s.name, s.room, s.student_number,
               s.GPAX, s.GPA_MAT, s.GPA_SCI, s.GPA_ENG, s.GPA_Fail, s.behavior_pass,
               s.plan, s.plan2, s.plan3, s.assigned_plan
        FROM students s
        JOIN plans p ON p.code = s.plan AND p.active = 1
        ORDER BY LENGTH(s.room), s.room, LENGTH(s.student_number), s.student_number
    ")->fetchAll(PDO::FETCH_ASSOC);

    $rows = $conn->query('
        SELECT a.student_id, q.question, a.answer
        FROM student_question_answers a
        JOIN plan_questions q ON q.id = a.question_id
        ORDER BY q.plan_code, q.`order`
    ');
    foreach ($rows as $row) {
        $answers[$row['student_id']][] = $row['question'] . ' = ' . ((int)$row['answer'] === 1 ? 'ใช่' : 'ไม่ใช่');
    }
}

if ($signedIn && ($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="quota-choices-' . date('Ymd-Hi') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // ให้ Excel อ่านภาษาไทยได้
    // กันค่าที่ Excel จะตีความเป็นสูตร
    $cell = fn($value) => preg_match('/^[=+\-@\t\r]/', (string)$value) ? "'" . $value : (string)$value;
    $header = ['รหัสนักเรียน', 'ชื่อ - สกุล', 'ห้อง', 'เลขที่', 'GPAX', 'คณิต', 'วิทย์', 'อังกฤษ', 'ติด 0 ร มส มผ', 'ความประพฤติ'];
    for ($rank = 1; $rank <= MAX_CHOICES; $rank++) {
        array_push($header, "อันดับ $rank", "เกณฑ์อันดับ $rank");
    }
    array_push($header, 'คำตอบคำถาม', 'ผลการจัดแผน');
    fputcsv($out, $header, ',', '"', '');
    foreach ($students as $s) {
        $line = [
            $s['student_id'], $s['name'], $s['room'], $s['student_number'],
            formatGpa($s['GPAX']), formatGpa($s['GPA_MAT']), formatGpa($s['GPA_SCI']), formatGpa($s['GPA_ENG']),
            (int)$s['GPA_Fail'] === 0 ? 'ไม่มี' : 'มี',
            (int)$s['behavior_pass'] === 1 ? 'ผ่าน' : 'ไม่ผ่าน',
        ];
        $choices = studentChoices($s);
        for ($i = 0; $i < MAX_CHOICES; $i++) {
            $plan = $plans[$choices[$i] ?? ''] ?? null;
            array_push($line, $plan['name'] ?? '', $plan === null ? '' : (meetsPlan($s, $plan) ? 'ผ่าน' : 'ไม่ผ่าน'));
        }
        array_push($line, implode(' | ', $answers[$s['id']] ?? []), $plans[$s['assigned_plan']]['name'] ?? '');
        fputcsv($out, array_map($cell, $line), ',', '"', '');
    }
    exit();
}

$noindex = true;
$pageTitle = 'คณะกรรมการ';
if ($signedIn) {
    $countFail = count(array_filter($students, fn($s) => (int)$s['GPA_Fail'] === 1));
    $countUnassigned = count(array_filter($students, fn($s) => $s['assigned_plan'] === null || $s['assigned_plan'] === ''));
    $firstCounts = array_count_values(array_column($students, 'plan'));
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page page-wide">
        <?php if (!$signedIn) : ?>
            <form method="post" class="card-x staff-login">
                <h1 class="page-title">สำหรับคณะกรรมการ</h1>
                <?php if ($error !== null) : ?>
                    <div class="notice notice-err" role="alert">
                        <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
                        <div><?= h($error) ?></div>
                    </div>
                <?php endif; ?>
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="action" value="login">
                <label class="field-label" for="password">รหัสผ่าน</label>
                <input class="form-control" id="password" type="password" name="password" autocomplete="current-password" required autofocus>
                <button class="btn btn-primary w-100 mt-3" type="submit">เข้าสู่ระบบ</button>
            </form>
        <?php else : ?>
            <div class="committee-head">
                <h1 class="page-title">คณะกรรมการ <span class="page-sub">· ผู้สมัคร <?= count($students) ?> คน</span></h1>
                <div class="committee-actions">
                    <a class="btn btn-primary" href="?export=csv"><i class="bi bi-download" aria-hidden="true"></i> ดาวน์โหลด CSV</a>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button class="btn btn-outline-primary" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> ออกจากระบบ</button>
                    </form>
                </div>
            </div>

            <div class="sum-grid">
                <div class="card-x sum-card"><span class="sum-num" id="sumAll"><?= count($students) ?></span><span class="sum-label">ผู้สมัครทั้งหมด</span></div>
                <div class="card-x sum-card"><span class="sum-num" id="sumFail"><?= $countFail ?></span><span class="sum-label">ติด 0 ร มส มผ</span></div>
                <div class="card-x sum-card"><span class="sum-num" id="sumUnassigned"><?= $countUnassigned ?></span><span class="sum-label">ยังไม่ได้จัดแผน</span></div>
            </div>
            <div class="card-x first-card">
                <h2>เลือกเป็นอันดับ 1 ของแต่ละแผน</h2>
                <ul class="first-list">
                    <?php foreach ($plans as $code => $plan) : ?>
                        <li style="<?= h(planStyle($code)) ?>"><?= roomChip($code, $plan['name']) ?> <span><?= planNameHtml(planShortName($plan['name'])) ?></span> <strong><?= (int)($firstCounts[$code] ?? 0) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="filter-bar filter-bar-wide">
                <div class="filter-field">
                    <label for="filter">ค้นหา</label>
                    <input class="form-control" type="search" id="filter" placeholder="ค้นหาชื่อ รหัส ห้อง หรือแผน">
                </div>
                <div class="filter-field">
                    <label for="planFilter">แผน (ทุกอันดับ)</label>
                    <select class="form-select" id="planFilter">
                        <option value="">ทุกแผน</option>
                        <?php foreach ($plans as $code => $plan) : ?>
                            <option value="<?= h($code) ?>"><?= h($plan['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="chip-filters" role="group" aria-label="ตัวกรองด่วน">
                <button type="button" class="filter-chip is-active" data-quick="all" aria-pressed="true">ทั้งหมด <span class="count"></span></button>
                <button type="button" class="filter-chip" data-quick="unassigned" aria-pressed="false">ยังไม่ได้จัด <span class="count"></span></button>
                <button type="button" class="filter-chip" data-quick="fail" aria-pressed="false">ติด 0 ร มส มผ <span class="count"></span></button>
                <button type="button" class="filter-chip" data-quick="unmet" aria-pressed="false">อันดับ 1 ไม่ตรงเกณฑ์ <span class="count"></span></button>
            </div>
            <p class="filter-result" id="filterResult" role="status"></p>

            <div class="card-x table-card table-responsive">
                <table class="table-committee">
                    <thead>
                        <tr>
                            <th>รหัส</th>
                            <th>ชื่อ - สกุล</th>
                            <th>ห้อง</th>
                            <th>เลขที่</th>
                            <th>GPAX</th>
                            <th>คณิต</th>
                            <th>วิทย์</th>
                            <th>อังกฤษ</th>
                            <th>0 ร มส มผ</th>
                            <th>ความประพฤติ</th>
                            <?php for ($rank = 1; $rank <= MAX_CHOICES; $rank++) : ?>
                                <th>อันดับ <?= $rank ?></th>
                            <?php endfor; ?>
                            <th class="col-assign">ผลการจัดแผน</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $s) : ?>
                            <?php
                            $choices = studentChoices($s);
                            $firstPlan = $plans[$choices[0] ?? ''] ?? null;
                            $firstUnmet = $firstPlan !== null && !meetsPlan($s, $firstPlan);
                            $failed = (int)$s['GPA_Fail'] === 1;
                            ?>
                            <tr class="<?= $failed ? 'row-fail' : '' ?>" data-plans="<?= h(implode(' ', $choices)) ?>"
                                data-fail="<?= $failed ? 1 : 0 ?>" data-unmet="<?= $firstUnmet ? 1 : 0 ?>"
                                data-unassigned="<?= $s['assigned_plan'] === null || $s['assigned_plan'] === '' ? 1 : 0 ?>">
                                <td><?= h($s['student_id']) ?></td>
                                <td class="text-nowrap"><?= h($s['name']) ?></td>
                                <td><?= h($s['room']) ?></td>
                                <td><?= h($s['student_number']) ?></td>
                                <td><?= formatGpa($s['GPAX']) ?></td>
                                <td><?= formatGpa($s['GPA_MAT']) ?></td>
                                <td><?= formatGpa($s['GPA_SCI']) ?></td>
                                <td><?= formatGpa($s['GPA_ENG']) ?></td>
                                <td><?= $failed ? '<span class="chip chip-err"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> มี</span>' : 'ไม่มี' ?></td>
                                <td><?= (int)$s['behavior_pass'] === 1 ? 'ผ่าน' : '<span class="chip chip-err"><i class="bi bi-x-lg" aria-hidden="true"></i> ไม่ผ่าน</span>' ?></td>
                                <?php for ($i = 0; $i < MAX_CHOICES; $i++) : ?>
                                    <?php $plan = $plans[$choices[$i] ?? ''] ?? null; ?>
                                    <td class="rank-cell" <?= $plan !== null ? 'style="' . h(planStyle($plan['code'])) . '"' : '' ?>>
                                        <?php if ($plan !== null) : ?>
                                            <?php $ok = meetsPlan($s, $plan); ?>
                                            <span class="chip <?= $ok ? 'chip-ok' : 'chip-err' ?>" title="<?= $ok ? 'ผ่านเกณฑ์' : 'ไม่ผ่านเกณฑ์' ?>"><i class="bi <?= $ok ? 'bi-check-lg' : 'bi-x-lg' ?>" aria-hidden="true"></i><span class="visually-hidden"><?= $ok ? 'ผ่านเกณฑ์' : 'ไม่ผ่านเกณฑ์' ?></span></span>
                                            <span class="rank-plan"><?= planNameHtml($plan['name']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                <?php endfor; ?>
                                <td class="col-assign">
                                    <select class="form-select assign" data-id="<?= (int)$s['id'] ?>" aria-label="ผลการจัดแผนของ <?= h($s['name']) ?>">
                                        <option value="">ยังไม่ได้จัด</option>
                                        <?php foreach ($plans as $code => $plan) : ?>
                                            <option value="<?= h($code) ?>" <?= $s['assigned_plan'] === $code ? 'selected' : '' ?>><?= h($plan['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="save-state" role="status"></small>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <script>
                const csrf = <?= json_encode(csrfToken()) ?>;
                const rows = [...document.querySelectorAll('.table-committee tbody tr')];
                const totalRows = rows.length;
                let quick = 'all';

                const quickMatch = {
                    all: () => true,
                    unassigned: row => row.dataset.unassigned === '1',
                    fail: row => row.dataset.fail === '1',
                    unmet: row => row.dataset.unmet === '1',
                };

                // ทุกตัวเลขนับจากแถวที่โหลดมาแล้ว ไม่ query เพิ่ม
                function updateCounts() {
                    const count = test => rows.filter(test).length;
                    document.getElementById('sumUnassigned').textContent = count(quickMatch.unassigned);
                    document.querySelectorAll('.filter-chip').forEach(chip => {
                        chip.querySelector('.count').textContent = `(${count(quickMatch[chip.dataset.quick])})`;
                    });
                }

                function applyFilters() {
                    const term = document.getElementById('filter').value.trim().toLowerCase();
                    const plan = document.getElementById('planFilter').value;
                    let shown = 0;
                    rows.forEach(row => {
                        // ไม่ค้นในรายการตัวเลือก เพราะทุกแถวมีชื่อแผนครบ
                        const text = [...row.cells].slice(0, -1).map(cell => cell.textContent).join(' ').toLowerCase();
                        const visible = text.includes(term)
                            && (plan === '' || row.dataset.plans.split(' ').includes(plan))
                            && quickMatch[quick](row);
                        row.hidden = !visible;
                        if (visible) shown++;
                    });
                    document.getElementById('filterResult').textContent = `แสดง ${shown} จาก ${totalRows} คน`;
                }

                document.getElementById('filter').addEventListener('input', applyFilters);
                document.getElementById('planFilter').addEventListener('change', applyFilters);
                document.querySelectorAll('.filter-chip').forEach(chip => chip.addEventListener('click', () => {
                    quick = chip.dataset.quick;
                    document.querySelectorAll('.filter-chip').forEach(other => {
                        other.classList.toggle('is-active', other === chip);
                        other.setAttribute('aria-pressed', other === chip ? 'true' : 'false');
                    });
                    applyFilters();
                }));

                // บันทึกทีละคนทันทีที่เลือก
                document.querySelectorAll('.assign').forEach(select => {
                    let saved = select.value;
                    select.addEventListener('change', async () => {
                        const state = select.nextElementSibling;
                        state.className = 'save-state text-muted';
                        state.textContent = 'กำลังบันทึก...';
                        select.disabled = true;
                        try {
                            const response = await fetch('committee.php', {
                                method: 'POST',
                                body: new URLSearchParams({ action: 'assign', csrf, id: select.dataset.id, plan: select.value }),
                            });
                            if (!response.ok || await response.text() !== 'ok') throw new Error();
                            saved = select.value;
                            state.className = 'save-state is-saved';
                            state.innerHTML = '<i class="bi bi-check-lg" aria-hidden="true"></i> บันทึกแล้ว';
                            select.closest('tr').dataset.unassigned = saved === '' ? '1' : '0';
                            updateCounts();
                        } catch {
                            select.value = saved;
                            state.className = 'save-state is-failed';
                            state.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i> บันทึกไม่สำเร็จ กรุณาโหลดหน้าใหม่';
                        }
                        select.disabled = false;
                    });
                });

                updateCounts();
                applyFilters();
            </script>
        <?php endif; ?>
    </main>
    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
</body>

</html>
