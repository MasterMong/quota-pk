<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Plan.php';
require './functions/Auth.php';
require './functions/Setting.php';
require './functions/View.php';

$settings = getSystemSettings($conn);

if (!isset($_SESSION['studentId'])) {
    header("Location: ./auth.php");
    exit();
}
$student = getStudent($conn, $_SESSION['studentId']);

if (!isset($_SESSION['agree'])) {
    header('location: ./account.php');
    exit();
}

if (isset($student['plan']) && $student['plan'] !== '') {
    header("Location: ./info.php");
    exit();
}

$isOpen = registrationOpen($settings);
$phase = registrationPhase($settings);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid()) {
        $error = 'หน้านี้หมดอายุ กรุณาเลือกใหม่อีกครั้ง';
    } elseif (!$isOpen) {
        $error = 'ปิดรับสมัครแล้ว';
    } else {
        $error = submitChoices($conn, $_SESSION['studentId'], $_POST['plans'] ?? null, $_POST['questions'] ?? []);
        if ($error === null) {
            header('location:./info.php');
            exit();
        }
    }
}

$plans = getPlans($conn);
// เลือกได้เฉพาะแผนที่นักเรียนผ่านเงื่อนไข
$eligibleCodes = array_column(array_filter($plans, fn($plan) => meetsPlan($student, $plan)), 'code');

// เมื่อบันทึกไม่สำเร็จ เก็บอันดับที่เลือกไว้และไปที่ขั้นที่ 3 ต่อ
$picked = [];
if ($error !== null && is_array($_POST['plans'] ?? null)) {
    foreach ($_POST['plans'] as $code) {
        if (is_string($code) && in_array($code, $eligibleCodes, true) && !in_array($code, $picked, true)) {
            $picked[] = $code;
        }
    }
    $picked = array_slice($picked, 0, MAX_CHOICES);
}
$postedAnswers = is_array($_POST['questions'] ?? null) ? $_POST['questions'] : [];

