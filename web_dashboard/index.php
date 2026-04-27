<?php
session_start();
include 'config/database.php';

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$conn = getConnection();

// جلب إحصائيات سريعة
$stats = [];

// عدد المشتركين
$result = $conn->query("SELECT COUNT(*) as total FROM customers");
$stats['customers'] = $result->fetch_assoc()['total'];

// عدد العدادات
$result = $conn->query("SELECT COUNT(*) as total FROM meters");
$stats['meters'] = $result->fetch_assoc()['total'];

// إجمالي الاستهلاك اليوم
$today = date('Y-m-d');
$result = $conn->query("SELECT SUM(energy) as total FROM meter_readings WHERE DATE(reading_date) = '$today'");
$row = $result->fetch_assoc();
$stats['today_consumption'] = $row['total'] ?: 0;

// الفواتير غير المسددة
$result = $conn->query("SELECT COUNT(*) as total FROM bills WHERE status = 'unpaid'");
$stats['unpaid_bills'] = $result->fetch_assoc()['total'];

closeConnection($conn);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة تحكم العداد الذكي</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="container">
        <h1><i class="fas fa-tachometer-alt"></i> لوحة التحكم</h1>
        
        <!-- إحصائيات سريعة -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3>المشتركين</h3>
                    <p class="stat-number"><?php echo $stats['customers']; ?></p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-bolt"></i>
                </div>
                <div class="stat-info">
                    <h3>العدادات</h3>
                    <p class="stat-number"><?php echo $stats['meters']; ?></p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
                <div class="stat-info">
                    <h3>الاستهلاك اليوم</h3>
                    <p class="stat-number"><?php echo number_format($stats['today_consumption'], 2); ?> ك.و.س</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-file-invoice"></i>
                </div>
                <div class="stat-info">
                    <h3>فواتير غير مسددة</h3>
                    <p class="stat-number"><?php echo $stats['unpaid_bills']; ?></p>
                </div>
            </div>
        </div>
        
        <!-- قراءات حديثة -->
        <div class="section">
            <h2><i class="fas fa-history"></i> آخر القراءات</h2>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>رقم العداد</th>
                            <th>الجهد (V)</th>
                            <th>التيار (A)</th>
                            <th>القدرة (W)</th>
                            <th>الطاقة (kWh)</th>
                            <th>التاريخ</th>
                        </tr>
                    </thead>
                    <tbody id="recent-readings">
                        <!-- سيتم ملؤها بـ JavaScript -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <?php include 'includes/footer.php'; ?>
    
    <script src="js/dashboard.js"></script>
</body>
</html>