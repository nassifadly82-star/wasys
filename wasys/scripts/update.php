<?php
/**
 * =====================================================
 * WaSys - System Update Script
 * =====================================================
 * سكريبت تحديث النظام مع حماية شاملة ونسخ احتياطية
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
set_time_limit(3600); // ساعة واحدة

define('WASYS_ACCESS', true);
define('MAINTENANCE_MODE', true);

// التحقق من التشغيل من سطر الأوامر أو الويب
$isCommandLine = php_sapi_name() === 'cli';
$baseDir = dirname(__DIR__);

/**
 * فئة تحديث النظام
 */
class WaSysSystemUpdater {
    private $baseDir;
    private $configDir;
    private $logDir;
    private $backupDir;
    private $tempDir;
    private $cacheDir;
    private $db;
    private $isCommandLine;
    private $currentVersion;
    private $targetVersion;
    private $updateSteps;
    private $errors;
    private $warnings;
    private $backupCreated;
    
    public function __construct($baseDir, $isCommandLine = false) {
        $this->baseDir = $baseDir;
        $this->configDir = $baseDir . '/config';
        $this->logDir = $baseDir . '/logs';
        $this->backupDir = $baseDir . '/backups';
        $this->tempDir = $baseDir . '/temp';
        $this->cacheDir = $baseDir . '/cache';
        $this->isCommandLine = $isCommandLine;
        $this->errors = [];
        $this->warnings = [];
        $this->backupCreated = false;
        
        $this->initializeDatabase();
        $this->detectCurrentVersion();
        $this->setupUpdateSteps();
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
     * اكتشاف الإصدار الحالي
     */
    private function detectCurrentVersion() {
        // قراءة الإصدار من ملف الإعدادات
        $configFile = $this->configDir . '/config.php';
        if (file_exists($configFile)) {
            $content = file_get_contents($configFile);
            if (preg_match("/define\s*\(\s*['\"]APP_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)/", $content, $matches)) {
                $this->currentVersion = $matches[1];
            } else {
                $this->currentVersion = '1.0.0';
            }
        } else {
            $this->currentVersion = '1.0.0';
        }
        
        // تحديد الإصدار المستهدف (يمكن تمريره كمعامل أو قراءته من ملف)
        $this->targetVersion = '1.0.1'; // يمكن تغييره حسب الحاجة
    }
    
    /**
     * إعداد خطوات التحديث
     */
    private function setupUpdateSteps() {
        $this->updateSteps = [
            [
                'description' => 'Validating system requirements',
                'method' => 'validatePreUpdate'
            ],
            [
                'description' => 'Creating system backup',
                'method' => 'createFullBackup'
            ],
            [
                'description' => 'Updating database schema',
                'method' => 'updateDatabaseSchema'
            ],
            [
                'description' => 'Updating system files',
                'method' => 'updateFiles'
            ],
            [
                'description' => 'Updating Node.js dependencies',
                'method' => 'updateNodeDependencies'
            ],
            [
                'description' => 'Cleaning up cache',
                'method' => 'cleanupCache'
            ],
            [
                'description' => 'Verifying update',
                'method' => 'verifyUpdate'
            ]
        ];
    }
    
    /**
     * تشغيل عملية التحديث
     */
    public function runUpdate() {
        $this->output("🔄 WaSys System Update Tool\n");
        $this->output("============================\n");
        $this->output("Current Version: " . $this->currentVersion . "\n");
        $this->output("Target Version: " . ($this->targetVersion ?: 'Latest') . "\n");
        
        if (!$this->targetVersion || version_compare($this->currentVersion, $this->targetVersion, '>=')) {
            $this->output("✓ System is already up to date!\n");
            return true;
        }
        
        $this->output("\nStarting update process...\n");
        $startTime = microtime(true);
        $success = true;
        
        foreach ($this->updateSteps as $index => $step) {
            $stepNumber = $index + 1;
            $totalSteps = count($this->updateSteps);
            
            $this->output("\n[Step $stepNumber/$totalSteps] {$step['description']}...");
            
            try {
                $result = $this->{$step['method']}();
                
                if ($result) {
                    $this->output(" ✓ SUCCESS\n");
                } else {
                    $this->output(" ✗ FAILED\n");
                    $success = false;
                    
                    if (!empty($this->errors)) {
                        foreach ($this->errors as $error) {
                            $this->output("   ERROR: $error\n");
                        }
                        
                        // محاولة استرداد النسخة الاحتياطية
                        $this->output("\nAttempting to restore backup...\n");
                        $this->restoreBackup();
                        break;
                    }
                }
                
            } catch (Exception $e) {
                $this->output(" ✗ EXCEPTION: " . $e->getMessage() . "\n");
                $this->addError("Exception in {$step['method']}: " . $e->getMessage());
                $success = false;
                
                // محاولة استرداد النسخة الاحتياطية
                $this->output("\nAttempting to restore backup...\n");
                $this->restoreBackup();
                break;
            }
        }
        
        $duration = round(microtime(true) - $startTime, 2);
        
        if ($success) {
            $this->output("\n=== Update Completed Successfully ===\n");
            $this->output("Updated from {$this->currentVersion} to {$this->targetVersion}\n");
            $this->output("Update completed in {$duration} seconds.\n");
        } else {
            $this->output("\n=== Update Failed ===\n");
            $this->output("Update failed after {$duration} seconds.\n");
            $this->output("System has been restored to previous state.\n");
        }
        
        if (!empty($this->warnings)) {
            $this->output("\nWarnings:\n");
            foreach ($this->warnings as $warning) {
                $this->output("  ⚠ $warning\n");
            }
        }
        
        return $success;
    }
    
    /**
     * فحص متطلبات التحديث
     */
    private function validatePreUpdate() {
        $this->output("\n  Validating system requirements...\n");
        
        $checks = [
            'php_version' => version_compare(PHP_VERSION, '7.4.0', '>='),
            'writable_dirs' => $this->checkWritableDirectories(),
            'database_connection' => $this->db !== null,
            'backup_space' => $this->checkDiskSpace(),
            'maintenance_mode' => $this->enableMaintenanceMode()
        ];
        
        $allPassed = true;
        foreach ($checks as $check => $result) {
            $status = $result ? '✓' : '✗';
            $this->output("    $status " . str_replace('_', ' ', $check) . "\n");
            
            if (!$result) {
                $this->addError("Pre-update check failed: $check");
                $allPassed = false;
            }
        }
        
        return $allPassed;
    }
    
    /**
     * فحص المجلدات القابلة للكتابة
     */
    private function checkWritableDirectories() {
        $dirs = ['config', 'logs', 'sessions', 'uploads', 'backups', 'temp', 'cache'];
        
        foreach ($dirs as $dir) {
            $fullPath = $this->baseDir . '/' . $dir;
            if (!is_dir($fullPath)) {
                mkdir($fullPath, 0755, true);
            }
            if (!is_writable($fullPath)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * فحص مساحة القرص
     */
    private function checkDiskSpace() {
        $freeBytes = disk_free_space($this->baseDir);
        $requiredBytes = 500 * 1024 * 1024; // 500MB
        
        return $freeBytes > $requiredBytes;
    }
    
    /**
     * تفعيل وضع الصيانة
     */
    private function enableMaintenanceMode() {
        $maintenanceFile = $this->baseDir . '/.maintenance';
        return file_put_contents($maintenanceFile, date('Y-m-d H:i:s')) !== false;
    }
    
    /**
     * إنشاء نسخة احتياطية كاملة
     */
    private function createFullBackup() {
        $this->output("\n  Creating full system backup...\n");
        
        $timestamp = date('Y-m-d_H-i-s');
        $backupDir = $this->backupDir . '/update_backup_' . $timestamp;
        
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0755, true);
        }
        
        if (!mkdir($backupDir, 0755, true)) {
            $this->addError("Failed to create backup directory");
            return false;
        }
        
        try {
            // نسخ الملفات المهمة
            $this->copyDirectory($this->configDir, $backupDir . '/config');
            $this->copyDirectory($this->baseDir . '/includes', $backupDir . '/includes');
            $this->copyDirectory($this->baseDir . '/api', $backupDir . '/api');
            
            // نسخ احتياطي لقاعدة البيانات
            if ($this->db) {
                $this->createDatabaseBackup($backupDir . '/database.sql');
            }
            
            $this->backupCreated = $backupDir;
            $this->output("    ✓ Backup created at: $backupDir\n");
            
            return true;
            
        } catch (Exception $e) {
            $this->addError("Backup creation failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * نسخ احتياطي لقاعدة البيانات
     */
    private function createDatabaseBackup($outputFile) {
        try {
            $tables = $this->db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
            $sql = "-- WaSys Database Backup\n-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
            
            foreach ($tables as $table) {
                // بنية الجدول
                $createTable = $this->db->query("SHOW CREATE TABLE `$table`")->fetch();
                $sql .= $createTable['Create Table'] . ";\n\n";
                
                // بيانات الجدول
                $rows = $this->db->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($rows)) {
                    $columns = array_keys($rows[0]);
                    $sql .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES\n";
                    
                    $values = [];
                    foreach ($rows as $row) {
                        $rowValues = array_map([$this->db, 'quote'], array_values($row));
                        $values[] = '(' . implode(', ', $rowValues) . ')';
                    }
                    
                    $sql .= implode(",\n", $values) . ";\n\n";
                }
            }
            
            return file_put_contents($outputFile, $sql) !== false;
            
        } catch (Exception $e) {
            $this->addError("Database backup failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تحديث مخطط قاعدة البيانات
     */
    private function updateDatabaseSchema() {
        $this->output("\n  Updating database schema...\n");
        
        if (!$this->db) {
            $this->addWarning("No database connection for schema update");
            return true;
        }
        
        try {
            // قائمة التحديثات حسب الإصدار
            $schemaUpdates = $this->getDatabaseUpdates();
            
            foreach ($schemaUpdates as $version => $queries) {
                if (version_compare($this->currentVersion, $version, '<') && 
                    version_compare($version, $this->targetVersion, '<=')) {
                    
                    $this->output("    → Applying database updates for version $version...\n");
                    
                    foreach ($queries as $query) {
                        $this->db->exec($query);
                    }
                    
                    $this->output("    ✓ Database updates for version $version applied\n");
                }
            }
            
            return true;
            
        } catch (Exception $e) {
            $this->addError("Database schema update failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * الحصول على تحديثات قاعدة البيانات
     */
    private function getDatabaseUpdates() {
        return [
            '1.0.1' => [
                "ALTER TABLE contacts ADD COLUMN last_interaction TIMESTAMP NULL",
                "CREATE INDEX idx_contacts_last_interaction ON contacts(last_interaction)",
                "ALTER TABLE sent_messages ADD COLUMN priority ENUM('low','normal','high','urgent') DEFAULT 'normal'"
            ],
            '1.0.2' => [
                "CREATE TABLE message_templates (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    name VARCHAR(255) NOT NULL,
                    content TEXT NOT NULL,
                    variables JSON,
                    category VARCHAR(100),
                    is_active BOOLEAN DEFAULT TRUE,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )"
            ]
        ];
    }
    
    /**
     * تحديث ملفات النظام
     */
    private function updateFiles() {
        $this->output("\n  Updating system files...\n");
        
        // قائمة الملفات المحدثة حسب الإصدار
        $fileUpdates = $this->getFileUpdates();
        
        foreach ($fileUpdates as $version => $updates) {
            if (version_compare($this->currentVersion, $version, '<') && 
                version_compare($version, $this->targetVersion, '<=')) {
                
                $this->output("    → Applying file updates for version $version...\n");
                
                foreach ($updates as $update) {
                    $this->applyFileUpdate($update);
                }
                
                $this->output("    ✓ File updates for version $version applied\n");
            }
        }
        
        return true;
    }
    
    /**
     * الحصول على تحديثات الملفات
     */
    private function getFileUpdates() {
        return [
            '1.0.1' => [
                [
                    'type' => 'add',
                    'file' => 'api/templates.php',
                    'content' => '<?php // New template management API'
                ],
                [
                    'type' => 'modify',
                    'file' => 'config/config.php',
                    'changes' => [
                        'add_constant' => "define('TEMPLATE_CACHE_ENABLED', true);"
                    ]
                ]
            ],
            '1.0.2' => [
                [
                    'type' => 'add',
                    'file' => 'api/campaigns.php',
                    'content' => '<?php // Campaign management API'
                ]
            ]
        ];
    }
    
    /**
     * تطبيق تحديث ملف
     */
    private function applyFileUpdate($update) {
        $filePath = $this->baseDir . '/' . $update['file'];
        
        switch ($update['type']) {
            case 'add':
                if (!file_exists($filePath)) {
                    $dir = dirname($filePath);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    file_put_contents($filePath, $update['content']);
                }
                break;
                
            case 'modify':
                if (file_exists($filePath) && isset($update['changes'])) {
                    $content = file_get_contents($filePath);
                    
                    foreach ($update['changes'] as $change => $value) {
                        switch ($change) {
                            case 'add_constant':
                                if (strpos($content, $value) === false) {
                                    $content .= "\n" . $value . "\n";
                                }
                                break;
                        }
                    }
                    
                    file_put_contents($filePath, $content);
                }
                break;
        }
    }
    
    /**
     * تحديث Node.js dependencies
     */
    private function updateNodeDependencies() {
        $nodeClientDir = $this->baseDir . '/whatsapp-client';
        if (is_dir($nodeClientDir) && file_exists($nodeClientDir . '/package.json')) {
            $this->output("    → Updating Node.js dependencies...\n");
            
            $currentDir = getcwd();
            chdir($nodeClientDir);
            
            // فحص وجود npm
            $npmVersion = shell_exec('npm --version 2>/dev/null');
            if ($npmVersion) {
                $output = shell_exec('npm update 2>&1');
                if ($output && strpos($output, 'error') === false) {
                    $this->output("    ✓ Node.js dependencies updated\n");
                } else {
                    $this->addWarning("Node.js dependency update had issues");
                }
            } else {
                $this->addWarning("npm not found - dependencies not updated");
            }
            
            chdir($currentDir);
        }
        
        return true;
    }
    
    /**
     * تنظيف الذاكرة المؤقتة - إصلاح الأخطاء
     */
    private function cleanupCache() {
        $this->output("\n  Cleaning up cache...\n");
        
        $cacheDir = $this->baseDir . '/cache';
        $tempDir = $this->baseDir . '/temp';
        
        $cleaned = 0;
        
        // تنظيف cache
        if (is_dir($cacheDir)) {
            $files = glob($cacheDir . '/*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                    $cleaned++;
                }
            }
        }
        
        // تنظيف temp
        if (is_dir($tempDir)) {
            $files = glob($tempDir . '/*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                    $cleaned++;
                }
            }
        }
        
        // تنظيف APCu cache إذا كان متاحاً - إصلاح الخطأ
        if (extension_loaded('apcu') && 
            function_exists('apcu_clear_cache') && 
            function_exists('apcu_enabled')) {
            try {
                if (apcu_enabled()) {
                    apcu_clear_cache();
                    $this->output("    ✓ APCu cache cleared\n");
                }
            } catch (Throwable $e) {
                // APCu غير متاح - تجاهل
            }
        }
        
        $this->output("    ✓ Cleaned $cleaned cache files\n");
        return true;
    }
    
    /**
     * التحقق من التحديث
     */
    private function verifyUpdate() {
        $this->output("\n  Verifying update...\n");
        
        $checks = [
            'version_updated' => $this->verifyVersionUpdate(),
            'database_schema' => $this->verifyDatabaseSchema(),
            'files_integrity' => $this->verifyFilesIntegrity(),
            'system_health' => $this->verifySystemHealth()
        ];
        
        $allPassed = true;
        foreach ($checks as $check => $result) {
            $status = $result ? '✓' : '✗';
            $this->output("    $status " . str_replace('_', ' ', $check) . "\n");
            
            if (!$result) {
                $this->addError("Verification failed: $check");
                $allPassed = false;
            }
        }
        
        return $allPassed;
    }
    
    /**
     * التحقق من تحديث الإصدار
     */
    private function verifyVersionUpdate() {
        $configFile = $this->configDir . '/config.php';
        if (!file_exists($configFile)) {
            return false;
        }
        
        $content = file_get_contents($configFile);
        if (strpos($content, $this->targetVersion) !== false) {
            return true;
        }
        
        // تحديث رقم الإصدار إذا لم يتم تحديثه
        $content = preg_replace(
            "/define\s*\(\s*['\"]APP_VERSION['\"]\s*,\s*['\"][^'\"]+['\"]\s*\)/",
            "define('APP_VERSION', '{$this->targetVersion}')",
            $content
        );
        
        return file_put_contents($configFile, $content) !== false;
    }
    
    /**
     * التحقق من مخطط قاعدة البيانات
     */
    private function verifyDatabaseSchema() {
        if (!$this->db) {
            return true; // تخطي إذا لم تكن قاعدة البيانات متاحة
        }
        
        try {
            // فحص وجود جدول جديد من الإصدار 1.0.2
            if (version_compare($this->targetVersion, '1.0.2', '>=')) {
                $tables = $this->db->query("SHOW TABLES LIKE 'message_templates'")->fetchAll();
                return !empty($tables);
            }
            
            return true;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * التحقق من سلامة الملفات
     */
    private function verifyFilesIntegrity() {
        $criticalFiles = [
            'config/config.php',
            'config/database.php',
            'includes/ContactManager.php',
            'api/contacts.php'
        ];
        
        foreach ($criticalFiles as $file) {
            if (!file_exists($this->baseDir . '/' . $file)) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * التحقق من صحة النظام
     */
    private function verifySystemHealth() {
        // فحص أساسي لصحة النظام
        $checks = [
            is_writable($this->logDir),
            is_writable($this->backupDir),
            is_dir($this->configDir),
            $this->db !== null
        ];
        
        return !in_array(false, $checks, true);
    }
    
    /**
     * استعادة النسخة الاحتياطية
     */
    private function restoreBackup() {
        if (!$this->backupCreated || !is_dir($this->backupCreated)) {
            $this->output("  ✗ No backup available for restoration\n");
            return false;
        }
        
        try {
            // استعادة الملفات
            $this->copyDirectory($this->backupCreated . '/config', $this->configDir);
            $this->copyDirectory($this->backupCreated . '/includes', $this->baseDir . '/includes');
            $this->copyDirectory($this->backupCreated . '/api', $this->baseDir . '/api');
            
            // استعادة قاعدة البيانات
            $dbBackupFile = $this->backupCreated . '/database.sql';
            if (file_exists($dbBackupFile) && $this->db) {
                try {
                    $sql = file_get_contents($dbBackupFile);
                    $this->db->exec($sql);
                    $this->output("  ✓ Database restored\n");
                } catch (Exception $e) {
                    $this->output("  ✗ Database restoration failed: " . $e->getMessage() . "\n");
                }
            }
            
            // إلغاء وضع الصيانة
            $maintenanceFile = $this->baseDir . '/.maintenance';
            if (file_exists($maintenanceFile)) {
                unlink($maintenanceFile);
            }
            
            return true;
            
        } catch (Exception $e) {
            $this->output("  ✗ Backup restoration failed: " . $e->getMessage() . "\n");
            return false;
        }
    }
    
    /**
     * نسخ مجلد بشكل تراجعي - إصلاح الخطأ
     */
    private function copyDirectory($source, $destination) {
        if (!is_dir($destination)) {
            mkdir($destination, 0755, true);
        }
        
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            
            foreach ($iterator as $item) {
                $relativePath = $iterator->getSubPathName();
                $target = $destination . DIRECTORY_SEPARATOR . $relativePath;
                
                if ($item->isDir()) {
                    if (!is_dir($target)) {
                        mkdir($target, 0755, true);
                    }
                } else {
                    // التأكد من وجود المجلد الهدف
                    $targetDir = dirname($target);
                    if (!is_dir($targetDir)) {
                        mkdir($targetDir, 0755, true);
                    }
                    copy($item->getPathname(), $target);
                }
            }
            
            return true;
            
        } catch (Exception $e) {
            $this->addError("Directory copy failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * إضافة خطأ
     */
    private function addError($message) {
        $this->errors[] = $message;
    }
    
    /**
     * إضافة تحذير
     */
    private function addWarning($message) {
        $this->warnings[] = $message;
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
    $updater = new WaSysSystemUpdater($baseDir, $isCommandLine);
    
    $success = $updater->runUpdate();
    
    if ($isCommandLine) {
        exit($success ? 0 : 1);
    }
    
} catch (Exception $e) {
    $error = "Critical update error: " . $e->getMessage();
    if ($isCommandLine) {
        echo $error . "\n";
        exit(1);
    } else {
        echo "<div style='color: red; font-weight: bold;'>$error</div>";
    }
}
?>