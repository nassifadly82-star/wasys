<?php
/**
 * =====================================================
 * WaSys - Helper Functions
 * =====================================================
 * مجموعة شاملة من الدوال المساعدة للنظام
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * =====================================================
 */

if (!defined('WASYS_ACCESS')) {
    die('Direct access not allowed');
}

/**
 * =====================================================
 * Security Functions
 * =====================================================
 */

/**
 * Generate secure random token
 */
function generateSecureToken($length = 32) {
    return bin2hex(random_bytes($length));
}

/**
 * Hash password securely
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
}

/**
 * Verify password
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Encrypt sensitive data
 */
function encryptData($data, $key) {
    $method = 'AES-256-CBC';
    $iv = random_bytes(openssl_cipher_iv_length($method));
    $encrypted = openssl_encrypt($data, $method, $key, 0, $iv);
    return base64_encode($iv . $encrypted);
}

/**
 * Decrypt sensitive data
 */
function decryptData($data, $key) {
    $method = 'AES-256-CBC';
    $data = base64_decode($data);
    $ivLength = openssl_cipher_iv_length($method);
    $iv = substr($data, 0, $ivLength);
    $encrypted = substr($data, $ivLength);
    return openssl_decrypt($encrypted, $method, $key, 0, $iv);
}

/**
 * Sanitize input data
 */
function sanitizeInput($data, $type = 'string') {
    if (is_array($data)) {
        return array_map(function($item) use ($type) {
            return sanitizeInput($item, $type);
        }, $data);
    }
    
    switch ($type) {
        case 'email':
            return filter_var($data, FILTER_SANITIZE_EMAIL);
        case 'url':
            return filter_var($data, FILTER_SANITIZE_URL);
        case 'int':
            return filter_var($data, FILTER_SANITIZE_NUMBER_INT);
        case 'float':
            return filter_var($data, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        case 'html':
            return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
        case 'sql':
            return addslashes($data);
        default:
            return trim(strip_tags($data));
    }
}

/**
 * Get real IP address
 */
function getRealIP() {
    $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 
               'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 
               'REMOTE_ADDR'];
    
    foreach ($ipKeys as $key) {
        if (array_key_exists($key, $_SERVER) === true) {
            $ip = $_SERVER[$key];
            if (strpos($ip, ',') !== false) {
                $ip = explode(',', $ip)[0];
            }
            $ip = trim($ip);
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }
    
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

/**
 * Validate CSRF token
 */
function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * =====================================================
 * Validation Functions
 * =====================================================
 */

/**
 * Validate email address
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate phone number (Saudi format)
 */
function validatePhone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    return preg_match('/^(966|0)?5[0-9]{8}$/', $phone);
}

/**
 * Validate URL
 */
function validateURL($url) {
    return filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/**
 * Validate date format
 */
function validateDate($date, $format = 'Y-m-d') {
    $d = DateTime::createFromFormat($format, $date);
    return $d && $d->format($format) === $date;
}

/**
 * Validate password strength
 */
function validatePasswordStrength($password) {
    $errors = [];
    
    if (strlen($password) < 8) {
        $errors[] = 'كلمة المرور يجب أن تكون 8 أحرف على الأقل';
    }
    
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'كلمة المرور يجب أن تحتوي على حرف كبير واحد على الأقل';
    }
    
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'كلمة المرور يجب أن تحتوي على حرف صغير واحد على الأقل';
    }
    
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'كلمة المرور يجب أن تحتوي على رقم واحد على الأقل';
    }
    
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        $errors[] = 'كلمة المرور يجب أن تحتوي على رمز خاص واحد على الأقل';
    }
    
    return [
        'valid' => empty($errors),
        'errors' => $errors,
        'strength' => calculatePasswordStrength($password)
    ];
}

/**
 * Calculate password strength
 */
