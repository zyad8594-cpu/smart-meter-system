<?php
session_start();
include 'config/database.php';
include 'includes/functions.php';

// التحقق من تسجيل الدخول
requireLogin();

$conn = getConnection();

// الحصول على قائمة العدادات
try{
    $sql = "SELECT m.*, c.name as customer_name, c.phone, c.address 
            FROM meters m
            LEFT JOIN customers c ON m.customer_id = c.id
            ORDER BY c.name";
    $result = $conn->query($sql);
    $meters = $result->fetch_all(MYSQLI_ASSOC);
}
catch(\Throwable $th)
{
    $meters = [];
}

// معالجة التحكم في الريلاي
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['control_relay'])) {
    $meter_id = intval($_POST['meter_id']);
    $action = $_POST['action'];
    
    // التحقق من الصلاحيات
    if ($_SESSION['role'] != 'admin') {
        setMessage('ليس لديك صلاحية للتحكم في العدادات', 'error');
    } else {
        // تحديث حالة الريلاي في قاعدة البيانات
        $stmt = $conn->prepare("UPDATE meters SET relay_status = ? WHERE id = ?");
        $stmt->bind_param("si", $action, $meter_id);
        
        if ($stmt->execute()) {
            // تسجيل السجل
            $log_stmt = $conn->prepare("INSERT INTO control_logs (meter_id, action, user_id) VALUES (?, ?, ?)");
            $log_stmt->bind_param("isi", $meter_id, $action, $_SESSION['user_id']);
            $log_stmt->execute();
            $log_stmt->close();
            
            setMessage('تم ' . ($action == 'ON' ? 'تشغيل' : 'إيقاف') . ' العداد بنجاح', 'success');
        } else {
            setMessage('حدث خطأ أثناء التحكم في العداد', 'error');
        }
        $stmt->close();
    }
    
    header('Location: control.php');
    exit();
}

// جلب سجل التحكم
try {
    $logs_sql = "SELECT cl.*, m.meter_number, c.name as customer_name, u.full_name as user_name
                FROM control_logs cl
                LEFT JOIN meters m ON cl.meter_id = m.id
                LEFT JOIN customers c ON m.customer_id = c.id
                LEFT JOIN users u ON cl.user_id = u.id
                ORDER BY cl.created_at DESC LIMIT 50";
    $logs_result = $conn->query($logs_sql);
    $logs = $logs_result->fetch_all(MYSQLI_ASSOC);
} catch (\Throwable $th) {
    $logs = [];
}

