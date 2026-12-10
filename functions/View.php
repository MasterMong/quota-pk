<?php
// ส่วนช่วยแสดงผลหน้าเว็บ ไม่แตะกฎการสมัคร (กฎอยู่ใน Plan.php)

// สีประจำแผน ผูกกับรหัสแผน (plans.code) ไม่ใช้คอลัมน์ color ในฐานข้อมูล
const PLAN_COLORS = [
    'p10sci' => '#B45309',   // ห้อง 3
    'comai' => '#6D3FB2',    // ห้อง 4
    'scimath' => '#1F7A4D',  // ห้อง 5-7
    'artmath' => '#2F5FD0',  // ห้อง 9
    'chinese' => '#B3261E',  // ห้อง 10
    'career' => '#0F766E',   // ห้อง 11
    'cpall' => '#C2185B',    // ห้อง 12
];
const PLAN_DEFAULT_COLOR = '#1D3F7A';
const PLANS_SCIENCE = ['p10sci', 'comai', 'scimath'];

function planColor(string $code): string {
    return PLAN_COLORS[$code] ?? PLAN_DEFAULT_COLOR;
}

// สีพื้นอ่อนของแผน ใช้หลังป้ายชื่อห้อง
function planTint(string $code, float $alpha = 0.12): string {
    $hex = ltrim(planColor($code), '#');
    return sprintf('rgba(%d, %d, %d, %s)', hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $alpha);
}

function planStyle(string $code): string {
    return '--plan:' . planColor($code) . ';--plan-tint:' . planTint($code) . ';';
}

function planGroup(string $code): string {
    return in_array($code, PLANS_SCIENCE, true) ? 'sci' : 'art';
}

// "(ห้อง 5-7)" ท้ายชื่อแผน
function planRoom(string $name): string {
    return preg_match('/\(ห้อง ([^)]+)\)\s*$/u', $name, $m) ? 'ห้อง ' . $m[1] : '';
}

function planShortName(string $name): string {
    return trim(preg_replace('/\s*\(ห้อง [^)]+\)\s*$/u', '', $name));
}

// ชื่อแผนที่ปลอดภัยต่อ HTML และไม่ตัดคำ "CP ALL"
function planNameHtml(string $name): string {
    return str_replace('CP ALL', '<span class="nowrap">CP ALL</span>', h($name));
}

// ลิงก์จาก .env ใช้เฉพาะ http(s) ค่าอื่นถือว่าว่าง
function envUrl(string $key): string {
    $url = trim((string)($_ENV[$key] ?? ''));
    return preg_match('#^https?://#', $url) ? $url : '';
}

// คำว่า "นร.01.1" เป็นลิงก์แบบฟอร์มเมื่อตั้งค่า FORM_NR011_URL ไว้
function formNr011(): string {
    $url = envUrl('FORM_NR011_URL');
    return $url === '' ? 'นร.01.1' : '<a href="' . h($url) . '" target="_blank" rel="noopener">นร.01.1</a>';
}

// เฟสการรับสมัคร: open, notyet หรือ closed (ตัดสินด้วย registrationOpen ตัวเดิม)
function registrationPhase(?array $settings): string {
    if (registrationOpen($settings)) {
        return 'open';
    }
    return $settings !== null && date('Y-m-d H:i:s') < $settings['registration_start_date'] ? 'notyet' : 'closed';
}

// 14 ธ.ค. 2569 08:00 น.
function thaiDate(string $datetime, bool $withTime = true): string {
    $months = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $time = strtotime($datetime);
    return date('j', $time) . ' ' . $months[(int)date('n', $time)] . ' ' . ((int)date('Y', $time) + 543)
        . ($withTime ? ' ' . date('H:i', $time) . ' น.' : '');
}

// เกณฑ์ของแผนพร้อมค่าของนักเรียนเอง (ใช้แสดงผลเท่านั้น ตัวเกณฑ์ยังมาจาก planCriteria)
// ลำดับของ planCriteria: ขั้นต่ำเกรดที่มากกว่า 0 ตาม GPAX, คณิต, วิทย์ แล้วตามด้วยความประพฤติ และ 0 ร มส มผ
function planCriteriaView(array $student, array $plan): array {
    $rules = planCriteria($student, $plan);
    $fields = [];
    foreach (['GPAX', 'GPA_MAT', 'GPA_SCI'] as $field) {
        if ((float)$plan['min_' . $field] > 0) {
            $fields[] = $field;
        }
    }
    $own = [];
    foreach ($fields as $field) {
        $own[] = formatGpa($student[$field]);
    }
    $own[] = (int)$student['behavior_pass'] === 1 ? 'ผ่าน' : 'ไม่ผ่าน';
    $own[] = (int)$student['GPA_Fail'] === 0 ? 'ไม่มี' : 'มี';
    foreach ($rules as $i => $rule) {
        $rules[$i]['own'] = count($own) === count($rules) ? $own[$i] : null;
    }
    return $rules;
}

function unmetCount(array $rules): int {
    return count(array_filter($rules, fn($rule) => !$rule['ok']));
}

// ป้ายสถานะ ไอคอน + ข้อความเสมอ
function statusChip(bool $ok, string $text): string {
    return '<span class="chip ' . ($ok ? 'chip-ok' : 'chip-err') . '"><i class="bi ' . ($ok ? 'bi-check-lg' : 'bi-x-lg') . '" aria-hidden="true"></i> ' . h($text) . '</span>';
}

function planMatchChip(array $rules): string {
    $unmet = unmetCount($rules);
    return $unmet === 0 ? statusChip(true, 'ผ่านเงื่อนไข') : statusChip(false, "ไม่ตรงเกณฑ์ $unmet ข้อ");
}

function roomChip(string $code, string $name): string {
    $room = planRoom($name);
    return $room === '' ? '' : '<span class="chip chip-room" style="' . h(planStyle($code)) . '">' . h($room) . '</span>';
}
