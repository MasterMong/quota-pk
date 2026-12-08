<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Plan.php';
require './functions/Auth.php';
require './functions/Setting.php';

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
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เลือกแผนการเรียน | โรงเรียนภูเขียว</title>
    <?php require 'helper/source/icon.php'; ?>
    <link rel="stylesheet" href="helper/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://unpkg.com/aos@2.3.1/dist/aos.css">
    <script src="https://kit.fontawesome.com/5134196601.js" crossorigin="anonymous"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="helper/style.css">
</head>

<body>
    <?php require('helper/source/header.php'); ?>
    <main>
        <div class="container">
            <div class="card-background text-center mb-3" data-aos="zoom-in" data-aos-duration="500">
                <div class="text-center">
                    <h3>กรุณาเลือกแผนการเรียนภายใน</h3>
                    <h3 class="text-danger" id="countdownDisplay"></h3>
                    <div style="color: #ff5656;" id="aboutTime">
                        <h4><i class="bi bi-heart-fill"></i></h4>
                        <h5 class="fw-bolder">ยืนยันการสมัครได้เพียง 1 ครั้ง</h5>
                    </div>

                    <?php
                    $registrationEndDate = $settings['registration_end_date'];
                    $registrationStartDate = $settings['registration_start_date'];
                    $registrationEnabled = $settings['registration_enabled'];
                    ?>

                    <script>
                        const registrationEndDate = new Date('<?php echo $registrationEndDate; ?>').getTime();
                        const registrationStartDate = new Date('<?php echo $registrationStartDate; ?>').getTime();
                        const registrationEnabled = <?php echo $registrationEnabled; ?>;

                        function startCountdown() {
                            const now = new Date().getTime();
                            const timeLeft = registrationEndDate - now;
                            const timeUntilStart = registrationStartDate - now;

                            if (registrationEnabled === 0 || timeUntilStart > 0) {
                                document.querySelector('h3').style.display = 'none';
                                document.querySelector('#aboutTime').style.display = 'none';
                                document.getElementById('countdownDisplay').innerHTML = "ปิดระบบรับสมัครแล้ว"; 
                            } else if (timeLeft < 0) {
                                // หากหมดเวลาการสมัคร
                                document.querySelector('h3').style.display = 'none';
                                document.querySelector('#aboutTime').style.display = 'none';
                                document.getElementById('countdownDisplay').innerHTML = "ปิดรับสมัครแล้ว";
                            } else {
                                const days = Math.floor(timeLeft / (1000 * 60 * 60 * 24));
                                const hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                                const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
                                const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);

                                document.getElementById('countdownDisplay').innerHTML = `${days} วัน ${hours} ชั่วโมง ${minutes} นาที ${seconds} วินาที`;
                            }
                        }

                        startCountdown();

                        setInterval(startCountdown, 1000);
                    </script>
                </div>



            </div>
            <?php include './components/profileInfo.php'; ?>
            <hr>
            <?php if ($error !== null) : ?>
                <div class="alert alert-danger" role="alert"><?= h($error) ?></div>
            <?php endif; ?>
            <form method="post" id="pickPlan" class="card-background">
                <input type="hidden" name="csrf" value="<?= h(csrfToken()) ?>">
                <div id="planInputs"></div>
                <h5>เลือกแผนการเรียนได้สูงสุด <?= MAX_CHOICES ?> แผน เรียงตามลำดับที่ต้องการ</h5>
                <p class="mb-1">แผนที่กดเลือกก่อนคืออันดับ 1 เลือกเพียง 1 หรือ 2 แผนก็ได้</p>
                <p class="mb-4 text-muted">เครื่องหมาย <i class="bi bi-check-lg text-success"></i> / <i class="bi bi-x-lg text-danger"></i>
                    เป็นข้อมูลเบื้องต้นเท่านั้น คณะกรรมการจะคัดกรองตามคุณสมบัติภายหลังว่านักเรียนได้แผนใด</p>
                <div class="row">
                    <?php foreach ($plans as $plan) : ?>
                        <?php include './components/planCard.php'; ?>
                    <?php endforeach; ?>
                </div>

                <!-- คำถามของแต่ละแผน แสดงเฉพาะแผนที่เลือก -->
                <div class="modal fade" id="questionModal" tabindex="-1" aria-labelledby="questionModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title" id="questionModalLabel">คำถามเพิ่มเติม</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-warning">กรุณาตอบคำถามต่อไปนี้ก่อนยืนยันการสมัคร</p>
                                <div id="questionList">
                                    <?php foreach ($plans as $plan) : ?>
                                        <?php $questions = getPlanQuestions($conn, $plan['code']); ?>
                                        <?php if ($questions) : ?>
                                            <fieldset class="plan-questions d-none" data-code="<?= h($plan['code']) ?>" disabled>
                                                <h6><?= h($plan['name']) ?></h6>
                                                <?php foreach ($questions as $question) : ?>
                                                    <div class="mb-3 p-3 border rounded question" data-required="<?= (int)$question['required'] ?>">
                                                        <p class="fw-bold mb-2"><?= h($question['question']) ?> <?php if ($question['required']) : ?><span class="text-danger">*</span><?php endif; ?></p>
                                                        <?php foreach (['1' => 'ใช่', '0' => 'ไม่ใช่'] as $value => $label) : ?>
                                                            <label class="form-check d-block">
                                                                <input class="form-check-input" type="radio" name="questions[<?= (int)$question['id'] ?>]" value="<?= $value ?>">
                                                                <span class="form-check-label"><?= $label ?></span>
                                                            </label>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </fieldset>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                                <button type="button" class="btn btn-primary" id="submitAnswers">ถัดไป</button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </main>

    <?php if ($isOpen) : ?>
        <div id="choiceBar" class="choice-bar d-none">
            <div class="container">
                <ol id="choiceList" class="list-unstyled mb-2"></ol>
                <button type="button" class="btn btn-success w-100" id="confirmChoices"></button>
            </div>
        </div>
    <?php endif; ?>

    <?php require 'helper/source/footer.php' ?>
    <?php require 'helper/source/script.php' ?>
    <script>
        AOS.init();

        const maxChoices = <?= MAX_CHOICES ?>;
        const cards = [...document.querySelectorAll('.plan-card')];
        const choiceBar = document.getElementById('choiceBar');
        const questionModal = document.getElementById('questionModal');
        let chosen = []; // รหัสแผนเรียงตามอันดับ

        const planName = code => cards.find(card => card.dataset.code === code).dataset.name;

        function toggle(code) {
            if (chosen.includes(code)) {
                chosen = chosen.filter(item => item !== code);
            } else if (chosen.length < maxChoices) {
                chosen.push(code);
            }
            render();
        }

        function moveUp(index) {
            [chosen[index - 1], chosen[index]] = [chosen[index], chosen[index - 1]];
            render();
        }

        function smallButton(text, label, onClick) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-outline-secondary ms-1';
            button.textContent = text;
            button.setAttribute('aria-label', label);
            button.addEventListener('click', onClick);
            return button;
        }

        function render() {
            cards.forEach(card => {
                const button = card.querySelector('.plan-toggle');
                if (!button) return;
                const rank = chosen.indexOf(card.dataset.code) + 1;
                button.textContent = rank ? `อันดับ ${rank} ✓ (กดเพื่อยกเลิก)` : 'เลือกแผนนี้';
                button.disabled = !rank && chosen.length >= maxChoices;
                button.classList.toggle('btn-success', rank > 0);
                button.classList.toggle('btn-primary', !rank);
            });

            const list = document.getElementById('choiceList');
            list.replaceChildren(...chosen.map((code, index) => {
                const item = document.createElement('li');
                item.className = 'd-flex align-items-center mb-1';
                const text = document.createElement('span');
                text.className = 'flex-grow-1';
                text.textContent = `อันดับ ${index + 1}: ${planName(code)}`;
                item.append(text);
                if (index > 0) item.append(smallButton('▲', 'เลื่อนอันดับขึ้น', () => moveUp(index)));
                item.append(smallButton('✕', 'ยกเลิกแผนนี้', () => toggle(code)));
                return item;
            }));
            choiceBar.classList.toggle('d-none', chosen.length === 0);
            document.getElementById('confirmChoices').textContent = `ยืนยันการสมัคร (${chosen.length} แผน)`;
            document.body.style.paddingBottom = chosen.length ? `${choiceBar.offsetHeight}px` : '';
        }

        // เปิดเฉพาะคำถามของแผนที่เลือก เรียงตามอันดับ คืนค่าจำนวนชุดคำถาม
        function prepareQuestions() {
            const list = document.getElementById('questionList');
            let shown = 0;
            list.querySelectorAll('.plan-questions').forEach(set => {
                set.disabled = true;
                set.classList.add('d-none');
            });
            chosen.forEach(code => {
                const set = list.querySelector(`.plan-questions[data-code="${code}"]`);
                if (!set) return;
                set.disabled = false;
                set.classList.remove('d-none');
                list.append(set);
                shown++;
            });
            return shown;
        }

        function confirmWithCode() {
            const randomCode = Math.floor(100000 + Math.random() * 900000);
            const summary = document.createElement('div');
            chosen.forEach((code, index) => {
                const line = document.createElement('p');
                line.className = 'mb-1';
                line.textContent = `อันดับ ${index + 1}: ${planName(code)}`;
                summary.append(line);
            });
            const hint = document.createElement('p');
            hint.className = 'mt-3 mb-0';
            hint.textContent = `กรุณาพิมพ์เลข ${randomCode} เพื่อยืนยันการสมัคร`;
            summary.append(hint);

            Swal.fire({
                title: 'ยืนยันการสมัครเรียน',
                html: summary,
                input: 'text',
                inputPlaceholder: `${randomCode}`,
                showCancelButton: true,
                confirmButtonColor: '#51e290',
                cancelButtonColor: '#ff508d',
                confirmButtonText: 'ยืนยัน',
                cancelButtonText: 'ยกเลิก',
                preConfirm: (inputCode) => {
                    if (String(inputCode).trim() !== String(randomCode)) {
                        Swal.showValidationMessage('คุณใส่รหัสยืนยันผิดโปรดลองใหม่อีกครั้ง');
                        return false;
                    }
                    return true;
                },
            }).then((result) => {
                if (!result.isConfirmed) return;
                document.getElementById('planInputs').replaceChildren(...chosen.map(code => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'plans[]';
                    input.value = code;
                    return input;
                }));
                document.getElementById('pickPlan').submit();
            });
        }

        cards.forEach(card => card.querySelector('.plan-toggle')
            ?.addEventListener('click', () => toggle(card.dataset.code)));

        // กด Enter ในฟอร์มต้องไม่ส่งข้อมูลข้ามขั้นตอนยืนยัน
        document.getElementById('pickPlan').addEventListener('submit', event => event.preventDefault());

        document.getElementById('confirmChoices')?.addEventListener('click', () => {
            if (prepareQuestions()) {
                (bootstrap.Modal.getInstance(questionModal) || new bootstrap.Modal(questionModal)).show(); // Bootstrap 5.0.0 ไม่มี getOrCreateInstance
            } else {
                confirmWithCode();
            }
        });

        document.getElementById('submitAnswers').addEventListener('click', () => {
            const missing = [...questionModal.querySelectorAll('fieldset:not([disabled]) .question[data-required="1"]')]
                .some(question => !question.querySelector('input:checked'));
            if (missing) {
                alert('กรุณาตอบคำถามที่จำเป็นทั้งหมด');
                return;
            }
            questionModal.addEventListener('hidden.bs.modal', confirmWithCode, { once: true });
            bootstrap.Modal.getInstance(questionModal).hide();
        });
    </script>

</body>

</html>