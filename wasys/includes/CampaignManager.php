<?php
/**
 * =====================================================
 * WaSys - Campaign Manager
 * =====================================================
 * مدير الحملات التسويقية الشامل
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * =====================================================
 */

if (!defined('WASYS_ACCESS')) {
    die('Direct access not allowed');
}

class CampaignManager {
    
    private $db;
    private $whatsappManager;
    private $maxCampaignContacts;
    private $defaultDelay;
    private $processingStatuses;
    
    /**
     * إنشاء مدير الحملات
     */
    public function __construct($database = null, $whatsappManager = null) {
        global $pdo, $globalWhatsApp;
        
        $this->db = $database ?: $pdo;
        $this->whatsappManager = $whatsappManager ?: $globalWhatsApp;
        $this->maxCampaignContacts = getConfig('max_campaign_contacts', 10000);
        $this->defaultDelay = getConfig('default_message_delay', 5);
        
        $this->processingStatuses = ['draft', 'scheduled', 'running', 'paused', 'completed', 'cancelled', 'failed'];
        
        if (!$this->db) {
            throw new Exception('Database connection required for CampaignManager');
        }
    }
    
    /**
     * إنشاء حملة جديدة
     */
    public function createCampaign($data) {
        try {
            // التحقق من البيانات المطلوبة
            $this->validateCampaignData($data);
            
            // تنظيف وتجهيز البيانات
            $campaignData = $this->prepareCampaignData($data);
            
            // بدء المعاملة
            $this->db->beginTransaction();
            
            // إنشاء الحملة
            $stmt = $this->db->prepare("
                INSERT INTO campaigns (
                    name, description, message_template, template_id, target_group,
                    target_contacts, total_contacts, status, priority, scheduled_at,
                    send_rate, delay_between_messages, media_type, media_path,
                    settings, filters, utm_parameters, budget, cost_per_message,
                    notes, created_by, created_at, updated_at
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
                )
            ");
            
            $stmt->execute([
                $campaignData['name'],
                $campaignData['description'],
                $campaignData['message_template'],
                $campaignData['template_id'],
                $campaignData['target_group'],
                json_encode($campaignData['target_contacts']),
                $campaignData['total_contacts'],
                $campaignData['status'],
                $campaignData['priority'],
                $campaignData['scheduled_at'],
                $campaignData['send_rate'],
                $campaignData['delay_between_messages'],
                $campaignData['media_type'],
                $campaignData['media_path'],
                json_encode($campaignData['settings']),
                json_encode($campaignData['filters']),
                json_encode($campaignData['utm_parameters']),
                $campaignData['budget'],
                $campaignData['cost_per_message'],
                $campaignData['notes'],
                $campaignData['created_by']
            ]);
            
            $campaignId = $this->db->lastInsertId();
            
            // إذا كانت الحملة مجدولة، إنشاء الرسائل المجدولة
            if ($campaignData['status'] === 'scheduled' && $campaignData['scheduled_at']) {
                $this->createScheduledMessages($campaignId, $campaignData);
            }
            
            // تسجيل النشاط
            $this->logActivity('campaign_created', "Created campaign: {$campaignData['name']}", $campaignId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'campaign_id' => $campaignId,
                'message' => 'Campaign created successfully'
            ];
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            $this->logError('Campaign creation failed: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * تحديث حملة موجودة
     */
    public function updateCampaign($campaignId, $data) {
        try {
            // التحقق من وجود الحملة
            $existingCampaign = $this->getCampaign($campaignId);
            if (!$existingCampaign) {
                throw new Exception('Campaign not found');
            }
            
            // التحقق من إمكانية التحديث
            if (!$this->canEditCampaign($existingCampaign['status'])) {
                throw new Exception('Cannot edit campaign in current status');
            }
            
            // تجهيز البيانات للتحديث
            $updateData = $this->prepareUpdateData($data, $existingCampaign);
            
            $this->db->beginTransaction();
            
            // تحديث الحملة
            $setClause = [];
            $params = [];
            
            foreach ($updateData as $field => $value) {
                $setClause[] = "$field = ?";
                $params[] = $value;
            }
            
            $params[] = $campaignId;
            
            $stmt = $this->db->prepare("
                UPDATE campaigns 
                SET " . implode(', ', $setClause) . ", updated_at = NOW()
                WHERE id = ?
            ");
            
            $stmt->execute($params);
            
            // تسجيل النشاط
            $this->logActivity('campaign_updated', "Updated campaign: {$existingCampaign['name']}", $campaignId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'message' => 'Campaign updated successfully'
            ];
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            $this->logError('Campaign update failed: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * بدء تشغيل الحملة
     */
    public function startCampaign($campaignId) {
        try {
            $campaign = $this->getCampaign($campaignId);
            if (!$campaign) {
                throw new Exception('Campaign not found');
            }
            
            if (!in_array($campaign['status'], ['draft', 'scheduled', 'paused'])) {
                throw new Exception('Campaign cannot be started from current status');
            }
            
            $this->db->beginTransaction();
            
            // تحديث حالة الحملة
            $stmt = $this->db->prepare("
                UPDATE campaigns 
                SET status = 'running', started_at = NOW(), updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$campaignId]);
            
            // إنشاء الرسائل المجدولة إذا لم تكن موجودة
            if ($campaign['status'] === 'draft') {
                $this->createScheduledMessages($campaignId, $campaign);
            } else {
                // تفعيل الرسائل المجدولة الموجودة
                $stmt = $this->db->prepare("
                    UPDATE scheduled_messages 
                    SET status = 'pending'
                    WHERE campaign_id = ? AND status = 'cancelled'
                ");
                $stmt->execute([$campaignId]);
            }
            
            // تسجيل النشاط
            $this->logActivity('campaign_started', "Started campaign: {$campaign['name']}", $campaignId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'message' => 'Campaign started successfully'
            ];
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            $this->logError('Campaign start failed: ' . $e->getMessage());
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إيقاف الحملة مؤقتاً
     */
    public function pauseCampaign($campaignId) {
        try {
            $campaign = $this->getCampaign($campaignId);
            if (!$campaign) {
                throw new Exception('Campaign not found');
            }
            
            if ($campaign['status'] !== 'running') {
                throw new Exception('Only running campaigns can be paused');
            }
            
            $this->db->beginTransaction();
            
            // تحديث حالة الحملة
            $stmt = $this->db->prepare("
                UPDATE campaigns 
                SET status = 'paused', updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$campaignId]);
            
            // إيقاف الرسائل المجدولة المعلقة
            $stmt = $this->db->prepare("
                UPDATE scheduled_messages 
                SET status = 'cancelled'
                WHERE campaign_id = ? AND status = 'pending'
            ");
            $stmt->execute([$campaignId]);
            
            // تسجيل النشاط
            $this->logActivity('campaign_paused', "Paused campaign: {$campaign['name']}", $campaignId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'message' => 'Campaign paused successfully'
            ];
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إلغاء الحملة
     */
    public function cancelCampaign($campaignId) {
        try {
            $campaign = $this->getCampaign($campaignId);
            if (!$campaign) {
                throw new Exception('Campaign not found');
            }
            
            if (in_array($campaign['status'], ['completed', 'cancelled'])) {
                throw new Exception('Campaign is already completed or cancelled');
            }
            
            $this->db->beginTransaction();
            
            // تحديث حالة الحملة
            $stmt = $this->db->prepare("
                UPDATE campaigns 
                SET status = 'cancelled', updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$campaignId]);
            
            // إلغاء جميع الرسائل المجدولة المعلقة
            $stmt = $this->db->prepare("
                UPDATE scheduled_messages 
                SET status = 'cancelled'
                WHERE campaign_id = ? AND status IN ('pending', 'processing')
            ");
            $stmt->execute([$campaignId]);
            
            // تسجيل النشاط
            $this->logActivity('campaign_cancelled', "Cancelled campaign: {$campaign['name']}", $campaignId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'message' => 'Campaign cancelled successfully'
            ];
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * الحصول على حملة بالمعرف
     */
    public function getCampaign($campaignId) {
        try {
            $stmt = $this->db->prepare("
                SELECT 
                    c.*,
                    mt.name as template_name,
                    u.full_name as created_by_name,
                    (SELECT COUNT(*) FROM scheduled_messages WHERE campaign_id = c.id) as scheduled_messages_count
                FROM campaigns c
                LEFT JOIN message_templates mt ON c.template_id = mt.id
                LEFT JOIN users u ON c.created_by = u.id
                WHERE c.id = ?
            ");
            
            $stmt->execute([$campaignId]);
            $campaign = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($campaign) {
                // تحويل البيانات JSON
                $campaign['target_contacts'] = json_decode($campaign['target_contacts'] ?? '[]', true);
                $campaign['settings'] = json_decode($campaign['settings'] ?? '{}', true);
                $campaign['filters'] = json_decode($campaign['filters'] ?? '{}', true);
                $campaign['utm_parameters'] = json_decode($campaign['utm_parameters'] ?? '{}', true);
                
                // إضافة الإحصائيات
                $campaign['statistics'] = $this->getCampaignStatistics($campaignId);
            }
            
            return $campaign;
            
        } catch (Exception $e) {
            $this->logError('Get campaign failed: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * الحصول على قائمة الحملات
     */
    public function getCampaigns($filters = [], $pagination = []) {
        try {
            $page = max(1, intval($pagination['page'] ?? 1));
            $limit = min(100, max(10, intval($pagination['limit'] ?? 20)));
            $offset = ($page - 1) * $limit;
            
            // بناء شروط البحث
            $whereConditions = ['1=1'];
            $params = [];
            
            if (!empty($filters['status'])) {
                $whereConditions[] = "c.status = ?";
                $params[] = $filters['status'];
            }
            
            if (!empty($filters['search'])) {
                $whereConditions[] = "(c.name LIKE ? OR c.description LIKE ?)";
                $searchTerm = "%{$filters['search']}%";
                $params[] = $searchTerm;
                $params[] = $searchTerm;
            }
            
            if (!empty($filters['created_by'])) {
                $whereConditions[] = "c.created_by = ?";
                $params[] = $filters['created_by'];
            }
            
            if (!empty($filters['date_from'])) {
                $whereConditions[] = "DATE(c.created_at) >= ?";
                $params[] = $filters['date_from'];
            }
            
            if (!empty($filters['date_to'])) {
                $whereConditions[] = "DATE(c.created_at) <= ?";
                $params[] = $filters['date_to'];
            }
            
            $whereClause = implode(' AND ', $whereConditions);
            
            // الحصول على العدد الإجمالي
            $countQuery = "SELECT COUNT(*) as total FROM campaigns c WHERE $whereClause";
            $stmt = $this->db->prepare($countQuery);
            $stmt->execute($params);
            $totalCount = $stmt->fetch()['total'];
            
            // الحصول على الحملات
            $query = "
                SELECT 
                    c.*,
                    mt.name as template_name,
                    u.full_name as created_by_name,
                    ROUND((c.delivered_count / NULLIF(c.sent_count, 0)) * 100, 2) as delivery_rate,
                    ROUND((c.read_count / NULLIF(c.delivered_count, 0)) * 100, 2) as read_rate
                FROM campaigns c
                LEFT JOIN message_templates mt ON c.template_id = mt.id
                LEFT JOIN users u ON c.created_by = u.id
                WHERE $whereClause
                ORDER BY c.created_at DESC
                LIMIT $limit OFFSET $offset
            ";
            
            $stmt = $this->db->prepare($query);
            $stmt->execute($params);
            $campaigns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // تنسيق البيانات
            foreach ($campaigns as &$campaign) {
                $campaign['id'] = (int)$campaign['id'];
                $campaign['total_contacts'] = (int)$campaign['total_contacts'];
                $campaign['sent_count'] = (int)$campaign['sent_count'];
                $campaign['delivered_count'] = (int)$campaign['delivered_count'];
                $campaign['read_count'] = (int)$campaign['read_count'];
                $campaign['failed_count'] = (int)$campaign['failed_count'];
                $campaign['reply_count'] = (int)$campaign['reply_count'];
                
                // تنسيق التواريخ
                $campaign['created_at_formatted'] = formatDate($campaign['created_at']);
                $campaign['scheduled_at_formatted'] = $campaign['scheduled_at'] ? formatDate($campaign['scheduled_at']) : null;
                $campaign['started_at_formatted'] = $campaign['started_at'] ? formatDate($campaign['started_at']) : null;
                $campaign['completed_at_formatted'] = $campaign['completed_at'] ? formatDate($campaign['completed_at']) : null;
                
                // حساب المدة
                if ($campaign['started_at'] && $campaign['completed_at']) {
                    $start = new DateTime($campaign['started_at']);
                    $end = new DateTime($campaign['completed_at']);
                    $campaign['duration'] = $start->diff($end)->format('%h ساعات %i دقائق');
                } elseif ($campaign['started_at']) {
                    $start = new DateTime($campaign['started_at']);
                    $now = new DateTime();
                    $campaign['duration'] = $start->diff($now)->format('%h ساعات %i دقائق');
                } else {
                    $campaign['duration'] = null;
                }
            }
            
            return [
                'success' => true,
                'campaigns' => $campaigns,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => $totalCount,
                    'total_pages' => ceil($totalCount / $limit),
                    'has_next' => $page < ceil($totalCount / $limit),
                    'has_prev' => $page > 1
                ]
            ];
            
        } catch (Exception $e) {
            $this->logError('Get campaigns failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إنشاء الرسائل المجدولة للحملة
     */
    private function createScheduledMessages($campaignId, $campaignData) {
        // الحصول على جهات الاتصال المستهدفة
        $contacts = $this->getTargetContacts($campaignData);
        
        if (empty($contacts)) {
            throw new Exception('No target contacts found for campaign');
        }
        
        $sendRate = $campaignData['send_rate'] ?? 10; // رسائل في الدقيقة
        $delay = $campaignData['delay_between_messages'] ?? $this->defaultDelay;
        $baseTime = new DateTime($campaignData['scheduled_at'] ?? 'now');
        
        $messageIndex = 0;
        
        foreach ($contacts as $contact) {
            // حساب وقت الإرسال
            $sendTime = clone $baseTime;
            $sendTime->add(new DateInterval('PT' . ($messageIndex * $delay) . 'S'));
            
            // استبدال المتغيرات في الرسالة
            $message = $this->replaceMessageVariables($campaignData['message_template'], $contact);
            
            // إنشاء الرسالة المجدولة
            $stmt = $this->db->prepare("
                INSERT INTO scheduled_messages (
                    contact_id, campaign_id, template_id, phone, message,
                    message_type, media_path, scheduled_at, status, priority,
                    created_by, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, NOW())
            ");
            
            $stmt->execute([
                $contact['id'],
                $campaignId,
                $campaignData['template_id'],
                $contact['phone'],
                $message,
                $campaignData['media_type'] ?? 'text',
                $campaignData['media_path'],
                $sendTime->format('Y-m-d H:i:s'),
                $campaignData['priority'] ?? 'normal',
                $campaignData['created_by']
            ]);
            
            $messageIndex++;
        }
        
        // تحديث عدد جهات الاتصال في الحملة
        $stmt = $this->db->prepare("
            UPDATE campaigns 
            SET total_contacts = ? 
            WHERE id = ?
        ");
        $stmt->execute([count($contacts), $campaignId]);
    }
    
    /**
     * الحصول على جهات الاتصال المستهدفة
     */
    private function getTargetContacts($campaignData) {
        $contacts = [];
        
        // إذا كانت هناك جهات اتصال محددة
        if (!empty($campaignData['target_contacts'])) {
            $contactIds = $campaignData['target_contacts'];
            $placeholders = str_repeat('?,', count($contactIds) - 1) . '?';
            
            $stmt = $this->db->prepare("
                SELECT id, name, phone, email
                FROM contacts 
                WHERE id IN ($placeholders) AND is_active = 1
            ");
            $stmt->execute($contactIds);
            $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        // إذا كان هناك مجموعة مستهدفة
        elseif (!empty($campaignData['target_group'])) {
            $stmt = $this->db->prepare("
                SELECT c.id, c.name, c.phone, c.email
                FROM contacts c
                JOIN contact_groups cg ON c.group_id = cg.id
                WHERE cg.group_name = ? AND c.is_active = 1
            ");
            $stmt->execute([$campaignData['target_group']]);
            $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        // إذا كانت هناك فلاتر
        elseif (!empty($campaignData['filters'])) {
            $contacts = $this->getContactsByFilters($campaignData['filters']);
        }
        
        // تطبيق حد الحد الأقصى للجهات
        if (count($contacts) > $this->maxCampaignContacts) {
            $contacts = array_slice($contacts, 0, $this->maxCampaignContacts);
        }
        
        return $contacts;
    }
    
    /**
     * الحصول على جهات الاتصال بالفلاتر
     */
    private function getContactsByFilters($filters) {
        $whereConditions = ['c.is_active = 1'];
        $params = [];
        
        if (!empty($filters['group_ids'])) {
            $placeholders = str_repeat('?,', count($filters['group_ids']) - 1) . '?';
            $whereConditions[] = "c.group_id IN ($placeholders)";
            $params = array_merge($params, $filters['group_ids']);
        }
        
        if (!empty($filters['tags'])) {
            foreach ($filters['tags'] as $tag) {
                $whereConditions[] = "JSON_CONTAINS(c.tags, ?)";
                $params[] = json_encode($tag);
            }
        }
        
        if (!empty($filters['city'])) {
            $whereConditions[] = "c.city = ?";
            $params[] = $filters['city'];
        }
        
        if (!empty($filters['date_from'])) {
            $whereConditions[] = "c.created_at >= ?";
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $whereConditions[] = "c.created_at <= ?";
            $params[] = $filters['date_to'];
        }
        
        $whereClause = implode(' AND ', $whereConditions);
        
        $stmt = $this->db->prepare("
            SELECT c.id, c.name, c.phone, c.email
            FROM contacts c
            WHERE $whereClause
            ORDER BY c.created_at DESC
        ");
        
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * استبدال المتغيرات في الرسالة
     */
    private function replaceMessageVariables($message, $contact) {
        $variables = [
            '{name}' => $contact['name'],
            '{phone}' => $contact['phone'],
            '{email}' => $contact['email'] ?? '',
            '{first_name}' => explode(' ', $contact['name'])[0],
            '{date}' => date('d/m/Y'),
            '{time}' => date('H:i'),
            '{company_name}' => getConfig('company_name', 'شركتنا')
        ];
        
        return str_replace(array_keys($variables), array_values($variables), $message);
    }
    
    /**
     * الحصول على إحصائيات الحملة
     */
    public function getCampaignStatistics($campaignId) {
        try {
            $stats = [];
            
            // إحصائيات الرسائل
            $stmt = $this->db->prepare("
                SELECT 
                    COUNT(*) as total_messages,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent_messages,
                    SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_messages,
                    SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END) as read_messages,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_messages
                FROM sent_messages 
                WHERE campaign_id = ?
            ");
            $stmt->execute([$campaignId]);
            $messageStats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // إحصائيات الرسائل المجدولة
            $stmt = $this->db->prepare("
                SELECT 
                    COUNT(*) as total_scheduled,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_scheduled,
                    SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing_scheduled,
                    SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent_scheduled,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_scheduled,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_scheduled
                FROM scheduled_messages 
                WHERE campaign_id = ?
            ");
            $stmt->execute([$campaignId]);
            $scheduledStats = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // حساب المعدلات
            $totalSent = $messageStats['sent_messages'] + $messageStats['delivered_messages'] + $messageStats['read_messages'];
            $deliveryRate = $totalSent > 0 ? round(($messageStats['delivered_messages'] + $messageStats['read_messages']) / $totalSent * 100, 2) : 0;
            $readRate = $messageStats['delivered_messages'] > 0 ? round($messageStats['read_messages'] / $messageStats['delivered_messages'] * 100, 2) : 0;
            $failureRate = $messageStats['total_messages'] > 0 ? round($messageStats['failed_messages'] / $messageStats['total_messages'] * 100, 2) : 0;
            
            return [
                'messages' => $messageStats,
                'scheduled' => $scheduledStats,
                'rates' => [
                    'delivery_rate' => $deliveryRate,
                    'read_rate' => $readRate,
                    'failure_rate' => $failureRate
                ],
                'progress' => [
                    'total' => $scheduledStats['total_scheduled'],
                    'completed' => $scheduledStats['sent_scheduled'],
                    'remaining' => $scheduledStats['pending_scheduled'] + $scheduledStats['processing_scheduled'],
                    'percentage' => $scheduledStats['total_scheduled'] > 0 ? 
                        round($scheduledStats['sent_scheduled'] / $scheduledStats['total_scheduled'] * 100, 2) : 0
                ]
            ];
            
        } catch (Exception $e) {
            $this->logError('Get campaign statistics failed: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * حذف حملة
     */
    public function deleteCampaign($campaignId) {
        try {
            $campaign = $this->getCampaign($campaignId);
            if (!$campaign) {
                throw new Exception('Campaign not found');
            }
            
            if ($campaign['status'] === 'running') {
                throw new Exception('Cannot delete running campaign. Please stop it first.');
            }
            
            $this->db->beginTransaction();
            
            // حذف الرسائل المجدولة
            $stmt = $this->db->prepare("DELETE FROM scheduled_messages WHERE campaign_id = ?");
            $stmt->execute([$campaignId]);
            
            // حذف الحملة
            $stmt = $this->db->prepare("DELETE FROM campaigns WHERE id = ?");
            $stmt->execute([$campaignId]);
            
            // تسجيل النشاط
            $this->logActivity('campaign_deleted', "Deleted campaign: {$campaign['name']}", $campaignId);
            
            $this->db->commit();
            
            return [
                'success' => true,
                'message' => 'Campaign deleted successfully'
            ];
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * معالجة الرسائل المجدولة للحملات
     */
    public function processScheduledCampaigns() {
        try {
            // الحصول على الرسائل المجدولة الجاهزة للإرسال
            $stmt = $this->db->prepare("
                SELECT sm.*, c.name as campaign_name, c.send_rate, c.delay_between_messages
                FROM scheduled_messages sm
                JOIN campaigns c ON sm.campaign_id = c.id
                WHERE sm.status = 'pending' 
                AND sm.scheduled_at <= NOW()
                AND c.status = 'running'
                ORDER BY sm.priority DESC, sm.scheduled_at ASC
                LIMIT 50
            ");
            
            $stmt->execute();
            $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $processed = 0;
            $failed = 0;
            
            foreach ($messages as $message) {
                try {
                    // تحديث حالة الرسالة إلى "processing"
                    $this->updateScheduledMessageStatus($message['id'], 'processing');
                    
                    // إرسال الرسالة
                    $result = $this->sendCampaignMessage($message);
                    
                    if ($result['success']) {
                        $this->updateScheduledMessageStatus($message['id'], 'sent', $result['sent_message_id']);
                        $processed++;
                    } else {
                        $this->updateScheduledMessageStatus($message['id'], 'failed', null, $result['error']);
                        $failed++;
                    }
                    
                    // تأخير بين الرسائل
                    if (!empty($message['delay_between_messages']) && $message['delay_between_messages'] > 0) {
                        sleep($message['delay_between_messages']);
                    }
                    
                } catch (Exception $e) {
                    $this->updateScheduledMessageStatus($message['id'], 'failed', null, $e->getMessage());
                    $failed++;
                }
            }
            
            // تحديث إحصائيات الحملات
            $this->updateCampaignStatistics();
            
            return [
                'success' => true,
                'processed' => $processed,
                'failed' => $failed,
                'total' => count($messages)
            ];
            
        } catch (Exception $e) {
            $this->logError('Process scheduled campaigns failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * إرسال رسالة حملة
     */
    private function sendCampaignMessage($scheduledMessage) {
        try {
            if (!$this->whatsappManager) {
                throw new Exception('WhatsApp manager not available');
            }
            
            // تجهيز بيانات الرسالة
            $messageData = [
                'phone' => $scheduledMessage['phone'],
                'message' => $scheduledMessage['message'],
                'contact_id' => $scheduledMessage['contact_id'],
                'campaign_id' => $scheduledMessage['campaign_id'],
                'template_id' => $scheduledMessage['template_id'],
                'message_type' => $scheduledMessage['message_type'],
                'media_path' => $scheduledMessage['media_path'],
                'priority' => $scheduledMessage['priority']
            ];
            
            // إرسال الرسالة
            if ($scheduledMessage['message_type'] === 'text') {
                $result = $this->whatsappManager->sendMessage(
                    $scheduledMessage['phone'],
                    $scheduledMessage['message']
                );
            } else {
                $result = $this->whatsappManager->sendMediaMessage(
                    $scheduledMessage['phone'],
                    $scheduledMessage['media_path'],
                    $scheduledMessage['message']
                );
            }
            
            if ($result['success']) {
                // حفظ الرسالة المرسلة في قاعدة البيانات
                $sentMessageId = $this->saveSentMessage($messageData, $result);
                
                return [
                    'success' => true,
                    'sent_message_id' => $sentMessageId,
                    'whatsapp_message_id' => $result['message_id'] ?? null
                ];
            } else {
                return [
                    'success' => false,
                    'error' => $result['error'] ?? 'Unknown error'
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
     * حفظ الرسالة المرسلة
     */
    private function saveSentMessage($messageData, $whatsappResult) {
        $stmt = $this->db->prepare("
            INSERT INTO sent_messages (
                whatsapp_message_id, contact_id, campaign_id, template_id,
                phone, message, message_type, media_path, status,
                priority, sent_at, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'sent', ?, NOW(), ?, NOW())
        ");
        
        $stmt->execute([
            $whatsappResult['message_id'] ?? null,
            $messageData['contact_id'],
            $messageData['campaign_id'],
            $messageData['template_id'],
            $messageData['phone'],
            $messageData['message'],
            $messageData['message_type'],
            $messageData['media_path'],
            $messageData['priority'],
            $_SESSION['user_id'] ?? null
        ]);
        
        return $this->db->lastInsertId();
    }
    
    /**
     * تحديث حالة الرسالة المجدولة
     */
    private function updateScheduledMessageStatus($messageId, $status, $sentMessageId = null, $errorMessage = null) {
        $stmt = $this->db->prepare("
            UPDATE scheduled_messages 
            SET status = ?, sent_message_id = ?, error_message = ?, updated_at = NOW()
            WHERE id = ?
        ");
        
        $stmt->execute([$status, $sentMessageId, $errorMessage, $messageId]);
    }
    
    /**
     * تحديث إحصائيات الحملات
     */
    private function updateCampaignStatistics() {
        $stmt = $this->db->query("
            UPDATE campaigns c SET
                sent_count = (
                    SELECT COUNT(*) FROM sent_messages 
                    WHERE campaign_id = c.id AND status != 'pending'
                ),
                delivered_count = (
                    SELECT COUNT(*) FROM sent_messages 
                    WHERE campaign_id = c.id AND status IN ('delivered', 'read')
                ),
                read_count = (
                    SELECT COUNT(*) FROM sent_messages 
                    WHERE campaign_id = c.id AND status = 'read'
                ),
                failed_count = (
                    SELECT COUNT(*) FROM sent_messages 
                    WHERE campaign_id = c.id AND status = 'failed'
                ),
                success_rate = (
                    SELECT 
                        CASE 
                            WHEN COUNT(*) > 0 
                            THEN ROUND((SUM(CASE WHEN status IN ('delivered', 'read') THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2)
                            ELSE 0
                        END
                    FROM sent_messages 
                    WHERE campaign_id = c.id AND status != 'pending'
                )
            WHERE c.status IN ('running', 'paused')
        ");
        
        // تحديث حالة الحملات المكتملة
        $stmt = $this->db->query("
            UPDATE campaigns c SET 
                status = 'completed',
                completed_at = NOW()
            WHERE c.status = 'running' 
            AND NOT EXISTS (
                SELECT 1 FROM scheduled_messages 
                WHERE campaign_id = c.id AND status IN ('pending', 'processing')
            )
        ");
    }
    
    /**
     * التحقق من صحة بيانات الحملة
     */
    private function validateCampaignData($data) {
        $required = ['name', 'message_template'];
        
        foreach ($required as $field) {
            if (empty($data[$field])) {
                throw new Exception("Field '$field' is required");
            }
        }
        
        // التحقق من طول الاسم
        if (strlen($data['name']) > 255) {
            throw new Exception('Campaign name is too long');
        }
        
        // التحقق من طول الرسالة
        $maxLength = getConfig('max_message_length', 4096);
        if (strlen($data['message_template']) > $maxLength) {
            throw new Exception("Message template is too long (max: $maxLength characters)");
        }
        
        // التحقق من تاريخ الجدولة
        if (!empty($data['scheduled_at'])) {
            $scheduledTime = strtotime($data['scheduled_at']);
            if ($scheduledTime === false || $scheduledTime < time()) {
                throw new Exception('Invalid scheduled time');
            }
        }
        
        // التحقق من معدل الإرسال
        if (isset($data['send_rate']) && ($data['send_rate'] < 1 || $data['send_rate'] > 100)) {
            throw new Exception('Send rate must be between 1 and 100 messages per minute');
        }
    }
    
    /**
     * تجهيز بيانات الحملة
     */
    private function prepareCampaignData($data) {
        return [
            'name' => trim($data['name']),
            'description' => trim($data['description'] ?? ''),
            'message_template' => trim($data['message_template']),
            'template_id' => !empty($data['template_id']) ? intval($data['template_id']) : null,
            'target_group' => $data['target_group'] ?? null,
            'target_contacts' => $data['target_contacts'] ?? [],
            'total_contacts' => 0,
            'status' => $data['status'] ?? 'draft',
            'priority' => $data['priority'] ?? 'normal',
            'scheduled_at' => !empty($data['scheduled_at']) ? $data['scheduled_at'] : null,
            'send_rate' => intval($data['send_rate'] ?? 10),
            'delay_between_messages' => intval($data['delay_between_messages'] ?? $this->defaultDelay),
            'media_type' => $data['media_type'] ?? 'none',
            'media_path' => $data['media_path'] ?? null,
            'settings' => $data['settings'] ?? [],
            'filters' => $data['filters'] ?? [],
            'utm_parameters' => $data['utm_parameters'] ?? [],
            'budget' => !empty($data['budget']) ? floatval($data['budget']) : null,
            'cost_per_message' => !empty($data['cost_per_message']) ? floatval($data['cost_per_message']) : null,
            'notes' => trim($data['notes'] ?? ''),
            'created_by' => $_SESSION['user_id'] ?? null
        ];
    }
    
    /**
     * تجهيز بيانات التحديث
     */
    private function prepareUpdateData($data, $existing) {
        $updateData = [];
        
        $allowedFields = [
            'name', 'description', 'message_template', 'template_id',
            'scheduled_at', 'send_rate', 'delay_between_messages',
            'media_type', 'media_path', 'settings', 'filters',
            'utm_parameters', 'budget', 'cost_per_message', 'notes'
        ];
        
        foreach ($allowedFields as $field) {
            if (isset($data[$field]) && $data[$field] !== $existing[$field]) {
                if (in_array($field, ['settings', 'filters', 'utm_parameters'])) {
                    $updateData[$field] = json_encode($data[$field]);
                } else {
                    $updateData[$field] = $data[$field];
                }
            }
        }
        
        if (!empty($updateData)) {
            $updateData['updated_by'] = $_SESSION['user_id'] ?? null;
        }
        
        return $updateData;
    }
    
    /**
     * التحقق من إمكانية تعديل الحملة
     */
    private function canEditCampaign($status) {
        return in_array($status, ['draft', 'scheduled', 'paused']);
    }
    
    /**
     * تسجيل الأخطاء
     */
    private function logError($message) {
        if (function_exists('logError')) {
            logError('CampaignManager: ' . $message);
        }
    }
    
    /**
     * تسجيل الأنشطة
     */
    private function logActivity($action, $description, $entityId = null) {
        if (function_exists('logActivity')) {
            logActivity($action, $description, $entityId);
        }
    }
}
?>