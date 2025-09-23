<?php
/**
 * =====================================================
 * WaSys - Complete Installation Script v2.0
 * =====================================================
 * سكريبت التثبيت الشامل المحدث للنظام الكامل
 * 
 * @version 2.0.0
 * @author WaSys Development Team
 * @license MIT
 * @updated 2025
 * =====================================================
 */

// إعداد البيئة والحماية
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
set_time_limit(600); // 10 دقائق للتثبيت الكامل

define('WASYS_ACCESS', true);
define('INSTALL_MODE', true);
define('INSTALLER_VERSION', '2.0.0');

// التحقق من التشغيل
$isCommandLine = php_sapi_name() === 'cli';
$baseDir = dirname(__DIR__);

/**
 * فئة التثبيت الشاملة المحدثة
 */
class WaSysCompleteInstaller {
    private $baseDir;
    private $configDir;
    private $requirements;
    private $installationSteps;
    private $currentStep;
    private $errors;
    private $warnings;
    private $isCommandLine;
    private $installConfig;
    private $databaseTables;
    
    public function __construct($baseDir, $isCommandLine = false) {
        $this->baseDir = $baseDir;
        $this->configDir = $baseDir . '/config';
        $this->isCommandLine = $isCommandLine;
        $this->currentStep = 0;
        $this->errors = [];
        $this->warnings = [];
        $this->installConfig = [];
        
        $this->setupRequirements();
        $this->setupDatabaseTables();
        $this->setupInstallationSteps();
    }
    
    /**
     * إعداد متطلبات النظام الشاملة
     */
    private function setupRequirements() {
        $this->requirements = [
            'php_version' => [
                'name' => 'PHP Version',
                'required' => '7.4.0',
                'current' => PHP_VERSION,
                'check' => version_compare(PHP_VERSION, '7.4.0', '>='),
                'critical' => true,
                'description' => 'PHP 7.4 أو أحدث مطلوب'
            ],
            'pdo_mysql' => [
                'name' => 'PDO MySQL Extension',
                'required' => 'enabled',
                'current' => extension_loaded('pdo_mysql') ? 'enabled' : 'disabled',
                'check' => extension_loaded('pdo_mysql'),
                'critical' => true,
                'description' => 'مطلوب للاتصال بقاعدة البيانات'
            ],
            'mbstring' => [
                'name' => 'Multibyte String Extension',
                'required' => 'enabled',
                'current' => extension_loaded('mbstring') ? 'enabled' : 'disabled',
                'check' => extension_loaded('mbstring'),
                'critical' => true,
                'description' => 'مطلوب لمعالجة النصوص العربية'
            ],
            'openssl' => [
                'name' => 'OpenSSL Extension',
                'required' => 'enabled',
                'current' => extension_loaded('openssl') ? 'enabled' : 'disabled',
                'check' => extension_loaded('openssl'),
                'critical' => true,
                'description' => 'مطلوب للأمان والتشفير'
            ],
            'curl' => [
                'name' => 'cURL Extension',
                'required' => 'enabled',
                'current' => extension_loaded('curl') ? 'enabled' : 'disabled',
                'check' => extension_loaded('curl'),
                'critical' => true,
                'description' => 'مطلوب للاتصال بـ WhatsApp API'
            ],
            'json' => [
                'name' => 'JSON Extension',
                'required' => 'enabled',
                'current' => extension_loaded('json') ? 'enabled' : 'disabled',
                'check' => extension_loaded('json'),
                'critical' => true,
                'description' => 'مطلوب لمعالجة البيانات'
            ],
            'gd' => [
                'name' => 'GD Extension',
                'required' => 'enabled',
                'current' => extension_loaded('gd') ? 'enabled' : 'disabled',
                'check' => extension_loaded('gd'),
                'critical' => false,
                'description' => 'مطلوب لمعالجة الصور'
            ],
            'zip' => [
                'name' => 'ZIP Extension',
                'required' => 'enabled',
                'current' => extension_loaded('zip') ? 'enabled' : 'disabled',
                'check' => extension_loaded('zip'),
                'critical' => false,
                'description' => 'مطلوب للنسخ الاحتياطية'
            ],
            'memory_limit' => [
                'name' => 'Memory Limit',
                'required' => '128M',
                'current' => ini_get('memory_limit'),
                'check' => $this->parseMemoryLimit(ini_get('memory_limit')) >= $this->parseMemoryLimit('128M'),
                'critical' => false,
                'description' => 'ذاكرة كافية للتشغيل'
            ],
            'file_uploads' => [
                'name' => 'File Uploads',
                'required' => 'enabled',
                'current' => ini_get('file_uploads') ? 'enabled' : 'disabled',
                'check' => ini_get('file_uploads'),
                'critical' => false,
                'description' => 'مطلوب لرفع الملفات'
            ]
        ];
    }
    
