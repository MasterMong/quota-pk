<?php
session_start();
require './config/db.php';
require './functions/Html.php';
require './functions/Student.php';
require './functions/View.php';

$rooms = getRooms($conn);
// ค่าที่ไม่อยู่ในเมนู (รวมถึง room[]=) ถือเป็นทุกห้อง
$roomNumber = $_GET['room'] ?? '';
$roomNumber = in_array($roomNumber, array_column($rooms, 'value'), true) ? $roomNumber : '';
$selectedRoom = $roomNumber !== '' ? 'ม.3/' . $roomNumber : '';
$roomPrefix = ($selectedRoom !== '') ? "ห้อง $selectedRoom" : "ทุกห้อง";

$students = getStudentsWithPlans($conn, $selectedRoom);
$pageTitle = 'รายชื่อผู้สมัคร';
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <?php require 'helper/source/head.php'; ?>
</head>

<body>
    <?php require 'helper/source/header.php'; ?>
    <main class="page">
        <h1 class="page-title">รายชื่อผู้สมัคร <span class="page-sub">· <?= h($roomPrefix) ?> · <?= count($students) ?> คน</span></h1>
        <form class="filter-bar" method="get">
            <label for="room">แสดงห้อง</label>
            <select class="form-select" id="room" name="room">
                <option value="" <?= $roomNumber === '' ? 'selected' : '' ?>>ทุกห้อง</option>
                <?php foreach ($rooms as $room) : ?>
                    <option value="<?= h($room['value']) ?>" <?= $roomNumber === $room['value'] ? 'selected' : '' ?>><?= h($room['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-primary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> แสดง</button>
        </form>

        <div class="card-x table-card">
            <table class="table-students">
                <thead>
                    <tr>
                        <th class="col-no">ลำดับ</th>
                        <th>รหัสนักเรียน</th>
                        <th>ชื่อ</th>
                        <th>ห้อง</th>
                        <th>เลขที่</th>
                        <th>แผนการเรียน (อันดับ 1)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $i => $student) : ?>
                        <tr>
                            <td class="col-no" data-label="ลำดับ"><?= $i + 1 ?></td>
                            <td data-label="รหัสนักเรียน"><?= h($student['student_id']) ?></td>
                            <td data-label="ชื่อ" class="col-name"><?= h($student['name']) ?></td>
                            <td data-label="ห้อง"><?= h($student['room']) ?></td>
                            <td data-label="เลขที่"><?= h($student['student_number']) ?></td>
                            <td data-label="แผนการเรียน" class="col-plan">
                                <?php // ห่อไว้ชิ้นเดียว: บนมือถือช่องนี้เป็น flex ไม่งั้นชื่อแผนแตกเป็นหลายคอลัมน์ ?>
                                <span class="cell-value">
                                    <?php if ($student['plan_name'] !== null && $student['plan_name'] !== '') : ?>
                                        <?= planNameHtml($student['plan_name']) ?>
                                    <?php else : ?>
                                        <span class="muted">ยังไม่ได้เลือก</span>
                                    <?php endif; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$students) : ?>
                        <tr class="row-empty"><td colspan="6">ไม่พบรายชื่อ</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <?php require 'helper/source/footer.php'; ?>
    <?php require 'helper/source/scripts.php'; ?>
</body>

</html>