$groups = [
    'sci' => ['สายวิทยาศาสตร์และเทคโนโลยี', 'bi-flask'],
    'art' => ['สายศิลป์', 'bi-palette'],
];
$step = $picked && $isOpen ? 3 : 2;
$pageTitle = 'เลือกแผนการเรียน';
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page page-narrow<?= $isOpen ? ' has-tray' : '' ?>">
        <?php require 'components/stepper.php'; ?>

        <?php if (!$isOpen) : ?>
            <div class="notice notice-warn" role="status">
                <i class="bi bi-lock" aria-hidden="true"></i>
                <div><strong><?= $phase === 'notyet' ? 'ยังไม่เปิดรับสมัคร' : 'ปิดรับสมัครแล้ว' ?></strong><br>
                    ดูแผนการเรียนและเกณฑ์ได้ แต่ยังเลือกและยืนยันการสมัครไม่ได้</div>
            </div>
        <?php endif; ?>

        <form method="post" id="pickPlan" novalidate>
            <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
            <div id="planInputs"></div>
            <div class="notice notice-err" id="serverError" role="alert"<?= $error === null ? ' hidden' : '' ?>>
                <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
                <div><?= $error !== null ? h($error) : '' ?></div>
            </div>

            <!-- ขั้นที่ 2: เลือกแผน -->
            <section id="stepPick" aria-labelledby="pickTitle"<?= $step === 3 ? ' hidden' : '' ?>>
                <h1 class="page-title" id="pickTitle" tabindex="-1">เลือกแผนการเรียน</h1>
                <?php if (!$eligibleCodes) : ?>
                    <div class="notice notice-warn" id="noEligible">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <div><strong>ไม่มีแผนการเรียนที่ผ่านเงื่อนไข จึงสมัครไม่ได้</strong><br>
                            หากข้อมูลผลการเรียนหรือความประพฤติไม่ถูกต้อง ติดต่อห้องวิชาการ โรงเรียนภูเขียว</div>
                    </div>
                <?php endif; ?>
                <p>เลือกได้ 1 ถึง <?= MAX_CHOICES ?> แผน แตะแผนที่ต้องการตามลำดับ แผนที่แตะก่อนคืออันดับ 1</p>
                <div class="notice notice-info">
                    <i class="bi bi-info-circle" aria-hidden="true"></i>
                    <div><strong>เลือกได้เฉพาะแผนที่ผ่านเงื่อนไข</strong><br>
                        แผนที่ไม่ผ่านเงื่อนไขจะแสดงเป็นสีจางและสมัครไม่ได้ แตะ “ดูเกณฑ์” เพื่อดูว่าไม่ผ่านข้อใด</div>
                </div>

                <?php foreach ($groups as $groupKey => [$groupTitle, $groupIcon]) : ?>
                    <h2 class="group-title"><i class="bi <?= $groupIcon ?>" aria-hidden="true"></i> <?= h($groupTitle) ?></h2>
                    <div class="plan-list">
                        <?php foreach ($plans as $plan) : ?>
                            <?php if (planGroup($plan['code']) !== $groupKey) continue; ?>
                            <?php include './components/planCard.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </section>

            <!-- ขั้นที่ 3: ตรวจสอบและยืนยัน -->
            <section id="stepReview" aria-labelledby="reviewTitle"<?= $step === 3 ? '' : ' hidden' ?>>
                <h1 class="page-title" id="reviewTitle" tabindex="-1">ตรวจสอบและยืนยัน</h1>

                <h2>อันดับที่เลือก</h2>
                <ol class="review-list" id="reviewList"></ol>

                <div id="questionBlock">
                    <h2>คำถามของแผนที่เลือก</h2>
                    <div id="questionList">
                        <?php foreach ($plans as $plan) : ?>
                            <?php $questions = getPlanQuestions($conn, $plan['code']); ?>
                            <?php if ($questions) : ?>
                                <fieldset class="plan-questions" data-code="<?= h($plan['code']) ?>" style="<?= h(planStyle($plan['code'])) ?>" hidden disabled>
                                    <legend><?= planNameHtml($plan['name']) ?></legend>
                                    <?php foreach ($questions as $question) : ?>
                                        <div class="card-x question" data-required="<?= (int)$question['required'] ?>">
                                            <p class="question-text"><?= h($question['question']) ?> <?php if ($question['required']) : ?><span class="req">จำเป็น</span><?php endif; ?></p>
                                            <div class="yesno">
                                                <?php foreach (['1' => 'ใช่', '0' => 'ไม่ใช่'] as $value => $label) : ?>
                                                    <label class="yesno-opt">
                                                        <input type="radio" name="questions[<?= (int)$question['id'] ?>]" value="<?= $value ?>"
                                                            <?= ($postedAnswers[$question['id']] ?? null) === (string)$value ? 'checked' : '' ?>>
                                                        <span><?= $label ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </fieldset>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="notice notice-err" id="reviewError" role="alert" hidden>
                    <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>
                    <div id="reviewErrorText"></div>
                </div>

                <div class="notice notice-warn">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    <div><strong>ยืนยันได้ครั้งเดียว</strong> แก้ไขภายหลังต้องยื่นแบบ <?= formNr011() ?> ที่ห้องวิชาการ</div>
                </div>
                <label class="tick-card" for="reviewed">
                    <input class="tick-input" type="checkbox" id="reviewed">
                    <span>ฉันตรวจสอบอันดับแล้ว และเข้าใจว่าแก้ไขไม่ได้</span>
                </label>
                <div class="sticky-bar sticky-bar-split">
                    <button type="button" class="btn btn-outline-primary" id="backBtn"><i class="bi bi-arrow-left" aria-hidden="true"></i> ย้อนกลับ</button>
                    <button type="button" class="btn btn-gold" id="confirmBtn" disabled>ยืนยันการสมัคร</button>
                </div>
            </section>
        </form>
    </main>

    <?php if ($isOpen) : ?>
        <div class="tray sticky-bar" id="tray"<?= $step === 3 || !$eligibleCodes ? ' hidden' : '' ?>>
            <div class="tray-inner">
                <ol class="tray-list" id="trayList" aria-label="แผนที่เลือก"></ol>
                <button type="button" class="btn btn-primary" id="nextBtn" disabled></button>
            </div>
        </div>
    <?php endif; ?>

    <!-- กล่องรหัสยืนยัน สร้างและตรวจโดยฟังก์ชัน confirmWithCode() -->
    <div class="modal fade" id="codeModal" tabindex="-1" aria-labelledby="codeTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title" id="codeTitle">ยืนยันการสมัครเรียน</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="ปิด"></button>
                </div>
                <div class="modal-body">
                    <ol class="code-summary" id="codeSummary"></ol>
                    <p class="mb-2">พิมพ์เลข <strong class="code-number" id="codeNumber"></strong> เพื่อยืนยัน</p>
                    <label class="visually-hidden" for="codeInput">รหัสยืนยัน</label>
                    <input class="form-control code-input" id="codeInput" type="text" inputmode="numeric" autocomplete="off" maxlength="6">
                    <p class="field-error" id="codeError" role="alert" hidden><i class="bi bi-x-circle" aria-hidden="true"></i> คุณใส่รหัสยืนยันผิดโปรดลองใหม่อีกครั้ง</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="button" class="btn btn-gold" id="codeOk">ยืนยัน</button>
                </div>
            </div>
        </div>
    </div>

    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
    <script>
        const maxChoices = <?= MAX_CHOICES ?>;
        const isOpen = <?= $isOpen ? 'true' : 'false' ?>;
        const cards = [...document.querySelectorAll('.plan-card')];
        const byCode = code => cards.find(card => card.dataset.code === code);
        let chosen = <?= json_encode($picked, JSON_HEX_TAG) ?>; // รหัสแผนเรียงตามอันดับ

        const $ = id => document.getElementById(id);
        const stepPick = $('stepPick'), stepReview = $('stepReview'), tray = $('tray');

        function el(tag, className, text) {
            const node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function iconButton(icon, label, onClick, disabled) {
            const button = el('button', 'icon-btn');
            button.type = 'button';
            button.disabled = !!disabled;
            button.setAttribute('aria-label', label);
            button.append(el('i', 'bi ' + icon));
            button.firstChild.setAttribute('aria-hidden', 'true');
            button.addEventListener('click', onClick);
            return button;
        }

        const eligible = card => !card.classList.contains('is-ineligible');

        function toggle(code) {
            if (!eligible(byCode(code))) return;
            if (chosen.includes(code)) {
                chosen = chosen.filter(item => item !== code);
            } else if (chosen.length < maxChoices) {
                chosen.push(code);
            }
            render();
        }

        function move(index, delta) {
            const to = index + delta;
            if (to < 0 || to >= chosen.length) return;
            [chosen[index], chosen[to]] = [chosen[to], chosen[index]];
            renderReview();
        }

        function remove(code) {
            chosen = chosen.filter(item => item !== code);
            if (!chosen.length) {
                render();
                showStep(2);
            } else {
                renderReview();
            }
        }

        function renderPick() {
            const full = chosen.length >= maxChoices;
            cards.forEach(card => {
                const rank = chosen.indexOf(card.dataset.code) + 1;
                const pick = card.querySelector('button.plan-pick');
                card.classList.toggle('is-picked', rank > 0);
                const locked = !rank && full && eligible(card);
                card.classList.toggle('is-disabled', locked);
                card.querySelector('.plan-locked-hint').hidden = !locked;
                if (!pick) return;
                pick.setAttribute('aria-pressed', rank ? 'true' : 'false');
                pick.disabled = !rank && full;
                card.querySelector('.plan-rank').textContent = rank || '';
                card.querySelector('.plan-rank-text').textContent = rank ? `เลือกเป็นอันดับ ${rank}` : 'ยังไม่ได้เลือก';
            });
            if (!tray) return;
            $('trayList').replaceChildren(...(chosen.length ? chosen : [null]).map((code, index) => {
                if (code === null) return el('li', 'tray-empty', 'ยังไม่ได้เลือกแผน');
                const item = el('li', 'tray-item');
                item.style.cssText = byCode(code).getAttribute('style');
                item.append(el('span', 'rank-dot', index + 1), ' ', el('span', null, byCode(code).dataset.short));
                return item;
            }));
            $('nextBtn').disabled = chosen.length === 0;
            $('nextBtn').textContent = `ถัดไป: ตรวจสอบ (${chosen.length} แผน)`;
        }

        function renderReview() {
            $('reviewList').replaceChildren(...chosen.map((code, index) => {
                const card = byCode(code);
                const item = el('li', 'card-x review-item');
                item.style.cssText = card.getAttribute('style');
                const info = el('div', 'review-info');
                const title = el('p', 'review-title');
                title.append(el('span', 'rank-dot', index + 1), ' ', el('span', null, card.dataset.name));
                const chips = el('p', 'plan-chips');
                chips.innerHTML = card.querySelector('.plan-chips').innerHTML; // HTML นี้สร้างจากเซิร์ฟเวอร์เอง
                info.append(title, chips);
                const tools = el('div', 'review-tools');
                tools.append(
                    iconButton('bi-chevron-up', `เลื่อนอันดับ ${index + 1} ขึ้น`, () => move(index, -1), index === 0),
                    iconButton('bi-chevron-down', `เลื่อนอันดับ ${index + 1} ลง`, () => move(index, 1), index === chosen.length - 1),
                    iconButton('bi-x-lg', 'เอาแผนนี้ออก', () => remove(code))
                );
                item.append(info, tools);
                return item;
            }));

            // แสดงเฉพาะคำถามของแผนที่เลือก เรียงตามอันดับ
            const list = $('questionList');
            let shown = 0;
            list.querySelectorAll('.plan-questions').forEach(set => { set.disabled = true; set.hidden = true; });
            chosen.forEach(code => {
                const set = list.querySelector(`.plan-questions[data-code="${code}"]`);
                if (!set) return;
                set.disabled = false;
                set.hidden = false;
                list.append(set);
                shown++;
            });
            $('questionBlock').hidden = shown === 0;
        }

        function render() {
            renderPick();
            if (!stepReview.hidden) renderReview();
        }

        function showStep(step) {
            stepPick.hidden = step !== 2;
            stepReview.hidden = step !== 3;
            if (tray) tray.hidden = step !== 2;
            document.querySelectorAll('#stepper li').forEach(item => {
                const number = Number(item.dataset.step);
                item.classList.toggle('is-current', number === step);
                item.classList.toggle('is-done', number < step);
                if (number === step) item.setAttribute('aria-current', 'step'); else item.removeAttribute('aria-current');
            });
            if (step === 3) renderReview();
            window.scrollTo(0, 0);
            $(step === 3 ? 'reviewTitle' : 'pickTitle').focus({ preventScroll: true });
        }

        function submitApplication() {
            $('planInputs').replaceChildren(...chosen.map(code => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'plans[]';
                input.value = code;
                return input;
            }));
            $('pickPlan').submit();
        }

        // กล่องรหัสยืนยัน ถ้าจะเลิกใช้รหัส ให้เรียก submitApplication() แทน confirmWithCode() ที่ปุ่มยืนยัน
        function confirmWithCode() {
            const randomCode = String(Math.floor(100000 + Math.random() * 900000));
            const modalEl = $('codeModal');
            $('codeNumber').textContent = randomCode;
            $('codeInput').value = '';
            $('codeError').hidden = true;
            $('codeSummary').replaceChildren(...chosen.map((code, index) => {
                const item = el('li');
                item.append(el('span', 'rank-dot', index + 1), ' ', byCode(code).dataset.name);
                return item;
            }));
            const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl); // Bootstrap 5.0 ไม่มี getOrCreateInstance
            $('codeOk').onclick = () => {
                if ($('codeInput').value.trim() !== randomCode) {
                    $('codeError').hidden = false;
                    $('codeInput').focus();
                    return;
                }
                $('codeOk').disabled = true;
                submitApplication();
            };
            modalEl.addEventListener('shown.bs.modal', () => $('codeInput').focus(), { once: true });
            modal.show();
        }

        function showReviewError(message) {
            $('reviewErrorText').textContent = message;
            $('reviewError').hidden = false;
            $('reviewError').scrollIntoView({ block: 'center' });
        }

        cards.forEach(card => {
            card.querySelector('button.plan-pick')?.addEventListener('click', () => toggle(card.dataset.code));
            const crit = card.querySelector('.plan-crit-toggle');
            crit.addEventListener('click', () => {
                const list = $(crit.getAttribute('aria-controls'));
                const open = list.hidden;
                list.hidden = !open;
                crit.setAttribute('aria-expanded', open ? 'true' : 'false');
                crit.textContent = open ? 'ซ่อนเกณฑ์' : 'ดูเกณฑ์';
            });
        });

        // กด Enter ในฟอร์มต้องไม่ส่งข้อมูลข้ามขั้นตอนยืนยัน
        $('pickPlan').addEventListener('submit', event => event.preventDefault()); // form.submit() ในโค้ดไม่ผ่านตัวนี้

        if (isOpen) {
            $('nextBtn').addEventListener('click', () => { if (chosen.length) showStep(3); });
            $('backBtn').addEventListener('click', () => showStep(2));
            $('reviewed').addEventListener('change', () => { $('confirmBtn').disabled = !$('reviewed').checked; });
            $('confirmBtn').addEventListener('click', () => {
                $('reviewError').hidden = true;
                if (!$('reviewed').checked || !chosen.length) return;
                const missing = [...document.querySelectorAll('.plan-questions:not([disabled]) .question[data-required="1"]')]
                    .filter(question => !question.querySelector('input:checked'));
                if (missing.length) {
                    missing.forEach(question => question.classList.add('is-missing'));
                    showReviewError('กรุณาตอบคำถามที่จำเป็นทั้งหมด');
                    return;
                }
                confirmWithCode();
            });
            $('questionList').addEventListener('change', event => event.target.closest('.question')?.classList.remove('is-missing'));
        }

        renderPick();
        if (!stepReview.hidden) renderReview();
    </script>
</body>

</html>
