<?php
/**
 * =====================================================
 * WaSys - Enhanced Configuration File
 * =====================================================
 * نظام إدارة التسويق عبر الواتساب
 * ملف الإعدادات الشامل مع الأمان المحسّن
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

// =====================================================
// إعدادات النظام الأساسية
// =====================================================

// معلومات التطبيق
define('APP_NAME', 'WaSys');
define('APP_VERSION', '1.0.0');
define('APP_DESCRIPTION', 'نظام إدارة التسويق عبر الواتساب');
define('APP_AUTHOR', 'WaSys Development Team');
define('APP_LICENSE', 'MIT');

// البيئة والوضع
define('ENVIRONMENT', 'production'); // development, staging, production
define('DEBUG_MODE', ENVIRONMENT === 'development');
define('MAINTENANCE_MODE', false);

// URLs والمسارات
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
define('APP_URL', $protocol . $host);
define('API_BASE_URL', APP_URL . '/api');

// =====================================================
// إعدادات المجلدات والمسارات
// =====================================================

define('BASE_DIR', dirname(__DIR__));
define('CONFIG_DIR', BASE_DIR . '/config');
define('INCLUDES_DIR', BASE_DIR . '/includes');
define('API_DIR', BASE_DIR . '/api');
define('UPLOAD_DIR', BASE_DIR . '/uploads/');
define('LOG_DIR', BASE_DIR . '/logs/');
define('BACKUP_DIR', BASE_DIR . '/backups/');
define('SESSION_DIR', BASE_DIR . '/sessions/');
define('TEMP_DIR', BASE_DIR . '/temp/');
define('CACHE_DIR', BASE_DIR . '/cache/');

// إنشاء المجلدات المطلوبة
$required_dirs = [
    UPLOAD_DIR, LOG_DIR, BACKUP_DIR, SESSION_DIR, 
    TEMP_DIR, CACHE_DIR,
    UPLOAD_DIR . 'images/', UPLOAD_DIR . 'documents/',
    UPLOAD_DIR . 'audio/', UPLOAD_DIR . 'video/',
    SESSION_DIR . 'whatsapp/', SESSION_DIR . 'user/'
];

foreach ($required_dirs as $dir) {
    if (!is_dir($dir)) {
        if (mkdir($dir, 0755, true)) {
            // حماية المجلد
            $htaccess_content = "Order deny,allow\nDeny from all\n<Files *.log>\nOrder allow,deny\nDeny from all\n</Files>";
            file_put_contents($dir . '.htaccess', $htaccess_content);
            
            // ملف index.php فارغ للحماية
            file_put_contents($dir . 'index.php', '<?php /* Access Denied */ ?>');
        }
    }
}

// =====================================================
// إعدادات قاعدة البيانات
// =====================================================

define('DB_HOST', 'localhost');
define('DB_NAME', 'u149603580_wasys_db');
define('DB_USER', 'u149603580_nassif');
define('DB_PASS', 'Nassif3682');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATION', 'utf8mb4_unicode_ci');

// إعدادات اتصال PDO
define('DB_OPTIONS', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_PERSISTENT => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET . " COLLATE " . DB_COLLATION,
    PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
    PDO::ATTR_TIMEOUT => 30
]);

// =====================================================
// إعدادات الأمان
// =====================================================

// مفاتيح التشفير (يجب تغييرها في الإنتاج)
define('ENCRYPTION_KEY', 'WaSys2024SecretKey!@#$%^&*()');
define('JWT_SECRET', 'WaSysJWTSecret2024!@#$%^&*()');
define('CSRF_TOKEN_NAME', 'wasys_csrf_token');

// إعدادات الجلسة
define('SESSION_NAME', 'WASYS_SESSION');
define('SESSION_TIMEOUT', 3600); // ساعة واحدة
define('SESSION_REGENERATE_INTERVAL', 300); // 5 دقائق
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 دقيقة

// إعدادات كلمات المرور
define('MIN_PASSWORD_LENGTH', 8);
define('REQUIRE_SPECIAL_CHARS', true);
define('REQUIRE_NUMBERS', true);
define('REQUIRE_UPPERCASE', true);