closeConnection($conn);
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <h1><i class="fas fa-power-off"></i> التحكم في العدادات</h1>
    
    <!-- تحذير للمستخدمين غير المديرين -->
    <?php if ($_SESSION['role'] != 'admin'): ?>
    <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        <strong>ملاحظة:</strong> أنت الآن في وضع العرض فقط. فقط المديرون يمكنهم التحكم في العدادات.
    </div>
    <?php endif; ?>
    
    <!-- قائمة العدادات -->
    <div class="section">
        <h2><i class="fas fa-bolt"></i> قائمة العدادات</h2>
        
        <?php if (empty($meters)): ?>
        <div class="empty-state">
            <i class="fas fa-plug fa-3x"></i>
            <h3>لا توجد عدادات</h3>
            <p>لم يتم إضافة أي عدادات بعد</p>
        </div>
        <?php else: ?>
        <div class="meters-grid">
            <?php foreach ($meters as $meter): ?>
            <div class="meter-card">
                <div class="meter-header">
                    <div class="meter-icon">
                        <i class="fas fa-bolt"></i>
                    </div>
                    <div class="meter-info">
                        <h3><?php echo htmlspecialchars($meter['customer_name']); ?></h3>
                        <p class="meter-number"><?php echo $meter['meter_number']; ?></p>
                    </div>
                    <div class="meter-status">
                        <?php if ($meter['relay_status'] == 'ON'): ?>
                        <span class="status-badge status-active">
                            <i class="fas fa-power-on"></i> تشغيل
                        </span>
                        <?php else: ?>
                        <span class="status-badge status-inactive">
                            <i class="fas fa-power-off"></i> إيقاف
                        </span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="meter-details">
                    <p><i class="fas fa-phone"></i> <?php echo $meter['phone']; ?></p>
                    <p><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($meter['address']); ?></p>
                </div>
                
                <?php if ($_SESSION['role'] == 'admin'): ?>
                <div class="meter-controls">
                    <form method="POST" class="control-form">
                        <input type="hidden" name="meter_id" value="<?php echo $meter['id']; ?>">
                        
                        <?php if ($meter['relay_status'] == 'ON'): ?>
                            <input type="hidden" name="action" value="OFF">
                        <button type="submit" name="control_relay" value="OFF" 
                                class="btn btn-danger btn-block"
                                onclick="return confirm('هل أنت متأكد من إيقاف العداد؟')">
                            <i class="fas fa-power-off"></i> إيقاف العداد
                        </button>
                        <?php else: ?>
                            <input type="hidden" name="action" value="ON">
                        <button type="submit" name="control_relay" value="ON" 
                                class="btn btn-success btn-block"
                                onclick="return confirm('هل أنت متأكد من تشغيل العداد؟')">
                            <i class="fas fa-power-on"></i> تشغيل العداد
                        </button>
                        <?php endif; ?>
                    </form>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- سجل التحكم -->
    <div class="section">
        <h2><i class="fas fa-history"></i> سجل التحكم</h2>
        
        <?php if (empty($logs)): ?>
        <div class="empty-state">
            <i class="fas fa-history fa-3x"></i>
            <h3>لا توجد سجلات تحكم</h3>
            <p>لم يتم تنفيذ أي عمليات تحكم بعد</p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>رقم العداد</th>
                        <th>المشترك</th>
                        <th>الإجراء</th>
                        <th>المستخدم</th>
                        <th>التاريخ والوقت</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $index => $log): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td><?php echo $log['meter_number']; ?></td>
                        <td><?php echo htmlspecialchars($log['customer_name']); ?></td>
                        <td>
                            <?php if ($log['action'] == 'ON'): ?>
                            <span class="status-badge status-active">
                                <i class="fas fa-power-on"></i> تشغيل
                            </span>
                            <?php else: ?>
                            <span class="status-badge status-inactive">
                                <i class="fas fa-power-off"></i> إيقاف
                            </span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($log['user_name']); ?></td>
                        <td><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<style>
.meters-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.meter-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    box-shadow: 0 3px 10px rgba(0,0,0,0.1);
    transition: transform 0.3s;
}

.meter-card:hover {
    transform: translateY(-5px);
}

.meter-header {
    display: flex;
    align-items: center;
    gap: 15px;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #eee;
}

.meter-icon {
    width: 50px;
    height: 50px;
    background: linear-gradient(135deg, #3498db, #2980b9);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
}

.meter-info h3 {
    margin: 0 0 5px 0;
    font-size: 16px;
}

.meter-number {
    margin: 0;
    color: #666;
    font-size: 14px;
}

.meter-status {
    margin-left: auto;
}

.meter-details {
    margin-bottom: 15px;
}

.meter-details p {
    margin: 5px 0;
    font-size: 14px;
    color: #666;
}

.meter-details i {
    width: 20px;
    color: #3498db;
}

.control-form {
    margin: 0;
}

.btn-block {
    width: 100%;
}
</style>

<script>
// تحديث حالة العدادات تلقائياً
function updateMeterStatuses() {
    fetch('api/get_meter_statuses.php')
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                data.data.forEach(meter => {
                    const statusElement = document.querySelector(`[data-meter-id="${meter.id}"] .meter-status`);
                    if (statusElement) {
                        if (meter.relay_status === 'ON') {
                            statusElement.innerHTML = '<span class="status-badge status-active"><i class="fas fa-power-on"></i> تشغيل</span>';
                        } else {
                            statusElement.innerHTML = '<span class="status-badge status-inactive"><i class="fas fa-power-off"></i> إيقاف</span>';
                        }
                    }
                });
            }
        })
        .catch(error => console.error('Error updating meter statuses:', error));
}

// تحديث كل 30 ثانية
setInterval(updateMeterStatuses, 30000);

// تحديث أولي
document.addEventListener('DOMContentLoaded', updateMeterStatuses);
</script>

<?php include 'includes/footer.php'; ?>