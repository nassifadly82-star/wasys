<?php
/**
 * =====================================================
 * WaSys - Rate Limiting System
 * =====================================================
 * نظام تحديد معدل الطلبات المتقدم مع حماية شاملة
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
 * فئة إدارة معدل الطلبات المتقدمة
 */
class RateLimit {
    private $db;
    private $cache;
    private $defaultLimits;
    private $enabledLimits;
    private $ipAddress;
    private $startTime;
    
    /**
     * الحصول على إعداد تفعيل Rate Limiting
     */
    private function getRateLimitingSetting() {
        // فحص الثوابت الموجودة فعلاً في config.php
        if (defined('API_RATE_LIMIT') && API_RATE_LIMIT > 0) {
            return true;
        }
        
        if (defined('API_BURST_LIMIT') && API_BURST_LIMIT > 0) {
            return true;
        }
        
        if (defined('MAX_LOGIN_ATTEMPTS') && MAX_LOGIN_ATTEMPTS > 0) {
            return true; // إذا كان هناك حماية للدخول، فعّل Rate Limiting
        }
        
        // فحص من قاعدة البيانات
        try {
            if ($this->db) {
                $setting = $this->db->selectOne("
                    SELECT setting_value 
                    FROM settings 
                    WHERE setting_key IN ('enable_rate_limiting', 'rate_limiting_enabled', 'api_rate_limiting') 
                    ORDER BY setting_key 
                    LIMIT 1
                ");
                
                if ($setting) {
                    $value = strtolower(trim($setting['setting_value']));
                    return in_array($value, ['true', '1', 'yes', 'on', 'enabled']);
                }
            }
        } catch (Exception $e) {
            // تجاهل أخطاء قاعدة البيانات في هذه المرحلة
            $this->logError('Failed to load rate limiting setting from database: ' . $e->getMessage());
        }
        
        // فحص متغيرات البيئة
        if (isset($_ENV['RATE_LIMITING_ENABLED'])) {
            return filter_var($_ENV['RATE_LIMITING_ENABLED'], FILTER_VALIDATE_BOOLEAN);
        }
        
        // القيمة الافتراضية - مفعّل للأمان
        return true;
    }
    
    /**
     * إنشاء مدير معدل الطلبات
     */
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->cache = [];
        $this->ipAddress = $this->getRealIP();
        $this->startTime = microtime(true);
        
        // الحدود الافتراضية
        $this->defaultLimits = [
            // حدود عامة
            'api_request' => ['limit' => 60, 'window' => 3600, 'burst' => 10], // 60 في الساعة، 10 في الدقيقة
            'login_attempt' => ['limit' => 5, 'window' => 900, 'burst' => 3], // 5 في 15 دقيقة، 3 في الدقيقة
            'password_reset' => ['limit' => 3, 'window' => 3600, 'burst' => 1], // 3 في الساعة، 1 في الدقيقة
            'contact_import' => ['limit' => 5, 'window' => 3600, 'burst' => 1], // 5 في الساعة، 1 في الدقيقة
            'message_send' => ['limit' => 1000, 'window' => 86400, 'burst' => 10], // 1000 في اليوم، 10 في الدقيقة
            
            // حدود رسائل الواتساب
            'whatsapp_normal' => ['limit' => 300, 'window' => 3600, 'burst' => 5], // عادي
            'whatsapp_high' => ['limit' => 500, 'window' => 3600, 'burst' => 8], // عالي
            'whatsapp_urgent' => ['limit' => 100, 'window' => 3600, 'burst' => 3], // عاجل
            
            // حدود تحميل الملفات
            'file_upload' => ['limit' => 20, 'window' => 3600, 'burst' => 3], // 20 في الساعة، 3 في الدقيقة
            'image_upload' => ['limit' => 50, 'window' => 3600, 'burst' => 5], // 50 في الساعة، 5 في الدقيقة
            
            // حدود البحث والتصفح
            'search_request' => ['limit' => 100, 'window' => 3600, 'burst' => 20], // 100 في الساعة، 20 في الدقيقة
            'contact_list' => ['limit' => 50, 'window' => 3600, 'burst' => 10], // 50 في الساعة، 10 في الدقيقة
            
            // حدود التقارير والإحصائيات
            'report_generation' => ['limit' => 10, 'window' => 3600, 'burst' => 2], // 10 في الساعة، 2 في الدقيقة
            'export_data' => ['limit' => 5, 'window' => 3600, 'burst' => 1], // 5 في الساعة، 1 في الدقيقة
        ];
        
        // تحديد الحدود المفعلة
        $this->enabledLimits = $this->getRateLimitingSetting();
        
        if (!$this->db) {
            throw new Exception('Database connection required for RateLimit');
        }
        
        // تحميل الحدود المخصصة من قاعدة البيانات
        $this->loadCustomLimits();
    }
    
