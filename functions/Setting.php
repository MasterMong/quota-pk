<?php

function getSystemSettings($conn) {
    try {
        $sql = 'SELECT * FROM system_settings LIMIT 1'; 

        $stmt = $conn->prepare($sql);

        $stmt->execute();

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            return $result;  
        } else {
            return null; 
        }
    } catch (Exception $e) {
        throw $e;
    }
}

// ตรวจช่วงเวลารับสมัครฝั่งเซิร์ฟเวอร์ (เวลาไทย ตั้งไว้ใน config/db.php)
function registrationOpen(?array $settings): bool {
    $now = date('Y-m-d H:i:s');
    return $settings !== null
        && (int)$settings['registration_enabled'] === 1
        && $now >= $settings['registration_start_date']
        && $now < $settings['registration_end_date'];
}
