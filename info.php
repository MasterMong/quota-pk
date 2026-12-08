<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Auth.php';
require './functions/Plan.php';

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

?>


<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สถานะการสมัคร | โรงเรียนภูเขียว</title>
    <?php require 'helper/source/icon.php'; ?>
    <link rel="stylesheet" href="helper/bootstrap/css/bootstrap.min.css">
    <script src="https://kit.fontawesome.com/5134196601.js" crossorigin="anonymous"></script>
    <link rel="stylesheet" href="https://unpkg.com/aos@2.3.1/dist/aos.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="helper/style.css">
</head>

<body>
    <?php require('helper/source/header.php'); ?>
    <main>
        <div class="container">
            <?php include './components/profileInfo.php'; ?>
            <hr>
            <div class="card-background mb-3" data-aos="zoom-in" data-aos-delay="150" data-aos-duration="1000">
                <h4 class="mb-2">แผนการเรียนที่สมัคร</h4>
                <p class="text-muted mb-2">คณะกรรมการจะคัดกรองตามคุณสมบัติและเกณฑ์ภายหลังว่านักเรียนได้เรียนแผนใด</p>
                <p class="fw-bold mb-4">ผลการคัดเลือก: รอประกาศ</p>
                <?php foreach ($choices as $index => $code) : ?>
                    <?php
                    $plan = $allPlans[$code] ?? null;
                    if ($plan === null) continue;
                    $questionAnswers = getStudentQuestionAnswers($conn, $_SESSION['studentId'], $code);
                    ?>
                    <?php if ($index > 0) : ?>
                        <hr>
                    <?php endif; ?>
                    <div class="row mb-3">
                        <div class="col-md-4">
                            <img class="img-fluid card-img-top2 info" src="helper/plan/<?= h($plan['img_cover']) ?>" alt="">
                        </div>
                        <div class="col-md-8 mt-3">
                            <span class="badge bg-success fs-6">อันดับ <?= $index + 1 ?></span>
                            <p id="p-plan--info">แผนการเรียน<?= h($plan['name']) ?></p>
                            <ul class="list-unstyled">
                                <?php foreach (planCriteria($student, $plan) as $rule) : ?>
                                    <li><span class="<?= $rule['ok'] ? 'text-success' : 'text-danger' ?>" aria-label="<?= $rule['ok'] ? 'ผ่าน' : 'ไม่ผ่าน' ?>"><?= $rule['ok'] ? '✓' : '✗' ?></span> <?= h($rule['label']) ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($questionAnswers) : ?>
                                <h6>คำตอบของคุณ</h6>
                                <ul class="list-group">
                                    <?php foreach ($questionAnswers as $qa) : ?>
                                        <li class="list-group-item">
                                            <div class="fw-bold"><?= h($qa['question']) ?></div>
                                            <span class="badge <?= (int)$qa['answer'] === 1 ? 'bg-success' : 'bg-secondary' ?>">
                                                <?= $qa['answer'] === null ? 'ไม่ได้ตอบ' : ((int)$qa['answer'] === 1 ? 'ใช่' : 'ไม่ใช่') ?>
                                            </span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div>
                    <hr>
                    <p>หากต้องการเปลี่ยนแปลงแผนการเรียนให้นักเรียนส่งแบบฟอร์ม <a href="https://drive.google.com/file/d/17p5Unp99m6RwB53ny6BSSKGPxJb9n6fU/view?usp=sharing" target="_blank">นร.01.1</a> ที่ห้องวิชาการ โรงเรียนภูเขียว</p>
                </div>
            </div>
        </div>
    </main>
    <?php require 'helper/source/footer.php' ?>
    <?php require 'helper/source/script.php' ?>
    <script>
        AOS.init();
    </script>
</body>

</html>