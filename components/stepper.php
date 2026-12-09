<?php
// ตัวบอกขั้นตอน ตั้ง $step เป็น 1-3 (หน้า choose เปลี่ยนค่านี้ด้วยสคริปต์)
$stepNames = [1 => 'ข้อมูลของฉัน', 2 => 'เลือกแผน', 3 => 'ยืนยัน'];
?>
<ol class="stepper" id="stepper" aria-label="ขั้นตอนการสมัคร">
    <?php foreach ($stepNames as $number => $label) : ?>
        <li class="<?= $number === $step ? 'is-current' : ($number < $step ? 'is-done' : '') ?>" data-step="<?= $number ?>"<?= $number === $step ? ' aria-current="step"' : '' ?>>
            <span class="stepper-no"><?= $number ?></span> <span class="stepper-label"><?= h($label) ?></span>
        </li>
    <?php endforeach; ?>
</ol>
