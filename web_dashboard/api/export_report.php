<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

$conn = getConnection();

// الحصول على البارامترات
$report_type = isset($_GET['type']) ? $_GET['type'] : 'consumption';
$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$month = isset($_GET['month']) ? intval($_GET['month']) : 0;
$customer_id = isset($_GET['customer']) ? intval($_GET['customer']) : 0;

// تحديد اسم الملف
$filename = "تقرير_" . $report_type . "_" . $year . ($month > 0 ? "_" . $month : "") . ".csv";

// رأس CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// فتح مخرج PHP للكتابة
$output = fopen('php://output', 'w');

// كتابة رأس BOM للترميز UTF-8
fwrite($output, "\xEF\xBB\xBF");

// توليد التقرير حسب النوع
switch ($report_type) {
    case 'consumption':
        exportConsumptionReport($conn, $output, $year);
        break;
        
    case 'bills':
        exportBillsReport($conn, $output, $year, $month, $customer_id);
        break;
        
    case 'customers':
        exportCustomersReport($conn, $output, $year);
        break;
        
    case 'meters':
        exportMetersReport($conn, $output);
        break;
        
    case 'financial':
        exportFinancialReport($conn, $output, $year, $month);
        break;
}

fclose($output);
closeConnection($conn);
exit();

// دوال التصدير
function exportConsumptionReport($conn, $output, $year) {
    // كتابة العنوان
    fputcsv($output, ['تقرير الاستهلاك الشهري - ' . $year], ',');
    fputcsv($output, [], ',');
    
    // كتابة العناوين
    fputcsv($output, ['الشهر', 'الاستهلاك الإجمالي (ك.و.س)', 'متوسط القدرة (واط)', 'أعلى قدرة (واط)', 'عدد القراءات'], ',');
    
    // جلب البيانات
    $sql = "SELECT 
                MONTH(reading_date) as month,
                SUM(energy) as total_consumption,
                AVG(power) as avg_power,
                MAX(power) as max_power,
                COUNT(*) as readings_count
            FROM meter_readings
            WHERE YEAR(reading_date) = ?
            GROUP BY MONTH(reading_date)
            ORDER BY month";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $year);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $month_names = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 
                    'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    
    while ($row = $result->fetch_assoc()) {
        $data = [
            $month_names[$row['month'] - 1],
            number_format($row['total_consumption'], 3),
            number_format($row['avg_power'], 2),
            number_format($row['max_power'], 2),
            $row['readings_count']
        ];
        fputcsv($output, $data, ',');
    }
    
    $stmt->close();
}

function exportBillsReport($conn, $output, $year, $month, $customer_id) {
    // كتابة العنوان
    fputcsv($output, ['تقرير الفواتير - ' . $year . ($month > 0 ? '-' . $month : '')], ',');
    fputcsv($output, [], ',');
    
    // كتابة العناوين
    fputcsv($output, ['رقم الفاتورة', 'المشترك', 'رقم العداد', 'التاريخ', 'الاستهلاك (ك.و.س)', 'المبلغ (ر.س)', 'الحالة', 'طريقة الدفع', 'تاريخ التسديد'], ',');
    
    // بناء استعلام SQL
    $sql = "SELECT 
                b.*,
                c.name as customer_name,
                c.meter_number
            FROM bills b
            LEFT JOIN customers c ON b.customer_id = c.id
            WHERE YEAR(b.bill_date) = ?";
    
    $params = [$year];
    $types = "i";
    
    if ($month > 0) {
        $sql .= " AND MONTH(b.bill_date) = ?";
        $params[] = $month;
        $types .= "i";
    }
    
    if ($customer_id > 0) {
        $sql .= " AND b.customer_id = ?";
        $params[] = $customer_id;
        $types .= "i";
    }
    
    $sql .= " ORDER BY b.bill_date DESC";
    
    $stmt = $conn->prepare($sql);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $status_ar = [
            'paid' => 'مسددة',
            'unpaid' => 'غير مسددة',
            'pending' => 'قيد المعالجة'
        ];
        
        $data = [
            'INV-' . str_pad($row['id'], 6, '0', STR_PAD_LEFT),
            $row['customer_name'],
            $row['meter_number'],
            $row['bill_date'],
            number_format($row['consumption'], 2),
            number_format($row['amount'], 2),
            $status_ar[$row['status']],
            $row['payment_method'] ?: '---',
            $row['payment_date'] ?: '---'
        ];
        fputcsv($output, $data, ',');
    }
    
    $stmt->close();
}

