-- ปีการศึกษา 2570: สมัครได้ 3 แผน (เรียงลำดับ) และคณะกรรมการจัดแผนภายหลัง
-- รันครั้งเดียวกับฐานข้อมูลเดิม หลังสำรองข้อมูลแล้วเท่านั้น (แผนเดิมถูกซ่อน ไม่ถูกลบ)
SET NAMES utf8mb4;

ALTER TABLE `students`
  ADD COLUMN `plan2` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  ADD COLUMN `plan3` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  ADD COLUMN `assigned_plan` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '';

ALTER TABLE `plans` ADD COLUMN `active` tinyint(1) NOT NULL DEFAULT 1;
UPDATE `plans` SET `active` = 0;

INSERT INTO `plans` (`code`, `order`, `name`, `min_GPAX`, `min_GPA_MAT`, `min_GPA_SCI`, `img_cover`, `color`) VALUES
  ('p10sci',  1, 'วิทยาศาสตร์พลังสิบ (ห้อง 3)', 2.75, 2.5, 2.5, 'p10sci.svg', '#1f3a63'),
  ('comai',   2, 'วิทยาการคอมพิวเตอร์และ AI (ห้อง 4)', 2.75, 2.5, 2.5, 'comai.svg', '#1d7f8c'),
  ('scimath', 3, 'วิทยาศาสตร์ – คณิตศาสตร์ (ห้อง 5-7)', 2.75, 2.5, 2.5, 'sci.gif', '#6a4c93'),
  ('artmath', 4, 'ศิลป์ – คำนวณ (ห้อง 9)', 0, 0, 0, 'artmath.svg', '#2f80ed'),
  ('chinese', 5, 'ศิลป์ – จีน (ห้อง 10)', 0, 0, 0, 'chinese.svg', '#c0392b'),
  ('career',  6, 'ศิลป์ – อาชีพ (ห้อง 11)', 0, 0, 0, 'career.svg', '#4f8a26'),
  ('cpall',   7, 'การจัดการธุรกิจการค้าสมัยใหม่ : CP ALL (ห้อง 12)', 0, 0, 0, 'mou.gif', '#e67e22');