function calculatePasswordStrength($password) {
    $score = 0;
    $length = strlen($password);
    
    // Length bonus
    $score += min($length * 4, 25);
    
    // Character variety bonus
    if (preg_match('/[a-z]/', $password)) $score += 5;
    if (preg_match('/[A-Z]/', $password)) $score += 5;
    if (preg_match('/[0-9]/', $password)) $score += 5;
    if (preg_match('/[^A-Za-z0-9]/', $password)) $score += 10;
    
    // Repetition penalty
    $repeated = array_count_values(str_split($password));
    foreach ($repeated as $count) {
        if ($count > 1) {
            $score -= ($count - 1) * 2;
        }
    }
    
    // Sequential characters penalty
    for ($i = 0; $i < $length - 2; $i++) {
        $substr = substr($password, $i, 3);
        if (ctype_alpha($substr)) {
            $a = ord(strtolower($substr[0]));
            $b = ord(strtolower($substr[1]));
            $c = ord(strtolower($substr[2]));
            if ($b == $a + 1 && $c == $b + 1) {
                $score -= 5;
            }
        }
    }
    
    $score = max(0, min(100, $score));
    
    if ($score < 30) return 'ضعيف';
    if ($score < 60) return 'متوسط';
    if ($score < 80) return 'جيد';
    return 'قوي';
}

/**
 * =====================================================
 * Formatting Functions
 * =====================================================
 */

/**
 * Format phone number
 */
function formatPhone($phone) {
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    if (preg_match('/^(966)?([1-9][0-9]{8})$/', $phone, $matches)) {
        $number = $matches[2];
        return '0' . substr($number, 0, 2) . ' ' . substr($number, 2, 3) . ' ' . substr($number, 5, 4);
    }
    
    return $phone;
}

/**
 * Format file size
 */
function formatFileSize($bytes) {
    if ($bytes == 0) return '0 Bytes';
    
    $k = 1024;
    $sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
    $i = floor(log($bytes) / log($k));
    
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

/**
 * Format number with Arabic locale
 */
function formatNumber($number, $decimals = 0) {
    return number_format($number, $decimals, '.', ',');
}

/**
 * Format currency
 */
function formatCurrency($amount, $currency = 'ر.س') {
    return formatNumber($amount, 2) . ' ' . $currency;
}

/**
 * Format date to Arabic
 */
function formatDate($date, $format = 'Y-m-d H:i:s') {
    if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return null;
    }
    
    $timestamp = is_numeric($date) ? $date : strtotime($date);
    
    if ($format === 'relative') {
        return timeAgo($timestamp);
    }
    
    $arabicMonths = [
        1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
        5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
        9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'
    ];
    
    $arabicDays = [
        0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء',
        4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت'
    ];
    
    $formatted = date($format, $timestamp);
    
    // Replace English months and days with Arabic
    foreach ($arabicMonths as $num => $month) {
        $formatted = str_replace(date('F', mktime(0, 0, 0, $num, 1)), $month, $formatted);
        $formatted = str_replace(date('M', mktime(0, 0, 0, $num, 1)), $month, $formatted);
    }
    
    foreach ($arabicDays as $num => $day) {
        $formatted = str_replace(date('l', mktime(0, 0, 0, 1, $num + 1, 2023)), $day, $formatted);
        $formatted = str_replace(date('D', mktime(0, 0, 0, 1, $num + 1, 2023)), substr($day, 0, 3), $formatted);
    }
    
    return $formatted;
}

/**
 * Time ago in Arabic
 */
function timeAgo($timestamp) {
    $time = is_numeric($timestamp) ? $timestamp : strtotime($timestamp);
    $diff = time() - $time;
    
    if ($diff < 60) {
        return 'منذ لحظات';
    } elseif ($diff < 3600) {
        $minutes = floor($diff / 60);
        return "منذ $minutes " . ($minutes == 1 ? 'دقيقة' : 'دقائق');
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return "منذ $hours " . ($hours == 1 ? 'ساعة' : 'ساعات');
    } elseif ($diff < 2592000) {
        $days = floor($diff / 86400);
        return "منذ $days " . ($days == 1 ? 'يوم' : 'أيام');
    } elseif ($diff < 31536000) {
        $months = floor($diff / 2592000);
        return "منذ $months " . ($months == 1 ? 'شهر' : 'شهور');
    } else {
        $years = floor($diff / 31536000);
        return "منذ $years " . ($years == 1 ? 'سنة' : 'سنوات');
    }
}

