<?php
session_start();
include 'config/database.php';
include 'includes/functions.php';

// التحقق من تسجيل الدخول
requireLogin();

$conn = getConnection();

// الحصول على البارامترات
$meter_id = isset($_GET['meter']) ? intval($_GET['meter']) : 0;
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

// جلب قائمة العدادات للفلتر
$meters_result = $conn->query("SELECT m.id, m.meter_number, c.name as customer_name FROM meters m LEFT JOIN customers c ON m.customer_id = c.id ORDER BY c.name");
$meters = $meters_result->fetch_all(MYSQLI_ASSOC);

// جلب القراءات
$sql = "SELECT mr.*, m.meter_number, c.name as customer_name 
        FROM meter_readings mr
        LEFT JOIN meters m ON mr.meter_id = m.id
        LEFT JOIN customers c ON m.customer_id = c.id
        WHERE DATE(mr.reading_date) BETWEEN ? AND ?";
        
$params = [$start_date, $end_date];
$types = "ss";

if ($meter_id > 0) {
    $sql .= " AND mr.meter_id = ?";
    $params[] = $meter_id;
    $types .= "i";
}

$sql .= " ORDER BY mr.reading_date DESC LIMIT 500";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();
$readings = $result->fetch_all(MYSQLI_ASSOC);

// حساب الإحصائيات
$stats = [
    'total_energy' => 0,
    'avg_power' => 0,
    'max_power' => 0,
    'min_power' => PHP_INT_MAX,
    'total_readings' => count($readings)
];

foreach ($readings as $reading) {
    $stats['total_energy'] += $reading['energy'];
    $stats['avg_power'] += $reading['power'];
    
    if ($reading['power'] > $stats['max_power']) {
        $stats['max_power'] = $reading['power'];
    }
    
    if ($reading['power'] < $stats['min_power']) {
        $stats['min_power'] = $reading['power'];
    }
}

if ($stats['total_readings'] > 0) {
    $stats['avg_power'] = round($stats['avg_power'] / $stats['total_readings'], 2);
    $stats['total_energy'] = round($stats['total_energy'], 3);
} else {
    $stats['min_power'] = 0;
}

closeConnection($conn);
?>

<?php include 'includes/header.php'; ?>

