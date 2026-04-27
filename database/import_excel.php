<?php
include '../web_dashboard/config/database.php';

session_start();

// التحقق من صلاحيات المدير
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

$message = '';
$message_type = '';

// معالجة رفع ملف Excel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];
    
    // التحقق من وجود الملف
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $message = 'حدث خطأ أثناء رفع الملف';
        $message_type = 'error';
    } else {
        // التحقق من نوع الملف
        $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['xls', 'xlsx', 'csv'];
        
        if (!in_array($file_ext, $allowed_ext)) {
            $message = 'نوع الملف غير مدعوم. الرجاء رفع ملف Excel (xls, xlsx) أو CSV';
            $message_type = 'error';
        } else {
            // نقل الملف للمجلد المؤقت
            $temp_file = $file['tmp_name'];
            
            // استيراد البيانات حسب نوع الملف
            if ($file_ext == 'csv') {
                $imported = importCSV($temp_file);
            } else {
                $imported = importExcel($temp_file, $file_ext);
            }
            
            if ($imported['success']) {
                $message = "تم استيراد {$imported['customers']} مشترك و {$imported['readings']} قراءة بنجاح";
                $message_type = 'success';
            } else {
                $message = $imported['message'];
                $message_type = 'error';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>استيراد بيانات Excel</title>
    <link rel="stylesheet" href="../web_dashboard/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container">
        <h1><i class="fas fa-file-import"></i> استيراد بيانات من Excel</h1>
        
        <!-- تعليمات الاستيراد -->
        <div class="section">
            <h2><i class="fas fa-info-circle"></i> تعليمات الاستيراد</h2>
            <div class="instructions">
                <div class="instruction-item">
                    <i class="fas fa-download"></i>
                    <div>
                        <h3>تحميل نموذج Excel</h3>
                        <p>قم بتحميل النموذج القياسي لملء البيانات</p>
                        <a 
                            href="templates/excel_template.xlsx" 
                            class="btn btn-success"
                            onclick="downloadTemplate(event)">
                            <i class="fas fa-download"></i> تحميل النموذج
                            <script>
                                function downloadTemplate(e)
                                {
                                    e.preventDefault();
                                    alert('هذه الخدمة قيد التطوير');
                                }
                            </script>
                        </a>
                    </div>
                </div>
                
                <div class="instruction-item">
                    <i class="fas fa-table"></i>
                    <div>
                        <h3>تنسيق البيانات</h3>
                        <p>تأكد من تنسيق البيانات حسب الأعمدة التالية:</p>
                        <ul>
                            <li><strong>الإسم</strong>: اسم المشترك</li>
                            <li><strong>رقم الهاتف</strong>: رقم الجوال</li>
                            <li><strong>البريد الإلكتروني</strong>: البريد الإلكتروني (اختياري)</li>
                            <li><strong>العنوان</strong>: العنوان الكامل</li>
                            <li><strong>رقم العداد</strong>: رقم العداد</li>
                            <li><strong>القراءة</strong>: قراءة العداد الحالية</li>
                            <li><strong>التاريخ</strong>: تاريخ القراءة (YYYY-MM-DD)</li>
                        </ul>
                    </div>
                </div>
                
                <div class="instruction-item">
                    <i class="fas fa-upload"></i>
                    <div>
                        <h3>رفع الملف</h3>
                        <p>اختر ملف Excel أو CSV ثم انقر على استيراد</p>
                        <p class="text-warning"><i class="fas fa-exclamation-triangle"></i> سيتم إضافة بيانات جديدة فقط</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- نموذج رفع الملف -->
        <div class="section">
            <h2><i class="fas fa-upload"></i> رفع ملف Excel</h2>
            
            <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
            <?php endif; ?>
            
            <form method="POST" enctype="multipart/form-data" class="upload-form">
                <div class="form-group">
                    <label>اختر ملف Excel</label>
                    <input type="file" name="excel_file" accept=".xls,.xlsx,.csv" class="form-control" required>
                    <small>الحد الأقصى لحجم الملف: 10MB</small>
                </div>
                
                <div class="form-group">
                    <label>خيارات الاستيراد</label>
                    <div class="checkbox-group">
                        <label>
                            <input type="checkbox" name="create_customers" checked>
                            إنشاء مشتركين جدد
                        </label>
                        <label>
                            <input type="checkbox" name="update_existing" checked>
                            تحديث المشتركين الموجودين
                        </label>
                        <label>
                            <input type="checkbox" name="import_readings" checked>
                            استيراد قراءات العدادات
                        </label>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-upload"></i> استيراد البيانات
                    </button>
                    <button type="reset" class="btn btn-warning">
                        <i class="fas fa-redo"></i> إعادة تعيين
                    </button>
                    <a href="../web_dashboard/index.php" class="btn btn-secondary">
                        <i class="fas fa-home"></i> العودة للرئيسية
                    </a>
                </div>
            </form>
        </div>
        
        <!-- نتائج الاستيراد السابقة -->
        <div class="section">
            <h2><i class="fas fa-history"></i> سجل عمليات الاستيراد</h2>
            
            <?php
            $conn = getConnection();
            $sql = "SELECT * FROM import_logs ORDER BY created_at DESC LIMIT 10";
            $result = $conn->query($sql);
            
            if ($result->num_rows > 0):
            ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>اسم الملف</th>
                            <th>المستخدم</th>
                            <th>المشتركين</th>
                            <th>القراءات</th>
                            <th>الحالة</th>
                            <th>التاريخ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $row['id']; ?></td>
                            <td><?php echo htmlspecialchars($row['filename']); ?></td>
                            <td><?php echo htmlspecialchars($row['user_name']); ?></td>
                            <td><?php echo $row['customers_imported']; ?></td>
                            <td><?php echo $row['readings_imported']; ?></td>
                            <td>
                                <?php if ($row['status'] == 'success'): ?>
                                <span class="status-badge status-active">نجاح</span>
                                <?php else: ?>
                                <span class="status-badge status-inactive">فشل</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('Y-m-d H:i', strtotime($row['created_at'])); ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-history fa-3x"></i>
                <h3>لا توجد عمليات استيراد سابقة</h3>
                <p>لم يتم تنفيذ أي عمليات استيراد بعد</p>
            </div>
            <?php endif; ?>
            
            <?php closeConnection($conn); ?>
        </div>
    </div>
    
    <?php include '../includes/footer.php'; ?>
</body>
</html>

<?php
// دالة استيراد CSV
function importCSV($file_path) {
    $conn = getConnection();
    
    $customers_imported = 0;
    $readings_imported = 0;
    
    if (($handle = fopen($file_path, "r")) !== FALSE) {
        $row = 0;
        
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $row++;
            
            // تخطي الصف الأول (العناوين)
            if ($row == 1) continue;
            
            // التحقق من عدد الأعمدة
            if (count($data) >= 7) {
                $name = trim($data[0]);
                $phone = trim($data[1]);
                $email = trim($data[2]);
                $address = trim($data[3]);
                $meter_number = trim($data[4]);
                $reading = floatval($data[5]);
                $date = trim($data[6]);
                
                // التحقق من بيانات المشترك
                if (!empty($name) && !empty($phone) && !empty($meter_number)) {
                    // البحث عن المشترك الحالي
                    $stmt = $conn->prepare("SELECT id FROM customers WHERE meter_number = ?");
                    $stmt->bind_param("s", $meter_number);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    if ($result->num_rows > 0) {
                        // تحديث المشترك الموجود
                        $customer = $result->fetch_assoc();
                        $customer_id = $customer['id'];
                        
                        $update_stmt = $conn->prepare("UPDATE customers SET name = ?, phone = ?, email = ?, address = ? WHERE id = ?");
                        $update_stmt->bind_param("ssssi", $name, $phone, $email, $address, $customer_id);
                        $update_stmt->execute();
                        $update_stmt->close();
                    } else {
                        // إضافة مشترك جديد
                        $customer_number = generateCustomerNumber();
                        
                        $insert_stmt = $conn->prepare("INSERT INTO customers (name, phone, email, address, meter_number, customer_number) VALUES (?, ?, ?, ?, ?, ?)");
                        $insert_stmt->bind_param("ssssss", $name, $phone, $email, $address, $meter_number, $customer_number);
                        $insert_stmt->execute();
                        $customer_id = $insert_stmt->insert_id;
                        $insert_stmt->close();
                        
                        $customers_imported++;
                        
                        // إضافة عداد للمشترك
                        $meter_stmt = $conn->prepare("INSERT INTO meters (meter_number, customer_id, location) VALUES (?, ?, ?)");
                        $meter_stmt->bind_param("sis", $meter_number, $customer_id, $address);
                        $meter_stmt->execute();
                        $meter_stmt->close();
                    }
                    
                    // إضافة قراءة العداد
                    if ($reading > 0 && !empty($date)) {
                        $reading_stmt = $conn->prepare("INSERT INTO meter_readings (meter_id, energy, reading_date) 
                                                       SELECT id, ?, ? FROM meters WHERE meter_number = ?");
                        $reading_stmt->bind_param("dss", $reading, $date, $meter_number);
                        $reading_stmt->execute();
                        
                        if ($reading_stmt->affected_rows > 0) {
                            $readings_imported++;
                        }
                        
                        $reading_stmt->close();
                    }
                }
            }
        }
        
        fclose($handle);
        
        // تسجيل سجل الاستيراد
        $log_stmt = $conn->prepare("INSERT INTO import_logs (filename, customers_imported, readings_imported, status, user_name) 
                                    VALUES (?, ?, ?, 'success', ?)");
        $filename = basename($_FILES['excel_file']['name']);
        $user_name = $_SESSION['full_name'];
        $log_stmt->bind_param("siis", $filename, $customers_imported, $readings_imported, $user_name);
        $log_stmt->execute();
        $log_stmt->close();
    }
    
    closeConnection($conn);
    
    return [
        'success' => true,
        'customers' => $customers_imported,
        'readings' => $readings_imported,
        'message' => "تم استيراد {$customers_imported} مشترك و {$readings_imported} قراءة"
    ];
}

// دالة استيراد Excel (مبسطة - تحتاج مكتبة PHPExcel)
function importExcel($file_path, $file_ext) {
    // هذا مثال مبسط - في التطبيق الفعلي استخدم مكتبة مثل PhpSpreadsheet
    return [
        'success' => false,
        'customers' => 0,
        'readings' => 0,
        'message' => 'استيراد Excel يتطلب تثبيت مكتبة PhpSpreadsheet'
    ];
}

// دالة توليد رقم عميل
function generateCustomerNumber() {
    return 'CUST-' . date('Ym') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
}
?>