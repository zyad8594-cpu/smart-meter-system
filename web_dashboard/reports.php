<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

// التحقق من تسجيل الدخول
requireLogin();

$conn = getConnection();

// الحصول على البارامترات
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'consumption';
$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$month = isset($_GET['month']) ? intval($_GET['month']) : date('m');
$customer_id = isset($_GET['customer']) ? intval($_GET['customer']) : 0;

// جلب قائمة السنوات المتاحة
$years_sql = "SELECT DISTINCT YEAR(created_at) as year FROM bills UNION SELECT DISTINCT YEAR(reading_date) FROM meter_readings ORDER BY year DESC";
$years_result = $conn->query($years_sql);
$years = $years_result->fetch_all(MYSQLI_ASSOC);

// جلب قائمة المشتركين
$customers_sql = "SELECT id, name FROM customers ORDER BY name";
$customers_result = $conn->query($customers_sql);
$customers = $customers_result->fetch_all(MYSQLI_ASSOC);

// البيانات حسب نوع التقرير
$report_data = [];
$report_title = '';
$chart_labels = [];
$chart_data = [];
$chart_colors = [];

switch ($report_type) {
    case 'consumption':
        $report_title = 'تقرير الاستهلاك الشهري';
        $report_data = getMonthlyConsumptionReport($conn, $year);
        break;
        
    case 'bills':
        $report_title = 'تقرير الفواتير';
        $report_data = getBillsReport($conn, $year, $month, $customer_id);
        break;
        
    case 'customers':
        $report_title = 'تقرير المشتركين';
        $report_data = getCustomersReport($conn, $year);
        break;
        
    case 'meters':
        $report_title = 'تقرير العدادات';
        $report_data = getMetersReport($conn);
        break;
        
    case 'financial':
        $report_title = 'تقرير مالي';
        $report_data = getFinancialReport($conn, $year, $month);
        break;
        
    case 'alerts':
        $report_title = 'تقرير التنبيهات';
        $report_data = getAlertsReport($conn);
        break;
}

closeConnection($conn);

// دوال توليد التقارير
function getMonthlyConsumptionReport($conn, $year) {
    $sql = "SELECT 
                MONTH(reading_date) as month,
                YEAR(reading_date) as year,
                SUM(energy) as total_consumption,
                AVG(power) as avg_power,
                MAX(power) as max_power,
                COUNT(*) as readings_count
            FROM meter_readings
            WHERE YEAR(reading_date) = ?
            GROUP BY YEAR(reading_date), MONTH(reading_date)
            ORDER BY month";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $year);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $data = [];
    $month_names = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 
                    'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    
    while ($row = $result->fetch_assoc()) {
        $data[] = [
            'month' => $month_names[$row['month'] - 1],
            'month_num' => $row['month'],
            'year' => $row['year'],
            'total_consumption' => round($row['total_consumption'], 3),
            'avg_power' => round($row['avg_power'], 2),
            'max_power' => round($row['max_power'], 2),
            'readings_count' => $row['readings_count']
        ];
    }
    
    $stmt->close();
    return $data;
}

function getBillsReport($conn, $year, $month, $customer_id) {
    $sql = "SELECT 
                b.*,
                c.name as customer_name,
                c.meter_number,
                DATE_FORMAT(b.bill_date, '%Y-%m') as bill_month,
                COUNT(*) OVER() as total_count,
                SUM(b.amount) OVER() as total_amount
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
    
    $data = [];
    $stats = [
        'total_bills' => 0,
        'total_amount' => 0,
        'paid_amount' => 0,
        'unpaid_amount' => 0,
        'pending_amount' => 0
    ];
    
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
        
        $stats['total_bills']++;
        $stats['total_amount'] += $row['amount'];
        
        switch ($row['status']) {
            case 'paid':
                $stats['paid_amount'] += $row['amount'];
                break;
            case 'unpaid':
                $stats['unpaid_amount'] += $row['amount'];
                break;
            case 'pending':
                $stats['pending_amount'] += $row['amount'];
                break;
        }
    }
    
    $stmt->close();
    
    return [
        'data' => $data,
        'stats' => $stats
    ];
}

