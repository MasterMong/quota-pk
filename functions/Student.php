<?php
// ห้องสำหรับเมนูเลือกห้อง: เฉพาะ ม.3/<เลข> เรียงตามเลขห้อง ไม่ซ้ำ
function roomOptions(array $rooms): array
{
    $numbers = [];
    foreach ($rooms as $room) {
        if (preg_match('/^ม\.3\/(\d+)$/u', (string)$room, $match)) {
            $numbers[] = $match[1];
        }
    }
    $numbers = array_unique($numbers);
    sort($numbers, SORT_NUMERIC);

    return array_map(fn($number) => ['value' => $number, 'label' => "ห้อง $number"], $numbers);
}

function getRooms($conn): array
{
    return roomOptions($conn->query('SELECT DISTINCT room FROM students')->fetchAll(PDO::FETCH_COLUMN));
}

function getStudentsWithPlans($conn, $selectedRoom = '')
{
    try {
        $sql = '
            SELECT 
                students.student_id,
                students.name,
                students.room,
                students.student_number,
                plans.name AS plan_name
            FROM students
            LEFT JOIN plans ON students.plan = plans.code
        ';

        if ($selectedRoom !== '') {
            $sql .= ' WHERE students.room = :room';
        }

        // เลขห้องและเลขที่เรียงแบบตัวเลข (2 ก่อน 10)
        $sql .= " ORDER BY CAST(SUBSTRING_INDEX(students.room, '/', -1) AS UNSIGNED),
            CAST(students.student_number AS UNSIGNED), students.student_id";

        $stmt = $conn->prepare($sql);

        if ($selectedRoom !== '') {
            $stmt->bindParam(':room', $selectedRoom, PDO::PARAM_STR);
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        throw $e;
    }
}
