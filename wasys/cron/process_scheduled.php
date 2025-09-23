<?php
/**
 * =====================================================
 * WaSys - Scheduled Messages Processor
 * =====================================================
 * معالج الرسائل المجدولة التلقائي
 * يعمل كل دقيقة لمعالجة الرسائل المستحقة للإرسال
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * @license MIT
 * =====================================================
 */

// منع الوصول المباشر من المتصفح
if (php_sapi_name() !== 'cli' && !defined('CRON_EXECUTION')) {
    die('This script can only be run from command line or cron job');
}

// تعيين المسار الأساسي
define('BASE_PATH', dirname(__DIR__));
define('WASYS_ACCESS', true);

// تضمين الملفات المطلوبة
require_once BASE_PATH . '/config/config.php';
require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/includes/WhatsAppManager.php';

/**
 * فئة معالج الرسائل المجدولة
 */
class ScheduledMessageProcessor {
    private $db;
    private $whatsapp;
    private $startTime;
    private $processedCount = 0;
    private $failedCount = 0;
    private $maxProcessingTime = 300; // 5 دقائق
    private $batchSize = 10; // عدد الرسائل في المجموعة الواحدة
    
    public function __construct() {
        global $pdo, $whatsappManager;
        $this->db = $pdo;
        $this->whatsapp = $whatsappManager;
        $this->startTime = time();
        
        if (!$this->db) {
            throw new Exception('Database connection failed');
        }
        
        if (!$this->whatsapp) {
            throw new Exception('WhatsApp Manager not available');
        }
        
        $this->logMessage('Scheduled Message Processor started');
    }
    
