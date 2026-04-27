<?php
session_start();
include 'config/database.php';
include 'includes/functions.php';

// التحقق من تسجيل الدخول
requireLogin();

$conn = getConnection();
$action = isset($_GET['action']) ? $_GET['action'] : 'list';
$message = '';

// معالجة إضافة مشترك جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customer'])) {
    
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);
    $meter_number = generateMeterNumber();
    $customer_number = generateCustomerNumber();
    
    // التحقق من البيانات
    if (empty($name)) {
        $message = 'اسم المشترك مطلوب';
        $message_type = 'error';
    } elseif (!empty($email) && !isValidEmail($email)) {
        $message = 'البريد الإلكتروني غير صالح';
        $message_type = 'error';
    } elseif (!isValidSaudiPhone($phone)) {
        $message = 'رقم الهاتف غير صالح';
        $message_type = 'error';
    } else {
        // إدخال المشترك في قاعدة البيانات
        $stmt = $conn->prepare("INSERT INTO customers (name, email, phone, address, meter_number, customer_number) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $name, $email, $phone, $address, $meter_number, $customer_number);
        
        if ($stmt->execute()) 
        {
            $customer_id = $stmt->insert_id;
            
            // إضافة عداد للمشترك
            $stmt2 = $conn->prepare("INSERT INTO meters (meter_number, customer_id, location) VALUES (?, ?, ?)");
            $location = $address;
            $stmt2->bind_param("sis", $meter_number, $customer_id, $location);
            $stmt2->execute();
            $stmt2->close();
            
            $message = 'تم إضافة المشترك بنجاح';
            $message_type = 'success';
            
            header('Location: customers.php?message=' . urlencode($message) . '&type=' . $message_type);
            exit();
        } else {
            $message = 'حدث خطأ أثناء إضافة المشترك: ' . $conn->error;
            $message_type = 'error';
        }
        $stmt->close();
    }
}

