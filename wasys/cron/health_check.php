<?php
/**
 * =====================================================
 * WaSys - System Health Check
 * =====================================================
 * فحص صحة النظام وإرسال التنبيهات عند الحاجة
 * يعمل كل 5 دقائق للتحقق من حالة جميع مكونات النظام
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * @license MIT
 * =====================================================
 */

// منع الوصول المباشر من المتصفح
if (php_sapi_name() !== 'cli' && !defined('CRON_EXECUTION')) {
    die('This script can only be run from command line or cron job');
}

// تعيين المسار الأساسي
define('BASE_PATH', dirname(__DIR__));
define('WASYS_ACCESS', true);

// تضمين الملفات المطلوبة
require_once BASE_PATH . '/config/config.php';
require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/includes/WhatsAppManager.php';

/**
 * فئة فحص صحة النظام
 */
class SystemHealthChecker {
    private $db;
    private $whatsapp;
    private $startTime;
    private $healthReport = [];
    private $criticalIssues = [];
    private $warnings = [];
    
    public function __construct() {
        global $pdo, $whatsappManager;
        $this->db = $pdo;
        $this->whatsapp = $whatsappManager;
        $this->startTime = time();
        
        $this->logMessage('System Health Check started');
    }
    
    /**
     * تشغيل فحص صحة النظام
     */
    public function run() {
        try {
            $this->logMessage('Running comprehensive health check...');
            
            // فحص قاعدة البيانات
            $this->checkDatabase();
            
            // فحص اتصال الواتساب
            $this->checkWhatsAppConnection();
            
            // فحص مساحة القرص
            $this->checkDiskSpace();
            
            // فحص استخدام الذاكرة
            $this->checkMemoryUsage();
            
            // فحص ملفات النظام
            $this->checkSystemFiles();
            
            // فحص الصلاحيات
            $this->checkPermissions();
            
            // فحص الخدمات الخارجية
            $this->checkExternalServices();
            
            // فحص الأداء
            $this->checkPerformance();
            
            // فحص الأمان
            $this->checkSecurity();
            
            // إنشاء التقرير النهائي
            $this->generateReport();
            
            // إرسال التنبيهات إذا لزم الأمر
            $this->sendAlertsIfNeeded();
            
            // حفظ التقرير
            $this->saveHealthReport();
            
            $this->logMessage('Health check completed successfully');
            return true;
            
        } catch (Exception $e) {
            $this->logError('Health check failed: ' . $e->getMessage());
            $this->criticalIssues[] = 'Health check system failure: ' . $e->getMessage();
            return false;
        }
    }
    
