<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Plan.php';
require './functions/View.php';

$planCounts = getPlans($conn);
$totalFirst = array_sum(array_column($planCounts, 'num_first'));
$pageTitle = 'สถิติการสมัครเรียน';
$chartData = array_map(fn($plan) => [
    // ชื่อยาวตัดเป็นหลายบรรทัดในกราฟ
    'label' => array_values(array_filter([...explode(' : ', planShortName($plan['name'])), planRoom($plan['name'])])),
    'first' => (int)$plan['num_first'],
    'all' => (int)$plan['num_all'],
    'color' => planColor($plan['code']),
], $planCounts);
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page">
        <h1 class="page-title">สถิติการสมัครเรียน <span class="page-sub">· เลือกเป็นอันดับ 1 รวม <?= (int)$totalFirst ?> คน</span></h1>
        <div class="stat-list">
            <?php foreach ($planCounts as $plan) : ?>
                <div class="card-x stat-item" style="<?= h(planStyle($plan['code'])) ?>">
                    <p class="stat-name"><?= roomChip($plan['code'], $plan['name']) ?> <?= planNameHtml(planShortName($plan['name'])) ?></p>
                    <p class="stat-nums">
                        <span><strong><?= (int)$plan['num_first'] ?></strong> คน เลือกเป็นอันดับ 1</span>
                        <span><strong><?= (int)$plan['num_all'] ?></strong> คน รวมทุกอันดับ</span>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="card-x chart-card">
            <h2>เปรียบเทียบจำนวนผู้เลือก</h2>
            <div class="chart-box"><canvas id="myChart" role="img" aria-label="กราฟแท่งแนวนอนเปรียบเทียบจำนวนผู้เลือกอันดับ 1 และทุกอันดับของแต่ละแผน ตัวเลขเดียวกับรายการด้านบน"></canvas></div>
        </div>
    </main>

    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
    <script src="helper/vendor/chartjs/chart.umd.min.js"></script>
    <script>
        const planData = <?= json_encode($chartData, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
        Chart.defaults.font.family = "'Noto Sans Thai', sans-serif";
        Chart.defaults.font.size = 14;
        Chart.defaults.color = '#1B2430';

        new Chart(document.getElementById('myChart'), {
            type: 'bar',
            data: {
                labels: planData.map(plan => plan.label),
                datasets: [{
                    label: 'เลือกเป็นอันดับ 1',
                    data: planData.map(plan => plan.first),
                    backgroundColor: planData.map(plan => plan.color),
                }, {
                    label: 'เลือกทุกอันดับ',
                    data: planData.map(plan => plan.all),
                    backgroundColor: planData.map(plan => plan.color + '55'),
                    borderColor: planData.map(plan => plan.color),
                    borderWidth: 1,
                }]
            },
            options: {
                indexAxis: 'y', // แท่งแนวนอน ให้เห็นชื่อแผนครบบนมือถือ
                maintainAspectRatio: false,
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 } },
                    y: { ticks: { autoSkip: false } }
                }
            }
        });
    </script>
</body>

</html>
