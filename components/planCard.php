<?php
// การ์ดแผนในขั้นที่ 2 ใช้ $plan $student $isOpen
$code = $plan['code'];
$rules = planCriteriaView($student, $plan);
$eligible = meetsPlan($student, $plan);
$cardBody = '
        <span class="plan-title">' . planNameHtml(planShortName($plan['name'])) . '</span>
        <span class="plan-chips">' . roomChip($code, $plan['name']) . ' ' . ($eligible ? planMatchChip($rules) : statusChip(false, 'ไม่ผ่านเงื่อนไข จึงไม่สามารถสมัครได้')) . '</span>
        <span class="plan-count">เลือกเป็นอันดับ 1 แล้ว ' . (int)$plan['num_first'] . ' คน</span>';
?>
<div class="plan-card<?= $isOpen ? '' : ' is-view' ?><?= $eligible ? '' : ' is-ineligible' ?>" data-code="<?= h($code) ?>" data-name="<?= h($plan['name']) ?>" data-short="<?= h(planShortName($plan['name'])) ?>"
    style="<?= h(planStyle($code)) ?>">
    <?php if ($isOpen && $eligible) : ?>
        <button type="button" class="plan-pick" aria-pressed="false">
            <?= $cardBody ?>
            <span class="plan-rank" aria-hidden="true"></span>
            <span class="visually-hidden plan-rank-text">ยังไม่ได้เลือก</span>
        </button>
    <?php else : ?>
        <div class="plan-pick"><?= $cardBody ?></div>
    <?php endif; ?>
    <p class="plan-locked-hint" hidden>เลือกครบ <?= MAX_CHOICES ?> แผนแล้ว</p>
    <button type="button" class="plan-crit-toggle" aria-expanded="false" aria-controls="crit-<?= h($code) ?>">ดูเกณฑ์</button>
    <ul class="plan-crit" id="crit-<?= h($code) ?>" hidden>
        <?php foreach ($rules as $rule) : ?>
            <li class="<?= $rule['ok'] ? 'is-ok' : 'is-err' ?>">
                <i class="bi <?= $rule['ok'] ? 'bi-check-lg' : 'bi-x-lg' ?>" aria-hidden="true"></i>
                <span class="visually-hidden"><?= $rule['ok'] ? 'ผ่าน' : 'ไม่ผ่าน' ?>:</span>
                <?= h($rule['label']) ?><?= $rule['own'] !== null ? ' (ของฉัน ' . h($rule['own']) . ')' : '' ?>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
