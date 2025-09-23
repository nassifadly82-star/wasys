<?php
/**
 * =====================================================
 * WaSys - Enhanced Database Connection Manager
 * =====================================================
 * مدير اتصال قاعدة البيانات المحسّن مع الأمان والأداء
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

// تضمين ملف الإعدادات
require_once __DIR__ . '/config.php';

/**
 * فئة إدارة قاعدة البيانات المحسّنة
 */
class WaSysDatabase {
    private static $instance = null;
    private $connection = null;
    private $transactionLevel = 0;
    private $queryCount = 0;
    private $totalQueryTime = 0;
    private $lastError = null;
    private $connectionAttempts = 0;
    private $maxRetries = 3;
    
    /**
     * منع إنشاء كائن مباشر (Singleton Pattern)
     */
    private function __construct() {
        $this->connect();
    }
    
    /**
     * منع نسخ الكائن
     */
    private function __clone() {}
    
    /**
     * منع إلغاء التسلسل
     */
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
    
    /**
     * الحصول على نسخة واحدة من الفئة
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * إنشاء الاتصال بقاعدة البيانات
     */
    private function connect() {
        $this->connectionAttempts++;
        
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            
            $this->connection = new PDO($dsn, DB_USER, DB_PASS, DB_OPTIONS);
            
            // تعيين إعدادات إضافية
            $this->connection->exec("SET time_zone = '+00:00'");
            $this->connection->exec("SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
            $this->connection->exec("SET SESSION innodb_lock_wait_timeout = 50");
            
            // تسجيل نجاح الاتصال
            $this->logDatabaseActivity('Connected successfully', 'INFO');
            
            // تحديث إحصائيات الاتصال
            $this->updateConnectionStats();
            
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            $this->logDatabaseActivity('Connection failed: ' . $e->getMessage(), 'ERROR');
            
            // إعادة المحاولة إذا لم نصل للحد الأقصى
            if ($this->connectionAttempts < $this->maxRetries) {
                sleep(1); // انتظار ثانية واحدة
                return $this->connect();
            }
            
            // فشل الاتصال نهائياً
            if (DEBUG_MODE) {
                throw new Exception("Database connection failed after {$this->maxRetries} attempts: " . $e->getMessage());
            } else {
                // في الإنتاج، توجيه لصفحة خطأ عامة
                header('Location: /error.html?code=503');
                exit;
            }
        }
    }
    
    /**
     * الحصول على كائن الاتصال
     */
    public function getConnection() {
        // التحقق من صحة الاتصال
        if (!$this->isConnected()) {
            $this->reconnect();
        }
        
        return $this->connection;
    }
    
    /**
     * التحقق من صحة الاتصال
     */
    public function isConnected() {
        try {
            if ($this->connection === null) {
                return false;
            }
            
            // اختبار بسيط للاتصال
            $this->connection->query("SELECT 1");
            return true;
            
        } catch (PDOException $e) {
            $this->logDatabaseActivity('Connection test failed: ' . $e->getMessage(), 'WARNING');
            return false;
        }
    }
    
    /**
     * إعادة الاتصال
     */
    public function reconnect() {
        $this->closeConnection();
        $this->connectionAttempts = 0;
        $this->connect();
    }
    
    /**
     * إغلاق الاتصال
     */
    public function closeConnection() {
        if ($this->connection !== null) {
            $this->logDatabaseActivity('Connection closed', 'INFO');
            $this->connection = null;
        }
    }
    