// =====================================================
// حدود النظام
// =====================================================

// حدود الرسائل
define('MAX_MESSAGES_PER_DAY', 1000);
define('MAX_MESSAGES_PER_HOUR', 300);
define('MAX_MESSAGES_PER_MINUTE', 10);
define('DEFAULT_MESSAGE_DELAY', 2); // ثواني
define('MAX_RETRY_ATTEMPTS', 3);

// حدود الملفات
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('MAX_IMAGE_SIZE', 2 * 1024 * 1024); // 2MB
define('MAX_DOCUMENT_SIZE', 10 * 1024 * 1024); // 10MB
define('MAX_AUDIO_SIZE', 16 * 1024 * 1024); // 16MB
define('MAX_VIDEO_SIZE', 50 * 1024 * 1024); // 50MB

// حدود المحتوى
define('MAX_MESSAGE_LENGTH', 4096);
define('MAX_CONTACT_IMPORT', 500);
define('MAX_CAMPAIGN_CONTACTS', 1000);
define('MAX_CONTACTS_PER_REQUEST', 100);

// حدود API
define('API_RATE_LIMIT', 60); // طلبات في الساعة
define('API_BURST_LIMIT', 10); // طلبات في الدقيقة
define('API_TIMEOUT', 30); // ثانية

// =====================================================
// إعدادات WhatsApp
// =====================================================

define('WHATSAPP_SESSION_PATH', SESSION_DIR . 'whatsapp/');
define('WHATSAPP_QR_TIMEOUT', 300); // 5 دقائق
define('WHATSAPP_CONNECTION_TIMEOUT', 60); // دقيقة
define('WHATSAPP_RECONNECT_ATTEMPTS', 3);
define('WHATSAPP_MESSAGE_TIMEOUT', 30); // ثانية

// أنواع الملفات المدعومة
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
define('ALLOWED_DOCUMENT_TYPES', ['pdf', 'doc', 'docx', 'txt', 'xlsx', 'pptx']);
define('ALLOWED_AUDIO_TYPES', ['mp3', 'wav', 'ogg', 'aac', 'm4a']);
define('ALLOWED_VIDEO_TYPES', ['mp4', 'avi', 'mov', 'webm', 'mkv']);

// =====================================================
// إعدادات التخزين المؤقت
// =====================================================

define('CACHE_ENABLED', true);
define('CACHE_DEFAULT_TTL', 3600); // ساعة واحدة
define('CACHE_DRIVER', 'file'); // file, redis, memcached
define('CACHE_PREFIX', 'wasys_');

// إعدادات Redis (إذا كان متاحاً)
define('REDIS_HOST', '127.0.0.1');
define('REDIS_PORT', 6379);
define('REDIS_PASSWORD', '');
define('REDIS_DATABASE', 0);

// =====================================================
// إعدادات السجلات
// =====================================================

define('LOG_LEVEL', DEBUG_MODE ? 'DEBUG' : 'INFO'); // ERROR, WARNING, INFO, DEBUG
define('LOG_RETENTION_DAYS', 90);
define('MAX_LOG_FILE_SIZE', 10 * 1024 * 1024); // 10MB
define('LOG_ROTATION_ENABLED', true);

// أنواع السجلات
define('LOG_TYPES', [
    'error' => 'error.log',
    'warning' => 'warning.log',
    'info' => 'info.log',
    'debug' => 'debug.log',
    'security' => 'security.log',
    'api' => 'api.log',
    'whatsapp' => 'whatsapp.log',
    'campaign' => 'campaign.log',
    'database' => 'database.log'
]);

// =====================================================
// إعدادات البريد الإلكتروني
// =====================================================

define('MAIL_ENABLED', false);
define('MAIL_DRIVER', 'smtp'); // smtp, sendmail, mail
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_USERNAME', '');
define('MAIL_PASSWORD', '');
define('MAIL_ENCRYPTION', 'tls'); // tls, ssl
define('MAIL_FROM_ADDRESS', 'noreply@wasys.com');
define('MAIL_FROM_NAME', 'WaSys System');

