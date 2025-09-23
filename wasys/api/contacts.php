<?php
/**
 * =====================================================
 * WaSys - Contacts API
 * =====================================================
 * API لإدارة جهات الاتصال مع جميع العمليات CRUD
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * =====================================================
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

define('WASYS_ACCESS', true);

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../middleware/auth.php';
require_once '../middleware/security.php';
require_once '../includes/helpers.php';

// Initialize security and authentication
$security = validateSecureRequest(true, 'contacts');
$auth = new AuthMiddleware($pdo);

try {
    // Get request method and action
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';
    $id = $_GET['id'] ?? null;
    
    // Route requests
    switch ($method) {
        case 'GET':
            handleGetRequest($action, $id);
            break;
        case 'POST':
            handlePostRequest($action);
            break;
        case 'PUT':
            handlePutRequest($id);
            break;
        case 'DELETE':
            handleDeleteRequest($id);
            break;
        default:
            errorResponse('Method not allowed', 405);
    }
    
} catch (Exception $e) {
    logError('Contacts API Error: ' . $e->getMessage());
    errorResponse('Internal server error: ' . $e->getMessage(), 500);
}

/**
 * Handle GET requests
 */
function handleGetRequest($action, $id) {
    global $pdo;
    
    switch ($action) {
        case 'list':
            getContactsList();
            break;
        case 'search':
            searchContacts();
            break;
        case 'groups':
            getContactGroups();
            break;
        case 'export':
            exportContacts();
            break;
        case 'stats':
            getContactsStats();
            break;
        default:
            if ($id) {
                getContact($id);
            } else {
                getContactsList();
            }
    }
}

/**
 * Handle POST requests
 */
function handlePostRequest($action) {
    switch ($action) {
        case 'create':
            createContact();
            break;
        case 'import':
            importContacts();
            break;
        case 'bulk-action':
            bulkAction();
            break;
        case 'create-group':
            createContactGroup();
            break;
        default:
            createContact();
    }
}

/**
 * Handle PUT requests
 */
function handlePutRequest($id) {
    if (!$id) {
        errorResponse('Contact ID is required', 400);
    }
    updateContact($id);
}

/**
 * Handle DELETE requests
 */
function handleDeleteRequest($id) {
    if (!$id) {
        errorResponse('Contact ID is required', 400);
    }
    deleteContact($id);
}

/**
 * Get contacts list with pagination and filtering
 */
