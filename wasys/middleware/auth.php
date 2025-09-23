<?php
/**
 * =====================================================
 * WaSys - Authentication Middleware
 * =====================================================
 * طبقة المصادقة والتحقق من الهوية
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
 * فئة إدارة المصادقة
 */
class AuthMiddleware {
    private $db;
    private $requiredAuth;
    private $requiredRole;
    private $requiredPermission;
    private $bypassRoutes;
    
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->requiredAuth = true;
        $this->requiredRole = null;
        $this->requiredPermission = null;
        
        // المسارات التي لا تحتاج مصادقة
        $this->bypassRoutes = [
            '/api/whatsapp.php?action=status',
            '/error.html',
            '/install.php',
            '/health-check.php'
        ];
    }
    
    /**
     * تطبيق middleware المصادقة
     */
    public function handle($requireAuth = true, $requiredRole = null, $requiredPermission = null) {
        $this->requiredAuth = $requireAuth;
        $this->requiredRole = $requiredRole;
        $this->requiredPermission = $requiredPermission;
        
        // فحص تجاوز المصادقة
        if ($this->shouldBypassAuth()) {
            return $this->allowAccess();
        }
        
        // فحص المصادقة إذا مطلوبة
        if ($this->requiredAuth) {
            $authResult = $this->validateAuthentication();
            if (!$authResult['success']) {
                return $this->denyAccess($authResult['message'], $authResult['code']);
            }
        }
        
        // فحص الدور إذا مطلوب
        if ($this->requiredRole) {
            $roleResult = $this->validateRole();
            if (!$roleResult['success']) {
                return $this->denyAccess($roleResult['message'], 403);
            }
        }
        
        // فحص الصلاحية إذا مطلوبة
        if ($this->requiredPermission) {
            $permissionResult = $this->validatePermission();
            if (!$permissionResult['success']) {
                return $this->denyAccess($permissionResult['message'], 403);
            }
        }
        
        // تحديث آخر نشاط
        $this->updateLastActivity();
        
        return $this->allowAccess();
    }
    
    /**
     * فحص تجاوز المصادقة
     */
    private function shouldBypassAuth() {
        $currentPath = $_SERVER['REQUEST_URI'] ?? '';
        
        // فحص المسارات المستثناة
        foreach ($this->bypassRoutes as $route) {
            if (strpos($currentPath, $route) !== false) {
                return true;
            }
        }
        
        // فحص طريقة الطلب للمسارات العامة
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $publicPaths = [
                '/api/whatsapp.php?action=qr',
                '/api/stats.php?type=basic'
            ];
            
            foreach ($publicPaths as $path) {
                if (strpos($currentPath, $path) !== false) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * التحقق من صحة المصادقة
     */
    private function validateAuthentication() {
        // فحص وجود الجلسة
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        // فحص حالة الجلسة
        if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
            return [
                'success' => false,
                'message' => 'Authentication required',
                'code' => 401
            ];
        }
        
        // فحص انتهاء صلاحية الجلسة
        if (!isset($_SESSION['last_activity'])) {
            return [
                'success' => false,
                'message' => 'Session expired - no activity recorded',
                'code' => 401
            ];
        }
        
        $sessionTimeout = SESSION_TIMEOUT;
        if ((time() - $_SESSION['last_activity']) > $sessionTimeout) {
            $this->destroySession();
            return [
                'success' => false,
                'message' => 'Session expired due to inactivity',
                'code' => 401
            ];
        }
        
        // فحص تطابق IP (حماية من Session Hijacking)
        if (isset($_SESSION['ip_address'])) {
            $currentIP = $this->getRealIP();
            if ($_SESSION['ip_address'] !== $currentIP) {
                $this->logSecurityEvent('session_hijack_attempt', 
                    "IP mismatch - Session: {$_SESSION['ip_address']}, Current: $currentIP");
                $this->destroySession();
                return [
                    'success' => false,
                    'message' => 'Session security violation',
                    'code' => 401
                ];
            }
        }
        
        // فحص تطابق User Agent
        if (isset($_SESSION['user_agent'])) {
            $currentAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            if ($_SESSION['user_agent'] !== $currentAgent) {
                $this->logSecurityEvent('session_hijack_attempt', 
                    'User agent mismatch detected');
                $this->destroySession();
                return [
                    'success' => false,
                    'message' => 'Session security violation',
                    'code' => 401
                ];
            }
        }
        
        // فحص صحة الجلسة في قاعدة البيانات
        if ($this->db && isset($_SESSION['session_id'])) {
            $dbSession = $this->validateSessionInDB($_SESSION['session_id']);
            if (!$dbSession['valid']) {
                $this->destroySession();
                return [
                    'success' => false,
                    'message' => 'Invalid session',
                    'code' => 401
                ];
            }
        }
        
        return ['success' => true];
    }
    
    /**
     * التحقق من صحة الجلسة في قاعدة البيانات
     */
    private function validateSessionInDB($sessionId) {
        if (!$this->db) {
            return ['valid' => true]; // تجاهل الفحص إذا لم تكن قاعدة البيانات متاحة
        }
        
        try {
            $session = $this->db->selectOne("
                SELECT id, user_id, expires_at, last_activity, ip_address
                FROM user_sessions 
                WHERE id = ? AND expires_at > NOW()
            ", [$sessionId]);
            
            if (!$session) {
                return ['valid' => false, 'reason' => 'Session not found or expired'];
            }
            
            // التحقق من IP
            if ($session['ip_address'] !== $this->getRealIP()) {
                return ['valid' => false, 'reason' => 'IP address mismatch'];
            }
            
            return ['valid' => true, 'session' => $session];
            
        } catch (Exception $e) {
            logError('Session validation DB error: ' . $e->getMessage());
            return ['valid' => true]; // السماح في حالة خطأ قاعدة البيانات
        }
    }
    
    /**
     * التحقق من صحة الدور
     */
    private function validateRole() {
        if (!isset($_SESSION['user_role'])) {
            return [
                'success' => false,
                'message' => 'User role not defined'
            ];
        }
        
        $userRole = $_SESSION['user_role'];
        $allowedRoles = is_array($this->requiredRole) ? $this->requiredRole : [$this->requiredRole];
        
        if (!in_array($userRole, $allowedRoles)) {
            $this->logSecurityEvent('access_denied_role', 
                "Access denied - Required: " . implode(',', $allowedRoles) . ", User has: $userRole");
            
            return [
                'success' => false,
                'message' => 'Insufficient role privileges'
            ];
        }
        
        return ['success' => true];
    }
    
    /**
     * التحقق من صحة الصلاحية
     */
    private function validatePermission() {
        if (!isset($_SESSION['user_permissions'])) {
            return [
                'success' => false,
                'message' => 'User permissions not defined'
            ];
        }
        
        $userPermissions = $_SESSION['user_permissions'];
        $requiredPermissions = is_array($this->requiredPermission) ? 
            $this->requiredPermission : [$this->requiredPermission];
        
        // التحقق من وجود جميع الصلاحيات المطلوبة
        foreach ($requiredPermissions as $permission) {
            if (!in_array($permission, $userPermissions) && !in_array('*', $userPermissions)) {
                $this->logSecurityEvent('access_denied_permission', 
                    "Access denied - Missing permission: $permission");
                
                return [
                    'success' => false,
                    'message' => "Missing permission: $permission"
                ];
            }
        }
        
        return ['success' => true];
    }
    
    /**
     * تحديث آخر نشاط
     */
    private function updateLastActivity() {
        $_SESSION['last_activity'] = time();
        
        // تحديث قاعدة البيانات
        if ($this->db && isset($_SESSION['session_id'])) {
            try {
                $this->db->execute("
                    UPDATE user_sessions 
                    SET last_activity = NOW(), 
                        expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
                    WHERE id = ?
                ", [SESSION_TIMEOUT, $_SESSION['session_id']]);
                
            } catch (Exception $e) {
                logError('Failed to update session activity: ' . $e->getMessage());
            }
        }
    }
    
    /**
     * إنشاء جلسة مصادقة جديدة
     */
    public function createAuthSession($userId = null, $userRole = 'demo', $permissions = []) {
        // تجديد معرف الجلسة
        session_regenerate_id(true);
        
        $sessionId = session_id();
        $currentIP = $this->getRealIP();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        // إعداد متغيرات الجلسة
        $_SESSION['authenticated'] = true;
        $_SESSION['session_id'] = $sessionId;
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_role'] = $userRole;
        $_SESSION['user_permissions'] = $permissions ?: $this->getDefaultPermissions($userRole);
        $_SESSION['ip_address'] = $currentIP;
        $_SESSION['user_agent'] = $userAgent;
        $_SESSION['created_at'] = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf_token'] = $this->generateCSRFToken();
        
        // حفظ الجلسة في قاعدة البيانات
        $this->saveSessionToDB($sessionId, $userId, $currentIP, $userAgent);
        
        $this->logSecurityEvent('session_created', 
            "New session created - User: $userId, Role: $userRole, IP: $currentIP");
        
        return [
            'success' => true,
            'session_id' => $sessionId,
            'csrf_token' => $_SESSION['csrf_token']
        ];
    }
    
    /**
     * حفظ الجلسة في قاعدة البيانات
     */
    private function saveSessionToDB($sessionId, $userId, $ip, $userAgent) {
        if (!$this->db) return;
        
        try {
            $sessionData = [
                'user_role' => $_SESSION['user_role'],
                'user_permissions' => $_SESSION['user_permissions'],
                'created_at' => date('Y-m-d H:i:s', $_SESSION['created_at'])
            ];
            
            $this->db->execute("
                INSERT INTO user_sessions 
                (id, user_id, ip_address, user_agent, payload, last_activity, expires_at) 
                VALUES (?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))
                ON DUPLICATE KEY UPDATE 
                last_activity = NOW(), 
                expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND),
                payload = ?
            ", [
                $sessionId, $userId, $ip, $userAgent, 
                json_encode($sessionData), SESSION_TIMEOUT, 
                SESSION_TIMEOUT, json_encode($sessionData)
            ]);
            
        } catch (Exception $e) {
            logError('Failed to save session to database: ' . $e->getMessage());
        }
    }
    
    /**
     * الحصول على الصلاحيات الافتراضية حسب الدور
     */
    private function getDefaultPermissions($role) {
        $permissions = [
            'admin' => ['*'],
            'manager' => [
                'contacts.*', 'messages.*', 'campaigns.*', 
                'reports.view', 'settings.view'
            ],
            'operator' => [
                'contacts.view', 'contacts.create', 'contacts.edit',
                'messages.send', 'messages.view',
                'campaigns.view', 'campaigns.create'
            ],
            'demo' => [
                'contacts.view', 'messages.send', 'messages.view',
                'campaigns.view', 'reports.view'
            ],
            'viewer' => [
                'contacts.view', 'messages.view', 
                'campaigns.view', 'reports.view'
            ]
        ];
        
        return $permissions[$role] ?? $permissions['demo'];
    }
    
    /**
     * إنهاء الجلسة
     */
    public function destroySession() {
        // حذف من قاعدة البيانات
        if ($this->db && isset($_SESSION['session_id'])) {
            try {
                $this->db->execute("DELETE FROM user_sessions WHERE id = ?", [$_SESSION['session_id']]);
            } catch (Exception $e) {
                logError('Failed to delete session from database: ' . $e->getMessage());
            }
        }
        
        $this->logSecurityEvent('session_destroyed', 'Session terminated');
        
        // تنظيف متغيرات الجلسة
        $_SESSION = [];
        
        // حذف كوكي الجلسة
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        // إنهاء الجلسة
        session_destroy();
    }
    
    /**
     * توليد CSRF Token
     */
    private function generateCSRFToken() {
        return bin2hex(random_bytes(32));
    }
    
    /**
     * الحصول على IP الحقيقي
     */
    private function getRealIP() {
        $ipKeys = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR'
        ];
        
        foreach ($ipKeys as $key) {
            if (array_key_exists($key, $_SERVER) && !empty($_SERVER[$key])) {
                $ip = trim(explode(',', $_SERVER[$key])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    
    /**
     * تسجيل أحداث الأمان
     */
    private function logSecurityEvent($action, $description) {
        if ($this->db) {
            try {
                $this->db->execute("
                    INSERT INTO activity_log 
                    (action, description, ip_address, user_agent, created_at) 
                    VALUES (?, ?, ?, ?, NOW())
                ", [
                    $action,
                    $description,
                    $this->getRealIP(),
                    $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            } catch (Exception $e) {
                // تجاهل أخطاء التسجيل
            }
        }
        
        if (function_exists('logMessage')) {
            logMessage("AUTH: $action - $description", 'INFO', 'security');
        }
    }
    
    /**
     * السماح بالوصول
     */
    private function allowAccess() {
        return [
            'success' => true,
            'authenticated' => $this->requiredAuth ? ($_SESSION['authenticated'] ?? false) : true,
            'user_id' => $_SESSION['user_id'] ?? null,
            'user_role' => $_SESSION['user_role'] ?? 'guest',
            'csrf_token' => $_SESSION['csrf_token'] ?? null
        ];
    }
    
    /**
     * منع الوصول
     */
    private function denyAccess($message, $code = 401) {
        // تسجيل محاولة الوصول المرفوضة
        $this->logSecurityEvent('access_denied', $message);
        
        // إرجاع خطأ JSON للطلبات API
        if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
            http_response_code($code);
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'error' => [
                    'message' => $message,
                    'code' => $code,
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ]);
            exit;
        }
        
        // توجيه لصفحة تسجيل الدخول للطلبات العادية
        if ($code === 401) {
            header('Location: /login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? ''));
            exit;
        }
        
        // توجيه لصفحة خطأ للحالات الأخرى
        header("Location: /error.html?code=$code");
        exit;
    }
    
    /**
     * تنظيف الجلسات المنتهية الصلاحية
     */
    public function cleanupExpiredSessions() {
        if (!$this->db) return 0;
        
        try {
            $deletedCount = $this->db->execute("
                DELETE FROM user_sessions 
                WHERE expires_at < NOW() 
                OR last_activity < DATE_SUB(NOW(), INTERVAL ? SECOND)
            ", [SESSION_TIMEOUT]);
            
            if ($deletedCount > 0) {
                $this->logSecurityEvent('sessions_cleanup', "Cleaned up $deletedCount expired sessions");
            }
            
            return $deletedCount;
            
        } catch (Exception $e) {
            logError('Session cleanup failed: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * الحصول على معلومات المستخدم الحالي
     */
    public function getCurrentUser() {
        if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
            return null;
        }
        
        return [
            'id' => $_SESSION['user_id'] ?? null,
            'role' => $_SESSION['user_role'] ?? 'guest',
            'permissions' => $_SESSION['user_permissions'] ?? [],
            'ip_address' => $_SESSION['ip_address'] ?? null,
            'created_at' => $_SESSION['created_at'] ?? null,
            'last_activity' => $_SESSION['last_activity'] ?? null
        ];
    }
}

/**
 * دوال مساعدة للمصادقة
 */

/**
 * فحص المصادقة السريع
 */
function requireAuth($role = null, $permission = null) {
    $auth = new AuthMiddleware();
    return $auth->handle(true, $role, $permission);
}

/**
 * إنشاء جلسة تجريبية
 */
function createDemoAuth() {
    $auth = new AuthMiddleware();
    return $auth->createAuthSession(null, 'demo');
}

/**
 * الحصول على المستخدم الحالي
 */
function getCurrentUser() {
    $auth = new AuthMiddleware();
    return $auth->getCurrentUser();
}

/**
 * إنهاء الجلسة
 */
function logout() {
    $auth = new AuthMiddleware();
    $auth->destroySession();
}

/**
 * فحص الصلاحية
 */
function hasPermission($permission) {
    $user = getCurrentUser();
    if (!$user) return false;
    
    $permissions = $user['permissions'] ?? [];
    return in_array('*', $permissions) || in_array($permission, $permissions);
}

// إنشاء جلسة تجريبية تلقائياً إذا لم تكن موجودة
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
    createDemoAuth();
}
?>