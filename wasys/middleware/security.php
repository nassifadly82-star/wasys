<?php
/**
 * =====================================================
 * WaSys - Security Middleware
 * =====================================================
 * طبقة الأمان والحماية الشاملة للنظام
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
 * فئة إدارة المصادقة والأمان
 */
class SecurityManager {
    private $db;
    private $sessionTimeout;
    private $maxLoginAttempts;
    private $lockoutTime;
    private $ipWhitelist = [];
    private $ipBlacklist = [];
    
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->sessionTimeout = SESSION_TIMEOUT;
        $this->maxLoginAttempts = MAX_LOGIN_ATTEMPTS;
        $this->lockoutTime = LOGIN_LOCKOUT_TIME;
        
        $this->loadSecuritySettings();
    }
    
    /**
     * تحميل إعدادات الأمان
     */
    private function loadSecuritySettings() {
        try {
            if ($this->db) {
                $settings = $this->db->select("
                    SELECT setting_key, setting_value 
                    FROM settings 
                    WHERE category = 'security'
                ");
                
                foreach ($settings as $setting) {
                    switch ($setting['setting_key']) {
                        case 'ip_whitelist':
                            $this->ipWhitelist = json_decode($setting['setting_value'], true) ?: [];
                            break;
                        case 'ip_blacklist':
                            $this->ipBlacklist = json_decode($setting['setting_value'], true) ?: [];
                            break;
                    }
                }
            }
        } catch (Exception $e) {
            logError('Failed to load security settings: ' . $e->getMessage());
        }
    }
    
    /**
     * التحقق من صحة الجلسة
     */
    public function validateSession() {
        // التحقق من وجود الجلسة
        if (!isset($_SESSION['authenticated']) || !$_SESSION['authenticated']) {
            return false;
        }
        
        // التحقق من انتهاء الصلاحية
        if (!isset($_SESSION['last_activity']) || (time() - $_SESSION['last_activity'] > $this->sessionTimeout)) {
            $this->logSecurityEvent('session_expired', 'Session expired due to inactivity');
            $this->destroySession();
            return false;
        }
        
        // التحقق من IP (حماية من Session Hijacking)
        if (isset($_SESSION['ip_address']) && $_SESSION['ip_address'] !== getRealIP()) {
            $this->logSecurityEvent('session_hijack_attempt', 'IP address mismatch detected');
            $this->destroySession();
            return false;
        }
        
        // التحقق من User Agent
        if (isset($_SESSION['user_agent']) && $_SESSION['user_agent'] !== ($_SERVER['HTTP_USER_AGENT'] ?? '')) {
            $this->logSecurityEvent('session_hijack_attempt', 'User agent mismatch detected');
            $this->destroySession();
            return false;
        }
        
        // تحديث آخر نشاط
        $_SESSION['last_activity'] = time();
        
        return true;
    }
    
    /**
     * إنشاء جلسة آمنة
     */
    public function createSecureSession($userId = null, $userType = 'demo') {
        // تجديد معرف الجلسة
        session_regenerate_id(true);
        
        $_SESSION['authenticated'] = true;
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_type'] = $userType;
        $_SESSION['ip_address'] = getRealIP();
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $_SESSION['created_at'] = time();
        $_SESSION['last_activity'] = time();
        $_SESSION['csrf_token'] = generateSecureToken(32);
        
        // حفظ معلومات الجلسة في قاعدة البيانات
        $this->saveSessionToDB();
        
        $this->logSecurityEvent('session_created', "Session created for user type: $userType");
        
        return true;
    }
    
    /**
     * حفظ معلومات الجلسة في قاعدة البيانات
     */
    private function saveSessionToDB() {
        if (!$this->db) return;
        
        try {
            $sessionData = [
                'user_type' => $_SESSION['user_type'],
                'ip_address' => $_SESSION['ip_address'],
                'user_agent' => $_SESSION['user_agent'],
                'created_at' => date('Y-m-d H:i:s', $_SESSION['created_at'])
            ];
            
            $this->db->execute("
                INSERT INTO user_sessions 
                (id, user_id, ip_address, user_agent, payload, last_activity, expires_at) 
                VALUES (?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))
                ON DUPLICATE KEY UPDATE 
                last_activity = NOW(), 
                expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND)
            ", [
                session_id(),
                $_SESSION['user_id'],
                $_SESSION['ip_address'],
                $_SESSION['user_agent'],
                json_encode($sessionData),
                $this->sessionTimeout,
                $this->sessionTimeout
            ]);
            
        } catch (Exception $e) {
            logError('Failed to save session to database: ' . $e->getMessage());
        }
    }
    
    /**
     * إنهاء الجلسة بأمان
     */
    public function destroySession() {
        // حذف الجلسة من قاعدة البيانات
        if ($this->db && isset($_SESSION['user_id'])) {
            try {
                $this->db->execute("
                    DELETE FROM user_sessions 
                    WHERE id = ? OR (user_id = ? AND ip_address = ?)
                ", [
                    session_id(),
                    $_SESSION['user_id'],
                    getRealIP()
                ]);
            } catch (Exception $e) {
                logError('Failed to delete session from database: ' . $e->getMessage());
            }
        }
        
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
        
        $this->logSecurityEvent('session_destroyed', 'Session destroyed');
    }
    
    /**
     * فحص محاولات تسجيل الدخول الفاشلة
     */
    public function checkFailedLoginAttempts($identifier = null) {
        $ip = getRealIP();
        $identifier = $identifier ?: $ip;
        
        try {
            if (!$this->db) return true;
            
            $attempts = $this->db->selectOne("
                SELECT COUNT(*) as count, MAX(created_at) as last_attempt
                FROM activity_log 
                WHERE action = 'failed_login' 
                AND ip_address = ? 
                AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
            ", [$ip, $this->lockoutTime]);
            
            if ($attempts && $attempts['count'] >= $this->maxLoginAttempts) {
                $timeLeft = $this->lockoutTime - (time() - strtotime($attempts['last_attempt']));
                
                $this->logSecurityEvent('login_blocked', "Login blocked due to too many failed attempts from IP: $ip");
                
                return [
                    'allowed' => false,
                    'message' => "تم حظر تسجيل الدخول لمدة " . ceil($timeLeft / 60) . " دقيقة بسبب المحاولات الفاشلة",
                    'retry_after' => $timeLeft
                ];
            }
            
            return ['allowed' => true];
            
        } catch (Exception $e) {
            logError('Failed to check login attempts: ' . $e->getMessage());
            return ['allowed' => true]; // السماح في حالة الخطأ
        }
    }
    
    /**
     * تسجيل محاولة فاشلة
     */
    public function recordFailedAttempt($action = 'failed_login', $description = '') {
        $this->logSecurityEvent($action, $description ?: "Failed $action attempt");
    }
    
    /**
     * التحقق من Rate Limiting
     */
    public function checkRateLimit($action, $limit = 60, $window = 3600) {
        $ip = getRealIP();
        
        try {
            if (!$this->db) return true;
            
            $count = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM activity_log 
                WHERE action = ? 
                AND ip_address = ? 
                AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
            ", [$action, $ip, $window])['count'];
            
            if ($count >= $limit) {
                $this->logSecurityEvent('rate_limit_exceeded', "Rate limit exceeded for action: $action from IP: $ip");
                return [
                    'allowed' => false,
                    'message' => 'تم تجاوز الحد المسموح من الطلبات',
                    'retry_after' => $window
                ];
            }
            
            return ['allowed' => true];
            
        } catch (Exception $e) {
            logError('Rate limit check failed: ' . $e->getMessage());
            return ['allowed' => true];
        }
    }
    
    /**
     * فحص IP المشبوه
     */
    public function validateIPAddress($ip = null) {
        $ip = $ip ?: getRealIP();
        
        // فحص القائمة السوداء
        if (in_array($ip, $this->ipBlacklist)) {
            $this->logSecurityEvent('blocked_ip_access', "Access denied for blacklisted IP: $ip");
            return [
                'allowed' => false,
                'reason' => 'IP address is blacklisted'
            ];
        }
        
        // فحص القائمة البيضاء (إذا كانت مفعلة)
        if (!empty($this->ipWhitelist) && !in_array($ip, $this->ipWhitelist)) {
            $this->logSecurityEvent('non_whitelisted_ip', "Access from non-whitelisted IP: $ip");
            return [
                'allowed' => false,
                'reason' => 'IP address not in whitelist'
            ];
        }
        
        // فحص IPs الخطيرة المعروفة
        if ($this->isKnownThreatIP($ip)) {
            $this->logSecurityEvent('threat_ip_detected', "Access from known threat IP: $ip");
            return [
                'allowed' => false,
                'reason' => 'IP address flagged as security threat'
            ];
        }
        
        return ['allowed' => true];
    }
    
    /**
     * فحص IP معروف كتهديد
     */
    private function isKnownThreatIP($ip) {
        // قائمة IPs معروفة كتهديدات (يمكن تحديثها من مصادر خارجية)
        $knownThreats = [
            '0.0.0.0', // مثال
            // يمكن إضافة المزيد هنا أو تحميلها من API خارجي
        ];
        
        return in_array($ip, $knownThreats);
    }
    
    /**
     * فحص محتوى مشبوه في الطلب
     */
    public function scanRequestForThreats($request) {
        $threats = [];
        
        // أنماط SQL Injection
        $sqlPatterns = [
            '/(\%27)|(\')|(\-\-)|(\%23)|(#)/i',
            '/(\%3D)|(=)[^\n]*((\%27)|(\')|(\-\-)|(\%3B)|(;))/i',
            '/\w*((\%27)|(\'))((\%6F)|o|(\%4F))((\%72)|r|(\%52))/i',
            '/((\%27)|(\'))union/i',
            '/exec(\s|\+)+(s|x)p\w+/i',
            '/\b(union|select|insert|delete|update|drop|create|alter|exec|execute)\b/i'
        ];
        
        // أنماط XSS
        $xssPatterns = [
            '/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/mi',
            '/javascript:/i',
            '/on\w+\s*=/i',
            '/expression\s*\(/i',
            '/<iframe\b/i',
            '/<object\b/i',
            '/<embed\b/i'
        ];
        
        // أنماط Path Traversal
        $pathPatterns = [
            '/\.\.\//',
            '/\.\.\\\\/',
            '/%2e%2e%2f/',
            '/%2e%2e%5c/',
            '/\.\.\%2f/',
            '/\.\.\%5c/'
        ];
        
        // أنماط Command Injection
        $cmdPatterns = [
            '/;\s*(cat|ls|pwd|id|whoami|uname)/i',
            '/\|\s*(cat|ls|pwd|id|whoami|uname)/i',
            '/`[^`]*`/',
            '/\$\([^)]*\)/',
            '/&&\s*(cat|ls|pwd|id|whoami|uname)/i'
        ];
        
        $allPatterns = [
            'sql_injection' => $sqlPatterns,
            'xss' => $xssPatterns,
            'path_traversal' => $pathPatterns,
            'command_injection' => $cmdPatterns
        ];
        
        foreach ($request as $key => $value) {
            if (!is_string($value)) continue;
            
            foreach ($allPatterns as $threatType => $patterns) {
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $value)) {
                        $threats[] = [
                            'type' => $threatType,
                            'field' => $key,
                            'pattern' => $pattern,
                            'value' => substr($value, 0, 100)
                        ];
                    }
                }
            }
        }
        
        if (!empty($threats)) {
            $this->logSecurityEvent('threat_detected', 'Security threats detected in request', [
                'threats' => $threats,
                'ip' => getRealIP(),
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
            ]);
        }
        
        return $threats;
    }
    
    /**
     * تنظيف البيانات من التهديدات
     */
    public function sanitizeInput($data, $type = 'string') {
        if (is_array($data)) {
            return array_map(function($item) use ($type) {
                return $this->sanitizeInput($item, $type);
            }, $data);
        }
        
        // إزالة null bytes
        $data = str_replace("\0", '', $data);
        
        // تنظيف حسب النوع
        switch ($type) {
            case 'phone':
                return preg_replace('/[^0-9+\-() ]/', '', trim($data));
                
            case 'email':
                return filter_var(trim($data), FILTER_SANITIZE_EMAIL);
                
            case 'number':
                return filter_var($data, FILTER_SANITIZE_NUMBER_INT);
                
            case 'float':
                return filter_var($data, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
                
            case 'url':
                return filter_var(trim($data), FILTER_SANITIZE_URL);
                
            case 'html':
                return htmlspecialchars(trim($data), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                
            case 'filename':
                // تنظيف أسماء الملفات
                $data = preg_replace('/[^a-zA-Z0-9._-]/', '', basename($data));
                return substr($data, 0, 255);
                
            default:
                // تنظيف عام للنصوص
                $data = trim($data);
                $data = strip_tags($data);
                $data = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                
                // إزالة أنماط SQL خطيرة
                $dangerousPatterns = [
                    '/(\%27)|(\')|(\-\-)|(\%23)|(#)/i',
                    '/(\%3D)|(=)[^\n]*((\%27)|(\')|(\-\-)|(\%3B)|(;))/i',
                    '/\w*((\%27)|(\'))((\%6F)|o|(\%4F))((\%72)|r|(\%52))/i',
                    '/((\%27)|(\'))union/i'
                ];
                
                foreach ($dangerousPatterns as $pattern) {
                    $data = preg_replace($pattern, '', $data);
                }
                
                return $data;
        }
    }
    
    /**
     * التحقق من CSRF Token
     */
    public function validateCSRFToken($token) {
        if (!isset($_SESSION['csrf_token'])) {
            return false;
        }
        
        $isValid = hash_equals($_SESSION['csrf_token'], $token);
        
        if (!$isValid) {
            $this->logSecurityEvent('csrf_token_mismatch', 'Invalid CSRF token detected');
        }
        
        return $isValid;
    }
    
    /**
     * إنشاء CSRF Token جديد
     */
    public function generateCSRFToken() {
        $_SESSION['csrf_token'] = generateSecureToken(32);
        return $_SESSION['csrf_token'];
    }
    
    /**
     * تشفير البيانات الحساسة
     */
    public function encryptSensitiveData($data) {
        return encryptData($data, ENCRYPTION_KEY);
    }
    
    /**
     * فك تشفير البيانات الحساسة
     */
    public function decryptSensitiveData($encryptedData) {
        return decryptData($encryptedData, ENCRYPTION_KEY);
    }
    
    /**
     * إنشاء hash آمن لكلمة المرور
     */
    public function hashPassword($password) {
        if (strlen($password) < MIN_PASSWORD_LENGTH) {
            throw new Exception('Password too short');
        }
        
        return password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
    }
    
    /**
     * التحقق من كلمة المرور
     */
    public function verifyPassword($password, $hash) {
        return password_verify($password, $hash);
    }
    
    /**
     * التحقق من قوة كلمة المرور
     */
    public function validatePasswordStrength($password) {
        $errors = [];
        
        if (strlen($password) < MIN_PASSWORD_LENGTH) {
            $errors[] = "Password must be at least " . MIN_PASSWORD_LENGTH . " characters long";
        }
        
        if (REQUIRE_UPPERCASE && !preg_match('/[A-Z]/', $password)) {
            $errors[] = "Password must contain at least one uppercase letter";
        }
        
        if (REQUIRE_NUMBERS && !preg_match('/[0-9]/', $password)) {
            $errors[] = "Password must contain at least one number";
        }
        
        if (REQUIRE_SPECIAL_CHARS && !preg_match('/[^a-zA-Z0-9]/', $password)) {
            $errors[] = "Password must contain at least one special character";
        }
        
        // فحص كلمات المرور الشائعة
        $commonPasswords = [
            'password', '123456', 'password123', 'admin', 'qwerty',
            'letmein', 'welcome', 'monkey', '1234567890'
        ];
        
        if (in_array(strtolower($password), $commonPasswords)) {
            $errors[] = "Password is too common";
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'strength' => $this->calculatePasswordStrength($password)
        ];
    }
    
    /**
     * حساب قوة كلمة المرور
     */
    private function calculatePasswordStrength($password) {
        $score = 0;
        
        // الطول
        $score += min(strlen($password) * 2, 20);
        
        // الأحرف الكبيرة
        if (preg_match('/[A-Z]/', $password)) $score += 10;
        
        // الأحرف الصغيرة
        if (preg_match('/[a-z]/', $password)) $score += 10;
        
        // الأرقام
        if (preg_match('/[0-9]/', $password)) $score += 10;
        
        // الرموز الخاصة
        if (preg_match('/[^a-zA-Z0-9]/', $password)) $score += 15;
        
        // التنوع
        $unique = strlen(count_chars($password, 3));
        $score += min($unique * 2, 20);
        
        if ($score >= 80) return 'strong';
        if ($score >= 60) return 'medium';
        if ($score >= 40) return 'weak';
        return 'very_weak';
    }
    
    /**
     * تسجيل أحداث الأمان
     */
    public function logSecurityEvent($action, $description, $context = []) {
        try {
            if ($this->db) {
                $contextData = array_merge($context, [
                    'ip' => getRealIP(),
                    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
                    'session_id' => session_id(),
                    'timestamp' => date('Y-m-d H:i:s')
                ]);
                
                $this->db->execute("
                    INSERT INTO activity_log 
                    (action, description, ip_address, user_agent, created_at) 
                    VALUES (?, ?, ?, ?, NOW())
                ", [
                    $action,
                    $description,
                    $contextData['ip'],
                    $contextData['user_agent']
                ]);
                
                // تسجيل في سجل الأمان أيضاً
                $this->db->execute("
                    INSERT INTO system_logs 
                    (log_type, component, message, context, ip_address, created_at) 
                    VALUES ('security', 'SecurityManager', ?, ?, ?, NOW())
                ", [
                    "$action: $description",
                    json_encode($contextData),
                    $contextData['ip']
                ]);
            }
            
            // تسجيل في ملف السجل
            logMessage("SECURITY: $action - $description", 'WARNING', 'security');
            
        } catch (Exception $e) {
            logError('Failed to log security event: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف الجلسات المنتهية الصلاحية
     */
    public function cleanupExpiredSessions() {
        if (!$this->db) return 0;
        
        try {
            $deleted = $this->db->execute("
                DELETE FROM user_sessions 
                WHERE expires_at < NOW() OR last_activity < DATE_SUB(NOW(), INTERVAL ? SECOND)
            ", [$this->sessionTimeout]);
            
            if ($deleted > 0) {
                $this->logSecurityEvent('sessions_cleanup', "Cleaned up $deleted expired sessions");
            }
            
            return $deleted;
            
        } catch (Exception $e) {
            logError('Session cleanup failed: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * الحصول على تقرير أمني
     */
    public function getSecurityReport($days = 7) {
        if (!$this->db) return [];
        
        try {
            $report = [];
            
            // إحصائيات الأمان
            $report['overview'] = $this->db->selectOne("
                SELECT 
                    COUNT(CASE WHEN action LIKE '%failed%' THEN 1 END) as failed_attempts,
                    COUNT(CASE WHEN action LIKE '%blocked%' THEN 1 END) as blocked_attempts,
                    COUNT(CASE WHEN action LIKE '%threat%' THEN 1 END) as threat_detections,
                    COUNT(DISTINCT ip_address) as unique_ips,
                    COUNT(*) as total_events
                FROM activity_log 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            ", [$days]);
            
            // أكثر IPs نشاطاً
            $report['top_ips'] = $this->db->select("
                SELECT 
                    ip_address,
                    COUNT(*) as event_count,
                    COUNT(CASE WHEN action LIKE '%failed%' THEN 1 END) as failed_count,
                    MAX(created_at) as last_activity
                FROM activity_log 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY ip_address 
                ORDER BY event_count DESC 
                LIMIT 10
            ", [$days]);
            
            // أحداث الأمان الأخيرة
            $report['recent_events'] = $this->db->select("
                SELECT action, description, ip_address, created_at
                FROM activity_log 
                WHERE action IN ('failed_login', 'threat_detected', 'session_hijack_attempt', 'blocked_ip_access')
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                ORDER BY created_at DESC 
                LIMIT 20
            ", [$days]);
            
            // توزيع الأحداث حسب اليوم
            $report['daily_distribution'] = $this->db->select("
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as total_events,
                    COUNT(CASE WHEN action LIKE '%failed%' THEN 1 END) as failed_events,
                    COUNT(CASE WHEN action LIKE '%threat%' THEN 1 END) as threat_events
                FROM activity_log 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                GROUP BY DATE(created_at) 
                ORDER BY date DESC
            ", [$days]);
            
            return $report;
            
        } catch (Exception $e) {
            logError('Failed to generate security report: ' . $e->getMessage());
            return [];
        }
    }
}

/**
 * فئة إدارة الصلاحيات
 */
class PermissionManager {
    private $permissions = [
        'admin' => ['*'], // جميع الصلاحيات
        'manager' => [
            'contacts.view', 'contacts.create', 'contacts.edit', 'contacts.delete',
            'messages.view', 'messages.send', 'messages.delete',
            'campaigns.view', 'campaigns.create', 'campaigns.edit', 'campaigns.delete',
            'reports.view', 'settings.view'
        ],
        'operator' => [
            'contacts.view', 'contacts.create', 'contacts.edit',
            'messages.view', 'messages.send',
            'campaigns.view', 'campaigns.create'
        ],
        'viewer' => [
            'contacts.view', 'messages.view', 'campaigns.view', 'reports.view'
        ]
    ];
    
    /**
     * التحقق من الصلاحية
     */
    public function hasPermission($role, $permission) {
        if (!isset($this->permissions[$role])) {
            return false;
        }
        
        $rolePermissions = $this->permissions[$role];
        
        // المدير له جميع الصلاحيات
        if (in_array('*', $rolePermissions)) {
            return true;
        }
        
        return in_array($permission, $rolePermissions);
    }
    
    /**
     * الحصول على جميع صلاحيات الدور
     */
    public function getRolePermissions($role) {
        return $this->permissions[$role] ?? [];
    }
}

/**
 * دوال مساعدة للأمان
 */

/**
 * فحص الأمان الشامل للطلب
 */
function validateSecureRequest($requireAuth = true, $requiredPermission = null) {
    $security = new SecurityManager();
    
    // فحص IP
    $ipCheck = $security->validateIPAddress();
    if (!$ipCheck['allowed']) {
        http_response_code(403);
        die(json_encode([
            'success' => false,
            'error' => 'Access denied: ' . $ipCheck['reason']
        ]));
    }
    
    // فحص Rate Limiting
    $rateCheck = $security->checkRateLimit('api_request');
    if (!$rateCheck['allowed']) {
        http_response_code(429);
        die(json_encode([
            'success' => false,
            'error' => $rateCheck['message']
        ]));
    }
    
    // فحص المصادقة إذا مطلوبة
    if ($requireAuth && !$security->validateSession()) {
        http_response_code(401);
        die(json_encode([
            'success' => false,
            'error' => 'Authentication required'
        ]));
    }
    
    // فحص الصلاحية إذا مطلوبة
    if ($requiredPermission && isset($_SESSION['user_role'])) {
        $permissions = new PermissionManager();
        if (!$permissions->hasPermission($_SESSION['user_role'], $requiredPermission)) {
            http_response_code(403);
            die(json_encode([
                'success' => false,
                'error' => 'Insufficient permissions'
            ]));
        }
    }
    
    // فحص CSRF للطلبات POST/PUT/DELETE
    if (in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'DELETE'])) {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!$security->validateCSRFToken($token)) {
            http_response_code(403);
            die(json_encode([
                'success' => false,
                'error' => 'Invalid CSRF token'
            ]));
        }
    }
    
    // فحص التهديدات في البيانات
    $requestData = array_merge($_GET, $_POST, json_decode(file_get_contents('php://input'), true) ?: []);
    $threats = $security->scanRequestForThreats($requestData);
    
    if (!empty($threats)) {
        http_response_code(400);
        die(json_encode([
            'success' => false,
            'error' => 'Security threat detected in request'
        ]));
    }
    
    return $security;
}

/**
 * إنشاء جلسة تجريبية آمنة
 */
function createDemoSession() {
    $security = new SecurityManager();
    return $security->createSecureSession(null, 'demo');
}

/**
 * تنظيف البيانات بشكل آمن
 */
function secureSanitize($data, $type = 'string') {
    $security = new SecurityManager();
    return $security->sanitizeInput($data, $type);
}

// إنشاء الكائن العام للأمان
global $securityManager;
if (!isset($securityManager)) {
    try {
        $securityManager = new SecurityManager();
        
        // إنشاء جلسة تجريبية إذا لم تكن موجودة
        if (!$securityManager->validateSession()) {
            createDemoSession();
        }
        
    } catch (Exception $e) {
        logError('Failed to initialize Security Manager: ' . $e->getMessage());
        $securityManager = null;
    }
}
?>