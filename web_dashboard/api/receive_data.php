<?php
require_once '../config/database.php';

header('Content-Type: application/json; charset=utf-8');

// استقبال البيانات من العداد
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $meter_id = isset($_GET['meter_id']) ? intval($_GET['meter_id']) : 0;
    $voltage = isset($_GET['voltage']) ? floatval($_GET['voltage']) : 0;
    $current = isset($_GET['current']) ? floatval($_GET['current']) : 0;
    $power = isset($_GET['power']) ? floatval($_GET['power']) : 0;
    $energy = isset($_GET['energy']) ? floatval($_GET['energy']) : 0;
    
    if ($meter_id > 0) {
        $conn = getConnection();
        
        // إدخال القراءة في قاعدة البيانات
        $stmt = $conn->prepare("INSERT INTO meter_readings (meter_id, voltage, current, power, energy) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("idddd", $meter_id, $voltage, $current, $power, $energy);
        $ch1 = $stmt->execute();

    
        
        $stmt = $conn->prepare("SELECT relay_status FROM meters WHERE id = ?");
        $stmt->bind_param("i", $meter_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            $result = $row['relay_status'];
        } else {
            $result = "OFF";
        }


        if ($ch1) {
            // تحديث آخر قراءة في جدول العدادات
            $update_stmt = $conn->prepare("UPDATE meters SET last_reading = ? WHERE id = ?");
            $update_stmt->bind_param("di", $energy, $meter_id);
            $update_stmt->execute();
            
            echo json_encode(['status' => 'success', 'message' => 'تم حفظ البيانات', 'relay_status' => $result]);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'فشل في حفظ البيانات', 'relay_status' => $result]);
        }
        
        $stmt->close();
        closeConnection($conn);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'معرف العداد غير صالح', 'relay_status' => 'OFF']);
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'طريقة الطلب غير مدعومة', 'relay_status' => 'OFF']);
}
?>