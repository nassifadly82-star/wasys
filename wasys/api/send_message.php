<?php
/**
 * =====================================================
 * WaSys - Advanced Message Sending API
 * =====================================================
 * API متقدم لإرسال الرسائل عبر الواتساب مع إدارة شاملة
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

// Headers الأمان والـ CORS
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// معالجة OPTIONS request للـ CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// التحقق من طريقة الطلب
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => 'Method not allowed. Use POST only.',
            'code' => 405,
            'allowed_methods' => ['POST']
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// تضمين الملفات المطلوبة
require_once '../config/database.php';
require_once '../config/config.php';
require_once '../middleware/security.php';

/**
 * فئة API إرسال الرسائل المتقدمة
 */
class MessageSendAPI {
    private $db;
    private $sessionPath;
    private $startTime;
    private $maxMessageLength;
    private $allowedMessageTypes;
    private $supportedFileTypes;
    
    public function __construct($database) {
        $this->db = $database;
        $this->sessionPath = WHATSAPP_SESSION_PATH;
        $this->startTime = microtime(true);
        $this->maxMessageLength = MAX_MESSAGE_LENGTH ?? 4096;
        
        $this->allowedMessageTypes = [
            'text', 'image', 'document', 'audio', 'video', 'location', 'contact'
        ];
        
        $this->supportedFileTypes = [
            'image' => ALLOWED_IMAGE_TYPES ?? ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            'document' => ALLOWED_DOCUMENT_TYPES ?? ['pdf', 'doc', 'docx', 'txt', 'xlsx', 'pptx'],
            'audio' => ALLOWED_AUDIO_TYPES ?? ['mp3', 'wav', 'ogg', 'aac', 'm4a'],
            'video' => ALLOWED_VIDEO_TYPES ?? ['mp4', 'avi', 'mov', 'webm', 'mkv']
        ];
        
        // تسجيل بداية الطلب
        $this->logActivity('Message send API request from ' . $this->getRealIP());
    }
    