    /**
     * إعداد هيكل جداول قاعدة البيانات الكاملة
     */
    private function setupDatabaseTables() {
        $this->databaseTables = [
            // جدول جلسات WhatsApp
            'whatsapp_sessions' => "CREATE TABLE IF NOT EXISTS `whatsapp_sessions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `session_name` VARCHAR(100) NOT NULL DEFAULT 'main_session',
                `session_data` LONGTEXT,
                `qr_code` TEXT,
                `is_connected` TINYINT(1) DEFAULT 0,
                `phone_number` VARCHAR(20),
                `last_seen` TIMESTAMP NULL,
                `status` ENUM('disconnected', 'connecting', 'connected', 'error') DEFAULT 'disconnected',
                `error_count` INT DEFAULT 0,
                `last_error` TEXT,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_session_name` (`session_name`),
                INDEX `idx_is_connected` (`is_connected`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول جهات الاتصال
            'contacts' => "CREATE TABLE IF NOT EXISTS `contacts` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `phone` VARCHAR(20) NOT NULL,
                `email` VARCHAR(255),
                `group_name` VARCHAR(100) DEFAULT 'default',
                `tags` JSON,
                `notes` TEXT,
                `is_active` TINYINT(1) DEFAULT 1,
                `last_contacted` TIMESTAMP NULL,
                `total_messages_sent` INT DEFAULT 0,
                `total_messages_received` INT DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `unique_phone` (`phone`),
                INDEX `idx_group_name` (`group_name`),
                INDEX `idx_is_active` (`is_active`),
                INDEX `idx_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول الحملات
            'campaigns' => "CREATE TABLE IF NOT EXISTS `campaigns` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `description` TEXT,
                `message_template` TEXT NOT NULL,
                `target_groups` JSON,
                `target_contacts` JSON,
                `status` ENUM('draft', 'scheduled', 'running', 'paused', 'completed', 'failed') DEFAULT 'draft',
                `scheduled_at` TIMESTAMP NULL,
                `started_at` TIMESTAMP NULL,
                `completed_at` TIMESTAMP NULL,
                `total_contacts` INT DEFAULT 0,
                `sent_count` INT DEFAULT 0,
                `delivered_count` INT DEFAULT 0,
                `read_count` INT DEFAULT 0,
                `reply_count` INT DEFAULT 0,
                `failed_count` INT DEFAULT 0,
                `sending_speed` INT DEFAULT 10, -- رسائل في الدقيقة
                `delay_between_messages` INT DEFAULT 5, -- ثواني
                `created_by` INT,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_status` (`status`),
                INDEX `idx_created_by` (`created_by`),
                INDEX `idx_scheduled_at` (`scheduled_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول الرسائل المرسلة
            'sent_messages' => "CREATE TABLE IF NOT EXISTS `sent_messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `campaign_id` INT,
                `contact_id` INT,
                `phone` VARCHAR(20) NOT NULL,
                `message` TEXT NOT NULL,
                `message_type` ENUM('text', 'image', 'document', 'audio', 'video') DEFAULT 'text',
                `media_path` VARCHAR(500),
                `status` ENUM('pending', 'sending', 'sent', 'delivered', 'read', 'failed') DEFAULT 'pending',
                `whatsapp_message_id` VARCHAR(255),
                `error_message` TEXT,
                `processing_time` DECIMAL(10,3),
                `sent_at` TIMESTAMP NULL,
                `delivered_at` TIMESTAMP NULL,
                `read_at` TIMESTAMP NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_campaign_id` (`campaign_id`),
                INDEX `idx_contact_id` (`contact_id`),
                INDEX `idx_phone` (`phone`),
                INDEX `idx_status` (`status`),
                INDEX `idx_sent_at` (`sent_at`),
                FOREIGN KEY (`campaign_id`) REFERENCES `campaigns`(`id`) ON DELETE SET NULL,
                FOREIGN KEY (`contact_id`) REFERENCES `contacts`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول الرسائل المستقبلة
            'received_messages' => "CREATE TABLE IF NOT EXISTS `received_messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `contact_id` INT,
                `phone` VARCHAR(20) NOT NULL,
                `name` VARCHAR(255),
                `message` TEXT NOT NULL,
                `message_type` ENUM('text', 'image', 'document', 'audio', 'video', 'location', 'contact') DEFAULT 'text',
                `media_path` VARCHAR(500),
                `whatsapp_message_id` VARCHAR(255),
                `timestamp` TIMESTAMP NULL,
                `is_read` TINYINT(1) DEFAULT 0,
                `is_replied` TINYINT(1) DEFAULT 0,
                `replied_at` TIMESTAMP NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_contact_id` (`contact_id`),
                INDEX `idx_phone` (`phone`),
                INDEX `idx_is_read` (`is_read`),
                INDEX `idx_timestamp` (`timestamp`),
                FOREIGN KEY (`contact_id`) REFERENCES `contacts`(`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول المستخدمين
            'users' => "CREATE TABLE IF NOT EXISTS `users` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `username` VARCHAR(50) NOT NULL UNIQUE,
                `email` VARCHAR(100) NOT NULL UNIQUE,
                `password_hash` VARCHAR(255) NOT NULL,
                `full_name` VARCHAR(100),
                `role` ENUM('admin', 'manager', 'operator', 'viewer') DEFAULT 'operator',
                `permissions` JSON,
                `is_active` TINYINT(1) DEFAULT 1,
                `last_login` TIMESTAMP NULL,
                `login_attempts` INT DEFAULT 0,
                `locked_until` TIMESTAMP NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_username` (`username`),
                INDEX `idx_email` (`email`),
                INDEX `idx_role` (`role`),
                INDEX `idx_is_active` (`is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول الإعدادات
            'settings' => "CREATE TABLE IF NOT EXISTS `settings` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `category` VARCHAR(50) NOT NULL,
                `setting_key` VARCHAR(100) NOT NULL,
                `setting_value` TEXT,
                `setting_type` ENUM('text', 'number', 'boolean', 'json', 'encrypted') DEFAULT 'text',
                `description` TEXT,
                `is_system` TINYINT(1) DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `unique_setting` (`category`, `setting_key`),
                INDEX `idx_category` (`category`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول سجل الأنشطة
            'activity_log' => "CREATE TABLE IF NOT EXISTS `activity_log` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT,
                `action` VARCHAR(100) NOT NULL,
                `description` TEXT,
                `ip_address` VARCHAR(45),
                `user_agent` TEXT,
                `request_data` JSON,
                `severity` ENUM('low', 'medium', 'high', 'critical') DEFAULT 'medium',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_user_id` (`user_id`),
                INDEX `idx_action` (`action`),
                INDEX `idx_severity` (`severity`),
                INDEX `idx_created_at` (`created_at`),
                FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول الإشعارات
            'notifications' => "CREATE TABLE IF NOT EXISTS `notifications` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT,
                `type` ENUM('info', 'success', 'warning', 'error') DEFAULT 'info',
                `title` VARCHAR(255) NOT NULL,
                `message` TEXT NOT NULL,
                `data` JSON,
                `is_read` TINYINT(1) DEFAULT 0,
                `priority` ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
                `expires_at` TIMESTAMP NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_user_id` (`user_id`),
                INDEX `idx_type` (`type`),
                INDEX `idx_is_read` (`is_read`),
                INDEX `idx_priority` (`priority`),
                FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول النسخ الاحتياطية
            'backups' => "CREATE TABLE IF NOT EXISTS `backups` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(255) NOT NULL,
                `type` ENUM('manual', 'automatic', 'scheduled') DEFAULT 'manual',
                `file_path` VARCHAR(500) NOT NULL,
                `file_size` BIGINT,
                `status` ENUM('creating', 'completed', 'failed', 'deleted') DEFAULT 'creating',
                `compression_type` ENUM('none', 'gzip', 'zip') DEFAULT 'gzip',
                `created_by` INT,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `completed_at` TIMESTAMP NULL,
                INDEX `idx_type` (`type`),
                INDEX `idx_status` (`status`),
                INDEX `idx_created_by` (`created_by`),
                FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            
            // جدول ملفات الوسائط
            'media_files' => "CREATE TABLE IF NOT EXISTS `media_files` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `original_name` VARCHAR(255) NOT NULL,
                `file_name` VARCHAR(255) NOT NULL,
                `file_path` VARCHAR(500) NOT NULL,
                `file_type` VARCHAR(50),
                `file_size` BIGINT,
                `mime_type` VARCHAR(100),
                `uploaded_by` INT,
                `usage_count` INT DEFAULT 0,
                `is_active` TINYINT(1) DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_file_type` (`file_type`),
                INDEX `idx_uploaded_by` (`uploaded_by`),
                INDEX `idx_is_active` (`is_active`),
                FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
    }
    
    /**
     * إعداد خطوات التثبيت الشاملة
     */
    private function setupInstallationSteps() {
        $this->installationSteps = [
            [
                'name' => 'System Requirements Check',
                'description' => 'فحص متطلبات النظام',
                'method' => 'checkSystemRequirements'
            ],
            [
                'name' => 'Directory Permissions',
                'description' => 'فحص صلاحيات المجلدات',
                'method' => 'checkDirectoryPermissions'
            ],
            [
                'name' => 'Database Configuration',
                'description' => 'إعداد قاعدة البيانات',
                'method' => 'configureDatabaseInteractive'
            ],
            [
                'name' => 'Database Connection Test',
                'description' => 'اختبار الاتصال بقاعدة البيانات',
                'method' => 'testDatabaseConnection'
            ],
            [
                'name' => 'Database Setup',
                'description' => 'إنشاء قاعدة البيانات والجداول',
                'method' => 'setupDatabase'
            ],
            [
                'name' => 'Directory Structure',
                'description' => 'إنشاء هيكل المجلدات',
                'method' => 'createDirectoryStructure'
            ],
            [
                'name' => 'Configuration Files',
                'description' => 'إنشاء ملفات الإعدادات',
                'method' => 'createConfigurationFiles'
            ],
            [
                'name' => 'Security Keys Generation',
                'description' => 'إنشاء مفاتيح الأمان',
                'method' => 'generateSecurityKeys'
            ],
            [
                'name' => 'Admin User Creation',
                'description' => 'إنشاء مستخدم المدير',
                'method' => 'createAdminUser'
            ],
            [
                'name' => 'Default Settings',
                'description' => 'تطبيق الإعدادات الافتراضية',
                'method' => 'insertDefaultSettings'
            ],
            [
                'name' => 'Node.js Client Setup',
                'description' => 'إعداد عميل Node.js للواتساب',
                'method' => 'setupNodeClient'
            ],
            [
                'name' => 'Security Setup',
                'description' => 'إعداد الأمان والحماية',
                'method' => 'setupSecurity'
            ],
            [
                'name' => 'System Optimization',
                'description' => 'تحسين إعدادات النظام',
                'method' => 'optimizeSystem'
            ],
            [
                'name' => 'Final Verification',
                'description' => 'التحقق النهائي من التثبيت',
                'method' => 'finalVerification'
            ],
            [
                'name' => 'Cleanup',
                'description' => 'تنظيف ملفات التثبيت',
                'method' => 'cleanupInstallation'
            ]
        ];
    }
    
    /**
     * تشغيل عملية التثبيت الكاملة
     */
    public function run() {
        $this->output("┌─────────────────────────────────────────┐\n");
        $this->output("│        🚀 WaSys Complete Installer      │\n");
        $this->output("│              Version " . INSTALLER_VERSION . "             │\n");
        $this->output("└─────────────────────────────────────────┘\n\n");
        
        $startTime = microtime(true);
        $success = true;
        
        foreach ($this->installationSteps as $index => $step) {
            $this->currentStep = $index + 1;
            $totalSteps = count($this->installationSteps);
            
            $this->output("┌─ Step {$this->currentStep}/{$totalSteps}: {$step['description']}\n");
            
            try {
                $result = $this->callMethod($step['method']);
                
                if ($result) {
                    $this->output("└─ ✅ SUCCESS\n\n");
                } else {
                    $this->output("└─ ❌ FAILED\n");
                    $success = false;
                    
                    if ($this->hasErrors()) {
                        foreach ($this->errors as $error) {
                            $this->output("   ⚠️  ERROR: $error\n");
                        }
                        break;
                    }
                }
                
            } catch (Exception $e) {
                $this->output("└─ 💥 EXCEPTION: " . $e->getMessage() . "\n");
                $this->addError("Exception in {$step['method']}: " . $e->getMessage());
                $success = false;
                break;
            }
        }
        
        $duration = round(microtime(true) - $startTime, 2);
        
        if ($success) {
            $this->output("┌─────────────────────────────────────────┐\n");
            $this->output("│   🎉 Installation Completed Successfully! │\n");
            $this->output("│                                         │\n");
            $this->output("│   Duration: {$duration} seconds                  │\n");
            $this->output("│   You can now access WaSys at:         │\n");
            $this->output("│   " . $this->getBaseUrl() . "                     │\n");
            $this->output("└─────────────────────────────────────────┘\n");
        } else {
            $this->output("┌─────────────────────────────────────────┐\n");
            $this->output("│      ❌ Installation Failed              │\n");
            $this->output("│                                         │\n");
            $this->output("│   Duration: {$duration} seconds                  │\n");
            $this->output("│   Please fix the errors and try again  │\n");
            $this->output("└─────────────────────────────────────────┘\n");
        }
        
        if (!empty($this->warnings)) {
            $this->output("\n⚠️  Warnings:\n");
            foreach ($this->warnings as $warning) {
                $this->output("   • $warning\n");
            }
        }
        
        return $success;
    }
    
    /**
     * فحص متطلبات النظام الشامل
     */
    private function checkSystemRequirements() {
        $this->output("   🔍 Checking system requirements...\n");
        $allPassed = true;
        $criticalFailed = false;
        
        foreach ($this->requirements as $key => $req) {
            $status = $req['check'] ? '✅' : '❌';
            $this->output("   {$status} {$req['name']}: {$req['current']} (required: {$req['required']})\n");
            
            if (!$req['check']) {
                if ($req['critical']) {
                    $this->addError("Critical requirement failed: {$req['name']} - {$req['description']}");
                    $criticalFailed = true;
                } else {
                    $this->addWarning("Optional requirement failed: {$req['name']} - {$req['description']}");
                }
                $allPassed = false;
            }
        }
        
        // فحص إضافي للأمان
        if (!function_exists('password_hash')) {
            $this->addError("Password hashing functions not available");
            $criticalFailed = true;
        }
        
        if (!function_exists('random_bytes')) {
            $this->addWarning("Secure random number generation not available");
        }
        
        return !$criticalFailed;
    }
    
    /**
     * فحص صلاحيات المجلدات الشامل
     */
    private function checkDirectoryPermissions() {
        $this->output("   📁 Checking directory permissions...\n");
        
        $requiredDirs = [
            'config', 'logs', 'sessions', 'uploads', 'backups', 
            'temp', 'cache', 'whatsapp-client', 'includes', 
            'api', 'scripts', 'cron', 'middleware', 'services'
        ];
        
        $allWritable = true;
        
        foreach ($requiredDirs as $dir) {
            $fullPath = $this->baseDir . '/' . $dir;
            
            if (!is_dir($fullPath)) {
                $this->output("   ⚠️  Directory missing: $dir (will be created)\n");
                continue;
            }
            
            if (is_writable($fullPath)) {
                $this->output("   ✅ Directory writable: $dir\n");
            } else {
                $this->output("   ❌ Directory not writable: $dir\n");
                $this->addError("Directory not writable: $dir");
                $allWritable = false;
            }
        }
        
        // فحص صلاحيات الملفات الحرجة
        $criticalFiles = ['index.php', 'api/health-check.php'];
        foreach ($criticalFiles as $file) {
            $fullPath = $this->baseDir . '/' . $file;
            if (file_exists($fullPath) && !is_readable($fullPath)) {
                $this->addError("Critical file not readable: $file");
                $allWritable = false;
            }
        }
        
        return $allWritable;
    }
    
    /**
     * إعداد قاعدة البيانات التفاعلي
     */
    private function configureDatabaseInteractive() {
        $this->output("   🗄️  Database configuration...\n");
        
        if (!$this->isCommandLine && !isset($_POST['db_configured'])) {
            // عرض نموذج إعداد قاعدة البيانات
            $this->displayDatabaseForm();
            return false;
        }
        
        // جمع إعدادات قاعدة البيانات
        if ($this->isCommandLine) {
            $this->installConfig['db'] = $this->collectDatabaseConfigCLI();
        } else {
            $this->installConfig['db'] = $this->collectDatabaseConfigWeb();
        }
        
        $this->output("   ✅ Database configuration collected\n");
        return true;
    }
    
    /**
     * اختبار الاتصال بقاعدة البيانات
     */
    private function testDatabaseConnection() {
        $this->output("   🔌 Testing database connection...\n");
        
        $config = $this->installConfig['db'];
        
        try {
            $dsn = "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5
            ]);
            
            // اختبار إنشاء قاعدة البيانات
            $stmt = $pdo->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '{$config['name']}'");
            
            if ($stmt->fetch()) {
                $this->output("   ✅ Database '{$config['name']}' exists\n");
            } else {
                $this->output("   ℹ️  Database '{$config['name']}' will be created\n");
            }
            
            $this->output("   ✅ Database connection successful\n");
            return true;
            
        } catch (PDOException $e) {
            $this->output("   ❌ Database connection failed: " . $e->getMessage() . "\n");
            $this->addError("Database connection failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * إنشاء قاعدة البيانات والجداول الكاملة
     */
    private function setupDatabase() {
        $this->output("   🏗️  Setting up database schema...\n");
        
        $config = $this->installConfig['db'];
        
        try {
            // الاتصال بخادم MySQL
            $dsn = "mysql:host={$config['host']};port={$config['port']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);
            
            // إنشاء قاعدة البيانات
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $this->output("   ✅ Database created/verified\n");
            
            // الاتصال بقاعدة البيانات
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);
            
            // إنشاء الجداول
            foreach ($this->databaseTables as $tableName => $sql) {
                $pdo->exec($sql);
                $this->output("   ✅ Table created: $tableName\n");
            }
            
            $this->output("   ✅ Database schema setup complete\n");
            return true;
            
        } catch (PDOException $e) {
            $this->addError("Database setup failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * إنشاء هيكل المجلدات الكامل
     */
    private function createDirectoryStructure() {
        $this->output("   📂 Creating directory structure...\n");
        
        $directories = [
            'logs' => ['php_errors.log', 'application.log', 'security.log', 'whatsapp.log'],
            'uploads' => ['images', 'documents', 'audio', 'video', 'temp'],
            'sessions' => ['whatsapp', 'user'],
            'cache' => ['analytics', 'templates', 'data'],
            'temp' => [],
            'backups' => ['database', 'files'],
            'config' => [],
            'includes' => [],
            'api' => [],
            'whatsapp-client' => ['logs', 'sessions'],
            'scripts' => [],
            'cron' => [],
            'middleware' => [],
            'services' => []
        ];
        
        foreach ($directories as $dir => $subDirs) {
            $fullPath = $this->baseDir . '/' . $dir;
            
            if (!is_dir($fullPath)) {
                if (mkdir($fullPath, 0755, true)) {
                    $this->output("   ✅ Created directory: $dir\n");
                } else {
                    $this->addError("Failed to create directory: $dir");
                    return false;
                }
            }
            
            // إنشاء المجلدات الفرعية
            foreach ($subDirs as $subDir) {
                $subPath = $fullPath . '/' . $subDir;
                if (!is_dir($subPath)) {
                    if (mkdir($subPath, 0755, true)) {
                        $this->output("   ✅ Created subdirectory: $dir/$subDir\n");
                    }
                }
            }
            
            // حماية المجلدات الحساسة
            $protectedDirs = ['config', 'logs', 'sessions', 'backups'];
            if (in_array($dir, $protectedDirs)) {
                $htaccessContent = "Order deny,allow\nDeny from all\n";
                file_put_contents($fullPath . '/.htaccess', $htaccessContent);
                
                // إنشاء ملف index.php فارغ
                file_put_contents($fullPath . '/index.php', "<?php\n// Access denied\nheader('HTTP/1.0 403 Forbidden');\nexit;\n");
            }
        }
        
        return true;
    }
    
    /**
     * إنشاء ملفات الإعدادات الكاملة
     */
    private function createConfigurationFiles() {
        $this->output("   ⚙️  Creating configuration files...\n");
        
        // إنشاء config/database.php
        $this->createDatabaseConfig();
        
        // إنشاء config/config.php
        $this->createMainConfig();
        
        // إنشاء config/security.php
        $this->createSecurityConfig();
        
        // إنشاء .htaccess الرئيسي
        $this->createMainHtaccess();
        
        // إنشاء ملف البيئة للعميل Node.js
        $this->createNodeEnvFile();
        
        return true;
    }
    
    /**
     * إنشاء مفاتيح الأمان
     */
    private function generateSecurityKeys() {
        $this->output("   🔐 Generating security keys...\n");
        
        $keys = [
            'ENCRYPTION_KEY' => bin2hex(random_bytes(32)),
            'CSRF_SECRET' => bin2hex(random_bytes(32)),
            'SESSION_SECRET' => bin2hex(random_bytes(32)),
            'JWT_SECRET' => bin2hex(random_bytes(32)),
            'API_SECRET' => bin2hex(random_bytes(16))
        ];
        
        $this->installConfig['security_keys'] = $keys;
        
        $this->output("   ✅ Security keys generated\n");
        return true;
    }
    
    /**
     * إنشاء مستخدم المدير
     */
    private function createAdminUser() {
        $this->output("   👤 Creating admin user...\n");
        
        if (!$this->isCommandLine && !isset($_POST['admin_configured'])) {
            $this->displayAdminUserForm();
            return false;
        }
        
        // جمع بيانات المدير
        if ($this->isCommandLine) {
            $adminData = $this->collectAdminDataCLI();
        } else {
            $adminData = $this->collectAdminDataWeb();
        }
        
        // إدراج المستخدم في قاعدة البيانات
        try {
            $config = $this->installConfig['db'];
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);
            
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, role, is_active, created_at) VALUES (?, ?, ?, ?, 'admin', 1, NOW())");
            $stmt->execute([
                $adminData['username'],
                $adminData['email'],
                password_hash($adminData['password'], PASSWORD_DEFAULT),
                $adminData['full_name']
            ]);
            
            $this->output("   ✅ Admin user created: {$adminData['username']}\n");
            return true;
            
        } catch (PDOException $e) {
            $this->addError("Failed to create admin user: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * إدراج الإعدادات الافتراضية
     */
    private function insertDefaultSettings() {
        $this->output("   🔧 Inserting default settings...\n");
        
        $defaultSettings = [
            ['system', 'app_name', 'WaSys', 'text', 'اسم التطبيق'],
            ['system', 'app_version', '1.0.0', 'text', 'إصدار التطبيق'],
            ['system', 'timezone', 'Asia/Riyadh', 'text', 'المنطقة الزمنية'],
            ['system', 'language', 'ar', 'text', 'اللغة الافتراضية'],
            ['system', 'maintenance_mode', '0', 'boolean', 'وضع الصيانة'],
            
            ['whatsapp', 'session_name', 'main_session', 'text', 'اسم جلسة WhatsApp'],
            ['whatsapp', 'auto_reconnect', '1', 'boolean', 'إعادة الاتصال التلقائي'],
            ['whatsapp', 'message_delay', '5', 'number', 'تأخير الرسائل (ثواني)'],
            ['whatsapp', 'max_retries', '3', 'number', 'عدد المحاولات'],
            
            ['security', 'session_timeout', '3600', 'number', 'انتهاء صلاحية الجلسة'],
            ['security', 'max_login_attempts', '5', 'number', 'عدد محاولات الدخول'],
            ['security', 'lockout_time', '900', 'number', 'وقت الحظر (ثواني)'],
            ['security', 'password_min_length', '8', 'number', 'الحد الأدنى لطول كلمة المرور'],
            
            ['notifications', 'email_enabled', '0', 'boolean', 'تفعيل الإشعارات بالبريد'],
            ['notifications', 'sms_enabled', '0', 'boolean', 'تفعيل الإشعارات بالرسائل'],
            ['notifications', 'system_alerts', '1', 'boolean', 'تنبيهات النظام'],
            
            ['backup', 'auto_backup', '1', 'boolean', 'النسخ الاحتياطي التلقائي'],
            ['backup', 'backup_schedule', 'daily', 'text', 'جدولة النسخ الاحتياطي'],
            ['backup', 'retention_days', '30', 'number', 'مدة الاحتفاظ بالنسخ'],
            
            ['analytics', 'track_usage', '1', 'boolean', 'تتبع الاستخدام'],
            ['analytics', 'data_retention', '365', 'number', 'مدة الاحتفاظ بالبيانات'],
            ['analytics', 'detailed_logs', '1', 'boolean', 'السجلات التفصيلية']
        ];
        
        try {
            $config = $this->installConfig['db'];
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);
            
            $stmt = $pdo->prepare("INSERT INTO settings (category, setting_key, setting_value, setting_type, description, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            
            foreach ($defaultSettings as $setting) {
                $stmt->execute($setting);
            }
            
            $this->output("   ✅ Default settings inserted\n");
            return true;
            
        } catch (PDOException $e) {
            $this->addError("Failed to insert default settings: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * إعداد عميل Node.js
     */
    private function setupNodeClient() {
        $this->output("   🟢 Setting up Node.js client...\n");
        
        $clientDir = $this->baseDir . '/whatsapp-client';
        
        // التحقق من وجود Node.js
        $nodeVersion = exec('node --version 2>/dev/null');
        if (empty($nodeVersion)) {
            $this->addWarning("Node.js not found. WhatsApp client will not work without Node.js");
            return true; // لا نوقف التثبيت
        }
        
        $this->output("   ✅ Node.js found: $nodeVersion\n");
        
        // إنشاء package.json إذا لم يكن موجوداً
        $packageJsonPath = $clientDir . '/package.json';
        if (!file_exists($packageJsonPath)) {
            $this->createPackageJson($clientDir);
        }
        
        // تثبيت التبعيات
        if (is_dir($clientDir)) {
            $this->output("   📦 Installing Node.js dependencies...\n");
            $originalDir = getcwd();
            chdir($clientDir);
            
            $output = [];
            $returnCode = 0;
            exec('npm install 2>&1', $output, $returnCode);
            
            chdir($originalDir);
            
            if ($returnCode === 0) {
                $this->output("   ✅ Node.js dependencies installed\n");
            } else {
                $this->addWarning("Failed to install Node.js dependencies. You may need to run 'npm install' manually");
            }
        }
        
        return true;
    }
    
    /**
     * إعداد الأمان والحماية
     */
    private function setupSecurity() {
        $this->output("   🛡️  Setting up security...\n");
        
        // إنشاء ملفات الحماية
        $this->createSecurityFiles();
        
        // تعيين صلاحيات آمنة
        $this->setSecurePermissions();
        
        // إنشاء سجل الأمان
        $this->initializeSecurityLog();
        
        $this->output("   ✅ Security setup complete\n");
        return true;
    }
    
    /**
     * تحسين النظام
     */
    private function optimizeSystem() {
        $this->output("   ⚡ Optimizing system...\n");
        
        // تحسين إعدادات PHP
        $this->optimizePHPSettings();
        
        // إنشاء ملفات التخزين المؤقت
        $this->initializeCache();
        
        // تحسين قاعدة البيانات
        $this->optimizeDatabase();
        
        $this->output("   ✅ System optimization complete\n");
        return true;
    }
    
    /**
     * التحقق النهائي من التثبيت
     */
    private function finalVerification() {
        $this->output("   🔍 Final verification...\n");
        
        $checks = [
            'Database connection' => $this->verifyDatabaseConnection(),
            'Configuration files' => $this->verifyConfigFiles(),
            'Directory structure' => $this->verifyDirectories(),
            'Security setup' => $this->verifySecurity(),
            'Admin user' => $this->verifyAdminUser()
        ];
        
        $allPassed = true;
        foreach ($checks as $check => $result) {
            $status = $result ? '✅' : '❌';
            $this->output("   $status $check\n");
            if (!$result) $allPassed = false;
        }
        
        if ($allPassed) {
            $this->output("   ✅ All verifications passed\n");
        } else {
            $this->addError("Some verifications failed");
        }
        
        return $allPassed;
    }
    
    /**
     * تنظيف ملفات التثبيت
     */
    private function cleanupInstallation() {
        $this->output("   🧹 Cleaning up installation files...\n");
        
        // إزالة ملفات التثبيت المؤقتة (اختياري)
        $tempFiles = [
            $this->baseDir . '/install_temp.log',
            $this->baseDir . '/setup_cache.tmp'
        ];
        
        foreach ($tempFiles as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
        
        // تسجيل إتمام التثبيت
        $this->logInstallationComplete();
        
        $this->output("   ✅ Cleanup complete\n");
        return true;
    }
    
    // ==========================================
    // Helper Methods
    // ==========================================
    
    private function parseMemoryLimit($value) {
        $value = trim($value);
        $last = strtolower($value[strlen($value)-1]);
        $value = (int)$value;
        
        switch($last) {
            case 'g': $value *= 1024;
            case 'm': $value *= 1024;
            case 'k': $value *= 1024;
        }
        
        return $value;
    }
    
    private function getBaseUrl() {
        if ($this->isCommandLine) {
            return 'http://localhost' . dirname($_SERVER['SCRIPT_NAME'] ?? '');
        }
        
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        return $protocol . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']);
    }
    
    private function callMethod($method) {
        return $this->$method();
    }
    
    private function addError($message) {
        $this->errors[] = $message;
    }
    
    private function addWarning($message) {
        $this->warnings[] = $message;
    }
    
    private function hasErrors() {
        return !empty($this->errors);
    }
    
    private function output($message) {
        if ($this->isCommandLine) {
            echo $message;
        } else {
            echo nl2br(htmlspecialchars($message));
            flush();
        }
    }
    
    // ==========================================
    // Configuration Creation Methods
    // ==========================================
    
    private function createDatabaseConfig() {
        $config = $this->installConfig['db'];
        $content = "<?php\n/**\n * WaSys Database Configuration\n * Generated by installer on " . date('Y-m-d H:i:s') . "\n */\n\n";
        $content .= "if (!defined('WASYS_ACCESS')) {\n    die('Direct access forbidden');\n}\n\n";
        $content .= "// Database Configuration\n";
        $content .= "define('DB_HOST', '{$config['host']}');\n";
        $content .= "define('DB_PORT', {$config['port']});\n";
        $content .= "define('DB_NAME', '{$config['name']}');\n";
        $content .= "define('DB_USER', '{$config['user']}');\n";
        $content .= "define('DB_PASS', '{$config['pass']}');\n";
        $content .= "define('DB_CHARSET', 'utf8mb4');\n\n";
        $content .= "// PDO Options\n";
        $content .= "\$pdo_options = [\n";
        $content .= "    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,\n";
        $content .= "    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n";
        $content .= "    PDO::ATTR_EMULATE_PREPARES => false\n";
        $content .= "];\n";
        
        file_put_contents($this->configDir . '/database.php', $content);
        $this->output("   ✅ Database config created\n");
    }
    
    private function createMainConfig() {
        $keys = $this->installConfig['security_keys'];
        $content = "<?php\n/**\n * WaSys Main Configuration\n * Generated by installer on " . date('Y-m-d H:i:s') . "\n */\n\n";
        $content .= "if (!defined('WASYS_ACCESS')) {\n    die('Direct access forbidden');\n}\n\n";
        $content .= "// Application Settings\n";
        $content .= "define('APP_NAME', 'WaSys');\n";
        $content .= "define('APP_VERSION', '1.0.0');\n";
        $content .= "define('ENVIRONMENT', 'production');\n";
        $content .= "define('DEBUG_MODE', false);\n\n";
        $content .= "// Security Keys\n";
        $content .= "define('ENCRYPTION_KEY', '{$keys['ENCRYPTION_KEY']}');\n";
        $content .= "define('CSRF_SECRET', '{$keys['CSRF_SECRET']}');\n";
        $content .= "define('SESSION_SECRET', '{$keys['SESSION_SECRET']}');\n";
        $content .= "define('JWT_SECRET', '{$keys['JWT_SECRET']}');\n";
        $content .= "define('API_SECRET', '{$keys['API_SECRET']}');\n\n";
        $content .= "// Session Settings\n";
        $content .= "define('SESSION_TIMEOUT', 3600);\n";
        $content .= "define('SESSION_NAME', 'WASYS_SESSION');\n\n";
        $content .= "// Security Settings\n";
        $content .= "define('MAX_LOGIN_ATTEMPTS', 5);\n";
        $content .= "define('LOGIN_LOCKOUT_TIME', 900);\n";
        $content .= "define('PASSWORD_MIN_LENGTH', 8);\n";
        
        file_put_contents($this->configDir . '/config.php', $content);
        $this->output("   ✅ Main config created\n");
    }
    
    private function createSecurityConfig() {
        $content = "<?php\n/**\n * WaSys Security Configuration\n * Generated by installer on " . date('Y-m-d H:i:s') . "\n */\n\n";
        $content .= "if (!defined('WASYS_ACCESS')) {\n    die('Direct access forbidden');\n}\n\n";
        $content .= "// Security Headers\n";
        $content .= "header('X-Frame-Options: DENY');\n";
        $content .= "header('X-Content-Type-Options: nosniff');\n";
        $content .= "header('X-XSS-Protection: 1; mode=block');\n";
        $content .= "header('Referrer-Policy: strict-origin-when-cross-origin');\n\n";
        $content .= "// CSRF Protection\n";
        $content .= "if (!isset(\$_SESSION['csrf_token'])) {\n";
        $content .= "    \$_SESSION['csrf_token'] = bin2hex(random_bytes(32));\n";
        $content .= "}\n";
        
        file_put_contents($this->configDir . '/security.php', $content);
        $this->output("   ✅ Security config created\n");
    }
    
    private function createMainHtaccess() {
        $content = "RewriteEngine On\n\n";
        $content .= "# Security Headers\n";
        $content .= "Header always set X-Frame-Options DENY\n";
        $content .= "Header always set X-Content-Type-Options nosniff\n";
        $content .= "Header always set X-XSS-Protection \"1; mode=block\"\n\n";
        $content .= "# Protect sensitive files\n";
        $content .= "<Files ~ \"\\.(log|sql|htaccess|htpasswd|ini|phps|fla|psd|log|sh)$\">\n";
        $content .= "    Order allow,deny\n";
        $content .= "    Deny from all\n";
        $content .= "</Files>\n\n";
        $content .= "# Protect config directory\n";
        $content .= "RedirectMatch 403 ^/config/.*$\n\n";
        $content .= "# API routing\n";
        $content .= "RewriteCond %{REQUEST_FILENAME} !-f\n";
        $content .= "RewriteCond %{REQUEST_FILENAME} !-d\n";
        $content .= "RewriteRule ^api/(.*)$ api/router.php [QSA,L]\n";
        
        file_put_contents($this->baseDir . '/.htaccess', $content);
        $this->output("   ✅ Main .htaccess created\n");
    }
    
    private function createNodeEnvFile() {
        $content = "# WaSys WhatsApp Client Environment\n";
        $content .= "# Generated on " . date('Y-m-d H:i:s') . "\n\n";
        $content .= "NODE_ENV=production\n";
        $content .= "SESSION_PATH=./sessions\n";
        $content .= "LOG_PATH=./logs\n";
        $content .= "WEBHOOK_URL=" . $this->getBaseUrl() . "/api/whatsapp/webhook\n";
        $content .= "API_ENDPOINT=" . $this->getBaseUrl() . "/api\n";
        $content .= "LOG_LEVEL=info\n";
        $content .= "MAX_RETRIES=3\n";
        $content .= "RETRY_DELAY=5000\n";
        
        file_put_contents($this->baseDir . '/whatsapp-client/.env', $content);
        $this->output("   ✅ Node.js .env file created\n");
    }
    
    private function createPackageJson($clientDir) {
        $packageData = [
            'name' => 'wasys-whatsapp-client',
            'version' => '1.0.0',
            'description' => 'WaSys WhatsApp Client',
            'main' => 'client.js',
            'scripts' => [
                'start' => 'node client.js',
                'dev' => 'nodemon client.js',
                'test' => 'echo "Error: no test specified" && exit 1'
            ],
            'dependencies' => [
                'whatsapp-web.js' => '^1.21.0',
                'express' => '^4.18.2',
                'qrcode-terminal' => '^0.12.0',
                'winston' => '^3.8.2',
                'dotenv' => '^16.0.3'
            ],
            'devDependencies' => [
                'nodemon' => '^2.0.20'
            ]
        ];
        
        file_put_contents($clientDir . '/package.json', json_encode($packageData, JSON_PRETTY_PRINT));
        $this->output("   ✅ Package.json created\n");
    }
    
    // ==========================================
    // Data Collection Methods
    // ==========================================
    
    private function collectDatabaseConfigCLI() {
        echo "Enter database configuration:\n";
        echo "Host [localhost]: ";
        $host = trim(fgets(STDIN)) ?: 'localhost';
        
        echo "Port [3306]: ";
        $port = trim(fgets(STDIN)) ?: '3306';
        
        echo "Database name [wasys_db]: ";
        $name = trim(fgets(STDIN)) ?: 'wasys_db';
        
        echo "Username: ";
        $user = trim(fgets(STDIN));
        
        echo "Password: ";
        $pass = trim(fgets(STDIN));
        
        return compact('host', 'port', 'name', 'user', 'pass');
    }
    
    private function collectDatabaseConfigWeb() {
        return [
            'host' => $_POST['db_host'] ?? 'localhost',
            'port' => $_POST['db_port'] ?? '3306',
            'name' => $_POST['db_name'] ?? 'wasys_db',
            'user' => $_POST['db_user'] ?? '',
            'pass' => $_POST['db_pass'] ?? ''
        ];
    }
    
    private function collectAdminDataCLI() {
        echo "Enter admin user details:\n";
        echo "Username: ";
        $username = trim(fgets(STDIN));
        
        echo "Email: ";
        $email = trim(fgets(STDIN));
        
        echo "Full Name: ";
        $fullName = trim(fgets(STDIN));
        
        echo "Password: ";
        $password = trim(fgets(STDIN));
        
        return compact('username', 'email', 'fullName', 'password');
    }
    
    private function collectAdminDataWeb() {
        return [
            'username' => $_POST['admin_username'] ?? '',
            'email' => $_POST['admin_email'] ?? '',
            'full_name' => $_POST['admin_full_name'] ?? '',
            'password' => $_POST['admin_password'] ?? ''
        ];
    }
    
    // ==========================================
    // Verification Methods
    // ==========================================
    
    private function verifyDatabaseConnection() {
        try {
            $config = $this->installConfig['db'];
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass']);
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
    
    private function verifyConfigFiles() {
        $files = ['config.php', 'database.php', 'security.php'];
        foreach ($files as $file) {
            if (!file_exists($this->configDir . '/' . $file)) {
                return false;
            }
        }
        return true;
    }
    
    private function verifyDirectories() {
        $requiredDirs = ['logs', 'uploads', 'sessions', 'cache', 'temp', 'backups'];
        foreach ($requiredDirs as $dir) {
            if (!is_dir($this->baseDir . '/' . $dir)) {
                return false;
            }
        }
        return true;
    }
    
    private function verifySecurity() {
        return file_exists($this->baseDir . '/.htaccess') && 
               file_exists($this->configDir . '/security.php');
    }
    
    private function verifyAdminUser() {
        try {
            $config = $this->installConfig['db'];
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass']);
            $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
            return $stmt->fetchColumn() > 0;
        } catch (Exception $e) {
            return false;
        }
    }
    
    // ==========================================
    // Security and Optimization Methods
    // ==========================================
    
    private function createSecurityFiles() {
        // إنشاء ملف robots.txt
        $robotsContent = "User-agent: *\n";
        $robotsContent .= "Disallow: /config/\n";
        $robotsContent .= "Disallow: /logs/\n";
        $robotsContent .= "Disallow: /sessions/\n";
        $robotsContent .= "Disallow: /backups/\n";
        $robotsContent .= "Disallow: /scripts/\n";
        $robotsContent .= "Disallow: /api/\n";
        file_put_contents($this->baseDir . '/robots.txt', $robotsContent);
        
        // إنشاء ملف .gitignore
        $gitignoreContent = "# WaSys Generated .gitignore\n";
        $gitignoreContent .= "config/database.php\n";
        $gitignoreContent .= "config/security.php\n";
        $gitignoreContent .= "logs/\n";
        $gitignoreContent .= "sessions/\n";
        $gitignoreContent .= "cache/\n";
        $gitignoreContent .= "temp/\n";
        $gitignoreContent .= "backups/\n";
        $gitignoreContent .= "uploads/\n";
        $gitignoreContent .= "whatsapp-client/node_modules/\n";
        $gitignoreContent .= "whatsapp-client/.env\n";
        $gitignoreContent .= "whatsapp-client/sessions/\n";
        file_put_contents($this->baseDir . '/.gitignore', $gitignoreContent);
    }
    
    private function setSecurePermissions() {
        // تعيين صلاحيات آمنة للملفات والمجلدات
        $secureFiles = [
            $this->configDir . '/database.php' => 0600,
            $this->configDir . '/security.php' => 0600,
            $this->configDir . '/config.php' => 0644
        ];
        
        foreach ($secureFiles as $file => $permission) {
            if (file_exists($file)) {
                chmod($file, $permission);
            }
        }
        
        // صلاحيات المجلدات
        $secureDirs = [
            $this->baseDir . '/logs' => 0755,
            $this->baseDir . '/sessions' => 0755,
            $this->baseDir . '/uploads' => 0755,
            $this->baseDir . '/cache' => 0755,
            $this->baseDir . '/temp' => 0755,
            $this->baseDir . '/backups' => 0700
        ];
        
        foreach ($secureDirs as $dir => $permission) {
            if (is_dir($dir)) {
                chmod($dir, $permission);
            }
        }
    }
    
    private function initializeSecurityLog() {
        $logContent = "# WaSys Security Log\n";
        $logContent .= "# Installation completed: " . date('Y-m-d H:i:s') . "\n";
        $logContent .= "# Installer version: " . INSTALLER_VERSION . "\n\n";
        file_put_contents($this->baseDir . '/logs/security.log', $logContent);
    }
    
    private function optimizePHPSettings() {
        // إنشاء ملف .user.ini للإعدادات المحسنة
        $iniContent = "; WaSys PHP Optimization\n";
        $iniContent .= "memory_limit = 256M\n";
        $iniContent .= "max_execution_time = 300\n";
        $iniContent .= "post_max_size = 20M\n";
        $iniContent .= "upload_max_filesize = 10M\n";
        $iniContent .= "session.gc_maxlifetime = 3600\n";
        $iniContent .= "session.cookie_httponly = 1\n";
        $iniContent .= "session.cookie_secure = 0\n";
        $iniContent .= "session.use_strict_mode = 1\n";
        file_put_contents($this->baseDir . '/.user.ini', $iniContent);
    }
    
    private function initializeCache() {
        // إنشاء ملفات التخزين المؤقت الأساسية
        $cacheStructure = [
            'analytics' => ['daily.cache', 'weekly.cache', 'monthly.cache'],
            'templates' => ['compiled.cache'],
            'data' => ['contacts.cache', 'campaigns.cache']
        ];
        
        foreach ($cacheStructure as $dir => $files) {
            $dirPath = $this->baseDir . '/cache/' . $dir;
            if (!is_dir($dirPath)) {
                mkdir($dirPath, 0755, true);
            }
            
            foreach ($files as $file) {
                $filePath = $dirPath . '/' . $file;
                if (!file_exists($filePath)) {
                    file_put_contents($filePath, '<?php // Cache file - ' . date('Y-m-d H:i:s') . "\n");
                }
            }
        }
    }
    
    private function optimizeDatabase() {
        try {
            $config = $this->installConfig['db'];
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);
            
            // تحسين جداول قاعدة البيانات
            $tables = array_keys($this->databaseTables);
            foreach ($tables as $table) {
                $pdo->exec("OPTIMIZE TABLE `$table`");
            }
            
            // تحليل الجداول
            foreach ($tables as $table) {
                $pdo->exec("ANALYZE TABLE `$table`");
            }
            
        } catch (Exception $e) {
            $this->addWarning("Database optimization failed: " . $e->getMessage());
        }
    }
    
    private function logInstallationComplete() {
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'event' => 'installation_complete',
            'version' => INSTALLER_VERSION,
            'php_version' => PHP_VERSION,
            'server' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
        ];
        
        $logContent = "Installation completed successfully:\n";
        $logContent .= json_encode($logEntry, JSON_PRETTY_PRINT) . "\n\n";
        
        file_put_contents($this->baseDir . '/logs/installation.log', $logContent, FILE_APPEND);
        
        // تسجيل في قاعدة البيانات
        try {
            $config = $this->installConfig['db'];
            $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $config['user'], $config['pass']);
            
            $stmt = $pdo->prepare("INSERT INTO activity_log (action, description, ip_address, created_at) VALUES (?, ?, ?, NOW())");
            $stmt->execute([
                'system_installation',
                'WaSys installation completed successfully - Version ' . INSTALLER_VERSION,
                $_SERVER['REMOTE_ADDR'] ?? 'CLI'
            ]);
        } catch (Exception $e) {
            // تجاهل أخطاء التسجيل
        }
    }
    
    // ==========================================
    // Web Interface Methods
    // ==========================================
    
    private function displayDatabaseForm() {
        if ($this->isCommandLine) return;
        
        ?>
        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0;">
            <h3>🗄️ Database Configuration</h3>
            <form method="POST" style="max-width: 500px;">
                <input type="hidden" name="db_configured" value="1">
                
                <div style="margin-bottom: 15px;">
                    <label>Database Host:</label>
                    <input type="text" name="db_host" value="localhost" style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label>Database Port:</label>
                    <input type="number" name="db_port" value="3306" style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label>Database Name:</label>
                    <input type="text" name="db_name" value="wasys_db" style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label>Database Username:</label>
                    <input type="text" name="db_user" required style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label>Database Password:</label>
                    <input type="password" name="db_pass" style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <button type="submit" style="background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">
                    Continue Installation
                </button>
            </form>
        </div>
        <?php
    }
    
    private function displayAdminUserForm() {
        if ($this->isCommandLine) return;
        
        ?>
        <div style="background: #f8f9fa; padding: 20px; border-radius: 8px; margin: 20px 0;">
            <h3>👤 Admin User Creation</h3>
            <form method="POST" style="max-width: 500px;">
                <input type="hidden" name="admin_configured" value="1">
                
                <div style="margin-bottom: 15px;">
                    <label>Username:</label>
                    <input type="text" name="admin_username" required style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label>Email:</label>
                    <input type="email" name="admin_email" required style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label>Full Name:</label>
                    <input type="text" name="admin_full_name" required style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label>Password:</label>
                    <input type="password" name="admin_password" required minlength="8" style="width: 100%; padding: 8px; margin-top: 5px;">
                    <small style="color: #666;">Minimum 8 characters</small>
                </div>
                
                <button type="submit" style="background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer;">
                    Create Admin User
                </button>
            </form>
        </div>
        <?php
    }
}

// ==========================================
// Installer Execution
// ==========================================

// تشغيل التثبيت
if ($isCommandLine) {
    echo "┌─────────────────────────────────────────┐\n";
    echo "│          WaSys Installation CLI         │\n";
    echo "│              Version " . INSTALLER_VERSION . "             │\n";
    echo "└─────────────────────────────────────────┘\n\n";
    
    echo "Starting WaSys installation...\n";
    echo "Press Enter to continue or Ctrl+C to cancel: ";
    fgets(STDIN);
} else {
    ?>
    <!DOCTYPE html>
    <html lang="ar" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>WaSys Installation - نظام إدارة التسويق عبر الواتساب</title>
        <style>
            * { box-sizing: border-box; }
            body { 
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
                margin: 0; 
                padding: 20px; 
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
            }
            .container { 
                max-width: 900px; 
                margin: 0 auto; 
                background: white; 
                padding: 30px; 
                border-radius: 12px; 
                box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            }
            .header { 
                text-align: center; 
                margin-bottom: 40px; 
                padding-bottom: 20px;
                border-bottom: 2px solid #eee;
            }
            .header h1 { 
                color: #333; 
                margin: 0 0 10px 0; 
                font-size: 2.5em;
            }
            .header p { 
                color: #666; 
                margin: 0;
                font-size: 1.1em;
            }
            .version-badge {
                display: inline-block;
                background: #007bff;
                color: white;
                padding: 4px 12px;
                border-radius: 20px;
                font-size: 0.8em;
                margin-top: 10px;
            }
            .output { 
                background: #1a1a1a; 
                color: #00ff00; 
                padding: 25px; 
                border-radius: 8px; 
                font-family: 'Courier New', monospace; 
                white-space: pre-wrap; 
                max-height: 500px; 
                overflow-y: auto; 
                border: 2px solid #333;
                font-size: 14px;
                line-height: 1.4;
            }
            .success { color: #28a745; font-weight: bold; } 
            .error { color: #dc3545; font-weight: bold; } 
            .warning { color: #ffc107; font-weight: bold; }
            .info { color: #17a2b8; }
            .progress-bar {
                width: 100%;
                height: 10px;
                background: #eee;
                border-radius: 5px;
                margin: 20px 0;
                overflow: hidden;
            }
            .progress-fill {
                height: 100%;
                background: linear-gradient(90deg, #007bff, #28a745);
                width: 0%;
                transition: width 0.3s ease;
            }
            .status-card {
                background: #f8f9fa;
                border: 1px solid #dee2e6;
                border-radius: 8px;
                padding: 20px;
                margin: 20px 0;
            }
            .btn {
                background: #007bff;
                color: white;
                padding: 12px 24px;
                border: none;
                border-radius: 6px;
                cursor: pointer;
                font-size: 16px;
                text-decoration: none;
                display: inline-block;
                transition: background 0.3s;
            }
            .btn:hover {
                background: #0056b3;
            }
            .btn-success {
                background: #28a745;
            }
            .btn-success:hover {
                background: #1e7e34;
            }
        </style>
        <script>
            function updateProgress(step, total) {
                const percentage = (step / total) * 100;
                document.querySelector('.progress-fill').style.width = percentage + '%';
            }
        </script>
    </head>
    <body>
        <div class="container">
            <div class="header">
                <h1>🚀 WaSys Installation</h1>
                <p>نظام إدارة التسويق عبر الواتساب</p>
                <span class="version-badge">Version <?= INSTALLER_VERSION ?></span>
            </div>
            
            <div class="progress-bar">
                <div class="progress-fill"></div>
            </div>
            
            <div class="output" id="output">
    <?php
}

try {
    $installer = new WaSysCompleteInstaller($baseDir, $isCommandLine);
    $success = $installer->run();
    
    if (!$isCommandLine) {
        echo "</div>";
        
        if ($success) {
            echo "<div class='status-card success'>";
            echo "<h3 style='color: #28a745; margin-top: 0;'>✅ Installation Completed Successfully!</h3>";
            echo "<p>Your WaSys installation is now complete and ready to use.</p>";
            echo "<div style='margin-top: 20px;'>";
            echo "<a href='../index.php' class='btn btn-success'>Access WaSys Dashboard</a> ";
            echo "<a href='../api/health-check.php' class='btn' style='margin-right: 10px;'>System Health Check</a>";
            echo "</div>";
            echo "</div>";
            
            echo "<div class='status-card'>";
            echo "<h4>📋 Next Steps:</h4>";
            echo "<ol>";
            echo "<li>Access the dashboard using the admin credentials you created</li>";
            echo "<li>Configure WhatsApp connection in the settings</li>";
            echo "<li>Import your contacts or create contact groups</li>";
            echo "<li>Create your first campaign</li>";
            echo "<li>Monitor system health regularly</li>";
            echo "</ol>";
            echo "</div>";
            
            echo "<div class='status-card'>";
            echo "<h4>🔧 System Information:</h4>";
            echo "<ul>";
            echo "<li><strong>PHP Version:</strong> " . PHP_VERSION . "</li>";
            echo "<li><strong>Installation Time:</strong> " . date('Y-m-d H:i:s') . "</li>";
            echo "<li><strong>Base URL:</strong> " . $installer->getBaseUrl() . "</li>";
            echo "</ul>";
            echo "</div>";
            
        } else {
            echo "<div class='status-card error'>";
            echo "<h3 style='color: #dc3545; margin-top: 0;'>❌ Installation Failed!</h3>";
            echo "<p>The installation encountered errors. Please review the output above and try again.</p>";
            echo "<div style='margin-top: 20px;'>";
            echo "<a href='javascript:location.reload()' class='btn'>Retry Installation</a>";
            echo "</div>";
            echo "</div>";
            
            echo "<div class='status-card'>";
            echo "<h4>🔍 Common Solutions:</h4>";
            echo "<ul>";
            echo "<li>Ensure database credentials are correct</li>";
            echo "<li>Check file and directory permissions</li>";
            echo "<li>Verify PHP extensions are installed</li>";
            echo "<li>Check server error logs for details</li>";
            echo "</ul>";
            echo "</div>";
        }
        
        echo "<script>updateProgress(15, 15);</script>";
        echo "</div></body></html>";
    }
    
    exit($success ? 0 : 1);
    
} catch (Exception $e) {
    $message = "Critical installation error: " . $e->getMessage();
    
    if ($isCommandLine) {
        echo "\n\n┌─────────────────────────────────────────┐\n";
        echo "│            CRITICAL ERROR               │\n";
        echo "└─────────────────────────────────────────┘\n";
        echo $message . "\n";
        echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    } else {
        echo "</div>";
        echo "<div class='status-card error'>";
        echo "<h3 style='color: #dc3545; margin-top: 0;'>💥 Critical Installation Error</h3>";
        echo "<p><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<details style='margin-top: 15px;'>";
        echo "<summary style='cursor: pointer; color: #666;'>Show Technical Details</summary>";
        echo "<pre style='background: #f8f9fa; padding: 15px; border-radius: 4px; font-size: 12px; overflow-x: auto;'>";
        echo htmlspecialchars($e->getTraceAsString());
        echo "</pre>";
        echo "</details>";
        echo "<div style='margin-top: 20px;'>";
        echo "<a href='javascript:location.reload()' class='btn'>Retry Installation</a>";
        echo "</div>";
        echo "</div></div></body></html>";
    }
    
    exit(1);
}
?>