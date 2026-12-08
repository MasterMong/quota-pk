<?php
// เข้าสู่ระบบหน้าคณะกรรมการ: ผิดครบ 10 ครั้ง ปิดรับการเข้าสู่ระบบ 15 นาที (นับรวมทุกเครื่อง)
const STAFF_MAX_FAILS = 10;
const STAFF_LOCK_SECONDS = 900;

// เก็บตัวนับนอกโฟลเดอร์เว็บ ลบไฟล์นี้เพื่อปลดล็อกก่อนเวลา
function staffLockFile(): string {
    return sys_get_temp_dir() . '/quota-pk-staff-login.json';
}

// คืนค่า 'ok', 'wrong', 'locked' หรือ 'error' (บันทึกตัวนับไม่ได้ จึงไม่ให้เข้า)
function staffLogin(string $password, string $hash, string $file, int $now): string {
    // ถือ lock ตลอดการตรวจ เพื่อไม่ให้คำขอพร้อมกันเดารหัสเกินจำนวน
    $handle = @fopen($file, 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        error_log("quota-pk: cannot open or lock $file");
        return 'error';
    }
    try {
        $state = json_decode((string)stream_get_contents($handle), true);
        $count = (int)($state['count'] ?? 0);
        $lockedUntil = (int)($state['locked_until'] ?? 0);
        if ($lockedUntil > $now) {
            return 'locked';
        }
        if ($lockedUntil > 0) {
            $count = 0; // พ้นช่วงล็อกแล้ว เริ่มนับใหม่
        }

        $ok = password_verify($password, $hash);
        $count = $ok ? 0 : $count + 1;
        $lockedUntil = $count >= STAFF_MAX_FAILS ? $now + STAFF_LOCK_SECONDS : 0;

        $json = json_encode(['count' => $count, 'locked_until' => $lockedUntil]);
        if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
            error_log("quota-pk: cannot write $file");
            return 'error';
        }
        if ($ok) {
            return 'ok';
        }
        return $lockedUntil > 0 ? 'locked' : 'wrong';
    } finally {
        fclose($handle); // ปลด lock
    }
}