    /**
     * معالجة طلب إرسال الرسالة
     */
    public function handleSendRequest() {
        try {
            // الحصول على بيانات الطلب
            $requestData = $this->getRequestData();
            
            if (!$requestData) {
                return $this->errorResponse('Invalid request data or JSON format', 400);
            }
            
            // التحقق من البيانات الأساسية
            $validation = $this->validateInput($requestData);
            if (!$validation['valid']) {
                return $this->errorResponse($validation['message'], 400, [
                    'validation_errors' => $validation['errors'] ?? []
                ]);
            }
            
            // استخراج البيانات
            $phone = $requestData['phone'];
            $message = $requestData['message'];
            $messageType = $requestData['type'] ?? 'text';
            $scheduled = $requestData['scheduled'] ?? false;
            $scheduledTime = $requestData['scheduled_time'] ?? null;
            $contactId = $requestData['contact_id'] ?? null;
            $campaignId = $requestData['campaign_id'] ?? null;
            $priority = $requestData['priority'] ?? 'normal';
            $templateId = $requestData['template_id'] ?? null;
            $attachments = $requestData['attachments'] ?? [];
            $metadata = $requestData['metadata'] ?? [];
            
            // معالجة الرسالة المجدولة
            if ($scheduled && $scheduledTime) {
                return $this->scheduleMessage($phone, $message, $scheduledTime, $messageType, $contactId, $campaignId, $priority, $attachments);
            }
            
            // التحقق من حالة الاتصال
            $connectionStatus = $this->checkWhatsAppConnection();
            if (!$connectionStatus['connected']) {
                return $this->errorResponse('WhatsApp is not connected. Please connect first.', 503, [
                    'connection_status' => 'disconnected',
                    'action_required' => 'Connect WhatsApp first',
                    'help_url' => '/docs/whatsapp-connection'
                ]);
            }
            
            // التحقق من حدود الإرسال المتقدمة
            $limitsCheck = $this->checkAdvancedLimits($priority);
            if (!$limitsCheck['allowed']) {
                return $this->errorResponse($limitsCheck['message'], 429, [
                    'retry_after' => $limitsCheck['retry_after'] ?? 60,
                    'current_usage' => $limitsCheck['usage'] ?? [],
                    'limits' => $limitsCheck['limits'] ?? []
                ]);
            }
            
            // معالجة المرفقات إذا وجدت
            if (!empty($attachments)) {
                $attachmentResult = $this->processAttachments($attachments, $messageType);
                if (!$attachmentResult['success']) {
                    return $this->errorResponse('Attachment processing failed: ' . $attachmentResult['error'], 400);
                }
                $processedAttachments = $attachmentResult['attachments'];
            } else {
                $processedAttachments = [];
            }
            
            // إرسال الرسالة
            $sendResult = $this->sendMessage($phone, $message, $messageType, $contactId, $processedAttachments, $metadata);
            
            if ($sendResult['success']) {
                // تسجيل في قاعدة البيانات
                $messageId = $this->saveMessageToDB($phone, $message, $messageType, $contactId, $campaignId, $templateId, $sendResult, $processedAttachments, $metadata);
                
                // تحديث الإحصائيات
                $this->updateStats('sent', $priority);
                
                // تحديث تفاعل جهة الاتصال
                if ($contactId) {
                    $this->updateContactInteraction($contactId);
                }
                
                // تسجيل النجاح
                $this->logSuccess($phone, $message, $sendResult['message_id'], $messageId);
                
                return $this->successResponse('Message sent successfully', [
                    'message_info' => [
                        'id' => $messageId,
                        'whatsapp_id' => $sendResult['message_id'],
                        'phone' => $phone,
                        'type' => $messageType,
                        'length' => mb_strlen($message),
                        'status' => 'sent',
                        'sent_at' => date('Y-m-d H:i:s'),
                        'priority' => $priority
                    ],
                    'delivery_info' => [
                        'estimated_delivery' => date('Y-m-d H:i:s', strtotime('+5 seconds')),
                        'processing_time' => $this->getExecutionTime() . ' ms',
                        'queue_position' => $this->getQueuePosition(),
                        'retry_policy' => MAX_RETRY_ATTEMPTS . ' attempts with exponential backoff'
                    ],
                    'attachments' => $processedAttachments,
                    'next_steps' => [
                        'track_delivery' => "Use message ID {$messageId} to track delivery status",
                        'rate_limit' => 'Wait at least ' . DEFAULT_MESSAGE_DELAY . ' seconds before sending next message',
                        'status_webhook' => 'Status updates will be sent to configured webhook'
                    ]
                ]);
            } else {
                // تسجيل في قاعدة البيانات مع حالة الفشل
                $messageId = $this->saveMessageToDB($phone, $message, $messageType, $contactId, $campaignId, $templateId, $sendResult, $processedAttachments, $metadata, 'failed');
                
                // تحديث الإحصائيات
                $this->updateStats('failed', $priority);
                
                // تسجيل الفشل
                $this->logFailure($phone, $message, $sendResult['message'], $messageId);
                
                return $this->errorResponse('Failed to send message', 400, [
                    'message_id' => $messageId,
                    'failure_reason' => $sendResult['message'],
                    'error_code' => $sendResult['error_code'] ?? 'SEND_FAILED',
                    'suggestions' => $this->getFailureSuggestions($sendResult['message']),
                    'retry_info' => [
                        'can_retry' => $this->canRetryMessage($sendResult['message']),
                        'retry_after' => $this->getRetryDelay($sendResult['message']),
                        'max_retries' => MAX_RETRY_ATTEMPTS
                    ]
                ]);
            }
            
        } catch (Exception $e) {
            $this->logError('Message send API error: ' . $e->getMessage());
            return $this->errorResponse('Internal server error', 500, [
                'error_id' => uniqid('err_'),
                'timestamp' => date('Y-m-d H:i:s'),
                'support_info' => 'Contact system administrator with error ID'
            ]);
        }
    }
    
    /**
     * التحقق من حالة اتصال الواتساب
     */
    private function checkWhatsAppConnection() {
        try {
            $statusFile = $this->sessionPath . 'status.json';
            
            if (!file_exists($statusFile)) {
                return ['connected' => false, 'reason' => 'Status file not found'];
            }
            
            $status = json_decode(file_get_contents($statusFile), true);
            
            if (!$status) {
                return ['connected' => false, 'reason' => 'Invalid status data'];
            }
            
            $isConnected = $status['connected'] ?? false;
            $lastSeen = $status['timestamp'] ?? null;
            
            // التحقق من آخر نشاط (لا يزيد عن 5 دقائق)
            if ($isConnected && $lastSeen) {
                $lastSeenTime = strtotime($lastSeen);
                if ((time() - $lastSeenTime) > 300) { // 5 دقائق
                    return ['connected' => false, 'reason' => 'Connection timeout'];
                }
            }
            
            return [
                'connected' => $isConnected,
                'phone' => $status['phone'] ?? null,
                'last_seen' => $lastSeen,
                'platform' => $status['platform'] ?? null
            ];
            
        } catch (Exception $e) {
            return ['connected' => false, 'reason' => 'Connection check failed: ' . $e->getMessage()];
        }
    }
    
