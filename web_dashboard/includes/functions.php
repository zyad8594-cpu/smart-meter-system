<?php
// دوال مساعدة للنظام

include 'config/database.php';

if(!defined('__INC_FUNCTIONS_PHP__'))
{
    define('__INC_FUNCTIONS_PHP__', true);
    
    /**
     * التحقق من تسجيل دخول المستخدم
     */
    function requireLogin() {
        if (!isset($_SESSION['user_id'])) {
            $_SESSION['message'] = 'يجب تسجيل الدخول أولاً';
            $_SESSION['message_type'] = 'error';
            header('Location: login.php');
            exit();
        }
    }

    /**
     * التحقق من صلاحيات المدير
     */
    function requireAdmin() {
        requireLogin();
        
        if ($_SESSION['role'] != 'admin') {
            $_SESSION['message'] = 'ليس لديك صلاحية للوصول إلى هذه الصفحة';
            $_SESSION['message_type'] = 'error';
            header('Location: index.php');
            exit();
        }
    }

    /**
     * عرض رسالة للمستخدم
     */
    function setMessage($message, $type = 'success') {
        $_SESSION['message'] = $message;
        $_SESSION['message_type'] = $type;
    }

    /**
     * جلب معلومات المستخدم الحالي
     */
    function getCurrentUser($conn) {
        if (!isset($_SESSION['user_id'])) {
            return null;
        }
        
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_assoc();
    }

    /**
     * حساب فاتورة الاستهلاك (مقتبس من Excel)
     */
    function calculateBill($consumption, $tariff = 0.15, $fixed_charge = 400) {
        // حساب المبلغ حسب الاستهلاك
        $amount = ($consumption * $tariff) + $fixed_charge;
        
        return [
            'consumption' => $consumption,
            'tariff' => $tariff,
            'fixed_charge' => $fixed_charge,
            'amount' => round($amount, 2)
        ];
    }

    /**
     * إنشاء فاتورة جديدة
     */
    function createBill($conn, $customer_id, $reading_date, $consumption) {
        $bill_data = calculateBill($consumption);
        
        $stmt = $conn->prepare("INSERT INTO bills (customer_id, bill_date, reading, consumption, amount, status) VALUES (?, ?, ?, ?, ?, 'unpaid')");
        $stmt->bind_param("isddd", $customer_id, $reading_date, $bill_data['consumption'], $bill_data['consumption'], $bill_data['amount']);
        
        return $stmt->execute();
    }

    /**
     * جلب آخر قراءة للعداد
     */
    function getLastMeterReading($conn, $meter_id) {
        $stmt = $conn->prepare("SELECT * FROM meter_readings WHERE meter_id = ? ORDER BY reading_date DESC LIMIT 1");
        $stmt->bind_param("i", $meter_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_assoc();
    }

    /**
     * التحقق من صحة البريد الإلكتروني
     */
    function isValidEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL);
    }

    /**
     * التحقق من صحة رقم الهاتف السعودي
     */
    function isValidSaudiPhone($phone) {
        $pattern = '/^(009677|\\+9677)(7|0|3|1)([0-9]{7})$/';
        return preg_match($pattern, $phone);
    }

    /**
     * تشفير كلمة المرور
     */
    function hashPassword($password) {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * التحقق من كلمة المرور
     */
    function verifyPassword($password, $hash) {
        // return password_verify($password, $hash);
        return $password == $hash;
    }

    /**
     * إنشاء رقم عشوائي للعداد
     */
    function generateMeterNumber() {
        return 'MTR-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
    }

    /**
     * إنشاء رقم عميل عشوائي
     */
    function generateCustomerNumber() {
        return 'CUST-' . date('Ym') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
    }

    /**
     * تنسيق التاريخ العربي
     */
    function arabicDate($date) {
        $months = array(
            "Jan" => "يناير", "Feb" => "فبراير", "Mar" => "مارس",
            "Apr" => "أبريل", "May" => "مايو", "Jun" => "يونيو",
            "Jul" => "يوليو", "Aug" => "أغسطس", "Sep" => "سبتمبر",
            "Oct" => "أكتوبر", "Nov" => "نوفمبر", "Dec" => "ديسمبر"
        );
        
        $timestamp = strtotime($date);
        $month_en = date("M", $timestamp);
        $month_ar = $months[$month_en];
        
        return date("d", $timestamp) . " " . $month_ar . " " . date("Y", $timestamp);
    }

    /**
     * تصدير البيانات إلى Excel
     */
    function exportToExcel($data, $filename = 'export.xlsx') {
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // كتابة العناوين
        if (!empty($data[0])) {
            fputcsv($output, array_keys($data[0]));
        }
        
        // كتابة البيانات
        foreach ($data as $row) {
            fputcsv($output, $row);
        }
        
        fclose($output);
        exit();
    }










    /**
 * جلب إحصائيات النظام
 */
function getSystemStats($conn) {
    $stats = [];
    
    // عدد المشتركين
    $result = $conn->query("SELECT COUNT(*) as total FROM customers");
    $stats['customers'] = $result->fetch_assoc()['total'];
    
    // عدد العدادات
    $result = $conn->query("SELECT COUNT(*) as total FROM meters");
    $stats['meters'] = $result->fetch_assoc()['total'];
    
    // الاستهلاك اليوم
    $today = date('Y-m-d');
    $result = $conn->query("SELECT SUM(energy) as total FROM meter_readings WHERE DATE(reading_date) = '$today'");
    $row = $result->fetch_assoc();
    $stats['today_consumption'] = $row['total'] ?: 0;
    
    // الفواتير غير المسددة
    $result = $conn->query("SELECT COUNT(*) as total FROM bills WHERE status = 'unpaid'");
    $stats['unpaid_bills'] = $result->fetch_assoc()['total'];
    
    // إجمالي الإيرادات
    $result = $conn->query("SELECT SUM(amount) as total FROM bills WHERE status = 'paid'");
    $row = $result->fetch_assoc();
    $stats['total_revenue'] = $row['total'] ?: 0;
    
    // العدادات النشطة
    $result = $conn->query("SELECT COUNT(*) as total FROM meters WHERE relay_status = 'ON'");
    $stats['active_meters'] = $result->fetch_assoc()['total'];
    
    // عدد القراءات اليوم
    $result = $conn->query("SELECT COUNT(*) as total FROM meter_readings WHERE DATE(reading_date) = '$today'");
    $stats['today_readings'] = $result->fetch_assoc()['total'];
    
    return $stats;
}

/**
 * إرسال إشعار للمستخدم
 */
function sendNotification($conn, $user_id, $title, $message, $type = 'info', $link = null) {
    $stmt = $conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $user_id, $title, $message, $type, $link);
    
    return $stmt->execute();
}