// =====================================================
// إعدادات التنبيهات
// =====================================================

define('ALERTS_ENABLED', true);
define('ALERT_EMAIL', 'admin@wasys.com');
define('ALERT_THRESHOLDS', [
    'disk_space' => 90, // نسبة مئوية
    'memory_usage' => 85,
    'failed_messages' => 10, // في الساعة
    'error_rate' => 5 // نسبة مئوية
]);

// =====================================================
// إعدادات النسخ الاحتياطي
// =====================================================

define('BACKUP_ENABLED', true);
define('BACKUP_RETENTION_DAYS', 30);
define('BACKUP_COMPRESSION', true);
define('BACKUP_ENCRYPTION', true);
define('AUTO_BACKUP_HOUR', 2); // 2 صباحاً

// أنواع النسخ الاحتياطية
define('BACKUP_TYPES', [
    'database' => true,
    'files' => true,
    'logs' => false,
    'sessions' => false
]);

// =====================================================
// إعدادات المنطقة الزمنية واللغة
// =====================================================

define('DEFAULT_TIMEZONE', 'Africa/Cairo');
define('DEFAULT_LANGUAGE', 'ar');
define('DEFAULT_LOCALE', 'ar_EG.UTF-8');
define('DATE_FORMAT', 'Y-m-d H:i:s');
define('DISPLAY_DATE_FORMAT', 'd/m/Y H:i');

// إعدادات الترميز
define('DEFAULT_CHARSET', 'UTF-8');
define('DB_CHARSET_COLLATION', 'utf8mb4_unicode_ci');

// =====================================================
// إعدادات PHP المحسّنة
// =====================================================

// إعدادات الأمان
ini_set('expose_php', 'Off');
ini_set('display_errors', DEBUG_MODE ? 'On' : 'Off');
ini_set('display_startup_errors', DEBUG_MODE ? 'On' : 'Off');
ini_set('log_errors', 'On');
ini_set('error_log', LOG_DIR . 'php_errors.log');

// إعدادات الجلسة
ini_set('session.name', SESSION_NAME);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', !DEBUG_MODE ? 1 : 0);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
ini_set('session.gc_probability', 1);
ini_set('session.gc_divisor', 100);

// إعدادات الأداء
ini_set('memory_limit', '256M');
ini_set('max_execution_time', DEBUG_MODE ? 0 : 300);
ini_set('max_input_time', 60);
ini_set('post_max_size', '20M');
ini_set('upload_max_filesize', '10M');
ini_set('max_file_uploads', 20);

// إعدادات إضافية للأمان
ini_set('file_uploads', 'On');
ini_set('allow_url_fopen', 'Off');
ini_set('allow_url_include', 'Off');
ini_set('enable_dl', 'Off');

// =====================================================
// تهيئة المنطقة الزمنية والترميز
// =====================================================

date_default_timezone_set(DEFAULT_TIMEZONE);
mb_internal_encoding(DEFAULT_CHARSET);
setlocale(LC_ALL, DEFAULT_LOCALE);

// =====================================================
// بدء الجلسة الآمنة
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    // تعيين مسار حفظ الجلسة
    if (is_writable(SESSION_DIR . 'user/')) {
        session_save_path(SESSION_DIR . 'user/');
    }
    
    session_start();
    
    // تجديد الجلسة دورياً
    if (!isset($_SESSION['last_regeneration'])) {
        $_SESSION['last_regeneration'] = time();
    } elseif (time() - $_SESSION['last_regeneration'] > SESSION_REGENERATE_INTERVAL) {
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    }
    
    // حفظ معلومات الجلسة
    $_SESSION['last_activity'] = time();
    $_SESSION['user_ip'] = getRealIP();
    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
}

// =====================================================
// Headers الأمان
// =====================================================

