<?php
/**
 * =====================================================
 * WaSys - Message Service
 * =====================================================
 * خدمة إدارة الرسائل المتقدمة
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
require_once __DIR__ . '/../includes/WhatsAppManager.php';

/**
 * فئة خدمة الرسائل المتقدمة
 */
class MessageService {
    private $db;
    private $whatsapp;
    private $maxRetries;
    private $defaultDelay;
    private $batchSize;
    private $rateLimits;
    private $messageQueue;
    private $templates;
    
    public function __construct($database = null) {
        global $pdo, $whatsappManager;
        
        $this->db = $database ?: $pdo;
        $this->whatsapp = $whatsappManager;
        $this->maxRetries = MAX_RETRY_ATTEMPTS;
        $this->defaultDelay = DEFAULT_MESSAGE_DELAY;
        $this->batchSize = 50;
        $this->messageQueue = [];
        $this->templates = [];
        
        // حدود معدل الإرسال
        $this->rateLimits = [
            'per_minute' => MAX_MESSAGES_PER_MINUTE,
            'per_hour' => MAX_MESSAGES_PER_HOUR,
            'per_day' => MAX_MESSAGES_PER_DAY
        ];
        
        $this->loadTemplates();
    }
    
    /**
     * إرسال رسالة فردية
     */
    public function sendSingleMessage($phone, $message, $options = []) {
        try {
            // تنظيف وتحقق من البيانات
            $validationResult = $this->validateMessageData($phone, $message, $options);
            if (!$validationResult['valid']) {
                return $this->createErrorResponse($validationResult['message'], 'VALIDATION_ERROR');
            }
            
            $phone = $this->formatPhoneNumber($phone);
            $messageType = $options['type'] ?? 'text';
            $contactId = $options['contact_id'] ?? null;
            $templateId = $options['template_id'] ?? null;
            $priority = $options['priority'] ?? 'normal';
            $scheduledAt = $options['scheduled_at'] ?? null;
            
            // فحص معدل الإرسال
            $rateLimitCheck = $this->checkRateLimit();
            if (!$rateLimitCheck['allowed']) {
                return $this->createErrorResponse($rateLimitCheck['message'], 'RATE_LIMIT_EXCEEDED');
            }
            
            // معالجة الجدولة
            if ($scheduledAt) {
                return $this->scheduleMessage($phone, $message, $scheduledAt, $options);
            }
            
            // تسجيل الرسالة في قاعدة البيانات
            $messageId = $this->logMessageToDatabase([
                'phone' => $phone,
                'message' => $message,
                'type' => $messageType,
                'contact_id' => $contactId,
                'template_id' => $templateId,
                'priority' => $priority,
                'status' => 'pending'
            ]);
            
            if (!$messageId) {
                return $this->createErrorResponse('Failed to log message to database', 'DATABASE_ERROR');
            }
            
            // إرسال الرسالة
            $sendResult = $this->performMessageSend($messageId, $phone, $message, $messageType);
            
            if ($sendResult['success']) {
                // تحديث حالة الرسالة
                $this->updateMessageStatus($messageId, 'sent', null, $sendResult['whatsapp_id']);
                
                // تحديث الإحصائيات
                $this->updateStatistics('sent', $contactId);
                
                return $this->createSuccessResponse('Message sent successfully', [
                    'message_id' => $messageId,
                    'whatsapp_id' => $sendResult['whatsapp_id'],
                    'phone' => $phone,
                    'type' => $messageType,
                    'status' => 'sent',
                    'sent_at' => date('Y-m-d H:i:s')
                ]);
            } else {
                // تحديث حالة الفشل
                $this->updateMessageStatus($messageId, 'failed', $sendResult['error']);
                
                // جدولة إعادة المحاولة إذا أمكن
                if ($this->shouldRetry($sendResult['error'])) {
                    $this->scheduleRetry($messageId, $sendResult['error']);
                }
                
                return $this->createErrorResponse($sendResult['error'], 'SEND_FAILED');
            }
            
        } catch (Exception $e) {
            $this->logError('Send single message error: ' . $e->getMessage());
            return $this->createErrorResponse('Internal server error', 'INTERNAL_ERROR');
        }
    }
    
