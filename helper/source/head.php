<?php
// <head> ของทุกหน้า: ตั้ง $pageTitle ก่อน include (และ $noindex = true สำหรับหน้าที่ไม่ให้ค้นหา)
// ไม่โหลดอะไรจากเว็บอื่น ฟอนต์ ไอคอน และสคริปต์อยู่ใน helper/vendor
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (!empty($noindex)) : ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<title><?= h($pageTitle ?? 'ระบบรับสมัคร') ?> | โรงเรียนภูเขียว</title>
<link rel="apple-touch-icon" sizes="180x180" href="./favicon/apple-touch-icon.png">
<link rel="icon" type="image/png" sizes="32x32" href="./favicon/favicon-32x32.png">
<link rel="icon" type="image/png" sizes="16x16" href="./favicon/favicon-16x16.png">
<link rel="manifest" href="./favicon/site.webmanifest">
<link rel="mask-icon" href="./favicon/safari-pinned-tab.svg" color="#14305F">
<meta name="msapplication-TileColor" content="#14305F">
<meta name="theme-color" content="#14305F">
<link rel="stylesheet" href="helper/vendor/noto-sans-thai/fonts.css">
<link rel="stylesheet" href="helper/bootstrap/css/bootstrap.min.css">
<link rel="stylesheet" href="helper/vendor/bootstrap-icons/bootstrap-icons.min.css">
<link rel="stylesheet" href="helper/app.css?v=<?= (int)@filemtime(__DIR__ . '/../app.css') ?>">
