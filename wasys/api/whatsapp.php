<?php
/**
 * =====================================================
 * WaSys - WhatsApp Connection API
 * =====================================================
 * API إدارة الاتصال بالواتساب مع التكامل الحقيقي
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

// Headers الأمان والـ CORS
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// معالجة OPTIONS request للـ CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// تضمين الملفات المطلوبة
require_once '../config/database.php';
require_once '../config/config.php';
require_once '../middleware/security.php';

/**
 * فئة API الواتساب المحسّنة
 */
class WhatsAppAPI {
    private $db;
    private $sessionPath;
    private $nodeClientPath;
    private $allowedActions;
    private $startTime;
    
    public function __construct($database) {
        $this->db = $database;
        $this->sessionPath = WHATSAPP_SESSION_PATH;
        $this->nodeClientPath = BASE_DIR . '/whatsapp-client/';
        $this->startTime = microtime(true);
        
        // الإجراءات المسموحة لكل HTTP method
        $this->allowedActions = [
            'GET' => ['status', 'qr', 'refresh_qr', 'health', 'limits'],
            'POST' => ['connect', 'disconnect', 'send', 'test'],
            'PUT' => ['update_settings'],
            'DELETE' => ['cleanup']
        ];
        
        // إنشاء المجلدات المطلوبة
        $this->createRequiredDirectories();
    }
    