    /**
     * تشغيل معالج الرسائل المجدولة
     */
    public function run() {
        try {
            // التحقق من حالة الواتساب
            $status = $this->whatsapp->getConnectionStatus();
            if (!$status['is_connected']) {
                $this->logMessage('WhatsApp not connected. Skipping scheduled messages processing.', 'WARNING');
                return false;
            }
            
            // معالجة الرسائل المجدولة
            $this->processScheduledMessages();
            
            // تنظيف الرسائل القديمة
            $this->cleanupOldMessages();
            
            // تحديث الإحصائيات
            $this->updateStats();
            
            $this->logMessage("Processing completed. Processed: {$this->processedCount}, Failed: {$this->failedCount}");
            
            return true;
            
        } catch (Exception $e) {
            $this->logError('Scheduled processor error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * معالجة الرسائل المجدولة المستحقة
     */
    private function processScheduledMessages() {
        $this->logMessage('Starting scheduled messages processing...');
        
        while (time() - $this->startTime < $this->maxProcessingTime) {
            // الحصول على الرسائل المستحقة
            $messages = $this->getPendingMessages();
            
            if (empty($messages)) {
                $this->logMessage('No pending scheduled messages found');
                break;
            }
            
            foreach ($messages as $message) {
                try {
                    // التحقق من الوقت المتبقي
                    if (time() - $this->startTime >= $this->maxProcessingTime) {
                        $this->logMessage('Processing time limit reached. Stopping.');
                        break 2;
                    }
                    
                    // إرسال الرسالة
                    $result = $this->sendScheduledMessage($message);
                    
                    if ($result) {
                        $this->processedCount++;
                        $this->updateMessageStatus($message['id'], 'sent');
                        $this->logMessage("Message {$message['id']} sent successfully to {$message['phone']}");
                    } else {
                        $this->failedCount++;
                        $this->handleFailedMessage($message);
                    }
                    
                    // تأخير بين الرسائل لتجنب الحظر
                    sleep(DEFAULT_MESSAGE_DELAY);
                    
                } catch (Exception $e) {
                    $this->failedCount++;
                    $this->logError("Error processing message {$message['id']}: " . $e->getMessage());
                    $this->updateMessageStatus($message['id'], 'failed', $e->getMessage());
                }
            }
            
            // تأخير بين المجموعات
            if (count($messages) == $this->batchSize) {
                sleep(2);
            }
        }
    }
    
    /**
     * الحصول على الرسائل المجدولة المستحقة للإرسال
     */
    private function getPendingMessages() {
        try {
            $stmt = $this->db->prepare("
                SELECT sm.*, c.name as contact_name
                FROM scheduled_messages sm
                LEFT JOIN contacts c ON sm.contact_id = c.id
                WHERE sm.status = 'pending' 
                AND sm.scheduled_at <= NOW()
                AND sm.retry_count < sm.max_retries
                ORDER BY sm.priority DESC, sm.scheduled_at ASC
                LIMIT ?
            ");
            
            $stmt->execute([$this->batchSize]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $this->logError('Failed to get pending messages: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * إرسال رسالة مجدولة
     */
    private function sendScheduledMessage($message) {
        try {
            // التحقق من حدود الإرسال
            if (!$this->checkSendingLimits()) {
                $this->logMessage('Sending limits reached. Postponing message.', 'WARNING');
                $this->postponeMessage($message['id']);
                return false;
            }
            
            // إرسال الرسالة
            $result = $this->whatsapp->sendMessage(
                $message['phone'],
                $message['message'],
                $message['message_type'],
                $message['contact_id']
            );
            
            if ($result['success']) {
                // تسجيل نجاح الإرسال
                $this->recordSuccessfulSend($message, $result['message_id']);
                return true;
            } else {
                $this->logError("Failed to send message {$message['id']}: " . $result['message']);
                return false;
            }
            
        } catch (Exception $e) {
            $this->logError("Send error for message {$message['id']}: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تحديث حالة الرسالة
     */
    private function updateMessageStatus($messageId, $status, $errorMessage = null) {
        try {
            $sql = "UPDATE scheduled_messages SET status = ?, updated_at = NOW()";
            $params = [$status];
            
            if ($status === 'sent') {
                $sql .= ", sent_at = NOW()";
            } elseif ($status === 'failed') {
                $sql .= ", retry_count = retry_count + 1";
                if ($errorMessage) {
                    $sql .= ", error_message = ?";
                    $params[] = $errorMessage;
                }
            }
            
            $sql .= " WHERE id = ?";
            $params[] = $messageId;
            
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            
        } catch (Exception $e) {
            $this->logError('Failed to update message status: ' . $e->getMessage());
        }
    }
    
    /**
     * معالجة الرسالة الفاشلة
     */
    private function handleFailedMessage($message) {
        $retryCount = $message['retry_count'] + 1;
        
        if ($retryCount >= $message['max_retries']) {
            // وصل للحد الأقصى من المحاولات
            $this->updateMessageStatus($message['id'], 'failed', 'Max retries reached');
            $this->logMessage("Message {$message['id']} failed permanently after {$retryCount} attempts");
        } else {
            // جدولة إعادة المحاولة
            $nextRetryTime = date('Y-m-d H:i:s', strtotime("+5 minutes"));
            $this->rescheduleMessage($message['id'], $nextRetryTime);
            $this->logMessage("Message {$message['id']} rescheduled for retry at {$nextRetryTime}");
        }
    }
    
    /**
     * إعادة جدولة الرسالة
     */
    private function rescheduleMessage($messageId, $newTime) {
        try {
            $stmt = $this->db->prepare("
                UPDATE scheduled_messages 
                SET scheduled_at = ?, retry_count = retry_count + 1, updated_at = NOW() 
                WHERE id = ?
            ");
            $stmt->execute([$newTime, $messageId]);
            
        } catch (Exception $e) {
            $this->logError('Failed to reschedule message: ' . $e->getMessage());
        }
    }
    
    /**
     * تأجيل الرسالة
     */
    private function postponeMessage($messageId) {
        $newTime = date('Y-m-d H:i:s', strtotime("+15 minutes"));
        $this->rescheduleMessage($messageId, $newTime);
    }
    
    /**
     * تسجيل الإرسال الناجح
     */
    private function recordSuccessfulSend($message, $whatsappMessageId) {
        try {
            // تسجيل في جدول الرسائل المرسلة
            $stmt = $this->db->prepare("
                INSERT INTO sent_messages 
                (contact_id, phone, message, message_type, status, whatsapp_message_id, sent_at, created_at) 
                VALUES (?, ?, ?, ?, 'sent', ?, NOW(), ?)
            ");
            
            $stmt->execute([
                $message['contact_id'],
                $message['phone'],
                $message['message'],
                $message['message_type'],
                $whatsappMessageId,
                $message['created_at']
            ]);
            
            // تحديث إحصائيات اليوم
            $this->updateDailyStats();
            
        } catch (Exception $e) {
            $this->logError('Failed to record successful send: ' . $e->getMessage());
        }
    }
    
    /**
     * التحقق من حدود الإرسال
     */
    private function checkSendingLimits() {
        try {
            // فحص الحد اليومي
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE DATE(sent_at) = CURDATE() 
                AND status IN ('sent', 'delivered')
            ");
            $stmt->execute();
            $dailyCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
            
            if ($dailyCount >= MAX_MESSAGES_PER_DAY) {
                return false;
            }
            
            // فحص الحد الساعي
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE sent_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) 
                AND status IN ('sent', 'delivered')
            ");
            $stmt->execute();
            $hourlyCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
            
            if ($hourlyCount >= MAX_MESSAGES_PER_HOUR) {
                return false;
            }
            
            return true;
            
        } catch (Exception $e) {
            $this->logError('Failed to check sending limits: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تنظيف الرسائل القديمة
     */
    private function cleanupOldMessages() {
        try {
            // حذف الرسائل المجدولة القديمة (أكثر من 7 أيام)
            $stmt = $this->db->prepare("
                DELETE FROM scheduled_messages 
                WHERE status IN ('sent', 'failed', 'canceled') 
                AND updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
            ");
            $stmt->execute();
            $deletedCount = $stmt->rowCount();
            
            if ($deletedCount > 0) {
                $this->logMessage("Cleaned up {$deletedCount} old scheduled messages");
            }
            
        } catch (Exception $e) {
            $this->logError('Cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تحديث الإحصائيات اليومية
     */
    private function updateDailyStats() {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO daily_stats (date, messages_sent) 
                VALUES (CURDATE(), 1)
                ON DUPLICATE KEY UPDATE messages_sent = messages_sent + 1
            ");
            $stmt->execute();
            
        } catch (Exception $e) {
            $this->logError('Failed to update daily stats: ' . $e->getMessage());
        }
    }
    
    /**
     * تحديث إحصائيات المعالجة
     */
    private function updateStats() {
        try {
            if ($this->processedCount > 0 || $this->failedCount > 0) {
                $executionTime = time() - $this->startTime;
                
                $stmt = $this->db->prepare("
                    INSERT INTO system_logs 
                    (log_type, component, message, context, created_at) 
                    VALUES ('info', 'scheduled_processor', 'Processing completed', ?, NOW())
                ");
                
                $context = json_encode([
                    'processed' => $this->processedCount,
                    'failed' => $this->failedCount,
                    'execution_time' => $executionTime
                ]);
                
                $stmt->execute([$context]);
            }
            
        } catch (Exception $e) {
            $this->logError('Failed to update stats: ' . $e->getMessage());
        }
    }
    
    /**
     * تسجيل رسالة
     */
    private function logMessage($message, $level = 'INFO') {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] [$level] CRON: $message" . PHP_EOL;
        
        // الطباعة في CLI
        if (php_sapi_name() === 'cli') {
            echo $logMessage;
        }
        
        // تسجيل في الملف
        if (function_exists('logMessage')) {
            logMessage($message, $level, 'cron');
        } else {
            error_log($logMessage, 3, LOG_DIR . 'cron.log');
        }
    }
    
    /**
     * تسجيل خطأ
     */
    private function logError($message) {
        $this->logMessage($message, 'ERROR');
        
        if (function_exists('logError')) {
            logError($message, 'cron_error.log');
        }
    }
}

// تشغيل المعالج
try {
    $processor = new ScheduledMessageProcessor();
    $result = $processor->run();
    
    if (php_sapi_name() === 'cli') {
        exit($result ? 0 : 1);
    }
    
} catch (Exception $e) {
    $errorMsg = 'Critical error in scheduled processor: ' . $e->getMessage();
    
    if (php_sapi_name() === 'cli') {
        echo "ERROR: $errorMsg" . PHP_EOL;
        exit(1);
    }
    
    if (function_exists('logError')) {
        logError($errorMsg, 'critical.log');
    } else {
        error_log($errorMsg);
    }
}
?>