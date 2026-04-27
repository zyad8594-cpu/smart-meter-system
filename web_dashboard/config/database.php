<?php
if(!defined('__CONF_DATABSE_PHP__'))
{
    define('__CONF_DATABSE_PHP__', true);
    
    // إعدادات اتصال قاعدة البيانات
    define('DB_HOST', 'localhost');
    define('DB_USER', 'root');
    define('DB_PASS', '');
    define('DB_NAME', 'smart_meter_1');

    // إنشاء اتصال
    function getConnection() {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        
        // التحقق من الاتصال
        if ($conn->connect_error) {
            die("فشل الاتصال: " . $conn->connect_error);
        }
        
        // تعيين الترميز
        $conn->set_charset("utf8");
        
        return $conn;
    }

    // إغلاق الاتصال
    function closeConnection($conn) {
        $conn->close();
    }
}
?>