    /**
     * إنشاء المجلدات المطلوبة
     */
    private function createRequiredDirectories() {
        $directories = [
            $this->sessionPath,
            $this->sessionPath . 'requests/',
            $this->sessionPath . 'responses/',
            $this->sessionPath . 'temp/',
            $this->sessionPath . 'incoming/',
            $this->sessionPath . 'qr/',
            $this->nodeClientPath
        ];
        
        foreach ($directories as $dir) {
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
                file_put_contents($dir . '.htaccess', "Order deny,allow\nDeny from all");
                file_put_contents($dir . 'index.php', '<?php /* Access Denied */ ?>');
            }
        }
    }
    
    /**
     * معالجة الطلب الرئيسي
     */
    public function handleRequest() {
        $method = $_SERVER['REQUEST_METHOD'];
        $action = $_GET['action'] ?? '';
        
        // تسجيل الطلب
        $this->logActivity("WhatsApp API request: $method $action from " . $this->getRealIP());
        
        try {
            // التحقق من صحة الإجراء
            if (!$this->isValidAction($method, $action)) {
                return $this->errorResponse('Invalid action or method', 400, [
                    'allowed_methods' => array_keys($this->allowedActions),
                    'allowed_actions' => $this->allowedActions[$method] ?? []
                ]);
            }
            
            // توجيه الطلب حسب الطريقة
            switch ($method) {
                case 'GET':
                    return $this->handleGET($action);
                case 'POST':
                    return $this->handlePOST($action);
                case 'PUT':
                    return $this->handlePUT($action);
                case 'DELETE':
                    return $this->handleDELETE($action);
                default:
                    return $this->errorResponse('Method not allowed', 405);
            }
            
        } catch (Exception $e) {
            $this->logError('WhatsApp API error: ' . $e->getMessage());
            return $this->errorResponse('Internal server error', 500);
        }
    }
    
    /**
     * معالجة طلبات GET
     */
    private function handleGET($action) {
        switch ($action) {
            case 'status':
                return $this->getConnectionStatus();
                
            case 'qr':
                return $this->getQRCode();
                
            case 'refresh_qr':
                return $this->refreshQRCode();
                
            case 'health':
                return $this->getHealthStatus();
                
            case 'limits':
                return $this->getSendingLimits();
                
            default:
                return $this->errorResponse('Unknown GET action', 400);
        }
    }
    
    /**
     * معالجة طلبات POST
     */
    private function handlePOST($action) {
        switch ($action) {
            case 'connect':
                return $this->initiateConnection();
                
            case 'disconnect':
                return $this->disconnectWhatsApp();
                
            case 'send':
                return $this->sendMessage();
                
            case 'test':
                return $this->testConnection();
                
            default:
                return $this->errorResponse('Unknown POST action', 400);
        }
    }
    
    /**
     * معالجة طلبات PUT
     */
    private function handlePUT($action) {
        switch ($action) {
            case 'update_settings':
                return $this->updateSettings();
                
            default:
                return $this->errorResponse('Unknown PUT action', 400);
        }
    }
    
    /**
     * معالجة طلبات DELETE
     */
    private function handleDELETE($action) {
        switch ($action) {
            case 'cleanup':
                return $this->cleanupSession();
                
            default:
                return $this->errorResponse('Unknown DELETE action', 400);
        }
    }
    
    /**
     * الحصول على حالة الاتصال
     */
    private function getConnectionStatus() {
        try {
            // فحص ملف الحالة من Node.js
            $statusFile = $this->sessionPath . 'status.json';
            $healthFile = $this->sessionPath . 'health.json';
            
            $status = [
                'is_connected' => false,
                'last_seen' => null,
                'phone_number' => null,
                'qr_code' => null,
                'session_data' => null,
                'health' => null,
                'uptime' => null
            ];
            
            // قراءة حالة الاتصال من Node.js
            if (file_exists($statusFile)) {
                $nodeStatus = json_decode(file_get_contents($statusFile), true);
                
                if ($nodeStatus) {
                    $status['is_connected'] = $nodeStatus['connected'] ?? false;
                    $status['phone_number'] = $nodeStatus['phone'] ?? null;
                    $status['last_seen'] = $nodeStatus['timestamp'] ?? null;
                    $status['session_data'] = $nodeStatus;
                }
            }
            
            // قراءة معلومات الصحة
            if (file_exists($healthFile)) {
                $health = json_decode(file_get_contents($healthFile), true);
                if ($health) {
                    $status['health'] = $health;
                    $status['uptime'] = $health['uptime'] ?? null;
                }
            }
            
            // فحص QR code إذا لم يكن متصلاً
            if (!$status['is_connected']) {
                $qrDataPath = $this->sessionPath . 'qr/qr_data.json';
                if (file_exists($qrDataPath)) {
                    $qrData = json_decode(file_get_contents($qrDataPath), true);
                    if ($qrData && isset($qrData['base64'])) {
                        // التحقق من انتهاء صلاحية QR
                        $expiresAt = strtotime($qrData['expires_at']);
                        if ($expiresAt > time()) {
                            $status['qr_code'] = $qrData['base64'];
                            $status['qr_expires_at'] = $qrData['expires_at'];
                        }
                    }
                }
            }
            
            // تحديث قاعدة البيانات
            $this->updateSessionInDB($status);
            
            return $this->successResponse('Connection status retrieved successfully', [
                'connection' => $status,
                'node_client_status' => $this->checkNodeClientStatus(),
                'session_info' => [
                    'created_at' => date('Y-m-d H:i:s'),
                    'status_check_time' => date('Y-m-d H:i:s')
                ]
            ]);
            
        } catch (Exception $e) {
            $this->logError('Failed to get connection status: ' . $e->getMessage());
            return $this->errorResponse('Failed to get connection status', 500);
        }
    }
    
    /**
     * فحص حالة Node.js client
     */
    private function checkNodeClientStatus() {
        $packagePath = $this->nodeClientPath . 'package.json';
        $clientPath = $this->nodeClientPath . 'whatsapp-client.js';
        
        return [
            'package_exists' => file_exists($packagePath),
            'client_exists' => file_exists($clientPath),
            'node_modules' => is_dir($this->nodeClientPath . 'node_modules/'),
            'ready' => file_exists($packagePath) && file_exists($clientPath)
        ];
    }
    
    /**
     * الحصول على QR Code
     */
    private function getQRCode() {
        try {
            $qrDataPath = $this->sessionPath . 'qr/qr_data.json';
            
            if (!file_exists($qrDataPath)) {
                return $this->errorResponse('No QR code available. Try connecting first.', 404);
            }
            
            $qrData = json_decode(file_get_contents($qrDataPath), true);
            
            if (!$qrData || !isset($qrData['base64'])) {
                return $this->errorResponse('Invalid QR code data', 400);
            }
            
            // التحقق من انتهاء الصلاحية
            $expiresAt = strtotime($qrData['expires_at']);
            if ($expiresAt <= time()) {
                return $this->errorResponse('QR code has expired. Please refresh.', 410);
            }
            
            return $this->successResponse('QR code retrieved successfully', [
                'qr_code' => $qrData['base64'],
                'generated_at' => $qrData['generated_at'],
                'expires_at' => $qrData['expires_at'],
                'expires_in_seconds' => $expiresAt - time(),
                'image_path' => $qrData['image_path'] ?? null
            ]);
            
        } catch (Exception $e) {
            $this->logError('Get QR code error: ' . $e->getMessage());
            return $this->errorResponse('Failed to get QR code', 500);
        }
    }
    
    /**
     * تحديث QR Code
     */
    private function refreshQRCode() {
        try {
            // حذف QR القديم
            $qrFiles = [
                $this->sessionPath . 'qr/qr.png',
                $this->sessionPath . 'qr/qr_data.json'
            ];
            
            foreach ($qrFiles as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }
            
            // إعادة تشغيل عملية الاتصال للحصول على QR جديد
            $connectResult = $this->initiateConnection();
            
            if ($connectResult) {
                $response = json_decode($connectResult, true);
                if ($response && $response['success']) {
                    return $this->successResponse('QR code refreshed successfully', $response['data']);
                }
            }
            
            return $this->errorResponse('Failed to refresh QR code', 500);
            
        } catch (Exception $e) {
            $this->logError('Refresh QR code error: ' . $e->getMessage());
            return $this->errorResponse('Failed to refresh QR code', 500);
        }
    }
    
    /**
     * بدء الاتصال
     */
    private function initiateConnection() {
        try {
            // التحقق من وجود Node.js client
            $nodeStatus = $this->checkNodeClientStatus();
            if (!$nodeStatus['ready']) {
                return $this->handleNodeClientError();
            }
            
            // تنظيف الجلسات القديمة
            $this->cleanupOldSessions();
            
            // بدء عملية الاتصال
            $processResult = $this->startNodeProcess();
            
            if (!$processResult['success']) {
                return $this->errorResponse('Failed to start WhatsApp client: ' . $processResult['error'], 500);
            }
            
            // انتظار QR code
            $qrResult = $this->waitForQRCode();
            
            if ($qrResult['success']) {
                // تحديث قاعدة البيانات
                $this->updateSessionInDB([
                    'qr_code' => $qrResult['qr_code'],
                    'is_connected' => false,
                    'session_data' => json_encode([
                        'status' => 'waiting_for_scan',
                        'process_id' => $processResult['process_id'],
                        'started_at' => date('Y-m-d H:i:s')
                    ])
                ]);
                
                $this->logActivity('QR code generated successfully');
                
                return $this->successResponse('Connection initiated successfully', [
                    'qr_code' => $qrResult['qr_code'],
                    'connection_id' => uniqid('conn_'),
                    'expires_in' => WHATSAPP_QR_TIMEOUT,
                    'expires_at' => $qrResult['expires_at'],
                    'next_step' => 'Scan the QR code with your WhatsApp mobile app',
                    'instructions' => [
                        'Open WhatsApp on your phone',
                        'Go to Settings > Linked Devices',
                        'Tap "Link a Device"',
                        'Scan this QR code'
                    ]
                ]);
            } else {
                return $this->errorResponse('Failed to generate QR code: ' . $qrResult['error'], 500);
            }
            
        } catch (Exception $e) {
            $this->logError('Connection initiation failed: ' . $e->getMessage());
            return $this->errorResponse('Connection failed: ' . $e->getMessage(), 500);
        }
    }
    
    /**
     * معالجة خطأ عدم وجود Node client
     */
    private function handleNodeClientError() {
        $this->logError('Node.js WhatsApp client not found');
        
        // إنشاء الملفات المطلوبة تلقائياً
        $created = $this->createNodeClientFiles();
        
        return $this->errorResponse('WhatsApp client not properly installed', 503, [
            'setup_required' => true,
            'files_created' => $created,
            'instructions' => [
                'Navigate to: ' . $this->nodeClientPath,
                'Run: npm install',
                'Ensure Node.js version >= 14.0.0',
                'Try the connection again'
            ],
            'commands' => [
                "cd {$this->nodeClientPath}",
                "npm install whatsapp-web.js qrcode",
                "node whatsapp-client.js"
            ]
        ]);
    }
    
    /**
     * إنشاء ملفات Node.js client
     */
    private function createNodeClientFiles() {
        try {
            $created = [];
            
            // إنشاء package.json
            $packageJson = [
                'name' => 'wasys-whatsapp-client',
                'version' => '1.0.0',
                'description' => 'WhatsApp Web client for WaSys',
                'main' => 'whatsapp-client.js',
                'scripts' => [
                    'start' => 'node whatsapp-client.js',
                    'install-deps' => 'npm install whatsapp-web.js qrcode'
                ],
                'dependencies' => [
                    'whatsapp-web.js' => '^1.19.5',
                    'qrcode' => '^1.5.3'
                ],
                'engines' => [
                    'node' => '>=14.0.0'
                ]
            ];
            
            $packagePath = $this->nodeClientPath . 'package.json';
            if (file_put_contents($packagePath, json_encode($packageJson, JSON_PRETTY_PRINT))) {
                $created[] = 'package.json';
            }
            
            // إنشاء whatsapp-client.js
            $clientCode = $this->getNodeClientCode();
            $clientPath = $this->nodeClientPath . 'whatsapp-client.js';
            if (file_put_contents($clientPath, $clientCode)) {
                $created[] = 'whatsapp-client.js';
            }
            
            $this->logActivity('Node.js client files created: ' . implode(', ', $created));
            
            return $created;
            
        } catch (Exception $e) {
            $this->logError('Failed to create Node.js client files: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * بدء عملية Node.js
     */
    private function startNodeProcess() {
        try {
            $command = "cd {$this->nodeClientPath} && node whatsapp-client.js > /dev/null 2>&1 & echo $!";
            $processId = trim(shell_exec($command));
            
            if (empty($processId) || !is_numeric($processId)) {
                return [
                    'success' => false,
                    'error' => 'Failed to start Node.js process'
                ];
            }
            
            // التحقق من تشغيل العملية
            sleep(2);
            $isRunning = $this->isProcessRunning($processId);
            
            if (!$isRunning) {
                return [
                    'success' => false,
                    'error' => 'Node.js process died immediately'
                ];
            }
            
            return [
                'success' => true,
                'process_id' => $processId
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * التحقق من تشغيل العملية
     */
    private function isProcessRunning($pid) {
        $command = "ps -p $pid";
        $output = shell_exec($command);
        return strpos($output, (string)$pid) !== false;
    }
    
    /**
     * انتظار إنشاء QR code
     */
    private function waitForQRCode() {
        $qrDataPath = $this->sessionPath . 'qr/qr_data.json';
        $timeout = WHATSAPP_QR_TIMEOUT;
        $start = time();
        
        while ((time() - $start) < $timeout) {
            if (file_exists($qrDataPath)) {
                $qrData = json_decode(file_get_contents($qrDataPath), true);
                
                if ($qrData && isset($qrData['base64'])) {
                    return [
                        'success' => true,
                        'qr_code' => $qrData['base64'],
                        'expires_at' => $qrData['expires_at']
                    ];
                }
            }
            
            sleep(1);
        }
        
        return [
            'success' => false,
            'error' => 'QR code generation timeout'
        ];
    }
    
    /**
     * قطع الاتصال
     */
    private function disconnectWhatsApp() {
        try {
            // إرسال أمر القطع للعميل
            $requestId = uniqid('disconnect_');
            $requestData = [
                'id' => $requestId,
                'type' => 'disconnect',
                'timestamp' => time()
            ];
            
            $requestFile = $this->sessionPath . 'requests/' . $requestId . '.json';
            file_put_contents($requestFile, json_encode($requestData));
            
            // انتظار التأكيد لفترة قصيرة
            sleep(3);
            
            // تنظيف الجلسة
            $this->cleanupSession();
            
            // تحديث قاعدة البيانات
            $this->updateSessionInDB([
                'is_connected' => false,
                'qr_code' => null,
                'phone_number' => null,
                'session_data' => null
            ]);
            
            $this->logActivity('WhatsApp disconnected successfully');
            
            return $this->successResponse('Disconnected successfully', [
                'disconnected_at' => date('Y-m-d H:i:s'),
                'status' => 'offline'
            ]);
            
        } catch (Exception $e) {
            $this->logError('Disconnect error: ' . $e->getMessage());
            return $this->errorResponse('Failed to disconnect', 500);
        }
    }
    
    /**
     * إرسال رسالة
     */
    private function sendMessage() {
        try {
            // الحصول على بيانات الطلب
            $input = $this->getRequestData();
            
            if (!$input) {
                return $this->errorResponse('Invalid JSON data', 400);
            }
            
            // التحقق من البيانات المطلوبة
            $phone = $input['phone'] ?? '';
            $message = $input['message'] ?? '';
            $type = $input['type'] ?? 'text';
            
            if (empty($phone) || empty($message)) {
                return $this->errorResponse('Phone number and message are required', 400);
            }
            
            // تنظيف البيانات
            $phone = $this->sanitizeInput($phone, 'phone');
            $message = $this->sanitizeInput($message);
            
            // التحقق من صحة رقم الهاتف
            if (!$this->validatePhoneNumber($phone)) {
                return $this->errorResponse('Invalid phone number format', 400);
            }
            
            // التحقق من الاتصال
            $statusResult = json_decode($this->getConnectionStatus(), true);
            if (!$statusResult['success'] || !$statusResult['data']['connection']['is_connected']) {
                return $this->errorResponse('WhatsApp is not connected. Please connect first.', 503, [
                    'connection_status' => 'disconnected',
                    'action_required' => 'Connect WhatsApp first'
                ]);
            }
            
            // إرسال عبر Node.js client
            $sendResult = $this->sendToNodeClient($phone, $message, $type);
            
            if ($sendResult['success']) {
                $this->logActivity("Message sent successfully to $phone");
                
                return $this->successResponse('Message sent successfully', [
                    'message_id' => $sendResult['whatsapp_message_id'],
                    'phone' => $phone,
                    'status' => 'sent',
                    'sent_at' => date('Y-m-d H:i:s'),
                    'message_preview' => mb_substr($message, 0, 50) . (mb_strlen($message) > 50 ? '...' : ''),
                    'delivery_info' => [
                        'estimated_delivery' => date('Y-m-d H:i:s', strtotime('+5 seconds')),
                        'processing_time' => $this->getExecutionTime() . ' ms'
                    ]
                ]);
            } else {
                return $this->errorResponse('Failed to send message: ' . $sendResult['error'], 400);
            }
            
        } catch (Exception $e) {
            $this->logError('Send message error: ' . $e->getMessage());
            return $this->errorResponse('Failed to send message', 500);
        }
    }
    
    /**
     * إرسال رسالة عبر Node.js client
     */
    private function sendToNodeClient($phone, $message, $type = 'text') {
        try {
            $requestId = uniqid('msg_');
            $requestData = [
                'id' => $requestId,
                'type' => 'send_message',
                'phone' => $this->formatPhoneNumber($phone),
                'message' => $message,
                'message_type' => $type,
                'timestamp' => time()
            ];
            
            // حفظ الطلب
            $requestFile = $this->sessionPath . 'requests/' . $requestId . '.json';
            file_put_contents($requestFile, json_encode($requestData, JSON_PRETTY_PRINT));
            
            // انتظار الاستجابة
            $responseFile = $this->sessionPath . 'responses/' . $requestId . '.json';
            $timeout = WHATSAPP_MESSAGE_TIMEOUT;
            $start = time();
            
            while (!file_exists($responseFile) && (time() - $start) < $timeout) {
                usleep(500000); // 0.5 ثانية
            }
            
            if (file_exists($responseFile)) {
                $response = json_decode(file_get_contents($responseFile), true);
                
                // تنظيف الملفات
                if (file_exists($requestFile)) unlink($requestFile);
                unlink($responseFile);
                
                if ($response && $response['success']) {
                    return [
                        'success' => true,
                        'whatsapp_message_id' => $response['message_id'],
                        'timestamp' => $response['timestamp']
                    ];
                } else {
                    return [
                        'success' => false,
                        'error' => $response['error'] ?? 'Unknown error from WhatsApp client'
                    ];
                }
            } else {
                // تنظيف في حالة timeout
                if (file_exists($requestFile)) unlink($requestFile);
                
                return [
                    'success' => false,
                    'error' => 'Request timeout - WhatsApp client not responding'
                ];
            }
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * اختبار الاتصال
     */
    private function testConnection() {
        try {
            $testResults = [];
            
            // فحص Node.js client
            $nodeStatus = $this->checkNodeClientStatus();
            $testResults['node_client'] = $nodeStatus;
            
            // فحص الملفات
            $fileChecks = [
                'session_dir' => is_dir($this->sessionPath) && is_writable($this->sessionPath),
                'requests_dir' => is_dir($this->sessionPath . 'requests/') && is_writable($this->sessionPath . 'requests/'),
                'responses_dir' => is_dir($this->sessionPath . 'responses/') && is_writable($this->sessionPath . 'responses/')
            ];
            $testResults['file_system'] = $fileChecks;
            
            // فحص حالة الاتصال
            $connectionStatus = json_decode($this->getConnectionStatus(), true);
            $testResults['connection'] = $connectionStatus['data']['connection'] ?? [];
            
            // فحص قاعدة البيانات
            $dbCheck = ['connected' => false];
            if ($this->db) {
                try {
                    $this->db->selectOne("SELECT 1");
                    $dbCheck['connected'] = true;
                } catch (Exception $e) {
                    $dbCheck['error'] = $e->getMessage();
                }
            }
            $testResults['database'] = $dbCheck;
            
            // فحص الأداء
            $performance = [
                'php_version' => phpversion(),
                'memory_usage' => formatFileSize(memory_get_usage()),
                'memory_peak' => formatFileSize(memory_get_peak_usage()),
                'execution_time' => $this->getExecutionTime() . ' ms'
            ];
            $testResults['performance'] = $performance;
            
            // تحديد الحالة العامة
            $overallStatus = 'healthy';
            if (!$nodeStatus['ready'] || !$dbCheck['connected'] || !$fileChecks['session_dir']) {
                $overallStatus = 'unhealthy';
            } elseif (!$testResults['connection']['is_connected']) {
                $overallStatus = 'disconnected';
            }
            
            return $this->successResponse('Connection test completed', [
                'overall_status' => $overallStatus,
                'test_results' => $testResults,
                'test_time' => date('Y-m-d H:i:s'),
                'recommendations' => $this->getHealthRecommendations($testResults)
            ]);
            
        } catch (Exception $e) {
            $this->logError('Connection test error: ' . $e->getMessage());
            return $this->errorResponse('Connection test failed', 500);
        }
    }
    
    /**
     * الحصول على توصيات الصحة
     */
    private function getHealthRecommendations($testResults) {
        $recommendations = [];
        
        if (!$testResults['node_client']['ready']) {
            $recommendations[] = 'Install Node.js dependencies: npm install';
        }
        
        if (!$testResults['database']['connected']) {
            $recommendations[] = 'Check database connection settings';
        }
        
        if (!$testResults['connection']['is_connected']) {
            $recommendations[] = 'Connect to WhatsApp by scanning QR code';
        }
        
        if (empty($recommendations)) {
            $recommendations[] = 'System is healthy and ready to use';
        }
        
        return $recommendations;
    }
    
    // ===== دوال مساعدة =====
    
    /**
     * تنظيف الجلسة
     */
    private function cleanupSession() {
        $directories = ['requests', 'responses', 'temp', 'incoming', 'qr'];
        
        foreach ($directories as $dir) {
            $fullPath = $this->sessionPath . $dir . '/';
            if (is_dir($fullPath)) {
                $files = glob($fullPath . '*');
                foreach ($files as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
            }
        }
        
        // حذف ملفات الحالة
        $statusFiles = ['status.json', 'health.json'];
        foreach ($statusFiles as $file) {
            $filePath = $this->sessionPath . $file;
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }
    
    /**
     * تنظيف الجلسات القديمة
     */
    private function cleanupOldSessions() {
        try {
            // تنظيف الملفات القديمة في المجلد الرئيسي
            $files = glob($this->sessionPath . '*');
            $cleaned = 0;
            
            foreach ($files as $file) {
                if (is_file($file) && (time() - filemtime($file)) > 3600) { // ساعة واحدة
                    if (unlink($file)) {
                        $cleaned++;
                    }
                }
            }
            
            // تنظيف المجلدات الفرعية
            $subdirs = ['requests', 'responses', 'temp', 'incoming', 'qr'];
            foreach ($subdirs as $subdir) {
                $dirPath = $this->sessionPath . $subdir . '/';
                if (is_dir($dirPath)) {
                    $subFiles = glob($dirPath . '*');
                    foreach ($subFiles as $file) {
                        if (is_file($file) && (time() - filemtime($file)) > 1800) { // 30 دقيقة للملفات المؤقتة
                            if (unlink($file)) {
                                $cleaned++;
                            }
                        }
                    }
                }
            }
            
            if ($cleaned > 0) {
                $this->logActivity("Cleaned up $cleaned old session files");
            }
            
            return $cleaned;
            
        } catch (Exception $e) {
            $this->logError('Failed to cleanup old sessions: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * تحديث بيانات الجلسة في قاعدة البيانات
     */
    private function updateSessionInDB($data) {
        if (!$this->db || empty($data)) return false;
        
        try {
            $setParts = [];
            $params = [];
            
            foreach ($data as $key => $value) {
                $setParts[] = "$key = ?";
                $params[] = $value;
            }
            
            if (empty($setParts)) return false;
            
            $sql = "UPDATE whatsapp_sessions SET " . implode(', ', $setParts) . ", updated_at = NOW() WHERE id = 1";
            
            return $this->db->execute($sql, $params);
            
        } catch (Exception $e) {
            $this->logError('Failed to update session in database: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * التحقق من صحة الإجراء
     */
    private function isValidAction($method, $action) {
        if (!isset($this->allowedActions[$method])) {
            return false;
        }
        
        return in_array($action, $this->allowedActions[$method]);
    }
    
    /**
     * تنظيف وتأمين البيانات المدخلة
     */
    private function sanitizeInput($data, $type = 'string') {
        if (function_exists('sanitizeInput')) {
            return sanitizeInput($data, $type);
        }
        
        return htmlspecialchars(trim($data), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    
    /**
     * التحقق من صحة رقم الهاتف
     */
    private function validatePhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        return strlen($phone) >= 10 && strlen($phone) <= 15;
    }
    
    /**
     * تنسيق رقم الهاتف لـ WhatsApp
     */
    private function formatPhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // إضافة كود مصر إذا لم يكن موجوداً
        if (strlen($phone) == 10) {
            $phone = '20' . $phone;
        } elseif (strlen($phone) == 11 && substr($phone, 0, 1) == '0') {
            $phone = '2' . $phone;
        }
        
        return $phone . '@c.us';
    }
    
    /**
     * الحصول على بيانات الطلب
     */
    private function getRequestData() {
        $input = file_get_contents('php://input');
        
        if (empty($input)) {
            return $_POST;
        }
        
        $decoded = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logError('JSON decode error: ' . json_last_error_msg());
            return null;
        }
        
        return $decoded;
    }
    
    /**
     * تسجيل النشاط
     */
    private function logActivity($message) {
        if (function_exists('logMessage')) {
            logMessage("WhatsApp API: $message", 'INFO', 'api');
        }
        
        // تسجيل في قاعدة البيانات
        if ($this->db) {
            try {
                $this->db->execute("
                    INSERT INTO activity_log (action, description, ip_address, user_agent, created_at) 
                    VALUES ('whatsapp_api', ?, ?, ?, NOW())
                ", [
                    $message,
                    $this->getRealIP(),
                    $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            } catch (Exception $e) {
                // تجاهل أخطاء قاعدة البيانات
            }
        }
    }
    
    /**
     * تسجيل الأخطاء
     */
    private function logError($message) {
        if (function_exists('logError')) {
            logError("WhatsApp API: $message", 'api_error.log');
        } else {
            error_log("[" . date('Y-m-d H:i:s') . "] WhatsApp API Error: $message");
        }
    }
    
    /**
     * الحصول على IP الحقيقي
     */
    private function getRealIP() {
        if (function_exists('getRealIP')) {
            return getRealIP();
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    
    /**
     * حساب وقت التنفيذ
     */
    private function getExecutionTime() {
        return round((microtime(true) - $this->startTime) * 1000, 2);
    }
    
    /**
     * استجابة نجاح
     */
    private function successResponse($message, $data = null, $code = 200) {
        http_response_code($code);
        
        $response = [
            'success' => true,
            'message' => $message,
            'timestamp' => date('Y-m-d H:i:s'),
            'execution_time' => $this->getExecutionTime() . ' ms',
            'api_version' => '1.0'
        ];
        
        if ($data !== null) {
            $response['data'] = $data;
        }
        
        return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
    
    /**
     * استجابة خطأ
     */
    private function errorResponse($message, $code = 400, $details = null) {
        http_response_code($code);
        
        $response = [
            'success' => false,
            'error' => [
                'message' => $message,
                'code' => $code,
                'timestamp' => date('Y-m-d H:i:s'),
                'execution_time' => $this->getExecutionTime() . ' ms'
            ],
            'api_info' => [
                'version' => '1.0',
                'documentation' => APP_URL . '/docs/api',
                'support' => 'Contact system administrator'
            ]
        ];
        
        if ($details !== null) {
            $response['error']['details'] = $details;
        }
        
        return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
    
    /**
     * الحصول على كود Node.js client
     */
    private function getNodeClientCode() {
        return <<<'JAVASCRIPT'
const { Client, LocalAuth, MessageMedia } = require('whatsapp-web.js');
const qrcode = require('qrcode');
const fs = require('fs');
const path = require('path');

const SESSION_PATH = '../sessions/whatsapp/';
const client = new Client({
    authStrategy: new LocalAuth({
        clientId: "wasys-client",
        dataPath: path.join(SESSION_PATH, 'auth')
    }),
    puppeteer: {
        headless: true,
        args: [
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--disable-dev-shm-usage',
            '--disable-accelerated-2d-canvas',
            '--no-first-run',
            '--no-zygote',
            '--single-process',
            '--disable-gpu'
        ]
    }
});

// إنشاء المجلدات المطلوبة
const dirs = ['requests', 'responses', 'temp', 'incoming', 'qr', 'auth'];
dirs.forEach(dir => {
    const fullPath = path.join(SESSION_PATH, dir);
    if (!fs.existsSync(fullPath)) {
        fs.mkdirSync(fullPath, { recursive: true });
    }
});

// متغيرات حالة العميل
let isReady = false;
let lastActivity = Date.now();

// دالة تسجيل الأحداث
function logEvent(message, level = 'INFO') {
    const timestamp = new Date().toISOString();
    const logMessage = `[${timestamp}] [${level}] ${message}\n`;
    console.log(logMessage.trim());
    
    try {
        fs.appendFileSync(path.join(SESSION_PATH, '../logs/whatsapp.log'), logMessage);
    } catch (err) {
        console.error('Failed to write to log file:', err.message);
    }
}

// معالجة QR Code
client.on('qr', async (qr) => {
    try {
        const qrPath = path.join(SESSION_PATH, 'qr', 'qr.png');
        await qrcode.toFile(qrPath, qr);
        
        const qrBase64 = await qrcode.toDataURL(qr);
        const qrData = {
            image_path: qrPath,
            base64: qrBase64,
            generated_at: new Date().toISOString(),
            expires_at: new Date(Date.now() + 300000).toISOString()
        };
        
        fs.writeFileSync(
            path.join(SESSION_PATH, 'qr', 'qr_data.json'), 
            JSON.stringify(qrData, null, 2)
        );
        
        logEvent('QR code generated and saved');
    } catch (err) {
        logEvent(`QR generation error: ${err.message}`, 'ERROR');
    }
});

// معالجة الاتصال الناجح
client.on('ready', () => {
    isReady = true;
    lastActivity = Date.now();
    
    const status = {
        connected: true,
        phone: client.info.wid.user,
        name: client.info.pushname,
        platform: client.info.platform,
        timestamp: new Date().toISOString()
    };
    
    fs.writeFileSync(
        path.join(SESSION_PATH, 'status.json'), 
        JSON.stringify(status, null, 2)
    );
    
    logEvent(`WhatsApp client ready! Connected as: ${status.phone}`);
    startRequestProcessor();
});

// معالجة قطع الاتصال
client.on('disconnected', (reason) => {
    isReady = false;
    
    const status = {
        connected: false,
        reason: reason,
        timestamp: new Date().toISOString()
    };
    
    fs.writeFileSync(
        path.join(SESSION_PATH, 'status.json'), 
        JSON.stringify(status, null, 2)
    );
    
    logEvent(`Client disconnected: ${reason}`, 'WARNING');
});

// معالج الطلبات
function startRequestProcessor() {
    setInterval(async () => {
        if (!isReady) return;
        
        try {
            const requestsDir = path.join(SESSION_PATH, 'requests');
            const files = fs.readdirSync(requestsDir).filter(f => f.endsWith('.json'));
            
            for (const file of files.slice(0, 5)) {
                try {
                    const requestPath = path.join(requestsDir, file);
                    const request = JSON.parse(fs.readFileSync(requestPath, 'utf8'));
                    
                    const response = await processRequest(request);
                    
                    const responsePath = path.join(SESSION_PATH, 'responses', `${request.id}.json`);
                    fs.writeFileSync(responsePath, JSON.stringify(response, null, 2));
                    
                    fs.unlinkSync(requestPath);
                    lastActivity = Date.now();
                    
                } catch (reqErr) {
                    logEvent(`Request processing error: ${reqErr.message}`, 'ERROR');
                }
            }
        } catch (err) {
            logEvent(`Request processor error: ${err.message}`, 'ERROR');
        }
    }, 1000);
}

// معالجة طلب واحد
async function processRequest(request) {
    const response = { 
        id: request.id, 
        success: false, 
        timestamp: new Date().toISOString() 
    };
    
    try {
        switch (request.type) {
            case 'send_message':
                const sent = await client.sendMessage(request.phone, request.message);
                response.success = true;
                response.message_id = sent.id._serialized;
                response.timestamp = new Date(sent.timestamp * 1000).toISOString();
                break;
                
            case 'disconnect':
                await client.destroy();
                response.success = true;
                response.message = 'Client disconnected successfully';
                process.exit(0);
                break;
                
            default:
                response.error = `Unknown request type: ${request.type}`;
        }
    } catch (error) {
        response.error = error.message;
        logEvent(`Request processing failed: ${error.message}`, 'ERROR');
    }
    
    return response;
}

// بدء العميل
logEvent('Starting WhatsApp client...');
client.initialize().catch(err => {
    logEvent(`Client initialization failed: ${err.message}`, 'ERROR');
    process.exit(1);
});
JAVASCRIPT;
    }
    
    /**
     * باقي الدوال المطلوبة...
     */
    private function getHealthStatus() {
        // Implementation for health status
        return $this->testConnection();
    }
    
    private function getSendingLimits() {
        // Implementation for sending limits
        return $this->successResponse('Sending limits retrieved', [
            'daily_limit' => MAX_MESSAGES_PER_DAY,
            'hourly_limit' => MAX_MESSAGES_PER_HOUR,
            'minute_limit' => MAX_MESSAGES_PER_MINUTE
        ]);
    }
    
    private function updateSettings() {
        return $this->errorResponse('Settings update not implemented yet', 501);
    }
}

// تشغيل API
try {
    // التحقق من اتصال قاعدة البيانات
    if (!$pdo) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'error' => [
                'message' => 'Service unavailable - Database connection failed',
                'code' => 503,
                'timestamp' => date('Y-m-d H:i:s')
            ]
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // إنشاء وتشغيل API
    $api = new WhatsAppAPI($pdo);
    echo $api->handleRequest();
    
} catch (Throwable $e) {
    // معالجة الأخطاء الطارئة
    if (function_exists('logError')) {
        logError('Critical WhatsApp API error: ' . $e->getMessage(), 'critical.log');
    }
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => 'Internal server error',
            'code' => 500,
            'timestamp' => date('Y-m-d H:i:s')
        ]
    ], JSON_UNESCAPED_UNICODE);
}
?>