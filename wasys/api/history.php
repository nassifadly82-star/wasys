<?php
/**
 * =====================================================
 * WaSys - Message History & Logging API
 * =====================================================
 * API شامل لسجل الرسائل والأنشطة مع تحليلات متقدمة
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
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// معالجة OPTIONS request للـ CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// تضمين الملفات المطلوبة
require_once '../config/database.php';
require_once '../config/config.php';
require_once '../middleware/security.php';

/**
 * فئة API سجل الرسائل والتاريخ
 */
class HistoryAPI {
    private $db;
    private $startTime;
    private $allowedMethods;
    private $maxRecordsPerRequest;
    private $defaultDateRange;
    
    public function __construct($database) {
        $this->db = $database;
        $this->startTime = microtime(true);
        $this->allowedMethods = ['GET', 'POST', 'PUT', 'DELETE'];
        $this->maxRecordsPerRequest = 1000;
        $this->defaultDateRange = 30; // أيام
        
        // تسجيل بداية الطلب
        $this->logActivity('History API request: ' . $_SERVER['REQUEST_METHOD'] . ' from ' . $this->getRealIP());
    }
    
    /**
     * معالجة الطلب الرئيسي
     */
    public function handleRequest() {
        $method = $_SERVER['REQUEST_METHOD'];
        
        try {
            // التحقق من صحة الطريقة
            if (!in_array($method, $this->allowedMethods)) {
                return $this->errorResponse('Method not allowed', 405, [
                    'allowed_methods' => $this->allowedMethods
                ]);
            }
            
            // توجيه الطلب حسب الطريقة
            switch ($method) {
                case 'GET':
                    return $this->handleGET();
                case 'POST':
                    return $this->handlePOST();
                case 'PUT':
                    return $this->handlePUT();
                case 'DELETE':
                    return $this->handleDELETE();
                default:
                    return $this->errorResponse('Unknown method', 400);
            }
            
        } catch (Exception $e) {
            $this->logError('History API error: ' . $e->getMessage());
            return $this->errorResponse('Internal server error', 500);
        }
    }
    
    /**
     * معالجة طلبات GET
     */
    private function handleGET() {
        $action = $_GET['action'] ?? 'list';
        $id = $_GET['id'] ?? null;
        
        switch ($action) {
            case 'list':
                return $this->getMessageHistory();
            case 'search':
                return $this->searchMessages();
            case 'details':
                return $this->getMessageDetails($id);
            case 'stats':
                return $this->getHistoryStats();
            case 'export':
                return $this->exportHistory();
            case 'logs':
                return $this->getSystemLogs();
            case 'campaigns':
                return $this->getCampaignHistory();
            case 'analytics':
                return $this->getAdvancedAnalytics();
            case 'timeline':
                return $this->getMessageTimeline();
            case 'summary':
                return $this->getDailySummary();
            default:
                return $this->getMessageHistory();
        }
    }
    
    /**
     * معالجة طلبات POST
     */
    private function handlePOST() {
        $action = $_GET['action'] ?? 'add_note';
        
        switch ($action) {
            case 'add_note':
                return $this->addMessageNote();
            case 'retry':
                return $this->retryFailedMessage();
            case 'mark_read':
                return $this->markAsRead();
            case 'bulk_action':
                return $this->performBulkAction();
            case 'generate_report':
                return $this->generateCustomReport();
            default:
                return $this->errorResponse('Invalid action for POST request', 400);
        }
    }
    
    /**
     * معالجة طلبات PUT
     */
    private function handlePUT() {
        $action = $_GET['action'] ?? 'update_status';
        
        switch ($action) {
            case 'update_status':
                return $this->updateMessageStatus();
            case 'archive':
                return $this->archiveMessages();
            case 'update_note':
                return $this->updateMessageNote();
            default:
                return $this->errorResponse('Invalid action for PUT request', 400);
        }
    }
    
    /**
     * معالجة طلبات DELETE
     */
    private function handleDELETE() {
        $action = $_GET['action'] ?? 'delete';
        
        switch ($action) {
            case 'delete':
                return $this->deleteMessages();
            case 'cleanup':
                return $this->cleanupOldMessages();
            case 'purge_failed':
                return $this->purgeFailedMessages();
            default:
                return $this->errorResponse('Invalid action for DELETE request', 400);
        }
    }
    