    /**
     * إرسال رسائل متعددة (دفعة واحدة)
     */
    public function sendBulkMessages($recipients, $message, $options = []) {
        try {
            $results = [
                'total' => count($recipients),
                'sent' => 0,
                'failed' => 0,
                'scheduled' => 0,
                'details' => [],
                'summary' => []
            ];
            
            // التحقق من الحد الأقصى للدفعة
            if (count($recipients) > $this->batchSize) {
                return $this->createErrorResponse("Batch size too large. Maximum {$this->batchSize} recipients per batch", 'BATCH_SIZE_EXCEEDED');
            }
            
            $delay = $options['delay'] ?? $this->defaultDelay;
            $useTemplate = $options['use_template'] ?? false;
            $templateId = $options['template_id'] ?? null;
            $campaignId = $options['campaign_id'] ?? null;
            
            // معالجة القوالب
            if ($useTemplate && $templateId) {
                $template = $this->getTemplate($templateId);
                if (!$template) {
                    return $this->createErrorResponse('Template not found', 'TEMPLATE_NOT_FOUND');
                }
            }
            
            $batchStartTime = microtime(true);
            
            foreach ($recipients as $index => $recipient) {
                try {
                    // إعداد بيانات الرسالة
                    $recipientPhone = is_array($recipient) ? $recipient['phone'] : $recipient;
                    $recipientName = is_array($recipient) ? ($recipient['name'] ?? '') : '';
                    $contactId = is_array($recipient) ? ($recipient['contact_id'] ?? null) : null;
                    
                    // تخصيص الرسالة بالقالب
                    $personalizedMessage = $message;
                    if ($useTemplate && $template) {
                        $personalizedMessage = $this->personalizeMessage($template['content'], [
                            'name' => $recipientName,
                            'phone' => $recipientPhone
                        ]);
                    }
                    
                    // إعداد خيارات الإرسال
                    $sendOptions = array_merge($options, [
                        'contact_id' => $contactId,
                        'campaign_id' => $campaignId,
                        'template_id' => $templateId,
                        'bulk_index' => $index,
                        'bulk_total' => count($recipients)
                    ]);
                    
                    // إرسال الرسالة
                    $sendResult = $this->sendSingleMessage($recipientPhone, $personalizedMessage, $sendOptions);
                    
                    if ($sendResult['success']) {
                        $results['sent']++;
                        $results['details'][] = [
                            'phone' => $recipientPhone,
                            'name' => $recipientName,
                            'status' => 'sent',
                            'message_id' => $sendResult['data']['message_id'] ?? null
                        ];
                    } else {
                        $results['failed']++;
                        $results['details'][] = [
                            'phone' => $recipientPhone,
                            'name' => $recipientName,
                            'status' => 'failed',
                            'error' => $sendResult['message']
                        ];
                    }
                    
                    // تأخير بين الرسائل لتجنب حظر الواتساب
                    if ($index < count($recipients) - 1) {
                        sleep($delay);
                    }
                    
                } catch (Exception $e) {
                    $results['failed']++;
                    $results['details'][] = [
                        'phone' => $recipientPhone ?? 'unknown',
                        'name' => $recipientName ?? '',
                        'status' => 'failed',
                        'error' => $e->getMessage()
                    ];
                }
            }
            
            $batchDuration = round(microtime(true) - $batchStartTime, 2);
            
            // إنشاء ملخص النتائج
            $results['summary'] = [
                'success_rate' => $results['total'] > 0 ? round(($results['sent'] / $results['total']) * 100, 2) : 0,
                'total_duration' => $batchDuration,
                'avg_time_per_message' => $results['total'] > 0 ? round($batchDuration / $results['total'], 2) : 0,
                'messages_per_minute' => round((60 / ($batchDuration / $results['total'])), 2)
            ];
            
            // تسجيل الدفعة
            $this->logBulkOperation($results, $campaignId);
            
            return $this->createSuccessResponse('Bulk messages processed', $results);
            
        } catch (Exception $e) {
            $this->logError('Send bulk messages error: ' . $e->getMessage());
            return $this->createErrorResponse('Bulk send failed', 'BULK_SEND_ERROR');
        }
    }
    
