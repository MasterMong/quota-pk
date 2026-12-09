<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Plan.php';
require './functions/Auth.php';
require './functions/View.php';

if (!isset($_SESSION['studentId'])) {
    header("Location: ./auth.php");
    exit();
}

$student = getStudent($conn, $_SESSION['studentId']);


if (isset($student['plan']) && $student['plan'] !== '') {
    header("Location: ./info.php");
    exit();
}

if (isset($_SESSION['agree'])) {
    header('location: ./choose.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'){
    $_SESSION['agree'] = true;
    header('location:./choose.php');
    exit();
}

$plans = getPlans($conn);
$pageTitle = 'ข้อมูลของฉัน';
$step = 1;
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page page-narrow">
        <?php require 'components/stepper.php'; ?>
        <?php require 'components/profileInfo.php'; ?>

        <h2>แนวปฏิบัติและข้อควรทราบ</h2>
        <form method="post" action="" id="agreeForm">
            <div class="card-x rules">
                <p>ในการสมัครเรียนชั้นมัธยมศึกษาปีที่ 4 ประเภทนักเรียนชั้นมัธยมศึกษาปีที่ 3 เดิม โรงเรียนภูเขียว มีแนวปฏิบัติและข้อควรทราบ ดังนี้</p>
                <ul>
                    <li>มีแผนการเรียนให้สมัครทั้งสิ้น <?= count($plans) ?> แผนการเรียน ดังนี้
                        <ol>
                            <?php foreach ($plans as $plan) : ?>
                                <li><?= planNameHtml($plan['name']) ?></li>
                            <?php endforeach; ?>
                        </ol>
                    </li>
                    <li>นักเรียน<strong>เลือกสมัครได้สูงสุด <?= MAX_CHOICES ?> แผนการเรียน โดยเรียงลำดับที่ต้องการ</strong> และยืนยันได้เพียง 1 ครั้ง</li>
                    <li>คณะกรรมการจะคัดกรองตามคุณสมบัติและเกณฑ์ภายหลังว่านักเรียนได้เรียนแผนใด การเลือกอันดับไม่ได้หมายความว่าได้รับการคัดเลือกแล้ว</li>
                    <li>หากต้องการเปลี่ยนแปลงแผนการเรียนที่สมัครนักเรียนจะต้องส่งแบบฟอร์ม <a href="https://drive.google.com/file/d/17p5Unp99m6RwB53ny6BSSKGPxJb9n6fU/view?usp=sharing" target="_blank" rel="noopener">นร.01.1</a> ที่ห้องวิชาการ โรงเรียนภูเขียว</li>
                </ul>
            </div>
            <label class="tick-card" for="agree">
                <input class="tick-input" type="checkbox" id="agree" name="agree" required>
                <span>รับทราบ: ข้าพเจ้ารับทราบข้อกำหนดและเงื่อนไขการสมัครเรียนชั้นมัธยมศึกษาปีที่ 4 โรงเรียนภูเขียวดังที่ปรากฏด้านบนเรียบร้อยแล้ว</span>
            </label>
            <div class="sticky-bar">
                <button class="btn btn-primary" type="submit" id="nextBtn">ถัดไป: เลือกแผน</button>
            </div>
        </form>
    </main>

    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
    <script>
        const agree = document.getElementById('agree');
        const nextBtn = document.getElementById('nextBtn');
        agree.addEventListener('change', () => { nextBtn.disabled = !agree.checked; });
        nextBtn.disabled = !agree.checked;
    </script>
</body>

</html>