if (!headers_sent()) {
    // منع تضمين الصفحة في frames
    header('X-Frame-Options: DENY');
    
    // منع تخمين نوع المحتوى
    header('X-Content-Type-Options: nosniff');
    
    // حماية XSS
    header('X-XSS-Protection: 1; mode=block');
    
    // إعدادات Referrer
    header('Referrer-Policy: strict-origin-when-cross-origin');
    
    // Content Security Policy
    if (!DEBUG_MODE) {
        $csp = "default-src 'self'; " .
               "script-src 'self' 'unsafe-inline' https://cdn.tailwindcss.com https://cdnjs.cloudflare.com; " .
               "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; " .
               "img-src 'self' data: https:; " .
               "font-src 'self' https://cdnjs.cloudflare.com; " .
               "connect-src 'self'; " .
               "media-src 'self'; " .
               "object-src 'none'; " .
               "base-uri 'self'; " .
               "form-action 'self';";
        header("Content-Security-Policy: $csp");
    }
    
    // منع caching للصفحات الحساسة
    if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
    }
}

// =====================================================
// دوال المساعدة الأساسية
// =====================================================

/**
 * تسجيل الرسائل والأحداث
 */
function logMessage($message, $level = 'INFO', $type = 'info') {
    if (!defined('LOG_LEVEL')) return;
    
    $levels = ['ERROR' => 1, 'WARNING' => 2, 'INFO' => 3, 'DEBUG' => 4];
    $current_level = $levels[LOG_LEVEL] ?? 3;
    $message_level = $levels[$level] ?? 3;
    
    if ($message_level > $current_level) return;
    
    $log_file = LOG_DIR . (LOG_TYPES[$type] ?? 'general.log');
    $timestamp = date(DATE_FORMAT);
    $ip = getRealIP();
    $memory = formatFileSize(memory_get_usage());
    $pid = getmypid();
    
    $log_entry = "[$timestamp] [$level] [PID:$pid] [IP:$ip] [MEM:$memory] $message" . PHP_EOL;
    
    // تدوير السجل إذا كان كبيراً
    if (file_exists($log_file) && filesize($log_file) > MAX_LOG_FILE_SIZE) {
        rotateLogFile($log_file);
    }
    
    file_put_contents($log_file, $log_entry, FILE_APPEND | LOCK_EX);
}

/**
 * تسجيل الأخطاء
 */
function logError($message, $type = 'error') {
    logMessage($message, 'ERROR', $type);
    
    // إرسال تنبيه للأخطاء الحرجة
    if (ALERTS_ENABLED && strpos($message, 'CRITICAL') !== false) {
        sendAlert('Critical Error', $message);
    }
}

/**
 * تنظيف وتأمين البيانات المدخلة
 */
function sanitizeInput($data, $type = 'string') {
    if (is_array($data)) {
        return array_map(function($item) use ($type) {
            return sanitizeInput($item, $type);
        }, $data);
    }
    
    // إزالة المسافات والتحكم في الأحرف
    $data = trim($data);
    
    switch ($type) {
        case 'phone':
            return preg_replace('/[^0-9+\-() ]/', '', $data);
            
        case 'email':
            return filter_var($data, FILTER_SANITIZE_EMAIL);
            
        case 'number':
            return filter_var($data, FILTER_SANITIZE_NUMBER_INT);
            
        case 'float':
            return filter_var($data, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
            
        case 'url':
            return filter_var($data, FILTER_SANITIZE_URL);
            
        case 'html':
            return htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, DEFAULT_CHARSET);
            
        case 'sql':
            // حماية إضافية من SQL injection
            $dangerous_patterns = [
                '/(\%27)|(\')|(\-\-)|(\%23)|(#)/i',
                '/((\%3D)|(=))[^\n]*((\%27)|(\')|(\-\-)|(\%3B)|(;))/i',
                '/\w*((\%27)|(\'))((\%6F)|o|(\%4F))((\%72)|r|(\%52))/i',
                '/((\%27)|(\'))union/i',
                '/exec(\s|\+)+(s|x)p\w+/i'
            ];
            
            foreach ($dangerous_patterns as $pattern) {
                $data = preg_replace($pattern, '', $data);
            }
            return $data;
            
        default:
            // تنظيف عام
            $data = strip_tags($data);
            $data = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, DEFAULT_CHARSET);
            return sanitizeInput($data, 'sql');
    }
}

/**
 * التحقق من صحة رقم الهاتف
 */
