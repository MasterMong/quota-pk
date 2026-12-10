<?php
require_once __DIR__ . '/../../functions/View.php';
$here = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<header class="site-header">
    <nav class="navbar navbar-dark navbar-expand-md" aria-label="เมนูหลัก">
        <div class="container">
            <a class="brand" href="./">
                <span class="brand-crest"><img src="helper/media/pklogo.png" width="35" height="40" alt=""></span>
                <span class="brand-text"><strong>รับสมัคร ม.4 รอบโควตา</strong><small>โรงเรียนภูเขียว</small></span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav"
                aria-controls="siteNav" aria-expanded="false" aria-label="เปิดเมนู">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>
            <div class="collapse navbar-collapse" id="siteNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="./"<?= $here === 'index.php' ? ' aria-current="page"' : '' ?>><i class="bi bi-house" aria-hidden="true"></i> หน้าแรก</a></li>
                    <li class="nav-item"><a class="nav-link" href="students.php"<?= $here === 'students.php' ? ' aria-current="page"' : '' ?>><i class="bi bi-people" aria-hidden="true"></i> รายชื่อผู้สมัคร</a></li>
                    <li class="nav-item"><a class="nav-link" href="statistics.php"<?= $here === 'statistics.php' ? ' aria-current="page"' : '' ?>><i class="bi bi-bar-chart" aria-hidden="true"></i> สถิติ</a></li>
                    <?php if (envUrl('REGULATION_URL') !== '') : ?>
                        <li class="nav-item"><a class="nav-link" href="<?= h(envUrl('REGULATION_URL')) ?>" target="_blank" rel="noopener"><i class="bi bi-book" aria-hidden="true"></i> <span><span class="d-md-none d-lg-inline">อ่าน/ดาวน์โหลด</span>ระเบียบการ</span></a></li>
                    <?php endif; ?>
                    <?php if (isset($_SESSION['studentId'])) : ?>
                        <li class="nav-item"><a class="nav-link" href="./logout.php"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> ออกจากระบบ</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
</header>
