<?php
session_start();
include 'config/database.php';
include 'includes/functions.php';

// التحقق من تسجيل الدخول
requireLogin();

$conn = getConnection();

// الحصول على البارامترات
$customer_id = isset($_GET['customer']) ? intval($_GET['customer']) : 0;
$status = isset($_GET['status']) ? $_GET['status'] : '';
$month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');

// جلب قائمة المشتركين للفلتر
$customers_result = $conn->query("SELECT id, name FROM customers ORDER BY name");
$customers = $customers_result->fetch_all(MYSQLI_ASSOC);

// جلب الفواتير
$sql = "SELECT b.*, c.name as customer_name, c.meter_number 
        FROM bills b
        LEFT JOIN customers c ON b.customer_id = c.id
        WHERE DATE_FORMAT(b.bill_date, '%Y-%m') = ?";
        
$params = [$month];
$types = "s";

if ($customer_id > 0) {
    $sql .= " AND b.customer_id = ?";
    $params[] = $customer_id;
    $types .= "i";
}

if ($status && in_array($status, ['paid', 'unpaid', 'pending'])) {
    $sql .= " AND b.status = ?";
    $params[] = $status;
    $types .= "s";
}

$sql .= " ORDER BY b.bill_date DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$bills = $result->fetch_all(MYSQLI_ASSOC);

// حساب الإحصائيات
$stats = [
    'total_bills' => count($bills),
    'total_amount' => 0,
    'paid_amount' => 0,
    'unpaid_amount' => 0,
    'pending_amount' => 0
];

foreach ($bills as $bill) {
    $stats['total_amount'] += $bill['amount'];
    
    switch ($bill['status']) {
        case 'paid':
            $stats['paid_amount'] += $bill['amount'];
            break;
        case 'unpaid':
            $stats['unpaid_amount'] += $bill['amount'];
            break;
        case 'pending':
            $stats['pending_amount'] += $bill['amount'];
            break;
    }
}

// معالجة تسديد الفاتورة
if (isset($_POST['pay_bill'])) {
    $bill_id = intval($_POST['bill_id']);
    $payment_method = trim($_POST['payment_method']);
    $payment_date = date('Y-m-d');
    
    $stmt = $conn->prepare("UPDATE bills SET status = 'paid', payment_method = ?, payment_date = ?, updated_at = NOW() WHERE id = ?");
    $stmt->bind_param("ssi", $payment_method, $payment_date, $bill_id);
    
    if ($stmt->execute()) {
        setMessage('تم تسديد الفاتورة بنجاح', 'success');
        header('Location: bills.php');
        exit();
    } else {
        setMessage('حدث خطأ أثناء تسديد الفاتورة', 'error');
    }
    $stmt->close();
}

// معالجة إنشاء فاتورة جديدة
if (isset($_POST['create_bill']) && $_SESSION['role'] == 'admin') {
    $customer_id = intval($_POST['customer_id']);
    $bill_date = $_POST['bill_date'];
    $consumption = floatval($_POST['consumption']);
    
    if (createBill($conn, $customer_id, $bill_date, $consumption)) {
        setMessage('تم إنشاء الفاتورة بنجاح', 'success');
        header('Location: bills.php');
        exit();
    } else {
        setMessage('حدث خطأ أثناء إنشاء الفاتورة', 'error');
    }
}

