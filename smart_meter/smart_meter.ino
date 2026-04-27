/*
 * Smart Electricity Meter Code
 * ESP8266 NodeMCU with ACS712, ZMPT101B, Relay and LCD
 * تحسب: الجهد، التيار، القدرة، الطاقة المستهلكة
 */

#include <ESP8266WiFi.h>
#include <WiFiClient.h>
#include <ESP8266HTTPClient.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>

// =================== إعدادات الشبكة ===================
const char* ssid = "ana";
const char* password = "@@ zyad734170461 @@";
const char* server = "192.168.1.3/projects/smart-meter-system/web_dashboard"; // مثلا: 192.168.1.100

// =================== تعريف الأطراف ===================
#define RELAY_PIN D1     // طرف الريلاي
#define VOLTAGE_PIN A0   // طرف قياس الجهد
#define CURRENT_PIN A0   // طرف قياس التيار (يمكن استخدام A0 مع مضاعف)

// =================== متغيرات القياس ===================
LiquidCrystal_I2C lcd(0x27, 16, 2); // عنوان I2C للشاشة

float voltage = 0;
float current = 0;
float power = 0;
float energy = 0;
float energy_kWh = 0;

unsigned long lastTime = 0;
unsigned long lastSendTime = 0;
unsigned long lastRelayCheck = 0;

const int sendInterval = 10000;      // إرسال البيانات كل 10 ثواني
const int relayCheckInterval = 5000; // فحص حالة الريلاي كل 5 ثواني
const int lcdUpdateInterval = 1000;  // تحديث الشاشة كل ثانية

// معايرة المستشعرات
const float voltageCalibration = 0.9;
const float currentCalibration = 0.04;
const float vRef = 3.3;
const int adcMax = 1023;

// =================== الإعداد الأولي ===================
void setup() {
  Serial.begin(115200);
  
  // تهيئة الشاشة
  lcd.init();
  lcd.backlight();
  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("Smart Meter");
  lcd.setCursor(0, 1);
  lcd.print("Initializing...");
  
  // تهيئة الريلاي
  pinMode(RELAY_PIN, OUTPUT);
  digitalWrite(RELAY_PIN, LOW); // إيقاف التشغيل الافتراضي
  
  // الاتصال بالواي فاي
  connectToWiFi();
  
  delay(2000);
  lcd.clear();
}

// =================== الدورة الرئيسية ===================
void loop() {
  unsigned long currentTime = millis();
  
  // 1. قراءة القياسات
  readMeasurements();
  
  // 2. تحديث الشاشة
  if (currentTime - lastTime >= lcdUpdateInterval) {
    updateLCD();
    lastTime = currentTime;
  }
  
  // 3. إرسال البيانات للخادم
  if (currentTime - lastSendTime >= sendInterval) {
    sendDataToServer();
    lastSendTime = currentTime;
  }
  
  // 4. التحقق من حالة الريلاي
  if (currentTime - lastRelayCheck >= relayCheckInterval) {
    checkRelayStatus();
    lastRelayCheck = currentTime;
  }
  
  delay(100); // تأخير بسيط
}

// =================== دوال المساعدة ===================

// الاتصال بالواي فاي
void connectToWiFi() {
  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("Connecting to");
  lcd.setCursor(0, 1);
  lcd.print("WiFi...");
  
  WiFi.begin(ssid, password);
  
  while (WiFi.status() != WL_CONNECTED) {
    delay(500);
    Serial.print(".");
  }
  
  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("WiFi Connected!");
  lcd.setCursor(0, 1);
  lcd.print(WiFi.localIP());
  
  Serial.println("\nWiFi connected");
  Serial.print("IP address: ");
  Serial.println(WiFi.localIP());
}

// قراءة القياسات
void readMeasurements() {
  // قراءة الجهد
  int voltageRaw = analogRead(VOLTAGE_PIN);
  voltage = (voltageRaw * vRef / adcMax) * voltageCalibration * 100; // تحويل للفولت
  
  // قراءة التيار (يحتاج معايرة حسب ACS712)
  int currentRaw = analogRead(CURRENT_PIN);
  float voltageSensor = (currentRaw * vRef) / adcMax;
  current = (voltageSensor - (vRef / 2)) / currentCalibration;
  
  // ضمان أن التيار ليس سالب
  if (current < 0.1) {
    current = 0;
  }
  
  // حساب القدرة (وات)
  power = voltage * current;
  
  // حساب الطاقة (كيلوواط/ساعة)
  unsigned long now = millis();
  float timeHours = (now - lastTime) / 3600000.0;
  energy += power * timeHours / 1000.0; // واط/ساعة
  energy_kWh = energy / 1000.0; // كيلوواط/ساعة
}

// تحديث الشاشة
void updateLCD() {
  lcd.clear();
  
  // السطر الأول: الجهد والتيار
  lcd.setCursor(0, 0);
  lcd.print("V:");
  lcd.print(voltage, 1);
  lcd.print("V I:");
  lcd.print(current, 2);
  lcd.print("A");
  
  // السطر الثاني: القدرة والطاقة
  lcd.setCursor(0, 1);
  lcd.print("P:");
  lcd.print(power, 1);
  lcd.print("W E:");
  lcd.print(energy_kWh, 3);
  lcd.print("kWh");
}

// إرسال البيانات للخادم
void sendDataToServer() {
  if (WiFi.status() == WL_CONNECTED) {
    HTTPClient http;
    
    // بناء رابط API
    String url = "http://" + String(server) + "/api/receive_data.php";
    
    // إضافة البيانات كبارامترات
    url += "?voltage=" + String(voltage);
    url += "&current=" + String(current);
    url += "&power=" + String(power);
    url += "&energy=" + String(energy_kWh);
    url += "&meter_id=1"; // رقم العداد (يجب تكوينه لكل عداد)
    
    http.begin(url);
    int httpCode = http.GET();
    
    if (httpCode > 0) {
      String payload = http.getString();
      Serial.println("Data sent: " + payload);
    } else {
      Serial.println("Error sending data");
    }
    
    http.end();
  }
}

// التحقق من حالة الريلاي
void checkRelayStatus() {
  if (WiFi.status() == WL_CONNECTED) 
  {
    HTTPClient http;
    
    String url = "http://" + String(server) + "/api/control_relay.php";
    url += "?meter_id=1";
    
    http.begin(url);
    int httpCode = http.GET();
    
    if (httpCode > 0) {
      String response = http.getString();
      response.trim();
      
      Serial.println("Relay status: " + response);
      
      if (response == "ON") {
        digitalWrite(RELAY_PIN, HIGH);
        Serial.println("Relay turned ON");
      } else if (response == "OFF") 
      {
        digitalWrite(RELAY_PIN, LOW);
        Serial.println("Relay turned OFF");
      }
    }
    
    http.end();
  }
}