<?php
/**
 * =====================================================
 * WaSys - Security Configuration
 * =====================================================
 * إعدادات الأمان والحماية للنظام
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

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

/**
 * فئة إدارة أمان النظام
 */
class WaSysSecurityManager {
    private $db;
    private $ipWhitelist = [];
    private $ipBlacklist = [];
    private $suspiciousPatterns = [];
    private $securityLevel = 'medium'; // low, medium, high, paranoid
    private $sessionTimeout;
    private $maxLoginAttempts;
    private $lockoutTime;
    
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->sessionTimeout = SESSION_TIMEOUT;
        $this->maxLoginAttempts = MAX_LOGIN_ATTEMPTS;
        $this->lockoutTime = LOGIN_LOCKOUT_TIME;
        
        $this->loadSecuritySettings();
        $this->initializeThreatPatterns();
        
        // تسجيل تهيئة النظام
        $this->logSecurityEvent('security_init', 'Security Manager initialized');
    }
    
    /**
     * تحميل إعدادات الأمان من قاعدة البيانات
     */
    private function loadSecuritySettings() {
        try {
            if ($this->db) {
                $stmt = $this->db->prepare("
                    SELECT setting_key, setting_value 
                    FROM settings 
                    WHERE category = 'security'
                ");
                $stmt->execute();
                $settings = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($settings as $setting) {
                    switch ($setting['setting_key']) {
                        case 'ip_whitelist':
                            $this->ipWhitelist = json_decode($setting['setting_value'], true) ?: [];
                            break;
                        case 'ip_blacklist':
                            $this->ipBlacklist = json_decode($setting['setting_value'], true) ?: [];
                            break;
                        case 'security_level':
                            $this->securityLevel = $setting['setting_value'] ?: 'medium';
                            break;
                    }
                }
            }
        } catch (Exception $e) {
            // إذا فشل تحميل الإعدادات، استخدم القيم الافتراضية
            if (function_exists('logError')) {
                logError('Failed to load security settings: ' . $e->getMessage());
            }
        }
    }
    
    /**
     * تهيئة أنماط التهديدات الأمنية
     */
    private function initializeThreatPatterns() {
        $this->suspiciousPatterns = [
            'sql_injection' => [
                '/(\%27)|(\')|(\-\-)|(\%23)|(#)/i',
                '/(\%3D)|(=)[^\n]*((\%27)|(\')|(\-\-)|(\%3B)|(;))/i',
                '/\w*((\%27)|(\'))((\%6F)|o|(\%4F))((\%72)|r|(\%52))/i',
                '/((\%27)|(\'))union/i',
                '/exec(\s|\+)+(s|x)p\w+/i',
                '/\b(union|select|insert|delete|update|drop|create|alter|exec|execute)\b/i'
            ],
            'xss' => [
                '/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/mi',
                '/javascript:/i',
                '/on\w+\s*=/i',
                '/expression\s*\(/i',
                '/<iframe\b/i',
                '/<object\b/i',
                '/<embed\b/i'
            ],
            'path_traversal' => [
                '/\.\.\//',
                '/\.\.\\\\/',
                '/%2e%2e%2f/',
                '/%2e%2e%5c/',
                '/\.\.\%2f/',
                '/\.\.\%5c/'
            ],
            'command_injection' => [
                '/;\s*(cat|ls|pwd|id|whoami|uname)/i',
                '/\|\s*(cat|ls|pwd|id|whoami|uname)/i',
                '/`[^`]*`/',
                '/\$\([^)]*\)/',
                '/&&\s*(cat|ls|pwd|id|whoami|uname)/i'
            ]
        ];
    }
    
    /**
     * تسجيل أحداث الأمان
     */
    private function logSecurityEvent($action, $description, $context = []) {
        try {
            $ip = $this->getRealIP();
            $timestamp = date('Y-m-d H:i:s');
            
            // تسجيل في قاعدة البيانات إذا كانت متاحة
            if ($this->db) {
                $stmt = $this->db->prepare("
                    INSERT INTO activity_log 
                    (action, description, ip_address, user_agent, created_at) 
                    VALUES (?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $action,
                    $description,
                    $ip,
                    $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            }
            
            // تسجيل في ملف السجل
            if (function_exists('logMessage')) {
                logMessage("SECURITY: $action - $description", 'WARNING', 'security');
            }
            
        } catch (Exception $e) {
            // تسجيل في ملف الخطأ كحل أخير
            if (function_exists('logError')) {
                logError('Failed to log security event: ' . $e->getMessage());
            }
        }
    }
    
    /**
     * الحصول على عنوان IP الحقيقي
     */
    private function getRealIP() {
        $ip_keys = [
            'HTTP_CF_CONNECTING_IP',     // CloudFlare
            'HTTP_X_FORWARDED_FOR',      // Load Balancer/Proxy
            'HTTP_X_REAL_IP',            // Nginx
            'HTTP_CLIENT_IP',            // Proxy
            'HTTP_X_FORWARDED',          // Proxy
            'HTTP_FORWARDED_FOR',        // Proxy
            'HTTP_FORWARDED',            // Proxy
            'REMOTE_ADDR'                // Direct connection
        ];
        
        foreach ($ip_keys as $key) {
            if (array_key_exists($key, $_SERVER) && !empty($_SERVER[$key])) {
                $ips = explode(',', $_SERVER[$key]);
                $ip = trim($ips[0]);
                
                // التحقق من صحة IP
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    
    /**
     * فحص الطلب للتهديدات الأمنية
     */
    public function scanRequest($data) {
        $threats = [];
        
        foreach ($data as $key => $value) {
            if (!is_string($value)) continue;
            
            foreach ($this->suspiciousPatterns as $threatType => $patterns) {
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
                'ip' => $this->getRealIP()
            ]);
        }
        
        return $threats;
    }
    
    /**
     * التحقق من حالة IP
     */
    public function validateIP($ip = null) {
        $ip = $ip ?: $this->getRealIP();
        
        // فحص القائمة السوداء
        if (in_array($ip, $this->ipBlacklist)) {
            $this->logSecurityEvent('blocked_ip_access', "Access denied for blacklisted IP: $ip");
            return false;
        }
        
        // فحص القائمة البيضاء (إذا كانت مفعلة)
        if (!empty($this->ipWhitelist) && !in_array($ip, $this->ipWhitelist)) {
            $this->logSecurityEvent('non_whitelisted_ip', "Access from non-whitelisted IP: $ip");
            return false;
        }
        
        return true;
    }
    
    /**
     * فحص معدل الطلبات
     */
    public function checkRateLimit($action, $limit = 60, $window = 3600) {
        if (!$this->db) return true;
        
        try {
            $ip = $this->getRealIP();
            
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count 
                FROM activity_log 
                WHERE action = ? 
                AND ip_address = ? 
                AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)
            ");
            $stmt->execute([$action, $ip, $window]);
            $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
            
            if ($count >= $limit) {
                $this->logSecurityEvent('rate_limit_exceeded', "Rate limit exceeded for action: $action from IP: $ip");
                return false;
            }
            
            return true;
            
        } catch (Exception $e) {
            if (function_exists('logError')) {
                logError('Rate limit check failed: ' . $e->getMessage());
            }
            return true; // السماح في حالة الخطأ
        }
    }
    
    /**
     * تنظيف البيانات
     */
    public function sanitizeData($data, $type = 'string') {
        if (is_array($data)) {
            return array_map(function($item) use ($type) {
                return $this->sanitizeData($item, $type);
            }, $data);
        }
        
        // إزالة null bytes
        $data = str_replace("\0", '', $data);
        
        switch ($type) {
            case 'phone':
                return preg_replace('/[^0-9+\-() ]/', '', trim($data));
                
            case 'email':
                return filter_var(trim($data), FILTER_SANITIZE_EMAIL);
                
            case 'number':
                return filter_var($data, FILTER_SANITIZE_NUMBER_INT);
                
            case 'url':
                return filter_var(trim($data), FILTER_SANITIZE_URL);
                
            default:
                // تنظيف عام
                $data = trim($data);
                $data = strip_tags($data);
                $data = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                
                // إزالة أنماط خطيرة
                foreach ($this->suspiciousPatterns['sql_injection'] as $pattern) {
                    $data = preg_replace($pattern, '', $data);
                }
                
                return $data;
        }
    }
    
    /**
     * إنشاء token آمن
     */
    public function generateSecureToken($length = 32) {
        return bin2hex(random_bytes($length / 2));
    }
}

// إنشاء كائن الأمان العام
global $waSysSecurity;
if (!isset($waSysSecurity)) {
    try {
        $waSysSecurity = new WaSysSecurityManager();
    } catch (Exception $e) {
        if (function_exists('logError')) {
            logError('Failed to initialize WaSys Security Manager: ' . $e->getMessage());
        }
        $waSysSecurity = null;
    }
}

// دوال مساعدة سريعة
function validateSecureAccess() {
    global $waSysSecurity;
    if ($waSysSecurity) {
        return $waSysSecurity->validateIP() && $waSysSecurity->checkRateLimit('page_access');
    }
    return true;
}

function secureSanitize($data, $type = 'string') {
    global $waSysSecurity;
    if ($waSysSecurity) {
        return $waSysSecurity->sanitizeData($data, $type);
    }
    return htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function scanForThreats($data) {
    global $waSysSecurity;
    if ($waSysSecurity) {
        return $waSysSecurity->scanRequest($data);
    }
    return [];
}