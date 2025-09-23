<?php
/**
 * =====================================================
 * WaSys - Contact Manager
 * =====================================================
 * مدير جهات الاتصال المتقدم مع إدارة شاملة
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
 * فئة إدارة جهات الاتصال المتقدمة
 */
class ContactManager {
    private $db;
    private $allowedFileTypes;
    private $maxImportSize;
    private $duplicateHandling;
    
    /**
     * إنشاء مدير جهات الاتصال
     */
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->allowedFileTypes = ['csv', 'xlsx', 'xls', 'txt'];
        $this->maxImportSize = MAX_CONTACT_IMPORT ?? 1000;
        $this->duplicateHandling = 'skip'; // skip, update, merge
        
        if (!$this->db) {
            throw new Exception('Database connection required for ContactManager');
        }
    }
    
    /**
     * إضافة جهة اتصال جديدة
     */
    public function addContact($data) {
        try {
            // التحقق من البيانات المطلوبة
            $validation = $this->validateContactData($data);
            if (!$validation['valid']) {
                return [
                    'success' => false,
                    'message' => $validation['message'],
                    'errors' => $validation['errors'] ?? []
                ];
            }
            
            // تنظيف البيانات
            $cleanData = $this->sanitizeContactData($data);
            
            // التحقق من عدم التكرار
            $duplicate = $this->checkDuplicate($cleanData['phone'], $cleanData['email']);
            if ($duplicate['exists']) {
                return [
                    'success' => false,
                    'message' => 'Contact already exists',
                    'duplicate_field' => $duplicate['field'],
                    'existing_contact_id' => $duplicate['contact_id']
                ];
            }
            
            // التأكد من وجود المجموعة
            $this->ensureGroupExists($cleanData['group_name']);
            
            // إدراج جهة الاتصال
            $sql = "
                INSERT INTO contacts 
                (name, phone, email, company, position, group_name, tags, custom_fields, notes, is_active, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ";
            
            $params = [
                $cleanData['name'],
                $cleanData['phone'],
                $cleanData['email'],
                $cleanData['company'],
                $cleanData['position'],
                $cleanData['group_name'],
                json_encode($cleanData['tags']),
                json_encode($cleanData['custom_fields']),
                $cleanData['notes'],
                $cleanData['is_active'] ? 1 : 0
            ];
            
            $contactId = $this->db->insert($sql, $params);
            
            if ($contactId) {
                // تسجيل النشاط
                $this->logActivity('contact_added', "New contact added: {$cleanData['name']}", $contactId);
                
                // تحديث إحصائيات المجموعة
                $this->updateGroupStats($cleanData['group_name']);
                
                return [
                    'success' => true,
                    'message' => 'Contact added successfully',
                    'contact_id' => $contactId,
                    'contact' => array_merge($cleanData, ['id' => $contactId])
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Failed to add contact'
            ];
            
        } catch (Exception $e) {
            $this->logError('Add contact error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error while adding contact'
            ];
        }
    }
    
    /**
     * تحديث جهة اتصال
     */
    public function updateContact($contactId, $data) {
        try {
            // التحقق من وجود جهة الاتصال
            $existingContact = $this->getContactById($contactId);
            if (!$existingContact) {
                return [
                    'success' => false,
                    'message' => 'Contact not found'
                ];
            }
            
            // التحقق من البيانات
            $validation = $this->validateContactData($data, $contactId);
            if (!$validation['valid']) {
                return [
                    'success' => false,
                    'message' => $validation['message'],
                    'errors' => $validation['errors'] ?? []
                ];
            }
            
            // تنظيف البيانات
            $cleanData = $this->sanitizeContactData($data);
            
            // إعداد البيانات للتحديث
            $updateFields = [];
            $updateParams = [];
            
            foreach (['name', 'phone', 'email', 'company', 'position', 'group_name', 'notes'] as $field) {
                if (isset($cleanData[$field]) && $cleanData[$field] !== $existingContact[$field]) {
                    $updateFields[] = "$field = ?";
                    $updateParams[] = $cleanData[$field];
                }
            }
            
            // معالجة الحقول الخاصة
            if (isset($cleanData['tags'])) {
                $updateFields[] = "tags = ?";
                $updateParams[] = json_encode($cleanData['tags']);
            }
            
            if (isset($cleanData['custom_fields'])) {
                $updateFields[] = "custom_fields = ?";
                $updateParams[] = json_encode($cleanData['custom_fields']);
            }
            
            if (isset($cleanData['is_active'])) {
                $updateFields[] = "is_active = ?";
                $updateParams[] = $cleanData['is_active'] ? 1 : 0;
            }
            
            if (empty($updateFields)) {
                return [
                    'success' => false,
                    'message' => 'No changes detected'
                ];
            }
            
            // تحديث التوقيت
            $updateFields[] = "updated_at = NOW()";
            $updateParams[] = $contactId;
            
            // تنفيذ التحديث
            $sql = "UPDATE contacts SET " . implode(', ', $updateFields) . " WHERE id = ?";
            $updated = $this->db->execute($sql, $updateParams);
            
            if ($updated) {
                // تسجيل النشاط
                $this->logActivity('contact_updated', "Contact updated: {$cleanData['name']}", $contactId);
                
                // الحصول على البيانات المحدثة
                $updatedContact = $this->getContactById($contactId);
                
                return [
                    'success' => true,
                    'message' => 'Contact updated successfully',
                    'contact' => $updatedContact
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Failed to update contact'
            ];
            
        } catch (Exception $e) {
            $this->logError('Update contact error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error while updating contact'
            ];
        }
    }
    
    /**
     * حذف جهة اتصال
     */
    public function deleteContact($contactId) {
        try {
            $contact = $this->getContactById($contactId);
            if (!$contact) {
                return [
                    'success' => false,
                    'message' => 'Contact not found'
                ];
            }
            
            // حذف جهة الاتصال
            $deleted = $this->db->execute("DELETE FROM contacts WHERE id = ?", [$contactId]);
            
            if ($deleted) {
                // تسجيل النشاط
                $this->logActivity('contact_deleted', "Contact deleted: {$contact['name']}", $contactId);
                
                return [
                    'success' => true,
                    'message' => 'Contact deleted successfully'
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Failed to delete contact'
            ];
            
        } catch (Exception $e) {
            $this->logError('Delete contact error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error while deleting contact'
            ];
        }
    }
    
    /**
     * الحصول على جهة اتصال بواسطة ID
     */
    public function getContactById($contactId) {
        try {
            $contact = $this->db->selectOne("
                SELECT c.*, 
                       cg.description as group_description,
                       cg.color as group_color,
                       (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id) as message_count,
                       (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id AND sm.status = 'delivered') as received_count,
                       (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id) as interaction_count
                FROM contacts c
                LEFT JOIN contact_groups cg ON c.group_name = cg.group_name
                WHERE c.id = ?
            ", [$contactId]);
            
            if ($contact) {
                // تحويل البيانات JSON
                $contact['tags'] = json_decode($contact['tags'], true) ?: [];
                $contact['custom_fields'] = json_decode($contact['custom_fields'], true) ?: [];
                $contact['is_active'] = (bool)$contact['is_active'];
                $contact['is_blocked'] = (bool)$contact['is_blocked'];
                $contact['message_count'] = (int)$contact['message_count'];
                $contact['received_count'] = (int)$contact['received_count'];
                $contact['interaction_count'] = (int)$contact['interaction_count'];
            }
            
            return $contact;
            
        } catch (Exception $e) {
            $this->logError('Get contact by ID error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * البحث في جهات الاتصال
     */
    public function searchContacts($query, $filters = [], $pagination = []) {
        try {
            $page = max(1, $pagination['page'] ?? 1);
            $limit = min(100, max(10, $pagination['limit'] ?? 20));
            $offset = ($page - 1) * $limit;
            
            // بناء شروط البحث - التصحيح المطلوب
            $whereConditions = [];
            $params = [];
            
            // البحث النصي
            if (!empty($query)) {
                $searchTerm = '%' . $query . '%';
                $whereConditions[] = "(c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.company LIKE ? OR c.notes LIKE ?)";
                $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm, $searchTerm, $searchTerm]);
            }
            
            // فلاتر إضافية
            if (!empty($filters['group'])) {
                $whereConditions[] = "c.group_name = ?";
                $params[] = $filters['group'];
            }
            
            // التصحيح: شرط is_active ديناميكي
            if (isset($filters['is_active'])) {
                $whereConditions[] = "c.is_active = ?";
                $params[] = $filters['is_active'] ? 1 : 0;
            } elseif (isset($filters['status'])) {
                if ($filters['status'] === 'active') {
                    $whereConditions[] = "c.is_active = 1";
                } elseif ($filters['status'] === 'inactive') {
                    $whereConditions[] = "c.is_active = 0";
                }
                // إذا كان 'all' فلا نضيف أي شرط
            }
            
            if (!empty($filters['tags'])) {
                $tags = is_array($filters['tags']) ? $filters['tags'] : [$filters['tags']];
                $tagConditions = [];
                foreach ($tags as $tag) {
                    $tagConditions[] = "JSON_CONTAINS(c.tags, ?)";
                    $params[] = json_encode($tag);
                }
                $whereConditions[] = '(' . implode(' OR ', $tagConditions) . ')';
            }
            
            if (!empty($filters['created_from'])) {
                $whereConditions[] = "DATE(c.created_at) >= ?";
                $params[] = $filters['created_from'];
            }
            
            if (!empty($filters['created_to'])) {
                $whereConditions[] = "DATE(c.created_at) <= ?";
                $params[] = $filters['created_to'];
            }
            
            $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
            
            // ترتيب النتائج
            $sort = $filters['sort'] ?? 'name';
            $order = strtoupper($filters['order'] ?? 'ASC');
            
            $allowedSorts = ['name', 'created_at', 'updated_at', 'phone', 'last_interaction'];
            $sort = in_array($sort, $allowedSorts) ? $sort : 'name';
            $order = in_array($order, ['ASC', 'DESC']) ? $order : 'ASC';
            
            // حساب العدد الإجمالي
            $countSql = "SELECT COUNT(*) as total FROM contacts c $whereClause";
            $totalCount = $this->db->selectOne($countSql, $params)['total'];
            
            // الحصول على النتائج
            $sql = "
                SELECT 
                    c.*,
                    cg.description as group_description,
                    cg.color as group_color,
                    (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id) as message_count,
                    (SELECT MAX(sm.sent_at) FROM sent_messages sm WHERE sm.contact_id = c.id) as last_message_date
                FROM contacts c
                LEFT JOIN contact_groups cg ON c.group_name = cg.group_name
                $whereClause
                ORDER BY c.$sort $order
                LIMIT $limit OFFSET $offset
            ";
            
            $contacts = $this->db->select($sql, $params);
            
            // تنسيق البيانات
            foreach ($contacts as &$contact) {
                $contact['tags'] = json_decode($contact['tags'], true) ?: [];
                $contact['custom_fields'] = json_decode($contact['custom_fields'], true) ?: [];
                $contact['is_active'] = (bool)$contact['is_active'];
                $contact['is_blocked'] = (bool)$contact['is_blocked'];
                $contact['message_count'] = (int)$contact['message_count'];
                $contact['interaction_count'] = (int)$contact['interaction_count'];
            }
            
            return [
                'success' => true,
                'contacts' => $contacts,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => (int)$totalCount,
                    'total_pages' => ceil($totalCount / $limit),
                    'has_next' => $page * $limit < $totalCount,
                    'has_prev' => $page > 1
                ],
                'search_info' => [
                    'query' => $query,
                    'filters' => $filters,
                    'results_count' => count($contacts)
                ]
            ];
            
        } catch (Exception $e) {
            $this->logError('Search contacts error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Search failed',
                'contacts' => [],
                'pagination' => null
            ];
        }
    }
    
    /**
     * استيراد جهات اتصال من ملف
     */
    public function importContacts($filePath, $options = []) {
        try {
            // التحقق من وجود الملف
            if (!file_exists($filePath)) {
                return [
                    'success' => false,
                    'message' => 'File not found'
                ];
            }
            
            // التحقق من نوع الملف
            $fileExtension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
            if (!in_array($fileExtension, $this->allowedFileTypes)) {
                return [
                    'success' => false,
                    'message' => 'Unsupported file type. Allowed: ' . implode(', ', $this->allowedFileTypes)
                ];
            }
            
            // قراءة البيانات حسب نوع الملف
            $data = $this->readImportFile($filePath, $fileExtension);
            if (!$data['success']) {
                return $data;
            }
            
            $contacts = $data['contacts'];
            $duplicateAction = $options['duplicate_action'] ?? 'skip'; // skip, update, merge
            $defaultGroup = $options['default_group'] ?? 'imported';
            
            $results = [
                'success' => true,
                'total_processed' => 0,
                'imported' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => []
            ];
            
            foreach ($contacts as $index => $contactData) {
                $results['total_processed']++;
                
                // تنظيف البيانات
                $cleanData = $this->sanitizeContactData($contactData);
                $cleanData['group_name'] = $cleanData['group_name'] ?: $defaultGroup;
                
                // التحقق من صحة البيانات
                $validation = $this->validateContactData($cleanData);
                if (!$validation['valid']) {
                    $results['errors'][] = [
                        'row' => $index + 1,
                        'error' => $validation['message'],
                        'data' => $contactData
                    ];
                    $results['skipped']++;
                    continue;
                }
                
                // التحقق من التكرار
                $duplicate = $this->checkDuplicate($cleanData['phone'], $cleanData['email']);
                
                if ($duplicate['exists']) {
                    if ($duplicateAction === 'skip') {
                        $results['skipped']++;
                        continue;
                    } elseif ($duplicateAction === 'update') {
                        $updateResult = $this->updateContact($duplicate['contact_id'], $cleanData);
                        if ($updateResult['success']) {
                            $results['updated']++;
                        } else {
                            $results['errors'][] = [
                                'row' => $index + 1,
                                'error' => 'Failed to update: ' . $updateResult['message'],
                                'data' => $contactData
                            ];
                            $results['skipped']++;
                        }
                        continue;
                    }
                }
                
                // إضافة جهة اتصال جديدة
                $addResult = $this->addContact($cleanData);
                if ($addResult['success']) {
                    $results['imported']++;
                } else {
                    $results['errors'][] = [
                        'row' => $index + 1,
                        'error' => 'Failed to import: ' . $addResult['message'],
                        'data' => $contactData
                    ];
                    $results['skipped']++;
                }
            }
            
            // تسجيل النشاط
            $this->logActivity('contacts_imported', 
                "Imported {$results['imported']} contacts, updated {$results['updated']}, skipped {$results['skipped']}");
            
            return $results;
            
        } catch (Exception $e) {
            $this->logError('Import contacts error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Import failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * تصدير جهات الاتصال
     */
    public function exportContacts($filters = [], $format = 'csv') {
        try {
            // الحصول على جهات الاتصال
            $searchResult = $this->searchContacts('', $filters, ['limit' => 10000]);
            if (!$searchResult['success']) {
                return $searchResult;
            }
            
            $contacts = $searchResult['contacts'];
            
            // إنشاء اسم الملف
            $timestamp = date('Y-m-d_H-i-s');
            $filename = "contacts_export_{$timestamp}.{$format}";
            $filePath = TEMP_DIR . $filename;
            
            // تصدير حسب التنسيق
            switch ($format) {
                case 'csv':
                    $success = $this->exportToCSV($contacts, $filePath);
                    break;
                case 'json':
                    $success = $this->exportToJSON($contacts, $filePath);
                    break;
                default:
                    return [
                        'success' => false,
                        'message' => 'Unsupported export format'
                    ];
            }
            
            if ($success) {
                // تسجيل النشاط
                $this->logActivity('contacts_exported', "Exported {count($contacts)} contacts to {$format}");
                
                return [
                    'success' => true,
                    'message' => 'Contacts exported successfully',
                    'file_path' => $filePath,
                    'filename' => $filename,
                    'total_exported' => count($contacts)
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Failed to export contacts'
            ];
            
        } catch (Exception $e) {
            $this->logError('Export contacts error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Export failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * إدارة مجموعات جهات الاتصال
     */
    public function getContactGroups() {
        try {
            $groups = $this->db->select("
                SELECT 
                    cg.*,
                    COUNT(c.id) as contact_count,
                    COUNT(CASE WHEN c.is_active = 1 THEN 1 END) as active_count
                FROM contact_groups cg
                LEFT JOIN contacts c ON cg.group_name = c.group_name
                GROUP BY cg.id
                ORDER BY cg.sort_order, cg.group_name
            ");
            
            return [
                'success' => true,
                'groups' => $groups
            ];
            
        } catch (Exception $e) {
            $this->logError('Get contact groups error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to get contact groups'
            ];
        }
    }
    
    /**
     * إضافة مجموعة جديدة
     */
    public function addContactGroup($data) {
        try {
            $cleanData = [
                'group_name' => trim($data['group_name'] ?? ''),
                'description' => trim($data['description'] ?? ''),
                'color' => $data['color'] ?? '#3B82F6',
                'icon' => $data['icon'] ?? 'users'
            ];
            
            if (empty($cleanData['group_name'])) {
                return [
                    'success' => false,
                    'message' => 'Group name is required'
                ];
            }
            
            // التحقق من عدم التكرار
            $existing = $this->db->selectOne("SELECT id FROM contact_groups WHERE group_name = ?", [$cleanData['group_name']]);
            if ($existing) {
                return [
                    'success' => false,
                    'message' => 'Group name already exists'
                ];
            }
            
            $groupId = $this->db->insert("
                INSERT INTO contact_groups (group_name, description, color, icon, created_at) 
                VALUES (?, ?, ?, ?, NOW())
            ", [
                $cleanData['group_name'],
                $cleanData['description'],
                $cleanData['color'],
                $cleanData['icon']
            ]);
            
            if ($groupId) {
                $this->logActivity('group_added', "New group created: {$cleanData['group_name']}", $groupId);
                
                return [
                    'success' => true,
                    'message' => 'Group created successfully',
                    'group_id' => $groupId
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Failed to create group'
            ];
            
        } catch (Exception $e) {
            $this->logError('Add contact group error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error while creating group'
            ];
        }
    }
    
    /**
     * التحقق من صحة بيانات جهة الاتصال
     */
    private function validateContactData($data, $excludeId = null) {
        $errors = [];
        
        // التحقق من الاسم
        if (empty($data['name'])) {
            $errors['name'] = 'Name is required';
        } elseif (strlen($data['name']) < 2) {
            $errors['name'] = 'Name must be at least 2 characters';
        } elseif (strlen($data['name']) > 100) {
            $errors['name'] = 'Name must not exceed 100 characters';
        }
        
        // التحقق من رقم الهاتف
        if (empty($data['phone'])) {
            $errors['phone'] = 'Phone number is required';
        } elseif (!$this->validatePhoneNumber($data['phone'])) {
            $errors['phone'] = 'Invalid phone number format';
        } else {
            // التحقق من عدم تكرار رقم الهاتف
            $sql = "SELECT id FROM contacts WHERE phone = ?";
            $params = [$this->cleanPhoneNumber($data['phone'])];
            
            if ($excludeId) {
                $sql .= " AND id != ?";
                $params[] = $excludeId;
            }
            
            $existing = $this->db->selectOne($sql, $params);
            if ($existing) {
                $errors['phone'] = 'Phone number already exists';
            }
        }
        
        // التحقق من البريد الإلكتروني
        if (!empty($data['email'])) {
            if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Invalid email format';
            } elseif (strlen($data['email']) > 150) {
                $errors['email'] = 'Email must not exceed 150 characters';
            } else {
                // التحقق من عدم تكرار البريد الإلكتروني
                $sql = "SELECT id FROM contacts WHERE email = ?";
                $params = [$data['email']];
                
                if ($excludeId) {
                    $sql .= " AND id != ?";
                    $params[] = $excludeId;
                }
                
                $existing = $this->db->selectOne($sql, $params);
                if ($existing) {
                    $errors['email'] = 'Email already exists';
                }
            }
        }
        
        // التحقق من المجموعة
        if (!empty($data['group_name']) && strlen($data['group_name']) > 50) {
            $errors['group_name'] = 'Group name must not exceed 50 characters';
        }
        
        return [
            'valid' => empty($errors),
            'message' => empty($errors) ? 'Valid data' : 'Validation failed',
            'errors' => $errors
        ];
    }
    
    /**
     * تنظيف بيانات جهة الاتصال
     */
    private function sanitizeContactData($data) {
        return [
            'name' => trim($data['name'] ?? ''),
            'phone' => $this->cleanPhoneNumber($data['phone'] ?? ''),
            'email' => trim(strtolower($data['email'] ?? '')),
            'company' => trim($data['company'] ?? ''),
            'position' => trim($data['position'] ?? ''),
            'group_name' => trim($data['group_name'] ?? 'default'),
            'tags' => $data['tags'] ?? [],
            'custom_fields' => $data['custom_fields'] ?? [],
            'notes' => trim($data['notes'] ?? ''),
            'is_active' => $data['is_active'] ?? true
        ];
    }
    
    /**
     * التحقق من تكرار جهة الاتصال
     */
    private function checkDuplicate($phone, $email = '') {
        $conditions = [];
        $params = [];
        
        if (!empty($phone)) {
            $conditions[] = "phone = ?";
            $params[] = $phone;
        }
        
        if (!empty($email)) {
            $conditions[] = "email = ?";
            $params[] = $email;
        }
        
        if (empty($conditions)) {
            return ['exists' => false];
        }
        
        $sql = "SELECT id, phone, email FROM contacts WHERE " . implode(' OR ', $conditions) . " LIMIT 1";
        $duplicate = $this->db->selectOne($sql, $params);
        
        if ($duplicate) {
            $field = ($duplicate['phone'] === $phone) ? 'phone' : 'email';
            return [
                'exists' => true,
                'contact_id' => $duplicate['id'],
                'field' => $field
            ];
        }
        
        return ['exists' => false];
    }
    
    /**
     * التحقق من صحة رقم الهاتف
     */
    private function validatePhoneNumber($phone) {
        $cleaned = preg_replace('/[^0-9]/', '', $phone);
        return strlen($cleaned) >= 10 && strlen($cleaned) <= 15;
    }
    
    /**
     * تنظيف رقم الهاتف
     */
    private function cleanPhoneNumber($phone) {
        $cleaned = preg_replace('/[^0-9]/', '', $phone);
        
        // إضافة كود مصر إذا لم يكن موجوداً
        if (strlen($cleaned) == 10) {
            $cleaned = '20' . $cleaned;
        } elseif (strlen($cleaned) == 11 && substr($cleaned, 0, 1) == '0') {
            $cleaned = '2' . $cleaned;
        }
        
        return $cleaned;
    }
    
    /**
     * التأكد من وجود المجموعة
     */
    private function ensureGroupExists($groupName) {
        $existing = $this->db->selectOne("SELECT id FROM contact_groups WHERE group_name = ?", [$groupName]);
        
        if (!$existing) {
            $this->db->execute("
                INSERT INTO contact_groups (group_name, description, created_at) 
                VALUES (?, ?, NOW())
            ", [$groupName, "Auto-created group: $groupName"]);
        }
    }
    
    /**
     * تحديث إحصائيات المجموعة
     */
    private function updateGroupStats($groupName) {
        // يمكن إضافة منطق تحديث الإحصائيات هنا
        // مثل حساب عدد جهات الاتصال النشطة في كل مجموعة
    }
    
    /**
     * قراءة ملف الاستيراد
     */
    private function readImportFile($filePath, $extension) {
        switch ($extension) {
            case 'csv':
                return $this->readCSV($filePath);
            case 'xlsx':
            case 'xls':
                return $this->readExcel($filePath);
            case 'txt':
                return $this->readTXT($filePath);
            default:
                return [
                    'success' => false,
                    'message' => 'Unsupported file format'
                ];
        }
    }
    
    /**
     * قراءة ملف CSV
     */
    private function readCSV($filePath) {
        $contacts = [];
        $headers = [];
        
        if (($handle = fopen($filePath, 'r')) !== FALSE) {
            $rowIndex = 0;
            
            while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
                if ($rowIndex === 0) {
                    // السطر الأول يحتوي على العناوين
                    $headers = array_map('trim', $data);
                } else {
                    $contact = [];
                    foreach ($headers as $index => $header) {
                        $contact[strtolower($header)] = $data[$index] ?? '';
                    }
                    $contacts[] = $contact;
                }
                $rowIndex++;
            }
            
            fclose($handle);
        }
        
        return [
            'success' => true,
            'contacts' => $contacts
        ];
    }
    
    /**
     * قراءة ملف Excel
     */
    private function readExcel($filePath) {
        // يحتاج مكتبة PhpSpreadsheet
        return [
            'success' => false,
            'message' => 'Excel import not implemented yet'
        ];
    }
    
    /**
     * قراءة ملف TXT
     */
    private function readTXT($filePath) {
        $contacts = [];
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach ($lines as $line) {
            $parts = explode(',', $line);
            if (count($parts) >= 2) {
                $contacts[] = [
                    'name' => trim($parts[0]),
                    'phone' => trim($parts[1]),
                    'email' => isset($parts[2]) ? trim($parts[2]) : ''
                ];
            }
        }
        
        return [
            'success' => true,
            'contacts' => $contacts
        ];
    }
    
    /**
     * تصدير إلى CSV
     */
    private function exportToCSV($contacts, $filePath) {
        $file = fopen($filePath, 'w');
        
        // كتابة العناوين
        $headers = ['Name', 'Phone', 'Email', 'Company', 'Position', 'Group', 'Notes', 'Created At'];
        fputcsv($file, $headers);
        
        // كتابة البيانات
        foreach ($contacts as $contact) {
            $row = [
                $contact['name'],
                $contact['phone'],
                $contact['email'] ?? '',
                $contact['company'] ?? '',
                $contact['position'] ?? '',
                $contact['group_name'],
                $contact['notes'] ?? '',
                $contact['created_at']
            ];
            fputcsv($file, $row);
        }
        
        fclose($file);
        return true;
    }
    
    /**
     * تصدير إلى JSON
     */
    private function exportToJSON($contacts, $filePath) {
        $exportData = [
            'exported_at' => date('Y-m-d H:i:s'),
            'total_contacts' => count($contacts),
            'contacts' => $contacts
        ];
        
        return file_put_contents($filePath, json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
    }
    
    /**
     * تسجيل النشاط
     */
    private function logActivity($action, $description, $contactId = null, $context = []) {
        if (!$this->db) return;
        
        try {
            $this->db->execute("
                INSERT INTO activity_log 
                (action, description, resource_type, resource_id, ip_address, user_agent, created_at) 
                VALUES (?, ?, 'contact', ?, ?, ?, NOW())
            ", [
                $action,
                $description,
                $contactId,
                $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                $_SERVER['HTTP_USER_AGENT'] ?? 'ContactManager'
            ]);
        } catch (Exception $e) {
            // تجاهل أخطاء التسجيل
        }
    }
    
    /**
     * تسجيل الأخطاء
     */
    private function logError($message) {
        if (function_exists('logError')) {
            logError($message, 'contacts');
        } else {
            error_log('[ContactManager] ' . $message);
        }
    }
}
?>