<div class="container">
    <h1><i class="fas fa-chart-line"></i> قراءات الاستهلاك</h1>
    
    <!-- فلاتر البحث -->
    <div class="filters-section">
        <form method="GET" class="filter-form">
            <div class="filter-row">
                <div class="filter-group">
                    <label>من تاريخ</label>
                    <input type="date" name="start_date" value="<?php echo $start_date; ?>" class="form-control">
                </div>
                
                <div class="filter-group">
                    <label>إلى تاريخ</label>
                    <input type="date" name="end_date" value="<?php echo $end_date; ?>" class="form-control">
                </div>
                
                <div class="filter-group">
                    <label>العداد</label>
                    <select name="meter" class="form-control">
                        <option value="0">جميع العدادات</option>
                        <?php foreach ($meters as $meter): ?>
                        <option value="<?php echo $meter['id']; ?>" <?php echo $meter_id == $meter['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($meter['meter_number'] . ' - ' . $meter['customer_name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> تطبيق الفلاتر
                    </button>
                    
                    <a href="readings.php" class="btn btn-warning">
                        <i class="fas fa-redo"></i> إعادة تعيين
                    </a>
                </div>
            </div>
        </form>
    </div>
    
    <!-- إحصائيات سريعة -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #3498db;">
                <i class="fas fa-bolt"></i>
            </div>
            <div class="stat-info">
                <h3>إجمالي الاستهلاك</h3>
                <p class="stat-number"><?php echo $stats['total_energy']; ?> ك.و.س</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #2ecc71;">
                <i class="fas fa-chart-bar"></i>
            </div>
            <div class="stat-info">
                <h3>متوسط القدرة</h3>
                <p class="stat-number"><?php echo $stats['avg_power']; ?> واط</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #e74c3c;">
                <i class="fas fa-arrow-up"></i>
            </div>
            <div class="stat-info">
                <h3>أعلى قدرة</h3>
                <p class="stat-number"><?php echo $stats['max_power']; ?> واط</p>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background-color: #f39c12;">
                <i class="fas fa-list-alt"></i>
            </div>
            <div class="stat-info">
                <h3>عدد القراءات</h3>
                <p class="stat-number"><?php echo $stats['total_readings']; ?></p>
            </div>
        </div>
    </div>
    
    <!-- مخطط الاستهلاك -->
    <div class="section">
        <h2><i class="fas fa-chart-area"></i> مخطط الاستهلاك</h2>
        <div class="chart-container">
            <canvas id="consumptionChart"></canvas>
        </div>
    </div>
    
    <!-- جدول القراءات -->
    <div class="section">
        <div class="section-header">
            <h2><i class="fas fa-table"></i> القراءات التفصيلية</h2>
            <div class="section-actions">
                <button onclick="exportReadings()" class="btn btn-success">
                    <i class="fas fa-file-excel"></i> تصدير إلى Excel
                </button>
            </div>
        </div>
        
        <?php if (empty($readings)): ?>
        <div class="empty-state">
            <i class="fas fa-chart-bar fa-3x"></i>
            <h3>لا توجد قراءات</h3>
            <p>لم يتم العثور على قراءات للفترة المحددة</p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>رقم العداد</th>
                        <th>المشترك</th>
                        <th>الجهد (V)</th>
                        <th>التيار (A)</th>
                        <th>القدرة (W)</th>
                        <th>الطاقة (kWh)</th>
                        <th>التاريخ والوقت</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($readings as $index => $reading): ?>
                    <tr>
                        <td><?php echo $index + 1; ?></td>
                        <td>
                            <span class="badge badge-info"><?php echo $reading['meter_number']; ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($reading['customer_name']); ?></td>
                        <td><?php echo number_format($reading['voltage'], 2); ?></td>
                        <td><?php echo number_format($reading['current'], 3); ?></td>
                        <td>
                            <span class="power-badge <?php echo $reading['power'] > 1000 ? 'badge-danger' : ($reading['power'] > 500 ? 'badge-warning' : 'badge-success'); ?>">
                                <?php echo number_format($reading['power'], 2); ?>
                            </span>
                        </td>
                        <td><?php echo number_format($reading['energy'], 3); ?></td>
                        <td><?php echo date('Y-m-d H:i:s', strtotime($reading['reading_date'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <div class="table-footer">
            <p>عرض <?php echo count($readings); ?> قراءة من أصل <?php echo $stats['total_readings']; ?></p>
            <?php if (count($readings) >= 500): ?>
            <p class="text-warning"><i class="fas fa-exclamation-triangle"></i> تم عرض أول 500 قراءة فقط</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
// رسم مخطط الاستهلاك
document.addEventListener('DOMContentLoaded', function() {
    const ctx = document.getElementById('consumptionChart').getContext('2d');
    
    // تجميع البيانات حسب التاريخ
    const readingsData = <?php echo json_encode($readings); ?>;
    const groupedData = {};
    
    readingsData.forEach(reading => {
        const date = reading.reading_date.split(' ')[0];
        if (!groupedData[date]) {
            groupedData[date] = {
                totalEnergy: 0,
                count: 0
            };
        }
        groupedData[date].totalEnergy += parseFloat(reading.energy);
        groupedData[date].count++;
    });
    
    const labels = Object.keys(groupedData).reverse();
    const energyData = labels.map(date => groupedData[date].totalEnergy);
    
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'الاستهلاك اليومي (ك.و.س)',
                data: energyData,
                borderColor: '#3498db',
                backgroundColor: 'rgba(52, 152, 219, 0.1)',
                tension: 0.3,
                fill: true,
                pointBackgroundColor: '#2980b9',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 4
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    labels: {
                        font: {
                            family: 'Segoe UI',
                            size: 14
                        }
                    }
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    callbacks: {
                        label: function(context) {
                            return 'الاستهلاك: ' + context.parsed.y.toFixed(3) + ' ك.و.س';
                        }
                    }
                }
            },
            scales: {
                x: {
                    title: {
                        display: true,
                        text: 'التاريخ'
                    },
                    grid: {
                        display: false
                    }
                },
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'كيلوواط/ساعة'
                    }
                }
            },
            interaction: {
                intersect: false,
                mode: 'nearest'
            }
        }
    });
});

// تصدير القراءات إلى Excel
function exportReadings() {
    const startDate = document.querySelector('input[name="start_date"]').value;
    const endDate = document.querySelector('input[name="end_date"]').value;
    const meterId = document.querySelector('select[name="meter"]').value;
    
    alert('هذه الخدمة قيد التطوير');
    // window.location.href = `api/export_readings.php?start_date=${startDate}&end_date=${endDate}&meter_id=${meterId}`;
}
</script>

<style>
.chart-container {
    position: relative;
    height: 400px;
    width: 100%;
    margin: 20px 0;
}

.power-badge {
    padding: 3px 8px;
    border-radius: 3px;
    font-weight: bold;
}

.filter-form {
    background: white;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 20px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
}

.filter-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    align-items: end;
}

.filter-group {
    margin-bottom: 0;
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.table-footer {
    margin-top: 20px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 5px;
    text-align: center;
}
</style>

<?php include 'includes/footer.php'; ?>