    /**
     * فحص قاعدة البيانات
     */
    private function checkDatabase() {
        $this->logMessage('Checking database health...');
        
        $dbHealth = [
            'status' => 'healthy',
            'connection' => false,
            'response_time' => 0,
            'size' => 0,
            'tables_count' => 0,
            'issues' => []
        ];
        
        try {
            $startTime = microtime(true);
            
            if ($this->db) {
                // فحص الاتصال
                $stmt = $this->db->query("SELECT 1");
                $dbHealth['connection'] = true;
                
                // قياس وقت الاستجابة
                $dbHealth['response_time'] = round((microtime(true) - $startTime) * 1000, 2);
                
                // حساب حجم قاعدة البيانات
                $sizeQuery = $this->db->query("
                    SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb 
                    FROM information_schema.tables 
                    WHERE table_schema = '" . DB_NAME . "'
                ");
                $dbHealth['size'] = $sizeQuery->fetch(PDO::FETCH_ASSOC)['size_mb'];
                
                // عدد الجداول
                $tablesQuery = $this->db->query("
                    SELECT COUNT(*) as count 
                    FROM information_schema.tables 
                    WHERE table_schema = '" . DB_NAME . "'
                ");
                $dbHealth['tables_count'] = $tablesQuery->fetch(PDO::FETCH_ASSOC)['count'];
                
                // فحص الجداول المطلوبة
                $requiredTables = [
                    'whatsapp_sessions', 'contacts', 'sent_messages', 
                    'scheduled_messages', 'campaigns', 'daily_stats'
                ];
                
                foreach ($requiredTables as $table) {
                    $checkTable = $this->db->query("SHOW TABLES LIKE '$table'")->fetch();
                    if (!$checkTable) {
                        $dbHealth['issues'][] = "Missing required table: $table";
                        $dbHealth['status'] = 'degraded';
                    }
                }
                
                // فحص وقت الاستجابة
                if ($dbHealth['response_time'] > 1000) {
                    $dbHealth['issues'][] = "Slow database response: {$dbHealth['response_time']}ms";
                    $dbHealth['status'] = 'degraded';
                } elseif ($dbHealth['response_time'] > 500) {
                    $this->warnings[] = "Database response time is elevated: {$dbHealth['response_time']}ms";
                }
                
            } else {
                throw new Exception('Database connection is null');
            }
            
        } catch (Exception $e) {
            $dbHealth['status'] = 'critical';
            $dbHealth['issues'][] = 'Database connection failed: ' . $e->getMessage();
            $this->criticalIssues[] = 'Database is not accessible';
        }
        
        $this->healthReport['database'] = $dbHealth;
        $this->logMessage("Database check completed: {$dbHealth['status']}");
    }
    
    /**
     * فحص اتصال الواتساب
     */
    private function checkWhatsAppConnection() {
        $this->logMessage('Checking WhatsApp connection...');
        
        $waHealth = [
            'status' => 'unknown',
            'connected' => false,
            'last_activity' => null,
            'session_health' => false,
            'issues' => []
        ];
        
        try {
            if ($this->whatsapp) {
                $connectionStatus = $this->whatsapp->getConnectionStatus();
                
                $waHealth['connected'] = $connectionStatus['is_connected'];
                $waHealth['last_activity'] = $connectionStatus['last_seen'];
                
                if ($waHealth['connected']) {
                    $waHealth['status'] = 'healthy';
                    
                    // فحص النشاط الأخير
                    if ($waHealth['last_activity']) {
                        $lastActivityTime = strtotime($waHealth['last_activity']);
                        $timeSinceActivity = time() - $lastActivityTime;
                        
                        if ($timeSinceActivity > 3600) { // ساعة واحدة
                            $waHealth['issues'][] = 'No activity for over 1 hour';
                            $waHealth['status'] = 'degraded';
                        }
                    }
                    
                    // فحص صحة الجلسة
                    $sessionPath = WHATSAPP_SESSION_PATH . 'status.json';
                    if (file_exists($sessionPath)) {
                        $waHealth['session_health'] = true;
                    } else {
                        $waHealth['issues'][] = 'Session status file missing';
                        $waHealth['status'] = 'degraded';
                    }
                    
                } else {
                    $waHealth['status'] = 'disconnected';
                    $waHealth['issues'][] = 'WhatsApp is not connected';
                    $this->warnings[] = 'WhatsApp connection is down';
                }
            } else {
                throw new Exception('WhatsApp Manager not available');
            }
            
        } catch (Exception $e) {
            $waHealth['status'] = 'critical';
            $waHealth['issues'][] = 'WhatsApp check failed: ' . $e->getMessage();
            $this->criticalIssues[] = 'WhatsApp system is not functioning';
        }
        
        $this->healthReport['whatsapp'] = $waHealth;
        $this->logMessage("WhatsApp check completed: {$waHealth['status']}");
    }
    
    /**
     * فحص مساحة القرص
     */
    private function checkDiskSpace() {
        $this->logMessage('Checking disk space...');
        
        $diskHealth = [
            'status' => 'healthy',
            'free_space_gb' => 0,
            'total_space_gb' => 0,
            'usage_percentage' => 0,
            'issues' => []
        ];
        
        try {
            $freeBytes = disk_free_space('.');
            $totalBytes = disk_total_space('.');
            
            $diskHealth['free_space_gb'] = round($freeBytes / (1024**3), 2);
            $diskHealth['total_space_gb'] = round($totalBytes / (1024**3), 2);
            $diskHealth['usage_percentage'] = round((($totalBytes - $freeBytes) / $totalBytes) * 100, 1);
            
            // فحص حدود المساحة
            if ($diskHealth['usage_percentage'] > 95) {
                $diskHealth['status'] = 'critical';
                $diskHealth['issues'][] = 'Disk space critically low';
                $this->criticalIssues[] = "Disk usage at {$diskHealth['usage_percentage']}%";
            } elseif ($diskHealth['usage_percentage'] > 85) {
                $diskHealth['status'] = 'warning';
                $diskHealth['issues'][] = 'Disk space running low';
                $this->warnings[] = "Disk usage at {$diskHealth['usage_percentage']}%";
            }
            
            // فحص مساحة محددة للمجلدات المهمة
            $this->checkDirectorySpace($diskHealth);
            
        } catch (Exception $e) {
            $diskHealth['status'] = 'error';
            $diskHealth['issues'][] = 'Could not check disk space: ' . $e->getMessage();
        }
        
        $this->healthReport['disk'] = $diskHealth;
        $this->logMessage("Disk check completed: {$diskHealth['status']}");
    }
    
    /**
     * فحص مساحة المجلدات
     */
    private function checkDirectorySpace($diskHealth) {
        $directories = [
            'logs' => LOG_DIR,
            'uploads' => UPLOAD_DIR,
            'sessions' => SESSION_DIR,
            'temp' => TEMP_DIR
        ];
        
        foreach ($directories as $name => $path) {
            if (is_dir($path)) {
                $size = $this->getDirectorySize($path);
                $sizeMB = round($size / (1024**2), 2);
                
                $diskHealth['directories'][$name] = [
                    'size_mb' => $sizeMB,
                    'path' => $path
                ];
                
                // تحذيرات للمجلدات الكبيرة
                if ($sizeMB > 1000) { // أكثر من 1GB
                    $this->warnings[] = "Directory '$name' is large: {$sizeMB}MB";
                }
            }
        }
    }
    
    /**
     * حساب حجم المجلد
     */
    private function getDirectorySize($directory) {
        $size = 0;
        if (is_dir($directory)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
                if ($file->isFile()) {
                    $size += $file->getSize();
                }
            }
        }
        return $size;
    }
    
    /**
     * فحص استخدام الذاكرة
     */
    private function checkMemoryUsage() {
        $this->logMessage('Checking memory usage...');
        
        $memoryHealth = [
            'status' => 'healthy',
            'current_usage_mb' => 0,
            'peak_usage_mb' => 0,
            'limit_mb' => 0,
            'usage_percentage' => 0,
            'issues' => []
        ];
        
        try {
            $currentUsage = memory_get_usage(true);
            $peakUsage = memory_get_peak_usage(true);
            $memoryLimit = $this->parseMemoryLimit(ini_get('memory_limit'));
            
            $memoryHealth['current_usage_mb'] = round($currentUsage / (1024**2), 2);
            $memoryHealth['peak_usage_mb'] = round($peakUsage / (1024**2), 2);
            $memoryHealth['limit_mb'] = round($memoryLimit / (1024**2), 2);
            
            if ($memoryLimit > 0) {
                $memoryHealth['usage_percentage'] = round(($peakUsage / $memoryLimit) * 100, 1);
                
                if ($memoryHealth['usage_percentage'] > 90) {
                    $memoryHealth['status'] = 'critical';
                    $memoryHealth['issues'][] = 'Memory usage critically high';
                    $this->criticalIssues[] = "Memory usage at {$memoryHealth['usage_percentage']}%";
                } elseif ($memoryHealth['usage_percentage'] > 75) {
                    $memoryHealth['status'] = 'warning';
                    $memoryHealth['issues'][] = 'Memory usage high';
                    $this->warnings[] = "Memory usage at {$memoryHealth['usage_percentage']}%";
                }
            }
            
        } catch (Exception $e) {
            $memoryHealth['status'] = 'error';
            $memoryHealth['issues'][] = 'Could not check memory usage: ' . $e->getMessage();
        }
        
        $this->healthReport['memory'] = $memoryHealth;
        $this->logMessage("Memory check completed: {$memoryHealth['status']}");
    }
    
    /**
     * تحليل حد الذاكرة
     */
    private function parseMemoryLimit($limit) {
        $limit = trim($limit);
        $lastChar = strtolower($limit[strlen($limit) - 1]);
        $number = (int) $limit;
        
        switch ($lastChar) {
            case 'g': $number *= 1024;
            case 'm': $number *= 1024;
            case 'k': $number *= 1024;
        }
        
        return $number;
    }
    
    /**
     * فحص ملفات النظام المهمة
     */
    private function checkSystemFiles() {
        $this->logMessage('Checking system files...');
        
        $filesHealth = [
            'status' => 'healthy',
            'missing_files' => [],
            'issues' => []
        ];
        
        $requiredFiles = [
            'config/config.php',
            'config/database.php',
            'includes/WhatsAppManager.php',
            'api/whatsapp.php',
            'api/send_message.php',
            'index.php'
        ];
        
        foreach ($requiredFiles as $file) {
            $fullPath = BASE_PATH . '/' . $file;
            if (!file_exists($fullPath)) {
                $filesHealth['missing_files'][] = $file;
                $filesHealth['status'] = 'degraded';
            }
        }
        
        if (!empty($filesHealth['missing_files'])) {
            $filesHealth['issues'][] = 'Missing critical files: ' . implode(', ', $filesHealth['missing_files']);
            $this->criticalIssues[] = 'Critical system files are missing';
        }
        
        $this->healthReport['files'] = $filesHealth;
        $this->logMessage("Files check completed: {$filesHealth['status']}");
    }
    
    /**
     * فحص صلاحيات المجلدات
     */
    private function checkPermissions() {
        $this->logMessage('Checking file permissions...');
        
        $permissionsHealth = [
            'status' => 'healthy',
            'permission_issues' => [],
            'issues' => []
        ];
        
        $writableDirectories = [
            LOG_DIR,
            UPLOAD_DIR,
            SESSION_DIR,
            TEMP_DIR,
            CACHE_DIR
        ];
        
        foreach ($writableDirectories as $dir) {
            if (!is_writable($dir)) {
                $permissionsHealth['permission_issues'][] = $dir;
                $permissionsHealth['status'] = 'degraded';
            }
        }
        
        if (!empty($permissionsHealth['permission_issues'])) {
            $permissionsHealth['issues'][] = 'Non-writable directories found';
            $this->warnings[] = 'Some directories are not writable';
        }
        
        $this->healthReport['permissions'] = $permissionsHealth;
        $this->logMessage("Permissions check completed: {$permissionsHealth['status']}");
    }
    
    /**
     * فحص الخدمات الخارجية
     */
    private function checkExternalServices() {
        $this->logMessage('Checking external services...');
        
        $servicesHealth = [
            'status' => 'healthy',
            'services' => [],
            'issues' => []
        ];
        
        // فحص Node.js (لعميل الواتساب)
        $nodeCheck = $this->checkNodeJS();
        $servicesHealth['services']['nodejs'] = $nodeCheck;
        
        if (!$nodeCheck['available']) {
            $servicesHealth['status'] = 'degraded';
            $servicesHealth['issues'][] = 'Node.js not available';
            $this->warnings[] = 'Node.js is required for WhatsApp client';
        }
        
        $this->healthReport['external_services'] = $servicesHealth;
        $this->logMessage("External services check completed: {$servicesHealth['status']}");
    }
    
    /**
     * فحص Node.js
     */
    private function checkNodeJS() {
        try {
            $output = shell_exec('node --version 2>&1');
            return [
                'available' => !empty($output),
                'version' => trim($output),
                'status' => !empty($output) ? 'available' : 'missing'
            ];
        } catch (Exception $e) {
            return [
                'available' => false,
                'version' => null,
                'status' => 'error',
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * فحص الأداء
     */
    private function checkPerformance() {
        $this->logMessage('Checking system performance...');
        
        $performanceHealth = [
            'status' => 'healthy',
            'load_average' => null,
            'response_times' => [],
            'issues' => []
        ];
        
        try {
            // فحص متوسط الحمولة (في Linux)
            if (function_exists('sys_getloadavg')) {
                $loadAverage = sys_getloadavg();
                $performanceHealth['load_average'] = $loadAverage[0];
                
                if ($loadAverage[0] > 2.0) {
                    $performanceHealth['status'] = 'warning';
                    $performanceHealth['issues'][] = 'High system load';
                    $this->warnings[] = "System load is high: {$loadAverage[0]}";
                }
            }
            
            // فحص وقت استجابة قاعدة البيانات
            if (isset($this->healthReport['database']['response_time'])) {
                $dbResponseTime = $this->healthReport['database']['response_time'];
                $performanceHealth['response_times']['database'] = $dbResponseTime;
                
                if ($dbResponseTime > 1000) {
                    $performanceHealth['status'] = 'degraded';
                    $performanceHealth['issues'][] = 'Slow database response';
                }
            }
            
        } catch (Exception $e) {
            $performanceHealth['issues'][] = 'Performance check error: ' . $e->getMessage();
        }
        
        $this->healthReport['performance'] = $performanceHealth;
        $this->logMessage("Performance check completed: {$performanceHealth['status']}");
    }
    
    /**
     * فحص الأمان
     */
    private function checkSecurity() {
        $this->logMessage('Checking security status...');
        
        $securityHealth = [
            'status' => 'healthy',
            'recent_threats' => 0,
            'failed_logins' => 0,
            'blocked_ips' => 0,
            'issues' => []
        ];
        
        try {
            if ($this->db) {
                // فحص التهديدات الأخيرة
                $threatQuery = $this->db->query("
                    SELECT COUNT(*) as count 
                    FROM activity_log 
                    WHERE action LIKE '%threat%' 
                    AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                ");
                $securityHealth['recent_threats'] = $threatQuery->fetch(PDO::FETCH_ASSOC)['count'];
                
                // فحص محاولات تسجيل الدخول الفاشلة
                $failedQuery = $this->db->query("
                    SELECT COUNT(*) as count 
                    FROM activity_log 
                    WHERE action = 'failed_login' 
                    AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                ");
                $securityHealth['failed_logins'] = $failedQuery->fetch(PDO::FETCH_ASSOC)['count'];
                
                // تحذيرات أمنية
                if ($securityHealth['recent_threats'] > 10) {
                    $securityHealth['status'] = 'warning';
                    $securityHealth['issues'][] = 'High number of security threats detected';
                    $this->warnings[] = "Security threats detected: {$securityHealth['recent_threats']}";
                }
                
                if ($securityHealth['failed_logins'] > 50) {
                    $securityHealth['status'] = 'warning';
                    $securityHealth['issues'][] = 'High number of failed login attempts';
                    $this->warnings[] = "Failed login attempts: {$securityHealth['failed_logins']}";
                }
            }
            
        } catch (Exception $e) {
            $securityHealth['issues'][] = 'Security check error: ' . $e->getMessage();
        }
        
        $this->healthReport['security'] = $securityHealth;
        $this->logMessage("Security check completed: {$securityHealth['status']}");
    }
    
    /**
     * إنشاء التقرير النهائي
     */
    private function generateReport() {
        $overallStatus = 'healthy';
        
        // تحديد الحالة العامة
        foreach ($this->healthReport as $component => $health) {
            if (isset($health['status'])) {
                if ($health['status'] === 'critical') {
                    $overallStatus = 'critical';
                    break;
                } elseif ($health['status'] === 'degraded' || $health['status'] === 'warning') {
                    $overallStatus = 'degraded';
                }
            }
        }
        
        $this->healthReport['summary'] = [
            'overall_status' => $overallStatus,
            'critical_issues_count' => count($this->criticalIssues),
            'warnings_count' => count($this->warnings),
            'check_timestamp' => date('Y-m-d H:i:s'),
            'execution_time' => time() - $this->startTime,
            'critical_issues' => $this->criticalIssues,
            'warnings' => $this->warnings
        ];
        
        $this->logMessage("Overall system status: $overallStatus");
    }
    
    /**
     * إرسال التنبيهات عند الحاجة
     */
    private function sendAlertsIfNeeded() {
        if (!empty($this->criticalIssues) || count($this->warnings) > 5) {
            $this->logMessage('Sending health alerts...');
            
            if (ALERTS_ENABLED && function_exists('sendAlert')) {
                $subject = 'WaSys System Health Alert';
                $message = "System health check found issues:\n\n";
                
                if (!empty($this->criticalIssues)) {
                    $message .= "CRITICAL ISSUES:\n";
                    foreach ($this->criticalIssues as $issue) {
                        $message .= "- $issue\n";
                    }
                    $message .= "\n";
                }
                
                if (!empty($this->warnings)) {
                    $message .= "WARNINGS:\n";
                    foreach ($this->warnings as $warning) {
                        $message .= "- $warning\n";
                    }
                }
                
                sendAlert($subject, $message);
                $this->logMessage('Health alerts sent');
            }
        }
    }
    
    /**
     * حفظ تقرير الصحة
     */
    private function saveHealthReport() {
        try {
            if ($this->db) {
                $reportJson = json_encode($this->healthReport);
                
                $stmt = $this->db->prepare("
                    INSERT INTO system_logs 
                    (log_type, component, message, context, created_at) 
                    VALUES ('info', 'health_check', 'System health report', ?, NOW())
                ");
                $stmt->execute([$reportJson]);
            }
            
            // حفظ في ملف أيضاً
            $reportFile = LOG_DIR . 'health_report_' . date('Y-m-d') . '.json';
            file_put_contents($reportFile, json_encode($this->healthReport, JSON_PRETTY_PRINT));
            
        } catch (Exception $e) {
            $this->logError('Failed to save health report: ' . $e->getMessage());
        }
    }
    
    /**
     * تسجيل رسالة
     */
    private function logMessage($message, $level = 'INFO') {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] [$level] HEALTH: $message" . PHP_EOL;
        
        // الطباعة في CLI
        if (php_sapi_name() === 'cli') {
            echo $logMessage;
        }
        
        // تسجيل في الملف
        if (function_exists('logMessage')) {
            logMessage($message, $level, 'health');
        } else {
            error_log($logMessage, 3, LOG_DIR . 'health.log');
        }
    }
    
    /**
     * تسجيل خطأ
     */
    private function logError($message) {
        $this->logMessage($message, 'ERROR');
        
        if (function_exists('logError')) {
            logError($message, 'health_error.log');
        }
    }
}

// تشغيل فحص الصحة
try {
    $healthChecker = new SystemHealthChecker();
    $result = $healthChecker->run();
    
    if (php_sapi_name() === 'cli') {
        exit($result ? 0 : 1);
    }
    
} catch (Exception $e) {
    $errorMsg = 'Critical error in health checker: ' . $e->getMessage();
    
    if (php_sapi_name() === 'cli') {
        echo "ERROR: $errorMsg" . PHP_EOL;
        exit(1);
    }
    
    if (function_exists('logError')) {
        logError($errorMsg, 'critical.log');
    } else {
        error_log($errorMsg);
    }
}
?>