function getCustomersReport($conn, $year) {
    // تقرير المشتركين حسب السنة
    $sql = "SELECT 
                c.*,
                COUNT(b.id) as total_bills,
                SUM(CASE WHEN b.status = 'unpaid' THEN 1 ELSE 0 END) as unpaid_bills,
                SUM(b.amount) as total_amount,
                SUM(CASE WHEN b.status = 'unpaid' THEN b.amount ELSE 0 END) as unpaid_amount,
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
    
    $data = $result->fetch_all(MYSQLI_ASSOC);
    
    // إحصائيات إضافية
    $stats_sql = "SELECT 
                    COUNT(*) as total_customers,
                    COUNT(CASE WHEN DATE(created_at) >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as new_customers_30d,
                    AVG(TIMESTAMPDIFF(DAY, created_at, NOW())) as avg_customer_age
                  FROM customers";
    
    $stats_result = $conn->query($stats_sql);
    $stats = $stats_result->fetch_assoc();
    
    $stmt->close();
    
    return [
        'data' => $data,
        'stats' => $stats
    ];
}

function getMetersReport($conn) {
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
    $data = $result->fetch_all(MYSQLI_ASSOC);
    
    // إحصائيات العدادات
    $stats_sql = "SELECT 
                    COUNT(*) as total_meters,
                    SUM(CASE WHEN relay_status = 'ON' THEN 1 ELSE 0 END) as active_meters,
                    SUM(CASE WHEN relay_status = 'OFF' THEN 1 ELSE 0 END) as inactive_meters,
                    AVG(TIMESTAMPDIFF(DAY, created_at, NOW())) as avg_meter_age
                  FROM meters";
    
    $stats_result = $conn->query($stats_sql);
    $stats = $stats_result->fetch_assoc();
    
    return [
        'data' => $data,
        'stats' => $stats
    ];
}

function getFinancialReport($conn, $year, $month) {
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
    
    $data = $result->fetch_all(MYSQLI_ASSOC);
    
    // إجماليات
    $total_sql = "SELECT 
                    SUM(amount) as grand_total,
                    SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as grand_paid,
                    SUM(CASE WHEN status = 'unpaid' THEN amount ELSE 0 END) as grand_unpaid,
                    COUNT(*) as total_bills
                  FROM bills
                  WHERE YEAR(bill_date) = ?";
    
    if ($month > 0) {
        $total_sql .= " AND MONTH(bill_date) = ?";
    }
    
    $total_stmt = $conn->prepare($total_sql);
    
    if ($month > 0) {
        $total_stmt->bind_param("ii", $year, $month);
    } else {
        $total_stmt->bind_param("i", $year);
    }
    
    $total_stmt->execute();
    $total_result = $total_stmt->get_result();
    $totals = $total_result->fetch_assoc();
    
    $stmt->close();
    $total_stmt->close();
    
    return [
        'data' => $data,
        'totals' => $totals
    ];
}

function getAlertsReport($conn) {
    // الحصول على قراءات عالية الاستهلاك
    $sql = "SELECT 
                mr.*,
                m.meter_number,
                c.name as customer_name,
                c.phone
            FROM meter_readings mr
            LEFT JOIN meters m ON mr.meter_id = m.id
            LEFT JOIN customers c ON m.customer_id = c.id
            WHERE mr.power > 1000  -- عتبة الاستهلاك المرتفع
            AND mr.reading_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            ORDER BY mr.power DESC
            LIMIT 50";
    
    $result = $conn->query($sql);
    $high_consumption = $result->fetch_all(MYSQLI_ASSOC);
    
    // الفواتير المتأخرة
    $bills_sql = "SELECT 
                    b.*,
                    c.name as customer_name,
                    c.phone,
                    DATEDIFF(NOW(), b.bill_date) as days_late
                  FROM bills b
                  LEFT JOIN customers c ON b.customer_id = c.id
                  WHERE b.status = 'unpaid'
                  AND b.bill_date < DATE_SUB(NOW(), INTERVAL 30 DAY)
                  ORDER BY b.bill_date
                  LIMIT 50";
    
    $bills_result = $conn->query($bills_sql);
    $late_bills = $bills_result->fetch_all(MYSQLI_ASSOC);
    
    // العدادات المعطلة
    $meters_sql = "SELECT 
                    m.*,
                    c.name as customer_name,
                    c.phone,
                    DATEDIFF(NOW(), mr.reading_date) as days_since_last_reading
                  FROM meters m
                  LEFT JOIN customers c ON m.customer_id = c.id
                  LEFT JOIN meter_readings mr ON m.id = mr.meter_id
                  WHERE mr.reading_date < DATE_SUB(NOW(), INTERVAL 2 DAY)
                  OR mr.id IS NULL
                  ORDER BY mr.reading_date
                  LIMIT 50";
    
    $meters_result = $conn->query($meters_sql);
    $inactive_meters = $meters_result->fetch_all(MYSQLI_ASSOC);
    
    return [
        'high_consumption' => $high_consumption,
        'late_bills' => $late_bills,
        'inactive_meters' => $inactive_meters
    ];
}
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <h1><i class="fas fa-chart-bar"></i> التقارير والإحصائيات</h1>
    
    <!-- فلاتر التقارير -->
    <div class="filters-section">
        <form method="GET" class="filter-form">
            <div class="filter-row">
                <div class="filter-group">
                    <label>نوع التقرير</label>
                    <select name="report_type" id="report_type" class="form-control" onchange="updateReportFilters()">
                        <option value="consumption" <?php echo $report_type == 'consumption' ? 'selected' : ''; ?>>استهلاك شهري</option>
                        <option value="bills" <?php echo $report_type == 'bills' ? 'selected' : ''; ?>>الفواتير</option>
                        <option value="customers" <?php echo $report_type == 'customers' ? 'selected' : ''; ?>>المشتركين</option>
                        <option value="meters" <?php echo $report_type == 'meters' ? 'selected' : ''; ?>>العدادات</option>
                        <option value="financial" <?php echo $report_type == 'financial' ? 'selected' : ''; ?>>مالي</option>
                        <option value="alerts" <?php echo $report_type == 'alerts' ? 'selected' : ''; ?>>التنبيهات</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>السنة</label>
                    <select name="year" class="form-control">
                        <?php foreach ($years as $year_item): ?>
                        <option value="<?php echo $year_item['year']; ?>" <?php echo $year == $year_item['year'] ? 'selected' : ''; ?>>
                            <?php echo $year_item['year']; ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group" id="month_filter" style="<?php echo in_array($report_type, ['bills', 'financial']) ? '' : 'display: none;'; ?>">
                    <label>الشهر</label>
                    <select name="month" class="form-control">
                        <option value="0">جميع الأشهر</option>
                        <?php
                        $months = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 
                                  'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
                        for ($i = 1; $i <= 12; $i++):
                        ?>
                        <option value="<?php echo $i; ?>" <?php echo $month == $i ? 'selected' : ''; ?>>
                            <?php echo $months[$i-1]; ?>
                        </option>
                        <?php endfor; ?>
                    </select>
                </div>
                
                <div class="filter-group" id="customer_filter" style="<?php echo $report_type == 'bills' ? '' : 'display: none;'; ?>">
                    <label>المشترك</label>
                    <select name="customer" class="form-control">
                        <option value="0">جميع المشتركين</option>
                        <?php foreach ($customers as $customer): ?>
                        <option value="<?php echo $customer['id']; ?>" <?php echo $customer_id == $customer['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($customer['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> عرض التقرير
                    </button>
                    
                    <button type="button" class="btn btn-success" onclick="exportReport()">
                        <i class="fas fa-file-excel"></i> تصدير Excel
                    </button>
                    
                    <button type="button" class="btn btn-info" onclick="printReport()">
                        <i class="fas fa-print"></i> طباعة
                    </button>
                </div>
            </div>
        </form>
    </div>
    
    <!-- عنوان التقرير -->
    <div class="report-header">
        <h2><?php echo $report_title; ?></h2>
        <p class="report-period">
            <i class="fas fa-calendar"></i>
            <?php 
            echo $year . ' ';
            if ($month > 0 && in_array($report_type, ['bills', 'financial'])) {
                $months = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 
                          'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
                echo ' - ' . $months[$month-1];
            }
            ?>
        </p>
    </div>
    
    <!-- محتوى التقرير حسب النوع -->
    <?php switch ($report_type): 
        case 'consumption': ?>
        <!-- تقرير الاستهلاك الشهري -->
        <div class="section">
            <h3><i class="fas fa-chart-line"></i> الاستهلاك الشهري - <?php echo $year; ?></h3>
            
            <?php if (!empty($report_data)): ?>
            <div class="chart-container">
                <canvas id="consumptionChart"></canvas>
            </div>
            
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الشهر</th>
                            <th>الاستهلاك الإجمالي (ك.و.س)</th>
                            <th>متوسط القدرة (واط)</th>
                            <th>أعلى قدرة (واط)</th>
                            <th>عدد القراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_consumption = 0;
                        $total_readings = 0;
                        foreach ($report_data as $row): 
                            $total_consumption += $row['total_consumption'];
                            $total_readings += $row['readings_count'];
                        ?>
                        <tr>
                            <td><strong><?php echo $row['month']; ?></strong></td>
                            <td><?php echo number_format($row['total_consumption'], 3); ?></td>
                            <td><?php echo number_format($row['avg_power'], 2); ?></td>
                            <td><?php echo number_format($row['max_power'], 2); ?></td>
                            <td><?php echo number_format($row['readings_count']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-total">
                            <td><strong>المجموع</strong></td>
                            <td><strong><?php echo number_format($total_consumption, 3); ?> ك.و.س</strong></td>
                            <td colspan="2"></td>
                            <td><strong><?php echo number_format($total_readings); ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-chart-bar fa-3x"></i>
                <h3>لا توجد بيانات</h3>
                <p>لم يتم العثور على بيانات استهلاك للفترة المحددة</p>
            </div>
            <?php endif; ?>
        </div>
        <?php break; ?>
        
        <?php case 'bills': ?>
        <!-- تقرير الفواتير -->
        <div class="section">
            <h3><i class="fas fa-file-invoice"></i> تقرير الفواتير</h3>
            
            <?php if (!empty($report_data['data'])): ?>
            <!-- إحصائيات سريعة -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #3498db;">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                    <div class="stat-info">
                        <h3>إجمالي الفواتير</h3>
                        <p class="stat-number"><?php echo $report_data['stats']['total_bills']; ?></p>
                        <p class="stat-sub"><?php echo number_format($report_data['stats']['total_amount'], 2); ?> ر.س</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #2ecc71;">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3>مسددة</h3>
                        <p class="stat-number"><?php echo number_format($report_data['stats']['paid_amount'], 2); ?> ر.س</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #e74c3c;">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="stat-info">
                        <h3>غير مسددة</h3>
                        <p class="stat-number"><?php echo number_format($report_data['stats']['unpaid_amount'], 2); ?> ر.س</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #f39c12;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3>قيد المعالجة</h3>
                        <p class="stat-number"><?php echo number_format($report_data['stats']['pending_amount'], 2); ?> ر.س</p>
                    </div>
                </div>
            </div>
            
            <!-- جدول التفاصيل -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم الفاتورة</th>
                            <th>المشترك</th>
                            <th>رقم العداد</th>
                            <th>التاريخ</th>
                            <th>الاستهلاك</th>
                            <th>المبلغ</th>
                            <th>الحالة</th>
                            <th>طريقة الدفع</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report_data['data'] as $index => $bill): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td>INV-<?php echo str_pad($bill['id'], 6, '0', STR_PAD_LEFT); ?></td>
                            <td><?php echo htmlspecialchars($bill['customer_name']); ?></td>
                            <td><?php echo $bill['meter_number']; ?></td>
                            <td><?php echo arabicDate($bill['bill_date']); ?></td>
                            <td><?php echo number_format($bill['consumption'], 2); ?> ك.و.س</td>
                            <td><strong><?php echo number_format($bill['amount'], 2); ?> ر.س</strong></td>
                            <td>
                                <?php if ($bill['status'] == 'paid'): ?>
                                <span class="status-badge status-active">مسددة</span>
                                <?php elseif ($bill['status'] == 'unpaid'): ?>
                                <span class="status-badge status-inactive">غير مسددة</span>
                                <?php else: ?>
                                <span class="status-badge status-pending">قيد المعالجة</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $bill['payment_method'] ?: '---'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-file-invoice-dollar fa-3x"></i>
                <h3>لا توجد فواتير</h3>
                <p>لم يتم العثور على فواتير للفترة المحددة</p>
            </div>
            <?php endif; ?>
        </div>
        <?php break; ?>
        
        <?php case 'customers': ?>
        <!-- تقرير المشتركين -->
        <div class="section">
            <h3><i class="fas fa-users"></i> تقرير المشتركين - <?php echo $year; ?></h3>
            
            <?php if (!empty($report_data['data'])): ?>
            <!-- إحصائيات -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #3498db;">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <h3>إجمالي المشتركين</h3>
                        <p class="stat-number"><?php echo $report_data['stats']['total_customers']; ?></p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #2ecc71;">
                        <i class="fas fa-user-plus"></i>
                    </div>
                    <div class="stat-info">
                        <h3>جدد (30 يوم)</h3>
                        <p class="stat-number"><?php echo $report_data['stats']['new_customers_30d']; ?></p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #e74c3c;">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                    <div class="stat-info">
                        <h3>متوسط الاستهلاك</h3>
                        <p class="stat-number">
                            <?php 
                            $total_consumption = array_sum(array_column($report_data['data'], 'total_consumption'));
                            $avg_consumption = count($report_data['data']) > 0 ? $total_consumption / count($report_data['data']) : 0;
                            echo number_format($avg_consumption, 2); 
                            ?> ك.و.س
                        </p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #f39c12;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3>متوسط العمر</h3>
                        <p class="stat-number"><?php echo round($report_data['stats']['avg_customer_age'], 0); ?> يوم</p>
                    </div>
                </div>
            </div>
            
            <!-- جدول المشتركين -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>اسم المشترك</th>
                            <th>رقم العميل</th>
                            <th>رقم العداد</th>
                            <th>رقم الهاتف</th>
                            <th>تاريخ التسجيل</th>
                            <th>إجمالي الفواتير</th>
                            <th>غير مسددة</th>
                            <th>إجمالي المبلغ</th>
                            <th>الاستهلاك (ك.و.س)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report_data['data'] as $index => $customer): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td><strong><?php echo htmlspecialchars($customer['name']); ?></strong></td>
                            <td><?php echo $customer['customer_number']; ?></td>
                            <td><?php echo $customer['meter_number']; ?></td>
                            <td><?php echo $customer['phone']; ?></td>
                            <td><?php echo arabicDate($customer['created_at']); ?></td>
                            <td><?php echo $customer['total_bills']; ?></td>
                            <td>
                                <?php if ($customer['unpaid_bills'] > 0): ?>
                                <span class="badge badge-danger"><?php echo $customer['unpaid_bills']; ?></span>
                                <?php else: ?>
                                <span class="badge badge-success">0</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format($customer['total_amount'], 2); ?> ر.س</td>
                            <td><?php echo number_format($customer['total_consumption'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users-slash fa-3x"></i>
                <h3>لا يوجد مشتركون</h3>
                <p>لم يتم العثور على بيانات المشتركين</p>
            </div>
            <?php endif; ?>
        </div>
        <?php break; ?>
        
        <?php case 'meters': ?>
        <!-- تقرير العدادات -->
        <div class="section">
            <h3><i class="fas fa-bolt"></i> تقرير العدادات</h3>
            
            <?php if (!empty($report_data['data'])): ?>
            <!-- إحصائيات -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #3498db;">
                        <i class="fas fa-plug"></i>
                    </div>
                    <div class="stat-info">
                        <h3>إجمالي العدادات</h3>
                        <p class="stat-number"><?php echo $report_data['stats']['total_meters']; ?></p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #2ecc71;">
                        <i class="fas fa-power-on"></i>
                    </div>
                    <div class="stat-info">
                        <h3>نشطة</h3>
                        <p class="stat-number"><?php echo $report_data['stats']['active_meters']; ?></p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #e74c3c;">
                        <i class="fas fa-power-off"></i>
                    </div>
                    <div class="stat-info">
                        <h3>معطلة</h3>
                        <p class="stat-number"><?php echo $report_data['stats']['inactive_meters']; ?></p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon" style="background-color: #f39c12;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <h3>متوسط العمر</h3>
                        <p class="stat-number"><?php echo round($report_data['stats']['avg_meter_age'], 0); ?> يوم</p>
                    </div>
                </div>
            </div>
            
            <!-- جدول العدادات -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>رقم العداد</th>
                            <th>المشترك</th>
                            <th>الهاتف</th>
                            <th>العنوان</th>
                            <th>حالة الريلاي</th>
                            <th>آخر قراءة</th>
                            <th>إجمالي الاستهلاك</th>
                            <th>متوسط القدرة</th>
                            <th>تاريخ التثبيت</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report_data['data'] as $index => $meter): ?>
                        <tr>
                            <td><?php echo $index + 1; ?></td>
                            <td><strong><?php echo $meter['meter_number']; ?></strong></td>
                            <td><?php echo htmlspecialchars($meter['customer_name']); ?></td>
                            <td><?php echo $meter['phone']; ?></td>
                            <td><?php echo htmlspecialchars($meter['address']); ?></td>
                            <td>
                                <?php if ($meter['relay_status'] == 'ON'): ?>
                                <span class="status-badge status-active">تشغيل</span>
                                <?php else: ?>
                                <span class="status-badge status-inactive">إيقاف</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($meter['last_reading_date']): ?>
                                <?php echo date('Y-m-d H:i', strtotime($meter['last_reading_date'])); ?>
                                <?php else: ?>
                                <span class="text-muted">لا توجد قراءات</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format($meter['total_consumption'], 2); ?> ك.و.س</td>
                            <td><?php echo number_format($meter['avg_power'], 2); ?> واط</td>
                            <td><?php echo arabicDate($meter['created_at']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-plug fa-3x"></i>
                <h3>لا توجد عدادات</h3>
                <p>لم يتم العثور على بيانات العدادات</p>
            </div>
            <?php endif; ?>
        </div>
        <?php break; ?>
        
        <?php case 'financial': ?>
        <!-- تقرير مالي -->
        <div class="section">
            <h3><i class="fas fa-money-bill-wave"></i> التقرير المالي - <?php echo $year; ?></h3>
            
            <?php if (!empty($report_data['data'])): ?>
            <!-- ملخص مالي -->
            <div class="financial-summary">
                <div class="summary-card">
                    <h4>ملخص مالي</h4>
                    <div class="summary-item">
                        <span class="label">إجمالي الفواتير:</span>
                        <span class="value"><?php echo number_format($report_data['totals']['grand_total'], 2); ?> ر.س</span>
                    </div>
                    <div class="summary-item">
                        <span class="label">إجمالي المسدد:</span>
                        <span class="value text-success"><?php echo number_format($report_data['totals']['grand_paid'], 2); ?> ر.س</span>
                    </div>
                    <div class="summary-item">
                        <span class="label">إجمالي غير المسدد:</span>
                        <span class="value text-danger"><?php echo number_format($report_data['totals']['grand_unpaid'], 2); ?> ر.س</span>
                    </div>
                    <div class="summary-item">
                        <span class="label">نسبة التحصيل:</span>
                        <span class="value">
                            <?php 
                            $collection_rate = $report_data['totals']['grand_total'] > 0 ? 
                                ($report_data['totals']['grand_paid'] / $report_data['totals']['grand_total']) * 100 : 0;
                            echo number_format($collection_rate, 2); ?>%
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- مخطط الإيرادات -->
            <div class="chart-container">
                <canvas id="revenueChart"></canvas>
            </div>
            
            <!-- جدول التفاصيل -->
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الفترة</th>
                            <th>عدد الفواتير</th>
                            <th>الإيرادات الإجمالية</th>
                            <th>المسدد</th>
                            <th>غير المسدد</th>
                            <th>قيد المعالجة</th>
                            <th>نسبة التحصيل</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report_data['data'] as $row): 
                            $collection_rate = $row['total_amount'] > 0 ? ($row['paid_amount'] / $row['total_amount']) * 100 : 0;
                        ?>
                        <tr>
                            <td><strong><?php echo $row['period']; ?></strong></td>
                            <td><?php echo $row['bills_count']; ?></td>
                            <td><strong><?php echo number_format($row['total_amount'], 2); ?> ر.س</strong></td>
                            <td class="text-success"><?php echo number_format($row['paid_amount'], 2); ?> ر.س</td>
                            <td class="text-danger"><?php echo number_format($row['unpaid_amount'], 2); ?> ر.س</td>
                            <td class="text-warning"><?php echo number_format($row['pending_amount'], 2); ?> ر.س</td>
                            <td>
                                <div class="progress">
                                    <div class="progress-bar bg-success" style="width: <?php echo $collection_rate; ?>%">
                                        <?php echo number_format($collection_rate, 1); ?>%
                                    </div>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-money-bill-wave fa-3x"></i>
                <h3>لا توجد بيانات مالية</h3>
                <p>لم يتم العثور على بيانات مالية للفترة المحددة</p>
            </div>
            <?php endif; ?>
        </div>
        <?php break; ?>
        
        <?php case 'alerts': ?>
        <!-- تقرير التنبيهات -->
        <div class="section">
            <h3><i class="fas fa-exclamation-triangle"></i> تقرير التنبيهات</h3>
            
            <!-- الاستهلاك المرتفع -->
            <div class="alert-section">
                <h4><i class="fas fa-fire text-danger"></i> الاستهلاك المرتفع (آخر 7 أيام)</h4>
                <?php if (!empty($report_data['high_consumption'])): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>المشترك</th>
                                <th>رقم العداد</th>
                                <th>القدرة (واط)</th>
                                <th>الطاقة (ك.و.س)</th>
                                <th>التاريخ</th>
                                <th>الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_data['high_consumption'] as $index => $reading): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($reading['customer_name']); ?></td>
                                <td><?php echo $reading['meter_number']; ?></td>
                                <td class="text-danger"><strong><?php echo number_format($reading['power'], 2); ?></strong></td>
                                <td><?php echo number_format($reading['energy'], 3); ?></td>
                                <td><?php echo date('Y-m-d H:i', strtotime($reading['reading_date'])); ?></td>
                                <td>
                                    <a href="control.php" class="btn btn-sm btn-warning">
                                        <i class="fas fa-power-off"></i> فحص
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> لا توجد حالات استهلاك مرتفع
                </div>
                <?php endif; ?>
            </div>
            
            <!-- الفواتير المتأخرة -->
            <div class="alert-section">
                <h4><i class="fas fa-clock text-warning"></i> الفواتير المتأخرة (أكثر من 30 يوم)</h4>
                <?php if (!empty($report_data['late_bills'])): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>المشترك</th>
                                <th>رقم الفاتورة</th>
                                <th>المبلغ</th>
                                <th>تاريخ الفاتورة</th>
                                <th>أيام التأخير</th>
                                <th>الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_data['late_bills'] as $index => $bill): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($bill['customer_name']); ?></td>
                                <td>INV-<?php echo str_pad($bill['id'], 6, '0', STR_PAD_LEFT); ?></td>
                                <td class="text-danger"><strong><?php echo number_format($bill['amount'], 2); ?> ر.س</strong></td>
                                <td><?php echo arabicDate($bill['bill_date']); ?></td>
                                <td>
                                    <span class="badge badge-danger"><?php echo $bill['days_late']; ?> يوم</span>
                                </td>
                                <td>
                                    <a href="bills.php" class="btn btn-sm btn-primary">
                                        <i class="fas fa-money-bill"></i> متابعة
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> لا توجد فواتير متأخرة
                </div>
                <?php endif; ?>
            </div>
            
            <!-- العدادات المعطلة -->
            <div class="alert-section">
                <h4><i class="fas fa-plug text-danger"></i> العدادات المعطلة (آخر قراءة قبل يومين)</h4>
                <?php if (!empty($report_data['inactive_meters'])): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>المشترك</th>
                                <th>رقم العداد</th>
                                <th>آخر قراءة</th>
                                <th>أيام منذ آخر قراءة</th>
                                <th>حالة الريلاي</th>
                                <th>الإجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report_data['inactive_meters'] as $index => $meter): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($meter['customer_name']); ?></td>
                                <td><?php echo $meter['meter_number']; ?></td>
                                <td>
                                    <?php if ($meter['days_since_last_reading']): ?>
                                    <?php echo date('Y-m-d H:i', strtotime($meter['last_reading_date'])); ?>
                                    <?php else: ?>
                                    <span class="text-muted">لا توجد قراءات</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-warning"><?php echo $meter['days_since_last_reading'] ?: 'غير معروف'; ?> يوم</span>
                                </td>
                                <td>
                                    <?php if ($meter['relay_status'] == 'ON'): ?>
                                    <span class="status-badge status-active">تشغيل</span>
                                    <?php else: ?>
                                    <span class="status-badge status-inactive">إيقاف</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="control.php" class="btn btn-sm btn-danger">
                                        <i class="fas fa-wrench"></i> صيانة
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> جميع العدادات تعمل بشكل طبيعي
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php break; ?>
        
    <?php endswitch; ?>