closeConnection($conn);
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <h1><i class="fas fa-file-invoice"></i> إدارة الفواتير</h1>
    
    <!-- فلاتر البحث -->
    <div class="filters-section">
        <form method="GET" class="filter-form">
            <div class="filter-row">
                <div class="filter-group">
                    <label>الشهر</label>
                    <input type="month" name="month" value="<?php echo $month; ?>" class="form-control">
                </div>
                
                <div class="filter-group">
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
                    <label>الحالة</label>
                    <select name="status" class="form-control">
                        <option value="">جميع الحالات</option>
                        <option value="paid" <?php echo $status == 'paid' ? 'selected' : ''; ?>>مسددة</option>
                        <option value="unpaid" <?php echo $status == 'unpaid' ? 'selected' : ''; ?>>غير مسددة</option>
                        <option value="pending" <?php echo $status == 'pending' ? 'selected' : ''; ?>>قيد المعالجة</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> تطبيق الفلاتر
                    </button>
                    
                    <a href="bills.php" class="btn btn-warning">
                        <i class="fas fa-redo"></i> إعادة تعيين
                    </a>
                    
                    <?php if ($_SESSION['role'] == 'admin'): ?>
                    <button type="button" class="btn btn-success" onclick="showCreateBillForm()">
                        <i class="fas fa-plus"></i> فاتورة جديدة
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
    
    <!-- إحصائيات الفواتير -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #3498db;">
                <i class="fas fa-file-invoice"></i>
            </div>
            <div class="stat-info">
                <h3>إجمالي الفواتير</h3>
                <p class="stat-number"><?php echo $stats['total_bills']; ?></p>
                <p class="stat-sub"><?php echo number_format($stats['total_amount'], 2); ?> ر.ي</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #2ecc71;">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-info">
                <h3>مسددة</h3>
                <p class="stat-number"><?php echo number_format($stats['paid_amount'], 2); ?> ر.ي</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #e74c3c;">
                <i class="fas fa-times-circle"></i>
            </div>
            <div class="stat-info">
                <h3>غير مسددة</h3>
                <p class="stat-number"><?php echo number_format($stats['unpaid_amount'], 2); ?> ر.ي</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #f39c12;">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-info">
                <h3>قيد المعالجة</h3>
                <p class="stat-number"><?php echo number_format($stats['pending_amount'], 2); ?> ر.ي</p>
            </div>
        </div>
    </div>
    
    <!-- نموذج إنشاء فاتورة جديدة (مخفى) -->
    <?php if ($_SESSION['role'] == 'admin'): ?>
    <div id="create-bill-form" style="display: none;" class="form-container">
        <h2><i class="fas fa-plus"></i> إنشاء فاتورة جديدة</h2>
        <form method="POST">
            <div class="form-row">
                <div class="form-group">
                    <label>المشترك *</label>
                    <select name="customer_id" class="form-control" required>
                        <option value="">اختر المشترك</option>
                        <?php foreach ($customers as $customer): ?>
                        <option value="<?php echo $customer['id']; ?>"><?php echo htmlspecialchars($customer['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>تاريخ الفاتورة *</label>
                    <input type="date" name="bill_date" value="<?php echo date('Y-m-d'); ?>" class="form-control" required>
                </div>
            </div>
            
            <div class="form-group">
                <label>الاستهلاك (ك.و.س) *</label>
                <input type="number" name="consumption" step="0.01" min="0" class="form-control" required>
                <small>أدخل قيمة الاستهلاك بالكيلوواط/ساعة</small>
            </div>
            
            <div class="form-actions">
                <button type="submit" name="create_bill" class="btn btn-success">
                    <i class="fas fa-save"></i> إنشاء الفاتورة
                </button>
                <button type="button" class="btn btn-warning" onclick="hideCreateBillForm()">
                    <i class="fas fa-times"></i> إلغاء
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>
    
    <!-- جدول الفواتير -->
    <div class="section">
        <div class="section-header">
            <h2><i class="fas fa-list"></i> قائمة الفواتير</h2>
            <div class="section-actions">
                <button onclick="exportBills()" class="btn btn-success">
                    <i class="fas fa-file-excel"></i> تصدير إلى Excel
                </button>
                <button onclick="printBills()" class="btn btn-primary">
                    <i class="fas fa-print"></i> طباعة
                </button>
            </div>
        </div>
        
        <?php if (empty($bills)): ?>
        <div class="empty-state">
            <i class="fas fa-file-invoice-dollar fa-3x"></i>
            <h3>لا توجد فواتير</h3>
            <p>لم يتم العثور على فواتير للفترة المحددة</p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>رقم الفاتورة</th>
                        <th>المشترك</th>
                        <th>رقم العداد</th>
                        <th>التاريخ</th>
                        <th>القراءة</th>
                        <th>الاستهلاك</th>
                        <th>المبلغ</th>
                        <th>الحالة</th>
                        <th>تاريخ الإنشاء</th>
                        <th>الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bills as $index => $bill): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td>
                            <strong>INV-<?php echo str_pad($bill['id'], 6, '0', STR_PAD_LEFT); ?></strong>
                        </td>
                        <td><?php echo htmlspecialchars($bill['customer_name']); ?></td>
                        <td><?php echo $bill['meter_number']; ?></td>
                        <td><?php echo arabicDate($bill['bill_date']); ?></td>
                        <td><?php echo number_format($bill['reading'], 2); ?></td>
                        <td><?php echo number_format($bill['consumption'], 2); ?> ك.و.س</td>
                        <td>
                            <strong class="text-primary"><?php echo number_format($bill['amount'], 2); ?> ر.ي</strong>
                        </td>
                        <td>
                            <?php if ($bill['status'] == 'paid'): ?>
                            <span class="status-badge status-active">
                                <i class="fas fa-check"></i> مسددة
                            </span>
                            <?php elseif ($bill['status'] == 'unpaid'): ?>
                            <span class="status-badge status-inactive">
                                <i class="fas fa-times"></i> غير مسددة
                            </span>
                            <?php else: ?>
                            <span class="status-badge status-pending">
                                <i class="fas fa-clock"></i> قيد المعالجة
                            </span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo arabicDate($bill['created_at']); ?></td>
                        <td>
                            <div class="action-buttons">
                                <a 
                                href="bill_details.php?id=<?php 
                                echo $bill['id']; ?>" 
                                class="btn btn-sm btn-info" 
                                title="عرض التفاصيل"
                                onclick="showdbill(event)">
                                    <i class="fas fa-eye"></i>
                                </a>
                                
                                <?php if ($bill['status'] == 'unpaid'): ?>
                                <button type="button" class="btn btn-sm btn-success" 
                                        onclick="showPaymentForm(<?php echo $bill['id']; ?>, '<?php echo number_format($bill['amount'], 2); ?>')"
                                        title="تسديد الفاتورة">
                                    <i class="fas fa-money-bill"></i>
                                </button>
                                <?php endif; ?>
                                
                                <?php if ($_SESSION['role'] == 'admin'): ?>
                                <a href="print_bill.php?id=<?php echo $bill['id']; ?>" target="_blank" class="btn btn-sm btn-primary" title="طباعة">
                                    <i class="fas fa-print"></i>
                                </a>
                                
                                <a href="?delete_bill=<?php echo $bill['id']; ?>" 
                                   class="btn btn-sm btn-danger delete-btn" 
                                   title="حذف"
                                   onclick="return confirm('هل أنت متأكد من حذف الفاتورة؟')">
                                    <i class="fas fa-trash"></i>
                                </a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- ملخص المبالغ -->
        <div class="summary-section">
            <div class="summary-card">
                <h3>ملخص المبالغ</h3>
                <div class="summary-row">
                    <span>إجمالي الفواتير:</span>
                    <strong><?php echo number_format($stats['total_amount'], 2); ?> ر.ي</strong>
                </div>
                <div class="summary-row">
                    <span>المسدد:</span>
                    <strong class="text-success"><?php echo number_format($stats['paid_amount'], 2); ?> ر.ي</strong>
                </div>
                <div class="summary-row">
                    <span>غير المسدد:</span>
                    <strong class="text-danger"><?php echo number_format($stats['unpaid_amount'], 2); ?> ر.ي</strong>
                </div>
                <div class="summary-row">
                    <span>قيد المعالجة:</span>
                    <strong class="text-warning"><?php echo number_format($stats['pending_amount'], 2); ?> ر.ي</strong>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- نموذج تسديد الفاتورة (مشروط) -->
<div id="payment-modal" style="display: none;" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-money-bill"></i> تسديد الفاتورة</h3>
            <button type="button" class="close-modal" onclick="closePaymentModal()">&times;</button>
        </div>
        <form id="payment-form" method="POST">
            <div class="modal-body">
                <input type="hidden" name="bill_id" id="payment-bill-id">
                
                <div class="payment-info">
                    <p><strong>المبلغ المستحق:</strong> <span id="payment-amount"></span> ر.ي</p>
                </div>
                
                <div class="form-group">
                    <label>طريقة الدفع *</label>
                    <select name="payment_method" class="form-control" required>
                        <option value="">اختر طريقة الدفع</option>
                        <option value="cash">نقدي</option>
                        <option value="bank_transfer">تحويل بنكي</option>
                        <option value="credit_card">بطاقة ائتمان</option>
                        <option value="mada">مدى</option>
                        <option value="sadad">سداد</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>ملاحظات</label>
                    <textarea name="payment_notes" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="pay_bill" class="btn btn-success">
                    <i class="fas fa-check"></i> تأكيد التسديد
                </button>
                <button type="button" class="btn btn-warning" onclick="closePaymentModal()">
                    <i class="fas fa-times"></i> إلغاء
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function showdbill(e)
    {
        e.preventDefault();
        alert('هذه الخدمة قيد التطوير');
    }
// إظهار نموذج إنشاء فاتورة
function showCreateBillForm() {
    document.getElementById('create-bill-form').style.display = 'block';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function hideCreateBillForm() {
    document.getElementById('create-bill-form').style.display = 'none';
}

// إظهار نموذج تسديد الفاتورة
function showPaymentForm(billId, amount) {
    document.getElementById('payment-bill-id').value = billId;
    document.getElementById('payment-amount').textContent = amount;
    document.getElementById('payment-modal').style.display = 'flex';
}

function closePaymentModal() {
    document.getElementById('payment-modal').style.display = 'none';
}

// تصدير الفواتير إلى Excel
function exportBills() {
    const month = document.querySelector('input[name="month"]').value;
    const customerId = document.querySelector('select[name="customer"]').value;
    const status = document.querySelector('select[name="status"]').value;
    
    alert('هذه الخدمة قيد التطوير');
    // window.location.href = `api/export_bills.php?month=${month}&customer=${customerId}&status=${status}`;
}

// طباعة الفواتير
function printBills() {
    window.print();
}

// إغلاق المودال عند النقر خارج المحتوى
window.onclick = function(event) {
    const modal = document.getElementById('payment-modal');
    if (event.target == modal) {
        closePaymentModal();
    }
}
</script>

<style>
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.5);
    z-index: 1000;
    justify-content: center;
    align-items: center;
}

.modal-content {
    background: white;
    padding: 20px;
    border-radius: 10px;
    width: 500px;
    max-width: 90%;
    max-height: 90%;
    overflow-y: auto;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 1px solid #ddd;
}

.close-modal {
    background: none;
    border: none;
    font-size: 24px;
    cursor: pointer;
    color: #999;
}

.close-modal:hover {
    color: #333;
}

.modal-body {
    margin-bottom: 20px;
}

.modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    padding-top: 20px;
    border-top: 1px solid #ddd;
}

.payment-info {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 5px;
    margin-bottom: 20px;
}

.payment-info p {
    margin: 0;
    font-size: 16px;
}

.summary-section {
    margin-top: 30px;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 10px;
}

.summary-card {
    max-width: 400px;
    margin: 0 auto;
}

.summary-row {
    display: flex;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid #ddd;
}

.summary-row:last-child {
    border-bottom: none;
}

.status-pending {
    background-color: #f39c12;
    color: white;
}

@media print {
    .filters-section, .section-actions, .action-buttons {
        display: none !important;
    }
}
</style>

<?php include 'includes/footer.php'; ?>