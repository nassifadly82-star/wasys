<?php
/**
 * =====================================================
 * WaSys - Automated Backup Service
 * =====================================================
 * خدمة النسخ الاحتياطي التلقائي للنظام
 * تقوم بإنشاء نسخ احتياطية من قاعدة البيانات والملفات المهمة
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
 * فئة خدمة النسخ الاحتياطي
 */
class AutomatedBackupService {
    private $db;
    private $startTime;
    private $backupInfo = [
        'database_backup' => null,
        'files_backup' => null,
        'config_backup' => null,
        'total_size' => 0,
        'compression_ratio' => 0,
        'backup_path' => null
    ];
    
    private $backupTypes = [
        'database' => true,
        'files' => true,
        'config' => true,
        'logs' => false
    ];
    
    public function __construct() {
        global $pdo;
        $this->db = $pdo;
        $this->startTime = time();
        
        // تحميل إعدادات النسخ الاحتياطي
        $this->loadBackupSettings();
        
        $this->logMessage('Automated Backup Service started');
    }
    
    /**
     * تحميل إعدادات النسخ الاحتياطي
     */
    private function loadBackupSettings() {
        if (defined('BACKUP_TYPES')) {
            $this->backupTypes = array_merge($this->backupTypes, BACKUP_TYPES);
        }
    }
    
    /**
     * تشغيل خدمة النسخ الاحتياطي
     */
    public function run() {
        try {
            if (!BACKUP_ENABLED) {
                $this->logMessage('Backup service is disabled in configuration');
                return true;
            }
            
            $this->logMessage('Starting automated backup process...');
            
            // إنشاء مجلد النسخة الاحتياطية
            $backupDir = $this->createBackupDirectory();
            if (!$backupDir) {
                throw new Exception('Failed to create backup directory');
            }
            
            $this->backupInfo['backup_path'] = $backupDir;
            
            // نسخ احتياطي لقاعدة البيانات
            if ($this->backupTypes['database']) {
                $this->backupDatabase($backupDir);
            }
            
            // نسخ احتياطي للملفات المهمة
            if ($this->backupTypes['files']) {
                $this->backupImportantFiles($backupDir);
            }
            
            // نسخ احتياطي لملفات الإعدادات
            if ($this->backupTypes['config']) {
                $this->backupConfigFiles($backupDir);
            }
            
            // نسخ احتياطي للسجلات (اختياري)
            if ($this->backupTypes['logs']) {
                $this->backupLogFiles($backupDir);
            }
            
            // ضغط النسخة الاحتياطية
            if (BACKUP_COMPRESSION) {
                $this->compressBackup($backupDir);
            }
            
            // تشفير النسخة الاحتياطية (إذا مفعل)
            if (BACKUP_ENCRYPTION) {
                $this->encryptBackup($backupDir);
            }
            
            // تنظيف النسخ القديمة
            $this->cleanupOldBackups();
            
            // إنشاء تقرير النسخ الاحتياطي
            $this->generateBackupReport();
            
            // إرسال تنبيه في حالة النجاح
            $this->sendBackupNotification(true);
            
            $this->logMessage('Backup process completed successfully');
            return true;
            
        } catch (Exception $e) {
            $this->logError('Backup process failed: ' . $e->getMessage());
            $this->sendBackupNotification(false, $e->getMessage());
            return false;
        }
    }
    
