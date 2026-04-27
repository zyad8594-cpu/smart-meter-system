-- قاعدة بيانات نظام العداد الذكي
CREATE DATABASE IF NOT EXISTS smart_meter_1;
USE smart_meter_1;

-- جدول المشتركين
CREATE TABLE customers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    phone VARCHAR(20),
    address TEXT,
    meter_number VARCHAR(50) UNIQUE,
    customer_number VARCHAR(50) UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- جدول العدادات
CREATE TABLE meters (
    id INT PRIMARY KEY AUTO_INCREMENT,
    meter_number VARCHAR(50) UNIQUE,
    customer_id INT,
    location VARCHAR(255),
    status ENUM('active', 'inactive', 'maintenance') DEFAULT 'active',
    relay_status ENUM('ON', 'OFF') DEFAULT 'ON',
    last_reading DECIMAL(10,2) DEFAULT 0,
    FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
);

-- جدول قراءات العداد
CREATE TABLE meter_readings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    meter_id INT,
    voltage DECIMAL(10,2),
    current DECIMAL(10,2),
    power DECIMAL(10,2),
    energy DECIMAL(10,3),
    reading_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (meter_id) REFERENCES meters(id)
);

-- جدول فواتير الاستهلاك (مقتبس من ملف Excel)
CREATE TABLE bills (
    id INT PRIMARY KEY AUTO_INCREMENT,
    customer_id INT,
    bill_date DATE,
    reading DECIMAL(10,2),
    consumption DECIMAL(10,2),
    amount DECIMAL(10,2),
    status ENUM('paid', 'unpaid', 'pending') DEFAULT 'unpaid',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES customers(id)
);

-- جدول المستخدمين (للوحة التحكم)
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(100),
    role ENUM('admin', 'operator') DEFAULT 'operator',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- إدخال مستخدم افتراضي (كلمة المرور: admin123)
INSERT INTO users (username, password, full_name, role) 
VALUES ('admin', '$2y$10$YourHashedPasswordHere', 'مدير النظام', 'admin');

-- إنشاء فهارس لتحسين الأداء
CREATE INDEX idx_readings_date ON meter_readings(reading_date);
CREATE INDEX idx_bills_date ON bills(bill_date);
CREATE INDEX idx_bills_status ON bills(status);









-- تحديث قاعدة البيانات بإضافة الجداول الناقصة

-- جدول سجلات التحكم في الريلاي
CREATE TABLE IF NOT EXISTS control_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    meter_id INT,
    action ENUM('ON', 'OFF') NOT NULL,
    user_id INT,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (meter_id) REFERENCES meters(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- جدول سجلات استيراد البيانات
CREATE TABLE IF NOT EXISTS import_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    filename VARCHAR(255) NOT NULL,
    customers_imported INT DEFAULT 0,
    readings_imported INT DEFAULT 0,
    status ENUM('success', 'failed') DEFAULT 'success',
    user_name VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- جدول إشعارات النظام
CREATE TABLE IF NOT EXISTS notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info', 'success', 'warning', 'danger') DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    link VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- جدول إعدادات النظام
CREATE TABLE IF NOT EXISTS settings (
    id INT PRIMARY KEY AUTO_INCREMENT,
    setting_key VARCHAR(100) UNIQUE NOT NULL,
    setting_value TEXT,
    setting_group VARCHAR(50) DEFAULT 'general',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- إضافة فهارس جديدة لتحسين الأداء
CREATE INDEX idx_control_logs_meter ON control_logs(meter_id);
CREATE INDEX idx_control_logs_user ON control_logs(user_id);
CREATE INDEX idx_control_logs_date ON control_logs(created_at);
CREATE INDEX idx_notifications_user ON notifications(user_id);
CREATE INDEX idx_notifications_read ON notifications(is_read);

-- إدخال إعدادات النظام الافتراضية
INSERT INTO settings (setting_key, setting_value, setting_group, description) VALUES
('system_name', 'نظام العداد الذكي', 'general', 'اسم النظام المعروض في الواجهة'),
('system_version', '1.0.0', 'general', 'إصدار النظام'),
('company_name', 'شركة الكهرباء الذكية', 'general', 'اسم الشركة'),
('company_address', 'الرياض، المملكة العربية السعودية', 'general', 'عنوان الشركة'),
('company_phone', '+966 555 123 456', 'general', 'هاتف الشركة'),
('company_email', 'info@smartmeter.com', 'general', 'بريد الشركة'),
('currency', 'ر.س', 'billing', 'العملة المستخدمة في الفواتير'),
('tax_rate', '15', 'billing', 'نسبة الضريبة (%)'),
('electricity_tariff', '0.15', 'billing', 'سعر الكيلوواط ساعة'),
('fixed_charge', '400', 'billing', 'الرسوم الثابتة'),
('low_consumption_threshold', '100', 'alerts', 'حد الاستهلاك المنخفض'),
('high_consumption_threshold', '1000', 'alerts', 'حد الاستهلاك المرتفع'),
('data_send_interval', '10', 'meter', 'فترة إرسال البيانات (ثانية)'),
('relay_check_interval', '5', 'meter', 'فترة فحص حالة الريلاي (ثانية)'),
('session_timeout', '30', 'security', 'مهلة الجلسة (دقيقة)'),
('maintenance_mode', '0', 'general', 'وضع الصيانة (0=عادي, 1=صيانة)');

-- تحديث جدول المستخدمين بإضافة حقل آخر دخول
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_login TIMESTAMP NULL DEFAULT NULL AFTER role;
ALTER TABLE users ADD COLUMN IF NOT EXISTS password_reset_token VARCHAR(100) NULL DEFAULT NULL AFTER password;
ALTER TABLE users ADD COLUMN IF NOT EXISTS token_expiry TIMESTAMP NULL DEFAULT NULL AFTER password_reset_token;

-- تحديث جدول الفواتير بإضافة حقول جديدة
ALTER TABLE bills ADD COLUMN IF NOT EXISTS payment_method VARCHAR(50) NULL DEFAULT NULL AFTER status;
ALTER TABLE bills ADD COLUMN IF NOT EXISTS payment_date DATE NULL DEFAULT NULL AFTER payment_method;
ALTER TABLE bills ADD COLUMN IF NOT EXISTS payment_notes TEXT NULL DEFAULT NULL AFTER payment_date;
ALTER TABLE bills ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at;

-- إضافة حقول إضافية لجدول القراءات
ALTER TABLE meter_readings ADD COLUMN IF NOT EXISTS temperature DECIMAL(5,2) NULL DEFAULT NULL AFTER energy;
ALTER TABLE meter_readings ADD COLUMN IF NOT EXISTS humidity DECIMAL(5,2) NULL DEFAULT NULL AFTER temperature;
ALTER TABLE meter_readings ADD COLUMN IF NOT EXISTS power_factor DECIMAL(4,3) NULL DEFAULT NULL AFTER humidity;