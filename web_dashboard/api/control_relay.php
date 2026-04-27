<?php
require_once '../config/database.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // للتحكم في الريلاي من لوحة التحكم
    $data = json_decode(file_get_contents('php://input'), true);
    
    $meter_id = isset($data['meter_id']) ? intval($data['meter_id']) : 0;
    $action = isset($data['action']) ? $data['action'] : '';
    
    if ($meter_id > 0 && in_array($action, ['ON', 'OFF'])) {
        $conn = getConnection();
        
        $stmt = $conn->prepare("UPDATE meters SET relay_status = ? WHERE id = ?");
        $stmt->bind_param("si", $action, $meter_id);
        
        if ($stmt->execute()) {
            echo json_encode(['status' => 'success', 'message' => 'تم تحديث حالة الريلاي']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'فشل في التحديث']);
        }
        
        $stmt->close();
        closeConnection($conn);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'بيانات غير صالحة']);
    }
} 
elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // للعداد للتحقق من حالة الريلاي
    $meter_id = isset($_GET['meter_id']) ? intval($_GET['meter_id']) : 0;
    
    if ($meter_id > 0) {
        $conn = getConnection();
        
        $stmt = $conn->prepare("SELECT relay_status FROM meters WHERE id = ?");
        $stmt->bind_param("i", $meter_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            echo $row['relay_status'];
        } else {
            echo "OFF";
        }
        
        $stmt->close();
        closeConnection($conn);
    } else {
        echo "OFF";
    }
}
?>