    /**
     * جدولة رسالة للإرسال المؤجل
     */
    public function scheduleMessage($phone, $message, $scheduledAt, $options = []) {
        try {
            // التحقق من صحة وقت الجدولة
            $scheduleTime = strtotime($scheduledAt);
            if (!$scheduleTime || $scheduleTime <= time()) {
                return $this->createErrorResponse('Invalid schedule time', 'INVALID_SCHEDULE_TIME');
            }
            
            if ($scheduleTime > strtotime('+30 days')) {
                return $this->createErrorResponse('Schedule time too far in future (max 30 days)', 'SCHEDULE_TIME_TOO_FAR');
            }
            
            $phone = $this->formatPhoneNumber($phone);
            $messageType = $options['type'] ?? 'text';
            $contactId = $options['contact_id'] ?? null;
            $campaignId = $options['campaign_id'] ?? null;
            $templateId = $options['template_id'] ?? null;
            $priority = $options['priority'] ?? 'normal';
            
            // حفظ الرسالة المجدولة
            $scheduleId = $this->db->insert("
                INSERT INTO scheduled_messages 
                (phone, message, message_type, contact_id, campaign_id, template_id, priority, scheduled_at, status, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
            ", [
                $phone, $message, $messageType, $contactId, 
                $campaignId, $templateId, $priority, date('Y-m-d H:i:s', $scheduleTime)
            ]);
            
            if ($scheduleId) {
                return $this->createSuccessResponse('Message scheduled successfully', [
                    'schedule_id' => $scheduleId,
                    'phone' => $phone,
                    'scheduled_at' => date('Y-m-d H:i:s', $scheduleTime),
                    'status' => 'scheduled',
                    'time_until_send' => $this->getTimeUntilSend($scheduleTime)
                ]);
            } else {
                return $this->createErrorResponse('Failed to schedule message', 'SCHEDULE_FAILED');
            }
            
        } catch (Exception $e) {
            $this->logError('Schedule message error: ' . $e->getMessage());
            return $this->createErrorResponse('Failed to schedule message', 'INTERNAL_ERROR');
        }
    }
    