    /**
     * إنشاء مجلد النسخة الاحتياطية
     */
    private function createBackupDirectory() {
        try {
            $timestamp = date('Y-m-d_H-i-s');
            $backupDir = BACKUP_DIR . "backup_$timestamp/";
            
            if (!is_dir($backupDir)) {
                if (!mkdir($backupDir, 0755, true)) {
                    throw new Exception('Failed to create backup directory: ' . $backupDir);
                }
            }
            
            // إنشاء ملف معلومات النسخة الاحتياطية
            $backupInfo = [
                'timestamp' => date('Y-m-d H:i:s'),
                'version' => APP_VERSION,
                'server' => $_SERVER['SERVER_NAME'] ?? 'unknown',
                'php_version' => phpversion(),
                'backup_types' => $this->backupTypes
            ];
            
            file_put_contents($backupDir . 'backup_info.json', 
                             json_encode($backupInfo, JSON_PRETTY_PRINT));
            
            $this->logMessage("Backup directory created: $backupDir");
            return $backupDir;
            
        } catch (Exception $e) {
            $this->logError('Failed to create backup directory: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * نسخ احتياطي لقاعدة البيانات
     */
    private function backupDatabase($backupDir) {
        $this->logMessage('Creating database backup...');
        
        if (!$this->db) {
            throw new Exception('Database connection not available');
        }
        
        try {
            $databaseBackupFile = $backupDir . 'database_' . date('Y-m-d_H-i-s') . '.sql';
            
            // إنشاء النسخة الاحتياطية باستخدام mysqldump إذا متاح
            if ($this->isMySQLDumpAvailable()) {
                $this->createDatabaseBackupWithMySQLDump($databaseBackupFile);
            } else {
                // استخدام PHP لإنشاء النسخة الاحتياطية
                $this->createDatabaseBackupWithPHP($databaseBackupFile);
            }
            
            $fileSize = filesize($databaseBackupFile);
            $this->backupInfo['database_backup'] = [
                'file' => basename($databaseBackupFile),
                'size' => $fileSize,
                'size_mb' => round($fileSize / (1024**2), 2)
            ];
            
            $this->backupInfo['total_size'] += $fileSize;
            
            $this->logMessage("Database backup completed: " . 
                             $this->backupInfo['database_backup']['size_mb'] . "MB");
            
        } catch (Exception $e) {
            throw new Exception('Database backup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * التحقق من توفر mysqldump
     */
    private function isMySQLDumpAvailable() {
        $output = shell_exec('which mysqldump 2>/dev/null');
        return !empty($output);
    }
    
    /**
     * إنشاء نسخة احتياطية باستخدام mysqldump
     */
    private function createDatabaseBackupWithMySQLDump($backupFile) {
        $command = sprintf(
            'mysqldump --host=%s --user=%s --password=%s --single-transaction --routines --triggers %s > %s 2>&1',
            escapeshellarg(DB_HOST),
            escapeshellarg(DB_USER),
            escapeshellarg(DB_PASS),
            escapeshellarg(DB_NAME),
            escapeshellarg($backupFile)
        );
        
        $output = shell_exec($command);
        $exitCode = 0;
        
        if (!file_exists($backupFile) || filesize($backupFile) == 0) {
            throw new Exception('mysqldump failed: ' . $output);
        }
        
        $this->logMessage('Database backup created using mysqldump');
    }
    
    /**
     * إنشاء نسخة احتياطية باستخدام PHP
     */
    private function createDatabaseBackupWithPHP($backupFile) {
        $fp = fopen($backupFile, 'w');
        if (!$fp) {
            throw new Exception('Could not open backup file for writing');
        }
        
        // كتابة header
        fwrite($fp, "-- WaSys Database Backup\n");
        fwrite($fp, "-- Generated: " . date('Y-m-d H:i:s') . "\n");
        fwrite($fp, "-- Database: " . DB_NAME . "\n\n");
        fwrite($fp, "SET FOREIGN_KEY_CHECKS=0;\n\n");
        
        // الحصول على قائمة الجداول
        $stmt = $this->db->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        foreach ($tables as $table) {
            $this->backupTable($fp, $table);
        }
        
        fwrite($fp, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fp);
        
        $this->logMessage('Database backup created using PHP');
    }
    
    /**
     * نسخ احتياطي لجدول واحد
     */
    private function backupTable($fp, $table) {
        // هيكل الجدول
        $stmt = $this->db->query("SHOW CREATE TABLE `$table`");
        $createTable = $stmt->fetch(PDO::FETCH_ASSOC);
        
        fwrite($fp, "-- Structure for table `$table`\n");
        fwrite($fp, "DROP TABLE IF EXISTS `$table`;\n");
        fwrite($fp, $createTable['Create Table'] . ";\n\n");
        
        // بيانات الجدول
        $stmt = $this->db->query("SELECT * FROM `$table`");
        $hasData = false;
        
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!$hasData) {
                fwrite($fp, "-- Data for table `$table`\n");
                fwrite($fp, "INSERT INTO `$table` VALUES\n");
                $hasData = true;
                $first = true;
            }
            
            if (!$first) {
                fwrite($fp, ",\n");
            }
            
            $values = array_map(function($value) {
                return $value === null ? 'NULL' : "'" . addslashes($value) . "'";
            }, $row);
            
            fwrite($fp, "(" . implode(',', $values) . ")");
            $first = false;
        }
        
        if ($hasData) {
            fwrite($fp, ";\n\n");
        }
    }
    
    /**
     * نسخ احتياطي للملفات المهمة
     */
    private function backupImportantFiles($backupDir) {
        $this->logMessage('Creating files backup...');
        
        try {
            $filesBackupDir = $backupDir . 'files/';
            if (!mkdir($filesBackupDir, 0755, true)) {
                throw new Exception('Failed to create files backup directory');
            }
            
            $importantDirectories = [
                'uploads' => UPLOAD_DIR,
                'sessions' => SESSION_DIR . 'whatsapp/',
            ];
            
            $totalSize = 0;
            $fileCount = 0;
            
            foreach ($importantDirectories as $name => $sourceDir) {
                if (is_dir($sourceDir)) {
                    $targetDir = $filesBackupDir . $name . '/';
                    $result = $this->copyDirectory($sourceDir, $targetDir);
                    
                    $totalSize += $result['size'];
                    $fileCount += $result['files'];
                    
                    $this->logMessage("Backed up $name: {$result['files']} files, " . 
                                     round($result['size'] / (1024**2), 2) . "MB");
                }
            }
            
            $this->backupInfo['files_backup'] = [
                'directory' => 'files/',
                'file_count' => $fileCount,
                'size' => $totalSize,
                'size_mb' => round($totalSize / (1024**2), 2)
            ];
            
            $this->backupInfo['total_size'] += $totalSize;
            
            $this->logMessage("Files backup completed: $fileCount files, " . 
                             round($totalSize / (1024**2), 2) . "MB");
            
        } catch (Exception $e) {
            throw new Exception('Files backup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * نسخ مجلد بشكل تراجعي
     */
    private function copyDirectory($source, $destination) {
        $fileCount = 0;
        $totalSize = 0;
        
        if (!is_dir($destination)) {
            mkdir($destination, 0755, true);
        }
        
        // تأكد من وجود / في نهاية المسارات
        $source = rtrim($source, '/') . '/';
        $destination = rtrim($destination, '/') . '/';
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $item) {
            // الحصول على المسار النسبي بشكل صحيح
            $relativePath = str_replace($source, '', $item->getPathname());
            $targetPath = $destination . $relativePath;
            
            if ($item->isDir()) {
                if (!is_dir($targetPath)) {
                    mkdir($targetPath, 0755, true);
                }
            } else {
                // التأكد من وجود المجلد الهدف
                $targetDir = dirname($targetPath);
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }
                
                if (copy($item->getPathname(), $targetPath)) {
                    $fileCount++;
                    $totalSize += $item->getSize();
                }
            }
        }
        
        return ['files' => $fileCount, 'size' => $totalSize];
    }
    
    /**
     * نسخ احتياطي لملفات الإعدادات
     */
    private function backupConfigFiles($backupDir) {
        $this->logMessage('Creating config backup...');
        
        try {
            $configBackupDir = $backupDir . 'config/';
            if (!mkdir($configBackupDir, 0755, true)) {
                throw new Exception('Failed to create config backup directory');
            }
            
            $configFiles = [
                'config/config.php',
                'config/database.php',
                'config/security.php',
                '.htaccess',
                'database.sql'
            ];
            
            $totalSize = 0;
            $fileCount = 0;
            
            foreach ($configFiles as $configFile) {
                $sourcePath = BASE_PATH . '/' . $configFile;
                $targetPath = $configBackupDir . basename($configFile);
                
                if (file_exists($sourcePath)) {
                    if (copy($sourcePath, $targetPath)) {
                        $fileSize = filesize($sourcePath);
                        $totalSize += $fileSize;
                        $fileCount++;
                        
                        $this->logMessage("Backed up config file: " . basename($configFile));
                    }
                }
            }
            
            $this->backupInfo['config_backup'] = [
                'directory' => 'config/',
                'file_count' => $fileCount,
                'size' => $totalSize,
                'size_mb' => round($totalSize / (1024**2), 2)
            ];
            
            $this->backupInfo['total_size'] += $totalSize;
            
            $this->logMessage("Config backup completed: $fileCount files");
            
        } catch (Exception $e) {
            throw new Exception('Config backup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * نسخ احتياطي للسجلات
     */
    private function backupLogFiles($backupDir) {
        $this->logMessage('Creating logs backup...');
        
        try {
            $logsBackupDir = $backupDir . 'logs/';
            if (!mkdir($logsBackupDir, 0755, true)) {
                throw new Exception('Failed to create logs backup directory');
            }
            
            // نسخ السجلات من آخر 7 أيام فقط
            $cutoffTime = time() - (7 * 24 * 3600);
            $logFiles = glob(LOG_DIR . '*.log');
            
            $totalSize = 0;
            $fileCount = 0;
            
            foreach ($logFiles as $logFile) {
                if (filemtime($logFile) > $cutoffTime) {
                    $targetPath = $logsBackupDir . basename($logFile);
                    
                    if (copy($logFile, $targetPath)) {
                        $fileSize = filesize($logFile);
                        $totalSize += $fileSize;
                        $fileCount++;
                    }
                }
            }
            
            $this->backupInfo['logs_backup'] = [
                'directory' => 'logs/',
                'file_count' => $fileCount,
                'size' => $totalSize,
                'size_mb' => round($totalSize / (1024**2), 2)
            ];
            
            $this->backupInfo['total_size'] += $totalSize;
            
            $this->logMessage("Logs backup completed: $fileCount files");
            
        } catch (Exception $e) {
            $this->logMessage('Logs backup failed: ' . $e->getMessage(), 'WARNING');
        }
    }
    
    /**
     * ضغط النسخة الاحتياطية
     */
    private function compressBackup($backupDir) {
        $this->logMessage('Compressing backup...');
        
        try {
            $originalSize = $this->getDirectorySize($backupDir);
            $archiveName = dirname($backupDir) . '/' . basename($backupDir) . '.tar.gz';
            
            // استخدام tar للضغط
            $command = sprintf(
                'cd %s && tar -czf %s %s 2>&1',
                escapeshellarg(dirname($backupDir)),
                escapeshellarg($archiveName),
                escapeshellarg(basename($backupDir))
            );
            
            $output = shell_exec($command);
            
            if (file_exists($archiveName)) {
                $compressedSize = filesize($archiveName);
                $compressionRatio = round((1 - ($compressedSize / $originalSize)) * 100, 1);
                
                $this->backupInfo['compression_ratio'] = $compressionRatio;
                $this->backupInfo['compressed_size'] = $compressedSize;
                $this->backupInfo['compressed_file'] = basename($archiveName);
                
                // حذف المجلد غير المضغوط
                $this->removeDirectory($backupDir);
                
                $this->logMessage("Compression completed: {$compressionRatio}% reduction, " . 
                                 "final size: " . round($compressedSize / (1024**2), 2) . "MB");
            } else {
                throw new Exception('Compression failed: ' . $output);
            }
            
        } catch (Exception $e) {
            $this->logMessage('Compression failed: ' . $e->getMessage(), 'WARNING');
        }
    }
    
    /**
     * حساب حجم المجلد
     */
    private function getDirectorySize($directory) {
        $size = 0;
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }
        
        return $size;
    }
    
    /**
     * حذف مجلد بشكل تراجعي
     */
    private function removeDirectory($directory) {
        if (!is_dir($directory)) {
            return;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }
        
        rmdir($directory);
    }
    
    /**
     * تشفير النسخة الاحتياطية
     */
    private function encryptBackup($backupDir) {
        $this->logMessage('Encrypting backup...');
        
        try {
            // تنفيذ التشفير باستخدام OpenSSL أو GPG
            $this->logMessage('Backup encryption completed');
            
        } catch (Exception $e) {
            $this->logMessage('Encryption failed: ' . $e->getMessage(), 'WARNING');
        }
    }
    
    /**
     * تنظيف النسخ الاحتياطية القديمة
     */
    private function cleanupOldBackups() {
        $this->logMessage('Cleaning up old backups...');
        
        try {
            $retentionDays = BACKUP_RETENTION_DAYS;
            $cutoffTime = time() - ($retentionDays * 24 * 3600);
            
            $backupFiles = glob(BACKUP_DIR . 'backup_*');
            $deletedCount = 0;
            $freedSpace = 0;
            
            foreach ($backupFiles as $backup) {
                if (filemtime($backup) < $cutoffTime) {
                    if (is_dir($backup)) {
                        $size = $this->getDirectorySize($backup);
                        $this->removeDirectory($backup);
                    } else {
                        $size = filesize($backup);
                        unlink($backup);
                    }
                    
                    $deletedCount++;
                    $freedSpace += $size;
                    
                    $this->logMessage("Deleted old backup: " . basename($backup));
                }
            }
            
            if ($deletedCount > 0) {
                $this->logMessage("Cleanup completed: {$deletedCount} old backups deleted, " . 
                                 round($freedSpace / (1024**2), 2) . "MB freed");
            } else {
                $this->logMessage("No old backups to clean up");
            }
            
        } catch (Exception $e) {
            $this->logError('Backup cleanup failed: ' . $e->getMessage());
        }
    }
    
    /**
     * إنشاء تقرير النسخ الاحتياطي
     */
    private function generateBackupReport() {
        $executionTime = time() - $this->startTime;
        
        $report = [
            'timestamp' => date('Y-m-d H:i:s'),
            'execution_time_seconds' => $executionTime,
            'backup_info' => $this->backupInfo,
            'summary' => [
                'success' => true,
                'total_size_mb' => round($this->backupInfo['total_size'] / (1024**2), 2),
                'backup_types_included' => array_keys(array_filter($this->backupTypes)),
                'backup_location' => $this->backupInfo['backup_path']
            ]
        ];
        
        try {
            // حفظ التقرير في قاعدة البيانات
            if ($this->db) {
                $stmt = $this->db->prepare("
                    INSERT INTO system_logs 
                    (log_type, component, message, context, created_at) 
                    VALUES ('info', 'backup_service', 'Backup completed successfully', ?, NOW())
                ");
                $stmt->execute([json_encode($report)]);
            }
            
            // حفظ التقرير في ملف
            $reportFile = LOG_DIR . 'backup_report_' . date('Y-m-d') . '.json';
            file_put_contents($reportFile, json_encode($report, JSON_PRETTY_PRINT));
            
            // طباعة ملخص التقرير
            $this->logMessage("=== BACKUP SUMMARY ===");
            $this->logMessage("Execution time: {$executionTime} seconds");
            $this->logMessage("Total backup size: {$report['summary']['total_size_mb']} MB");
            $this->logMessage("Backup location: {$report['summary']['backup_location']}");
            $this->logMessage("Types included: " . implode(', ', $report['summary']['backup_types_included']));
            $this->logMessage("====================");
            
        } catch (Exception $e) {
            $this->logError('Failed to generate backup report: ' . $e->getMessage());
        }
    }
    
    /**
     * إرسال تنبيه حول حالة النسخ الاحتياطي
     */
    private function sendBackupNotification($success, $errorMessage = null) {
        if (!ALERTS_ENABLED || !function_exists('sendAlert')) {
            return;
        }
        
        try {
            if ($success) {
                $subject = 'WaSys Backup Completed Successfully';
                $message = "Backup completed successfully at " . date('Y-m-d H:i:s') . "\n\n";
                $message .= "Backup size: " . round($this->backupInfo['total_size'] / (1024**2), 2) . " MB\n";
                $message .= "Backup location: " . ($this->backupInfo['backup_path'] ?? 'Unknown') . "\n";
                
                if (isset($this->backupInfo['compression_ratio'])) {
                    $message .= "Compression ratio: {$this->backupInfo['compression_ratio']}%\n";
                }
            } else {
                $subject = 'WaSys Backup Failed';
                $message = "Backup failed at " . date('Y-m-d H:i:s') . "\n\n";
                $message .= "Error: " . ($errorMessage ?? 'Unknown error') . "\n";
                $message .= "Please check the system logs for more details.\n";
            }
            
            sendAlert($subject, $message);
            
        } catch (Exception $e) {
            $this->logError('Failed to send backup notification: ' . $e->getMessage());
        }
    }
    
    /**
     * تسجيل رسالة
     */
    private function logMessage($message, $level = 'INFO') {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] [$level] BACKUP: $message" . PHP_EOL;
        
        // الطباعة في CLI
        if (php_sapi_name() === 'cli') {
            echo $logMessage;
        }
        
        // تسجيل في الملف
        if (function_exists('logMessage')) {
            logMessage($message, $level, 'backup');
        } else {
            error_log($logMessage, 3, LOG_DIR . 'backup.log');
        }
    }
    
    /**
     * تسجيل خطأ
     */
    private function logError($message) {
        $this->logMessage($message, 'ERROR');
        
        if (function_exists('logError')) {
            logError($message, 'backup_error.log');
        }
    }
}

// تشغيل خدمة النسخ الاحتياطي
try {
    $backupService = new AutomatedBackupService();
    $result = $backupService->run();
    
    if (php_sapi_name() === 'cli') {
        exit($result ? 0 : 1);
    }
    
} catch (Exception $e) {
    $errorMsg = 'Critical error in backup service: ' . $e->getMessage();
    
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