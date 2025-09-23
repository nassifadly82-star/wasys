<?php
/**
 * =====================================================
 * WaSys - System Manager
 * =====================================================
 * مدير النظام العام مع إدارة الإعدادات والصحة والصيانة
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
 * فئة إدارة النظام الشاملة
 */
class SystemManager {
    private $db;
    private $configCache;
    private $maintenanceMode;
    private $debugMode;
    private $systemComponents;
    
    /**
     * إنشاء مدير النظام
     */
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->configCache = [];
        $this->maintenanceMode = defined('MAINTENANCE_MODE') ? MAINTENANCE_MODE : false;
        $this->debugMode = defined('DEBUG_MODE') ? DEBUG_MODE : false;
        
        // مكونات النظام للمراقبة
        $this->systemComponents = [
            'database' => 'قاعدة البيانات',
            'whatsapp' => 'اتصال الواتساب',
            'storage' => 'التخزين',
            'cache' => 'ذاكرة التخزين المؤقت',
            'sessions' => 'الجلسات',
            'logs' => 'السجلات',
            'backups' => 'النسخ الاحتياطية',
            'security' => 'الأمان'
        ];
        
        if (!$this->db) {
            throw new Exception('Database connection required for SystemManager');
        }
        
        // تحميل الإعدادات
        $this->loadSystemSettings();
    }
    
    /**
     * فحص صحة النظام الشامل
     */
    public function performHealthCheck() {
        try {
            $healthStatus = [
                'overall_status' => 'healthy',
                'timestamp' => date('Y-m-d H:i:s'),
                'components' => [],
                'warnings' => [],
                'errors' => [],
                'performance' => [],
                'recommendations' => []
            ];
            
            // فحص كل مكون
            foreach ($this->systemComponents as $component => $description) {
                $componentHealth = $this->checkComponentHealth($component);
                $healthStatus['components'][$component] = $componentHealth;
                
                // تجميع التحذيرات والأخطاء
                if (!empty($componentHealth['warnings'])) {
                    $healthStatus['warnings'] = array_merge($healthStatus['warnings'], $componentHealth['warnings']);
                }
                
                if (!empty($componentHealth['errors'])) {
                    $healthStatus['errors'] = array_merge($healthStatus['errors'], $componentHealth['errors']);
                    $healthStatus['overall_status'] = 'unhealthy';
                }
            }
            
            // فحص الأداء العام
            $healthStatus['performance'] = $this->checkSystemPerformance();
            
            // إنشاء التوصيات
            $healthStatus['recommendations'] = $this->generateHealthRecommendations($healthStatus);
            
            // تحديد الحالة العامة
            if (!empty($healthStatus['errors'])) {
                $healthStatus['overall_status'] = 'critical';
            } elseif (!empty($healthStatus['warnings'])) {
                $healthStatus['overall_status'] = 'warning';
            }
            
            // حفظ تقرير الصحة
            $this->saveHealthReport($healthStatus);
            
            return [
                'success' => true,
                'health_status' => $healthStatus
            ];
            
        } catch (Exception $e) {
            $this->logError('Health check error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Health check failed',
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * فحص صحة مكون معين
     */
    private function checkComponentHealth($component) {
        switch ($component) {
            case 'database':
                return $this->checkDatabaseHealth();
            case 'whatsapp':
                return $this->checkWhatsAppHealth();
            case 'storage':
                return $this->checkStorageHealth();
            case 'cache':
                return $this->checkCacheHealth();
            case 'sessions':
                return $this->checkSessionsHealth();
            case 'logs':
                return $this->checkLogsHealth();
            case 'backups':
                return $this->checkBackupsHealth();
            case 'security':
                return $this->checkSecurityHealth();
            default:
                return [
                    'status' => 'unknown',
                    'warnings' => ['Unknown component: ' . $component],
                    'errors' => []
                ];
        }
    }
    
    /**
     * فحص صحة قاعدة البيانات
     */
    private function checkDatabaseHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            // فحص الاتصال
            $this->db->query("SELECT 1");
            $health['details'][] = 'Database connection: OK';
            
            // فحص حجم قاعدة البيانات
            $dbSize = $this->db->selectOne("
                SELECT 
                    ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS db_size_mb
                FROM information_schema.tables 
                WHERE table_schema = DATABASE()
            ");
            
            if ($dbSize && isset($dbSize['db_size_mb'])) {
                $health['metrics']['database_size'] = $dbSize['db_size_mb'] . ' MB';
                
                if ($dbSize['db_size_mb'] > 1000) {
                    $health['warnings'][] = 'Database size is large: ' . $dbSize['db_size_mb'] . ' MB';
                }
            }
            
            // فحص عدد الاتصالات
            $connections = $this->db->selectOne("SHOW STATUS LIKE 'Threads_connected'");
            if ($connections && isset($connections['Value'])) {
                $health['metrics']['active_connections'] = $connections['Value'];
                
                if ($connections['Value'] > 100) {
                    $health['warnings'][] = 'High number of database connections: ' . $connections['Value'];
                }
            }
            
            // فحص وقت التشغيل
            $uptime = $this->db->selectOne("SHOW STATUS LIKE 'Uptime'");
            if ($uptime && isset($uptime['Value'])) {
                $health['metrics']['uptime'] = $this->formatDuration($uptime['Value']);
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'Database error: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص صحة الواتساب
     */
    private function checkWhatsAppHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            // فحص حالة الجلسة
            $session = $this->db->selectOne("
                SELECT is_connected, last_seen, phone_number 
                FROM whatsapp_sessions 
                WHERE session_name = 'main_session'
                ORDER BY id DESC LIMIT 1
            ");
            
            if ($session) {
                $health['metrics']['connected'] = $session['is_connected'] ? 'Yes' : 'No';
                $health['metrics']['phone_number'] = $session['phone_number'] ?: 'Not set';
                $health['metrics']['last_seen'] = $session['last_seen'] ?: 'Never';
                
                if (!$session['is_connected']) {
                    $health['warnings'][] = 'WhatsApp is not connected';
                }
                
                // فحص آخر نشاط
                if ($session['last_seen']) {
                    $lastSeenTime = strtotime($session['last_seen']);
                    $timeSinceLastSeen = time() - $lastSeenTime;
                    
                    if ($timeSinceLastSeen > 3600) { // ساعة واحدة
                        $health['warnings'][] = 'WhatsApp session inactive for ' . $this->formatDuration($timeSinceLastSeen);
                    }
                }
            } else {
                $health['warnings'][] = 'No WhatsApp session found';
            }
            
            // فحص مجلد الجلسات
            $sessionPath = defined('SESSION_DIR') ? SESSION_DIR . 'whatsapp/' : __DIR__ . '/../sessions/whatsapp/';
            if (!is_dir($sessionPath)) {
                $health['errors'][] = 'WhatsApp session directory not found';
            } elseif (!is_writable($sessionPath)) {
                $health['errors'][] = 'WhatsApp session directory not writable';
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'WhatsApp health check failed: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص صحة التخزين
     */
    private function checkStorageHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            $directories = [
                'uploads' => defined('UPLOAD_DIR') ? UPLOAD_DIR : __DIR__ . '/../uploads/',
                'logs' => defined('LOG_DIR') ? LOG_DIR : __DIR__ . '/../logs/',
                'backups' => defined('BACKUP_DIR') ? BACKUP_DIR : __DIR__ . '/../backups/',
                'temp' => defined('TEMP_DIR') ? TEMP_DIR : __DIR__ . '/../temp/',
                'cache' => defined('CACHE_DIR') ? CACHE_DIR : __DIR__ . '/../cache/'
            ];
            
            foreach ($directories as $name => $path) {
                if (!is_dir($path)) {
                    $health['errors'][] = "Directory missing: $name ($path)";
                } elseif (!is_writable($path)) {
                    $health['errors'][] = "Directory not writable: $name ($path)";
                } else {
                    $size = $this->getDirectorySize($path);
                    $health['metrics']["{$name}_size"] = $this->formatFileSize($size);
                }
            }
            
            // فحص مساحة القرص
            $totalSpace = disk_total_space('.');
            $freeSpace = disk_free_space('.');
            
            if ($totalSpace && $freeSpace) {
                $usedPercent = (($totalSpace - $freeSpace) / $totalSpace) * 100;
                
                $health['metrics']['disk_usage'] = round($usedPercent, 1) . '%';
                $health['metrics']['free_space'] = $this->formatFileSize($freeSpace);
                
                if ($usedPercent > 90) {
                    $health['errors'][] = 'Disk space critically low';
                } elseif ($usedPercent > 80) {
                    $health['warnings'][] = 'Disk space running low';
                }
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'Storage health check failed: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص صحة الكاش
     */
    private function checkCacheHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            $health['metrics']['config_cache_items'] = count($this->configCache);
            
            // فحص مجلد الكاش
            $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : __DIR__ . '/../cache/';
            if (is_dir($cacheDir)) {
                $cacheSize = $this->getDirectorySize($cacheDir);
                $health['metrics']['cache_size'] = $this->formatFileSize($cacheSize);
                
                // عد ملفات الكاش
                $cacheFiles = glob($cacheDir . '*');
                $health['metrics']['cache_files'] = count($cacheFiles);
                
                if ($cacheSize > 100 * 1024 * 1024) { // 100MB
                    $health['warnings'][] = 'Cache size is large: ' . $this->formatFileSize($cacheSize);
                }
            } else {
                $health['warnings'][] = 'Cache directory not found';
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'Cache health check failed: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص صحة الجلسات
     */
    private function checkSessionsHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            // فحص جلسات المستخدمين
            $sessionCount = $this->db->selectOne("SELECT COUNT(*) as count FROM user_sessions WHERE expires_at > NOW()");
            if ($sessionCount) {
                $health['metrics']['active_sessions'] = $sessionCount['count'];
                
                if ($sessionCount['count'] > 1000) {
                    $health['warnings'][] = 'High number of active sessions: ' . $sessionCount['count'];
                }
            }
            
            // فحص الجلسات المنتهية الصلاحية
            $expiredSessions = $this->db->selectOne("SELECT COUNT(*) as count FROM user_sessions WHERE expires_at <= NOW()");
            if ($expiredSessions && $expiredSessions['count'] > 0) {
                $health['warnings'][] = 'Found ' . $expiredSessions['count'] . ' expired sessions that need cleanup';
            }
            
            // فحص مجلد الجلسات
            $sessionDir = defined('SESSION_DIR') ? SESSION_DIR : __DIR__ . '/../sessions/';
            if (!is_dir($sessionDir)) {
                $health['errors'][] = 'Sessions directory not found';
            } elseif (!is_writable($sessionDir)) {
                $health['errors'][] = 'Sessions directory not writable';
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'Sessions health check failed: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص صحة السجلات
     */
    private function checkLogsHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            $logDir = defined('LOG_DIR') ? LOG_DIR : __DIR__ . '/../logs/';
            
            if (!is_dir($logDir)) {
                $health['errors'][] = 'Logs directory not found';
            } elseif (!is_writable($logDir)) {
                $health['errors'][] = 'Logs directory not writable';
            } else {
                $logFiles = glob($logDir . '*.log');
                $health['metrics']['log_files'] = count($logFiles);
                
                $totalLogSize = 0;
                $oldLogs = 0;
                $retentionDays = defined('LOG_RETENTION_DAYS') ? LOG_RETENTION_DAYS : 30;
                
                foreach ($logFiles as $logFile) {
                    $size = filesize($logFile);
                    $totalLogSize += $size;
                    
                    if ((time() - filemtime($logFile)) > ($retentionDays * 24 * 3600)) {
                        $oldLogs++;
                    }
                }
                
                $health['metrics']['total_log_size'] = $this->formatFileSize($totalLogSize);
                
                if ($oldLogs > 0) {
                    $health['warnings'][] = "Found $oldLogs old log files that need cleanup";
                }
                
                if ($totalLogSize > 50 * 1024 * 1024) { // 50MB
                    $health['warnings'][] = 'Total log size is large: ' . $this->formatFileSize($totalLogSize);
                }
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'Logs health check failed: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص صحة النسخ الاحتياطية
     */
    private function checkBackupsHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            $backupDir = defined('BACKUP_DIR') ? BACKUP_DIR : __DIR__ . '/../backups/';
            
            if (!is_dir($backupDir)) {
                $health['warnings'][] = 'Backups directory not found';
            } else {
                $backupFiles = glob($backupDir . '*.zip');
                $health['metrics']['backup_files'] = count($backupFiles);
                
                if (count($backupFiles) === 0) {
                    $health['warnings'][] = 'No backup files found';
                } else {
                    // البحث عن آخر نسخة احتياطية
                    $latestBackup = null;
                    $latestTime = 0;
                    
                    foreach ($backupFiles as $backup) {
                        $time = filemtime($backup);
                        if ($time > $latestTime) {
                            $latestTime = $time;
                            $latestBackup = $backup;
                        }
                    }
                    
                    if ($latestBackup) {
                        $daysSinceLastBackup = (time() - $latestTime) / (24 * 3600);
                        $health['metrics']['last_backup'] = date('Y-m-d H:i:s', $latestTime);
                        
                        if ($daysSinceLastBackup > 7) {
                            $health['warnings'][] = 'Last backup is ' . round($daysSinceLastBackup) . ' days old';
                        }
                    }
                }
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'Backups health check failed: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص صحة الأمان
     */
    private function checkSecurityHealth() {
        $health = [
            'status' => 'healthy',
            'details' => [],
            'warnings' => [],
            'errors' => [],
            'metrics' => []
        ];
        
        try {
            // فحص صلاحيات الملفات
            $configDir = defined('CONFIG_DIR') ? CONFIG_DIR : __DIR__ . '/../config/';
            $configFiles = ['config.php', 'database.php'];
            
            foreach ($configFiles as $file) {
                $filePath = $configDir . '/' . $file;
                if (file_exists($filePath)) {
                    $perms = fileperms($filePath) & 0777;
                    if ($perms > 0644) {
                        $health['warnings'][] = "Config file has excessive permissions: $file (" . decoct($perms) . ")";
                    }
                }
            }
            
            // فحص إعدادات PHP الأمنية
            $securitySettings = [
                'expose_php' => 'Off',
                'display_errors' => 'Off',
                'log_errors' => 'On'
            ];
            
            foreach ($securitySettings as $setting => $expectedValue) {
                $currentValue = ini_get($setting);
                if ($currentValue !== $expectedValue) {
                    $health['warnings'][] = "PHP setting $setting should be $expectedValue, currently $currentValue";
                }
            }
            
            // فحص Extensions الأمنية
            $securityExtensions = ['openssl', 'mbstring'];
            foreach ($securityExtensions as $ext) {
                if (!extension_loaded($ext)) {
                    $health['errors'][] = "Security extension missing: $ext";
                }
            }
            
        } catch (Exception $e) {
            $health['status'] = 'error';
            $health['errors'][] = 'Security health check failed: ' . $e->getMessage();
        }
        
        return $health;
    }
    
    /**
     * فحص أداء النظام
     */
    private function checkSystemPerformance() {
        $performance = [];
        
        try {
            // استخدام الذاكرة
            $memoryUsage = memory_get_usage(true);
            $memoryLimit = $this->parseMemoryLimit(ini_get('memory_limit'));
            $memoryPercent = ($memoryUsage / $memoryLimit) * 100;
            
            $performance['memory'] = [
                'usage' => $this->formatFileSize($memoryUsage),
                'limit' => $this->formatFileSize($memoryLimit),
                'percentage' => round($memoryPercent, 1) . '%'
            ];
            
            // وقت التحميل
            $startTime = microtime(true);
            $this->db->query("SELECT 1");
            $dbResponseTime = (microtime(true) - $startTime) * 1000;
            
            $performance['database_response'] = round($dbResponseTime, 2) . ' ms';
            
            // معلومات الخادم
            $performance['php_version'] = PHP_VERSION;
            $performance['server_software'] = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
            $performance['max_execution_time'] = ini_get('max_execution_time') . 's';
            
        } catch (Exception $e) {
            $performance['error'] = 'Performance check failed: ' . $e->getMessage();
        }
        
        return $performance;
    }
    
    /**
     * إنشاء توصيات الصحة
     */
    private function generateHealthRecommendations($healthStatus) {
        $recommendations = [];
        
        // توصيات بناءً على الأخطاء
        if (!empty($healthStatus['errors'])) {
            $recommendations[] = 'Address critical errors immediately to ensure system stability';
        }
        
        // توصيات بناءً على التحذيرات
        if (!empty($healthStatus['warnings'])) {
            $recommendations[] = 'Review and resolve warnings to improve system performance';
        }
        
        // توصيات محددة للمكونات
        foreach ($healthStatus['components'] as $component => $health) {
            if (!empty($health['warnings']) || !empty($health['errors'])) {
                switch ($component) {
                    case 'storage':
                        if (strpos(implode(' ', $health['warnings']), 'disk space') !== false) {
                            $recommendations[] = 'Consider cleaning up old files or expanding storage capacity';
                        }
                        break;
                    case 'logs':
                        if (strpos(implode(' ', $health['warnings']), 'old log files') !== false) {
                            $recommendations[] = 'Set up automatic log rotation and cleanup';
                        }
                        break;
                    case 'backups':
                        if (strpos(implode(' ', $health['warnings']), 'backup') !== false) {
                            $recommendations[] = 'Ensure regular automated backups are configured';
                        }
                        break;
                }
            }
        }
        
        return $recommendations;
    }
    
    /**
     * حفظ تقرير الصحة
     */
    private function saveHealthReport($healthStatus) {
        try {
            $this->db->execute("
                INSERT INTO system_health_reports (report_data, overall_status, created_at) 
                VALUES (?, ?, NOW())
            ", [
                json_encode($healthStatus),
                $healthStatus['overall_status']
            ]);
        } catch (Exception $e) {
            // فشل في حفظ التقرير - لا نريد أن يؤثر على فحص الصحة
            $this->logError('Failed to save health report: ' . $e->getMessage());
        }
    }
    
    /**
     * إدارة الإعدادات
     */
    public function manageSettings($action, $key = null, $value = null, $options = []) {
        try {
            switch ($action) {
                case 'get':
                    return $this->getSetting($key);
                case 'set':
                    return $this->setSetting($key, $value, $options);
                case 'update':
                    return $this->updateSetting($key, $value, $options);
                case 'delete':
                    return $this->deleteSetting($key);
                case 'list':
                    return $this->listSettings($options);
                case 'reset':
                    return $this->resetSettings($options);
                case 'backup':
                    return $this->backupSettings();
                case 'restore':
                    return $this->restoreSettings($value);
                default:
                    return [
                        'success' => false,
                        'message' => 'Invalid action'
                    ];
            }
        } catch (Exception $e) {
            $this->logError('Settings management error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Settings operation failed'
            ];
        }
    }
    
    /**
     * إدارة وضع الصيانة
     */
    public function toggleMaintenanceMode($enable = null, $message = null) {
        try {
            if ($enable === null) {
                $enable = !$this->maintenanceMode;
            }
            
            $result = $this->setSetting('maintenance_mode', $enable ? 'true' : 'false');
            
            if ($result['success']) {
                $this->maintenanceMode = $enable;
                
                if ($message !== null) {
                    $this->setSetting('maintenance_message', $message);
                }
                
                $action = $enable ? 'enabled' : 'disabled';
                $this->logActivity('maintenance_mode_' . $action, "Maintenance mode $action");
                
                return [
                    'success' => true,
                    'maintenance_mode' => $enable,
                    'message' => 'Maintenance mode ' . ($enable ? 'enabled' : 'disabled')
                ];
            }
            
            return $result;
            
        } catch (Exception $e) {
            $this->logError('Toggle maintenance mode error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to toggle maintenance mode'
            ];
        }
    }
    
    /**
     * تنظيف النظام
     */
    public function performSystemCleanup($options = []) {
        try {
            $results = [
                'success' => true,
                'timestamp' => date('Y-m-d H:i:s'),
                'cleanup_results' => []
            ];
            
            // تنظيف الملفات المؤقتة
            if ($options['temp_files'] ?? true) {
                $tempResult = $this->cleanupTempFiles();
                $results['cleanup_results']['temp_files'] = $tempResult;
            }
            
            // تنظيف السجلات القديمة
            if ($options['old_logs'] ?? true) {
                $logResult = $this->cleanupOldLogs();
                $results['cleanup_results']['old_logs'] = $logResult;
            }
            
            // تنظيف الجلسات المنتهية الصلاحية
            if ($options['expired_sessions'] ?? true) {
                $sessionResult = $this->cleanupExpiredSessions();
                $results['cleanup_results']['expired_sessions'] = $sessionResult;
            }
            
            // تنظيف الكاش
            if ($options['cache'] ?? false) {
                $cacheResult = $this->cleanupCache();
                $results['cleanup_results']['cache'] = $cacheResult;
            }
            
            $this->logActivity('system_cleanup', 'System cleanup performed');
            
            return $results;
            
        } catch (Exception $e) {
            $this->logError('System cleanup error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System cleanup failed'
            ];
        }
    }
    
    /**
     * تحميل إعدادات النظام
     */
    private function loadSystemSettings() {
        try {
            $settings = $this->db->select("SELECT setting_key, setting_value, setting_type FROM settings");
            foreach ($settings as $setting) {
                $this->configCache[$setting['setting_key']] = [
                    'value' => $setting['setting_value'],
                    'type' => $setting['setting_type']
                ];
            }
        } catch (Exception $e) {
            // فشل في تحميل الإعدادات - استخدام القيم الافتراضية
            $this->logError('Failed to load system settings: ' . $e->getMessage());
        }
    }
    
    /**
     * الحصول على إعداد
     */
    private function getSetting($key) {
        try {
            if (isset($this->configCache[$key])) {
                return [
                    'success' => true,
                    'key' => $key,
                    'value' => $this->configCache[$key]['value'],
                    'type' => $this->configCache[$key]['type'],
                    'cached' => true
                ];
            }
            
            $setting = $this->db->selectOne("
                SELECT setting_value, setting_type, description, is_encrypted 
                FROM settings 
                WHERE setting_key = ?
            ", [$key]);
            
            if ($setting) {
                // تحديث الكاش
                $this->configCache[$key] = [
                    'value' => $setting['setting_value'],
                    'type' => $setting['setting_type']
                ];
                
                return [
                    'success' => true,
                    'key' => $key,
                    'value' => $setting['setting_value'],
                    'type' => $setting['setting_type'],
                    'description' => $setting['description'],
                    'cached' => false
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Setting not found'
            ];
            
        } catch (Exception $e) {
            $this->logError('Get setting error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to get setting'
            ];
        }
    }
    
    /**
     * تعيين إعداد
     */
    private function setSetting($key, $value, $options = []) {
        try {
            $type = $options['type'] ?? 'string';
            $description = $options['description'] ?? '';
            $isEncrypted = $options['encrypted'] ?? false;
            
            // التحقق من وجود الإعداد
            $existing = $this->db->selectOne("SELECT id FROM settings WHERE setting_key = ?", [$key]);
            
            if ($existing) {
                // تحديث الإعداد الموجود
                $this->db->execute("
                    UPDATE settings 
                    SET setting_value = ?, setting_type = ?, description = ?, is_encrypted = ?, updated_at = NOW()
                    WHERE setting_key = ?
                ", [$value, $type, $description, $isEncrypted ? 1 : 0, $key]);
            } else {
                // إنشاء إعداد جديد
                $this->db->execute("
                    INSERT INTO settings (setting_key, setting_value, setting_type, description, is_encrypted, created_at) 
                    VALUES (?, ?, ?, ?, ?, NOW())
                ", [$key, $value, $type, $description, $isEncrypted ? 1 : 0]);
            }
            
            // تحديث الكاش
            $this->configCache[$key] = [
                'value' => $value,
                'type' => $type
            ];
            
            return [
                'success' => true,
                'message' => 'Setting saved successfully'
            ];
            
        } catch (Exception $e) {
            $this->logError('Set setting error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to save setting'
            ];
        }
    }
    
    /**
     * تحديث إعداد
     */
    private function updateSetting($key, $value, $options = []) {
        return $this->setSetting($key, $value, $options);
    }
    
    /**
     * حذف إعداد
     */
    private function deleteSetting($key) {
        try {
            $deleted = $this->db->execute("DELETE FROM settings WHERE setting_key = ?", [$key]);
            
            if ($deleted) {
                unset($this->configCache[$key]);
                return [
                    'success' => true,
                    'message' => 'Setting deleted successfully'
                ];
            }
            
            return [
                'success' => false,
                'message' => 'Setting not found'
            ];
            
        } catch (Exception $e) {
            $this->logError('Delete setting error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to delete setting'
            ];
        }
    }
    
    /**
     * قائمة الإعدادات
     */
    private function listSettings($options = []) {
        try {
            $category = $options['category'] ?? null;
            $search = $options['search'] ?? null;
            
            $sql = "SELECT setting_key, setting_value, setting_type, description, created_at, updated_at FROM settings";
            $params = [];
            $conditions = [];
            
            if ($category) {
                $conditions[] = "setting_key LIKE ?";
                $params[] = $category . '%';
            }
            
            if ($search) {
                $conditions[] = "(setting_key LIKE ? OR description LIKE ?)";
                $params[] = '%' . $search . '%';
                $params[] = '%' . $search . '%';
            }
            
            if (!empty($conditions)) {
                $sql .= " WHERE " . implode(' AND ', $conditions);
            }
            
            $sql .= " ORDER BY setting_key";
            
            $settings = $this->db->select($sql, $params);
            
            return [
                'success' => true,
                'settings' => $settings,
                'total' => count($settings)
            ];
            
        } catch (Exception $e) {
            $this->logError('List settings error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to list settings'
            ];
        }
    }
    
    /**
     * إعادة تعيين الإعدادات
     */
    private function resetSettings($options = []) {
        try {
            $category = $options['category'] ?? null;
            
            if ($category) {
                $deleted = $this->db->execute("DELETE FROM settings WHERE setting_key LIKE ?", [$category . '%']);
            } else {
                $deleted = $this->db->execute("DELETE FROM settings");
            }
            
            // مسح الكاش
            if ($category) {
                foreach ($this->configCache as $key => $value) {
                    if (strpos($key, $category) === 0) {
                        unset($this->configCache[$key]);
                    }
                }
            } else {
                $this->configCache = [];
            }
            
            return [
                'success' => true,
                'message' => "Reset $deleted settings"
            ];
            
        } catch (Exception $e) {
            $this->logError('Reset settings error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to reset settings'
            ];
        }
    }
    
    /**
     * نسخ احتياطي للإعدادات
     */
    private function backupSettings() {
        try {
            $settings = $this->db->select("SELECT * FROM settings ORDER BY setting_key");
            
            $backup = [
                'timestamp' => date('Y-m-d H:i:s'),
                'version' => defined('APP_VERSION') ? APP_VERSION : '1.0.0',
                'settings' => $settings
            ];
            
            return [
                'success' => true,
                'backup_data' => $backup,
                'total_settings' => count($settings)
            ];
            
        } catch (Exception $e) {
            $this->logError('Backup settings error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to backup settings'
            ];
        }
    }
    
    /**
     * استعادة الإعدادات
     */
    private function restoreSettings($backupData) {
        try {
            if (!is_array($backupData) || !isset($backupData['settings'])) {
                return [
                    'success' => false,
                    'message' => 'Invalid backup data'
                ];
            }
            
            // مسح الإعدادات الحالية
            $this->db->execute("DELETE FROM settings");
            $this->configCache = [];
            
            // استعادة الإعدادات
            $restored = 0;
            foreach ($backupData['settings'] as $setting) {
                $this->db->execute("
                    INSERT INTO settings (setting_key, setting_value, setting_type, description, is_encrypted, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ", [
                    $setting['setting_key'],
                    $setting['setting_value'],
                    $setting['setting_type'],
                    $setting['description'] ?? '',
                    $setting['is_encrypted'] ?? 0,
                    $setting['created_at'] ?? date('Y-m-d H:i:s')
                ]);
                $restored++;
            }
            
            // إعادة تحميل الإعدادات
            $this->loadSystemSettings();
            
            return [
                'success' => true,
                'message' => "Restored $restored settings",
                'restored_count' => $restored
            ];
            
        } catch (Exception $e) {
            $this->logError('Restore settings error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to restore settings'
            ];
        }
    }
    
    /**
     * تنظيف الملفات المؤقتة
     */
    private function cleanupTempFiles() {
        $tempDir = defined('TEMP_DIR') ? TEMP_DIR : __DIR__ . '/../temp/';
        $count = 0;
        $freed = 0;
        
        if (!is_dir($tempDir)) {
            return ['files_deleted' => 0, 'freed_space' => 0];
        }
        
        $files = glob($tempDir . '*');
        foreach ($files as $file) {
            if (is_file($file) && (time() - filemtime($file)) > 3600) {
                $size = filesize($file);
                if (unlink($file)) {
                    $freed += $size;
                    $count++;
                }
            }
        }
        
        return ['files_deleted' => $count, 'freed_space' => $freed];
    }
    
    /**
     * تنظيف السجلات القديمة
     */
    private function cleanupOldLogs() {
        $logDir = defined('LOG_DIR') ? LOG_DIR : __DIR__ . '/../logs/';
        $count = 0;
        $retentionDays = defined('LOG_RETENTION_DAYS') ? LOG_RETENTION_DAYS : 30;
        
        if (!is_dir($logDir)) {
            return ['logs_deleted' => 0];
        }
        
        $files = glob($logDir . '*.log*');
        foreach ($files as $file) {
            if ((time() - filemtime($file)) > ($retentionDays * 24 * 3600)) {
                if (unlink($file)) {
                    $count++;
                }
            }
        }
        
        return ['logs_deleted' => $count];
    }
    
    /**
     * تنظيف الجلسات المنتهية الصلاحية
     */
    private function cleanupExpiredSessions() {
        try {
            $deleted = $this->db->execute("DELETE FROM user_sessions WHERE expires_at < NOW()");
            return ['sessions_deleted' => $deleted];
        } catch (Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
    
    /**
     * تنظيف الكاش
     */
    private function cleanupCache() {
        $this->configCache = [];
        
        $cacheDir = defined('CACHE_DIR') ? CACHE_DIR : __DIR__ . '/../cache/';
        $count = 0;
        
        if (is_dir($cacheDir)) {
            $files = glob($cacheDir . '*');
            foreach ($files as $file) {
                if (is_file($file) && unlink($file)) {
                    $count++;
                }
            }
        }
        
        return ['cache_cleared' => true, 'files_deleted' => $count];
    }
    
    /**
     * دوال مساعدة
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
    
    private function formatFileSize($bytes) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, 2) . ' ' . $units[$pow];
    }
    
    private function formatDuration($seconds) {
        $units = [
            'year' => 31556926,
            'month' => 2629746,
            'day' => 86400,
            'hour' => 3600,
            'minute' => 60,
            'second' => 1
        ];
        
        foreach ($units as $unit => $value) {
            if ($seconds >= $value) {
                $time = floor($seconds / $value);
                return $time . ' ' . $unit . ($time > 1 ? 's' : '');
            }
        }
        return '0 seconds';
    }
    
    private function parseMemoryLimit($memoryLimit) {
        if (preg_match('/^(\d+)(.)$/', $memoryLimit, $matches)) {
            if ($matches[2] == 'M') {
                return $matches[1] * 1024 * 1024;
            } elseif ($matches[2] == 'K') {
                return $matches[1] * 1024;
            } elseif ($matches[2] == 'G') {
                return $matches[1] * 1024 * 1024 * 1024;
            }
        }
        return (int)$memoryLimit;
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
                VALUES (?, ?, 'system', ?, ?, NOW())
            ", [
                $action,
                $description,
                $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                $_SERVER['HTTP_USER_AGENT'] ?? 'SystemManager'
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
            logError($message, 'system');
        } else {
            error_log('[SystemManager] ' . $message);
        }
    }
}
?>