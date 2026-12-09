<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Auth.php';
require './functions/Plan.php';
require './functions/View.php';

if (!isset($_SESSION['studentId'])) {
    header("Location: ./auth.php");
    exit();
}

$student = getStudent($conn, $_SESSION['studentId']);


if (!isset($student['plan']) || $student['plan'] === '') {
    header("Location: ./account.php");
    exit();
}

// แผนที่เลือกเรียงตามอันดับ (อ่านรวมแผนที่ปิดไปแล้วด้วย)
$allPlans = array_column($conn->query('SELECT * FROM plans')->fetchAll(PDO::FETCH_ASSOC), null, 'code');
$choices = studentChoices($student);
$pageTitle = 'ผลการสมัคร';
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page page-narrow">
        <div class="notice notice-ok" role="status">
            <i class="bi bi-check-circle" aria-hidden="true"></i>
            <div><strong>ส่งใบสมัครแล้ว</strong><br>ใบสมัครถูกล็อกแล้ว แก้ไขเองในระบบไม่ได้</div>
        </div>

        <?php require 'components/studentCard.php'; ?>

        <h1 class="page-title">แผนการเรียนที่สมัคร</h1>
        <p class="result-status"><i class="bi bi-hourglass-split" aria-hidden="true"></i> ผลการคัดเลือก: <strong>รอประกาศ</strong></p>
        <p>คณะกรรมการจะคัดกรองตามคุณสมบัติและเกณฑ์ภายหลังว่านักเรียนได้เรียนแผนใด</p>

        <?php foreach ($choices as $index => $code) : ?>
            <?php
            $plan = $allPlans[$code] ?? null;
            if ($plan === null) continue;
            $rules = planCriteriaView($student, $plan);
            $questionAnswers = getStudentQuestionAnswers($conn, $_SESSION['studentId'], $code);
            ?>
            <section class="card-x result-plan" style="<?= h(planStyle($code)) ?>">
                <p class="review-title"><span class="rank-dot"><?= $index + 1 ?></span> <span>อันดับ <?= $index + 1 ?>: <?= planNameHtml($plan['name']) ?></span></p>
                <p class="plan-chips"><?= planMatchChip($rules) ?></p>
                <ul class="crit-list">
                    <?php foreach ($rules as $rule) : ?>
                        <li class="<?= $rule['ok'] ? 'is-ok' : 'is-err' ?>">
                            <i class="bi <?= $rule['ok'] ? 'bi-check-lg' : 'bi-x-lg' ?>" aria-hidden="true"></i>
                            <span class="visually-hidden"><?= $rule['ok'] ? 'ผ่าน' : 'ไม่ผ่าน' ?>:</span>
                            <?= h($rule['label']) ?><?= $rule['own'] !== null ? ' (ของฉัน ' . h($rule['own']) . ')' : '' ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($questionAnswers) : ?>
                    <h2 class="result-sub">คำตอบของฉัน</h2>
                    <ul class="answer-list">
                        <?php foreach ($questionAnswers as $qa) : ?>
                            <li>
                                <span><?= h($qa['question']) ?></span>
                                <span class="chip <?= $qa['answer'] === null ? 'chip-muted' : ((int)$qa['answer'] === 1 ? 'chip-ok' : 'chip-neutral') ?>">
                                    <?= $qa['answer'] === null ? 'ไม่ได้ตอบ' : ((int)$qa['answer'] === 1 ? 'ใช่' : 'ไม่ใช่') ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

        <p class="notice notice-info">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>สมัครได้ทุกแผน คณะกรรมการจะพิจารณาภายหลัง</span>
        </p>
        <div class="card-x">
            <h2 class="result-sub">ต้องการเปลี่ยนแผนที่สมัคร</h2>
            <p class="mb-0">ส่งแบบฟอร์ม <a href="https://drive.google.com/file/d/17p5Unp99m6RwB53ny6BSSKGPxJb9n6fU/view?usp=sharing" target="_blank" rel="noopener">นร.01.1</a> ที่ห้องวิชาการ โรงเรียนภูเขียว</p>
        </div>
    </main>

    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
</body>

</html>