// معالجة حذف مشترك
if (isset($_GET['delete'])) {
    $customer_id = intval($_GET['delete']);
    
    // التحقق مما إذا كان لدى المشترك فواتير غير مسددة
    $stmt = $conn->prepare("SELECT COUNT(*) as count FROM bills WHERE customer_id = ? AND status = 'unpaid'");
    $stmt->bind_param("i", $customer_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    if ($row['count'] > 0) {
        $message = 'لا يمكن حذف المشترك لديه فواتير غير مسددة';
        $message_type = 'error';
    } else {
        // حذف المشترك
        $stmt = $conn->prepare("DELETE FROM customers WHERE id = ?");
        $stmt->bind_param("i", $customer_id);
        
        if ($stmt->execute()) {
            $message = 'تم حذف المشترك بنجاح';
            $message_type = 'success';
        } else {
            $message = 'حدث خطأ أثناء حذف المشترك';
            $message_type = 'error';
        }
        $stmt->close();
        
        header('Location: customers.php?message=' . urlencode($message) . '&type=' . $message_type);
        exit();
    }
}

// جلب قائمة المشتركين
$search = isset($_GET['search']) ? $_GET['search'] : '';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// بناء استعلام البحث
$sql = "SELECT c.*, 
               COUNT(b.id) as total_bills,
               SUM(CASE WHEN b.status = 'unpaid' THEN 1 ELSE 0 END) as unpaid_bills,
               m.relay_status as meter_status
        FROM customers c
        LEFT JOIN bills b ON c.id = b.customer_id
        LEFT JOIN meters m ON c.id = m.customer_id
        WHERE 1=1";

if (!empty($search)) {
    $sql .= " AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.meter_number LIKE ?)";
    $search_term = "%$search%";
}

$sql .= " GROUP BY c.id ORDER BY c.created_at DESC LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);

if (!empty($search)) {
    $stmt->bind_param("ssssii", $search_term, $search_term, $search_term, $search_term, $limit, $offset);
} else {
    $stmt->bind_param("ii", $limit, $offset);
}

$stmt->execute();
$result = $stmt->get_result();
$customers = $result->fetch_all(MYSQLI_ASSOC);

// حساب العدد الإجمالي للصفحات
$count_sql = "SELECT COUNT(*) as total FROM customers";
if (!empty($search)) {
    $count_sql .= " WHERE name LIKE ? OR email LIKE ? OR phone LIKE ? OR meter_number LIKE ?";
}

$count_stmt = $conn->prepare($count_sql);
if (!empty($search)) {
    $count_stmt->bind_param("ssss", $search_term, $search_term, $search_term, $search_term);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_customers = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_customers / $limit);

closeConnection($conn);

include 'includes/header.php'; 
?>

<!-- إضافة CSS للنموذج العائم -->
<style>
    /* Modal Overlay */
    .modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.7);
        display: none;
        justify-content: center;
        align-items: flex-start;
        padding-top: 50px;
        z-index: 9999;
        overflow-y: auto;
    }

    /* Modal Content */
    .modal-content {
        background-color: white;
        width: 90%;
        max-width: 800px;
        border-radius: 10px;
        box-shadow: 0 5px 30px rgba(0, 0, 0, 0.3);
        animation: modalFadeIn 0.3s ease;
        margin-bottom: 50px;
    }

    /* Modal Header */
    .modal-header {
        background-color: #2c3e50;
        color: white;
        padding: 20px;
        border-radius: 10px 10px 0 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .modal-header h2 {
        margin: 0;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .modal-close {
        background: none;
        border: none;
        color: white;
        font-size: 24px;
        cursor: pointer;
        padding: 5px;
        border-radius: 5px;
        transition: background-color 0.3s;
    }

    .modal-close:hover {
        background-color: rgba(255, 255, 255, 0.2);
    }

    /* Modal Body */
    .modal-body {
        padding: 30px;
    }

    /* Modal Footer */
    .modal-footer {
        padding: 20px;
        background-color: #f8f9fa;
        border-top: 1px solid #dee2e6;
        border-radius: 0 0 10px 10px;
        text-align: left;
    }

    /* Animation */
    @keyframes modalFadeIn {
        from {
            opacity: 0;
            transform: translateY(-50px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes modalFadeOut {
        from {
            opacity: 1;
            transform: translateY(0);
        }
        to {
            opacity: 0;
            transform: translateY(-50px);
        }
    }

    /* Responsive */
    @media (max-width: 768px) {
        .modal-content {
            width: 95%;
            margin: 20px auto;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .form-row {
            flex-direction: column;
        }
        
        .form-group {
            width: 100%;
            margin-bottom: 15px;
        }
    }

    /* Form Styles */
    .form-row {
        display: flex;
        gap: 20px;
        margin-bottom: 20px;
    }

    .form-group {
        flex: 1;
        margin-bottom: 15px;
    }

    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: bold;
        color: #333;
    }

    .form-control {
        width: 100%;
        padding: 12px;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-size: 16px;
        transition: border-color 0.3s;
    }

    .form-control:focus {
        outline: none;
        border-color: #3498db;
        box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
    }

    textarea.form-control {
        min-height: 100px;
        resize: vertical;
    }

    /* Button Styles */
    .btn {
        padding: 12px 24px;
        border: none;
        border-radius: 6px;
        font-size: 16px;
        cursor: pointer;
        transition: all 0.3s;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-success {
        background-color: #28a745;
        color: white;
    }

    .btn-success:hover {
        background-color: #218838;
        transform: translateY(-2px);
    }

    .btn-warning {
        background-color: #ffc107;
        color: #212529;
    }

    .btn-warning:hover {
        background-color: #e0a800;
        transform: translateY(-2px);
    }

    /* Form Actions */
    .form-actions {
        display: flex;
        gap: 15px;
        justify-content: flex-start;
    }

    /* Alert Message */
    .alert {
        padding: 15px;
        border-radius: 6px;
        margin-bottom: 20px;
    }

    .alert-danger {
        background-color: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }

    /* Required field indicator */
    .required::after {
        content: " *";
        color: #dc3545;
    }

    /* Loading overlay */
    .loading-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(255, 255, 255, 0.8);
        display: none;
        justify-content: center;
        align-items: center;
        z-index: 1000;
        border-radius: 10px;
    }
</style>

<div class="container">
    <h1><i class="fas fa-users"></i> إدارة المشتركين</h1>
    
    <!-- عرض رسائل الخطأ أو النجاح -->
    <?php if (isset($_GET['message'])): ?>
        <div class="alert alert-<?php echo $_GET['type'] == 'success' ? 'success' : 'danger'; ?>">
            <?php echo htmlspecialchars($_GET['message']); ?>
        </div>
    <?php endif; ?>
    
    <!-- شريط الإجراءات -->
    <div class="action-bar">
        <button class="btn btn-success" onclick="showModal()">
            <i class="fas fa-user-plus"></i> إضافة مشترك جديد
        </button>
        
        <form method="GET" class="search-form">
            <input type="text" name="search" placeholder="بحث عن مشترك..." value="<?php echo htmlspecialchars($search); ?>">
            <button type="submit" class="btn">
                <i class="fas fa-search"></i> بحث
            </button>
            <?php if (!empty($search)): ?>
            <a href="customers.php" class="btn btn-warning">
                <i class="fas fa-times"></i> إلغاء البحث
            </a>
            <?php endif; ?>
        </form>
    </div>
    
    <!-- النموذج العائم (Modal) -->
    <div id="addCustomerModal" class="modal-overlay" style="display: <?php echo isset($message_type) && $message_type == 'error' ? 'flex' : 'none'; ?>;">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-user-plus"></i> إضافة مشترك جديد</h2>
                <button class="modal-close" onclick="hideModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <div class="modal-body">
                <?php if (isset($message) && $message_type == 'error'): ?>
                    <div class="alert alert-danger"><?php echo $message; ?></div>
                <?php endif; ?>
                
                <form method="POST" action="customers.php" id="addCustomerForm" onsubmit="return validateForm()">
                    <input type="hidden" name="add_customer" value="1">
                    
                    <div class="form-group">
                        <label class="required">اسم المشترك</label>
                        <input type="text" name="name" class="form-control" 
                               value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>" 
                               required
                               autofocus>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>البريد الإلكتروني</label>
                            <input type="email" name="email" class="form-control" 
                                   value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label class="required">رقم الهاتف</label>
                            <input type="text" name="phone" class="form-control" 
                                   value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>" 
                                   required
                                   placeholder="00967XXXXXXXX">
                            <small style="color: #666; margin-top: 5px; display: block;">مثال: 00967XXXXXXXX</small>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>العنوان</label>
                        <textarea name="address" class="form-control" rows="3"><?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?></textarea>
                    </div>
                    
                    <!-- معلومات تلقائية -->
                    <div class="form-row" style="background-color: #f8f9fa; padding: 15px; border-radius: 6px; margin-top: 20px;">
                        <div class="form-group">
                            <label>رقم العداد (تلقائي)</label>
                            <input type="text" class="form-control" value="<?php echo isset($meter_number) ? $meter_number : 'سيتم إنشاؤه تلقائياً'; ?>" readonly style="background-color: #e9ecef;">
                        </div>
                        <div class="form-group">
                            <label>رقم العميل (تلقائي)</label>
                            <input type="text" class="form-control" value="<?php echo isset($customer_number) ? $customer_number : 'سيتم إنشاؤه تلقائياً'; ?>" readonly style="background-color: #e9ecef;">
                        </div>
                    </div>
                    
                    <div class="loading-overlay" id="formLoading">
                        <div style="text-align: center;">
                            <i class="fas fa-spinner fa-spin fa-2x"></i>
                            <p style="margin-top: 10px;">جاري حفظ البيانات...</p>
                        </div>
                    </div>
            </div>
            
            <div class="modal-footer">
                <div class="form-actions">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save"></i> حفظ المشترك
                    </button>
                    <button type="button" class="btn btn-warning" onclick="hideModal()">
                        <i class="fas fa-times"></i> إلغاء
                    </button>
                </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- جدول المشتركين -->
    <div class="section">
        <h2>قائمة المشتركين (<?php echo $total_customers; ?>)</h2>
        
        <?php if (empty($customers)): ?>
        <div class="empty-state">
            <i class="fas fa-users-slash fa-3x"></i>
            <h3>لا يوجد مشتركون</h3>
            <p>لم يتم إضافة أي مشتركين بعد</p>
            <button class="btn btn-success" onclick="showModal()">
                <i class="fas fa-user-plus"></i> إضافة أول مشترك
            </button>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>اسم المشترك</th>
                        <th>رقم الهاتف</th>
                        <th>البريد الإلكتروني</th>
                        <th>رقم العداد</th>
                        <th>حالة العداد</th>
                        <th>الفواتير</th>
                        <th>تاريخ الإضافة</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $index => $customer): ?>
                    <tr>
                        <td><?php echo $offset + $index + 1; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($customer['name']); ?></strong>
                            <br>
                            <small class="text-muted">رقم العميل: <?php echo $customer['customer_number']; ?></small>
                        </td>
                        <td><?php echo htmlspecialchars($customer['phone']); ?></td>
                        <td><?php echo htmlspecialchars($customer['email']); ?></td>
                        <td>
                            <span class="badge badge-info"><?php echo $customer['meter_number']; ?></span>
                        </td>
                        <td>
                            <?php if ($customer['meter_status'] == 'ON'): ?>
                            <span class="status-badge status-active">
                                <i class="fas fa-power-on"></i> تشغيل
                            </span>
                            <?php else: ?>
                            <span class="status-badge status-inactive">
                                <i class="fas fa-power-off"></i> إيقاف
                            </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge <?php echo $customer['unpaid_bills'] > 0 ? 'badge-danger' : 'badge-success'; ?>">
                                <?php echo $customer['total_bills']; ?> فاتورة
                                <?php if ($customer['unpaid_bills'] > 0): ?>
                                <br><small><?php echo $customer['unpaid_bills']; ?> غير مسددة</small>
                                <?php endif; ?>
                            </span>
                        </td>
                        <td><?php echo arabicDate($customer['created_at']); ?></td>
                        <td>
                            
                            <div class="action-buttons">
                                <a 
                                    href="customer_details.php?id=<?php echo $customer['id']; ?>" 
                                    class="btn btn-sm btn-info" 
                                    title="عرض التفاصيل"
                                    onclick="showcustomer(event)">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <a href="bills.php?customer=<?php echo $customer['id']; ?>" class="btn btn-sm btn-warning" title="الفواتير">
                                    <i class="fas fa-file-invoice"></i>
                                </a>
                                <a href="readings.php?meter=<?php echo $customer['meter_number']; ?>" class="btn btn-sm btn-primary" title="القراءات">
                                    <i class="fas fa-chart-line"></i>
                                </a>
                                <?php if ($_SESSION['role'] == 'admin'): ?>
                                <a href="?delete=<?php echo $customer['id']; ?>" 
                                   class="btn btn-sm btn-danger delete-btn" 
                                   title="حذف"
                                   onclick="return confirm('هل أنت متأكد من حذف المشترك؟')">
                                    <i class="fas fa-trash"></i>
                                </a>
                                <script>
                                // تأكيد الحذف
                               function showcustomer(e)
                               {
                                    event.preventDefault();
                                    alert('هذه الخدمة قيد التطوير');
                               }
                            </script>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- ترقيم الصفحات -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
            <a href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>" class="page-link">
                <i class="fas fa-chevron-right"></i> السابق
            </a>
            <?php endif; ?>
            
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
            <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>" 
               class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                <?php echo $i; ?>
            </a>
            <?php endfor; ?>
            
            <?php if ($page < $total_pages): ?>
            <a href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>" class="page-link">
                التالي <i class="fas fa-chevron-left"></i>
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
    // عرض النموذج العائم
    function showModal() {
        const modal = document.getElementById('addCustomerModal');
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden'; // منع التمرير في الخلفية
        modal.querySelector('input[name="name"]').focus();
        
        // إضافة تأثير دخول
        modal.style.animation = 'modalFadeIn 0.3s ease';
    }

    // إخفاء النموذج العائم
    function hideModal() {
        const modal = document.getElementById('addCustomerModal');
        modal.style.animation = 'modalFadeOut 0.3s ease';
        
        setTimeout(() => {
            modal.style.display = 'none';
            document.body.style.overflow = 'auto'; // إعادة تمكين التمرير
        }, 300);
    }

    // إغلاق النموذج بالضغط على Esc
    document.addEventListener('keydown', function(event) {
        const modal = document.getElementById('addCustomerModal');
        if (event.key === 'Escape' && modal.style.display === 'flex') {
            hideModal();
        }
    });

    // إغلاق النموذج بالضغط خارج المحتوى
    document.getElementById('addCustomerModal').addEventListener('click', function(event) {
        if (event.target === this) {
            hideModal();
        }
    });

    // التحقق من صحة النموذج
    function validateForm() {
        const name = document.querySelector('input[name="name"]').value.trim();
        const phone = document.querySelector('input[name="phone"]').value.trim();
        const email = document.querySelector('input[name="email"]').value.trim();
        
        // التحقق من الاسم
        if (name === '') {
            alert('يرجى إدخال اسم المشترك');
            document.querySelector('input[name="name"]').focus();
            return false;
        }
        
        // التحقق من رقم الهاتف
        if (phone === '') {
            alert('يرجى إدخال رقم الهاتف');
            document.querySelector('input[name="phone"]').focus();
            return false;
        }
        
        // التحقق من صحة رقم الهاتف السعودي
        const phoneRegex = /^00967\d{9}$/;
        if (!phoneRegex.test(phone)) {
            alert('رقم الهاتف غير صحيح. يجب أن يبدأ بـ 00967 ويحتوي على 14 رقم');
            document.querySelector('input[name="phone"]').focus();
            return false;
        }
        
        // التحقق من البريد الإلكتروني (إذا تم إدخاله)
        if (email !== '') {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (!emailRegex.test(email)) {
                alert('البريد الإلكتروني غير صحيح');
                document.querySelector('input[name="email"]').focus();
                return false;
            }
        }
        
        // عرض شاشة التحميل
        document.getElementById('formLoading').style.display = 'flex';
        
        return true;
    }

    // التحقق من صحة رقم الهاتف أثناء الكتابة
    document.addEventListener('DOMContentLoaded', function() {
        const phoneInput = document.querySelector('input[name="phone"]');
        if (phoneInput) {
            phoneInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                if (value.length > 0 && !value.startsWith('00967')) {
                    value = '00967' + value;
                }
                if (value.length > 14) {
                    value = value.substring(0, 14);
                }
                e.target.value = value;
                
                // تغيير لون الحدود حسب الصحة
                const isValid = /^00967\d{9}$/.test(value) || value === '';
                e.target.style.borderColor = isValid ? '#28a745' : '#dc3545';
            });
            
            // التحقق عند فقدان التركيز
            phoneInput.addEventListener('blur', function(e) {
                const value = e.target.value;
                if (value !== '' && !/^00967\d{9}$/.test(value)) {
                    e.target.style.borderColor = '#dc3545';
                    alert('رقم الهاتف غير صحيح. يجب أن يبدأ بـ 00967 ويحتوي على 14 رقم');
                }
            });
        }
        
        // إذا كان هناك خطأ، عرض النموذج تلقائياً
        <?php if (isset($message_type) && $message_type == 'error'): ?>
            showModal();
        <?php endif; ?>
    });

    // دالة لتنظيف النموذج
    function resetForm() {
        document.getElementById('addCustomerForm').reset();
        document.getElementById('formLoading').style.display = 'none';
    }
</script>

<?php include 'includes/footer.php'; ?>