function exportCustomersReport($conn, $output, $year) {
    // كتابة العنوان
    fputcsv($output, ['تقرير المشتركين - ' . $year], ',');
    fputcsv($output, [], ',');
    
    // كتابة العناوين
    fputcsv($output, ['اسم المشترك', 'رقم العميل', 'رقم العداد', 'رقم الهاتف', 'البريد الإلكتروني', 'العنوان', 'تاريخ التسجيل', 'إجمالي الفواتير', 'فواتير غير مسددة', 'إجمالي المبلغ (ر.س)', 'الاستهلاك (ك.و.س)'], ',');
    
    // جلب البيانات
    $sql = "SELECT 
                c.*,
                COUNT(b.id) as total_bills,
                SUM(CASE WHEN b.status = 'unpaid' THEN 1 ELSE 0 END) as unpaid_bills,
                SUM(b.amount) as total_amount,
                COALESCE((SELECT SUM(energy) FROM meter_readings mr 
                         LEFT JOIN meters m ON mr.meter_id = m.id 
                         WHERE m.customer_id = c.id AND YEAR(mr.reading_date) = ?), 0) as total_consumption
            FROM customers c
            LEFT JOIN bills b ON c.id = b.customer_id AND YEAR(b.bill_date) = ?
            GROUP BY c.id
            ORDER BY c.created_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $year, $year);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $data = [
            $row['name'],
            $row['customer_number'],
            $row['meter_number'],
            $row['phone'],
            $row['email'],
            $row['address'],
            $row['created_at'],
            $row['total_bills'],
            $row['unpaid_bills'],
            number_format($row['total_amount'], 2),
            number_format($row['total_consumption'], 2)
        ];
        fputcsv($output, $data, ',');
    }
    
    $stmt->close();
}

function exportMetersReport($conn, $output) {
    // كتابة العنوان
    fputcsv($output, ['تقرير العدادات'], ',');
    fputcsv($output, [], ',');
    
    // كتابة العناوين
    fputcsv($output, ['رقم العداد', 'المشترك', 'الهاتف', 'العنوان', 'حالة الريلاي', 'آخر قراءة', 'إجمالي الاستهلاك (ك.و.س)', 'متوسط القدرة (واط)', 'تاريخ التثبيت'], ',');
    
    // جلب البيانات
    $sql = "SELECT 
                m.*,
                c.name as customer_name,
                c.phone,
                c.address,
                (SELECT MAX(reading_date) FROM meter_readings WHERE meter_id = m.id) as last_reading_date,
                (SELECT SUM(energy) FROM meter_readings WHERE meter_id = m.id) as total_consumption,
                (SELECT AVG(power) FROM meter_readings WHERE meter_id = m.id) as avg_power
            FROM meters m
            LEFT JOIN customers c ON m.customer_id = c.id
            ORDER BY c.name";
    
    $result = $conn->query($sql);
    
    while ($row = $result->fetch_assoc()) {
        $relay_status = $row['relay_status'] == 'ON' ? 'تشغيل' : 'إيقاف';
        
        $data = [
            $row['meter_number'],
            $row['customer_name'],
            $row['phone'],
            $row['address'],
            $relay_status,
            $row['last_reading_date'] ?: 'لا توجد قراءات',
            number_format($row['total_consumption'], 2),
            number_format($row['avg_power'], 2),
            $row['created_at']
        ];
        fputcsv($output, $data, ',');
    }
}

function exportFinancialReport($conn, $output, $year, $month) {
    // كتابة العنوان
    fputcsv($output, ['تقرير مالي - ' . $year . ($month > 0 ? '-' . $month : '')], ',');
    fputcsv($output, [], ',');
    
    // كتابة العناوين
    fputcsv($output, ['الفترة', 'عدد الفواتير', 'الإيرادات الإجمالية (ر.س)', 'المسدد (ر.س)', 'غير المسدد (ر.س)', 'قيد المعالجة (ر.س)', 'نسبة التحصيل (%)'], ',');
    
    // جلب البيانات
    $sql = "SELECT 
                DATE_FORMAT(bill_date, '%Y-%m') as period,
                COUNT(*) as bills_count,
                SUM(amount) as total_amount,
                SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as paid_amount,
                SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END) as unpaid_amount,
                SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) as pending_amount
            FROM bills
            WHERE YEAR(bill_date) = ?";
    
    $params = [$year];
    $types = "i";
    
    if ($month > 0) {
        $sql .= " AND MONTH(bill_date) = ?";
        $params[] = $month;
        $types .= "i";
    }
    
    $sql .= " GROUP BY DATE_FORMAT(bill_date, '%Y-%m')
              ORDER BY period";
    
    $stmt = $conn->prepare($sql);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $collection_rate = $row['total_amount'] > 0 ? ($row['paid_amount'] / $row['total_amount']) * 100 : 0;
        
        $data = [
            $row['period'],
            $row['bills_count'],
            number_format($row['total_amount'], 2),
            number_format($row['paid_amount'], 2),
            number_format($row['unpaid_amount'], 2),
            number_format($row['pending_amount'], 2),
            number_format($collection_rate, 2)
        ];
        fputcsv($output, $data, ',');
    }
    
    $stmt->close();
}
?>