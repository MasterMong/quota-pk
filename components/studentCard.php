<?php // บัตรชื่อนักเรียนแบบย่อ ใช้ $student ของหน้า ?>
<div class="card-x student-card">
    <span class="avatar" aria-hidden="true"><i class="bi bi-person"></i></span>
    <div>
        <p class="student-name"><?= h($student['name']) ?></p>
        <p class="student-meta">รหัสนักเรียน <?= h($student['student_id']) ?> · <?= h($student['room']) ?> เลขที่ <?= h($student['student_number']) ?></p>
    </div>
</div>
