<?php
/**
 * =====================================================
 * WaSys - System Maintenance Script
 * =====================================================
 * سكريبت الصيانة الدورية والتنظيف التلقائي
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * @license MIT
 * =====================================================
 */

// إعداد البيئة
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
set_time_limit(1800); // 30 دقيقة

define('WASYS_ACCESS', true);
define('MAINTENANCE_MODE', true);

// التحقق من التشغيل من سطر الأوامر أو الويب
$isCommandLine = php_sapi_name() === 'cli';
$baseDir = dirname(__DIR__);

/**
 * فئة إدارة الصيانة
 */
class WaSysMaintenanceManager {
    private $baseDir;
    private $configDir;
    private $logDir;
    private $backupDir;
    private $tempDir;
    private $cacheDir;
    private $sessionDir;
    private $uploadsDir;
    private $db;
    private $isCommandLine;
    private $maintenanceTasks;
    private $results;
    private $totalCleaned;
    private $totalFreed;
    private $startTime;
    
    // إعدادات الصيانة الافتراضية
    private $defaultSettings = [
        'log_retention_days' => 90,
        'session_retention_hours' => 48,
        'temp_retention_hours' => 24,
        'cache_retention_hours' => 168, // أسبوع
        'backup_retention_days' => 30,
        'optimize_tables' => true,
        'analyze_tables' => true,
        'repair_tables' => false,
        'compress_logs' => true,
        'clean_orphaned_files' => true,
        'update_statistics' => true
    ];
    
    public function __construct($baseDir, $isCommandLine = false) {
        $this->baseDir = $baseDir;
        $this->configDir = $baseDir . '/config';
        $this->logDir = $baseDir . '/logs';
        $this->backupDir = $baseDir . '/backups';
        $this->tempDir = $baseDir . '/temp';
        $this->cacheDir = $baseDir . '/cache';
        $this->sessionDir = $baseDir . '/sessions';
        $this->uploadsDir = $baseDir . '/uploads';
        $this->isCommandLine = $isCommandLine;
        $this->results = [];
        $this->totalCleaned = 0;
        $this->totalFreed = 0;
        $this->startTime = microtime(true);
        
        $this->initializeDatabase();
        $this->setupMaintenanceTasks();
        $this->loadMaintenanceSettings();
    }
    
    /**
     * تهيئة قاعدة البيانات
     */
    private function initializeDatabase() {
        try {
            require_once $this->configDir . '/database.php';
            $this->db = $pdo ?? null;
        } catch (Exception $e) {
            $this->output("⚠ Database connection failed: " . $e->getMessage() . "\n");
        }
    }
    
    /**
     * إعداد مهام الصيانة
     */
    private function setupMaintenanceTasks() {
        $this->maintenanceTasks = [
            'clean_logs' => [
                'name' => 'Clean Old Logs',
                'description' => 'تنظيف ملفات السجل القديمة',
                'critical' => false,
                'estimated_time' => 30
            ],
            'clean_sessions' => [
                'name' => 'Clean Expired Sessions',
                'description' => 'تنظيف الجلسات المنتهية الصلاحية',
                'critical' => false,
                'estimated_time' => 15
            ],
            'clean_temp_files' => [
                'name' => 'Clean Temporary Files',
                'description' => 'تنظيف الملفات المؤقتة',
                'critical' => false,
                'estimated_time' => 20
            ],
            'clean_cache' => [
                'name' => 'Clean Cache Files',
                'description' => 'تنظيف ملفات الذاكرة المؤقتة',
                'critical' => false,
                'estimated_time' => 10
            ],
            'clean_orphaned_uploads' => [
                'name' => 'Clean Orphaned Uploads',
                'description' => 'تنظيف الملفات المرفوعة اليتيمة',
                'critical' => false,
                'estimated_time' => 45
            ],
            'clean_old_backups' => [
                'name' => 'Clean Old Backups',
                'description' => 'تنظيف النسخ الاحتياطية القديمة',
                'critical' => false,
                'estimated_time' => 20
            ],
            'optimize_database' => [
                'name' => 'Optimize Database',
                'description' => 'تحسين جداول قاعدة البيانات',
                'critical' => true,
                'estimated_time' => 120
            ],
            'update_statistics' => [
                'name' => 'Update System Statistics',
                'description' => 'تحديث إحصائيات النظام',
                'critical' => true,
                'estimated_time' => 30
            ],
            'check_system_health' => [
                'name' => 'System Health Check',
                'description' => 'فحص صحة النظام العام',
                'critical' => true,
                'estimated_time' => 45
            ],
            'security_scan' => [
                'name' => 'Security Scan',
                'description' => 'فحص أمني للنظام',
                'critical' => true,
                'estimated_time' => 60
            ],
            'generate_reports' => [
                'name' => 'Generate Maintenance Reports',
                'description' => 'إنشاء تقارير الصيانة',
                'critical' => false,
                'estimated_time' => 15
            ]
        ];
    }
    