function getContactsList() {
    global $pdo;
    
    try {
        // Get parameters
        $page = max(1, intval($_GET['page'] ?? 1));
        $limit = min(100, max(10, intval($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;
        $search = $_GET['search'] ?? '';
        $group = $_GET['group'] ?? '';
        $status = $_GET['status'] ?? '';
        $sortBy = $_GET['sort_by'] ?? 'created_at';
        $sortOrder = ($_GET['sort_order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
        
        // Validate sort column
        $allowedSortColumns = ['name', 'phone', 'email', 'group_name', 'created_at', 'last_interaction'];
        if (!in_array($sortBy, $allowedSortColumns)) {
            $sortBy = 'created_at';
        }
        
        // Build WHERE clause
        $whereConditions = ['c.is_active = 1'];
        $params = [];
        
        if (!empty($search)) {
            $whereConditions[] = "(c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        if (!empty($group)) {
            $whereConditions[] = "cg.group_name = ?";
            $params[] = $group;
        }
        
        if (!empty($status)) {
            switch ($status) {
                case 'recent':
                    $whereConditions[] = "c.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                    break;
                case 'active':
                    $whereConditions[] = "c.last_interaction >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
                    break;
                case 'inactive':
                    $whereConditions[] = "(c.last_interaction IS NULL OR c.last_interaction < DATE_SUB(NOW(), INTERVAL 30 DAY))";
                    break;
            }
        }
        
        $whereClause = implode(' AND ', $whereConditions);
        
        // Get total count
        $countQuery = "
            SELECT COUNT(*) as total 
            FROM contacts c
            LEFT JOIN contact_groups cg ON c.group_id = cg.id
            WHERE $whereClause
        ";
        $stmt = $pdo->prepare($countQuery);
        $stmt->execute($params);
        $totalCount = $stmt->fetch()['total'];
        
        // Get contacts
        $query = "
            SELECT 
                c.*,
                cg.group_name,
                cg.color as group_color,
                (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id) as message_count,
                (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id AND sm.status IN ('delivered', 'read')) as successful_messages
            FROM contacts c
            LEFT JOIN contact_groups cg ON c.group_id = cg.id
            WHERE $whereClause
            ORDER BY $sortBy $sortOrder
            LIMIT $limit OFFSET $offset
        ";
        
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format contacts data
        foreach ($contacts as &$contact) {
            $contact['id'] = (int)$contact['id'];
            $contact['message_count'] = (int)$contact['message_count'];
            $contact['successful_messages'] = (int)$contact['successful_messages'];
            $contact['interaction_count'] = (int)$contact['interaction_count'];
            $contact['is_active'] = (bool)$contact['is_active'];
            
            // Calculate success rate
            if ($contact['message_count'] > 0) {
                $contact['success_rate'] = round(($contact['successful_messages'] / $contact['message_count']) * 100, 1);
            } else {
                $contact['success_rate'] = 0;
            }
            
            // Format dates
            $contact['created_at_formatted'] = formatDate($contact['created_at']);
            $contact['last_interaction_formatted'] = $contact['last_interaction'] ? formatDate($contact['last_interaction']) : null;
            
            // Clean phone number
            $contact['phone_formatted'] = formatPhoneNumber($contact['phone']);
            
            // Add avatar
            $contact['avatar'] = generateAvatar($contact['name']);
        }
        
        successResponse([
            'contacts' => $contacts,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $totalCount,
                'total_pages' => ceil($totalCount / $limit),
                'has_next' => $page < ceil($totalCount / $limit),
                'has_prev' => $page > 1
            ],
            'filters' => [
                'search' => $search,
                'group' => $group,
                'status' => $status,
                'sort_by' => $sortBy,
                'sort_order' => $sortOrder
            ]
        ]);
        
    } catch (Exception $e) {
        logError('Get contacts error: ' . $e->getMessage());
        errorResponse('Failed to fetch contacts', 500);
    }
}

/**
 * Get single contact
 */
function getContact($id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT 
                c.*,
                cg.group_name,
                cg.color as group_color,
                (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id) as message_count,
                (SELECT COUNT(*) FROM sent_messages sm WHERE sm.contact_id = c.id AND sm.status IN ('delivered', 'read')) as successful_messages
            FROM contacts c
            LEFT JOIN contact_groups cg ON c.group_id = cg.id
            WHERE c.id = ? AND c.is_active = 1
        ");
        $stmt->execute([$id]);
        $contact = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$contact) {
            errorResponse('Contact not found', 404);
        }
        
        // Format contact data
        $contact['id'] = (int)$contact['id'];
        $contact['message_count'] = (int)$contact['message_count'];
        $contact['successful_messages'] = (int)$contact['successful_messages'];
        $contact['interaction_count'] = (int)$contact['interaction_count'];
        $contact['is_active'] = (bool)$contact['is_active'];
        
        // Calculate success rate
        if ($contact['message_count'] > 0) {
            $contact['success_rate'] = round(($contact['successful_messages'] / $contact['message_count']) * 100, 1);
        } else {
            $contact['success_rate'] = 0;
        }
        
        // Get recent messages
        $stmt = $pdo->prepare("
            SELECT * FROM sent_messages 
            WHERE contact_id = ? 
            ORDER BY sent_at DESC 
            LIMIT 10
        ");
        $stmt->execute([$id]);
        $contact['recent_messages'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format dates
        $contact['created_at_formatted'] = formatDate($contact['created_at']);
        $contact['last_interaction_formatted'] = $contact['last_interaction'] ? formatDate($contact['last_interaction']) : null;
        
        // Add avatar
        $contact['avatar'] = generateAvatar($contact['name']);
        
        successResponse($contact);
        
    } catch (Exception $e) {
        logError('Get contact error: ' . $e->getMessage());
        errorResponse('Failed to fetch contact', 500);
    }
}

/**
 * Create new contact
 */
function createContact() {
    global $pdo;
    
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validate required fields
        $requiredFields = ['name', 'phone'];
        foreach ($requiredFields as $field) {
            if (empty($input[$field])) {
                errorResponse("Field '$field' is required", 400);
            }
        }
        
        // Validate and clean data
        $name = trim($input['name']);
        $phone = cleanPhoneNumber($input['phone']);
        $email = !empty($input['email']) ? filter_var($input['email'], FILTER_VALIDATE_EMAIL) : null;
        $groupId = !empty($input['group_id']) ? intval($input['group_id']) : null;
        $notes = trim($input['notes'] ?? '');
        $tags = $input['tags'] ?? [];
        
        if (!$phone) {
            errorResponse('Invalid phone number', 400);
        }
        
        if (!empty($input['email']) && !$email) {
            errorResponse('Invalid email address', 400);
        }
        
        // Check if phone already exists
        $stmt = $pdo->prepare("SELECT id FROM contacts WHERE phone = ? AND is_active = 1");
        $stmt->execute([$phone]);
        if ($stmt->fetch()) {
            errorResponse('Contact with this phone number already exists', 409);
        }
        
        // Validate group if provided
        if ($groupId) {
            $stmt = $pdo->prepare("SELECT id FROM contact_groups WHERE id = ? AND is_active = 1");
            $stmt->execute([$groupId]);
            if (!$stmt->fetch()) {
                errorResponse('Invalid group ID', 400);
            }
        }
        
        // Create contact
        $stmt = $pdo->prepare("
            INSERT INTO contacts (name, phone, email, group_id, notes, tags, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->execute([
            $name,
            $phone,
            $email,
            $groupId,
            $notes,
            !empty($tags) ? json_encode($tags) : null
        ]);
        
        $contactId = $pdo->lastInsertId();
        
        // Log activity
        logActivity('contact_created', "New contact created: $name ($phone)", $contactId);
        
        // Get the created contact
        getContact($contactId);
        
    } catch (Exception $e) {
        logError('Create contact error: ' . $e->getMessage());
        errorResponse('Failed to create contact', 500);
    }
}

/**
 * Update contact
 */
function updateContact($id) {
    global $pdo;
    
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Check if contact exists
        $stmt = $pdo->prepare("SELECT * FROM contacts WHERE id = ? AND is_active = 1");
        $stmt->execute([$id]);
        $existingContact = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$existingContact) {
            errorResponse('Contact not found', 404);
        }
        
        // Validate and clean data
        $name = trim($input['name'] ?? $existingContact['name']);
        $phone = cleanPhoneNumber($input['phone'] ?? $existingContact['phone']);
        $email = !empty($input['email']) ? filter_var($input['email'], FILTER_VALIDATE_EMAIL) : $existingContact['email'];
        $groupId = isset($input['group_id']) ? ($input['group_id'] ? intval($input['group_id']) : null) : $existingContact['group_id'];
        $notes = trim($input['notes'] ?? $existingContact['notes']);
        $tags = $input['tags'] ?? json_decode($existingContact['tags'] ?? '[]', true);
        
        if (!$phone) {
            errorResponse('Invalid phone number', 400);
        }
        
        if (!empty($input['email']) && !$email) {
            errorResponse('Invalid email address', 400);
        }
        
        // Check if phone already exists (excluding current contact)
        $stmt = $pdo->prepare("SELECT id FROM contacts WHERE phone = ? AND id != ? AND is_active = 1");
        $stmt->execute([$phone, $id]);
        if ($stmt->fetch()) {
            errorResponse('Contact with this phone number already exists', 409);
        }
        
        // Validate group if provided
        if ($groupId) {
            $stmt = $pdo->prepare("SELECT id FROM contact_groups WHERE id = ? AND is_active = 1");
            $stmt->execute([$groupId]);
            if (!$stmt->fetch()) {
                errorResponse('Invalid group ID', 400);
            }
        }
        
        // Update contact
        $stmt = $pdo->prepare("
            UPDATE contacts 
            SET name = ?, phone = ?, email = ?, group_id = ?, notes = ?, tags = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([
            $name,
            $phone,
            $email,
            $groupId,
            $notes,
            !empty($tags) ? json_encode($tags) : null,
            $id
        ]);
        
        // Log activity
        logActivity('contact_updated', "Contact updated: $name ($phone)", $id);
        
        // Get the updated contact
        getContact($id);
        
    } catch (Exception $e) {
        logError('Update contact error: ' . $e->getMessage());
        errorResponse('Failed to update contact', 500);
    }
}

/**
 * Delete contact (soft delete)
 */
function deleteContact($id) {
    global $pdo;
    
    try {
        // Check if contact exists
        $stmt = $pdo->prepare("SELECT name, phone FROM contacts WHERE id = ? AND is_active = 1");
        $stmt->execute([$id]);
        $contact = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$contact) {
            errorResponse('Contact not found', 404);
        }
        
        // Soft delete
        $stmt = $pdo->prepare("UPDATE contacts SET is_active = 0, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$id]);
        
        // Log activity
        logActivity('contact_deleted', "Contact deleted: {$contact['name']} ({$contact['phone']})", $id);
        
        successResponse([
            'message' => 'Contact deleted successfully',
            'contact_id' => $id
        ]);
        
    } catch (Exception $e) {
        logError('Delete contact error: ' . $e->getMessage());
        errorResponse('Failed to delete contact', 500);
    }
}

/**
 * Search contacts
 */
function searchContacts() {
    global $pdo;
    
    try {
        $query = $_GET['q'] ?? '';
        $limit = min(50, max(5, intval($_GET['limit'] ?? 20)));
        
        if (strlen($query) < 2) {
            errorResponse('Search query must be at least 2 characters', 400);
        }
        
        $stmt = $pdo->prepare("
            SELECT 
                c.id, c.name, c.phone, c.email,
                cg.group_name, cg.color as group_color
            FROM contacts c
            LEFT JOIN contact_groups cg ON c.group_id = cg.id
            WHERE c.is_active = 1 
            AND (c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)
            ORDER BY c.name ASC
            LIMIT ?
        ");
        
        $searchTerm = "%$query%";
        $stmt->execute([$searchTerm, $searchTerm, $searchTerm, $limit]);
        $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format results
        foreach ($contacts as &$contact) {
            $contact['id'] = (int)$contact['id'];
            $contact['phone_formatted'] = formatPhoneNumber($contact['phone']);
            $contact['avatar'] = generateAvatar($contact['name']);
        }
        
        successResponse([
            'contacts' => $contacts,
            'query' => $query,
            'count' => count($contacts)
        ]);
        
    } catch (Exception $e) {
        logError('Search contacts error: ' . $e->getMessage());
        errorResponse('Failed to search contacts', 500);
    }
}

/**
 * Get contact groups
 */
function getContactGroups() {
    global $pdo;
    
    try {
        $stmt = $pdo->query("
            SELECT 
                cg.*,
                COUNT(c.id) as contact_count
            FROM contact_groups cg
            LEFT JOIN contacts c ON cg.id = c.group_id AND c.is_active = 1
            WHERE cg.is_active = 1
            GROUP BY cg.id
            ORDER BY cg.sort_order ASC, cg.group_name ASC
        ");
        $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Format groups
        foreach ($groups as &$group) {
            $group['id'] = (int)$group['id'];
            $group['contact_count'] = (int)$group['contact_count'];
            $group['sort_order'] = (int)$group['sort_order'];
            $group['is_active'] = (bool)$group['is_active'];
        }
        
        successResponse([
            'groups' => $groups,
            'total' => count($groups)
        ]);
        
    } catch (Exception $e) {
        logError('Get contact groups error: ' . $e->getMessage());
        errorResponse('Failed to fetch contact groups', 500);
    }
}

/**
 * Create contact group
 */
function createContactGroup() {
    global $pdo;
    
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        $groupName = trim($input['group_name'] ?? '');
        $description = trim($input['description'] ?? '');
        $color = $input['color'] ?? '#3B82F6';
        $icon = $input['icon'] ?? 'users';
        
        if (empty($groupName)) {
            errorResponse('Group name is required', 400);
        }
        
        // Check if group already exists
        $stmt = $pdo->prepare("SELECT id FROM contact_groups WHERE group_name = ? AND is_active = 1");
        $stmt->execute([$groupName]);
        if ($stmt->fetch()) {
            errorResponse('Group with this name already exists', 409);
        }
        
        // Get next sort order
        $stmt = $pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 1 as next_order FROM contact_groups");
        $sortOrder = $stmt->fetch()['next_order'];
        
        // Create group
        $stmt = $pdo->prepare("
            INSERT INTO contact_groups (group_name, description, color, icon, sort_order, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $stmt->execute([$groupName, $description, $color, $icon, $sortOrder]);
        
        $groupId = $pdo->lastInsertId();
        
        // Log activity
        logActivity('contact_group_created', "Contact group created: $groupName", $groupId);
        
        successResponse([
            'message' => 'Contact group created successfully',
            'group_id' => $groupId,
            'group_name' => $groupName
        ]);
        
    } catch (Exception $e) {
        logError('Create contact group error: ' . $e->getMessage());
        errorResponse('Failed to create contact group', 500);
    }
}

/**
 * Import contacts from CSV/Excel
 */
function importContacts() {
    global $pdo;
    
    try {
        if (!isset($_FILES['file'])) {
            errorResponse('No file uploaded', 400);
        }
        
        $file = $_FILES['file'];
        $allowedTypes = ['text/csv', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        
        if (!in_array($file['type'], $allowedTypes)) {
            errorResponse('Invalid file type. Only CSV and Excel files are allowed', 400);
        }
        
        // Read file
        $data = [];
        if ($file['type'] === 'text/csv') {
            $data = readCSVFile($file['tmp_name']);
        } else {
            $data = readExcelFile($file['tmp_name']);
        }
        
        if (empty($data)) {
            errorResponse('File is empty or could not be read', 400);
        }
        
        $imported = 0;
        $skipped = 0;
        $errors = [];
        
        $pdo->beginTransaction();
        
        foreach ($data as $index => $row) {
            try {
                $name = trim($row['name'] ?? $row['الاسم'] ?? '');
                $phone = cleanPhoneNumber($row['phone'] ?? $row['الهاتف'] ?? '');
                $email = trim($row['email'] ?? $row['البريد'] ?? '');
                $groupName = trim($row['group'] ?? $row['المجموعة'] ?? '');
                
                if (empty($name) || empty($phone)) {
                    $skipped++;
                    continue;
                }
                
                // Check if contact exists
                $stmt = $pdo->prepare("SELECT id FROM contacts WHERE phone = ? AND is_active = 1");
                $stmt->execute([$phone]);
                if ($stmt->fetch()) {
                    $skipped++;
                    continue;
                }
                
                // Get or create group
                $groupId = null;
                if (!empty($groupName)) {
                    $stmt = $pdo->prepare("SELECT id FROM contact_groups WHERE group_name = ? AND is_active = 1");
                    $stmt->execute([$groupName]);
                    $group = $stmt->fetch();
                    
                    if (!$group) {
                        // Create new group
                        $stmt = $pdo->prepare("
                            INSERT INTO contact_groups (group_name, created_at, updated_at)
                            VALUES (?, NOW(), NOW())
                        ");
                        $stmt->execute([$groupName]);
                        $groupId = $pdo->lastInsertId();
                    } else {
                        $groupId = $group['id'];
                    }
                }
                
                // Create contact
                $stmt = $pdo->prepare("
                    INSERT INTO contacts (name, phone, email, group_id, created_at, updated_at)
                    VALUES (?, ?, ?, ?, NOW(), NOW())
                ");
                $stmt->execute([
                    $name,
                    $phone,
                    !empty($email) ? $email : null,
                    $groupId
                ]);
                
                $imported++;
                
            } catch (Exception $e) {
                $errors[] = "Row " . ($index + 1) . ": " . $e->getMessage();
            }
        }
        
        $pdo->commit();
        
        // Log activity
        logActivity('contacts_imported', "Imported $imported contacts, skipped $skipped");
        
        successResponse([
            'message' => 'Import completed successfully',
            'imported' => $imported,
            'skipped' => $skipped,
            'errors' => $errors
        ]);
        
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logError('Import contacts error: ' . $e->getMessage());
        errorResponse('Failed to import contacts', 500);
    }
}

/**
 * Export contacts
 */
function exportContacts() {
    global $pdo;
    
    try {
        $format = $_GET['format'] ?? 'csv';
        $groupId = $_GET['group_id'] ?? null;
        
        // Build query
        $whereClause = 'c.is_active = 1';
        $params = [];
        
        if ($groupId) {
            $whereClause .= ' AND c.group_id = ?';
            $params[] = $groupId;
        }
        
        $stmt = $pdo->prepare("
            SELECT 
                c.name, c.phone, c.email, 
                cg.group_name, c.notes, c.created_at
            FROM contacts c
            LEFT JOIN contact_groups cg ON c.group_id = cg.id
            WHERE $whereClause
            ORDER BY c.name ASC
        ");
        $stmt->execute($params);
        $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if ($format === 'csv') {
            exportAsCSV($contacts);
        } else {
            exportAsJSON($contacts);
        }
        
    } catch (Exception $e) {
        logError('Export contacts error: ' . $e->getMessage());
        errorResponse('Failed to export contacts', 500);
    }
}

/**
 * Get contacts statistics
 */
function getContactsStats() {
    global $pdo;
    
    try {
        $stats = [];
        
        // Total contacts
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM contacts WHERE is_active = 1");
        $stats['total_contacts'] = $stmt->fetch()['total'];
        
        // Contacts by group
        $stmt = $pdo->query("
            SELECT 
                COALESCE(cg.group_name, 'بدون مجموعة') as group_name,
                COUNT(c.id) as count
            FROM contacts c
            LEFT JOIN contact_groups cg ON c.group_id = cg.id
            WHERE c.is_active = 1
            GROUP BY c.group_id
            ORDER BY count DESC
        ");
        $stats['by_group'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Recent contacts (last 30 days)
        $stmt = $pdo->query("
            SELECT COUNT(*) as count 
            FROM contacts 
            WHERE is_active = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        $stats['recent_contacts'] = $stmt->fetch()['count'];
        
        // Active contacts (had interaction in last 30 days)
        $stmt = $pdo->query("
            SELECT COUNT(*) as count 
            FROM contacts 
            WHERE is_active = 1 AND last_interaction >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");
        $stats['active_contacts'] = $stmt->fetch()['count'];
        
        // Growth chart (last 30 days)
        $stmt = $pdo->query("
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as count
            FROM contacts 
            WHERE is_active = 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date ASC
        ");
        $stats['growth_chart'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        successResponse($stats);
        
    } catch (Exception $e) {
        logError('Get contacts stats error: ' . $e->getMessage());
        errorResponse('Failed to fetch contacts statistics', 500);
    }
}

/**
 * Bulk actions on contacts
 */
function bulkAction() {
    global $pdo;
    
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        $action = $input['action'] ?? '';
        $contactIds = $input['contact_ids'] ?? [];
        
        if (empty($action) || empty($contactIds)) {
            errorResponse('Action and contact IDs are required', 400);
        }
        
        if (!is_array($contactIds)) {
            errorResponse('Contact IDs must be an array', 400);
        }
        
        $placeholders = str_repeat('?,', count($contactIds) - 1) . '?';
        $affected = 0;
        
        switch ($action) {
            case 'delete':
                $stmt = $pdo->prepare("UPDATE contacts SET is_active = 0 WHERE id IN ($placeholders)");
                $stmt->execute($contactIds);
                $affected = $stmt->rowCount();
                logActivity('contacts_bulk_deleted', "Bulk deleted $affected contacts");
                break;
                
            case 'move_group':
                $groupId = $input['group_id'] ?? null;
                $stmt = $pdo->prepare("UPDATE contacts SET group_id = ? WHERE id IN ($placeholders)");
                $stmt->execute(array_merge([$groupId], $contactIds));
                $affected = $stmt->rowCount();
                logActivity('contacts_bulk_moved', "Bulk moved $affected contacts to group $groupId");
                break;
                
            case 'export':
                // Get contacts data
                $stmt = $pdo->prepare("
                    SELECT c.*, cg.group_name 
                    FROM contacts c
                    LEFT JOIN contact_groups cg ON c.group_id = cg.id
                    WHERE c.id IN ($placeholders) AND c.is_active = 1
                ");
                $stmt->execute($contactIds);
                $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                exportAsCSV($contacts);
                return;
                
            default:
                errorResponse('Invalid action', 400);
        }
        
        successResponse([
            'message' => 'Bulk action completed successfully',
            'action' => $action,
            'affected_count' => $affected
        ]);
        
    } catch (Exception $e) {
        logError('Bulk action error: ' . $e->getMessage());
        errorResponse('Failed to perform bulk action', 500);
    }
}

// Helper functions

function cleanPhoneNumber($phone) {
    // Remove all non-digit characters
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Saudi phone number formatting
    if (substr($phone, 0, 3) === '966') {
        $phone = '0' . substr($phone, 3);
    } elseif (substr($phone, 0, 2) === '05') {
        // Already in correct format
    } elseif (substr($phone, 0, 1) === '5' && strlen($phone) === 9) {
        $phone = '0' . $phone;
    }
    
    // Validate Saudi mobile number
    if (preg_match('/^05[0-9]{8}$/', $phone)) {
        return $phone;
    }
    
    return false;
}

function formatPhoneNumber($phone) {
    if (preg_match('/^(05)([0-9]{4})([0-9]{4})$/', $phone, $matches)) {
        return $matches[1] . ' ' . $matches[2] . ' ' . $matches[3];
    }
    return $phone;
}

function generateAvatar($name) {
    $initials = '';
    $words = explode(' ', $name);
    foreach ($words as $word) {
        if (!empty($word)) {
            $initials .= mb_substr($word, 0, 1, 'UTF-8');
            if (strlen($initials) >= 2) break;
        }
    }
    
    $colors = ['#3B82F6', '#10B981', '#F59E0B', '#EF4444', '#8B5CF6', '#06B6D4'];
    $color = $colors[crc32($name) % count($colors)];
    
    return [
        'initials' => mb_strtoupper($initials, 'UTF-8'),
        'color' => $color
    ];
}

function readCSVFile($filePath) {
    $data = [];
    if (($handle = fopen($filePath, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        while (($row = fgetcsv($handle, 1000, ",")) !== FALSE) {
            if (count($row) === count($header)) {
                $data[] = array_combine($header, $row);
            }
        }
        fclose($handle);
    }
    return $data;
}

function readExcelFile($filePath) {
    // This would require a library like PhpSpreadsheet
    // For now, return empty array
    return [];
}

function exportAsCSV($contacts) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="contacts_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // UTF-8 BOM
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Header
    fputcsv($output, ['الاسم', 'الهاتف', 'البريد الإلكتروني', 'المجموعة', 'الملاحظات', 'تاريخ الإنشاء']);
    
    // Data
    foreach ($contacts as $contact) {
        fputcsv($output, [
            $contact['name'],
            $contact['phone'],
            $contact['email'],
            $contact['group_name'] ?? '',
            $contact['notes'],
            $contact['created_at']
        ]);
    }
    
    fclose($output);
    exit;
}

function exportAsJSON($contacts) {
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="contacts_' . date('Y-m-d') . '.json"');
    
    echo json_encode($contacts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function successResponse($data) {
    echo json_encode([
        'success' => true,
        'data' => $data,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function errorResponse($message, $code = 400) {
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'error' => $message,
        'code' => $code,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
?>