<?php
// ترويسة الموقع - Header
session_start();
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>نظام العداد الذكي - Smart Meter System</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <!-- الترويسة العلوية -->
    <header>
        <div class="header-container">
            <div class="logo">
                <i class="fas fa-bolt"></i>
                <h1>نظام العداد الذكي</h1>
            </div>
            
            <?php if (isset($_SESSION['user_id'])): ?>
            <div class="user-menu">
                <span class="welcome-msg">
                    <i class="fas fa-user"></i>
                    <?php echo htmlspecialchars($_SESSION['full_name']); ?>
                </span>
                <a href="logout.php" class="btn btn-danger btn-sm">
                    <i class="fas fa-sign-out-alt"></i> خروج
                </a>
            </div>
            <?php endif; ?>
        </div>
    </header>
    
    <!-- شريط التنقل -->
    <?php if (isset($_SESSION['user_id'])): ?>
    <nav>
        <div class="nav-container">
            <ul class="nav-menu">
                <li><a href="index.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">
                    <i class="fas fa-tachometer-alt"></i> لوحة التحكم
                </a></li>
                
                <li><a href="customers.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'customers.php' ? 'active' : ''; ?>">
                    <i class="fas fa-users"></i> المشتركين
                </a></li>
                
                <li><a href="readings.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'readings.php' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-line"></i> القراءات
                </a></li>
                
                <li><a href="bills.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'bills.php' ? 'active' : ''; ?>">
                    <i class="fas fa-file-invoice"></i> الفواتير
                </a></li>
                
                <li><a href="control.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'control.php' ? 'active' : ''; ?>">
                    <i class="fas fa-power-off"></i> التحكم
                </a></li>
                
                <?php if ($_SESSION['role'] == 'admin'): ?>
                <li><a href="reports.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-bar"></i> التقارير
                </a></li>

                <!-- رابط استيراد البيانات -->
                <li><a href="../database/import_excel.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'import_excel.php' ? 'active' : ''; ?>">
                    <i class="fas fa-file-import"></i> استيراد
                </a></li>
                <?php endif; ?>
            </ul>
        </div>
    </nav>
    <?php endif; ?>
    
    <!-- الرسائل -->
    <?php if (isset($_SESSION['message'])): ?>
    <div class="container">
        <div class="alert alert-<?php echo $_SESSION['message_type']; ?>">
            <?php 
            echo $_SESSION['message'];
            unset($_SESSION['message']);
            unset($_SESSION['message_type']);
            ?>
        </div>
    </div>
    <?php endif; ?>