</div>

<script>
// تحديث فلاتر التقرير حسب النوع المحدد
function updateReportFilters() {
    const reportType = document.getElementById('report_type').value;
    const monthFilter = document.getElementById('month_filter');
    const customerFilter = document.getElementById('customer_filter');
    
    if (reportType === 'bills' || reportType === 'financial') {
        monthFilter.style.display = 'block';
    } else {
        monthFilter.style.display = 'none';
    }
    
    if (reportType === 'bills') {
        customerFilter.style.display = 'block';
    } else {
        customerFilter.style.display = 'none';
    }
}

// تصدير التقرير إلى Excel
function exportReport() {
    const reportType = document.getElementById('report_type').value;
    const year = document.querySelector('select[name="year"]').value;
    const month = document.querySelector('select[name="month"]').value;
    const customer = document.querySelector('select[name="customer"]')?.value || 0;
    
    window.location.href = `api/export_report.php?type=${reportType}&year=${year}&month=${month}&customer=${customer}`;
}

// طباعة التقرير
function printReport() {
    window.print();
}

// رسم مخططات التقارير
document.addEventListener('DOMContentLoaded', function() {
    // مخطط الاستهلاك الشهري
    const consumptionCtx = document.getElementById('consumptionChart');
    if (consumptionCtx) {
        const consumptionData = <?php echo json_encode($report_data); ?>;
        const labels = consumptionData.map(item => item.month);
        const data = consumptionData.map(item => item.total_consumption);
        
        new Chart(consumptionCtx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'الاستهلاك (ك.و.س)',
                    data: data,
                    backgroundColor: 'rgba(52, 152, 219, 0.7)',
                    borderColor: 'rgba(52, 152, 219, 1)',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ' + context.parsed.y.toFixed(3) + ' ك.و.س';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'كيلوواط/ساعة'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'الشهر'
                        }
                    }
                }
            }
        });
    }
    
    // مخطط الإيرادات
    const revenueCtx = document.getElementById('revenueChart');
    if (revenueCtx) {
        const revenueData = <?php echo json_encode($report_data['data'] ?? []); ?>;
        const labels = revenueData.map(item => item.period);
        const totalData = revenueData.map(item => item.total_amount);
        const paidData = revenueData.map(item => item.paid_amount);
        
        new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'إجمالي الإيرادات',
                        data: totalData,
                        borderColor: 'rgba(52, 152, 219, 1)',
                        backgroundColor: 'rgba(52, 152, 219, 0.1)',
                        tension: 0.3,
                        fill: true
                    },
                    {
                        label: 'الإيرادات المسددة',
                        data: paidData,
                        borderColor: 'rgba(46, 204, 113, 1)',
                        backgroundColor: 'rgba(46, 204, 113, 0.1)',
                        tension: 0.3,
                        fill: true
                    }
                ]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: true,
                        position: 'top'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.dataset.label + ': ' + context.parsed.y.toFixed(2) + ' ر.س';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'الريال السعودي'
                        }
                    },
                    x: {
                        title: {
                            display: true,
                            text: 'الفترة'
                        }
                    }
                }
            }
        });
    }
    
    // تحديث فلاتر التقرير عند التحميل
    updateReportFilters();
});
</script>

