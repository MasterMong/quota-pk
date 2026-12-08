-- ปีการศึกษา 2570: สมัครได้ 3 แผน (เรียงลำดับ) และคณะกรรมการจัดแผนภายหลัง
-- สำรองข้อมูลก่อนเสมอ รันซ้ำได้ ใช้ได้ทั้ง MySQL 8 และ MariaDB (แผนเดิมถูกซ่อน ไม่ถูกลบ)
SET NAMES utf8mb4;

-- เพิ่มคอลัมน์เฉพาะที่ยังไม่มี
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'plan2') = 0,
  'ALTER TABLE `students` ADD COLUMN `plan2` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''''', 'DO 0');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'plan3') = 0,
  'ALTER TABLE `students` ADD COLUMN `plan3` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''''', 'DO 0');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'assigned_plan') = 0,
  'ALTER TABLE `students` ADD COLUMN `assigned_plan` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''''', 'DO 0');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'plans' AND COLUMN_NAME = 'active') = 0,
  'ALTER TABLE `plans` ADD COLUMN `active` tinyint(1) NOT NULL DEFAULT 1', 'DO 0');
PREPARE step FROM @sql; EXECUTE step; DEALLOCATE PREPARE step;

-- เพิ่มหรืออัปเดตแผนของปีนี้ก่อน แล้วจึงซ่อนแผนอื่น จะได้ไม่มีช่วงที่ไม่มีแผนเปิดรับ
INSERT INTO `plans` (`code`, `order`, `name`, `min_GPAX`, `min_GPA_MAT`, `min_GPA_SCI`, `img_cover`, `color`, `active`)
SELECT * FROM (
  SELECT 'p10sci' AS c, 1 AS o, 'วิทยาศาสตร์พลังสิบ (ห้อง 3)' AS n, 2.75 AS gpax, 2.5 AS mat, 2.5 AS sci, 'p10sci.svg' AS img, '#1f3a63' AS col, 1 AS act
  UNION ALL SELECT 'comai',   2, 'วิทยาการคอมพิวเตอร์และ AI (ห้อง 4)', 2.75, 2.5, 2.5, 'comai.svg', '#1d7f8c', 1
  UNION ALL SELECT 'scimath', 3, 'วิทยาศาสตร์ – คณิตศาสตร์ (ห้อง 5-7)', 2.75, 2.5, 2.5, 'sci.gif', '#6a4c93', 1
  UNION ALL SELECT 'artmath', 4, 'ศิลป์-คณิตศาสตร์ (ห้อง 9)', 0, 0, 0, 'artmath.svg', '#2f80ed', 1
  UNION ALL SELECT 'chinese', 5, 'ศิลป์ – จีน (ห้อง 10)', 0, 0, 0, 'chinese.svg', '#c0392b', 1
  UNION ALL SELECT 'career',  6, 'ศิลป์ – อาชีพ (ห้อง 11)', 0, 0, 0, 'career.svg', '#4f8a26', 1
  UNION ALL SELECT 'cpall',   7, 'การจัดการธุรกิจการค้าสมัยใหม่ : CP ALL (ห้อง 12)', 0, 0, 0, 'mou.gif', '#e67e22', 1
) AS new_plans
ON DUPLICATE KEY UPDATE
  `order` = new_plans.o, `name` = new_plans.n,
  `min_GPAX` = new_plans.gpax, `min_GPA_MAT` = new_plans.mat, `min_GPA_SCI` = new_plans.sci,
  `img_cover` = new_plans.img, `color` = new_plans.col, `active` = new_plans.act;

UPDATE `plans` SET `active` = 0 WHERE `code` NOT IN ('p10sci', 'comai', 'scimath', 'artmath', 'chinese', 'career', 'cpall');
