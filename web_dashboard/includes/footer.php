<?php
// تذييل الموقع - Footer
?>
    <!-- تذييل الصفحة -->
    <footer>
        <div class="footer-container">
            <div class="footer-content">
                <div class="footer-section">
                    <h3><i class="fas fa-info-circle"></i> معلومات النظام</h3>
                    <p>نظام إدارة العدادات الذكية</p>
                    <p>الإصدار: 1.0.0</p>
                </div>
                
                <div class="footer-section">
                    <h3><i class="fas fa-link"></i> روابط سريعة</h3>
                    <ul>
                        <li><a href="index.php">الرئيسية</a></li>
                        <li><a href="customers.php">المشتركين</a></li>
                        <li><a href="readings.php">القراءات</a></li>
                    </ul>
                </div>
                
                <div class="footer-section">
                    <h3><i class="fas fa-headset"></i> الدعم الفني</h3>
                    <p>البريد الإلكتروني: support@smartmeter.com</p>
                    <p>الهاتف: +966 555 123 456</p>
                </div>
            </div>
            
            <div class="footer-bottom">
                <p>&copy; <?php echo date('Y'); ?> جميع الحقوق محفوظة - نظام العداد الذكي</p>
                <p class="footer-version">آخر تحديث: <?php echo date('Y-m-d'); ?></p>
            </div>
        </div>
    </footer>
    
    <!-- أكواد JavaScript -->
    <script>
        // إظهار وإخفاء الرسائل تلقائياً
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    alert.style.transition = 'opacity 0.5s';
                    alert.style.opacity = '0';
                    setTimeout(() => {
                        alert.remove();
                    }, 500);
                }, 5000);
            });
            
            // تأكيد قبل حذف البيانات
            const deleteButtons = document.querySelectorAll('.delete-btn');
            deleteButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    if (!confirm('هل أنت متأكد من الحذف؟ لا يمكن التراجع عن هذا الإجراء.')) {
                        e.preventDefault();
                    }
                });
            });
            
            // تحديث الوقت الحي
            function updateLiveTime() {
                const now = new Date();
                const timeElement = document.getElementById('live-time');
                if (timeElement) {
                    const options = { 
                        weekday: 'long', 
                        year: 'numeric', 
                        month: 'long', 
                        day: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit'
                    };
                    timeElement.textContent = now.toLocaleDateString('ar-SA', options);
                }
            }
            
            // تحديث الوقت كل ثانية
            setInterval(updateLiveTime, 1000);
            updateLiveTime();
        });
    </script>
</body>
</html>