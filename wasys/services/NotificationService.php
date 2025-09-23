<?php
/**
 * =====================================================
 * WaSys - Notification Service
 * =====================================================
 * خدمة إدارة التنبيهات والإشعارات الشاملة
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * @license MIT
 * =====================================================
 */

// منع الوصول المباشر
if (!defined('WASYS_ACCESS')) {
    define('WASYS_ACCESS', true);
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

/**
 * فئة خدمة التنبيهات
 */
class NotificationService {
    private $db;
    private $enabledChannels;
    private $templates;
    private $rateLimits;
    
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->enabledChannels = $this->loadEnabledChannels();
        $this->templates = $this->loadNotificationTemplates();
        $this->rateLimits = [
            'email' => ['limit' => 100, 'window' => 3600], // 100 emails per hour
            'sms' => ['limit' => 50, 'window' => 3600],     // 50 SMS per hour
            'push' => ['limit' => 500, 'window' => 3600],   // 500 push notifications per hour
            'webhook' => ['limit' => 1000, 'window' => 3600] // 1000 webhooks per hour
        ];
    }
    
    /**
     * تحميل قنوات التنبيه المفعلة
     */
    private function loadEnabledChannels() {
        $channels = [
            'email' => MAIL_ENABLED,
            'sms' => false, // يمكن تفعيلها لاحقاً
            'push' => false, // يمكن تفعيلها لاحقاً
            'webhook' => true,
            'database' => true // حفظ في قاعدة البيانات دائماً
        ];
        
        try {
            if ($this->db) {
                $settings = $this->db->select("
                    SELECT setting_key, setting_value 
                    FROM settings 
                    WHERE category = 'notifications'
                ");
                
                foreach ($settings as $setting) {
                    switch ($setting['setting_key']) {
                        case 'email_notifications':
                            $channels['email'] = $channels['email'] && filter_var($setting['setting_value'], FILTER_VALIDATE_BOOLEAN);
                            break;
                        case 'sms_notifications':
                            $channels['sms'] = filter_var($setting['setting_value'], FILTER_VALIDATE_BOOLEAN);
                            break;
                        case 'push_notifications':
                            $channels['push'] = filter_var($setting['setting_value'], FILTER_VALIDATE_BOOLEAN);
                            break;
                        case 'webhook_notifications':
                            $channels['webhook'] = filter_var($setting['setting_value'], FILTER_VALIDATE_BOOLEAN);
                            break;
                    }
                }
            }
        } catch (Exception $e) {
            logError('Failed to load notification channels: ' . $e->getMessage());
        }
        
        return $channels;
    }
    
    /**
     * تحميل قوالب التنبيهات
     */
    private function loadNotificationTemplates() {
        return [
            'message_sent' => [
                'title' => 'رسالة مرسلة بنجاح',
                'body' => 'تم إرسال الرسالة إلى {phone} بنجاح في {time}',
                'priority' => 'low'
            ],
            'message_failed' => [
                'title' => 'فشل في إرسال الرسالة',
                'body' => 'فشل إرسال الرسالة إلى {phone}. السبب: {error}',
                'priority' => 'high'
            ],
            'campaign_completed' => [
                'title' => 'اكتملت الحملة',
                'body' => 'تم إنجاز حملة "{campaign_name}" بنجاح. تم إرسال {sent_count} رسالة من أصل {total_count}',
                'priority' => 'medium'
            ],
            'campaign_failed' => [
                'title' => 'فشلت الحملة',
                'body' => 'فشلت حملة "{campaign_name}". يرجى مراجعة السجلات للتفاصيل',
                'priority' => 'high'
            ],
            'whatsapp_disconnected' => [
                'title' => 'انقطع الاتصال بالواتساب',
                'body' => 'تم قطع الاتصال مع WhatsApp. يرجى إعادة الاتصال في أقرب وقت',
                'priority' => 'critical'
            ],
            'whatsapp_connected' => [
                'title' => 'تم الاتصال بالواتساب',
                'body' => 'تم الاتصال بنجاح مع WhatsApp برقم {phone}',
                'priority' => 'medium'
            ],
            'daily_limit_reached' => [
                'title' => 'تم الوصول للحد اليومي',
                'body' => 'تم الوصول للحد الأقصى من الرسائل اليومية ({limit} رسالة)',
                'priority' => 'high'
            ],
            'contact_added' => [
                'title' => 'تم إضافة جهة اتصال جديدة',
                'body' => 'تم إضافة {name} ({phone}) إلى مجموعة {group}',
                'priority' => 'low'
            ],
            'system_error' => [
                'title' => 'خطأ في النظام',
                'body' => 'حدث خطأ: {error_message}',
                'priority' => 'critical'
            ],
            'security_alert' => [
                'title' => 'تنبيه أمني',
                'body' => 'تم اكتشاف نشاط مشبوه: {description} من IP: {ip}',
                'priority' => 'critical'
            ]
        ];
    }
    
    /**
     * إرسال تنبيه
     */
    public function send($type, $data = [], $recipient = null, $channels = ['all']) {
        try {
            // التحقق من وجود القالب
            if (!isset($this->templates[$type])) {
                logError("Unknown notification type: $type");
                return false;
            }
            
            $template = $this->templates[$type];
            
            // إعداد التنبيه
            $notification = [
                'id' => uniqid('notif_'),
                'type' => $type,
                'title' => $this->processTemplate($template['title'], $data),
                'body' => $this->processTemplate($template['body'], $data),
                'priority' => $template['priority'],
                'recipient' => $recipient ?: $this->getDefaultRecipient(),
                'data' => $data,
                'created_at' => date('Y-m-d H:i:s'),
                'status' => 'pending'
            ];
            
            // حفظ في قاعدة البيانات
            $notificationId = $this->saveToDatabase($notification);
            
            // تحديد القنوات المطلوبة
            $targetChannels = $this->resolveChannels($channels);
            
            $results = [];
            $overallSuccess = false;
            
            // إرسال عبر كل قناة
            foreach ($targetChannels as $channel) {
                if ($this->enabledChannels[$channel] ?? false) {
                    $result = $this->sendViaChannel($channel, $notification);
                    $results[$channel] = $result;
                    
                    if ($result['success']) {
                        $overallSuccess = true;
                    }
                }
            }
            
            // تحديث الحالة في قاعدة البيانات
            $finalStatus = $overallSuccess ? 'sent' : 'failed';
            $this->updateNotificationStatus($notificationId, $finalStatus, $results);
            
            // تسجيل النتيجة
            $this->logNotificationAttempt($type, $finalStatus, $results);
            
            return [
                'success' => $overallSuccess,
                'notification_id' => $notificationId,
                'results' => $results
            ];
            
        } catch (Exception $e) {
            logError('Notification sending failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * معالجة القالب بالبيانات
     */
    private function processTemplate($template, $data) {
        $processed = $template;
        
        // استبدال المتغيرات
        foreach ($data as $key => $value) {
            $processed = str_replace('{' . $key . '}', $value, $processed);
        }
        
        // إضافة متغيرات النظام
        $systemVars = [
            'time' => date('H:i'),
            'date' => date('Y-m-d'),
            'datetime' => date('Y-m-d H:i:s'),
            'app_name' => APP_NAME,
            'app_version' => APP_VERSION
        ];
        
        foreach ($systemVars as $key => $value) {
            $processed = str_replace('{' . $key . '}', $value, $processed);
        }
        
        return $processed;
    }
    
    /**
     * تحديد القنوات المطلوبة
     */
    private function resolveChannels($channels) {
        if (in_array('all', $channels)) {
            return array_keys(array_filter($this->enabledChannels));
        }
        
        return array_intersect($channels, array_keys($this->enabledChannels));
    }
    
    /**
     * إرسال عبر قناة محددة
     */
    private function sendViaChannel($channel, $notification) {
        // فحص Rate Limiting
        if (!$this->checkRateLimit($channel)) {
            return [
                'success' => false,
                'error' => 'Rate limit exceeded for channel: ' . $channel
            ];
        }
        
        try {
            switch ($channel) {
                case 'email':
                    return $this->sendEmail($notification);
                    
                case 'sms':
                    return $this->sendSMS($notification);
                    
                case 'push':
                    return $this->sendPushNotification($notification);
                    
                case 'webhook':
                    return $this->sendWebhook($notification);
                    
                case 'database':
                    return ['success' => true, 'method' => 'database'];
                    
                default:
                    return [
                        'success' => false,
                        'error' => 'Unknown channel: ' . $channel
                    ];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال عبر البريد الإلكتروني
     */
    private function sendEmail($notification) {
        if (!MAIL_ENABLED) {
            return ['success' => false, 'error' => 'Email not enabled'];
        }
        
        try {
            $to = $notification['recipient']['email'] ?? ALERT_EMAIL;
            $subject = $notification['title'];
            $body = $this->buildEmailBody($notification);
            
            $headers = [
                'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_ADDRESS . '>',
                'Reply-To: ' . MAIL_FROM_ADDRESS,
                'X-Mailer: ' . APP_NAME . ' v' . APP_VERSION,
                'Content-Type: text/html; charset=UTF-8',
                'X-Priority: ' . $this->getEmailPriority($notification['priority'])
            ];
            
            $result = mail($to, $subject, $body, implode("\r\n", $headers));
            
            return [
                'success' => $result,
                'method' => 'email',
                'recipient' => $to,
                'error' => $result ? null : 'Failed to send email'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'method' => 'email',
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * بناء محتوى البريد الإلكتروني
     */
    private function buildEmailBody($notification) {
        $priority = $notification['priority'];
        $priorityColor = $this->getPriorityColor($priority);
        $priorityText = $this->getPriorityText($priority);
        
        return "
        <html dir='rtl'>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; direction: rtl; }
                .header { background: $priorityColor; color: white; padding: 20px; text-align: center; }
                .content { padding: 20px; }
                .footer { background: #f8f9fa; padding: 15px; text-align: center; font-size: 12px; color: #666; }
                .priority { display: inline-block; padding: 5px 10px; border-radius: 5px; color: white; background: $priorityColor; }
                .data-table { width: 100%; border-collapse: collapse; margin: 15px 0; }
                .data-table th, .data-table td { border: 1px solid #ddd; padding: 8px; text-align: right; }
                .data-table th { background: #f8f9fa; }
            </style>
        </head>
        <body>
            <div class='header'>
                <h2>" . $notification['title'] . "</h2>
                <span class='priority'>الأولوية: $priorityText</span>
            </div>
            
            <div class='content'>
                <p><strong>الرسالة:</strong></p>
                <p>" . $notification['body'] . "</p>
                
                <p><strong>التفاصيل:</strong></p>
                <table class='data-table'>
                    <tr><th>النوع</th><td>" . $notification['type'] . "</td></tr>
                    <tr><th>التوقيت</th><td>" . $notification['created_at'] . "</td></tr>
                    <tr><th>معرف التنبيه</th><td>" . $notification['id'] . "</td></tr>
                </table>
                
                " . $this->buildDataSection($notification['data']) . "
            </div>
            
            <div class='footer'>
                <p>هذا تنبيه تلقائي من نظام " . APP_NAME . " - يرجى عدم الرد على هذا البريد</p>
                <p>تم الإرسال في: " . date('Y-m-d H:i:s') . "</p>
            </div>
        </body>
        </html>
        ";
    }
    
    /**
     * بناء قسم البيانات
     */
    private function buildDataSection($data) {
        if (empty($data)) {
            return '';
        }
        
        $html = "<p><strong>بيانات إضافية:</strong></p><table class='data-table'>";
        
        foreach ($data as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            }
            
            $html .= "<tr><th>" . htmlspecialchars($key) . "</th><td>" . htmlspecialchars($value) . "</td></tr>";
        }
        
        $html .= "</table>";
        
        return $html;
    }
    
    /**
     * إرسال رسالة نصية (SMS)
     */
    private function sendSMS($notification) {
        // يمكن تكامل مع خدمات SMS مثل Twilio أو Nexmo
        return [
            'success' => false,
            'method' => 'sms',
            'error' => 'SMS service not implemented yet'
        ];
    }
    
    /**
     * إرسال Push Notification
     */
    private function sendPushNotification($notification) {
        // يمكن تكامل مع Firebase Cloud Messaging أو OneSignal
        return [
            'success' => false,
            'method' => 'push',
            'error' => 'Push notification service not implemented yet'
        ];
    }
    
    /**
     * إرسال عبر Webhook
     */
    private function sendWebhook($notification) {
        try {
            $webhookUrl = $this->getWebhookUrl();
            
            if (empty($webhookUrl)) {
                return [
                    'success' => false,
                    'method' => 'webhook',
                    'error' => 'Webhook URL not configured'
                ];
            }
            
            $payload = [
                'event' => 'notification',
                'type' => $notification['type'],
                'title' => $notification['title'],
                'body' => $notification['body'],
                'priority' => $notification['priority'],
                'data' => $notification['data'],
                'timestamp' => $notification['created_at'],
                'source' => APP_NAME . ' v' . APP_VERSION
            ];
            
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $webhookUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'User-Agent: ' . APP_NAME . '-Webhook/1.0'
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            
            if ($error) {
                return [
                    'success' => false,
                    'method' => 'webhook',
                    'error' => 'cURL error: ' . $error
                ];
            }
            
            $success = $httpCode >= 200 && $httpCode < 300;
            
            return [
                'success' => $success,
                'method' => 'webhook',
                'http_code' => $httpCode,
                'response' => $response,
                'error' => $success ? null : "HTTP $httpCode: $response"
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'method' => 'webhook',
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * فحص Rate Limiting
     */
    private function checkRateLimit($channel) {
        if (!isset($this->rateLimits[$channel]) || !$this->db) {
            return true;
        }
        
        try {
            $limit = $this->rateLimits[$channel]['limit'];
            $window = $this->rateLimits[$channel]['window'];
            
            $count = $this->db->selectOne("
                SELECT COUNT(*) as count
                FROM system_logs 
                WHERE component = 'NotificationService' 
                AND message LIKE ? 
                AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
            ", ["%sent via $channel%", $window])['count'];
            
            return $count < $limit;
            
        } catch (Exception $e) {
            logError('Rate limit check failed: ' . $e->getMessage());
            return true; // السماح في حالة الخطأ
        }
    }
    
    /**
     * حفظ التنبيه في قاعدة البيانات
     */
    private function saveToDatabase($notification) {
        if (!$this->db) return null;
        
        try {
            return $this->db->insert("
                INSERT INTO system_logs 
                (log_type, component, message, context, created_at) 
                VALUES ('info', 'NotificationService', ?, ?, NOW())
            ", [
                "Notification: {$notification['type']} - {$notification['title']}",
                json_encode($notification)
            ]);
            
        } catch (Exception $e) {
            logError('Failed to save notification to database: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * تحديث حالة التنبيه
     */
    private function updateNotificationStatus($notificationId, $status, $results) {
        if (!$this->db || !$notificationId) return;
        
        try {
            $this->db->execute("
                INSERT INTO system_logs 
                (log_type, component, message, context, created_at) 
                VALUES ('info', 'NotificationService', ?, ?, NOW())
            ", [
                "Notification status update: $status",
                json_encode([
                    'notification_id' => $notificationId,
                    'status' => $status,
                    'results' => $results
                ])
            ]);
            
        } catch (Exception $e) {
            logError('Failed to update notification status: ' . $e->getMessage());
        }
    }
    
    /**
     * تسجيل محاولة الإرسال
     */
    private function logNotificationAttempt($type, $status, $results) {
        $message = "Notification attempt: $type - Status: $status";
        
        foreach ($results as $channel => $result) {
            if ($result['success']) {
                $message .= " | $channel: SUCCESS";
            } else {
                $message .= " | $channel: FAILED ({$result['error']})";
            }
        }
        
        logMessage($message, 'INFO', 'notifications');
    }
    
    /**
     * الحصول على المستلم الافتراضي
     */
    private function getDefaultRecipient() {
        return [
            'email' => ALERT_EMAIL,
            'name' => 'مدير النظام',
            'role' => 'admin'
        ];
    }
    
    /**
     * الحصول على رابط Webhook
     */
    private function getWebhookUrl() {
        try {
            if ($this->db) {
                $result = $this->db->selectOne("
                    SELECT setting_value 
                    FROM settings 
                    WHERE setting_key = 'webhook_url'
                ");
                
                return $result ? $result['setting_value'] : '';
            }
        } catch (Exception $e) {
            logError('Failed to get webhook URL: ' . $e->getMessage());
        }
        
        return '';
    }
    
    /**
     * الحصول على أولوية البريد الإلكتروني
     */
    private function getEmailPriority($priority) {
        $priorities = [
            'low' => '5',
            'medium' => '3',
            'high' => '2',
            'critical' => '1'
        ];
        
        return $priorities[$priority] ?? '3';
    }
    
    /**
     * الحصول على لون الأولوية
     */
    private function getPriorityColor($priority) {
        $colors = [
            'low' => '#6B7280',      // رمادي
            'medium' => '#3B82F6',   // أزرق
            'high' => '#F59E0B',     // برتقالي
            'critical' => '#EF4444'  // أحمر
        ];
        
        return $colors[$priority] ?? '#6B7280';
    }
    
    /**
     * الحصول على نص الأولوية
     */
    private function getPriorityText($priority) {
        $texts = [
            'low' => 'منخفضة',
            'medium' => 'متوسطة',
            'high' => 'عالية',
            'critical' => 'حرجة'
        ];
        
        return $texts[$priority] ?? 'غير محدد';
    }
    
    /**
     * إرسال تنبيه سريع
     */
    public function quick($type, $message, $data = []) {
        return $this->send($type, array_merge($data, ['message' => $message]));
    }
    
    /**
     * إرسال تنبيه أمني
     */
    public function security($description, $ip = null, $severity = 'high') {
        return $this->send('security_alert', [
            'description' => $description,
            'ip' => $ip ?: getRealIP(),
            'severity' => $severity,
            'timestamp' => date('Y-m-d H:i:s')
        ], null, ['email', 'webhook']);
    }
    
    /**
     * إرسال تنبيه خطأ نظام
     */
    public function systemError($error, $context = []) {
        return $this->send('system_error', [
            'error_message' => $error,
            'context' => $context,
            'server' => $_SERVER['HTTP_HOST'] ?? 'unknown',
            'timestamp' => date('Y-m-d H:i:s')
        ], null, ['email', 'webhook']);
    }
    
    /**
     * إرسال تنبيه WhatsApp
     */
    public function whatsapp($event, $data = []) {
        $type = $event === 'connected' ? 'whatsapp_connected' : 'whatsapp_disconnected';
        
        return $this->send($type, $data, null, ['email', 'webhook']);
    }
    
    /**
     * إرسال تنبيه الحملة
     */
    public function campaign($status, $campaignData) {
        $type = $status === 'completed' ? 'campaign_completed' : 'campaign_failed';
        
        return $this->send($type, $campaignData, null, ['email', 'webhook']);
    }
    
    /**
     * إرسال تنبيه الحد اليومي
     */
    public function dailyLimit($limit, $current = null) {
        return $this->send('daily_limit_reached', [
            'limit' => $limit,
            'current' => $current,
            'percentage' => $current ? round(($current / $limit) * 100, 1) . '%' : '100%'
        ], null, ['email']);
    }
    
    /**
     * الحصول على سجل التنبيهات
     */
    public function getNotificationHistory($limit = 50, $type = null) {
        if (!$this->db) return [];
        
        try {
            $sql = "
                SELECT * FROM system_logs 
                WHERE component = 'NotificationService'
                " . ($type ? "AND message LIKE ?" : "") . "
                ORDER BY created_at DESC 
                LIMIT ?
            ";
            
            $params = $type ? ["%$type%", $limit] : [$limit];
            
            return $this->db->select($sql, $params);
            
        } catch (Exception $e) {
            logError('Failed to get notification history: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * الحصول على إحصائيات التنبيهات
     */
    public function getNotificationStats($days = 7) {
        if (!$this->db) return [];
        
        try {
            return $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_notifications,
                    COUNT(CASE WHEN message LIKE '%SUCCESS%' THEN 1 END) as successful,
                    COUNT(CASE WHEN message LIKE '%FAILED%' THEN 1 END) as failed,
                    COUNT(CASE WHEN message LIKE '%email%' THEN 1 END) as email_notifications,
                    COUNT(CASE WHEN message LIKE '%webhook%' THEN 1 END) as webhook_notifications,
                    COUNT(CASE WHEN message LIKE '%critical%' THEN 1 END) as critical_notifications
                FROM system_logs 
                WHERE component = 'NotificationService' 
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            ", [$days]) ?: [];
            
        } catch (Exception $e) {
            logError('Failed to get notification stats: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * تنظيف التنبيهات القديمة
     */
    public function cleanupOldNotifications($days = 30) {
        if (!$this->db) return 0;
        
        try {
            $deleted = $this->db->execute("
                DELETE FROM system_logs 
                WHERE component = 'NotificationService' 
                AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ", [$days]);
            
            if ($deleted > 0) {
                logMessage("Cleaned up $deleted old notifications", 'INFO', 'notifications');
            }
            
            return $deleted;
            
        } catch (Exception $e) {
            logError('Failed to cleanup old notifications: ' . $e->getMessage());
            return 0;
        }
    }
}

// إنشاء الكائن العام
global $notificationService;
if (!isset($notificationService)) {
    try {
        $notificationService = new NotificationService();
    } catch (Exception $e) {
        logError('Failed to initialize Notification Service: ' . $e->getMessage());
        $notificationService = null;
    }
}

/**
 * دوال مساعدة سريعة
 */

/**
 * إرسال تنبيه سريع
 */
function notify($type, $data = []) {
    global $notificationService;
    if ($notificationService) {
        return $notificationService->send($type, $data);
    }
    return false;
}

/**
 * إرسال تنبيه أمني
 */
function notifySecurity($description, $ip = null) {
    global $notificationService;
    if ($notificationService) {
        return $notificationService->security($description, $ip);
    }
    return false;
}

/**
 * إرسال تنبيه خطأ
 */
function notifyError($error, $context = []) {
    global $notificationService;
    if ($notificationService) {
        return $notificationService->systemError($error, $context);
    }
    return false;
}
?>