    /**
     * الحصول على سجل الرسائل مع فلترة متقدمة
     */
    private function getMessageHistory() {
        try {
            // معاملات الطلب
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = min($this->maxRecordsPerRequest, max(10, (int)($_GET['limit'] ?? 50)));
            $status = $_GET['status'] ?? 'all';
            $type = $_GET['type'] ?? 'all';
            $contactId = $_GET['contact_id'] ?? null;
            $campaignId = $_GET['campaign_id'] ?? null;
            $dateFrom = $_GET['date_from'] ?? null;
            $dateTo = $_GET['date_to'] ?? null;
            $sort = $_GET['sort'] ?? 'created_at';
            $order = strtoupper($_GET['order'] ?? 'DESC');
            $includeArchived = ($_GET['include_archived'] ?? 'false') === 'true';
            
            $offset = ($page - 1) * $limit;
            
            // بناء شروط البحث
            $whereConditions = [];
            $params = [];
            
            // إخفاء المحذوفة افتراضياً
            if (!$includeArchived) {
                $whereConditions[] = "m.is_archived = 0 AND m.is_deleted = 0";
            }
            
            // تصفية بالحالة
            if ($status !== 'all') {
                $whereConditions[] = "m.status = ?";
                $params[] = $status;
            }
            
            // تصفية بنوع الرسالة
            if ($type !== 'all') {
                $whereConditions[] = "m.message_type = ?";
                $params[] = $type;
            }
            
            // تصفية بجهة الاتصال
            if ($contactId) {
                $whereConditions[] = "m.contact_id = ?";
                $params[] = $contactId;
            }
            
            // تصفية بالحملة
            if ($campaignId) {
                $whereConditions[] = "m.campaign_id = ?";
                $params[] = $campaignId;
            }
            
            // تصفية بالتاريخ
            if ($dateFrom) {
                $whereConditions[] = "DATE(m.created_at) >= ?";
                $params[] = $dateFrom;
            }
            
            if ($dateTo) {
                $whereConditions[] = "DATE(m.created_at) <= ?";
                $params[] = $dateTo;
            }
            
            // إذا لم يحدد تاريخ، استخدم النطاق الافتراضي
            if (!$dateFrom && !$dateTo) {
                $whereConditions[] = "m.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
                $params[] = $this->defaultDateRange;
            }
            
            $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
            
            // التحقق من صحة الترتيب
            $allowedSorts = ['created_at', 'sent_at', 'status', 'message_type', 'phone'];
            $allowedOrders = ['ASC', 'DESC'];
            
            if (!in_array($sort, $allowedSorts)) $sort = 'created_at';
            if (!in_array($order, $allowedOrders)) $order = 'DESC';
            
            // حساب العدد الإجمالي
            $countSql = "
                SELECT COUNT(*) as total 
                FROM sent_messages m 
                LEFT JOIN contacts c ON m.contact_id = c.id 
                $whereClause
            ";
            $totalCount = $this->db->selectOne($countSql, $params)['total'];
            
            // الاستعلام الرئيسي
            $sql = "
                SELECT 
                    m.*,
                    c.name as contact_name,
                    c.phone as contact_phone,
                    c.email as contact_email,
                    c.group_name as contact_group,
                    CASE 
                        WHEN m.campaign_id IS NOT NULL THEN 'حملة'
                        ELSE 'فردي'
                    END as source_type,
                    CASE 
                        WHEN m.status = 'sent' THEN 'تم الإرسال'
                        WHEN m.status = 'delivered' THEN 'تم التسليم'
                        WHEN m.status = 'read' THEN 'تم القراءة'
                        WHEN m.status = 'failed' THEN 'فشل'
                        WHEN m.status = 'pending' THEN 'في الانتظار'
                        WHEN m.status = 'scheduled' THEN 'مجدول'
                        ELSE m.status
                    END as status_arabic,
                    TIMESTAMPDIFF(SECOND, m.created_at, m.sent_at) as processing_time_seconds,
                    (SELECT COUNT(*) FROM message_attachments ma WHERE ma.message_id = m.id) as attachment_count,
                    (SELECT GROUP_CONCAT(ma.file_type) FROM message_attachments ma WHERE ma.message_id = m.id) as attachment_types
                FROM sent_messages m
                LEFT JOIN contacts c ON m.contact_id = c.id
                $whereClause
                ORDER BY m.$sort $order
                LIMIT ? OFFSET ?
            ";
            
            $finalParams = array_merge($params, [$limit, $offset]);
            $messages = $this->db->select($sql, $finalParams);
            
            // تنسيق البيانات
            foreach ($messages as &$message) {
                $message['processing_time_seconds'] = (int)($message['processing_time_seconds'] ?? 0);
                $message['attachment_count'] = (int)($message['attachment_count'] ?? 0);
                $message['is_read'] = (bool)$message['is_read'];
                $message['is_archived'] = (bool)$message['is_archived'];
                $message['is_deleted'] = (bool)$message['is_deleted'];
                
                // تحويل JSON fields
                if ($message['attachments']) {
                    $message['attachments'] = json_decode($message['attachments'], true);
                }
                if ($message['metadata']) {
                    $message['metadata'] = json_decode($message['metadata'], true);
                }
                
                // معلومات إضافية
                $message['message_preview'] = mb_substr($message['message'], 0, 100) . 
                    (mb_strlen($message['message']) > 100 ? '...' : '');
            }
            
            // الحصول على النشاط الأخير
            $recentActivity = $this->getRecentActivity();
            
            // حساب الترقيم
            $totalPages = ceil($totalCount / $limit);
            
            return $this->successResponse('Message history retrieved successfully', [
                'messages' => $messages,
                'pagination' => [
                    'current_page' => $page,
                    'total_pages' => $totalPages,
                    'total_messages' => (int)$totalCount,
                    'per_page' => $limit,
                    'has_next' => $page < $totalPages,
                    'has_prev' => $page > 1,
                    'from' => $offset + 1,
                    'to' => min($offset + $limit, $totalCount)
                ],
                'filters' => [
                    'status' => $status,
                    'type' => $type,
                    'contact_id' => $contactId,
                    'campaign_id' => $campaignId,
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                    'sort' => $sort,
                    'order' => $order,
                    'include_archived' => $includeArchived
                ],
                'recent_activity' => $recentActivity,
                'summary' => [
                    'date_range' => $this->getDateRangeDescription($dateFrom, $dateTo),
                    'total_found' => (int)$totalCount,
                    'showing' => count($messages)
                ]
            ]);
            
        } catch (Exception $e) {
            $this->logError('Get message history error: ' . $e->getMessage());
            return $this->errorResponse('Failed to retrieve message history', 500);
        }
    }
    
