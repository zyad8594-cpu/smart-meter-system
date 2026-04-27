<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

// التحقق من تسجيل الدخول
session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'يجب تسجيل الدخول']);
    exit();
}

$conn = getConnection();

// الحصول على البارامترات
$meter_id = isset($_GET['meter_id']) ? intval($_GET['meter_id']) : 0;
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : null;
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : null;

// بناء استعلام SQL
$sql = "SELECT mr.*, m.meter_number, c.name as customer_name 
        FROM meter_readings mr
        LEFT JOIN meters m ON mr.meter_id = m.id
        LEFT JOIN customers c ON m.customer_id = c.id
        WHERE 1=1";

$params = [];
$types = '';

if ($meter_id > 0) {
    $sql .= " AND mr.meter_id = ?";
    $params[] = $meter_id;
    $types .= 'i';
}

if ($start_date) {
    $sql .= " AND DATE(mr.reading_date) >= ?";
    $params[] = $start_date;
    $types .= 's';
}

if ($end_date) {
    $sql .= " AND DATE(mr.reading_date) <= ?";
    $params[] = $end_date;
    $types .= 's';
}

$sql .= " ORDER BY mr.reading_date DESC LIMIT ?";
$params[] = $limit;
$types .= 'i';

// تنفيذ الاستعلام
$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$readings = [];
while ($row = $result->fetch_assoc()) {
    $readings[] = [
        'id' => $row['id'],
        'meter_id' => $row['meter_id'],
        'meter_number' => $row['meter_number'],
        'customer_name' => $row['customer_name'],
        'voltage' => $row['voltage'],
        'current' => $row['current'],
        'power' => $row['power'],
        'energy' => $row['energy'],
        'reading_date' => $row['reading_date'],
        'formatted_date' => date('Y-m-d H:i:s', strtotime($row['reading_date']))
    ];
}

// حساب الإحصائيات
$stats = [
    'total_readings' => count($readings),
    'total_energy' => 0,
    'avg_power' => 0,
    'avg_voltage' => 0,
    'avg_current' => 0
];

if (!empty($readings)) {
    $total_energy = 0;
    $total_power = 0;
    $total_voltage = 0;
    $total_current = 0;
    
    foreach ($readings as $reading) {
        $total_energy += $reading['energy'];
        $total_power += $reading['power'];
        $total_voltage += $reading['voltage'];
        $total_current += $reading['current'];
    }
    
    $stats['total_energy'] = round($total_energy, 3);
    $stats['avg_power'] = round($total_power / count($readings), 2);
    $stats['avg_voltage'] = round($total_voltage / count($readings), 2);
    $stats['avg_current'] = round($total_current / count($readings), 3);
}

echo json_encode([
    'status' => 'success',
    'data' => $readings,
    'stats' => $stats,
    'count' => count($readings)
]);

$stmt->close();
closeConnection($conn);
?>