/**
 * =====================================================
 * Database Functions
 * =====================================================
 */

/**
 * Execute database query safely
 */
function dbQuery($query, $params = []) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt;
    } catch (PDOException $e) {
        logError('Database query error: ' . $e->getMessage());
        throw new Exception('Database error occurred');
    }
}

/**
 * Get single record
 */
function dbGetOne($query, $params = []) {
    $stmt = dbQuery($query, $params);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Get multiple records
 */
function dbGetAll($query, $params = []) {
    $stmt = dbQuery($query, $params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Insert record and return ID
 */
function dbInsert($table, $data) {
    global $pdo;
    
    $columns = array_keys($data);
    $placeholders = ':' . implode(', :', $columns);
    
    $query = "INSERT INTO $table (" . implode(', ', $columns) . ") VALUES ($placeholders)";
    
    $stmt = dbQuery($query, $data);
    return $pdo->lastInsertId();
}

/**
 * Update record
 */
function dbUpdate($table, $data, $where, $whereParams = []) {
    $setParts = [];
    foreach (array_keys($data) as $column) {
        $setParts[] = "$column = :$column";
    }
    
    $query = "UPDATE $table SET " . implode(', ', $setParts) . " WHERE $where";
    
    return dbQuery($query, array_merge($data, $whereParams));
}

/**
 * Delete record
 */
function dbDelete($table, $where, $params = []) {
    $query = "DELETE FROM $table WHERE $where";
    return dbQuery($query, $params);
}

/**
 * =====================================================
 * Logging Functions
 * =====================================================
 */

/**
 * Log message to file
 */
function logMessage($message, $level = 'INFO', $type = 'general') {
    $logFile = LOG_DIR . $type . '.log';
    $timestamp = date('Y-m-d H:i:s');
    $ip = getRealIP();
    $user = $_SESSION['username'] ?? 'anonymous';
    
    $logEntry = "[$timestamp] [$level] [$ip] [$user] $message" . PHP_EOL;
    
    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
    
    // Also log to database if table exists
    try {
        global $pdo;
        $stmt = $pdo->prepare("
            INSERT INTO activity_log (action, description, ip_address, user_agent, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $type,
            $message,
            $ip,
            $_SERVER['HTTP_USER_AGENT'] ?? ''
        ]);
    } catch (Exception $e) {
        // Ignore database logging errors
    }
}

/**
 * Log error
 */
function logError($message, $context = []) {
    $contextStr = !empty($context) ? ' | Context: ' . json_encode($context) : '';
    logMessage($message . $contextStr, 'ERROR', 'error');
}

/**
 * Log activity
 */
function logActivity($action, $description, $entityId = null) {
    $message = $description;
    if ($entityId) {
        $message .= " | Entity ID: $entityId";
    }
    logMessage($message, 'INFO', 'activity');
}

/**
 * Log security event
 */
function logSecurity($event, $description) {
    logMessage("$event: $description", 'SECURITY', 'security');
}

/**
 * =====================================================
 * File Functions
 * =====================================================
 */

/**
 * Create secure directory
 */
function createSecureDirectory($path) {
    if (!is_dir($path)) {
        mkdir($path, 0755, true);
        
        // Create .htaccess for protection
        $htaccess = $path . '/.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Order deny,allow\nDeny from all\n");
        }
        
        // Create index.php for protection
        $index = $path . '/index.php';
        if (!file_exists($index)) {
            file_put_contents($index, '<?php /* Access Denied */ ?>');
        }
    }
}

/**
 * Get file MIME type
 */
function getFileMimeType($filePath) {
    if (function_exists('finfo_file')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $filePath);
        finfo_close($finfo);
        return $mimeType;
    } elseif (function_exists('mime_content_type')) {
        return mime_content_type($filePath);
    } else {
        return 'application/octet-stream';
    }
}

/**
 * Generate unique filename
 */
function generateUniqueFilename($originalName, $directory = '') {
    $pathInfo = pathinfo($originalName);
    $basename = sanitizeInput($pathInfo['filename']);
    $extension = isset($pathInfo['extension']) ? '.' . $pathInfo['extension'] : '';
    
    $counter = 0;
    do {
        $suffix = $counter > 0 ? "_$counter" : '';
        $filename = $basename . $suffix . $extension;
        $fullPath = $directory ? rtrim($directory, '/') . '/' . $filename : $filename;
        $counter++;
    } while (file_exists($fullPath) && $counter < 1000);
    
    return $filename;
}

/**
 * Clean filename for security
 */
function sanitizeFilename($filename) {
    // Remove path separators
    $filename = basename($filename);
    
    // Remove dangerous characters
    $filename = preg_replace('/[^a-zA-Z0-9\.\-_\u0600-\u06FF]/', '_', $filename);
    
    // Remove multiple dots
    $filename = preg_replace('/\.+/', '.', $filename);
    
    // Remove leading/trailing dots and underscores
    $filename = trim($filename, '._');
    
    // Ensure filename is not empty
    if (empty($filename)) {
        $filename = 'file_' . time();
    }
    
    return $filename;
}

/**
 * =====================================================
 * Cache Functions
 * =====================================================
 */

/**
 * Set cache
 */
function setCache($key, $data, $ttl = 3600) {
    $cacheFile = CACHE_DIR . md5($key) . '.cache';
    $cacheData = [
        'data' => $data,
        'expires' => time() + $ttl,
        'created' => time()
    ];
    
    return file_put_contents($cacheFile, serialize($cacheData), LOCK_EX) !== false;
}

/**
 * Get cache
 */
function getCache($key) {
    $cacheFile = CACHE_DIR . md5($key) . '.cache';
    
    if (!file_exists($cacheFile)) {
        return null;
    }
    
    $cacheData = unserialize(file_get_contents($cacheFile));
    
    if (!$cacheData || $cacheData['expires'] < time()) {
        unlink($cacheFile);
        return null;
    }
    
    return $cacheData['data'];
}

/**
 * Delete cache
 */
function deleteCache($key) {
    $cacheFile = CACHE_DIR . md5($key) . '.cache';
    
    if (file_exists($cacheFile)) {
        return unlink($cacheFile);
    }
    
    return true;
}

/**
 * Clear all cache
 */
function clearCache() {
    $cacheFiles = glob(CACHE_DIR . '*.cache');
    $cleared = 0;
    
    foreach ($cacheFiles as $file) {
        if (unlink($file)) {
            $cleared++;
        }
    }
    
    return $cleared;
}

/**
 * =====================================================
 * Utility Functions
 * =====================================================
 */

/**
 * Generate UUID v4
 */
function generateUUID() {
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

/**
 * Check if request is AJAX
 */
function isAjaxRequest() {
    return !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/**
 * Get current URL
 */
function getCurrentURL() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    return $protocol . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}

/**
 * Redirect with message
 */
function redirectWithMessage($url, $message, $type = 'success') {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
    header("Location: $url");
    exit;
}

/**
 * Get and clear flash message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = [
            'message' => $_SESSION['flash_message'],
            'type' => $_SESSION['flash_type'] ?? 'info'
        ];
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return $message;
    }
    return null;
}

/**
 * Generate breadcrumb
 */
function generateBreadcrumb($items) {
    $breadcrumb = '<nav aria-label="breadcrumb"><ol class="breadcrumb">';
    
    $totalItems = count($items);
    foreach ($items as $index => $item) {
        $isLast = ($index === $totalItems - 1);
        
        if ($isLast) {
            $breadcrumb .= '<li class="breadcrumb-item active" aria-current="page">' . 
                          htmlspecialchars($item['title']) . '</li>';
        } else {
            $breadcrumb .= '<li class="breadcrumb-item">';
            if (isset($item['url'])) {
                $breadcrumb .= '<a href="' . htmlspecialchars($item['url']) . '">' . 
                              htmlspecialchars($item['title']) . '</a>';
            } else {
                $breadcrumb .= htmlspecialchars($item['title']);
            }
            $breadcrumb .= '</li>';
        }
    }
    
    $breadcrumb .= '</ol></nav>';
    return $breadcrumb;
}

/**
 * =====================================================
 * API Response Functions
 * =====================================================
 */

/**
 * Send JSON response
 */
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * Send success response
 */
function successResponse($data = null, $message = 'Success') {
    jsonResponse([
        'success' => true,
        'message' => $message,
        'data' => $data,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

/**
 * Send error response
 */
function errorResponse($message, $statusCode = 400, $details = null) {
    jsonResponse([
        'success' => false,
        'error' => $message,
        'details' => $details,
        'timestamp' => date('Y-m-d H:i:s')
    ], $statusCode);
}

/**
 * =====================================================
 * System Health Functions
 * =====================================================
 */

/**
 * Get system health status
 */
function getSystemHealth() {
    $health = [
        'status' => 'healthy',
        'checks' => [],
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    // Database check
    try {
        global $pdo;
        $stmt = $pdo->query("SELECT 1");
        $health['checks']['database'] = [
            'status' => 'ok',
            'message' => 'Database connection successful'
        ];
    } catch (Exception $e) {
        $health['checks']['database'] = [
            'status' => 'error',
            'message' => 'Database connection failed'
        ];
        $health['status'] = 'degraded';
    }
    
    // Disk space check
    $freeBytes = disk_free_space(BASE_DIR);
    $totalBytes = disk_total_space(BASE_DIR);
    $usedPercent = 100 - (($freeBytes / $totalBytes) * 100);
    
    $health['checks']['disk_space'] = [
        'status' => $usedPercent > 90 ? 'warning' : 'ok',
        'used_percent' => round($usedPercent, 2),
        'free_space' => formatFileSize($freeBytes),
        'total_space' => formatFileSize($totalBytes)
    ];
    
    if ($usedPercent > 95) {
        $health['status'] = 'critical';
    } elseif ($usedPercent > 90) {
        $health['status'] = 'degraded';
    }
    
    // Memory usage check
    $memoryUsage = memory_get_usage(true);
    $memoryLimit = ini_get('memory_limit');
    $memoryLimitBytes = convertToBytes($memoryLimit);
    $memoryPercent = ($memoryUsage / $memoryLimitBytes) * 100;
    
    $health['checks']['memory'] = [
        'status' => $memoryPercent > 80 ? 'warning' : 'ok',
        'used_percent' => round($memoryPercent, 2),
        'used_memory' => formatFileSize($memoryUsage),
        'memory_limit' => $memoryLimit
    ];
    
    // Log files check
    $logSize = 0;
    $logFiles = glob(LOG_DIR . '*.log');
    foreach ($logFiles as $file) {
        $logSize += filesize($file);
    }
    
    $health['checks']['logs'] = [
        'status' => $logSize > 100 * 1024 * 1024 ? 'warning' : 'ok', // 100MB
        'total_size' => formatFileSize($logSize),
        'file_count' => count($logFiles)
    ];
    
    return $health;
}

/**
 * Convert memory limit to bytes
 */
function convertToBytes($value) {
    $value = trim($value);
    $last = strtolower($value[strlen($value)-1]);
    $value = (int) $value;
    
    switch($last) {
        case 'g':
            $value *= 1024;
        case 'm':
            $value *= 1024;
        case 'k':
            $value *= 1024;
    }
    
    return $value;
}

/**
 * =====================================================
 * Configuration Functions
 * =====================================================
 */

/**
 * Get configuration value
 */
function getConfig($key, $default = null) {
    global $pdo;
    
    static $configCache = [];
    
    if (isset($configCache[$key])) {
        return $configCache[$key];
    }
    
    try {
        $stmt = $pdo->prepare("SELECT setting_value, setting_type FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            $value = $result['setting_value'];
            
            // Convert based on type
            switch ($result['setting_type']) {
                case 'boolean':
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    break;
                case 'number':
                    $value = is_numeric($value) ? (float)$value : 0;
                    break;
                case 'json':
                    $value = json_decode($value, true) ?: [];
                    break;
                case 'encrypted':
                    $value = decryptData($value, ENCRYPTION_KEY);
                    break;
            }
            
            $configCache[$key] = $value;
            return $value;
        }
    } catch (Exception $e) {
        logError('Error getting config: ' . $e->getMessage());
    }
    
    return $default;
}

/**
 * Set configuration value
 */
function setConfig($key, $value, $type = 'text') {
    global $pdo;
    
    try {
        // Prepare value based on type
        $storedValue = $value;
        switch ($type) {
            case 'boolean':
                $storedValue = $value ? '1' : '0';
                break;
            case 'json':
                $storedValue = json_encode($value);
                break;
            case 'encrypted':
                $storedValue = encryptData($value, ENCRYPTION_KEY);
                break;
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value, setting_type, updated_at) 
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE 
            setting_value = VALUES(setting_value), 
            setting_type = VALUES(setting_type),
            updated_at = NOW()
        ");
        
        return $stmt->execute([$key, $storedValue, $type]);
        
    } catch (Exception $e) {
        logError('Error setting config: ' . $e->getMessage());
        return false;
    }
}

/**
 * =====================================================
 * Template Functions
 * =====================================================
 */

/**
 * Include template with variables
 */
function includeTemplate($template, $variables = []) {
    extract($variables);
    $templatePath = BASE_DIR . "/templates/$template.php";
    
    if (file_exists($templatePath)) {
        include $templatePath;
    } else {
        logError("Template not found: $template");
        echo "<!-- Template not found: $template -->";
    }
}

/**
 * Render template and return content
 */
function renderTemplate($template, $variables = []) {
    ob_start();
    includeTemplate($template, $variables);
    return ob_get_clean();
}

/**
 * =====================================================
 * WhatsApp Helper Functions
 * =====================================================
 */

/**
 * Format phone for WhatsApp
 */
function formatWhatsAppPhone($phone) {
    // Remove all non-digit characters
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Saudi number formatting
    if (substr($phone, 0, 3) === '966') {
        return $phone;
    } elseif (substr($phone, 0, 2) === '05') {
        return '966' . substr($phone, 1);
    } elseif (substr($phone, 0, 1) === '5' && strlen($phone) === 9) {
        return '966' . $phone;
    }
    
    return $phone;
}

/**
 * Check if phone is valid for WhatsApp
 */
function isValidWhatsAppPhone($phone) {
    $formatted = formatWhatsAppPhone($phone);
    return preg_match('/^966[5][0-9]{8}$/', $formatted);
}

/**
 * Generate message preview
 */
function generateMessagePreview($message, $length = 100) {
    $message = strip_tags($message);
    $message = preg_replace('/\s+/', ' ', $message);
    
    if (mb_strlen($message, 'UTF-8') <= $length) {
        return $message;
    }
    
    return mb_substr($message, 0, $length, 'UTF-8') . '...';
}

/**
 * =====================================================
 * Performance Functions
 * =====================================================
 */

/**
 * Start performance timer
 */
function startTimer($name) {
    global $timers;
    $timers[$name] = microtime(true);
}

/**
 * End performance timer
 */
function endTimer($name) {
    global $timers;
    if (isset($timers[$name])) {
        $elapsed = microtime(true) - $timers[$name];
        logMessage("Timer '$name': " . round($elapsed * 1000, 2) . "ms", 'DEBUG', 'performance');
        return $elapsed;
    }
    return null;
}

/**
 * Measure execution time
 */
function measureTime($callback, $name = null) {
    $start = microtime(true);
    $result = call_user_func($callback);
    $elapsed = microtime(true) - $start;
    
    if ($name) {
        logMessage("Execution time for '$name': " . round($elapsed * 1000, 2) . "ms", 'DEBUG', 'performance');
    }
    
    return [
        'result' => $result,
        'time' => $elapsed
    ];
}

// Initialize global variables
$timers = [];

?>