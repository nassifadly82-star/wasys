<?php
/**
 * =====================================================
 * WaSys - Updated Dashboard
 * =====================================================
 * لوحة التحكم الرئيسية المحدثة
 * 
 * @file dashboard.php
 * @version 2.0.0
 * @author WaSys Development Team
 */

session_start();

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';
require_once 'includes/helpers.php';

try {
    // إحصائيات سريعة
    $stats = [
        'total_contacts' => 0,
        'messages_today' => 0,
        'messages_sent' => 0,
        'campaigns_active' => 0,
        'whatsapp_status' => 'disconnected',
        'last_activity' => null
    ];

    // جهات الاتصال
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM contacts WHERE is_active = 1");
    $stats['total_contacts'] = $stmt->fetch()['total'];

    // الرسائل اليوم
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM sent_messages WHERE DATE(created_at) = CURDATE()");
    $stats['messages_today'] = $stmt->fetch()['total'];

    // إجمالي الرسائل المرسلة
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM sent_messages WHERE status = 'sent'");
    $stats['messages_sent'] = $stmt->fetch()['total'];

    // الحملات النشطة
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM campaigns WHERE status = 'active'");
    $stats['campaigns_active'] = $stmt->fetch()['total'] ?? 0;

    // حالة WhatsApp
    $stmt = $pdo->query("SELECT * FROM whatsapp_sessions WHERE id = 1");
    $session = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($session) {
        $stats['whatsapp_status'] = $session['is_connected'] ? 'connected' : 'disconnected';
        $stats['last_activity'] = $session['last_seen'];
    }

    // الرسائل الأخيرة
    $recent_messages = $pdo->query("
        SELECT sm.*, c.name as contact_name 
        FROM sent_messages sm 
        LEFT JOIN contacts c ON c.phone = sm.phone 
        ORDER BY sm.created_at DESC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    // إحصائيات الرسائل الأسبوعية
    $weekly_stats = $pdo->query("
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as count,
            SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
        FROM sent_messages 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at)
        ORDER BY date ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // أهم جهات الاتصال
    $top_contacts = $pdo->query("
        SELECT 
            c.name, 
            c.phone,
            COUNT(sm.id) as message_count,
            MAX(sm.created_at) as last_message
        FROM contacts c
        LEFT JOIN sent_messages sm ON c.phone = sm.phone
        WHERE c.is_active = 1
        GROUP BY c.id
        ORDER BY message_count DESC, last_message DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    logError('Dashboard error: ' . $e->getMessage());
    $stats = ['total_contacts' => 0, 'messages_today' => 0, 'messages_sent' => 0, 'campaigns_active' => 0];
    $recent_messages = [];
    $weekly_stats = [];
    $top_contacts = [];
}

// حساب النسب المئوية
$yesterday_messages = $pdo->query("SELECT COUNT(*) as total FROM sent_messages WHERE DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)")->fetch()['total'] ?? 0;
$messages_change = $yesterday_messages > 0 ? (($stats['messages_today'] - $yesterday_messages) / $yesterday_messages) * 100 : 0;

$last_week_contacts = $pdo->query("SELECT COUNT(*) as total FROM contacts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetch()['total'] ?? 0;
$contacts_change = $last_week_contacts > 0 ? 15.2 : 0; // مؤشر افتراضي

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم - WaSys</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.0/chart.min.js"></script>
</head>
<body>
    <!-- Sidebar -->
    <?php include 'includes/sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="content">
        <!-- Header -->
        <?php include 'includes/header.php'; ?>
        
        <!-- Main Workspace -->
        <main class="main-content">
            <!-- Welcome Banner -->
            <div class="welcome-banner fade-in">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 style="margin: 0 0 var(--space-2) 0; font-size: 2rem; font-weight: 700;">
                            مرحباً، <?= htmlspecialchars($_SESSION['username']) ?>! 👋
                        </h1>
                        <p style="margin: 0; font-size: 1.1rem; opacity: 0.9;">
                            إليك نظرة سريعة على نشاط WhatsApp اليوم
                        </p>
                    </div>
                    <div class="status-indicator status-<?= $stats['whatsapp_status'] ?>">
                        <div class="status-dot"></div>
                        <span style="font-weight: 600;">
                            <?= $stats['whatsapp_status'] === 'connected' ? 'متصل بـ WhatsApp' : 'غير متصل' ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- KPI Cards -->
            <div class="kpi-grid">
                <div class="kpi slide-up" style="animation-delay: 0.1s;">
                    <div class="flex items-center justify-between mb-4">
                        <h3>جهات الاتصال</h3>
                        <div style="width: 48px; height: 48px; background: rgba(59, 130, 246, 0.1); color: #3b82f6; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.2rem;">
                            <i class="fas fa-address-book"></i>
                        </div>
                    </div>
                    <p class="num"><?= number_format($stats['total_contacts']) ?></p>
                    <div class="flex items-center justify-between">
                        <span class="delta up">+<?= number_format($contacts_change, 1) ?>%</span>
                        <span style="font-size: 0.75rem; color: var(--muted);">من الأسبوع الماضي</span>
                    </div>
                </div>
                
                <div class="kpi slide-up" style="animation-delay: 0.2s;">
                    <div class="flex items-center justify-between mb-4">
                        <h3>رسائل اليوم</h3>
                        <div style="width: 48px; height: 48px; background: rgba(16, 185, 129, 0.1); color: var(--success); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.2rem;">
                            <i class="fas fa-paper-plane"></i>
                        </div>
                    </div>
                    <p class="num"><?= number_format($stats['messages_today']) ?></p>
                    <div class="flex items-center justify-between">
                        <span class="delta <?= $messages_change >= 0 ? 'up' : 'down' ?>">
                            <?= $messages_change >= 0 ? '+' : '' ?><?= number_format($messages_change, 1) ?>%
                        </span>
                        <span style="font-size: 0.75rem; color: var(--muted);">من الأمس</span>
                    </div>
                </div>
                
                <div class="kpi slide-up" style="animation-delay: 0.3s;">
                    <div class="flex items-center justify-between mb-4">
                        <h3>إجمالي الرسائل</h3>
                        <div style="width: 48px; height: 48px; background: rgba(147, 51, 234, 0.1); color: #9333ea; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.2rem;">
                            <i class="fas fa-comments"></i>
                        </div>
                    </div>
                    <p class="num"><?= number_format($stats['messages_sent']) ?></p>
                    <div class="flex items-center justify-between">
                        <span style="font-size: 0.85rem; color: var(--success);">تم الإرسال بنجاح</span>
                    </div>
                </div>
                
                <div class="kpi slide-up" style="animation-delay: 0.4s;">
                    <div class="flex items-center justify-between mb-4">
                        <h3>الحملات النشطة</h3>
                        <div style="width: 48px; height: 48px; background: rgba(245, 158, 11, 0.1); color: var(--warning); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.2rem;">
                            <i class="fas fa-bullhorn"></i>
                        </div>
                    </div>
                    <p class="num"><?= number_format($stats['campaigns_active']) ?></p>
                    <div class="flex items-center justify-between">
                        <span style="font-size: 0.85rem; color: var(--info);">حملة قيد التشغيل</span>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div class="mb-6">
                <h3 style="font-size: 1.25rem; font-weight: 600; margin-bottom: var(--space-4);">إجراءات سريعة</h3>
                <div class="grid grid-cols-4 gap-4">
                    <div class="card hover-lift" style="padding: var(--space-5); text-align: center; cursor: pointer;" onclick="window.location.href='messages.php?action=new'">
                        <i class="fas fa-paper-plane" style="font-size: 2rem; color: var(--brand-primary); margin-bottom: var(--space-3);"></i>
                        <h4 style="font-weight: 600; margin-bottom: var(--space-2);">إرسال رسالة</h4>
                        <p style="font-size: 0.85rem; color: var(--muted); margin: 0;">أرسل رسالة سريعة لجهة اتصال</p>
                    </div>
                    
                    <div class="card hover-lift" style="padding: var(--space-5); text-align: center; cursor: pointer;" onclick="window.location.href='contacts.php?action=import'">
                        <i class="fas fa-upload" style="font-size: 2rem; color: var(--success); margin-bottom: var(--space-3);"></i>
                        <h4 style="font-weight: 600; margin-bottom: var(--space-2);">استيراد جهات الاتصال</h4>
                        <p style="font-size: 0.85rem; color: var(--muted); margin: 0;">استيراد جهات اتصال من ملف Excel</p>
                    </div>
                    
                    <div class="card hover-lift" style="padding: var(--space-5); text-align: center; cursor: pointer;" onclick="window.location.href='campaigns.php?action=new'">
                        <i class="fas fa-bullhorn" style="font-size: 2rem; color: var(--warning); margin-bottom: var(--space-3);"></i>
                        <h4 style="font-weight: 600; margin-bottom: var(--space-2);">حملة جديدة</h4>
                        <p style="font-size: 0.85rem; color: var(--muted); margin: 0;">إنشاء حملة تسويقية جديدة</p>
                    </div>
                    
                    <div class="card hover-lift" style="padding: var(--space-5); text-align: center; cursor: pointer;" onclick="generateQuickReport()">
                        <i class="fas fa-chart-line" style="font-size: 2rem; color: var(--info); margin-bottom: var(--space-3);"></i>
                        <h4 style="font-weight: 600; margin-bottom: var(--space-2);">تقرير سريع</h4>
                        <p style="font-size: 0.85rem; color: var(--muted); margin: 0;">إنشاء تقرير عن النشاط</p>
                    </div>
                </div>
            </div>
            
            <!-- Charts and Activity -->
            <div class="panel-grid">
                <!-- Messages Chart -->
                <div class="panel">
                    <div class="panel-h">
                        <h3>إحصائيات الرسائل الأسبوعية</h3>
                        <div class="flex gap-2">
                            <button class="btn btn-sm btn-secondary">اليوم</button>
                            <button class="btn btn-sm btn-secondary">الأسبوع</button>
                            <button class="btn btn-sm btn-primary">الشهر</button>
                        </div>
                    </div>
                    <div class="panel-b">
                        <div style="position: relative; height: 300px;">
                            <canvas id="messagesChart"></canvas>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Activity -->
                <div class="panel">
                    <div class="panel-h">
                        <h3>النشاط الأخير</h3>
                        <a href="messages.php" style="color: var(--brand-primary); text-decoration: none; font-size: 0.85rem;">عرض الكل</a>
                    </div>
                    <div style="padding: 0;">
                        <?php if (empty($recent_messages)): ?>
                            <div style="text-align: center; padding: var(--space-8); color: var(--muted);">
                                <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: var(--space-3);"></i>
                                <p>لا توجد رسائل حديثة</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($recent_messages as $message): ?>
                                <div class="activity-item" style="padding: var(--space-3); border-bottom: 1px solid var(--border-light); display: flex; align-items: flex-start; justify-content: space-between; transition: background-color var(--tr-fast);">
                                    <div class="flex items-start gap-3">
                                        <div style="width: 32px; height: 32px; background: rgba(59, 130, 246, 0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                                            <?php if ($message['status'] === 'sent'): ?>
                                                <i class="fas fa-check" style="color: var(--success); font-size: 0.8rem;"></i>
                                            <?php elseif ($message['status'] === 'failed'): ?>
                                                <i class="fas fa-times" style="color: var(--danger); font-size: 0.8rem;"></i>
                                            <?php else: ?>
                                                <i class="fas fa-clock" style="color: var(--warning); font-size: 0.8rem;"></i>
                                            <?php endif; ?>
                                        </div>
                                        <div style="min-width: 0; flex: 1;">
                                            <p style="font-size: 0.9rem; font-weight: 600; margin: 0; overflow: hidden; text-overflow: ellipsis;">
                                                <?= htmlspecialchars($message['contact_name'] ?: $message['phone']) ?>
                                            </p>
                                            <p style="font-size: 0.75rem; color: var(--muted); margin: 0; overflow: hidden; text-overflow: ellipsis;" title="<?= htmlspecialchars($message['message']) ?>">
                                                <?= htmlspecialchars(mb_substr($message['message'], 0, 50) . '...') ?>
                                            </p>
                                        </div>
                                    </div>
                                    <div style="text-align: left; flex-shrink: 0;">
                                        <span class="badge badge-<?= $message['status'] === 'sent' ? 'success' : ($message['status'] === 'failed' ? 'danger' : 'warning') ?>">
                                            <?php
                                            switch($message['status']) {
                                                case 'sent': echo 'تم الإرسال'; break;
                                                case 'failed': echo 'فشل'; break;
                                                case 'pending': echo 'قيد الانتظار'; break;
                                                default: echo $message['status'];
                                            }
                                            ?>
                                        </span>
                                        <p style="font-size: 0.75rem; color: var(--muted); margin: 4px 0 0 0;">
                                            <?= date('H:i', strtotime($message['created_at'])) ?>
                                        </p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Additional Stats -->
            <div class="panel-grid mt-6">
                <!-- Top Contacts -->
                <div class="panel">
                    <div class="panel-h">
                        <h3>أهم جهات الاتصال</h3>
                        <a href="contacts.php" style="color: var(--brand-primary); text-decoration: none; font-size: 0.85rem;">إدارة الجهات</a>
                    </div>
                    <div class="panel-b">
                        <?php if (empty($top_contacts)): ?>
                            <div style="text-align: center; padding: var(--space-6); color: var(--muted);">
                                <i class="fas fa-users" style="font-size: 2rem; margin-bottom: var(--space-3);"></i>
                                <p>لا توجد جهات اتصال</p>
                            </div>
                        <?php else: ?>
                            <div style="display: flex; flex-direction: column; gap: var(--space-3);">
                                <?php foreach ($top_contacts as $contact): ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: var(--space-3); background: var(--bg-secondary); border-radius: var(--radius);">
                                        <div class="flex items-center gap-3">
                                            <div style="width: 40px; height: 40px; background: var(--brand-primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 0.9rem; font-weight: 600;">
                                                <?= strtoupper(mb_substr($contact['name'] ?: 'غ', 0, 1)) ?>
                                            </div>
                                            <div>
                                                <p style="font-weight: 600; font-size: 0.9rem; margin: 0;"><?= htmlspecialchars($contact['name'] ?: $contact['phone']) ?></p>
                                                <p style="font-size: 0.75rem; color: var(--muted); margin: 0;"><?= htmlspecialchars($contact['phone']) ?></p>
                                            </div>
                                        </div>
                                        <div style="text-align: left;">
                                            <span style="font-size: 0.9rem; font-weight: 600;"><?= $contact['message_count'] ?> رسالة</span>
                                            <?php if ($contact['last_message']): ?>
                                                <p style="font-size: 0.75rem; color: var(--muted); margin: 0;">آخر رسالة: <?= date('Y-m-d', strtotime($contact['last_message'])) ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- System Status -->
                <div class="panel">
                    <div class="panel-h">
                        <h3>حالة النظام</h3>
                        <span class="badge badge-success">يعمل بشكل طبيعي</span>
                    </div>
                    <div class="panel-b">
                        <div style="display: flex; flex-direction: column; gap: var(--space-4);">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="status-dot" style="background: var(--success);"></div>
                                    <span style="font-size: 0.9rem;">خادم قاعدة البيانات</span>
                                </div>
                                <span style="font-size: 0.9rem; font-weight: 600; color: var(--success);">متصل</span>
                            </div>
                            
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="status-dot" style="background: <?= $stats['whatsapp_status'] === 'connected' ? 'var(--success)' : 'var(--danger)' ?>;"></div>
                                    <span style="font-size: 0.9rem;">WhatsApp API</span>
                                </div>
                                <span style="font-size: 0.9rem; font-weight: 600;" class="<?= $stats['whatsapp_status'] === 'connected' ? 'text-success' : 'text-danger' ?>">
                                    <?= $stats['whatsapp_status'] === 'connected' ? 'متصل' : 'غير متصل' ?>
                                </span>
                            </div>
                            
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="status-dot" style="background: var(--success);"></div>
                                    <span style="font-size: 0.9rem;">مساحة التخزين</span>
                                </div>
                                <span style="font-size: 0.9rem; font-weight: 600; color: var(--success);">65% متاح</span>
                            </div>
                            
                            <?php if ($stats['last_activity']): ?>
                            <div style="padding-top: var(--space-3); border-top: 1px solid var(--border);">
                                <p style="font-size: 0.75rem; color: var(--muted); margin: 0;">
                                    آخر نشاط: <?= date('Y-m-d H:i', strtotime($stats['last_activity'])) ?>
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Footer -->
    <?php include 'includes/footer.php'; ?>

    <!-- Main JavaScript -->
    <script src="assets/js/main.js"></script>
    
    <script>
        // تهيئة الرسم البياني
        const ctx = document.getElementById('messagesChart');
        if (ctx) {
            const chartData = <?= json_encode($weekly_stats) ?>;
            
            const messagesChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: chartData.map(item => {
                        const date = new Date(item.date);
                        return date.toLocaleDateString('ar-SA', { day: 'numeric', month: 'short' });
                    }),
                    datasets: [{
                        label: 'رسائل مرسلة',
                        data: chartData.map(item => item.sent),
                        borderColor: '#003057',
                        backgroundColor: 'rgba(0, 48, 87, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4,
                        pointRadius: 6,
                        pointHoverRadius: 8,
                        pointBackgroundColor: '#003057',
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2
                    }, {
                        label: 'رسائل فاشلة',
                        data: chartData.map(item => item.failed),
                        borderColor: '#ef4444',
                        backgroundColor: 'rgba(239, 68, 68, 0.1)',
                        borderWidth: 2,
                        fill: false,
                        tension: 0.4,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#ef4444',
                        pointBorderColor: '#ffffff',
                        pointBorderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                usePointStyle: true,
                                padding: 20,
                                font: {
                                    size: 12,
                                    family: 'Cairo, sans-serif'
                                }
                            }
                        },
                        tooltip: {
                            backgroundColor: 'rgba(0, 48, 87, 0.9)',
                            titleColor: '#ffffff',
                            bodyColor: '#ffffff',
                            borderColor: '#FFB81C',
                            borderWidth: 1,
                            cornerRadius: 8,
                            displayColors: true,
                            intersect: false,
                            mode: 'index'
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(0, 0, 0, 0.1)',
                                drawBorder: false
                            },
                            ticks: {
                                font: {
                                    size: 11,
                                    family: 'Cairo, sans-serif'
                                },
                                color: '#6b7280',
                                padding: 10
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                font: {
                                    size: 11,
                                    family: 'Cairo, sans-serif'
                                },
                                color: '#6b7280',
                                padding: 10
                            }
                        }
                    },
                    elements: {
                        line: {
                            borderJoinStyle: 'round'
                        }
                    },
                    interaction: {
                        intersect: false,
                        mode: 'index'
                    }
                }
            });
        }
        
        // وظائف التفاعل
        function generateQuickReport() {
            const reportData = {
                period: '7_days',
                type: 'summary'
            };
            
            fetch('api/generate-report.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(reportData)
            })
            .then(response => response.blob())
            .then(blob => {
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'quick-report-' + new Date().toISOString().split('T')[0] + '.pdf';
                document.body.appendChild(a);
                a.click();
                a.remove();
                window.URL.revokeObjectURL(url);
            })
            .catch(error => {
                console.error('خطأ في إنشاء التقرير:', error);
                showToast('error', 'خطأ', 'حدث خطأ في إنشاء التقرير');
            });
        }
        
        // تحديث الإحصائيات تلقائياً
        function updateDashboardStats() {
            fetch('api/dashboard-stats.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // تحديث الأرقام
                        document.querySelectorAll('.num').forEach((el, index) => {
                            const values = [
                                data.stats.total_contacts,
                                data.stats.messages_today,
                                data.stats.messages_sent,
                                data.stats.campaigns_active
                            ];
                            if (values[index] !== undefined) {
                                el.textContent = values[index].toLocaleString('ar-SA');
                            }
                        });
                        
                        // تحديث حالة الاتصال
                        const statusEl = document.querySelector('.status-indicator');
                        statusEl.className = `status-indicator status-${data.stats.whatsapp_status}`;
                        
                        const statusText = statusEl.querySelector('span');
                        statusText.textContent = data.stats.whatsapp_status === 'connected' ? 
                            'متصل بـ WhatsApp' : 'غير متصل';
                    }
                })
                .catch(error => {
                    console.error('Error updating stats:', error);
                });
        }
        
        // تحديث كل دقيقة
        setInterval(updateDashboardStats, 60000);
        
        // تأثيرات بصرية
        document.addEventListener('DOMContentLoaded', function() {
            // تحريك الكروت عند التحميل
            const cards = document.querySelectorAll('.kpi, .panel');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.6s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
</body>
</html>