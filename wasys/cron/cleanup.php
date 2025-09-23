<?php
/**
 * =====================================================
 * WaSys - System Cleanup Service
 * =====================================================
 * خدمة تنظيف النظام من الملفات والبيانات القديمة
 * يعمل يومياً لتنظيف السجلات والملفات المؤقتة والبيانات المنتهية الصلاحية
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

/**
 * فئة خدمة التنظيف
 */
class SystemCleanupService {
    private $db;
    private $startTime;
    private $cleanupStats = [
        'deleted_files' => 0,
        'deleted_logs' => 0,
        'deleted_sessions' => 0,
        'deleted_temp_files' => 0,
        'deleted_old_data' => 0,
        'freed_space_mb' => 0
    ];
    
    public function __construct() {
        global $pdo;
        $this->db = $pdo;
        $this->startTime = time();
        
        $this->logMessage('System Cleanup Service started');
    }
    
    /**
     * تشغيل خدمة التنظيف
     */
    public function run() {
        try {
            $this->logMessage('Starting comprehensive system cleanup...');
            
            // تنظيف السجلات القديمة
            $this->cleanupOldLogs();
            
            // تنظيف الملفات المؤقتة
            $this->cleanupTempFiles();
            
            // تنظيف الجلسات المنتهية الصلاحية
            $this->cleanupExpiredSessions();
            
            // تنظيف البيانات القديمة من قاعدة البيانات
            $this->cleanupOldDatabaseData();
            
            // تنظيف الملفات المرفوعة القديمة
            $this->cleanupOldUploads();
            
            // تنظيف ملفات الكاش القديمة
            $this->cleanupOldCache();
            
            // تنظيف النسخ الاحتياطية القديمة
            $this->cleanupOldBackups();
            
            // تحسين قاعدة البيانات
            $this->optimizeDatabase();
            
            // إنشاء تقرير التنظيف
            $this->generateCleanupReport();
            
            $this->logMessage('System cleanup completed successfully');
            return true;
            
        } catch (Exception $e) {
            $this->logError('Cleanup service failed: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تنظيف السجلات القديمة
     */
    private function cleanupOldLogs() {
        $this->logMessage('Cleaning up old log files...');
        
        try {
            $logRetentionDays = LOG_RETENTION_DAYS;
            $cutoffTime = time() - ($logRetentionDays * 24 * 3600);
            $deletedCount = 0;
            $freedSpace = 0;
            
            // تنظيف ملفات السجل في مجلد logs
            if (is_dir(LOG_DIR)) {
                $logFiles = glob(LOG_DIR . '*.log*');
                
                foreach ($logFiles as $logFile) {
                    if (is_file($logFile) && filemtime($logFile) < $cutoffTime) {
                        $fileSize = filesize($logFile);
                        
                        if (unlink($logFile)) {
                            $deletedCount++;
                            $freedSpace += $fileSize;
                            $this->logMessage("Deleted old log file: " . basename($logFile));
                        }
                    }
                }
            }
            
            // تدوير السجلات الكبيرة
            $this->rotateOversizedLogs();
            
            $this->cleanupStats['deleted_logs'] = $deletedCount;
            $this->cleanupStats['freed_space_mb'] += round($freedSpace / (1024**2), 2);
            
            $this->logMessage("Log cleanup completed: {$deletedCount} files deleted, " . 
                             round($freedSpace / (1024**2), 2) . "MB freed");
            
        } catch (Exception $e) {
            $this->logError('Log cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تدوير السجلات الكبيرة
     */
    private function rotateOversizedLogs() {
        $maxLogSize = MAX_LOG_FILE_SIZE;
        $logFiles = glob(LOG_DIR . '*.log');
        
        foreach ($logFiles as $logFile) {
            if (is_file($logFile) && filesize($logFile) > $maxLogSize) {
                $timestamp = date('Y-m-d_H-i-s');
                $rotatedFile = $logFile . '.' . $timestamp;
                
                if (rename($logFile, $rotatedFile)) {
                    // ضغط الملف المدور
                    if (function_exists('gzencode')) {
                        $content = file_get_contents($rotatedFile);
                        if ($content !== false) {
                            file_put_contents($rotatedFile . '.gz', gzencode($content));
                            unlink($rotatedFile);
                        }
                    }
                    
                    $this->logMessage("Rotated oversized log: " . basename($logFile));
                }
            }
        }
    }
    
    /**
     * تنظيف الملفات المؤقتة
     */
    private function cleanupTempFiles() {
        $this->logMessage('Cleaning up temporary files...');
        
        try {
            $tempDirectories = [
                TEMP_DIR,
                SESSION_DIR . 'temp/',
                WHATSAPP_SESSION_PATH . 'temp/',
                UPLOAD_DIR . 'temp/'
            ];
            
            $deletedCount = 0;
            $freedSpace = 0;
            
            foreach ($tempDirectories as $tempDir) {
                if (is_dir($tempDir)) {
                    $tempFiles = glob($tempDir . '*');
                    
                    foreach ($tempFiles as $tempFile) {
                        if (is_file($tempFile)) {
                            $fileAge = time() - filemtime($tempFile);
                            
                            // حذف الملفات الأقدم من ساعة واحدة
                            if ($fileAge > 3600) {
                                $fileSize = filesize($tempFile);
                                
                                if (unlink($tempFile)) {
                                    $deletedCount++;
                                    $freedSpace += $fileSize;
                                }
                            }
                        }
                    }
                }
            }
            
            $this->cleanupStats['deleted_temp_files'] = $deletedCount;
            $this->cleanupStats['freed_space_mb'] += round($freedSpace / (1024**2), 2);
            
            $this->logMessage("Temp files cleanup completed: {$deletedCount} files deleted, " . 
                             round($freedSpace / (1024**2), 2) . "MB freed");
            
        } catch (Exception $e) {
            $this->logError('Temp files cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف الجلسات المنتهية الصلاحية
     */
    private function cleanupExpiredSessions() {
        $this->logMessage('Cleaning up expired sessions...');
        
        try {
            $deletedCount = 0;
            $freedSpace = 0;
            
            // تنظيف ملفات الجلسات من النظام
            $sessionPath = session_save_path() ?: SESSION_DIR . 'user/';
            
            if (is_dir($sessionPath)) {
                $sessionFiles = glob($sessionPath . 'sess_*');
                
                foreach ($sessionFiles as $sessionFile) {
                    if (is_file($sessionFile)) {
                        $fileAge = time() - filemtime($sessionFile);
                        
                        // حذف الجلسات الأقدم من timeout
                        if ($fileAge > SESSION_TIMEOUT) {
                            $fileSize = filesize($sessionFile);
                            
                            if (unlink($sessionFile)) {
                                $deletedCount++;
                                $freedSpace += $fileSize;
                            }
                        }
                    }
                }
            }
            
            // تنظيف جلسات قاعدة البيانات
            if ($this->db) {
                $stmt = $this->db->prepare("
                    DELETE FROM user_sessions 
                    WHERE expires_at < NOW() 
                    OR last_activity < DATE_SUB(NOW(), INTERVAL ? SECOND)
                ");
                $stmt->execute([SESSION_TIMEOUT]);
                $dbDeletedCount = $stmt->rowCount();
                
                $this->logMessage("Deleted {$dbDeletedCount} expired sessions from database");
            }
            
            $this->cleanupStats['deleted_sessions'] = $deletedCount;
            $this->cleanupStats['freed_space_mb'] += round($freedSpace / (1024**2), 2);
            
            $this->logMessage("Session cleanup completed: {$deletedCount} files deleted");
            
        } catch (Exception $e) {
            $this->logError('Session cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف البيانات القديمة من قاعدة البيانات
     */
    private function cleanupOldDatabaseData() {
        $this->logMessage('Cleaning up old database data...');
        
        if (!$this->db) {
            $this->logMessage('Database not available for cleanup', 'WARNING');
            return;
        }
        
        try {
            $deletedRecords = 0;
            
            // تنظيف سجلات النشاط القديمة (أكثر من 90 يوم)
            $stmt = $this->db->prepare("
                DELETE FROM activity_log 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)
            ");
            $stmt->execute();
            $deletedRecords += $stmt->rowCount();
            
            // تنظيف سجلات النظام القديمة
            $stmt = $this->db->prepare("
                DELETE FROM system_logs 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([LOG_RETENTION_DAYS]);
            $deletedRecords += $stmt->rowCount();
            
            // تنظيف الرسائل المحذوفة القديمة (أكثر من 30 يوم)
            $stmt = $this->db->prepare("
                DELETE FROM sent_messages 
                WHERE is_deleted = 1 
                AND deleted_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
            ");
            $stmt->execute();
            $deletedRecords += $stmt->rowCount();
            
            // تنظيف الرسائل المجدولة المكتملة والقديمة
            $stmt = $this->db->prepare("
                DELETE FROM scheduled_messages 
                WHERE status IN ('sent', 'failed', 'canceled') 
                AND updated_at < DATE_SUB(NOW(), INTERVAL 14 DAY)
            ");
            $stmt->execute();
            $deletedRecords += $stmt->rowCount();
            
            // تنظيف الإحصائيات القديمة جداً (أكثر من سنة)
            $stmt = $this->db->prepare("
                DELETE FROM daily_stats 
                WHERE date < DATE_SUB(CURDATE(), INTERVAL 365 DAY)
            ");
            $stmt->execute();
            $deletedRecords += $stmt->rowCount();
            
            // تنظيف جلسات الواتساب القديمة المنقطعة
            $stmt = $this->db->prepare("
                UPDATE whatsapp_sessions 
                SET session_data = NULL, qr_code = NULL 
                WHERE is_connected = 0 
                AND last_seen < DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $stmt->execute();
            
            $this->cleanupStats['deleted_old_data'] = $deletedRecords;
            
            $this->logMessage("Database cleanup completed: {$deletedRecords} records deleted");
            
        } catch (Exception $e) {
            $this->logError('Database cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف الملفات المرفوعة القديمة
     */
    private function cleanupOldUploads() {
        $this->logMessage('Cleaning up old uploaded files...');
        
        try {
            $uploadDirs = [
                UPLOAD_DIR . 'temp/',
                UPLOAD_DIR . 'documents/',
                UPLOAD_DIR . 'images/'
            ];
            
            $deletedCount = 0;
            $freedSpace = 0;
            
            foreach ($uploadDirs as $uploadDir) {
                if (is_dir($uploadDir)) {
                    $files = glob($uploadDir . '*');
                    
                    foreach ($files as $file) {
                        if (is_file($file)) {
                            $fileAge = time() - filemtime($file);
                            
                            // حذف الملفات المؤقتة الأقدم من 24 ساعة
                            if (strpos($uploadDir, 'temp') !== false && $fileAge > 86400) {
                                $fileSize = filesize($file);
                                
                                if (unlink($file)) {
                                    $deletedCount++;
                                    $freedSpace += $fileSize;
                                }
                            }
                            // حذف الملفات العادية الأقدم من 30 يوم والتي لا ترتبط بسجلات
                            elseif ($fileAge > (30 * 24 * 3600)) {
                                // التحقق من عدم ارتباط الملف بسجلات في قاعدة البيانات
                                if ($this->isOrphanedFile($file)) {
                                    $fileSize = filesize($file);
                                    
                                    if (unlink($file)) {
                                        $deletedCount++;
                                        $freedSpace += $fileSize;
                                    }
                                }
                            }
                        }
                    }
                }
            }
            
            $this->cleanupStats['freed_space_mb'] += round($freedSpace / (1024**2), 2);
            
            $this->logMessage("Upload cleanup completed: {$deletedCount} files deleted, " . 
                             round($freedSpace / (1024**2), 2) . "MB freed");
            
        } catch (Exception $e) {
            $this->logError('Upload cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * التحقق من كون الملف غير مرتبط بسجلات
     */
    private function isOrphanedFile($filePath) {
        if (!$this->db) return true;
        
        try {
            $fileName = basename($filePath);
            
            // فحص ارتباط الملف بجدول المرفقات
            $stmt = $this->db->prepare("
                SELECT COUNT(*) as count 
                FROM message_attachments 
                WHERE file_name = ? OR file_path LIKE ?
            ");
            $stmt->execute([$fileName, "%{$fileName}%"]);
            $count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
            
            return $count == 0;
            
        } catch (Exception $e) {
            // في حالة الخطأ، نعتبر الملف غير يتيم للأمان
            return false;
        }
    }
    
    /**
     * تنظيف ملفات الكاش القديمة
     */
    private function cleanupOldCache() {
        $this->logMessage('Cleaning up old cache files...');
        
        try {
            if (!is_dir(CACHE_DIR)) {
                return;
            }
            
            $cacheFiles = glob(CACHE_DIR . '*');
            $deletedCount = 0;
            $freedSpace = 0;
            
            foreach ($cacheFiles as $cacheFile) {
                if (is_file($cacheFile)) {
                    $fileAge = time() - filemtime($cacheFile);
                    
                    // حذف ملفات الكاش الأقدم من TTL الافتراضي
                    if ($fileAge > CACHE_DEFAULT_TTL) {
                        $fileSize = filesize($cacheFile);
                        
                        if (unlink($cacheFile)) {
                            $deletedCount++;
                            $freedSpace += $fileSize;
                        }
                    }
                }
            }
            
            $this->cleanupStats['freed_space_mb'] += round($freedSpace / (1024**2), 2);
            
            $this->logMessage("Cache cleanup completed: {$deletedCount} files deleted");
            
        } catch (Exception $e) {
            $this->logError('Cache cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف النسخ الاحتياطية القديمة
     */
    private function cleanupOldBackups() {
        $this->logMessage('Cleaning up old backup files...');
        
        try {
            if (!is_dir(BACKUP_DIR)) {
                return;
            }
            
            $backupFiles = glob(BACKUP_DIR . 'backup_*.{sql,gz,zip}', GLOB_BRACE);
            $retentionDays = BACKUP_RETENTION_DAYS;
            $cutoffTime = time() - ($retentionDays * 24 * 3600);
            
            $deletedCount = 0;
            $freedSpace = 0;
            
            foreach ($backupFiles as $backupFile) {
                if (is_file($backupFile) && filemtime($backupFile) < $cutoffTime) {
                    $fileSize = filesize($backupFile);
                    
                    if (unlink($backupFile)) {
                        $deletedCount++;
                        $freedSpace += $fileSize;
                        $this->logMessage("Deleted old backup: " . basename($backupFile));
                    }
                }
            }
            
            $this->cleanupStats['freed_space_mb'] += round($freedSpace / (1024**2), 2);
            
            $this->logMessage("Backup cleanup completed: {$deletedCount} files deleted, " . 
                             round($freedSpace / (1024**2), 2) . "MB freed");
            
        } catch (Exception $e) {
            $this->logError('Backup cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تحسين قاعدة البيانات
     */
    private function optimizeDatabase() {
        $this->logMessage('Optimizing database tables...');
        
        if (!$this->db) {
            $this->logMessage('Database not available for optimization', 'WARNING');
            return;
        }
        
        try {
            // الحصول على قائمة الجداول
            $stmt = $this->db->query("SHOW TABLES");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $optimizedTables = 0;
            
            foreach ($tables as $table) {
                try {
                    // تحسين الجدول
                    $this->db->exec("OPTIMIZE TABLE `$table`");
                    $optimizedTables++;
                    
                    // تحليل الجدول
                    $this->db->exec("ANALYZE TABLE `$table`");
                    
                } catch (Exception $e) {
                    $this->logMessage("Failed to optimize table $table: " . $e->getMessage(), 'WARNING');
                }
            }
            
            $this->logMessage("Database optimization completed: {$optimizedTables} tables optimized");
            
        } catch (Exception $e) {
            $this->logError('Database optimization failed: ' . $e->getMessage());
        }
    }
    
    /**
     * إنشاء تقرير التنظيف
     */
    private function generateCleanupReport() {
        $executionTime = time() - $this->startTime;
        
        $report = [
            'timestamp' => date('Y-m-d H:i:s'),
            'execution_time_seconds' => $executionTime,
            'statistics' => $this->cleanupStats,
            'summary' => [
                'total_files_deleted' => $this->cleanupStats['deleted_files'] + 
                                       $this->cleanupStats['deleted_logs'] + 
                                       $this->cleanupStats['deleted_temp_files'],
                'total_space_freed_mb' => $this->cleanupStats['freed_space_mb'],
                'database_records_deleted' => $this->cleanupStats['deleted_old_data'],
                'sessions_cleaned' => $this->cleanupStats['deleted_sessions']
            ]
        ];
        
        try {
            // حفظ التقرير في قاعدة البيانات
            if ($this->db) {
                $stmt = $this->db->prepare("
                    INSERT INTO system_logs 
                    (log_type, component, message, context, created_at) 
                    VALUES ('info', 'cleanup_service', 'System cleanup completed', ?, NOW())
                ");
                $stmt->execute([json_encode($report)]);
            }
            
            // حفظ التقرير في ملف
            $reportFile = LOG_DIR . 'cleanup_report_' . date('Y-m-d') . '.json';
            file_put_contents($reportFile, json_encode($report, JSON_PRETTY_PRINT));
            
            // طباعة ملخص التقرير
            $this->logMessage("=== CLEANUP SUMMARY ===");
            $this->logMessage("Execution time: {$executionTime} seconds");
            $this->logMessage("Files deleted: " . $report['summary']['total_files_deleted']);
            $this->logMessage("Space freed: {$report['summary']['total_space_freed_mb']} MB");
            $this->logMessage("Database records deleted: {$report['summary']['database_records_deleted']}");
            $this->logMessage("Sessions cleaned: {$report['summary']['sessions_cleaned']}");
            $this->logMessage("=====================");
            
        } catch (Exception $e) {
            $this->logError('Failed to generate cleanup report: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف ملفات الواتساب المؤقتة
     */
    private function cleanupWhatsAppTempFiles() {
        $this->logMessage('Cleaning up WhatsApp temporary files...');
        
        try {
            $whatsappDirs = [
                WHATSAPP_SESSION_PATH . 'temp/',
                WHATSAPP_SESSION_PATH . 'incoming/',
                WHATSAPP_SESSION_PATH . 'requests/',
                WHATSAPP_SESSION_PATH . 'responses/'
            ];
            
            $deletedCount = 0;
            $freedSpace = 0;
            
            foreach ($whatsappDirs as $dir) {
                if (is_dir($dir)) {
                    $files = glob($dir . '*');
                    
                    foreach ($files as $file) {
                        if (is_file($file)) {
                            $fileAge = time() - filemtime($file);
                            
                            // حذف الملفات الأقدم من 24 ساعة
                            if ($fileAge > 86400) {
                                $fileSize = filesize($file);
                                
                                if (unlink($file)) {
                                    $deletedCount++;
                                    $freedSpace += $fileSize;
                                }
                            }
                        }
                    }
                }
            }
            
            $this->cleanupStats['freed_space_mb'] += round($freedSpace / (1024**2), 2);
            
            $this->logMessage("WhatsApp temp cleanup completed: {$deletedCount} files deleted");
            
        } catch (Exception $e) {
            $this->logError('WhatsApp temp cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تنظيف متقدم للذاكرة
     */
    private function performMemoryCleanup() {
        $this->logMessage('Performing memory cleanup...');
        
        try {
            // تنظيف متغيرات PHP
            if (function_exists('gc_collect_cycles')) {
                $cycles = gc_collect_cycles();
                if ($cycles > 0) {
                    $this->logMessage("Garbage collector freed {$cycles} cycles");
                }
            }
            
            // تفريغ buffers
            if (function_exists('opcache_reset')) {
                opcache_reset();
                $this->logMessage("OPcache reset completed");
            }
            
            // إعادة تعيين حدود الذاكرة إذا لزم الأمر
            $memoryUsage = memory_get_usage(true);
            $memoryLimit = $this->parseMemoryLimit(ini_get('memory_limit'));
            
            if ($memoryUsage > ($memoryLimit * 0.8)) {
                $this->logMessage("High memory usage detected: " . 
                                round($memoryUsage / (1024**2), 2) . "MB", 'WARNING');
            }
            
        } catch (Exception $e) {
            $this->logError('Memory cleanup failed: ' . $e->getMessage());
        }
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
     * تنظيف الملفات المؤقتة للنظام
     */
    private function cleanupSystemTempFiles() {
        $this->logMessage('Cleaning up system temporary files...');
        
        try {
            $systemTempDirs = [
                sys_get_temp_dir() . '/wasys_*',
                '/tmp/wasys_*',
                '/var/tmp/wasys_*'
            ];
            
            $deletedCount = 0;
            
            foreach ($systemTempDirs as $pattern) {
                $files = glob($pattern);
                
                foreach ($files as $file) {
                    if (is_file($file)) {
                        $fileAge = time() - filemtime($file);
                        
                        if ($fileAge > 3600) { // ساعة واحدة
                            if (unlink($file)) {
                                $deletedCount++;
                            }
                        }
                    }
                }
            }
            
            if ($deletedCount > 0) {
                $this->logMessage("System temp cleanup: {$deletedCount} files deleted");
            }
            
        } catch (Exception $e) {
            $this->logError('System temp cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * تسجيل رسالة
     */
    private function logMessage($message, $level = 'INFO') {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] [$level] CLEANUP: $message" . PHP_EOL;
        
        // الطباعة في CLI
        if (php_sapi_name() === 'cli') {
            echo $logMessage;
        }
        
        // تسجيل في الملف
        if (function_exists('logMessage')) {
            logMessage($message, $level, 'cleanup');
        } else {
            error_log($logMessage, 3, LOG_DIR . 'cleanup.log');
        }
    }
    
    /**
     * تسجيل خطأ
     */
    private function logError($message) {
        $this->logMessage($message, 'ERROR');
        
        if (function_exists('logError')) {
            logError($message, 'cleanup_error.log');
        }
    }
}

// تشغيل خدمة التنظيف
try {
    $cleanupService = new SystemCleanupService();
    $result = $cleanupService->run();
    
    if (php_sapi_name() === 'cli') {
        exit($result ? 0 : 1);
    }
    
} catch (Exception $e) {
    $errorMsg = 'Critical error in cleanup service: ' . $e->getMessage();
    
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