    /**
     * تنفيذ استعلام مع مراقبة الأداء
     */
    public function query($sql, $params = []) {
        $startTime = microtime(true);
        
        try {
            if (!$this->isConnected()) {
                throw new Exception('Database not connected');
            }
            
            $stmt = $this->connection->prepare($sql);
            $success = $stmt->execute($params);
            
            $endTime = microtime(true);
            $queryTime = ($endTime - $startTime) * 1000; // تحويل لميلي ثانية
            
            // تحديث إحصائيات الاستعلامات
            $this->queryCount++;
            $this->totalQueryTime += $queryTime;
            
            // تسجيل الاستعلامات البطيئة
            if ($queryTime > 1000) { // أكثر من ثانية
                $this->logDatabaseActivity(
                    "Slow query detected: {$queryTime}ms - " . substr($sql, 0, 100),
                    'WARNING'
                );
            }
            
            // تسجيل في وضع التطوير
            if (DEBUG_MODE) {
                $this->logDatabaseActivity(
                    "Query executed: {$queryTime}ms - " . substr($sql, 0, 100),
                    'DEBUG'
                );
            }
            
            return $stmt;
            
        } catch (PDOException $e) {
            $this->lastError = $e->getMessage();
            $this->logDatabaseActivity(
                "Query failed: " . $e->getMessage() . " | SQL: " . substr($sql, 0, 100),
                'ERROR'
            );
            throw $e;
        }
    }
    
