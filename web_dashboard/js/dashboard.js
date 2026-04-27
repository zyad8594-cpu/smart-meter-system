/**
 * JavaScript لوحة تحكم العداد الذكي
 */

document.addEventListener('DOMContentLoaded', function() {
    // تحميل القراءات الحديثة
    loadRecentReadings();
    
    // تحديث تلقائي كل 30 ثانية
    setInterval(loadRecentReadings, 30000);
});

// جلب القراءات الحديثة
function loadRecentReadings() {
    fetch('api/get_readings.php?limit=10')
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                updateReadingsTable(data.data);
            }
        })
        .catch(error => {
            console.error('Error loading readings:', error);
        });
}

// تحديث جدول القراءات
function updateReadingsTable(readings) {
    const tbody = document.getElementById('recent-readings');
    tbody.innerHTML = '';
    
    readings.forEach(reading => {
        const row = document.createElement('tr');
        
        row.innerHTML = `
            <td>${reading.meter_number}</td>
            <td>${parseFloat(reading.voltage).toFixed(2)}</td>
            <td>${parseFloat(reading.current).toFixed(2)}</td>
            <td>${parseFloat(reading.power).toFixed(2)}</td>
            <td>${parseFloat(reading.energy).toFixed(3)}</td>
            <td>${new Date(reading.reading_date).toLocaleString('ar-EG')}</td>
        `;
        
        tbody.appendChild(row);
    });
}

// التحكم في الريلاي
function controlRelay(meterId, action) {
    if (!confirm(`هل أنت متأكد من ${action === 'ON' ? 'تشغيل' : 'إيقاف'} العداد؟`)) {
        return;
    }
    
    fetch('api/control_relay.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            meter_id: meterId,
            action: action
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            alert('تم تحديث حالة الريلاي بنجاح');
            location.reload();
        } else {
            alert('حدث خطأ: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error controlling relay:', error);
        alert('حدث خطأ في الاتصال بالخادم');
    });
}

// رسم مخطط الاستهلاك (استخدام Chart.js)
function drawConsumptionChart(canvasId, data) {
    const ctx = document.getElementById(canvasId).getContext('2d');
    
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: data.labels,
            datasets: [{
                label: 'الاستهلاك (ك.و.س)',
                data: data.values,
                borderColor: '#3498db',
                backgroundColor: 'rgba(52, 152, 219, 0.1)',
                tension: 0.3,
                fill: true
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
                            family: 'Segoe UI'
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: 'كيلوواط/ساعة'
                    }
                }
            }
        }
    });
}

// تصدير بيانات Excel (محاكاة لملف Excel الموجود)
function exportToExcel() {
    // هذا مثال بسيط - يمكن تطويره باستخدام مكتبة مثل SheetJS
    window.location.href = 'api/export_excel.php';
}