function validatePhoneNumber($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    return strlen($phone) >= 10 && strlen($phone) <= 15 && preg_match('/^[0-9]+$/', $phone);
}

/**
 * التحقق من صحة البريد الإلكتروني
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * تنظيف رقم الهاتف وتنسيقه
 */
function cleanPhoneNumber($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // إضافة كود مصر إذا لم يكن موجوداً
    if (strlen($phone) == 10 && !str_starts_with($phone, '20')) {
        $phone = '20' . $phone;
    } elseif (strlen($phone) == 11 && str_starts_with($phone, '0')) {
        $phone = '2' . $phone;
    }
    
    return $phone;
}

/**
 * توليد token عشوائي آمن
 */
function generateSecureToken($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

/**
 * تشفير البيانات الحساسة
 */
function encryptData($data, $key = null) {
    if ($key === null) {
        $key = ENCRYPTION_KEY;
    }
    
    $cipher = "AES-256-GCM";
    $ivlen = openssl_cipher_iv_length($cipher);
    $iv = random_bytes($ivlen);
    $tag = '';
    
    $encrypted = openssl_encrypt($data, $cipher, $key, OPENSSL_RAW_DATA, $iv, $tag);
    
    return base64_encode($iv . $tag . $encrypted);
}

/**
 * فك تشفير البيانات
 */
function decryptData($encryptedData, $key = null) {
    if ($key === null) {
        $key = ENCRYPTION_KEY;
    }
    
    $data = base64_decode($encryptedData);
    $cipher = "AES-256-GCM";
    $ivlen = openssl_cipher_iv_length($cipher);
    
    $iv = substr($data, 0, $ivlen);
    $tag = substr($data, $ivlen, 16);
    $encrypted = substr($data, $ivlen + 16);
    
    return openssl_decrypt($encrypted, $cipher, $key, OPENSSL_RAW_DATA, $iv, $tag);
}

/**
 * تحويل حجم الملف إلى تنسيق قابل للقراءة
 */
function formatFileSize($size) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $unit = 0;
    
    while ($size >= 1024 && $unit < count($units) - 1) {
        $size /= 1024;
        $unit++;
    }
    
    return round($size, 2) . ' ' . $units[$unit];
}

/**
 * الحصول على عنوان IP الحقيقي
 */