    /**
     * التحقق المتقدم من حدود الإرسال
     */
    private function checkAdvancedLimits($priority = 'normal') {
        try {
            // الحدود حسب الأولوية
            $priorityLimits = [
                'high' => [
                    'per_minute' => MAX_MESSAGES_PER_MINUTE * 2,
                    'per_hour' => MAX_MESSAGES_PER_HOUR * 1.5,
                    'per_day' => MAX_MESSAGES_PER_DAY
                ],
                'normal' => [
                    'per_minute' => MAX_MESSAGES_PER_MINUTE,
                    'per_hour' => MAX_MESSAGES_PER_HOUR,
                    'per_day' => MAX_MESSAGES_PER_DAY
                ],
                'low' => [
                    'per_minute' => floor(MAX_MESSAGES_PER_MINUTE * 0.5),
                    'per_hour' => floor(MAX_MESSAGES_PER_HOUR * 0.7),
                    'per_day' => floor(MAX_MESSAGES_PER_DAY * 0.8)
                ]
            ];
            
            $currentLimits = $priorityLimits[$priority] ?? $priorityLimits['normal'];
            
            // فحص الحد اليومي
            $dailyCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE DATE(created_at) = CURDATE() 
                AND status IN ('sent', 'delivered', 'pending')
            ")['count'];
            
            if ($dailyCount >= $currentLimits['per_day']) {
                return [
                    'allowed' => false,
                    'message' => "Daily limit exceeded for {$priority} priority ({$dailyCount}/{$currentLimits['per_day']})",
                    'retry_after' => $this->getSecondsUntilMidnight(),
                    'usage' => ['daily' => $dailyCount],
                    'limits' => ['daily' => $currentLimits['per_day']]
                ];
            }
            
            // فحص الحد الساعي
            $hourlyCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) 
                AND status IN ('sent', 'delivered', 'pending')
            ")['count'];
            
            if ($hourlyCount >= $currentLimits['per_hour']) {
                return [
                    'allowed' => false,
                    'message' => "Hourly limit exceeded for {$priority} priority ({$hourlyCount}/{$currentLimits['per_hour']})",
                    'retry_after' => 3600,
                    'usage' => ['hourly' => $hourlyCount],
                    'limits' => ['hourly' => $currentLimits['per_hour']]
                ];
            }
            
            // فحص حد الدقيقة
            $minuteCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE) 
                AND status IN ('sent', 'delivered', 'pending')
            ")['count'];
            
            if ($minuteCount >= $currentLimits['per_minute']) {
                return [
                    'allowed' => false,
                    'message' => "Rate limit exceeded for {$priority} priority ({$minuteCount}/{$currentLimits['per_minute']} per minute)",
                    'retry_after' => 60,
                    'usage' => ['minute' => $minuteCount],
                    'limits' => ['minute' => $currentLimits['per_minute']]
                ];
            }
            