    /**
     * البحث في الرسائل
     */
    private function searchMessages() {
        try {
            $query = $this->sanitizeInput($_GET['q'] ?? '');
            $limit = min(100, max(5, (int)($_GET['limit'] ?? 20)));
            $searchType = $_GET['search_type'] ?? 'all'; // all, content, phone, contact
            
            if (empty($query)) {
                return $this->errorResponse('Search query is required', 400);
            }
            
            // بناء شروط البحث
            $searchConditions = [];
            $params = [];
            
            switch ($searchType) {
                case 'content':
                    $searchConditions[] = "m.message LIKE ?";
                    $params[] = '%' . $query . '%';
                    break;
                    
                case 'phone':
                    $searchConditions[] = "m.phone LIKE ?";
                    $params[] = '%' . $query . '%';
                    break;
                    
                case 'contact':
                    $searchConditions[] = "c.name LIKE ?";
                    $params[] = '%' . $query . '%';
                    break;
                    
                default: // all
                    $searchConditions[] = "(m.message LIKE ? OR m.phone LIKE ? OR c.name LIKE ? OR m.notes LIKE ?)";
                    $searchTerm = '%' . $query . '%';
                    $params = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
            }
            
            $sql = "
                SELECT 
                    m.*,
                    c.name as contact_name,
                    c.phone as contact_phone,
                    CASE 
                        WHEN m.message LIKE ? THEN 1
                        WHEN m.phone LIKE ? THEN 2
                        WHEN c.name LIKE ? THEN 3
                        ELSE 4
                    END as relevance_score
                FROM sent_messages m
                LEFT JOIN contacts c ON m.contact_id = c.id
                WHERE " . implode(' OR ', $searchConditions) . "
                AND m.is_deleted = 0
                ORDER BY relevance_score ASC, m.created_at DESC
                LIMIT ?
            ";
            
            // إضافة معاملات الترتيب والحد
            $searchTerm = '%' . $query . '%';
            $finalParams = array_merge([$searchTerm, $searchTerm, $searchTerm], $params, [$limit]);
            
            $results = $this->db->select($sql, $finalParams);
            
            // تنسيق النتائج وإضافة تمييز النص المطابق
            foreach ($results as &$result) {
                $result['is_read'] = (bool)$result['is_read'];
                $result['is_archived'] = (bool)$result['is_archived'];
                
                // تمييز النص المطابق
                $result['highlighted_message'] = $this->highlightSearchTerm($result['message'], $query);
                
                unset($result['relevance_score']);
            }
            
            return $this->successResponse('Search completed successfully', [
                'query' => $query,
                'search_type' => $searchType,
                'results_count' => count($results),
                'results' => $results,
                'search_info' => [
                    'searched_fields' => $this->getSearchedFields($searchType),
                    'max_results' => $limit,
                    'execution_time' => $this->getExecutionTime() . ' ms',
                    'suggestions' => $this->getSearchSuggestions($query, count($results))
                ]
            ]);
            
        } catch (Exception $e) {
            $this->logError('Search messages error: ' . $e->getMessage());
            return $this->errorResponse('Search failed', 500);
        }
    }
    