    /**
     * فحص معدل الطلبات الأساسي
     */
    public function check($action, $identifier = null, $customLimits = null) {
        try {
            // إذا كان Rate Limiting معطل
            if (!$this->enabledLimits) {
                return $this->buildResponse(true, $action, [], []);
            }
            
            $identifier = $identifier ?: $this->ipAddress;
            
            // الحصول على الحدود
            $limits = $customLimits ?: $this->getLimitsForAction($action);
            if (!$limits) {
                return $this->buildResponse(true, $action, [], []);
            }
            
            // فحص الحد العادي (النافذة الطويلة)
            $windowCheck = $this->checkWindowLimit($action, $identifier, $limits['limit'], $limits['window']);
            if (!$windowCheck['allowed']) {
                return $windowCheck;
            }
            
            // فحص حد الانفجار (النافذة القصيرة - دقيقة واحدة)
            if (isset($limits['burst'])) {
                $burstCheck = $this->checkWindowLimit($action, $identifier, $limits['burst'], 60);
                if (!$burstCheck['allowed']) {
                    $burstCheck['limit_type'] = 'burst';
                    return $burstCheck;
                }
            }
            
            return $this->buildResponse(true, $action, $windowCheck['usage'], $limits);
            
        } catch (Exception $e) {
            $this->logError('Rate limit check error: ' . $e->getMessage());
            return $this->buildResponse(true, $action, [], [], 'Rate limit check failed');
        }
    }
    
    /**
     * فحص متقدم لمعدل الطلبات مع أولويات
     */
    public function checkAdvanced($action, $priority = 'normal', $identifier = null, $context = []) {
        try {
            $identifier = $identifier ?: $this->ipAddress;
            
            // الحصول على الحدود حسب الأولوية
            $limits = $this->getLimitsWithPriority($action, $priority);
            
            // فحص الحدود المتعددة
            $checks = [
                'minute' => $this->checkWindowLimit($action, $identifier, $limits['per_minute'], 60),
                'hour' => $this->checkWindowLimit($action, $identifier, $limits['per_hour'], 3600),
                'day' => $this->checkWindowLimit($action, $identifier, $limits['per_day'], 86400)
            ];
            
            // البحث عن أي حد تم تجاوزه
            foreach ($checks as $window => $check) {
                if (!$check['allowed']) {
                    $check['window'] = $window;
                    $check['priority'] = $priority;
                    $check['context'] = $context;
                    return $check;
                }
            }
            
            // تجميع الاستخدام من جميع النوافذ
            $usage = [
                'minute' => $checks['minute']['usage']['count'],
                'hour' => $checks['hour']['usage']['count'],
                'day' => $checks['day']['usage']['count']
            ];
            
            $remaining = [
                'minute' => $limits['per_minute'] - $usage['minute'],
                'hour' => $limits['per_hour'] - $usage['hour'],
                'day' => $limits['per_day'] - $usage['day']
            ];
            
            return [
                'allowed' => true,
                'action' => $action,
                'priority' => $priority,
                'usage' => $usage,
                'limits' => $limits,
                'remaining' => $remaining,
                'reset_times' => [
                    'minute' => time() + (60 - (time() % 60)),
                    'hour' => time() + (3600 - (time() % 3600)),
                    'day' => strtotime('tomorrow 00:00:00')
                ],
                'context' => $context
            ];
            
        } catch (Exception $e) {
            $this->logError('Advanced rate limit check error: ' . $e->getMessage());
            return $this->buildResponse(true, $action, [], []);
        }
    }
    