            return [
                'allowed' => true,
                'priority' => $priority,
                'usage' => [
                    'daily' => $dailyCount,
                    'hourly' => $hourlyCount,
                    'minute' => $minuteCount
                ],
                'limits' => $currentLimits,
                'remaining' => [
                    'daily' => $currentLimits['per_day'] - $dailyCount,
                    'hourly' => $currentLimits['per_hour'] - $hourlyCount,
                    'minute' => $currentLimits['per_minute'] - $minuteCount
                ]
            ];
            
        } catch (Exception $e) {
            $this->logError('Advanced limits check error: ' . $e->getMessage());
            return ['allowed' => true]; // السماح في حالة الخطأ
        }
    }
    
    /**
     * معالجة الرسائل المجدولة
     */
    private function scheduleMessage($phone, $message, $scheduledTime, $type, $contactId, $campaignId, $priority, $attachments) {
        try {
            // التحقق من صحة وقت الجدولة
            if (!$this->isValidScheduleTime($scheduledTime)) {
                return $this->errorResponse('Invalid scheduled time format or past time', 400, [
                    'expected_format' => 'Y-m-d H:i:s',
                    'timezone' => DEFAULT_TIMEZONE,
                    'min_time' => date('Y-m-d H:i:s', strtotime('+1 minute')),
                    'max_time' => date('Y-m-d H:i:s', strtotime('+30 days'))
                ]);
            }
            
            // حفظ الرسالة المجدولة
            $scheduleId = $this->db->insert("
                INSERT INTO scheduled_messages (
                    phone, message, message_type, contact_id, campaign_id, 
                    priority, scheduled_at, status, attachments, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, NOW())
            ", [
                $phone, $message, $type, $contactId, $campaignId, 
                $priority, $scheduledTime, json_encode($attachments)
            ]);
            
            if (!$scheduleId) {
                return $this->errorResponse('Failed to schedule message', 500);
            }
            
            // تسجيل النشاط
            $this->logActivity("Message scheduled: ID $scheduleId for $scheduledTime");
            
            return $this->successResponse('Message scheduled successfully', [
                'schedule_info' => [
                    'id' => $scheduleId,
                    'phone' => $phone,
                    'scheduled_time' => $scheduledTime,
                    'message_preview' => mb_substr($message, 0, 100) . (mb_strlen($message) > 100 ? '...' : ''),
                    'status' => 'scheduled',
                    'priority' => $priority,
                    'type' => $type
                ],
                'execution_info' => [
                    'will_send_at' => date('Y-m-d H:i:s', strtotime($scheduledTime)),
                    'time_until_send' => $this->getTimeUntil($scheduledTime),
                    'can_cancel_before' => date('Y-m-d H:i:s', strtotime($scheduledTime . ' -5 minutes')),
                    'timezone' => DEFAULT_TIMEZONE
                ],
                'management' => [
                    'cancel_url' => "/api/scheduled_messages.php?action=cancel&id=$scheduleId",
                    'update_url' => "/api/scheduled_messages.php?action=update&id=$scheduleId",
                    'status_url' => "/api/scheduled_messages.php?action=status&id=$scheduleId"
                ]
            ], 201);
            
        } catch (Exception $e) {
            $this->logError('Schedule message error: ' . $e->getMessage());
            return $this->errorResponse('Failed to schedule message', 500);
        }
    }
    
    /**
     * معالجة المرفقات
     */
    private function processAttachments($attachments, $messageType) {
        $processedAttachments = [];
        
        try {
            foreach ($attachments as $attachment) {
                if (!isset($attachment['type']) || !isset($attachment['data'])) {
                    return ['success' => false, 'error' => 'Invalid attachment format'];
                }
                
                $attachmentType = $attachment['type'];
                $attachmentData = $attachment['data'];
                
                // التحقق من نوع المرفق
                if (!in_array($attachmentType, array_keys($this->supportedFileTypes))) {
                    return ['success' => false, 'error' => "Unsupported attachment type: $attachmentType"];
                }
                
                // معالجة المرفق حسب النوع
                $processed = $this->processAttachment($attachment, $attachmentType);
                if (!$processed['success']) {
                    return ['success' => false, 'error' => $processed['error']];
                }
                
                $processedAttachments[] = $processed['attachment'];
            }
            
            return ['success' => true, 'attachments' => $processedAttachments];
            
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Attachment processing failed: ' . $e->getMessage()];
        }
    }
    
    /**
     * معالجة مرفق واحد
     */
    private function processAttachment($attachment, $type) {
        try {
            $fileName = $attachment['filename'] ?? uniqid('attachment_') . '.' . ($attachment['extension'] ?? 'bin');
            $fileData = $attachment['data'];
            
            // التحقق من حجم الملف
            $maxSize = $this->getMaxFileSize($type);
            $fileSize = strlen(base64_decode($fileData));
            
            if ($fileSize > $maxSize) {
                return [
                    'success' => false, 
                    'error' => "File too large. Max size for $type: " . $this->formatFileSize($maxSize)
                ];
            }
            
            // التحقق من امتداد الملف
            $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!in_array($extension, $this->supportedFileTypes[$type])) {
                return [
                    'success' => false,
                    'error' => "Unsupported file extension: $extension. Allowed: " . implode(', ', $this->supportedFileTypes[$type])
                ];
            }
            
            // حفظ الملف
            $uploadDir = UPLOAD_DIR . $type . '/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            
            $safeName = $this->sanitizeFileName($fileName);
            $filePath = $uploadDir . date('Y-m-d_') . $safeName;
            
            if (!file_put_contents($filePath, base64_decode($fileData))) {
                return ['success' => false, 'error' => 'Failed to save attachment'];
            }
            
            return [
                'success' => true,
                'attachment' => [
                    'type' => $type,
                    'filename' => $safeName,
                    'path' => $filePath,
                    'size' => $fileSize,
                    'extension' => $extension,
                    'mime_type' => $this->getMimeType($extension),
                    'created_at' => date('Y-m-d H:i:s')
                ]
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'error' => 'Attachment processing failed: ' . $e->getMessage()];
        }
    }
    
    /**
     * إرسال الرسالة عبر Node.js client
     */
    private function sendMessage($phone, $message, $type, $contactId, $attachments, $metadata) {
        try {
            $requestId = uniqid('msg_');
            $requestData = [
                'id' => $requestId,
                'type' => empty($attachments) ? 'send_message' : 'send_media',
                'phone' => $this->formatPhoneNumber($phone),
                'message' => $message,
                'message_type' => $type,
                'attachments' => $attachments,
                'metadata' => $metadata,
                'timestamp' => time()
            ];
            
            // حفظ الطلب
            $requestFile = $this->sessionPath . 'requests/' . $requestId . '.json';
            if (!file_put_contents($requestFile, json_encode($requestData, JSON_PRETTY_PRINT))) {
                return ['success' => false, 'message' => 'Failed to create request file'];
            }
            
            // انتظار الاستجابة
            $responseFile = $this->sessionPath . 'responses/' . $requestId . '.json';
            $timeout = WHATSAPP_MESSAGE_TIMEOUT ?? 30;
            $start = time();
            
            while (!file_exists($responseFile) && (time() - $start) < $timeout) {
                usleep(500000); // 0.5 ثانية
            }
            
            // قراءة الاستجابة
            if (file_exists($responseFile)) {
                $response = json_decode(file_get_contents($responseFile), true);
                
                // تنظيف الملفات
                $this->cleanupRequestFiles($requestFile, $responseFile);
                
                if ($response && $response['success']) {
                    return [
                        'success' => true,
                        'message_id' => $response['message_id'],
                        'timestamp' => $response['timestamp'],
                        'delivery_status' => 'sent'
                    ];
                } else {
                    return [
                        'success' => false,
                        'message' => $response['error'] ?? 'Unknown error from WhatsApp client',
                        'error_code' => $response['error_code'] ?? 'WHATSAPP_ERROR'
                    ];
                }
            } else {
                // تنظيف في حالة timeout
                $this->cleanupRequestFiles($requestFile);
                
                return [
                    'success' => false,
                    'message' => 'Request timeout - WhatsApp client not responding',
                    'error_code' => 'TIMEOUT'
                ];
            }
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'error_code' => 'SYSTEM_ERROR'
            ];
        }
    }
    
    /**
     * حفظ الرسالة في قاعدة البيانات
     */
    private function saveMessageToDB($phone, $message, $type, $contactId, $campaignId, $templateId, $sendResult, $attachments, $metadata, $status = null) {
        try {
            $status = $status ?: ($sendResult['success'] ? 'sent' : 'failed');
            $whatsappMessageId = $sendResult['message_id'] ?? null;
            $errorMessage = $sendResult['success'] ? null : $sendResult['message'];
            
            $messageId = $this->db->insert("
                INSERT INTO sent_messages (
                    contact_id, campaign_id, template_id, phone, message, message_type,
                    status, whatsapp_message_id, error_message, attachments, metadata,
                    sent_at, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ", [
                $contactId, $campaignId, $templateId, $phone, $message, $type,
                $status, $whatsappMessageId, $errorMessage, 
                json_encode($attachments), json_encode($metadata),
                $status === 'sent' ? date('Y-m-d H:i:s') : null
            ]);
            
            // حفظ المرفقات في جدول منفصل
            if (!empty($attachments) && $messageId) {
                $this->saveAttachmentsToDB($messageId, $attachments);
            }
            
            return $messageId;
            
        } catch (Exception $e) {
            $this->logError('Failed to save message to database: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * حفظ المرفقات في قاعدة البيانات
     */
    private function saveAttachmentsToDB($messageId, $attachments) {
        try {
            foreach ($attachments as $attachment) {
                $this->db->execute("
                    INSERT INTO message_attachments (
                        message_id, file_name, original_name, file_path, file_type, 
                        file_size, created_at
                    ) VALUES (?, ?, ?, ?, ?, ?, NOW())
                ", [
                    $messageId,
                    $attachment['filename'],
                    $attachment['filename'],
                    $attachment['path'],
                    $attachment['type'],
                    $attachment['size']
                ]);
            }
        } catch (Exception $e) {
            $this->logError('Failed to save attachments: ' . $e->getMessage());
        }
    }
    
    /**
     * التحقق من صحة البيانات المدخلة
     */
    private function validateInput($data) {
        $errors = [];
        
        // التحقق من الحقول المطلوبة
        if (!isset($data['phone']) || empty(trim($data['phone']))) {
            $errors[] = 'Phone number is required';
        } elseif (!$this->validatePhoneNumber($data['phone'])) {
            $errors[] = 'Invalid phone number format. Use international format (e.g., 201234567890)';
        }
        
        if (!isset($data['message']) || empty(trim($data['message']))) {
            $errors[] = 'Message content is required';
        } elseif (mb_strlen($data['message']) > $this->maxMessageLength) {
            $errors[] = "Message is too long (max {$this->maxMessageLength} characters)";
        }
        
        // التحقق من نوع الرسالة
        $messageType = $data['type'] ?? 'text';
        if (!in_array($messageType, $this->allowedMessageTypes)) {
            $errors[] = 'Invalid message type. Allowed: ' . implode(', ', $this->allowedMessageTypes);
        }
        
        // التحقق من الأولوية
        $allowedPriorities = ['high', 'normal', 'low'];
        $priority = $data['priority'] ?? 'normal';
        if (!in_array($priority, $allowedPriorities)) {
            $errors[] = 'Invalid priority. Allowed: ' . implode(', ', $allowedPriorities);
        }
        
        // التحقق من الجدولة
        if (isset($data['scheduled']) && $data['scheduled'] && empty($data['scheduled_time'])) {
            $errors[] = 'Scheduled time is required when scheduling is enabled';
        }
        
        return [
            'valid' => empty($errors),
            'message' => empty($errors) ? 'Valid input' : implode(', ', $errors),
            'errors' => $errors
        ];
    }
    
    // ===== دوال مساعدة =====
    
    /**
     * التحقق من صحة رقم الهاتف
     */
    private function validatePhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        return strlen($phone) >= 10 && strlen($phone) <= 15;
    }
    
    /**
     * تنسيق رقم الهاتف لـ WhatsApp
     */
    private function formatPhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // إضافة كود مصر إذا لم يكن موجوداً
        if (strlen($phone) == 10) {
            $phone = '20' . $phone;
        } elseif (strlen($phone) == 11 && substr($phone, 0, 1) == '0') {
            $phone = '2' . $phone;
        }
        
        return $phone . '@c.us';
    }
    
    /**
     * التحقق من صحة وقت الجدولة
     */
    private function isValidScheduleTime($scheduledTime) {
        $timestamp = strtotime($scheduledTime);
        
        if (!$timestamp) {
            return false; // تنسيق خاطئ
        }
        
        if ($timestamp <= time()) {
            return false; // وقت في الماضي
        }
        
        if ($timestamp > strtotime('+30 days')) {
            return false; // أكثر من 30 يوم في المستقبل
        }
        
        return true;
    }
    
    /**
     * حساب الوقت المتبقي
     */
    private function getTimeUntil($scheduledTime) {
        $timestamp = strtotime($scheduledTime);
        $diff = $timestamp - time();
        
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
    
    /**
     * الحصول على الثواني حتى منتصف الليل
     */
    private function getSecondsUntilMidnight() {
        $midnight = strtotime('tomorrow midnight');
        return $midnight - time();
    }
    
    /**
     * اقتراحات في حالة الفشل
     */
    private function getFailureSuggestions($errorMessage) {
        $suggestions = [];
        
        if (strpos($errorMessage, 'limit') !== false) {
            $suggestions[] = 'Wait before sending more messages';
            $suggestions[] = 'Check your daily and hourly limits';
            $suggestions[] = 'Consider using lower priority for bulk messages';
        }
        
        if (strpos($errorMessage, 'phone') !== false) {
            $suggestions[] = 'Verify the phone number format';
            $suggestions[] = 'Ensure the number includes country code';
            $suggestions[] = 'Check if the number is registered on WhatsApp';
        }
        
        if (strpos($errorMessage, 'connection') !== false || strpos($errorMessage, 'timeout') !== false) {
            $suggestions[] = 'Check WhatsApp connection status';
            $suggestions[] = 'Try reconnecting to WhatsApp';
            $suggestions[] = 'Scan QR code again if needed';
        }
        
        if (empty($suggestions)) {
            $suggestions[] = 'Try again in a few moments';
            $suggestions[] = 'Check system logs for more details';
            $suggestions[] = 'Contact support if the issue persists';
        }
        
        return $suggestions;
    }
    
    /**
     * التحقق من إمكانية إعادة المحاولة
     */
    private function canRetryMessage($errorMessage) {
        $nonRetryableErrors = ['invalid phone', 'blocked number', 'quota exceeded'];
        
        foreach ($nonRetryableErrors as $error) {
            if (stripos($errorMessage, $error) !== false) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * الحصول على تأخير إعادة المحاولة
     */
    private function getRetryDelay($errorMessage) {
        if (strpos($errorMessage, 'rate limit') !== false) {
            return 60; // دقيقة واحدة
        }
        
        if (strpos($errorMessage, 'timeout') !== false) {
            return 30; // 30 ثانية
        }
        
        return DEFAULT_MESSAGE_DELAY; // القيمة الافتراضية
    }
    
    /**
     * الحصول على موقع الطابور
     */
    private function getQueuePosition() {
        try {
            $count = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE status = 'pending' 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ")['count'];
            
            return (int)$count;
            
        } catch (Exception $e) {
            return 0;
        }
    }
    
    /**
     * تحديث الإحصائيات
     */
    private function updateStats($type, $priority) {
        try {
            $field = $type === 'sent' ? 'messages_sent' : 'messages_failed';
            
            $this->db->execute("
                INSERT INTO daily_stats (date, $field) 
                VALUES (CURDATE(), 1)
                ON DUPLICATE KEY UPDATE $field = $field + 1
            ");
            
        } catch (Exception $e) {
            $this->logError('Failed to update stats: ' . $e->getMessage());
        }
    }
    
    /**
     * تحديث تفاعل جهة الاتصال
     */
    private function updateContactInteraction($contactId) {
        try {
            $this->db->execute("
                UPDATE contacts 
                SET last_interaction = NOW(), interaction_count = interaction_count + 1 
                WHERE id = ?
            ", [$contactId]);
            
        } catch (Exception $e) {
            $this->logError('Failed to update contact interaction: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف ملفات الطلبات
     */
    private function cleanupRequestFiles(...$files) {
        foreach ($files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }
    
    /**
     * الحصول على الحد الأقصى لحجم الملف
     */
    private function getMaxFileSize($type) {
        $sizes = [
            'image' => MAX_IMAGE_SIZE ?? 2 * 1024 * 1024,
            'document' => MAX_DOCUMENT_SIZE ?? 10 * 1024 * 1024,
            'audio' => MAX_AUDIO_SIZE ?? 16 * 1024 * 1024,
            'video' => MAX_VIDEO_SIZE ?? 50 * 1024 * 1024
        ];
        
        return $sizes[$type] ?? MAX_FILE_SIZE ?? 5 * 1024 * 1024;
    }
    
    /**
     * تنسيق حجم الملف
     */
    private function formatFileSize($size) {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unit = 0;
        
        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }
        
        return round($size, 2) . ' ' . $units[$unit];
    }
    
    /**
     * تنظيف اسم الملف
     */
    private function sanitizeFileName($filename) {
        return preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    }
    
    /**
     * الحصول على نوع MIME
     */
    private function getMimeType($extension) {
        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'mp4' => 'video/mp4'
        ];
        
        return $mimeTypes[strtolower($extension)] ?? 'application/octet-stream';
    }
    
    /**
     * الحصول على بيانات الطلب
     */
    private function getRequestData() {
        $input = file_get_contents('php://input');
        
        if (empty($input)) {
            return $_POST;
        }
        
        $decoded = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logError('JSON decode error in send_message: ' . json_last_error_msg());
            return null;
        }
        
        return $decoded;
    }
    
    /**
     * تنظيف وتأمين البيانات المدخلة
     */
    private function sanitizeInput($data, $type = 'string') {
        if (function_exists('sanitizeInput')) {
            return sanitizeInput($data, $type);
        }
        
        return htmlspecialchars(trim($data), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    
    /**
     * تسجيل النجاح
     */
    private function logSuccess($phone, $message, $whatsappId, $messageId) {
        $this->logActivity(
            "Message sent successfully - ID: $messageId, WhatsApp ID: $whatsappId, Phone: $phone, Length: " . mb_strlen($message)
        );
    }
    
    /**
     * تسجيل الفشل
     */
    private function logFailure($phone, $message, $error, $messageId) {
        $this->logActivity(
            "Message send failed - ID: $messageId, Phone: $phone, Error: $error, Length: " . mb_strlen($message)
        );
    }
    
    /**
     * تسجيل النشاط
     */
    private function logActivity($message) {
        if (function_exists('logMessage')) {
            logMessage("Send Message API: $message", 'INFO', 'messages');
        }
        
        try {
            if ($this->db) {
                $this->db->execute("
                    INSERT INTO activity_log (action, description, ip_address, user_agent, created_at) 
                    VALUES ('send_message_api', ?, ?, ?, NOW())
                ", [
                    $message,
                    $this->getRealIP(),
                    $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            }
        } catch (Exception $e) {
            // تجاهل أخطاء تسجيل النشاط
        }
    }
    
    /**
     * تسجيل الأخطاء
     */
    private function logError($message) {
        if (function_exists('logError')) {
            logError("Send Message API: $message", 'messages_error.log');
        } else {
            error_log("[" . date('Y-m-d H:i:s') . "] Send Message API Error: $message");
        }
    }
    
    /**
     * الحصول على IP الحقيقي
     */
    private function getRealIP() {
        if (function_exists('getRealIP')) {
            return getRealIP();
        }
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    
    /**
     * وقت التنفيذ
     */
    private function getExecutionTime() {
        return round((microtime(true) - $this->startTime) * 1000, 2);
    }
    
    /**
     * استجابة النجاح
     */
    private function successResponse($message, $data = null, $code = 200) {
        http_response_code($code);
        
        $response = [
            'success' => true,
            'message' => $message,
            'timestamp' => date('Y-m-d H:i:s'),
            'execution_time' => $this->getExecutionTime() . ' ms',
            'api_version' => '1.0',
            'server_time' => date('c')
        ];
        
        if ($data !== null) {
            $response['data'] = $data;
        }
        
        return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
    
    /**
     * استجابة الخطأ
     */
    private function errorResponse($message, $code = 400, $details = null) {
        http_response_code($code);
        
        $response = [
            'success' => false,
            'error' => [
                'message' => $message,
                'code' => $code,
                'timestamp' => date('Y-m-d H:i:s'),
                'execution_time' => $this->getExecutionTime() . ' ms'
            ],
            'api_info' => [
                'version' => '1.0',
                'documentation' => APP_URL . '/docs/api',
                'support' => 'Contact system administrator'
            ]
        ];
        
        if ($details !== null) {
            $response['error']['details'] = $details;
        }
        
        return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}

// تشغيل API
try {
    // التحقق من اتصال قاعدة البيانات
    if (!$pdo) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'error' => [
                'message' => 'Service temporarily unavailable - Database connection failed',
                'code' => 503,
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // إنشاء جدول الرسائل المجدولة إذا لم يكن موجوداً
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS scheduled_messages (
                id INT PRIMARY KEY AUTO_INCREMENT,
                phone VARCHAR(20) NOT NULL,
                message TEXT NOT NULL,
                message_type ENUM('text', 'image', 'document', 'audio', 'video') DEFAULT 'text',
                contact_id INT NULL,
                campaign_id INT NULL,
                priority ENUM('low', 'normal', 'high') DEFAULT 'normal',
                scheduled_at DATETIME NOT NULL,
                sent_at DATETIME NULL,
                status ENUM('pending', 'sent', 'failed', 'canceled') DEFAULT 'pending',
                error_message TEXT NULL,
                attachments JSON NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                
                INDEX idx_scheduled (scheduled_at),
                INDEX idx_status (status),
                INDEX idx_phone (phone)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Exception $e) {
        // تجاهل الخطأ إذا كان الجدول موجوداً بالفعل
    }
    
    // تشغيل API
    $api = new MessageSendAPI($pdo);
    echo $api->handleSendRequest();
    
} catch (Throwable $e) {
    if (function_exists('logError')) {
        logError('Critical send message API error: ' . $e->getMessage(), 'critical.log');
    }
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => 'Critical system error',
            'code' => 500,
            'timestamp' => date('Y-m-d H:i:s')
        ]
    ], JSON_UNESCAPED_UNICODE);
}
?>