    /**
     * الحصول على تفاصيل رسالة محددة
     */
    private function getMessageDetails($id) {
        try {
            if (!$id) {
                return $this->errorResponse('Message ID is required', 400);
            }
            
            // الحصول على تفاصيل الرسالة
            $message = $this->db->selectOne("
                SELECT 
                    m.*,
                    c.name as contact_name,
                    c.phone as contact_phone,
                    c.email as contact_email,
                    c.group_name as contact_group,
                    c.company as contact_company,
                    TIMESTAMPDIFF(SECOND, m.created_at, m.sent_at) as processing_time_seconds,
                    TIMESTAMPDIFF(SECOND, m.sent_at, m.delivered_at) as delivery_time_seconds,
                    TIMESTAMPDIFF(SECOND, m.delivered_at, m.read_at) as read_time_seconds
                FROM sent_messages m
                LEFT JOIN contacts c ON m.contact_id = c.id
                WHERE m.id = ?
            ", [$id]);
            
            if (!$message) {
                return $this->errorResponse('Message not found', 404);
            }
            
            // الحصول على المرفقات
            $attachments = $this->db->select("
                SELECT * FROM message_attachments 
                WHERE message_id = ? 
                ORDER BY created_at ASC
            ", [$id]);
            
            // الحصول على الرسائل ذات الصلة (نفس جهة الاتصال، نفس اليوم)
            $relatedMessages = [];
            if ($message['contact_id']) {
                $relatedMessages = $this->db->select("
                    SELECT id, message, status, created_at, message_type
                    FROM sent_messages 
                    WHERE contact_id = ? 
                    AND DATE(created_at) = DATE(?)
                    AND id != ?
                    ORDER BY created_at DESC
                    LIMIT 10
                ", [$message['contact_id'], $message['created_at'], $id]);
            }
            
            // الحصول على سجل التحديثات
            $statusUpdates = $this->db->select("
                SELECT * FROM activity_log 
                WHERE resource_type = 'message' 
                AND resource_id = ?
                ORDER BY created_at DESC
                LIMIT 10
            ", [$id]);
            
            // تنسيق البيانات
            $message['processing_time_seconds'] = (int)($message['processing_time_seconds'] ?? 0);
            $message['delivery_time_seconds'] = (int)($message['delivery_time_seconds'] ?? 0);
            $message['read_time_seconds'] = (int)($message['read_time_seconds'] ?? 0);
            $message['is_read'] = (bool)$message['is_read'];
            $message['is_archived'] = (bool)$message['is_archived'];
            $message['is_deleted'] = (bool)$message['is_deleted'];
            
            if ($message['attachments']) {
                $message['attachments'] = json_decode($message['attachments'], true);
            }
            if ($message['metadata']) {
                $message['metadata'] = json_decode($message['metadata'], true);
            }
            
            return $this->successResponse('Message details retrieved successfully', [
                'message' => $message,
                'attachments' => $attachments,
                'related_messages' => $relatedMessages,
                'status_updates' => $statusUpdates,
                'timeline' => [
                    'created' => $message['created_at'],
                    'sent' => $message['sent_at'],
                    'delivered' => $message['delivered_at'],
                    'read' => $message['read_at'],
                    'processing_time' => $message['processing_time_seconds'] . ' seconds',
                    'delivery_time' => $message['delivery_time_seconds'] . ' seconds',
                    'read_time' => $message['read_time_seconds'] . ' seconds'
                ],
                'analytics' => [
                    'message_length' => mb_strlen($message['message']),
                    'attachment_count' => count($attachments),
                    'retry_count' => (int)$message['retry_count'],
                    'priority' => $message['priority']
                ]
            ]);
            
        } catch (Exception $e) {
            $this->logError('Get message details error: ' . $e->getMessage());
            return $this->errorResponse('Failed to get message details', 500);
        }
    }
    
    /**
     * الحصول على إحصائيات السجل
     */
    private function getHistoryStats() {
        try {
            $period = $_GET['period'] ?? '30'; // days
            $period = min(365, max(1, (int)$period));
            
            // الإحصائيات العامة
            $overallStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_messages,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_count,
                    COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered_count,
                    COUNT(CASE WHEN status = 'read' THEN 1 END) as read_count,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_count,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                    ROUND(AVG(CHAR_LENGTH(message)), 2) as avg_message_length,
                    COUNT(DISTINCT contact_id) as unique_contacts,
                    COUNT(DISTINCT campaign_id) as campaigns_used
                FROM sent_messages
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            ", [$period]);
            
            // الإحصائيات اليومية
            $dailyStats = $this->db->select("
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as total,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent,
                    COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered,
                    COUNT(CASE WHEN status = 'read' THEN 1 END) as read_messages,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed,
                    ROUND((COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) / COUNT(*)) * 100, 2) as success_rate
                FROM sent_messages
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY DATE(created_at)
                ORDER BY date DESC
            ", [$period]);
            
            // التوزيع الساعي (آخر 7 أيام)
            $hourlyStats = $this->db->select("
                SELECT 
                    HOUR(created_at) as hour,
                    COUNT(*) as count,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful,
                    ROUND(AVG(CHAR_LENGTH(message)), 0) as avg_length
                FROM sent_messages
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY HOUR(created_at)
                ORDER BY hour
            ", []);
            
            // أكثر جهات الاتصال تفاعلاً
            $topContacts = $this->db->select("
                SELECT 
                    c.name,
                    c.phone,
                    c.group_name,
                    COUNT(m.id) as message_count,
                    MAX(m.created_at) as last_message,
                    COUNT(CASE WHEN m.status = 'read' THEN 1 END) as read_count
                FROM sent_messages m
                JOIN contacts c ON m.contact_id = c.id
                WHERE m.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY c.id
                ORDER BY message_count DESC
                LIMIT 10
            ", [$period]);
            
            // إحصائيات أنواع الرسائل
            $messageTypes = $this->db->select("
                SELECT 
                    message_type,
                    COUNT(*) as count,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful,
                    ROUND((COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) / COUNT(*)) * 100, 2) as success_rate
                FROM sent_messages
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY message_type
                ORDER BY count DESC
            ", [$period]);
            
            // حساب معدل النجاح العام
            $successRate = $overallStats['total_messages'] > 0 
                ? round((($overallStats['sent_count'] + $overallStats['delivered_count']) / $overallStats['total_messages']) * 100, 2)
                : 0;
            
            return $this->successResponse('History statistics retrieved successfully', [
                'period_info' => [
                    'days' => $period,
                    'start_date' => date('Y-m-d', strtotime("-{$period} days")),
                    'end_date' => date('Y-m-d'),
                    'generated_at' => date('Y-m-d H:i:s')
                ],
                'overall' => array_merge($overallStats, ['success_rate' => $successRate]),
                'daily_stats' => $dailyStats,
                'hourly_distribution' => $hourlyStats,
                'top_contacts' => $topContacts,
                'message_types' => $messageTypes,
                'summary' => [
                    'total_messages' => (int)$overallStats['total_messages'],
                    'success_rate' => $successRate . '%',
                    'failed_rate' => round(($overallStats['failed_count'] / max(1, $overallStats['total_messages'])) * 100, 2) . '%',
                    'avg_message_length' => $overallStats['avg_message_length'] . ' characters',
                    'unique_contacts' => (int)$overallStats['unique_contacts'],
                    'campaigns_used' => (int)$overallStats['campaigns_used']
                ]
            ]);
            
        } catch (Exception $e) {
            $this->logError('Get history stats error: ' . $e->getMessage());
            return $this->errorResponse('Failed to get history statistics', 500);
        }
    }
    
    /**
     * إضافة ملاحظة للرسالة
     */
    private function addMessageNote() {
        try {
            $input = $this->getRequestData();
            
            $messageId = $input['message_id'] ?? null;
            $note = trim($input['note'] ?? '');
            
            if (!$messageId || empty($note)) {
                return $this->errorResponse('Message ID and note are required', 400);
            }
            
            // التحقق من وجود الرسالة
            $message = $this->db->selectOne("SELECT id, notes FROM sent_messages WHERE id = ?", [$messageId]);
            if (!$message) {
                return $this->errorResponse('Message not found', 404);
            }
            
            // تحديث الملاحظة
            $updated = $this->db->execute("UPDATE sent_messages SET notes = ?, updated_at = NOW() WHERE id = ?", [$note, $messageId]);
            
            if (!$updated) {
                return $this->errorResponse('Failed to add note', 500);
            }
            
            // تسجيل النشاط
            $this->logActivity("Note added to message ID: $messageId", 'message_note_added');
            
            return $this->successResponse('Note added successfully', [
                'message_id' => (int)$messageId,
                'note' => $note,
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            
        } catch (Exception $e) {
            $this->logError('Add message note error: ' . $e->getMessage());
            return $this->errorResponse('Failed to add note', 500);
        }
    }
    
    /**
     * إعادة محاولة رسالة فاشلة
     */
    private function retryFailedMessage() {
        try {
            $input = $this->getRequestData();
            $messageId = $input['message_id'] ?? null;
            
            if (!$messageId) {
                return $this->errorResponse('Message ID is required', 400);
            }
            
            // التحقق من وجود الرسالة وحالتها
            $message = $this->db->selectOne("
                SELECT * FROM sent_messages 
                WHERE id = ? AND status = 'failed' AND retry_count < max_retries
            ", [$messageId]);
            
            if (!$message) {
                return $this->errorResponse('Message not found or cannot be retried', 404);
            }
            
            // تحديث حالة الرسالة للإعادة
            $updated = $this->db->execute("
                UPDATE sent_messages 
                SET status = 'pending', retry_count = retry_count + 1, updated_at = NOW() 
                WHERE id = ?
            ", [$messageId]);
            
            if (!$updated) {
                return $this->errorResponse('Failed to queue message for retry', 500);
            }
            
            // تسجيل النشاط
            $this->logActivity("Message retry initiated for ID: $messageId", 'message_retry');
            
            return $this->successResponse('Message queued for retry successfully', [
                'message_id' => (int)$messageId,
                'retry_count' => (int)$message['retry_count'] + 1,
                'max_retries' => (int)$message['max_retries'],
                'status' => 'pending'
            ]);
            
        } catch (Exception $e) {
            $this->logError('Retry failed message error: ' . $e->getMessage());
            return $this->errorResponse('Failed to retry message', 500);
        }
    }
    
    /**
     * تحديث حالة الرسالة
     */
    private function updateMessageStatus() {
        try {
            $input = $this->getRequestData();
            
            $messageId = $input['message_id'] ?? null;
            $status = $input['status'] ?? '';
            
            if (!$messageId || empty($status)) {
                return $this->errorResponse('Message ID and status are required', 400);
            }
            
            $validStatuses = ['pending', 'sent', 'delivered', 'read', 'failed', 'cancelled'];
            if (!in_array($status, $validStatuses)) {
                return $this->errorResponse('Invalid status', 400);
            }
            
            // تحديث الحالة مع timestamps المناسبة
            $updates = ["status = ?", "updated_at = NOW()"];
            $params = [$status];
            
            switch ($status) {
                case 'sent':
                    $updates[] = "sent_at = NOW()";
                    break;
                case 'delivered':
                    $updates[] = "delivered_at = NOW()";
                    break;
                case 'read':
                    $updates[] = "read_at = NOW()";
                    break;
            }
            
            $sql = "UPDATE sent_messages SET " . implode(', ', $updates) . " WHERE id = ?";
            $params[] = $messageId;
            
            $updated = $this->db->execute($sql, $params);
            
            if (!$updated) {
                return $this->errorResponse('Message not found or failed to update', 404);
            }
            
            // تسجيل النشاط
            $this->logActivity("Message status updated to $status for ID: $messageId", 'message_status_updated');
            
            return $this->successResponse('Message status updated successfully', [
                'message_id' => (int)$messageId,
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s')
            ]);
            
        } catch (Exception $e) {
            $this->logError('Update message status error: ' . $e->getMessage());
            return $this->errorResponse('Failed to update message status', 500);
        }
    }
    
    /**
     * أرشفة الرسائل
     */
    private function archiveMessages() {
        try {
            $input = $this->getRequestData();
            $messageIds = $input['message_ids'] ?? [];
            
            if (empty($messageIds) || !is_array($messageIds)) {
                return $this->errorResponse('Message IDs array is required', 400);
            }
            
            if (count($messageIds) > 100) {
                return $this->errorResponse('Maximum 100 messages can be archived at once', 400);
            }
            
            $placeholders = str_repeat('?,', count($messageIds) - 1) . '?';
            $updated = $this->db->execute(
                "UPDATE sent_messages SET is_archived = 1, updated_at = NOW() WHERE id IN ($placeholders)",
                $messageIds
            );
            
            // تسجيل النشاط
            $this->logActivity("Archived $updated messages", 'messages_archived');
            
            return $this->successResponse('Messages archived successfully', [
                'archived_count' => $updated,
                'message_ids' => array_map('intval', $messageIds)
            ]);
            
        } catch (Exception $e) {
            $this->logError('Archive messages error: ' . $e->getMessage());
            return $this->errorResponse('Failed to archive messages', 500);
        }
    }
    
    /**
     * حذف الرسائل
     */
    private function deleteMessages() {
        try {
            $input = $this->getRequestData();
            $messageIds = $input['message_ids'] ?? [];
            $permanent = $input['permanent'] ?? false;
            
            if (empty($messageIds) || !is_array($messageIds)) {
                return $this->errorResponse('Message IDs array is required', 400);
            }
            
            if (count($messageIds) > 100) {
                return $this->errorResponse('Maximum 100 messages can be deleted at once', 400);
            }
            
            $placeholders = str_repeat('?,', count($messageIds) - 1) . '?';
            
            if ($permanent) {
                // حذف نهائي
                $deleted = $this->db->execute(
                    "DELETE FROM sent_messages WHERE id IN ($placeholders)",
                    $messageIds
                );
                $action = 'permanently deleted';
            } else {
                // Soft delete
                $deleted = $this->db->execute(
                    "UPDATE sent_messages SET is_deleted = 1, deleted_at = NOW() WHERE id IN ($placeholders)",
                    $messageIds
                );
                $action = 'deleted';
            }
            
            // تسجيل النشاط
            $this->logActivity("$action $deleted messages", 'messages_deleted');
            
            return $this->successResponse("Messages $action successfully", [
                'deleted_count' => $deleted,
                'message_ids' => array_map('intval', $messageIds),
                'permanent' => $permanent
            ]);
            
        } catch (Exception $e) {
            $this->logError('Delete messages error: ' . $e->getMessage());
            return $this->errorResponse('Failed to delete messages', 500);
        }
    }
    
    /**
     * تنظيف الرسائل القديمة
     */
    private function cleanupOldMessages() {
        try {
            $days = min(365, max(7, (int)($_GET['days'] ?? 90)));
            
            // حذف الرسائل المحذوفة القديمة نهائياً
            $deletedCount = $this->db->execute("
                DELETE FROM sent_messages 
                WHERE is_deleted = 1 
                AND deleted_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ", [$days]);
            
            // أرشفة الرسائل القديمة جداً
            $archivedCount = $this->db->execute("
                UPDATE sent_messages 
                SET is_archived = 1 
                WHERE is_archived = 0 
                AND is_deleted = 0 
                AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ", [$days * 2]);
            
            // تسجيل النشاط
            $this->logActivity("Cleanup completed: $deletedCount deleted, $archivedCount archived", 'messages_cleanup');
            
            return $this->successResponse('Messages cleanup completed successfully', [
                'deleted_count' => $deletedCount,
                'archived_count' => $archivedCount,
                'cleanup_period' => "$days days",
                'archive_period' => ($days * 2) . " days"
            ]);
            
        } catch (Exception $e) {
            $this->logError('Cleanup old messages error: ' . $e->getMessage());
            return $this->errorResponse('Cleanup failed', 500);
        }
    }
    
    // ===== دوال مساعدة =====
    
    /**
     * الحصول على النشاط الأخير
     */
    private function getRecentActivity() {
        try {
            return $this->db->select("
                SELECT 
                    COUNT(*) as count,
                    status,
                    DATE(created_at) as date
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                GROUP BY status, DATE(created_at)
                ORDER BY date DESC, status
                LIMIT 20
            ");
        } catch (Exception $e) {
            return [];
        }
    }
    
    /**
     * وصف نطاق التاريخ
     */
    private function getDateRangeDescription($dateFrom, $dateTo) {
        if ($dateFrom && $dateTo) {
            return "من $dateFrom إلى $dateTo";
        } elseif ($dateFrom) {
            return "من $dateFrom";
        } elseif ($dateTo) {
            return "حتى $dateTo";
        } else {
            return "آخر {$this->defaultDateRange} يوم";
        }
    }
    
    /**
     * تمييز النص المطابق في البحث
     */
    private function highlightSearchTerm($text, $searchTerm) {
        if (empty($searchTerm)) {
            return $text;
        }
        
        return str_ireplace(
            $searchTerm,
            '<mark>' . $searchTerm . '</mark>',
            $text
        );
    }
    
    /**
     * الحصول على الحقول المبحوث فيها
     */
    private function getSearchedFields($searchType) {
        switch ($searchType) {
            case 'content': return ['message'];
            case 'phone': return ['phone'];
            case 'contact': return ['contact_name'];
            default: return ['message', 'phone', 'contact_name', 'notes'];
        }
    }
    
    /**
     * اقتراحات البحث
     */
    private function getSearchSuggestions($query, $resultCount) {
        $suggestions = [];
        
        if ($resultCount === 0) {
            $suggestions[] = 'تحقق من الإملاء';
            $suggestions[] = 'جرب كلمات مفتاحية أخرى';
            $suggestions[] = 'استخدم كلمات أقل في البحث';
        } elseif ($resultCount < 5) {
            $suggestions[] = 'جرب البحث في جميع الحقول';
            $suggestions[] = 'استخدم كلمات جزئية';
        }
        
        return $suggestions;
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
     * الحصول على بيانات الطلب
     */
    private function getRequestData() {
        $input = file_get_contents('php://input');
        
        if (empty($input)) {
            return $_POST;
        }
        
        $decoded = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logError('JSON decode error in history API: ' . json_last_error_msg());
            return null;
        }
        
        return $decoded;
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
     * تسجيل النشاط
     */
    private function logActivity($message, $action = 'history_api') {
        if (function_exists('logMessage')) {
            logMessage("History API: $message", 'INFO', 'history');
        }
        
        try {
            if ($this->db) {
                $this->db->execute("
                    INSERT INTO activity_log (action, description, ip_address, user_agent, created_at) 
                    VALUES (?, ?, ?, ?, NOW())
                ", [
                    $action,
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
            logError("History API: $message", 'history_error.log');
        } else {
            error_log("[" . date('Y-m-d H:i:s') . "] History API Error: $message");
        }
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
            'execution_time' => $this->getExecutionTime() . ' ms'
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
            ]
        ];
        
        if ($details !== null) {
            $response['error']['details'] = $details;
        }
        
        return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
    
    // ===== دوال إضافية (تنفيذ مبسط) =====
    
    private function exportHistory() {
        return $this->errorResponse('Export functionality not implemented yet', 501);
    }
    
    private function getSystemLogs() {
        return $this->errorResponse('System logs functionality not implemented yet', 501);
    }
    
    private function getCampaignHistory() {
        return $this->errorResponse('Campaign history functionality not implemented yet', 501);
    }
    
    private function getAdvancedAnalytics() {
        return $this->errorResponse('Advanced analytics functionality not implemented yet', 501);
    }
    
    private function getMessageTimeline() {
        return $this->errorResponse('Message timeline functionality not implemented yet', 501);
    }
    
    private function getDailySummary() {
        return $this->errorResponse('Daily summary functionality not implemented yet', 501);
    }
    
    private function markAsRead() {
        return $this->errorResponse('Mark as read functionality not implemented yet', 501);
    }
    
    private function performBulkAction() {
        return $this->errorResponse('Bulk action functionality not implemented yet', 501);
    }
    
    private function generateCustomReport() {
        return $this->errorResponse('Custom report functionality not implemented yet', 501);
    }
    
    private function updateMessageNote() {
        return $this->errorResponse('Update message note functionality not implemented yet', 501);
    }
    
    private function purgeFailedMessages() {
        return $this->errorResponse('Purge failed messages functionality not implemented yet', 501);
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
                'message' => 'Service unavailable - Database connection failed',
                'code' => 503,
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // تشغيل API
    $api = new HistoryAPI($pdo);
    echo $api->handleRequest();
    
} catch (Throwable $e) {
    if (function_exists('logError')) {
        logError('Critical history API error: ' . $e->getMessage(), 'critical.log');
    }
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => 'Internal server error',
            'code' => 500,
            'timestamp' => date('Y-m-d H:i:s')
        ]
    ], JSON_UNESCAPED_UNICODE);
}
?>