/**
 * جلب الإشعارات غير المقروءة
 */
function getUnreadNotifications($conn, $user_id) {
    $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? AND is_read = FALSE ORDER BY created_at DESC LIMIT 10");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * تسجيل سجل التحكم
 */
function logControlAction($conn, $meter_id, $action, $user_id, $notes = '') {
    $stmt = $conn->prepare("INSERT INTO control_logs (meter_id, action, user_id, notes) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("isis", $meter_id, $action, $user_id, $notes);
    
    return $stmt->execute();
}

/**
 * الحصول على إعداد النظام
 */
function getSetting($conn, $key, $default = '') {
    $stmt = $conn->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        return $row['setting_value'];
    }
    
    return $default;
}

/**
 * تحديث إعداد النظام
 */
function updateSetting($conn, $key, $value) {
    $stmt = $conn->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) 
                           ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("sss", $key, $value, $value);
    
    return $stmt->execute();
}

/**
 * التحقق من وجود تنبيهات
 */
function checkAlerts($conn) {
    $alerts = [];
    
    // استهلاك مرتفع
    $sql = "SELECT mr.*, m.meter_number, c.name as customer_name 
            FROM meter_readings mr
            JOIN meters m ON mr.meter_id = m.id
            JOIN customers c ON m.customer_id = c.id
            WHERE mr.power > 1000 
            AND mr.reading_date >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
            LIMIT 5";
    $result = $conn->query($sql);
    $alerts['high_consumption'] = $result->fetch_all(MYSQLI_ASSOC);
    
    // فواتير متأخرة
    $sql = "SELECT b.*, c.name as customer_name 
            FROM bills b
            JOIN customers c ON b.customer_id = c.id
            WHERE b.status = 'unpaid'
            AND b.bill_date < DATE_SUB(NOW(), INTERVAL 30 DAY)
            LIMIT 5";
    $result = $conn->query($sql);
    $alerts['late_bills'] = $result->fetch_all(MYSQLI_ASSOC);
    
    // عدادات معطلة
    $sql = "SELECT m.*, c.name as customer_name 
            FROM meters m
            JOIN customers c ON m.customer_id = c.id
            WHERE NOT EXISTS (
                SELECT 1 FROM meter_readings mr 
                WHERE mr.meter_id = m.id 
                AND mr.reading_date > DATE_SUB(NOW(), INTERVAL 2 DAY)
            )
            LIMIT 5";
    $result = $conn->query($sql);
    $alerts['inactive_meters'] = $result->fetch_all(MYSQLI_ASSOC);
    
    return $alerts;
}
}
?>