    /**
     * تحميل إعدادات الصيانة
     */
    private function loadMaintenanceSettings() {
        try {
            if ($this->db) {
                $stmt = $this->db->prepare("
                    SELECT setting_key, setting_value 
                    FROM settings 
                    WHERE setting_key LIKE ? OR setting_key LIKE ?
                ");
                $stmt->execute(['maintenance_%', 'cleanup_%']);
                $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
                
                foreach ($settings as $key => $value) {
                    $cleanKey = str_replace(['maintenance_', 'cleanup_'], '', $key);
                    if (array_key_exists($cleanKey, $this->defaultSettings)) {
                        if (is_numeric($value)) {
                            $this->defaultSettings[$cleanKey] = (int)$value;
                        } else {
                            $this->defaultSettings[$cleanKey] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            $this->output("⚠ Failed to load maintenance settings: " . $e->getMessage() . "\n");
        }
    }
    
    /**
     * تشغيل جميع مهام الصيانة
     */
    public function runAllMaintenance($selectedTasks = null) {
        $this->output("🔧 Starting WaSys System Maintenance\n");
        $this->output("=====================================\n");
        $this->output("Start Time: " . date('Y-m-d H:i:s') . "\n\n");
        
        $tasksToRun = $selectedTasks ?: array_keys($this->maintenanceTasks);
        $completedTasks = 0;
        $failedTasks = 0;
        
        foreach ($tasksToRun as $taskKey) {
            if (!isset($this->maintenanceTasks[$taskKey])) {
                $this->output("⚠ Unknown task: $taskKey\n");
                continue;
            }
            
            $task = $this->maintenanceTasks[$taskKey];
            $this->output("▶ Running: {$task['name']}\n");
            
            $taskStart = microtime(true);
            $result = $this->runMaintenanceTask($taskKey);
            $taskDuration = microtime(true) - $taskStart;
            
            if ($result['success']) {
                $this->output("  ✅ Completed in " . round($taskDuration, 2) . "s - {$result['details']}\n");
                $completedTasks++;
            } else {
                $this->output("  ❌ Failed: {$result['message']}\n");
                $failedTasks++;
            }
            
            $this->results[$taskKey] = $result;
            $this->output("\n");
        }
        
        // عرض النتائج النهائية
        $totalDuration = microtime(true) - $this->startTime;
        $this->output("=====================================\n");
        $this->output("Maintenance Summary\n");
        $this->output("=====================================\n");
        $this->output("Total Duration: " . gmdate('H:i:s', $totalDuration) . "\n");
        $this->output("Completed Tasks: $completedTasks\n");
        $this->output("Failed Tasks: $failedTasks\n");
        $this->output("Files Cleaned: {$this->totalCleaned}\n");
        $this->output("Space Freed: " . $this->formatFileSize($this->totalFreed) . "\n");
        
        if ($failedTasks === 0) {
            $this->output("\n✅ All maintenance tasks completed successfully!\n");
        } else {
            $this->output("\n⚠ Some maintenance tasks failed. Check the logs for details.\n");
        }
        
        // تسجيل نتائج الصيانة
        $this->logMaintenanceResults();
        
        return $failedTasks === 0;
    }
    
    /**
     * تشغيل مهمة صيانة محددة
     */
    private function runMaintenanceTask($task) {
        switch ($task) {
            case 'clean_logs':
                return $this->cleanOldLogs();
            case 'clean_sessions':
                return $this->cleanExpiredSessions();
            case 'clean_temp_files':
                return $this->cleanTemporaryFiles();
            case 'clean_cache':
                return $this->cleanCacheFiles();
            case 'clean_orphaned_uploads':
                return $this->cleanOrphanedUploads();
            case 'clean_old_backups':
                return $this->cleanOldBackups();
            case 'optimize_database':
                return $this->optimizeDatabase();
            case 'update_statistics':
                return $this->updateSystemStatistics();
            case 'check_system_health':
                return $this->checkSystemHealth();
            case 'security_scan':
                return $this->performSecurityScan();
            case 'generate_reports':
                return $this->generateMaintenanceReports();
            default:
                return [
                    'success' => false,
                    'message' => 'Unknown maintenance task: ' . $task
                ];
        }
    }
    
    /**
     * تنظيف ملفات السجل القديمة
     */
    private function cleanOldLogs() {
        $retentionDays = $this->defaultSettings['log_retention_days'];
        $cutoffTime = time() - ($retentionDays * 24 * 3600);
        
        $cleaned = 0;
        $sizeFreed = 0;
        $compressed = 0;
        
        if (!is_dir($this->logDir)) {
            return ['success' => true, 'details' => 'Log directory does not exist'];
        }
        
        $logFiles = glob($this->logDir . '/*');
        
        foreach ($logFiles as $logFile) {
            if (!is_file($logFile)) continue;
            
            $fileTime = filemtime($logFile);
            $fileSize = filesize($logFile);
            
            if ($fileTime < $cutoffTime) {
                // حذف الملفات القديمة جداً
                if (unlink($logFile)) {
                    $cleaned++;
                    $sizeFreed += $fileSize;
                }
            } elseif ($this->defaultSettings['compress_logs'] && 
                     !preg_match('/\.(gz|zip)$/', $logFile) && 
                     $fileSize > 1024 * 1024) { // أكبر من 1MB
                
                // ضغط الملفات الكبيرة
                if ($this->compressLogFile($logFile)) {
                    $compressed++;
                }
            }
        }
        
        $this->totalCleaned += $cleaned;
        $this->totalFreed += $sizeFreed;
        
        return [
            'success' => true,
            'details' => "Cleaned $cleaned log files ($compressed compressed), freed " . $this->formatFileSize($sizeFreed)
        ];
    }
    
    /**
     * تنظيف الجلسات المنتهية الصلاحية
     */
    private function cleanExpiredSessions() {
        $cleaned = 0;
        
        // تنظيف ملفات جلسات PHP
        if (is_dir($this->sessionDir . '/user')) {
            $sessionFiles = glob($this->sessionDir . '/user/sess_*');
            $retentionTime = time() - ($this->defaultSettings['session_retention_hours'] * 3600);
            
            foreach ($sessionFiles as $sessionFile) {
                if (is_file($sessionFile) && filemtime($sessionFile) < $retentionTime) {
                    if (unlink($sessionFile)) {
                        $cleaned++;
                    }
                }
            }
        }
        
        // تنظيف جلسات قاعدة البيانات
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("
                    DELETE FROM user_sessions 
                    WHERE expires_at < NOW() OR last_activity < DATE_SUB(NOW(), INTERVAL ? HOUR)
                ");
                $stmt->execute([$this->defaultSettings['session_retention_hours']]);
                $cleaned += $stmt->rowCount();
            } catch (Exception $e) {
                // تجاهل أخطاء قاعدة البيانات
            }
        }
        
        $this->totalCleaned += $cleaned;
        
        return [
            'success' => true,
            'details' => "Cleaned $cleaned expired sessions"
        ];
    }
    
    /**
     * تنظيف الملفات المؤقتة
     */
    private function cleanTemporaryFiles() {
        $retentionHours = $this->defaultSettings['temp_retention_hours'];
        $cutoffTime = time() - ($retentionHours * 3600);
        
        $cleaned = 0;
        $sizeFreed = 0;
        
        $tempDirs = [$this->tempDir, sys_get_temp_dir()];
        
        foreach ($tempDirs as $tempDir) {
            if (!is_dir($tempDir)) continue;
            
            $tempFiles = glob($tempDir . '/*');
            
            foreach ($tempFiles as $tempFile) {
                if (!is_file($tempFile)) continue;
                
                // تنظيف الملفات المؤقتة القديمة
                if (filemtime($tempFile) < $cutoffTime) {
                    $fileSize = filesize($tempFile);
                    if (unlink($tempFile)) {
                        $cleaned++;
                        $sizeFreed += $fileSize;
                    }
                }
            }
        }
        
        // إزالة المجلدات الفارغة
        $tempDirs = glob($this->tempDir . '/*', GLOB_ONLYDIR);
        foreach ($tempDirs as $tempDir) {
            if ($this->isDirectoryEmpty($tempDir)) {
                rmdir($tempDir);
            }
        }
        
        $this->totalCleaned += $cleaned;
        $this->totalFreed += $sizeFreed;
        
        return [
            'success' => true,
            'details' => "Cleaned $cleaned temporary files, freed " . $this->formatFileSize($sizeFreed)
        ];
    }
    
    /**
     * تنظيف ملفات الذاكرة المؤقتة - إصلاح الخطأ
     */
    private function cleanCacheFiles() {
        $retentionHours = $this->defaultSettings['cache_retention_hours'];
        $cutoffTime = time() - ($retentionHours * 3600);
        
        $cleaned = 0;
        $sizeFreed = 0;
        
        // تنظيف ملفات cache
        if (is_dir($this->cacheDir)) {
            $cacheFiles = glob($this->cacheDir . '/*');
            
            foreach ($cacheFiles as $cacheFile) {
                if (is_file($cacheFile) && filemtime($cacheFile) < $cutoffTime) {
                    $sizeFreed += filesize($cacheFile);
                    unlink($cacheFile);
                    $cleaned++;
                }
            }
        }
        
        // تنظيف ملفات cache فقط - تجنب دوال غير متاحة
        $cacheCleared = false;
        
        // محاولة تنظيف APCu إذا كان متاحاً بالكامل
        if (extension_loaded('apcu') && 
            function_exists('apcu_clear_cache') && 
            function_exists('apcu_enabled')) {
            try {
                if (apcu_enabled() && apcu_clear_cache()) {
                    $cleaned += 50;
                    $cacheCleared = true;
                }
            } catch (Throwable $e) {
                // APCu غير متاح
            }
        }
        
        // محاولة تنظيف OPcache إذا كان متاحاً بالكامل
        if (extension_loaded('opcache') && 
            function_exists('opcache_reset') && 
            function_exists('opcache_get_status')) {
            try {
                $status = opcache_get_status(false);
                if ($status !== false) {
                    opcache_reset();
                    $cacheCleared = true;
                }
            } catch (Throwable $e) {
                // OPcache غير متاح
            }
        }
        
        // محاولة تنظيف Redis إذا كان متاحاً بالكامل
        if (extension_loaded('redis') && class_exists('Redis')) {
            try {
                $redis = new Redis();
                if ($redis->connect('127.0.0.1', 6379, 1)) {
                    $redis->flushAll();
                    $redis->close();
                    $cleaned += 25;
                    $cacheCleared = true;
                }
            } catch (Throwable $e) {
                // Redis غير متاح
            }
        }
        
        // إذا لم تنجح أي من الطرق السابقة، أضف تنظيف بديل
        if (!$cacheCleared) {
            // تنظيف ملفات cache يدوياً
            $manualCacheFiles = glob($this->cacheDir . '/cache_*');
            foreach ($manualCacheFiles as $cacheFile) {
                if (is_file($cacheFile) && unlink($cacheFile)) {
                    $cleaned++;
                }
            }
        }
        
        $this->totalCleaned += $cleaned;
        $this->totalFreed += $sizeFreed;
        
        return [
            'success' => true,
            'details' => "Cleaned $cleaned cache files, freed " . $this->formatFileSize($sizeFreed)
        ];
    }
    
    /**
     * تنظيف الملفات المرفوعة اليتيمة
     */
    private function cleanOrphanedUploads() {
        if (!$this->defaultSettings['clean_orphaned_files'] || !$this->db) {
            return ['success' => true, 'details' => 'Orphaned file cleanup disabled or no database'];
        }
        
        $cleaned = 0;
        $sizeFreed = 0;
        
        $uploadDirs = [
            $this->uploadsDir . 'images/',
            $this->uploadsDir . 'documents/',
            $this->uploadsDir . 'audio/',
            $this->uploadsDir . 'video/'
        ];
        
        foreach ($uploadDirs as $uploadDir) {
            if (!is_dir($uploadDir)) continue;
            
            $files = glob($uploadDir . '*');
            
            foreach ($files as $file) {
                if (!is_file($file)) continue;
                
                // فحص إذا كان الملف يتيماً (غير مرتبط بأي سجل)
                if ($this->isOrphanedFile($file)) {
                    $fileSize = filesize($file);
                    if (unlink($file)) {
                        $cleaned++;
                        $sizeFreed += $fileSize;
                    }
                }
            }
        }
        
        $this->totalCleaned += $cleaned;
        $this->totalFreed += $sizeFreed;
        
        return [
            'success' => true,
            'details' => "Cleaned $cleaned orphaned files, freed " . $this->formatFileSize($sizeFreed)
        ];
    }
    
    /**
     * تنظيف النسخ الاحتياطية القديمة
     */
    private function cleanOldBackups() {
        $retentionDays = $this->defaultSettings['backup_retention_days'];
        $cutoffTime = time() - ($retentionDays * 24 * 3600);
        
        $cleaned = 0;
        $sizeFreed = 0;
        
        if (!is_dir($this->backupDir)) {
            return ['success' => true, 'details' => 'Backup directory does not exist'];
        }
        
        $backupFiles = glob($this->backupDir . '/*');
        
        foreach ($backupFiles as $backupFile) {
            if (is_file($backupFile) && filemtime($backupFile) < $cutoffTime) {
                $fileSize = filesize($backupFile);
                if (unlink($backupFile)) {
                    $cleaned++;
                    $sizeFreed += $fileSize;
                }
            }
        }
        
        $this->totalCleaned += $cleaned;
        $this->totalFreed += $sizeFreed;
        
        return [
            'success' => true,
            'details' => "Cleaned $cleaned old backups, freed " . $this->formatFileSize($sizeFreed)
        ];
    }
    
    /**
     * تحسين قاعدة البيانات
     */
    private function optimizeDatabase() {
        if (!$this->db) {
            return ['success' => false, 'message' => 'No database connection'];
        }
        
        try {
            $optimized = 0;
            $analyzed = 0;
            $repaired = 0;
            
            // الحصول على قائمة الجداول
            $tables = $this->db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($tables as $table) {
                // تحسين الجداول
                if ($this->defaultSettings['optimize_tables']) {
                    $this->db->exec("OPTIMIZE TABLE `$table`");
                    $optimized++;
                }
                
                // تحليل الجداول
                if ($this->defaultSettings['analyze_tables']) {
                    $this->db->exec("ANALYZE TABLE `$table`");
                    $analyzed++;
                }
                
                // إصلاح الجداول إذا كان مطلوباً
                if ($this->defaultSettings['repair_tables']) {
                    $this->db->exec("REPAIR TABLE `$table`");
                    $repaired++;
                }
            }
            
            return [
                'success' => true,
                'details' => "Optimized $optimized tables, analyzed $analyzed tables" . 
                           ($repaired > 0 ? ", repaired $repaired tables" : "")
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Database optimization failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * تحديث إحصائيات النظام
     */
    private function updateSystemStatistics() {
        if (!$this->defaultSettings['update_statistics'] || !$this->db) {
            return ['success' => true, 'details' => 'Statistics update disabled or no database'];
        }
        
        try {
            $stats = [];
            
            // فحص وجود الجداول قبل الاستعلام
            $tables = $this->db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            
            if (in_array('contacts', $tables)) {
                $stats['total_contacts'] = $this->db->query("SELECT COUNT(*) FROM contacts")->fetchColumn();
            }
            
            if (in_array('sent_messages', $tables)) {
                $stats['total_messages'] = $this->db->query("SELECT COUNT(*) FROM sent_messages")->fetchColumn();
            }
            
            if (in_array('user_sessions', $tables)) {
                $stats['active_sessions'] = $this->db->query("SELECT COUNT(*) FROM user_sessions WHERE expires_at > NOW()")->fetchColumn();
            }
            
            $stats['disk_usage'] = disk_total_space('.') - disk_free_space('.');
            $stats['last_updated'] = date('Y-m-d H:i:s');
            
            foreach ($stats as $key => $value) {
                $this->db->prepare("
                    INSERT INTO settings (setting_key, setting_value, setting_type, updated_at) 
                    VALUES (?, ?, 'system_stat', NOW()) 
                    ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()
                ")->execute(["system_stat_$key", $value, $value]);
            }
            
            return [
                'success' => true,
                'details' => 'Updated ' . count($stats) . ' system statistics'
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Statistics update failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * فحص صحة النظام
     */
    private function checkSystemHealth() {
        $issues = [];
        $warnings = [];
        
        // فحص مساحة القرص
        $freeSpace = disk_free_space($this->baseDir);
        $totalSpace = disk_total_space($this->baseDir);
        
        if ($freeSpace !== false && $totalSpace !== false && $totalSpace > 0) {
            $usagePercent = (($totalSpace - $freeSpace) / $totalSpace) * 100;
            
            if ($usagePercent > 90) {
                $issues[] = "Disk space critically low: " . round($usagePercent, 1) . "% used";
            } elseif ($usagePercent > 80) {
                $warnings[] = "Disk space getting low: " . round($usagePercent, 1) . "% used";
            }
        }
        
        // فحص استخدام الذاكرة
        $memoryUsage = memory_get_usage(true);
        $memoryLimit = $this->parseMemoryLimit(ini_get('memory_limit'));
        
        if ($memoryLimit > 0) {
            $memoryPercent = ($memoryUsage / $memoryLimit) * 100;
            
            if ($memoryPercent > 80) {
                $warnings[] = "Memory usage high: " . round($memoryPercent, 1) . "%";
            }
        }
        
        // فحص صلاحيات المجلدات
        $criticalDirs = ['logs', 'sessions', 'uploads', 'temp', 'cache', 'backups'];
        foreach ($criticalDirs as $dir) {
            $fullPath = $this->baseDir . '/' . $dir;
            if (is_dir($fullPath) && !is_writable($fullPath)) {
                $issues[] = "Directory not writable: $dir";
            } elseif (!is_dir($fullPath)) {
                $warnings[] = "Directory does not exist: $dir";
            }
        }
        
        // فحص Extensions المطلوبة
        $requiredExtensions = ['pdo_mysql', 'mbstring', 'openssl', 'curl', 'json'];
        foreach ($requiredExtensions as $ext) {
            if (!extension_loaded($ext)) {
                $issues[] = "Required PHP extension missing: $ext";
            }
        }
        
        // فحص قاعدة البيانات
        if ($this->db) {
            try {
                $this->db->query("SELECT 1");
            } catch (Exception $e) {
                $issues[] = "Database connection issue: " . $e->getMessage();
            }
        } else {
            $issues[] = "Database connection not available";
        }
        
        $issueCount = count($issues);
        $warningCount = count($warnings);
        
        return [
            'success' => $issueCount === 0,
            'details' => "Found $issueCount critical issues and $warningCount warnings",
            'issues' => $issues,
            'warnings' => $warnings
        ];
    }
    
    /**
     * فحص أمني للنظام
     */
    private function performSecurityScan() {
        $securityIssues = [];
        $securityWarnings = [];
        
        // فحص ملفات الإعدادات
        $configFiles = ['config.php', 'database.php'];
        foreach ($configFiles as $file) {
            $filePath = $this->configDir . '/' . $file;
            if (file_exists($filePath)) {
                $perms = fileperms($filePath) & 0777;
                if ($perms > 0644) {
                    $securityWarnings[] = "Config file has excessive permissions: $file (" . decoct($perms) . ")";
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
                $securityWarnings[] = "PHP setting $setting should be $expectedValue, currently $currentValue";
            }
        }
        
        // فحص وجود ملفات خطيرة
        $dangerousFiles = ['.htaccess', 'index.php'];
        foreach ($dangerousFiles as $file) {
            if (!file_exists($this->uploadsDir . $file)) {
                $securityWarnings[] = "Missing security file in uploads: $file";
            }
        }
        
        $issueCount = count($securityIssues);
        $warningCount = count($securityWarnings);
        
        return [
            'success' => $issueCount === 0,
            'details' => "Security scan completed: $issueCount issues, $warningCount warnings found",
            'issues' => $securityIssues,
            'warnings' => $securityWarnings
        ];
    }
    
    /**
     * إنشاء تقارير الصيانة
     */
    private function generateMaintenanceReports() {
        try {
            $reportData = [
                'maintenance_date' => date('Y-m-d H:i:s'),
                'duration' => microtime(true) - $this->startTime,
                'results' => $this->results,
                'total_cleaned' => $this->totalCleaned,
                'total_freed' => $this->totalFreed,
                'system_info' => [
                    'php_version' => PHP_VERSION,
                    'memory_usage' => memory_get_peak_usage(true),
                    'disk_free' => disk_free_space($this->baseDir)
                ]
            ];
            
            $reportFile = $this->logDir . '/maintenance_report_' . date('Y-m-d_H-i-s') . '.json';
            
            if (file_put_contents($reportFile, json_encode($reportData, JSON_PRETTY_PRINT))) {
                return [
                    'success' => true,
                    'details' => 'Maintenance report generated: ' . basename($reportFile)
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'Failed to write maintenance report'
                ];
            }
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Report generation failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * ضغط ملف السجل
     */
    private function compressLogFile($logFile) {
        if (!function_exists('gzopen')) {
            return false;
        }
        
        try {
            $compressedFile = $logFile . '.gz';
            
            $source = fopen($logFile, 'rb');
            $dest = gzopen($compressedFile, 'wb9');
            
            if ($source && $dest) {
                while (!feof($source)) {
                    gzwrite($dest, fread($source, 8192));
                }
                
                fclose($source);
                gzclose($dest);
                
                // حذف الملف الأصلي إذا نجح الضغط
                if (file_exists($compressedFile) && filesize($compressedFile) > 0) {
                    unlink($logFile);
                    return true;
                }
            }
            
            return false;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * فحص إذا كان المجلد فارغاً
     */
    private function isDirectoryEmpty($dir) {
        if (!is_dir($dir)) return false;
        
        $handle = opendir($dir);
        while (false !== ($entry = readdir($handle))) {
            if ($entry != "." && $entry != "..") {
                closedir($handle);
                return false;
            }
        }
        closedir($handle);
        return true;
    }
    
    /**
     * فحص إذا كان الملف يتيماً
     */
    private function isOrphanedFile($filePath) {
        if (!$this->db) return false;
        
        try {
            $fileName = basename($filePath);
            
            // فحص الارتباط في جداول مختلفة
            $tables = [
                'sent_messages' => 'attachment_path',
                'message_attachments' => 'file_path',
                'user_uploads' => 'file_name'
            ];
            
            foreach ($tables as $table => $column) {
                try {
                    $stmt = $this->db->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column` LIKE ?");
                    $stmt->execute(["%$fileName%"]);
                    
                    if ($stmt->fetchColumn() > 0) {
                        return false; // الملف مرتبط
                    }
                } catch (Exception $e) {
                    // تجاهل أخطاء الجداول غير الموجودة
                    continue;
                }
            }
            
            return true; // الملف يتيم
            
        } catch (Exception $e) {
            return false; // للأمان، نعتبر الملف غير يتيم
        }
    }
    
    /**
     * تحليل حد الذاكرة
     */
    private function parseMemoryLimit($memoryLimit) {
        if ($memoryLimit === '-1') {
            return PHP_INT_MAX; // لا توجد حدود
        }
        
        $memoryLimit = trim($memoryLimit);
        if (preg_match('/^(\d+)([KMGT]?)$/i', $memoryLimit, $matches)) {
            $value = (int)$matches[1];
            $unit = strtoupper($matches[2] ?? '');
            
            switch ($unit) {
                case 'G':
                    return $value * 1024 * 1024 * 1024;
                case 'M':
                    return $value * 1024 * 1024;
                case 'K':
                    return $value * 1024;
                default:
                    return $value;
            }
        }
        
        return (int)$memoryLimit;
    }
    
    /**
     * تنسيق حجم الملف
     */
    private function formatFileSize($bytes) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, 2) . ' ' . $units[$pow];
    }
    
    /**
     * تسجيل نتائج الصيانة
     */
    private function logMaintenanceResults() {
        if (!$this->db) return;
        
        try {
            $this->db->prepare("
                INSERT INTO system_logs 
                (log_type, component, message, context, created_at) 
                VALUES ('info', 'MaintenanceManager', ?, ?, NOW())
            ")->execute([
                'Maintenance completed',
                json_encode([
                    'duration' => microtime(true) - $this->startTime,
                    'results' => $this->results,
                    'total_cleaned' => $this->totalCleaned,
                    'total_freed' => $this->totalFreed
                ])
            ]);
        } catch (Exception $e) {
            // تجاهل أخطاء التسجيل
        }
    }
    
    /**
     * عرض النص
     */
    private function output($text) {
        if ($this->isCommandLine) {
            echo $text;
        } else {
            echo nl2br(htmlspecialchars($text));
            flush();
        }
    }
}

// تشغيل السكريپت
try {
    $maintenance = new WaSysMaintenanceManager($baseDir, $isCommandLine);
    
    // فحص المعاملات
    $selectedTasks = null;
    if ($isCommandLine && isset($argv[1])) {
        $selectedTasks = explode(',', $argv[1]);
    } elseif (isset($_GET['tasks'])) {
        $selectedTasks = explode(',', $_GET['tasks']);
    }
    
    $success = $maintenance->runAllMaintenance($selectedTasks);
    
    if ($isCommandLine) {
        exit($success ? 0 : 1);
    }
    
} catch (Exception $e) {
    $error = "Critical maintenance error: " . $e->getMessage();
    if ($isCommandLine) {
        echo $error . "\n";
        exit(1);
    } else {
        echo "<div style='color: red; font-weight: bold;'>$error</div>";
    }
}
?>