    /**
     * تنفيذ استعلام SELECT وإرجاع النتائج
     */
    public function select($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * تنفيذ استعلام SELECT وإرجاع سجل واحد
     */
    public function selectOne($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }
    
    /**
     * تنفيذ استعلام INSERT وإرجاع ID الجديد
     */
    public function insert($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $this->connection->lastInsertId();
    }
    
    /**
     * تنفيذ استعلام UPDATE/DELETE وإرجاع عدد الصفوف المتأثرة
     */
    public function execute($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->rowCount();
    }
    
    /**
     * بدء معاملة قاعدة البيانات
     */
    public function beginTransaction() {
        if ($this->transactionLevel === 0) {
            $this->connection->beginTransaction();
            $this->logDatabaseActivity('Transaction started', 'DEBUG');
        }
        $this->transactionLevel++;
        return true;
    }
    
    /**
     * تأكيد المعاملة
     */
    public function commit() {
        if ($this->transactionLevel === 1) {
            $result = $this->connection->commit();
            $this->logDatabaseActivity('Transaction committed', 'DEBUG');
            $this->transactionLevel = 0;
            return $result;
        }
        $this->transactionLevel--;
        return true;
    }
    
    /**
     * إلغاء المعاملة
     */
    public function rollback() {
        if ($this->transactionLevel === 1) {
            $result = $this->connection->rollback();
            $this->logDatabaseActivity('Transaction rolled back', 'WARNING');
            $this->transactionLevel = 0;
            return $result;
        }
        $this->transactionLevel--;
        return true;
    }
    
    /**
     * التحقق من وجود الجداول المطلوبة
     */
    public function checkRequiredTables() {
        $requiredTables = [
            'whatsapp_sessions', 'contacts', 'contact_groups', 'sent_messages',
            'scheduled_messages', 'incoming_messages', 'message_attachments',
            'message_templates', 'campaigns', 'campaign_stats', 'daily_stats',
            'activity_log', 'system_logs', 'settings', 'users', 'user_sessions'
        ];
        
        try {
            $existingTables = $this->select("SHOW TABLES");
            $tableNames = array_column($existingTables, 'Tables_in_' . DB_NAME);
            
            $missingTables = array_diff($requiredTables, $tableNames);
            
            return [
                'existing' => $tableNames,
                'missing' => $missingTables,
                'all_exist' => empty($missingTables),
                'required_count' => count($requiredTables),
                'existing_count' => count($tableNames)
            ];
            
        } catch (Exception $e) {
            $this->logDatabaseActivity('Failed to check tables: ' . $e->getMessage(), 'ERROR');
            return [
                'existing' => [],
                'missing' => $requiredTables,
                'all_exist' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * الحصول على معلومات قاعدة البيانات
     */
    public function getDatabaseInfo() {
        try {
            $info = $this->selectOne("SELECT DATABASE() as db_name, VERSION() as version");
            
            // معلومات إضافية
            $charset = $this->selectOne("SELECT @@character_set_database as charset, @@collation_database as collation");
            $status = $this->selectOne("SHOW STATUS LIKE 'Threads_connected'");
            $variables = $this->select("SHOW VARIABLES WHERE Variable_name IN ('max_connections', 'innodb_buffer_pool_size', 'query_cache_size')");
            
            return [
                'database_name' => $info['db_name'],
                'version' => $info['version'],
                'charset' => $charset['charset'],
                'collation' => $charset['collation'],
                'connections' => $status['Value'],
                'variables' => $variables,
                'query_count' => $this->queryCount,
                'total_query_time' => round($this->totalQueryTime, 2) . 'ms',
                'avg_query_time' => $this->queryCount > 0 ? round($this->totalQueryTime / $this->queryCount, 2) . 'ms' : '0ms'
            ];
            
        } catch (Exception $e) {
            return [
                'error' => $e->getMessage(),
                'query_count' => $this->queryCount,
                'total_query_time' => round($this->totalQueryTime, 2) . 'ms'
            ];
        }
    }
    
    /**
     * تحسين قاعدة البيانات
     */
    public function optimizeDatabase() {
        try {
            $tables = $this->select("SHOW TABLES");
            $optimized = [];
            
            foreach ($tables as $table) {
                $tableName = $table['Tables_in_' . DB_NAME];
                $result = $this->selectOne("OPTIMIZE TABLE `$tableName`");
                $optimized[] = [
                    'table' => $tableName,
                    'status' => $result['Msg_text']
                ];
            }
            
            $this->logDatabaseActivity('Database optimization completed', 'INFO');
            return $optimized;
            
        } catch (Exception $e) {
            $this->logDatabaseActivity('Database optimization failed: ' . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * تحليل أداء قاعدة البيانات
     */
    public function analyzePerformance() {
        try {
            // الاستعلامات البطيئة
            $slowQueries = $this->selectOne("SHOW STATUS LIKE 'Slow_queries'");
            
            // استخدام الذاكرة
            $memoryStatus = $this->select("
                SHOW STATUS WHERE Variable_name IN (
                    'Innodb_buffer_pool_pages_total',
                    'Innodb_buffer_pool_pages_free',
                    'Innodb_buffer_pool_pages_data'
                )
            ");
            
            // حالة الجداول
            $tableStatus = $this->select("
                SELECT 
                    table_name,
                    table_rows,
                    data_length,
                    index_length,
                    (data_length + index_length) as total_size
                FROM information_schema.tables 
                WHERE table_schema = '" . DB_NAME . "'
                ORDER BY total_size DESC
            ");
            
            return [
                'slow_queries' => $slowQueries['Value'],
                'memory_status' => $memoryStatus,
                'table_status' => $tableStatus,
                'connection_stats' => [
                    'query_count' => $this->queryCount,
                    'total_time' => $this->totalQueryTime,
                    'avg_time' => $this->queryCount > 0 ? $this->totalQueryTime / $this->queryCount : 0
                ]
            ];
            
        } catch (Exception $e) {
            $this->logDatabaseActivity('Performance analysis failed: ' . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * إنشاء نسخة احتياطية من قاعدة البيانات
     */
    public function createBackup($includeTables = []) {
        try {
            $backupFile = BACKUP_DIR . 'backup_' . date('Y-m-d_H-i-s') . '.sql';
            
            // الحصول على قائمة الجداول
            if (empty($includeTables)) {
                $tables = $this->select("SHOW TABLES");
                $includeTables = array_column($tables, 'Tables_in_' . DB_NAME);
            }
            
            $backup = "-- WaSys Database Backup\n";
            $backup .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
            $backup .= "-- Database: " . DB_NAME . "\n\n";
            $backup .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
            
            foreach ($includeTables as $table) {
                // هيكل الجدول
                $createTable = $this->selectOne("SHOW CREATE TABLE `$table`");
                $backup .= "-- Structure for table `$table`\n";
                $backup .= "DROP TABLE IF EXISTS `$table`;\n";
                $backup .= $createTable['Create Table'] . ";\n\n";
                
                // بيانات الجدول
                $data = $this->select("SELECT * FROM `$table`");
                if (!empty($data)) {
                    $backup .= "-- Data for table `$table`\n";
                    $backup .= "INSERT INTO `$table` VALUES\n";
                    
                    $values = [];
                    foreach ($data as $row) {
                        $escapedRow = array_map(function($value) {
                            return $value === null ? 'NULL' : "'" . addslashes($value) . "'";
                        }, $row);
                        $values[] = "(" . implode(',', $escapedRow) . ")";
                    }
                    
                    $backup .= implode(",\n", $values) . ";\n\n";
                }
            }
            
            $backup .= "SET FOREIGN_KEY_CHECKS=1;\n";
            
            // حفظ النسخة الاحتياطية
            if (file_put_contents($backupFile, $backup)) {
                // ضغط الملف إذا كان مطلوباً
                if (BACKUP_COMPRESSION && function_exists('gzencode')) {
                    $compressed = gzencode($backup, 9);
                    file_put_contents($backupFile . '.gz', $compressed);
                    unlink($backupFile);
                    $backupFile .= '.gz';
                }
                
                $this->logDatabaseActivity("Backup created: $backupFile", 'INFO');
                return $backupFile;
            } else {
                throw new Exception('Failed to write backup file');
            }
            
        } catch (Exception $e) {
            $this->logDatabaseActivity('Backup failed: ' . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * استعادة نسخة احتياطية
     */
    public function restoreBackup($backupFile) {
        try {
            if (!file_exists($backupFile)) {
                throw new Exception('Backup file not found');
            }
            
            // قراءة محتوى النسخة الاحتياطية
            if (pathinfo($backupFile, PATHINFO_EXTENSION) === 'gz') {
                $content = gzdecode(file_get_contents($backupFile));
            } else {
                $content = file_get_contents($backupFile);
            }
            
            // تنفيذ الاستعلامات
            $this->beginTransaction();
            
            $statements = explode(';', $content);
            foreach ($statements as $statement) {
                $statement = trim($statement);
                if (!empty($statement) && !str_starts_with($statement, '--')) {
                    $this->query($statement);
                }
            }
            
            $this->commit();
            $this->logDatabaseActivity("Backup restored: $backupFile", 'INFO');
            return true;
            
        } catch (Exception $e) {
            $this->rollback();
            $this->logDatabaseActivity('Restore failed: ' . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * تنظيف قاعدة البيانات من البيانات القديمة
     */
    public function cleanupOldData() {
        try {
            $cleanupResults = [];
            
            // تنظيف الرسائل المحذوفة القديمة
            $deletedMessages = $this->execute("
                DELETE FROM sent_messages 
                WHERE is_deleted = 1 
                AND deleted_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
            ");
            $cleanupResults['deleted_messages'] = $deletedMessages;
            
            // تنظيف السجلات القديمة
            $oldLogs = $this->execute("
                DELETE FROM system_logs 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
            ", [LOG_RETENTION_DAYS]);
            $cleanupResults['old_logs'] = $oldLogs;
            
            // تنظيف الجلسات المنتهية الصلاحية
            $expiredSessions = $this->execute("
                DELETE FROM user_sessions 
                WHERE expires_at < NOW()
            ");
            $cleanupResults['expired_sessions'] = $expiredSessions;
            
            // تنظيف الإحصائيات القديمة (الاحتفاظ بسنة واحدة)
            $oldStats = $this->execute("
                DELETE FROM daily_stats 
                WHERE date < DATE_SUB(CURDATE(), INTERVAL 365 DAY)
            ");
            $cleanupResults['old_stats'] = $oldStats;
            
            $total = array_sum($cleanupResults);
            $this->logDatabaseActivity("Database cleanup completed: $total records removed", 'INFO');
            
            return $cleanupResults;
            
        } catch (Exception $e) {
            $this->logDatabaseActivity('Database cleanup failed: ' . $e->getMessage(), 'ERROR');
            throw $e;
        }
    }
    
    /**
     * تحديث إحصائيات الاتصال
     */
    private function updateConnectionStats() {
        try {
            $this->execute("
                INSERT INTO system_logs (log_type, component, message, created_at) 
                VALUES ('info', 'database', 'Database connection established', NOW())
            ");
        } catch (Exception $e) {
            // تجاهل الخطأ إذا لم يكن الجدول موجوداً بعد
        }
    }
    
    /**
     * تسجيل أنشطة قاعدة البيانات
     */
    private function logDatabaseActivity($message, $level = 'INFO') {
        if (function_exists('logMessage')) {
            logMessage("DB: $message", $level, 'database');
        } else {
            error_log("[" . date('Y-m-d H:i:s') . "] [$level] DB: $message");
        }
    }
    
    /**
     * الحصول على آخر خطأ
     */
    public function getLastError() {
        return $this->lastError;
    }
    
    /**
     * الحصول على إحصائيات الأداء
     */
    public function getPerformanceStats() {
        return [
            'query_count' => $this->queryCount,
            'total_query_time' => round($this->totalQueryTime, 2),
            'average_query_time' => $this->queryCount > 0 ? round($this->totalQueryTime / $this->queryCount, 2) : 0,
            'connection_attempts' => $this->connectionAttempts,
            'transaction_level' => $this->transactionLevel,
            'memory_usage' => formatFileSize(memory_get_usage()),
            'peak_memory' => formatFileSize(memory_get_peak_usage())
        ];
    }
    
    /**
     * تنظيف الموارد عند إنهاء البرنامج
     */
    public function __destruct() {
        if ($this->connection !== null) {
            $stats = $this->getPerformanceStats();
            $this->logDatabaseActivity(
                "Session ended - Queries: {$stats['query_count']}, Total time: {$stats['total_query_time']}ms",
                'DEBUG'
            );
        }
    }
}

// =====================================================
// دوال مساعدة عامة
// =====================================================

/**
 * دالة سريعة لتنفيذ استعلام
 */
function dbQuery($sql, $params = []) {
    return WaSysDatabase::getInstance()->query($sql, $params);
}

/**
 * دالة سريعة لاستعلام SELECT
 */
function dbSelect($sql, $params = []) {
    return WaSysDatabase::getInstance()->select($sql, $params);
}

/**
 * دالة سريعة لاستعلام SELECT واحد
 */
function dbSelectOne($sql, $params = []) {
    return WaSysDatabase::getInstance()->selectOne($sql, $params);
}

/**
 * دالة سريعة لاستعلام INSERT
 */
function dbInsert($sql, $params = []) {
    return WaSysDatabase::getInstance()->insert($sql, $params);
}

/**
 * دالة سريعة لاستعلام UPDATE/DELETE
 */
function dbExecute($sql, $params = []) {
    return WaSysDatabase::getInstance()->execute($sql, $params);
}

/**
 * دالة للتحقق من صحة الاتصال
 */
function dbHealthCheck() {
    try {
        $db = WaSysDatabase::getInstance();
        return [
            'connected' => $db->isConnected(),
            'info' => $db->getDatabaseInfo(),
            'performance' => $db->getPerformanceStats(),
            'tables' => $db->checkRequiredTables()
        ];
    } catch (Exception $e) {
        return [
            'connected' => false,
            'error' => $e->getMessage()
        ];
    }
}

// =====================================================
// تهيئة الاتصال العام
// =====================================================

try {
    // إنشاء الاتصال العام للاستخدام في التطبيق
    $database = WaSysDatabase::getInstance();
    $pdo = $database->getConnection();
    
    // التحقق من الجداول المطلوبة في وضع التطوير
    if (DEBUG_MODE) {
        $tableCheck = $database->checkRequiredTables();
        if (!$tableCheck['all_exist']) {
            $missing = implode(', ', $tableCheck['missing']);
            logError("Missing database tables: $missing");
            
            if (count($tableCheck['missing']) > 5) {
                // إذا كان معظم الجداول مفقود، توجيه لصفحة التثبيت
                if (!isset($_GET['install'])) {
                    header('Location: /install.php');
                    exit;
                }
            }
        }
    }
    
} catch (Exception $e) {
    // في حالة فشل الاتصال
    if (function_exists('logError')) {
        logError("Critical database error: " . $e->getMessage());
    }
    
    $pdo = null;
    $database = null;
    
    if (!DEBUG_MODE) {
        header('Location: /error.html?code=503');
        exit;
    }
}

// =====================================================
// تسجيل حالة الاتصال
// =====================================================

if (DEBUG_MODE && $database) {
    $dbInfo = $database->getDatabaseInfo();
    logMessage("Database connected: {$dbInfo['database_name']} v{$dbInfo['version']}", 'DEBUG', 'database');
}
?>