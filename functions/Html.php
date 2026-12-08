<?php

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// แสดงเกรด 2 ตำแหน่งแบบตัดทิ้ง ไม่ปัดขึ้น (2.7499 ต้องเห็นเป็น 2.74 ไม่ใช่ 2.75)
function formatGpa($value): string {
    return $value === null || $value === '' ? '' : substr(sprintf('%.10F', $value), 0, -8);
}

// โทเคนกันการส่งฟอร์มจากเว็บอื่น
function csrfToken(): string {
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function csrfValid(): bool {
    return isset($_SESSION['csrf'], $_POST['csrf'])
        && is_string($_POST['csrf'])
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}