<style>
.report-header {
    background: linear-gradient(135deg, #2c3e50, #3498db);
    color: white;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    text-align: center;
}

.report-header h2 {
    margin: 0 0 10px 0;
    color: white;
}

.report-period {
    margin: 0;
    font-size: 18px;
    opacity: 0.9;
}

.alert-section {
    margin-bottom: 30px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 10px;
    border-left: 5px solid #f39c12;
}

.alert-section h4 {
    margin-top: 0;
    margin-bottom: 15px;
    color: #2c3e50;
}

.financial-summary {
    margin-bottom: 30px;
}

.summary-card {
    background: white;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.1);
    max-width: 400px;
    margin: 0 auto;
}

.summary-item {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #eee;
}

.summary-item:last-child {
    border-bottom: none;
}

.summary-item .label {
    font-weight: 600;
    color: #2c3e50;
}

.summary-item .value {
    font-weight: bold;
}

.table-total {
    background-color: #f8f9fa;
    font-weight: bold;
}

.table-total td {
    border-top: 2px solid #ddd;
}

.progress {
    height: 20px;
    background-color: #e9ecef;
    border-radius: 5px;
    overflow: hidden;
}

.progress-bar {
    height: 100%;
    text-align: center;
    color: white;
    font-weight: bold;
    line-height: 20px;
}

.chart-container {
    position: relative;
    height: 400px;
    width: 100%;
    margin: 20px 0;
}

@media print {
    .filters-section, .action-buttons, nav, footer {
        display: none !important;
    }
    
    .container {
        padding: 0;
    }
    
    .report-header {
        background: none;
        color: black;
        padding: 10px;
    }
    
    .report-header h2 {
        color: black;
    }
}
</style>

<?php include 'includes/footer.php'; ?>