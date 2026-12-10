<?php
const MAX_CHOICES = 3;

// แผนที่เปิดรับปีนี้ พร้อมจำนวนผู้เลือกเป็นอันดับ 1 และจำนวนผู้เลือกทุกอันดับ
function getPlans($conn) {
    $sql = '
        SELECT
            plans.*,
            (SELECT COUNT(*) FROM students s WHERE s.plan = plans.code) AS num_first,
            (SELECT COUNT(*) FROM students s WHERE plans.code IN (s.plan, s.plan2, s.plan3)) AS num_all
        FROM plans
        WHERE plans.active = 1
        ORDER BY plans.`order` ASC
    ';
    return $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

// เกณฑ์ของแผนเทียบกับผลการเรียนของนักเรียน และใช้ตัดสินว่านักเรียนสมัครแผนนั้นได้หรือไม่
function planCriteria(array $student, array $plan): array {
    $criteria = [];
    $minimums = ['GPAX' => 'GPAX', 'GPA_MAT' => 'GPA คณิตศาสตร์', 'GPA_SCI' => 'GPA วิทยาศาสตร์'];
    foreach ($minimums as $field => $label) {
        $min = (float)$plan['min_' . $field];
        if ($min > 0) {
            $criteria[] = [
                'label' => $label . ' ตั้งแต่ ' . number_format($min, 2),
                'ok' => (float)$student[$field] >= $min,
            ];
        }
    }
    $criteria[] = ['label' => 'คะแนนความประพฤติไม่ติดลบ', 'ok' => (int)$student['behavior_pass'] === 1];
    $criteria[] = ['label' => 'ไม่มีผลการเรียน 0 ร มส มผ', 'ok' => (int)$student['GPA_Fail'] === 0];
    return $criteria;
}

function meetsPlan(array $student, array $plan): bool {
    return !in_array(false, array_column(planCriteria($student, $plan), 'ok'), true);
}

// รหัสแผนที่นักเรียนเลือก เรียงตามอันดับ
function studentChoices(array $student): array {
    return array_values(array_filter(
        [$student['plan'] ?? '', $student['plan2'] ?? '', $student['plan3'] ?? ''],
        fn($code) => $code !== ''
    ));
}

// บันทึกการสมัคร คืนค่า null เมื่อสำเร็จ หรือข้อความอธิบายเมื่อบันทึกไม่ได้
function submitChoices($conn, $studentId, $codes, $answers): ?string {
    if (!is_array($codes) || count($codes) < 1 || count($codes) > MAX_CHOICES) {
        return 'กรุณาเลือกแผนการเรียน 1 ถึง ' . MAX_CHOICES . ' แผน';
    }
    $plans = array_column(getPlans($conn), null, 'code');
    foreach ($codes as $code) {
        if (!is_string($code) || !isset($plans[$code])) {
            return 'แผนการเรียนไม่ถูกต้องหรือไม่ได้เปิดรับ';
        }
    }
    $codes = array_values($codes);
    if (count(array_unique($codes)) !== count($codes)) {
        return 'เลือกแผนการเรียนซ้ำกันไม่ได้';
    }
    // ตรวจเกณฑ์กับข้อมูลล่าสุดในฐานข้อมูล ทุกอันดับ
    $stmt = $conn->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    foreach ($codes as $code) {
        if (!$student || !meetsPlan($student, $plans[$code])) {
            return 'เลือกได้เฉพาะแผนการเรียนที่ผ่านเงื่อนไข';
        }
    }

    $answers = is_array($answers) ? $answers : [];
    $save = [];
    foreach ($codes as $code) {
        foreach (getPlanQuestions($conn, $code) as $question) {
            $answer = $answers[$question['id']] ?? null;
            if ($answer === '1' || $answer === '0') {
                $save[$question['id']] = (int)$answer;
            } elseif ($question['required']) {
                return 'กรุณาตอบคำถามที่จำเป็นทั้งหมด';
            }
        }
    }

    $conn->beginTransaction();
    try {
        // เงื่อนไข plan ว่าง (รวม NULL) ทำให้สมัครได้ครั้งเดียว แม้กดส่งซ้ำ
        $stmt = $conn->prepare("UPDATE students SET plan = ?, plan2 = ?, plan3 = ? WHERE id = ? AND COALESCE(plan,'') = ''");
        $stmt->execute([$codes[0], $codes[1] ?? '', $codes[2] ?? '', $studentId]);
        if ($stmt->rowCount() !== 1) {
            $conn->rollBack();
            return 'นักเรียนได้สมัครไปแล้ว';
        }
        $conn->prepare('DELETE FROM student_question_answers WHERE student_id = ?')->execute([$studentId]);
        $insert = $conn->prepare('INSERT INTO student_question_answers (student_id, question_id, answer) VALUES (?, ?, ?)');
        foreach ($save as $questionId => $answer) {
            $insert->execute([$studentId, $questionId, $answer]);
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollBack();
        throw $e;
    }
    return null;
}

function getPlanQuestions($conn, $planCode) {
    try {
        $sql = 'SELECT id, question, `order`, required FROM plan_questions WHERE plan_code = :planCode ORDER BY `order` ASC';
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':planCode', $planCode, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        throw $e;
    }
}

function getStudentQuestionAnswers($conn, $studentId, $planCode) {
    try {
        $sql = '
            SELECT 
                pq.id,
                pq.question,
                pq.`order`,
                sqa.answer
            FROM plan_questions pq
            LEFT JOIN student_question_answers sqa 
                ON pq.id = sqa.question_id AND sqa.student_id = :studentId
            WHERE pq.plan_code = :planCode
            ORDER BY pq.`order` ASC
        ';
        $stmt = $conn->prepare($sql);
        $stmt->bindParam(':studentId', $studentId, PDO::PARAM_INT);
        $stmt->bindParam(':planCode', $planCode, PDO::PARAM_STR);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        throw $e;
    }
}
