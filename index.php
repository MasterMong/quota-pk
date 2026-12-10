<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Plan.php';
require './functions/Setting.php';
require './functions/View.php';

$settings = getSystemSettings($conn);
$phase = registrationPhase($settings);
$plans = getPlans($conn);
$regulationUrl = envUrl('REGULATION_URL');
$formUrl = envUrl('FORM_NR011_URL');
$period = $_ENV['ACADEMIC_PERIOD'] ?? '';
$pageTitle = 'รับสมัครนักเรียน ม.4 รอบโควตา';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <?php require 'helper/source/head.php'; ?>
</head>
<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page">
        <section class="hero">
            <div class="hero-text">
                <?php if ($period !== '') : ?>
                    <p class="eyebrow"><i class="bi bi-mortarboard" aria-hidden="true"></i> <?= h($period) ?></p>
                <?php endif; ?>
                <h1>สมัครเรียนชั้นมัธยมศึกษาปีที่ 4</h1>
                <p class="lead-text">ประเภทนักเรียนชั้นมัธยมศึกษาปีที่ 3 เดิม โรงเรียนภูเขียว</p>
            </div>

            <div class="card-x status-card status-<?= h($phase) ?>">
                <?php if ($phase === 'open') : ?>
                    <p><span class="chip chip-ok"><i class="bi bi-check-circle" aria-hidden="true"></i> เปิดรับสมัครอยู่</span></p>
                    <p class="status-line">ปิดรับสมัคร <strong><?= h(thaiDate($settings['registration_end_date'])) ?></strong></p>
                    <a class="btn btn-cta" href="./auth.php">สมัครเลย <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                <?php elseif ($phase === 'notyet') : ?>
                    <p><span class="chip chip-warn"><i class="bi bi-clock" aria-hidden="true"></i> ยังไม่เปิดรับสมัคร</span></p>
                    <p class="status-line">เปิดรับสมัคร <strong><?= h(thaiDate($settings['registration_start_date'])) ?></strong></p>
                    <p class="countdown" id="countdown"
                       data-start="<?= (int)strtotime($settings['registration_start_date']) ?>"
                       data-now="<?= time() ?>"><i class="bi bi-hourglass-split" aria-hidden="true"></i> <span id="countdownText"></span></p>
                    <button class="btn btn-cta" type="button" disabled aria-disabled="true">สมัครเลย <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                <?php else : ?>
                    <p><span class="chip chip-neutral"><i class="bi bi-lock" aria-hidden="true"></i> ปิดรับสมัครแล้ว</span></p>
                    <p class="status-line">ผู้ที่สมัครแล้วเข้าดูผลการสมัครของตนเองได้</p>
                    <a class="btn btn-cta" href="./auth.php"><i class="bi bi-person-check" aria-hidden="true"></i> ดูผลการสมัครของฉัน</a>
                <?php endif; ?>
                <p class="hint"><i class="bi bi-info-circle" aria-hidden="true"></i> เข้าสู่ระบบด้วยเลขประจำตัวนักเรียน และเลขประจำตัวประชาชน 13 หลัก</p>
            </div>
        </section>

        <section class="block">
            <h2>สมัครง่าย 3 ขั้นตอน</h2>
            <ol class="steps-list">
                <li><span class="rank" aria-hidden="true">1</span> ตรวจข้อมูลของฉัน</li>
                <li><span class="rank" aria-hidden="true">2</span> เลือกแผนการเรียนได้สูงสุด <?= MAX_CHOICES ?> อันดับ</li>
                <li><span class="rank" aria-hidden="true">3</span> ตรวจทานและยืนยัน (ยืนยันได้ครั้งเดียว)</li>
            </ol>
        </section>

        <section class="block">
            <h2>แผนการเรียนที่เปิดรับ</h2>
            <ul class="plan-rows">
                <?php foreach ($plans as $plan) : ?>
                    <li class="plan-row" style="<?= h(planStyle($plan['code'])) ?>">
                        <span class="plan-row-name"><?= planNameHtml(planShortName($plan['name'])) ?></span>
                        <?= roomChip($plan['code'], $plan['name']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="block">
            <div class="notice notice-info">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <div>
                    <strong>สมัครได้เฉพาะแผนที่ผ่านเงื่อนไข</strong>
                    <p>ระบบจะเปิดให้เลือกเฉพาะแผนที่ผลการเรียนและความประพฤติผ่านเกณฑ์ของแผนนั้น</p>
                </div>
            </div>
        </section>

        <section class="block link-row">
            <a class="btn btn-outline-navy" href="./students.php"><i class="bi bi-people" aria-hidden="true"></i> รายชื่อผู้สมัคร</a>
            <a class="btn btn-outline-navy" href="./statistics.php"><i class="bi bi-bar-chart" aria-hidden="true"></i> สถิติการสมัคร</a>
            <?php if ($regulationUrl !== '') : ?>
                <a class="btn btn-outline-navy" href="<?= h($regulationUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-book" aria-hidden="true"></i> อ่าน/ดาวน์โหลดระเบียบการ</a>
            <?php endif; ?>
            <?php if ($formUrl !== '') : ?>
                <a class="btn btn-outline-navy" href="<?= h($formUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-file-earmark-arrow-down" aria-hidden="true"></i> แบบฟอร์ม นร.01.1</a>
            <?php endif; ?>
        </section>
    </main>
    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
    <?php if ($phase === 'notyet') : ?>
    <script>
        // นับถอยหลังถึงเวลาเปิด ใช้เวลาเซิร์ฟเวอร์เป็นฐาน ครบเวลาแล้วโหลดหน้าใหม่
        (function () {
            const box = document.getElementById('countdown');
            const text = document.getElementById('countdownText');
            const start = Number(box.dataset.start) * 1000;
            const offset = Number(box.dataset.now) * 1000 - Date.now();
            function tick() {
                const left = start - (Date.now() + offset);
                if (left <= 0) { location.reload(); return; }
                const s = Math.floor(left / 1000);
                const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
                text.textContent = `อีก ${d} วัน ${h} ชั่วโมง ${m} นาที ${s % 60} วินาที`;
            }
            tick();
            setInterval(tick, 1000);
        })();
    </script>
    <?php endif; ?>
</body>
</html>