function getRealIP() {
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
 * الحصول على معلومات المتصفح
 */
function getBrowserInfo() {
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    
    $browsers = [
        'Chrome' => '/Chrome\/([\d.]+)/',
        'Firefox' => '/Firefox\/([\d.]+)/',
        'Safari' => '/Safari\/([\d.]+)/',
        'Edge' => '/Edge\/([\d.]+)/',
        'Opera' => '/Opera\/([\d.]+)/',
        'Internet Explorer' => '/MSIE ([\d.]+)/'
    ];
    
    foreach ($browsers as $browser => $pattern) {
        if (preg_match($pattern, $userAgent, $matches)) {
            return [
                'browser' => $browser,
                'version' => $matches[1] ?? 'Unknown',
                'full_agent' => $userAgent
            ];
        }
    }
    
    return [
        'browser' => 'Unknown',
        'version' => 'Unknown',
        'full_agent' => $userAgent
    ];
}

/**
 * تدوير ملف السجل
 */
function rotateLogFile($logFile) {
    if (!file_exists($logFile)) return;
    
    $timestamp = date('Y-m-d_H-i-s');
    $rotatedFile = $logFile . '.' . $timestamp;
    
    rename($logFile, $rotatedFile);
    
    // ضغط الملف المدور
    if (function_exists('gzencode')) {
        $content = file_get_contents($rotatedFile);
        file_put_contents($rotatedFile . '.gz', gzencode($content));
        unlink($rotatedFile);
    }
}

/**
 * إرسال تنبيه
 */
function sendAlert($subject, $message) {
    if (!ALERTS_ENABLED || !MAIL_ENABLED) return;
    
    $to = ALERT_EMAIL;
    $headers = [
        'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_ADDRESS . '>',
        'Reply-To: ' . MAIL_FROM_ADDRESS,
        'X-Mailer: WaSys Alert System',
        'Content-Type: text/html; charset=' . DEFAULT_CHARSET
    ];
    
    $body = "
    <html>
    <body dir='rtl'>
        <h2 style='color: #dc3545;'>تنبيه من نظام WaSys</h2>
        <p><strong>الموضوع:</strong> $subject</p>
        <p><strong>الرسالة:</strong> $message</p>
        <p><strong>التوقيت:</strong> " . date(DISPLAY_DATE_FORMAT) . "</p>
        <p><strong>الخادم:</strong> " . ($_SERVER['SERVER_NAME'] ?? 'Unknown') . "</p>
        <hr>
        <p style='font-size: 12px; color: #666;'>
            هذا تنبيه تلقائي من نظام WaSys. يرجى عدم الرد على هذا البريد.
        </p>
    </body>
    </html>
    ";
    
    mail($to, $subject, $body, implode("\r\n", $headers));
}

/**
 * فحص صحة النظام
 */
function checkSystemHealth() {
    $health = [
        'status' => 'OK',
        'timestamp' => date(DATE_FORMAT),
        'checks' => []
    ];
    
    // فحص قاعدة البيانات
    try {
        global $pdo;
        if ($pdo) {
            $stmt = $pdo->query("SELECT 1");
            $health['checks']['database'] = 'OK';
        } else {
            $health['checks']['database'] = 'FAILED';
            $health['status'] = 'ERROR';
        }
    } catch (Exception $e) {
        $health['checks']['database'] = 'FAILED';
        $health['status'] = 'ERROR';
    }
    
    // فحص المجلدات
    $required_dirs = [
        UPLOAD_DIR, LOG_DIR, BACKUP_DIR, SESSION_DIR, 
        TEMP_DIR, CACHE_DIR,
        UPLOAD_DIR . 'images/', UPLOAD_DIR . 'documents/',
        UPLOAD_DIR . 'audio/', UPLOAD_DIR . 'video/',
        SESSION_DIR . 'whatsapp/', SESSION_DIR . 'user/'
    ];
    
    $dirs_check = true;
    foreach ($required_dirs as $dir) {
        if (!is_dir($dir) || !is_writable($dir)) {
            $dirs_check = false;
            break;
        }
    }
    $health['checks']['directories'] = $dirs_check ? 'OK' : 'FAILED';
    if (!$dirs_check) $health['status'] = 'ERROR';
    
    // فحص مساحة القرص
    $free_space = disk_free_space('.');
    $total_space = disk_total_space('.');
    $usage_percent = (($total_space - $free_space) / $total_space) * 100;
    
    $health['checks']['disk_space'] = [
        'free' => formatFileSize($free_space),
        'total' => formatFileSize($total_space),
        'usage_percent' => round($usage_percent, 1),
        'status' => $usage_percent > ALERT_THRESHOLDS['disk_space'] ? 'WARNING' : 'OK'
    ];
    
    // فحص استخدام الذاكرة
    $memory_usage = memory_get_usage(true);
    $memory_limit = ini_get('memory_limit');
    $limit_bytes = parseMemoryLimit($memory_limit);
    $memory_percent = ($memory_usage / $limit_bytes) * 100;
    
    $health['checks']['memory'] = [
        'current' => formatFileSize($memory_usage),
        'limit' => $memory_limit,
        'usage_percent' => round($memory_percent, 1),
        'status' => $memory_percent > ALERT_THRESHOLDS['memory_usage'] ? 'WARNING' : 'OK'
    ];
    
    // فحص PHP
    $health['checks']['php'] = [
        'version' => phpversion(),
        'extensions' => [
            'pdo' => extension_loaded('pdo') ? 'OK' : 'MISSING',
            'openssl' => extension_loaded('openssl') ? 'OK' : 'MISSING',
            'curl' => extension_loaded('curl') ? 'OK' : 'MISSING',
            'json' => extension_loaded('json') ? 'OK' : 'MISSING',
            'mbstring' => extension_loaded('mbstring') ? 'OK' : 'MISSING'
        ]
    ];
    
    return $health;
}

/**
 * تحليل حد الذاكرة
 */
function parseMemoryLimit($limit) {
    $limit = trim($limit);
    $lastChar = strtolower($limit[strlen($limit) - 1]);
    $number = (int) $limit;
    
    switch ($lastChar) {
        case 'g':
            $number *= 1024;
        case 'm':
            $number *= 1024;
        case 'k':
            $number *= 1024;
    }
    
    return $number;
}

/**
 * تنظيف الملفات المؤقتة
 */
function cleanupTempFiles() {
    $temp_files = glob(TEMP_DIR . '*');
    $cleanup_count = 0;
    
    foreach ($temp_files as $file) {
        if (is_file($file) && (time() - filemtime($file)) > 3600) { // ساعة واحدة
            if (unlink($file)) {
                $cleanup_count++;
            }
        }
    }
    
    return $cleanup_count;
}

/**
 * تنظيف السجلات القديمة
 */
function cleanupOldLogs() {
    $log_files = glob(LOG_DIR . '*.log*');
    $cleanup_count = 0;
    
    foreach ($log_files as $file) {
        if ((time() - filemtime($file)) > (LOG_RETENTION_DAYS * 24 * 3600)) {
            if (unlink($file)) {
                $cleanup_count++;
            }
        }
    }
    
    return $cleanup_count;
}

/**
 * توليد CSRF Token
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = generateSecureToken(32);
    }
    return $_SESSION['csrf_token'];
}

/**
 * التحقق من CSRF Token
 */
function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * التحقق من انتهاء صلاحية الجلسة
 */
function isSessionExpired() {
    if (!isset($_SESSION['last_activity'])) {
        return true;
    }
    
    return (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT;
}

/**
 * إنهاء الجلسة بأمان
 */
function destroySession() {
    $_SESSION = [];
    
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    session_destroy();
}

// =====================================================
// تسجيل بداية النظام
// =====================================================

if (DEBUG_MODE) {
    logMessage("WaSys system initialized for IP: " . getRealIP() . " | Memory: " . formatFileSize(memory_get_usage()), 'DEBUG');
}

// تنظيف دوري (10% احتمال)
if (rand(1, 100) <= 10) {
    register_shutdown_function(function() {
        cleanupTempFiles();
    });
}

// =====================================================
// إعدادات معالج الأخطاء المخصص
// =====================================================

set_error_handler(function($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    
    $error_type = '';
    switch ($severity) {
        case E_ERROR:
        case E_CORE_ERROR:
        case E_COMPILE_ERROR:
        case E_USER_ERROR:
            $error_type = 'ERROR';
            break;
        case E_WARNING:
        case E_CORE_WARNING:
        case E_COMPILE_WARNING:
        case E_USER_WARNING:
            $error_type = 'WARNING';
            break;
        case E_NOTICE:
        case E_USER_NOTICE:
            $error_type = 'NOTICE';
            break;
        default:
            $error_type = 'UNKNOWN';
    }
    
    $log_message = "$error_type: $message in $file on line $line";
    logError($log_message);
    
    if (DEBUG_MODE) {
        echo "<b>$error_type</b>: $message in <b>$file</b> on line <b>$line</b><br>";
    }
    
    return true;
});

set_exception_handler(function($exception) {
    $message = "Uncaught Exception: " . $exception->getMessage() . 
               " in " . $exception->getFile() . 
               " on line " . $exception->getLine();
    
    logError($message);
    
    if (DEBUG_MODE) {
        echo "<h3>Uncaught Exception</h3>";
        echo "<p><strong>Message:</strong> " . $exception->getMessage() . "</p>";
        echo "<p><strong>File:</strong> " . $exception->getFile() . "</p>";
        echo "<p><strong>Line:</strong> " . $exception->getLine() . "</p>";
        echo "<pre>" . $exception->getTraceAsString() . "</pre>";
    } else {
        header('Location: /error.html?code=500');
    }
});

// =====================================================
// تأكيد تحميل الإعدادات
// =====================================================

define('CONFIG_LOADED', true);

if (DEBUG_MODE) {
    logMessage("Configuration loaded successfully", 'DEBUG');
}
?>