    /**
     * معالجة الرسائل المجدولة
     */
    public function processScheduledMessages() {
        try {
            $processedCount = 0;
            $failedCount = 0;
            
            // الحصول على الرسائل المستحقة للإرسال
            $dueMessages = $this->db->select("
                SELECT * FROM scheduled_messages 
                WHERE status = 'pending' 
                AND scheduled_at <= NOW() 
                ORDER BY priority DESC, scheduled_at ASC 
                LIMIT ?
            ", [$this->batchSize]);
            
            foreach ($dueMessages as $scheduledMessage) {
                try {
                    // إرسال الرسالة
                    $sendResult = $this->sendSingleMessage($scheduledMessage['phone'], $scheduledMessage['message'], [
                        'type' => $scheduledMessage['message_type'],
                        'contact_id' => $scheduledMessage['contact_id'],
                        'campaign_id' => $scheduledMessage['campaign_id'],
                        'template_id' => $scheduledMessage['template_id'],
                        'priority' => $scheduledMessage['priority']
                    ]);
                    
                    if ($sendResult['success']) {
                        // تحديث حالة الرسالة المجدولة
                        $this->db->execute("
                            UPDATE scheduled_messages 
                            SET status = 'sent', sent_at = NOW(), updated_at = NOW() 
                            WHERE id = ?
                        ", [$scheduledMessage['id']]);
                        
                        $processedCount++;
                    } else {
                        // تحديث حالة الفشل
                        $retryCount = $scheduledMessage['retry_count'] + 1;
                        $maxRetries = $scheduledMessage['max_retries'];
                        
                        if ($retryCount < $maxRetries) {
                            // جدولة إعادة المحاولة
                            $nextRetry = date('Y-m-d H:i:s', time() + (60 * pow(2, $retryCount))); // Exponential backoff
                            
                            $this->db->execute("
                                UPDATE scheduled_messages 
                                SET retry_count = ?, scheduled_at = ?, error_message = ?, updated_at = NOW() 
                                WHERE id = ?
                            ", [$retryCount, $nextRetry, $sendResult['message'], $scheduledMessage['id']]);
                        } else {
                            // فشل نهائي
                            $this->db->execute("
                                UPDATE scheduled_messages 
                                SET status = 'failed', error_message = ?, updated_at = NOW() 
                                WHERE id = ?
                            ", [$sendResult['message'], $scheduledMessage['id']]);
                            
                            $failedCount++;
                        }
                    }
                    
                    // تأخير قصير بين الرسائل
                    usleep(500000); // 0.5 ثانية
                    
                } catch (Exception $e) {
                    $this->logError('Process scheduled message error: ' . $e->getMessage());
                    $failedCount++;
                }
            }
            
            return [
                'processed' => $processedCount,
                'failed' => $failedCount,
                'remaining' => $this->getScheduledMessagesCount()
            ];
            
        } catch (Exception $e) {
            $this->logError('Process scheduled messages error: ' . $e->getMessage());
            return [
                'processed' => 0,
                'failed' => 0,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * الحصول على حالة الرسالة
     */
    public function getMessageStatus($messageId) {
        try {
            $message = $this->db->selectOne("
                SELECT 
                    sm.*,
                    c.name as contact_name,
                    c.email as contact_email,
                    t.name as template_name
                FROM sent_messages sm
                LEFT JOIN contacts c ON sm.contact_id = c.id
                LEFT JOIN message_templates t ON sm.template_id = t.id
                WHERE sm.id = ?
            ", [$messageId]);
            
            if (!$message) {
                return $this->createErrorResponse('Message not found', 'MESSAGE_NOT_FOUND');
            }
            
            // إضافة معلومات إضافية
            $message['delivery_time'] = null;
            $message['read_time'] = null;
            
            if ($message['sent_at'] && $message['delivered_at']) {
                $message['delivery_time'] = strtotime($message['delivered_at']) - strtotime($message['sent_at']);
            }
            
            if ($message['delivered_at'] && $message['read_at']) {
                $message['read_time'] = strtotime($message['read_at']) - strtotime($message['delivered_at']);
            }
            
            return $this->createSuccessResponse('Message status retrieved', $message);
            
        } catch (Exception $e) {
            $this->logError('Get message status error: ' . $e->getMessage());
            return $this->createErrorResponse('Failed to get message status', 'INTERNAL_ERROR');
        }
    }
    
    /**
     * الحصول على سجل الرسائل
     */
    public function getMessageHistory($filters = []) {
        try {
            $whereConditions = [];
            $params = [];
            
            // تطبيق الفلاتر
            if (!empty($filters['phone'])) {
                $whereConditions[] = "sm.phone LIKE ?";
                $params[] = '%' . $filters['phone'] . '%';
            }
            
            if (!empty($filters['status'])) {
                $whereConditions[] = "sm.status = ?";
                $params[] = $filters['status'];
            }
            
            if (!empty($filters['date_from'])) {
                $whereConditions[] = "DATE(sm.created_at) >= ?";
                $params[] = $filters['date_from'];
            }
            
            if (!empty($filters['date_to'])) {
                $whereConditions[] = "DATE(sm.created_at) <= ?";
                $params[] = $filters['date_to'];
            }
            
            if (!empty($filters['campaign_id'])) {
                $whereConditions[] = "sm.campaign_id = ?";
                $params[] = $filters['campaign_id'];
            }
            
            $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
            
            // الحصول على النتائج
            $page = max(1, (int)($filters['page'] ?? 1));
            $limit = min(100, max(10, (int)($filters['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;
            
            $messages = $this->db->select("
                SELECT 
                    sm.*,
                    c.name as contact_name,
                    t.name as template_name
                FROM sent_messages sm
                LEFT JOIN contacts c ON sm.contact_id = c.id
                LEFT JOIN message_templates t ON sm.template_id = t.id
                $whereClause
                ORDER BY sm.created_at DESC
                LIMIT ? OFFSET ?
            ", array_merge($params, [$limit, $offset]));
            
            // حساب العدد الإجمالي
            $totalCount = $this->db->selectOne("
                SELECT COUNT(*) as total 
                FROM sent_messages sm 
                $whereClause
            ", $params)['total'];
            
            return $this->createSuccessResponse('Message history retrieved', [
                'messages' => $messages,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => (int)$totalCount,
                    'total_pages' => ceil($totalCount / $limit)
                ],
                'filters' => $filters
            ]);
            
        } catch (Exception $e) {
            $this->logError('Get message history error: ' . $e->getMessage());
            return $this->createErrorResponse('Failed to get message history', 'INTERNAL_ERROR');
        }
    }
    
    /**
     * إعادة إرسال رسالة فاشلة
     */
    public function retryFailedMessage($messageId) {
        try {
            $message = $this->db->selectOne("
                SELECT * FROM sent_messages 
                WHERE id = ? AND status = 'failed'
            ", [$messageId]);
            
            if (!$message) {
                return $this->createErrorResponse('Failed message not found', 'MESSAGE_NOT_FOUND');
            }
            
            // فحص عدد محاولات الإعادة
            if ($message['retry_count'] >= $this->maxRetries) {
                return $this->createErrorResponse('Maximum retry attempts exceeded', 'MAX_RETRIES_EXCEEDED');
            }
            
            // إعادة تعيين حالة الرسالة
            $this->db->execute("
                UPDATE sent_messages 
                SET status = 'pending', retry_count = retry_count + 1, updated_at = NOW() 
                WHERE id = ?
            ", [$messageId]);
            
            // محاولة الإرسال مرة أخرى
            $sendResult = $this->performMessageSend(
                $messageId, 
                $message['phone'], 
                $message['message'], 
                $message['message_type']
            );
            
            if ($sendResult['success']) {
                $this->updateMessageStatus($messageId, 'sent', null, $sendResult['whatsapp_id']);
                return $this->createSuccessResponse('Message resent successfully', [
                    'message_id' => $messageId,
                    'whatsapp_id' => $sendResult['whatsapp_id'],
                    'retry_count' => $message['retry_count'] + 1
                ]);
            } else {
                $this->updateMessageStatus($messageId, 'failed', $sendResult['error']);
                return $this->createErrorResponse($sendResult['error'], 'RETRY_FAILED');
            }
            
        } catch (Exception $e) {
            $this->logError('Retry failed message error: ' . $e->getMessage());
            return $this->createErrorResponse('Failed to retry message', 'INTERNAL_ERROR');
        }
    }
    
    /**
     * إلغاء رسالة مجدولة
     */
    public function cancelScheduledMessage($scheduleId) {
        try {
            $scheduledMessage = $this->db->selectOne("
                SELECT * FROM scheduled_messages 
                WHERE id = ? AND status = 'pending'
            ", [$scheduleId]);
            
            if (!$scheduledMessage) {
                return $this->createErrorResponse('Scheduled message not found or already processed', 'MESSAGE_NOT_FOUND');
            }
            
            // إلغاء الرسالة
            $this->db->execute("
                UPDATE scheduled_messages 
                SET status = 'cancelled', updated_at = NOW() 
                WHERE id = ?
            ", [$scheduleId]);
            
            return $this->createSuccessResponse('Scheduled message cancelled successfully', [
                'schedule_id' => $scheduleId,
                'phone' => $scheduledMessage['phone'],
                'was_scheduled_for' => $scheduledMessage['scheduled_at']
            ]);
            
        } catch (Exception $e) {
            $this->logError('Cancel scheduled message error: ' . $e->getMessage());
            return $this->createErrorResponse('Failed to cancel scheduled message', 'INTERNAL_ERROR');
        }
    }
    
    /**
     * الحصول على إحصائيات الرسائل
     */
    public function getMessageStatistics($period = 'today') {
        try {
            $dateCondition = $this->getDateCondition($period);
            
            $stats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_messages,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_messages,
                    COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered_messages,
                    COUNT(CASE WHEN status = 'read' THEN 1 END) as read_messages,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_messages,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_messages,
                    AVG(CASE WHEN processing_time IS NOT NULL THEN processing_time END) as avg_processing_time,
                    COUNT(DISTINCT phone) as unique_recipients,
                    COUNT(DISTINCT contact_id) as unique_contacts
                FROM sent_messages 
                WHERE $dateCondition
            ");
            
            // حساب معدلات النجاح
            $total = $stats['total_messages'] ?: 1;
            $stats['success_rate'] = round(($stats['sent_messages'] / $total) * 100, 2);
            $stats['delivery_rate'] = round(($stats['delivered_messages'] / $total) * 100, 2);
            $stats['read_rate'] = round(($stats['read_messages'] / $total) * 100, 2);
            $stats['failure_rate'] = round(($stats['failed_messages'] / $total) * 100, 2);
            
            // إحصائيات الرسائل المجدولة
            $scheduledStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_scheduled,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_scheduled,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_scheduled,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_scheduled,
                    COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_scheduled
                FROM scheduled_messages 
                WHERE $dateCondition
            ");
            
            return $this->createSuccessResponse('Message statistics retrieved', [
                'period' => $period,
                'sent_messages' => $stats,
                'scheduled_messages' => $scheduledStats,
                'summary' => [
                    'total_activity' => $stats['total_messages'] + $scheduledStats['total_scheduled'],
                    'overall_success_rate' => $stats['success_rate'],
                    'avg_processing_time' => round($stats['avg_processing_time'] ?? 0, 3)
                ]
            ]);
            
        } catch (Exception $e) {
            $this->logError('Get message statistics error: ' . $e->getMessage());
            return $this->createErrorResponse('Failed to get message statistics', 'INTERNAL_ERROR');
        }
    }
    
    /**
     * دوال مساعدة خاصة
     */
    
    private function validateMessageData($phone, $message, $options) {
        if (empty($phone)) {
            return ['valid' => false, 'message' => 'Phone number is required'];
        }
        
        if (empty($message)) {
            return ['valid' => false, 'message' => 'Message content is required'];
        }
        
        if (mb_strlen($message) > MAX_MESSAGE_LENGTH) {
            return ['valid' => false, 'message' => 'Message too long (max ' . MAX_MESSAGE_LENGTH . ' characters)'];
        }
        
        if (!$this->isValidPhoneNumber($phone)) {
            return ['valid' => false, 'message' => 'Invalid phone number format'];
        }
        
        return ['valid' => true];
    }
    
    private function formatPhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        if (strlen($phone) == 10) {
            $phone = '20' . $phone;
        } elseif (strlen($phone) == 11 && substr($phone, 0, 1) == '0') {
            $phone = '2' . $phone;
        }
        
        return $phone;
    }
    
    private function isValidPhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        return strlen($phone) >= 10 && strlen($phone) <= 15;
    }
    
    private function checkRateLimit() {
        if (!$this->db) {
            return ['allowed' => true];
        }
        
        try {
            // فحص الحد اليومي
            $dailyCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE DATE(created_at) = CURDATE() 
                AND status IN ('sent', 'delivered')
            ")['count'];
            
            if ($dailyCount >= $this->rateLimits['per_day']) {
                return [
                    'allowed' => false,
                    'message' => "Daily limit reached ({$dailyCount}/{$this->rateLimits['per_day']})"
                ];
            }
            
            // فحص الحد الساعي
            $hourlyCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) 
                AND status IN ('sent', 'delivered')
            ")['count'];
            
            if ($hourlyCount >= $this->rateLimits['per_hour']) {
                return [
                    'allowed' => false,
                    'message' => "Hourly limit reached ({$hourlyCount}/{$this->rateLimits['per_hour']})"
                ];
            }
            
            return ['allowed' => true];
            
        } catch (Exception $e) {
            return ['allowed' => true]; // السماح في حالة الخطأ
        }
    }
    
    private function performMessageSend($messageId, $phone, $message, $type) {
        if (!$this->whatsapp) {
            return [
                'success' => false,
                'error' => 'WhatsApp service not available'
            ];
        }
        
        $result = $this->whatsapp->sendMessage($phone, $message, $type);
        
        return [
            'success' => $result['success'] ?? false,
            'whatsapp_id' => $result['message_id'] ?? null,
            'error' => $result['message'] ?? 'Unknown error'
        ];
    }
    
    private function logMessageToDatabase($data) {
        if (!$this->db) return false;
        
        try {
            return $this->db->insert("
                INSERT INTO sent_messages 
                (contact_id, phone, message, message_type, template_id, campaign_id, priority, status, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ", [
                $data['contact_id'], $data['phone'], $data['message'], 
                $data['type'], $data['template_id'], $data['campaign_id'] ?? null,
                $data['priority'], $data['status']
            ]);
        } catch (Exception $e) {
            $this->logError('Log message to database error: ' . $e->getMessage());
            return false;
        }
    }
    
    private function updateMessageStatus($messageId, $status, $error = null, $whatsappId = null) {
        if (!$this->db) return false;
        
        try {
            $sql = "UPDATE sent_messages SET status = ?, updated_at = NOW()";
            $params = [$status];
            
            if ($error) {
                $sql .= ", error_message = ?";
                $params[] = $error;
            }
            
            if ($whatsappId) {
                $sql .= ", whatsapp_message_id = ?";
                $params[] = $whatsappId;
            }
            
            if ($status === 'sent') {
                $sql .= ", sent_at = NOW()";
            }
            
            $sql .= " WHERE id = ?";
            $params[] = $messageId;
            
            return $this->db->execute($sql, $params);
        } catch (Exception $e) {
            $this->logError('Update message status error: ' . $e->getMessage());
            return false;
        }
    }
    
    private function updateStatistics($type, $contactId = null) {
        if (!$this->db) return;
        
        try {
            // تحديث الإحصائيات اليومية
            $field = $type === 'sent' ? 'messages_sent' : 'messages_failed';
            
            $this->db->execute("
                INSERT INTO daily_stats (date, $field) 
                VALUES (CURDATE(), 1)
                ON DUPLICATE KEY UPDATE $field = $field + 1
            ");
            
            // تحديث عداد التفاعل مع جهة الاتصال
            if ($contactId && $type === 'sent') {
                $this->db->execute("
                    UPDATE contacts 
                    SET last_interaction = NOW(), interaction_count = interaction_count + 1 
                    WHERE id = ?
                ", [$contactId]);
            }
        } catch (Exception $e) {
            $this->logError('Update statistics error: ' . $e->getMessage());
        }
    }
    
    private function loadTemplates() {
        if (!$this->db) return;
        
        try {
            $templates = $this->db->select("
                SELECT * FROM message_templates 
                WHERE is_active = 1 
                ORDER BY name ASC
            ");
            
            foreach ($templates as $template) {
                $this->templates[$template['id']] = $template;
            }
        } catch (Exception $e) {
            $this->logError('Load templates error: ' . $e->getMessage());
        }
    }
    
    private function getTemplate($templateId) {
        return $this->templates[$templateId] ?? null;
    }
    
    private function personalizeMessage($template, $variables) {
        $message = $template;
        
        foreach ($variables as $key => $value) {
            $message = str_replace('{' . $key . '}', $value, $message);
        }
        
        return $message;
    }
    
    private function shouldRetry($error) {
        $retryableErrors = [
            'connection timeout',
            'network error',
            'temporary failure',
            'service unavailable'
        ];
        
        foreach ($retryableErrors as $retryableError) {
            if (stripos($error, $retryableError) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    private function scheduleRetry($messageId, $error) {
        if (!$this->db) return;
        
        try {
            $retryAt = date('Y-m-d H:i:s', time() + 300); // إعادة المحاولة بعد 5 دقائق
            
            $this->db->execute("
                INSERT INTO scheduled_messages 
                (phone, message, message_type, contact_id, scheduled_at, status, created_at)
                SELECT phone, message, message_type, contact_id, ?, 'pending', NOW()
                FROM sent_messages WHERE id = ?
            ", [$retryAt, $messageId]);
        } catch (Exception $e) {
            $this->logError('Schedule retry error: ' . $e->getMessage());
        }
    }
    
    private function getTimeUntilSend($scheduleTime) {
        $diff = $scheduleTime - time();
        
        if ($diff < 60) {
            return $diff . ' seconds';
        } elseif ($diff < 3600) {
            return round($diff / 60) . ' minutes';
        } elseif ($diff < 86400) {
            return round($diff / 3600) . ' hours';
        } else {
            return round($diff / 86400) . ' days';
        }
    }
    
    private function getScheduledMessagesCount() {
        if (!$this->db) return 0;
        
        try {
            return $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM scheduled_messages 
                WHERE status = 'pending'
            ")['count'];
        } catch (Exception $e) {
            return 0;
        }
    }
    
    private function logBulkOperation($results, $campaignId = null) {
        if (!$this->db) return;
        
        try {
            $this->db->execute("
                INSERT INTO activity_log (action, description, created_at) 
                VALUES ('bulk_message_send', ?, NOW())
            ", [
                "Bulk send completed: {$results['sent']} sent, {$results['failed']} failed"
            ]);
        } catch (Exception $e) {
            $this->logError('Log bulk operation error: ' . $e->getMessage());
        }
    }
    
    private function getDateCondition($period) {
        switch ($period) {
            case 'today':
                return "DATE(created_at) = CURDATE()";
            case 'yesterday':
                return "DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
            case 'week':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case 'month':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
            case 'year':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
            default:
                return "DATE(created_at) = CURDATE()";
        }
    }
    
    private function createSuccessResponse($message, $data = null) {
        $response = [
            'success' => true,
            'message' => $message,
            'timestamp' => date('Y-m-d H:i:s')
        ];
        
        if ($data !== null) {
            $response['data'] = $data;
        }
        
        return $response;
    }
    
    private function createErrorResponse($message, $code = 'UNKNOWN_ERROR') {
        return [
            'success' => false,
            'message' => $message,
            'error_code' => $code,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }
    
    private function logError($message) {
        if (function_exists('logError')) {
            logError('MessageService: ' . $message);
        } else {
            error_log('[' . date('Y-m-d H:i:s') . '] MessageService Error: ' . $message);
        }
    }
}
?>