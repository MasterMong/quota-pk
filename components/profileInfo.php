<?php
// ข้อมูลของนักเรียนและผลการเรียน (ขั้นที่ 1) ใช้ $student ของหน้า ถ้าไม่มีจะอ่านจาก session
require_once __DIR__ . '/../functions/View.php';
$student ??= getStudent($conn, $_SESSION['studentId']);
$behaviorOk = (int)$student['behavior_pass'] === 1;
$gradeFail = (int)$student['GPA_Fail'] === 1;
?>
<div class="card-x student-card student-card-big">
    <div>
        <p class="student-greet">สวัสดี</p>
        <p class="student-name"><?= h($student['name']) ?></p>
        <p class="student-meta">รหัสนักเรียน <?= h($student['student_id']) ?> · <?= h($student['room']) ?> เลขที่ <?= h($student['student_number']) ?></p>
    </div>
</div>

<h2>ผลการเรียนของฉัน</h2>
<div class="grade-grid">
    <div class="card-x grade-tile"><span class="grade-value"><?= h(formatGpa($student['GPAX'])) ?></span><span class="grade-label">เกรดเฉลี่ย 5 ภาคเรียน (GPAX)</span></div>
    <div class="card-x grade-tile"><span class="grade-value"><?= h(formatGpa($student['GPA_MAT'])) ?></span><span class="grade-label">คณิตศาสตร์</span></div>
    <div class="card-x grade-tile"><span class="grade-value"><?= h(formatGpa($student['GPA_SCI'])) ?></span><span class="grade-label">วิทยาศาสตร์</span></div>
    <div class="card-x grade-tile">
        <span class="grade-value"><?= $behaviorOk ? 'ผ่าน' : 'ไม่ผ่าน' ?></span>
        <span class="grade-label">คะแนนความประพฤติ</span>
    </div>
</div>
<p class="grade-chips">
    <?= $behaviorOk ? statusChip(true, 'ความประพฤติผ่าน') : statusChip(false, 'ความประพฤติไม่ผ่าน') ?>
    <?= $gradeFail ? statusChip(false, 'มีผลการเรียน 0 ร มส มผ') : statusChip(true, 'ไม่มีผลการเรียน 0 ร มส มผ') ?>
</p>
<?php if ($gradeFail) : ?>
    <div class="notice notice-warn">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <div>มีผลการเรียน 0 ร มส หรือ มผ ค้างอยู่ จึงไม่ผ่านเงื่อนไขของทุกแผนและสมัครไม่ได้ หากข้อมูลไม่ถูกต้อง ติดต่อห้องวิชาการ</div>
    </div>
<?php endif; ?>
<?php if (!$behaviorOk) : ?>
    <div class="notice notice-warn">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <div>คะแนนความประพฤติไม่ผ่าน จึงไม่ผ่านเงื่อนไขของทุกแผนและสมัครไม่ได้ หากข้อมูลไม่ถูกต้อง ติดต่อห้องวิชาการ</div>
    </div>
<?php endif; ?>
