<?php
session_start();

require './config/db.php';
require './functions/Html.php';
require './functions/Auth.php';

if (isset($_SESSION['studentId'])) {
    header("Location: account.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentId = isset($_POST['studentId']) && is_string($_POST['studentId']) ? trim($_POST['studentId']) : '';
    $cid = isset($_POST['cid']) && is_string($_POST['cid']) ? trim($_POST['cid']) : '';

    if ($student = Auth($conn, $studentId, $cid)) {
        session_regenerate_id(true);
        $_SESSION['studentId'] = $student['id'];
        header("Location: ./account.php");
        exit();
    }
    // เก็บเฉพาะเลขประจำตัวนักเรียนไว้ใส่ช่องเดิม ไม่เก็บและไม่แสดงเลขประจำตัวประชาชนกลับ
    $_SESSION['error'] = 'เลขประจำตัวนักเรียนหรือเลขประจำตัวประชาชนไม่ถูกต้อง';
    $_SESSION['studentIdTried'] = mb_substr($studentId, 0, 20);
    header("Location: ./auth.php");
    exit();
}

$error = $_SESSION['error'] ?? null;
$studentIdTried = $_SESSION['studentIdTried'] ?? '';
unset($_SESSION['error'], $_SESSION['studentIdTried']);
$pageTitle = 'เข้าสู่ระบบ';
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page page-narrow">
        <h1>เข้าสู่ระบบ</h1>
        <p class="lead-text">ใช้เลขประจำตัวนักเรียน และเลขประจำตัวประชาชน 13 หลัก</p>

        <?php if ($error !== null) : ?>
            <div class="notice notice-err" role="alert">
                <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
                <div><?= h($error) ?></div>
            </div>
        <?php endif; ?>

        <form method="post" action="./auth.php" class="card-x form-stack" id="loginForm" autocomplete="off">
            <div>
                <label class="form-label" for="studentId">เลขประจำตัวนักเรียน</label>
                <input class="form-control" id="studentId" type="text" name="studentId" inputmode="numeric" autocomplete="off"
                    value="<?= h($studentIdTried) ?>" placeholder="กรอกเลขประจำตัวนักเรียน" required <?= $studentIdTried === '' ? 'autofocus' : '' ?>>
            </div>
            <div>
                <label class="form-label" for="cid">เลขประจำตัวประชาชน 13 หลัก</label>
                <input class="form-control" id="cid" type="text" name="cid" inputmode="numeric" autocomplete="off"
                    maxlength="13" placeholder="กรอกเลข 13 หลัก" aria-describedby="cidCount" required <?= $studentIdTried !== '' ? 'autofocus' : '' ?>>
                <p class="field-hint" id="cidCount" aria-live="polite">ต้องมี 13 หลัก</p>
            </div>
            <button class="btn btn-primary" type="submit">เข้าสู่ระบบ</button>
        </form>
    </main>
    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
    <script>
        const cid = document.getElementById('cid');
        const cidCount = document.getElementById('cidCount');
        function showCount() {
            cid.value = cid.value.replace(/\D/g, '').slice(0, 13); // รับเฉพาะตัวเลข
            const n = cid.value.length;
            cidCount.textContent = n === 13 ? 'ครบ 13 หลักแล้ว' : n === 0 ? 'ต้องมี 13 หลัก' : `ต้องมี 13 หลัก (กรอกแล้ว ${n} หลัก)`;
            cidCount.classList.toggle('is-ok', n === 13);
        }
        cid.addEventListener('input', showCount);
    </script>
</body>

</html>