    /**
     * تسجيل طلب جديد
     */
    public function record($action, $identifier = null, $metadata = []) {
        try {
            $identifier = $identifier ?: $this->ipAddress;
            
            if (!$this->db) {
                return false;
            }
            
            // تسجيل الطلب في قاعدة البيانات
            $this->db->execute("
                INSERT INTO rate_limit_log 
                (action, identifier, ip_address, user_agent, metadata, created_at) 
                VALUES (?, ?, ?, ?, ?, NOW())
            ", [
                $action,
                $identifier,
                $this->ipAddress,
                $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
                json_encode($metadata)
            ]);
            
            // تنظيف السجلات القديمة (بشكل عشوائي لتوزيع الحمل)
            if (rand(1, 100) <= 5) { // 5% احتمال
                $this->cleanupOldRecords();
            }
            
            return true;
            
        } catch (Exception $e) {
            $this->logError('Rate limit record error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * إعادة تعيين حدود معدل الطلبات
     */
    public function reset($action, $identifier = null) {
        try {
            $identifier = $identifier ?: $this->ipAddress;
            
            if (!$this->db) {
                return false;
            }
            
            $deleted = $this->db->execute("
                DELETE FROM rate_limit_log 
                WHERE action = ? AND identifier = ?
            ", [$action, $identifier]);
            
            // مسح الكاش
            $cacheKey = $this->buildCacheKey($action, $identifier);
            unset($this->cache[$cacheKey]);
            
            $this->logActivity('rate_limit_reset', "Reset rate limit for action: $action, identifier: $identifier");
            
            return $deleted > 0;
            
        } catch (Exception $e) {
            $this->logError('Rate limit reset error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * الحصول على إحصائيات معدل الطلبات
     */
    public function getStats($action = null, $timeframe = 3600) {
        try {
            if (!$this->db) {
                return [];
            }
            
            $sql = "
                SELECT 
                    action,
                    COUNT(*) as total_requests,
                    COUNT(DISTINCT identifier) as unique_users,
                    COUNT(DISTINCT ip_address) as unique_ips,
                    MIN(created_at) as first_request,
                    MAX(created_at) as last_request
                FROM rate_limit_log 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
            ";
            
            $params = [$timeframe];
            
            if ($action) {
                $sql .= " AND action = ?";
                $params[] = $action;
            }
            
            $sql .= " GROUP BY action ORDER BY total_requests DESC";
            
            $stats = $this->db->select($sql, $params);
            
            // إضافة معلومات إضافية
            foreach ($stats as &$stat) {
                $stat['requests_per_minute'] = round($stat['total_requests'] / ($timeframe / 60), 2);
                $stat['avg_requests_per_user'] = round($stat['total_requests'] / $stat['unique_users'], 2);
            }
            
            return $stats;
            
        } catch (Exception $e) {
            $this->logError('Rate limit stats error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * الحصول على الطلبات المرفوضة
     */
    public function getBlockedRequests($timeframe = 3600, $limit = 100) {
        try {
            if (!$this->db) {
                return [];
            }
            
            return $this->db->select("
                SELECT 
                    action,
                    identifier,
                    ip_address,
                    user_agent,
                    COUNT(*) as attempts,
                    MAX(created_at) as last_attempt
                FROM rate_limit_log 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
                GROUP BY action, identifier, ip_address
                HAVING attempts > 1
                ORDER BY attempts DESC, last_attempt DESC
                LIMIT ?
            ", [$timeframe, $limit]);
            
        } catch (Exception $e) {
            $this->logError('Blocked requests query error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * إدارة القائمة البيضاء
     */
    public function manageWhitelist($action, $identifier, $operation = 'add') {
        try {
            if (!$this->db) {
                return false;
            }
            
            switch ($operation) {
                case 'add':
                    $this->db->execute("
                        INSERT IGNORE INTO rate_limit_whitelist 
                        (action, identifier, created_at) 
                        VALUES (?, ?, NOW())
                    ", [$action, $identifier]);
                    break;
                    
                case 'remove':
                    $this->db->execute("
                        DELETE FROM rate_limit_whitelist 
                        WHERE action = ? AND identifier = ?
                    ", [$action, $identifier]);
                    break;
                    
                case 'check':
                    $exists = $this->db->selectOne("
                        SELECT id FROM rate_limit_whitelist 
                        WHERE action = ? AND identifier = ?
                    ", [$action, $identifier]);
                    return (bool)$exists;
            }
            
            return true;
            
        } catch (Exception $e) {
            $this->logError('Whitelist management error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * فحص حد النافذة الزمنية
     */
    private function checkWindowLimit($action, $identifier, $limit, $window) {
        try {
            // التحقق من القائمة البيضاء
            if ($this->manageWhitelist($action, $identifier, 'check')) {
                return [
                    'allowed' => true,
                    'whitelisted' => true,
                    'usage' => ['count' => 0, 'window' => $window]
                ];
            }
            
            // فحص الكاش أولاً
            $cacheKey = $this->buildCacheKey($action, $identifier, $window);
            if (isset($this->cache[$cacheKey])) {
                $cached = $this->cache[$cacheKey];
                if ((time() - $cached['timestamp']) < 30) { // كاش لمدة 30 ثانية
                    return $cached['result'];
                }
            }
            
            // الاستعلام من قاعدة البيانات
            $count = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM rate_limit_log 
                WHERE action = ? 
                AND identifier = ? 
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
            ", [$action, $identifier, $window])['count'];
            
            $allowed = $count < $limit;
            $result = [
                'allowed' => $allowed,
                'usage' => [
                    'count' => (int)$count,
                    'limit' => $limit,
                    'window' => $window,
                    'percentage' => round(($count / $limit) * 100, 1)
                ],
                'retry_after' => $allowed ? 0 : $this->calculateRetryAfter($action, $identifier, $window),
                'reset_time' => time() + $window
            ];
            
            if (!$allowed) {
                $result['message'] = $this->buildLimitMessage($action, $count, $limit, $window);
                $this->logRateLimitViolation($action, $identifier, $count, $limit, $window);
            }
            
            // تخزين في الكاش
            $this->cache[$cacheKey] = [
                'timestamp' => time(),
                'result' => $result
            ];
            
            return $result;
            
        } catch (Exception $e) {
            $this->logError('Window limit check error: ' . $e->getMessage());
            return [
                'allowed' => true,
                'error' => $e->getMessage(),
                'usage' => ['count' => 0, 'window' => $window]
            ];
        }
    }
    
    /**
     * تحميل الحدود المخصصة
     */
    private function loadCustomLimits() {
        try {
            if (!$this->db) {
                return;
            }
            
            $customLimits = $this->db->select("
                SELECT action, limit_value, window_seconds, burst_limit 
                FROM rate_limit_settings 
                WHERE is_active = 1
            ");
            
            foreach ($customLimits as $limit) {
                $this->defaultLimits[$limit['action']] = [
                    'limit' => (int)$limit['limit_value'],
                    'window' => (int)$limit['window_seconds'],
                    'burst' => (int)$limit['burst_limit']
                ];
            }
            
        } catch (Exception $e) {
            $this->logError('Load custom limits error: ' . $e->getMessage());
        }
    }
    
    /**
     * الحصول على حدود الإجراء
     */
    private function getLimitsForAction($action) {
        // البحث في الحدود المخصصة أولاً
        if (isset($this->defaultLimits[$action])) {
            return $this->defaultLimits[$action];
        }
        
        // البحث عن حدود عامة للنوع
        $actionType = explode('_', $action)[0];
        if (isset($this->defaultLimits[$actionType])) {
            return $this->defaultLimits[$actionType];
        }
        
        // استخدام الحدود الافتراضية العامة
        return $this->defaultLimits['api_request'] ?? null;
    }
    
    /**
     * الحصول على حدود مع الأولوية
     */
    private function getLimitsWithPriority($action, $priority) {
        $baseLimits = $this->getLimitsForAction($action);
        
        if (!$baseLimits) {
            return [
                'per_minute' => 10,
                'per_hour' => 60,
                'per_day' => 1000
            ];
        }
        
        // تعديل الحدود حسب الأولوية
        $multipliers = [
            'low' => 0.5,
            'normal' => 1.0,
            'high' => 1.5,
            'urgent' => 0.3, // أولوية عاجلة لها حد أقل
            'premium' => 2.0
        ];
        
        $multiplier = $multipliers[$priority] ?? 1.0;
        
        return [
            'per_minute' => (int)($baseLimits['burst'] * $multiplier),
            'per_hour' => (int)($baseLimits['limit'] * $multiplier),
            'per_day' => (int)($baseLimits['limit'] * 24 * $multiplier)
        ];
    }
    
    /**
     * بناء استجابة معدل الطلبات
     */
    private function buildResponse($allowed, $action, $usage, $limits, $error = null) {
        $response = [
            'allowed' => $allowed,
            'action' => $action,
            'timestamp' => time(),
            'execution_time' => round((microtime(true) - $this->startTime) * 1000, 2) . 'ms'
        ];
        
        if (!empty($usage)) {
            $response['usage'] = $usage;
        }
        
        if (!empty($limits)) {
            $response['limits'] = $limits;
            if (isset($usage['count']) && isset($limits['limit'])) {
                $response['remaining'] = max(0, $limits['limit'] - $usage['count']);
            }
        }
        
        if ($error) {
            $response['error'] = $error;
        }
        
        if (!$allowed && isset($usage['window'])) {
            $response['retry_after'] = $this->calculateRetryAfter($action, $this->ipAddress, $usage['window']);
        }
        
        return $response;
    }
    
    /**
     * حساب وقت إعادة المحاولة
     */
    private function calculateRetryAfter($action, $identifier, $window) {
        try {
            if (!$this->db) {
                return $window;
            }
            
            $oldestRecord = $this->db->selectOne("
                SELECT created_at 
                FROM rate_limit_log 
                WHERE action = ? AND identifier = ? 
                AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)
                ORDER BY created_at ASC 
                LIMIT 1
            ", [$action, $identifier, $window]);
            
            if ($oldestRecord) {
                $oldestTime = strtotime($oldestRecord['created_at']);
                $retryAfter = ($oldestTime + $window) - time();
                return max(1, $retryAfter);
            }
            
            return $window;
            
        } catch (Exception $e) {
            return $window;
        }
    }
    
    /**
     * بناء رسالة تجاوز الحد
     */
    private function buildLimitMessage($action, $count, $limit, $window) {
        $windowText = $this->formatWindowTime($window);
        return "تم تجاوز الحد المسموح للإجراء '$action'. تم استخدام $count من أصل $limit خلال $windowText.";
    }
    
    /**
     * تنسيق وقت النافذة
     */
    private function formatWindowTime($seconds) {
        if ($seconds < 60) {
            return $seconds . ' ثانية';
        } elseif ($seconds < 3600) {
            return round($seconds / 60) . ' دقيقة';
        } elseif ($seconds < 86400) {
            return round($seconds / 3600) . ' ساعة';
        } else {
            return round($seconds / 86400) . ' يوم';
        }
    }
    
    /**
     * بناء مفتاح الكاش
     */
    private function buildCacheKey($action, $identifier, $window = '') {
        return md5($action . '_' . $identifier . '_' . $window);
    }
    
    /**
     * تسجيل مخالفة معدل الطلبات
     */
    private function logRateLimitViolation($action, $identifier, $count, $limit, $window) {
        $this->logActivity('rate_limit_violation', 
            "Rate limit exceeded: action=$action, identifier=$identifier, count=$count/$limit, window={$window}s"
        );
    }
    
    /**
     * تنظيف السجلات القديمة
     */
    private function cleanupOldRecords() {
        try {
            if (!$this->db) {
                return;
            }
            
            // حذف السجلات الأقدم من 7 أيام
            $deleted = $this->db->execute("
                DELETE FROM rate_limit_log 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
                LIMIT 1000
            ");
            
            if ($deleted > 0) {
                $this->logActivity('rate_limit_cleanup', "Cleaned up $deleted old rate limit records");
            }
            
        } catch (Exception $e) {
            $this->logError('Rate limit cleanup error: ' . $e->getMessage());
        }
    }
    
    /**
     * الحصول على عنوان IP الحقيقي
     */
    private function getRealIP() {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            return $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            return trim($ips[0]);
        } elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            return $_SERVER['HTTP_X_REAL_IP'];
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            return $_SERVER['REMOTE_ADDR'];
        }
        return 'unknown';
    }
    
    /**
     * تسجيل النشاط
     */
    private function logActivity($action, $description) {
        if (!$this->db) return;
        
        try {
            $this->db->execute("
                INSERT INTO activity_log 
                (action, description, resource_type, ip_address, user_agent, created_at) 
                VALUES (?, ?, 'rate_limit', ?, ?, NOW())
            ", [
                $action,
                $description,
                $this->ipAddress,
                $_SERVER['HTTP_USER_AGENT'] ?? 'RateLimit'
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
            logError($message, 'rate_limit');
        } else {
            error_log('[RateLimit] ' . $message);
        }
    }
}

/**
 * دوال مساعدة لمعدل الطلبات
 */

/**
 * فحص سريع لمعدل الطلبات
 */
function checkRateLimit($action, $identifier = null) {
    global $pdo;
    
    try {
        $rateLimit = new RateLimit($pdo);
        $result = $rateLimit->check($action, $identifier);
        
        if (!$result['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . ($result['retry_after'] ?? 60));
            die(json_encode([
                'success' => false,
                'error' => 'Rate limit exceeded',
                'message' => $result['message'] ?? 'تم تجاوز الحد المسموح من الطلبات',
                'retry_after' => $result['retry_after'] ?? 60
            ], JSON_UNESCAPED_UNICODE));
        }
        
        // تسجيل الطلب
        $rateLimit->record($action, $identifier);
        
        return $result;
        
    } catch (Exception $e) {
        error_log('Rate limit check failed: ' . $e->getMessage());
        return ['allowed' => true]; // السماح في حالة الخطأ
    }
}

/**
 * فحص متقدم لمعدل الطلبات
 */
function checkAdvancedRateLimit($action, $priority = 'normal', $identifier = null) {
    global $pdo;
    
    try {
        $rateLimit = new RateLimit($pdo);
        $result = $rateLimit->checkAdvanced($action, $priority, $identifier);
        
        if (!$result['allowed']) {
            http_response_code(429);
            header('Retry-After: ' . ($result['retry_after'] ?? 60));
            die(json_encode([
                'success' => false,
                'error' => 'Rate limit exceeded',
                'message' => $result['message'] ?? 'تم تجاوز الحد المسموح من الطلبات',
                'retry_after' => $result['retry_after'] ?? 60,
                'usage' => $result['usage'] ?? [],
                'limits' => $result['limits'] ?? []
            ], JSON_UNESCAPED_UNICODE));
        }
        
        // تسجيل الطلب
        $rateLimit->record($action, $identifier, ['priority' => $priority]);
        
        return $result;
        
    } catch (Exception $e) {
        error_log('Advanced rate limit check failed: ' . $e->getMessage());
        return ['allowed' => true];
    }
}

/**
 * إعادة تعيين معدل الطلبات للمستخدم
 */
function resetUserRateLimit($action, $identifier) {
    global $pdo;
    
    try {
        $rateLimit = new RateLimit($pdo);
        return $rateLimit->reset($action, $identifier);
    } catch (Exception $e) {
        error_log('Rate limit reset failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * الحصول على إحصائيات معدل الطلبات
 */
function getRateLimitStats($action = null, $timeframe = 3600) {
    global $pdo;
    
    try {
        $rateLimit = new RateLimit($pdo);
        return $rateLimit->getStats($action, $timeframe);
    } catch (Exception $e) {
        error_log('Rate limit stats failed: ' . $e->getMessage());
        return [];
    }
}
?>