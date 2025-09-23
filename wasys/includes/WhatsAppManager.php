<?php
/**
 * =====================================================
 * WaSys - Enhanced WhatsApp Manager
 * =====================================================
 * مدير الواتساب المحسّن مع التكامل الحقيقي والأمان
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
 * فئة إدارة الواتساب المحسّنة
 */
class EnhancedWhatsAppManager {
    private $db;
    private $sessionPath;
    private $nodeClientPath;
    private $logFile;
    private $connectionTimeout;
    private $messageTimeout;
    private $maxRetries;
    private $isConnected = false;
    private $lastActivity;
    private $messageQueue = [];
    private $processingQueue = false;
    
    /**
     * إنشاء مدير الواتساب
     */
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->sessionPath = WHATSAPP_SESSION_PATH;
        $this->nodeClientPath = BASE_DIR . '/whatsapp-client/';
        $this->logFile = 'whatsapp.log';
        $this->connectionTimeout = WHATSAPP_CONNECTION_TIMEOUT;
        $this->messageTimeout = WHATSAPP_MESSAGE_TIMEOUT;
        $this->maxRetries = WHATSAPP_RECONNECT_ATTEMPTS;
        
        // إنشاء المجلدات المطلوبة
        $this->createRequiredDirectories();
        
        // تحديث حالة الاتصال
        $this->updateConnectionStatus();
        
        // تسجيل إنشاء المدير
        $this->logActivity('whatsapp_manager_init', 'WhatsApp Manager initialized');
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
                
                // حماية المجلد
                file_put_contents($dir . '.htaccess', "Order deny,allow\nDeny from all");
                file_put_contents($dir . 'index.php', '<?php /* Access Denied */ ?>');
            }
        }
    }
    
    /**
     * بدء الاتصال بالواتساب
     */
    public function initiateConnection() {
        try {
            // التحقق من وجود Node.js client
            if (!$this->checkNodeClient()) {
                return $this->handleNodeClientError();
            }
            
            // تنظيف الجلسات القديمة
            $this->cleanOldSessions();
            
            // بدء عملية الاتصال
            $processResult = $this->startNodeProcess();
            
            if (!$processResult['success']) {
                return [
                    'success' => false,
                    'message' => 'Failed to start WhatsApp client: ' . $processResult['error']
                ];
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
                
                $this->logActivity('whatsapp_qr_generated', 'QR code generated successfully');
                
                return [
                    'success' => true,
                    'qr_code' => $qrResult['qr_code'],
                    'message' => 'QR code generated successfully',
                    'expires_in' => WHATSAPP_QR_TIMEOUT
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'Failed to generate QR code: ' . $qrResult['error']
                ];
            }
            
        } catch (Exception $e) {
            $this->logError('Connection initiation failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Connection failed: ' . $e->getMessage()
            ];
        }
    }
    
    /**
     * التحقق من وجود Node.js client
     */
    private function checkNodeClient() {
        $packagePath = $this->nodeClientPath . 'package.json';
        $clientPath = $this->nodeClientPath . 'whatsapp-client.js';
        
        return file_exists($packagePath) && file_exists($clientPath);
    }
    
    /**
     * معالجة خطأ عدم وجود Node client
     */
    private function handleNodeClientError() {
        $this->logError('Node.js WhatsApp client not found');
        
        // إنشاء الملفات المطلوبة تلقائياً
        $this->createNodeClientFiles();
        
        return [
            'success' => false,
            'message' => 'WhatsApp client not properly installed. Please run: npm install',
            'setup_required' => true,
            'instructions' => [
                'cd ' . $this->nodeClientPath,
                'npm install whatsapp-web.js qrcode',
                'node whatsapp-client.js'
            ]
        ];
    }
    
    /**
     * إنشاء ملفات Node.js client
     */
    private function createNodeClientFiles() {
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
        
        file_put_contents(
            $this->nodeClientPath . 'package.json',
            json_encode($packageJson, JSON_PRETTY_PRINT)
        );
        
        // إنشاء whatsapp-client.js
        $clientCode = $this->getNodeClientCode();
        file_put_contents($this->nodeClientPath . 'whatsapp-client.js', $clientCode);
        
        $this->logActivity('node_client_created', 'Node.js client files created');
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
let messageQueue = [];
let processingQueue = false;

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
        
        // حفظ QR كـ base64 أيضاً
        const qrBase64 = await qrcode.toDataURL(qr);
        const qrData = {
            image_path: qrPath,
            base64: qrBase64,
            generated_at: new Date().toISOString(),
            expires_at: new Date(Date.now() + 300000).toISOString() // 5 دقائق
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
        timestamp: new Date().toISOString(),
        battery: client.info.battery || 'unknown'
    };
    
    fs.writeFileSync(
        path.join(SESSION_PATH, 'status.json'), 
        JSON.stringify(status, null, 2)
    );
    
    // حذف QR code عند الاتصال الناجح
    try {
        const qrPath = path.join(SESSION_PATH, 'qr', 'qr.png');
        const qrDataPath = path.join(SESSION_PATH, 'qr', 'qr_data.json');
        if (fs.existsSync(qrPath)) fs.unlinkSync(qrPath);
        if (fs.existsSync(qrDataPath)) fs.unlinkSync(qrDataPath);
    } catch (err) {
        logEvent(`Failed to cleanup QR files: ${err.message}`, 'WARNING');
    }
    
    logEvent(`WhatsApp client ready! Connected as: ${status.phone}`);
    
    // بدء معالجة الطلبات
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

// معالجة الرسائل الواردة
client.on('message', async (message) => {
    try {
        const messageData = {
            id: message.id._serialized,
            from: message.from,
            to: message.to,
            body: message.body,
            type: message.type,
            timestamp: message.timestamp,
            isGroupMsg: message.isGroupMsg,
            author: message.author,
            deviceType: message.deviceType,
            hasMedia: message.hasMedia,
            isForwarded: message.isForwarded,
            isStarred: message.isStarred,
            received_at: new Date().toISOString()
        };
        
        // حفظ المرفقات إذا وجدت
        if (message.hasMedia) {
            try {
                const media = await message.downloadMedia();
                if (media) {
                    const fileName = `${Date.now()}_${Math.random().toString(36).substr(2, 9)}.${media.mimetype.split('/')[1]}`;
                    const filePath = path.join(SESSION_PATH, 'temp', fileName);
                    
                    fs.writeFileSync(filePath, media.data, 'base64');
                    
                    messageData.media = {
                        filename: fileName,
                        mimetype: media.mimetype,
                        filesize: Buffer.byteLength(media.data, 'base64'),
                        path: filePath
                    };
                }
            } catch (mediaErr) {
                logEvent(`Media download error: ${mediaErr.message}`, 'WARNING');
            }
        }
        
        // حفظ الرسالة
        const filename = `${Date.now()}_${Math.random().toString(36).substr(2, 9)}.json`;
        fs.writeFileSync(
            path.join(SESSION_PATH, 'incoming', filename), 
            JSON.stringify(messageData, null, 2)
        );
        
        lastActivity = Date.now();
        logEvent(`Incoming message received from: ${message.from}`);
        
    } catch (err) {
        logEvent(`Error processing incoming message: ${err.message}`, 'ERROR');
    }
});

// معالجة تحديثات حالة الرسائل
client.on('message_ack', (message, ack) => {
    const ackStatus = {
        1: 'sent',
        2: 'delivered',
        3: 'read'
    };
    
    const statusUpdate = {
        message_id: message.id._serialized,
        status: ackStatus[ack] || 'unknown',
        timestamp: new Date().toISOString()
    };
    
    // حفظ تحديث الحالة
    const filename = `ack_${Date.now()}_${Math.random().toString(36).substr(2, 9)}.json`;
    fs.writeFileSync(
        path.join(SESSION_PATH, 'incoming', filename), 
        JSON.stringify(statusUpdate, null, 2)
    );
    
    logEvent(`Message status update: ${message.id._serialized} -> ${ackStatus[ack]}`);
});

// معالج الطلبات
function startRequestProcessor() {
    setInterval(async () => {
        if (!isReady || processingQueue) return;
        
        try {
            const requestsDir = path.join(SESSION_PATH, 'requests');
            const files = fs.readdirSync(requestsDir).filter(f => f.endsWith('.json'));
            
            if (files.length === 0) return;
            
            processingQueue = true;
            
            for (const file of files.slice(0, 5)) { // معالجة 5 طلبات في المرة
                try {
                    const requestPath = path.join(requestsDir, file);
                    const request = JSON.parse(fs.readFileSync(requestPath, 'utf8'));
                    
                    const response = await processRequest(request);
                    
                    // حفظ الاستجابة
                    const responsePath = path.join(SESSION_PATH, 'responses', `${request.id}.json`);
                    fs.writeFileSync(responsePath, JSON.stringify(response, null, 2));
                    
                    // حذف الطلب
                    fs.unlinkSync(requestPath);
                    
                    lastActivity = Date.now();
                    
                } catch (reqErr) {
                    logEvent(`Request processing error: ${reqErr.message}`, 'ERROR');
                }
            }
            
        } catch (err) {
            logEvent(`Request processor error: ${err.message}`, 'ERROR');
        } finally {
            processingQueue = false;
        }
        
    }, 1000); // فحص كل ثانية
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
                
            case 'send_media':
                const media = MessageMedia.fromFilePath(request.file_path);
                const sentMedia = await client.sendMessage(request.phone, media, {
                    caption: request.caption || ''
                });
                response.success = true;
                response.message_id = sentMedia.id._serialized;
                response.timestamp = new Date(sentMedia.timestamp * 1000).toISOString();
                
                // حذف الملف المؤقت
                if (fs.existsSync(request.file_path)) {
                    fs.unlinkSync(request.file_path);
                }
                break;
                
            case 'get_contact':
                const contact = await client.getContactById(request.phone);
                response.success = true;
                response.contact = {
                    name: contact.name || contact.pushname || 'Unknown',
                    number: contact.number,
                    isMyContact: contact.isMyContact,
                    isWAContact: contact.isWAContact,
                    profilePicUrl: await contact.getProfilePicUrl().catch(() => null)
                };
                break;
                
            case 'get_chat':
                const chat = await client.getChatById(request.phone);
                response.success = true;
                response.chat = {
                    id: chat.id._serialized,
                    name: chat.name,
                    isGroup: chat.isGroup,
                    isReadOnly: chat.isReadOnly,
                    unreadCount: chat.unreadCount,
                    lastMessage: chat.lastMessage ? {
                        body: chat.lastMessage.body,
                        timestamp: chat.lastMessage.timestamp
                    } : null
                };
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

// مراقبة صحة العميل
setInterval(() => {
    if (isReady) {
        const healthStatus = {
            connected: true,
            last_activity: new Date(lastActivity).toISOString(),
            uptime: process.uptime(),
            memory_usage: process.memoryUsage(),
            timestamp: new Date().toISOString()
        };
        
        fs.writeFileSync(
            path.join(SESSION_PATH, 'health.json'), 
            JSON.stringify(healthStatus, null, 2)
        );
    }
}, 30000); // كل 30 ثانية

// معالجة إنهاء البرنامج
process.on('SIGINT', async () => {
    logEvent('Received SIGINT, shutting down gracefully...');
    try {
        if (client) {
            await client.destroy();
        }
    } catch (err) {
        logEvent(`Shutdown error: ${err.message}`, 'ERROR');
    }
    process.exit(0);
});

process.on('SIGTERM', async () => {
    logEvent('Received SIGTERM, shutting down gracefully...');
    try {
        if (client) {
            await client.destroy();
        }
    } catch (err) {
        logEvent(`Shutdown error: ${err.message}`, 'ERROR');
    }
    process.exit(0);
});

// معالجة الأخطاء غير المعالجة
process.on('uncaughtException', (err) => {
    logEvent(`Uncaught Exception: ${err.message}`, 'ERROR');
    console.error(err);
});

process.on('unhandledRejection', (reason, promise) => {
    logEvent(`Unhandled Rejection at: ${promise}, reason: ${reason}`, 'ERROR');
});

// بدء العميل
logEvent('Starting WhatsApp client...');
client.initialize().catch(err => {
    logEvent(`Client initialization failed: ${err.message}`, 'ERROR');
    process.exit(1);
});
JAVASCRIPT;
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
        return strpos($output, $pid) !== false;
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
     * الحصول على حالة الاتصال
     */
    public function getConnectionStatus() {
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
                'health' => null
            ];
            
            // قراءة حالة الاتصال
            if (file_exists($statusFile)) {
                $nodeStatus = json_decode(file_get_contents($statusFile), true);
                
                if ($nodeStatus) {
                    $status['is_connected'] = $nodeStatus['connected'] ?? false;
                    $status['phone_number'] = $nodeStatus['phone'] ?? null;
                    $status['last_seen'] = $nodeStatus['timestamp'] ?? null;
                    $status['session_data'] = json_encode($nodeStatus);
                    
                    $this->isConnected = $status['is_connected'];
                }
            }
            
            // قراءة معلومات الصحة
            if (file_exists($healthFile)) {
                $health = json_decode(file_get_contents($healthFile), true);
                $status['health'] = $health;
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
                        }
                    }
                }
            }
            
            // تحديث قاعدة البيانات
            $this->updateSessionInDB($status);
            
            return $status;
            
        } catch (Exception $e) {
            $this->logError('Failed to get connection status: ' . $e->getMessage());
            return [
                'is_connected' => false,
                'last_seen' => null,
                'phone_number' => null,
                'qr_code' => null,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * تحديث حالة الاتصال
     */
    private function updateConnectionStatus() {
        $status = $this->getConnectionStatus();
        $this->isConnected = $status['is_connected'];
        $this->lastActivity = time();
    }
    
    /**
     * إرسال رسالة نصية
     */
    public function sendMessage($phone, $message, $type = 'text', $contactId = null) {
        try {
            // التحقق من الاتصال
            if (!$this->isConnected) {
                $this->updateConnectionStatus();
                if (!$this->isConnected) {
                    return [
                        'success' => false,
                        'message' => 'WhatsApp not connected'
                    ];
                }
            }
            
            // تنظيف وتنسيق رقم الهاتف
            $phone = $this->formatPhoneNumber($phone);
            
            // التحقق من صحة البيانات
            $validation = $this->validateMessage($phone, $message);
            if (!$validation['valid']) {
                return [
                    'success' => false,
                    'message' => $validation['message']
                ];
            }
            
            // التحقق من حدود الإرسال
            $limitCheck = $this->checkSendingLimits();
            if (!$limitCheck['allowed']) {
                return [
                    'success' => false,
                    'message' => $limitCheck['message']
                ];
            }
            
            // تسجيل الرسالة في قاعدة البيانات
            $messageId = $this->logMessageToDB($phone, $message, $type, $contactId);
            
            if (!$messageId) {
                return [
                    'success' => false,
                    'message' => 'Failed to log message to database'
                ];
            }
            
            // إرسال الرسالة عبر Node.js client
            $sendResult = $this->sendToNodeClient($phone, $message, $type);
            
            if ($sendResult['success']) {
                // تحديث حالة الرسالة
                $this->updateMessageStatus($messageId, 'sent', null, $sendResult['whatsapp_message_id']);
                $this->updateDailyStats('sent');
                $this->updateContactLastInteraction($contactId);
                
                return [
                    'success' => true,
                    'message_id' => $messageId,
                    'whatsapp_message_id' => $sendResult['whatsapp_message_id'],
                    'message' => 'Message sent successfully'
                ];
            } else {
                // تحديث حالة الفشل
                $this->updateMessageStatus($messageId, 'failed', $sendResult['error']);
                $this->updateDailyStats('failed');
                
                return [
                    'success' => false,
                    'message_id' => $messageId,
                    'message' => 'Failed to send message: ' . $sendResult['error']
                ];
            }
            
        } catch (Exception $e) {
            $this->logError('Send message error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error: ' . $e->getMessage()
            ];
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
                'phone' => $phone,
                'message' => $message,
                'message_type' => $type,
                'timestamp' => time()
            ];
            
            // حفظ الطلب
            $requestFile = $this->sessionPath . 'requests/' . $requestId . '.json';
            file_put_contents($requestFile, json_encode($requestData, JSON_PRETTY_PRINT));
            
            // انتظار الاستجابة
            $responseFile = $this->sessionPath . 'responses/' . $requestId . '.json';
            $timeout = $this->messageTimeout;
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
     * التحقق من صحة الرسالة
     */
    private function validateMessage($phone, $message) {
        if (empty($phone)) {
            return ['valid' => false, 'message' => 'Phone number is required'];
        }
        
        if (empty($message)) {
            return ['valid' => false, 'message' => 'Message content is required'];
        }
        
        if (mb_strlen($message) > MAX_MESSAGE_LENGTH) {
            return ['valid' => false, 'message' => 'Message too long (max ' . MAX_MESSAGE_LENGTH . ' characters)'];
        }
        
        if (!$this->isValidPhoneNumber($phone)) {
            return ['valid' => false, 'message' => 'Invalid phone number format'];
        }
        
        return ['valid' => true];
    }
    
    /**
     * التحقق من صحة رقم الهاتف
     */
    private function isValidPhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        return strlen($phone) >= 10 && strlen($phone) <= 15;
    }
    
    /**
     * تنسيق رقم الهاتف
     */
    private function formatPhoneNumber($phone) {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // إضافة كود مصر إذا لم يكن موجوداً
        if (strlen($phone) == 10) {
            $phone = '20' . $phone;
        } elseif (strlen($phone) == 11 && substr($phone, 0, 1) == '0') {
            $phone = '2' . $phone;
        }
        
        return $phone . '@c.us'; // تنسيق WhatsApp
    }
    
    /**
     * التحقق من حدود الإرسال
     */
    private function checkSendingLimits() {
        if (!$this->db) {
            return ['allowed' => false, 'message' => 'Database not available'];
        }
        
        try {
            // فحص الحد اليومي
            $dailyCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE DATE(created_at) = CURDATE() 
                AND status IN ('sent', 'delivered')
            ")['count'];
            
            if ($dailyCount >= MAX_MESSAGES_PER_DAY) {
                return [
                    'allowed' => false,
                    'message' => "Daily limit reached ({$dailyCount}/" . MAX_MESSAGES_PER_DAY . ")"
                ];
            }
            
            // فحص الحد الساعي
            $hourlyCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR) 
                AND status IN ('sent', 'delivered')
            ")['count'];
            
            if ($hourlyCount >= MAX_MESSAGES_PER_HOUR) {
                return [
                    'allowed' => false,
                    'message' => "Hourly limit reached ({$hourlyCount}/" . MAX_MESSAGES_PER_HOUR . ")"
                ];
            }
            
            // فحص حد الدقيقة
            $minuteCount = $this->db->selectOne("
                SELECT COUNT(*) as count 
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE) 
                AND status IN ('sent', 'delivered')
            ")['count'];
            
            if ($minuteCount >= MAX_MESSAGES_PER_MINUTE) {
                return [
                    'allowed' => false,
                    'message' => "Rate limit reached ({$minuteCount}/" . MAX_MESSAGES_PER_MINUTE . " per minute)"
                ];
            }
            
            return [
                'allowed' => true,
                'daily_used' => $dailyCount,
                'hourly_used' => $hourlyCount,
                'minute_used' => $minuteCount
            ];
            
        } catch (Exception $e) {
            $this->logError('Failed to check sending limits: ' . $e->getMessage());
            return ['allowed' => true]; // السماح في حالة الخطأ
        }
    }
    
    /**
     * تسجيل الرسالة في قاعدة البيانات
     */
    private function logMessageToDB($phone, $message, $type, $contactId) {
        if (!$this->db) return false;
        
        try {
            return $this->db->insert("
                INSERT INTO sent_messages 
                (contact_id, phone, message, message_type, status, created_at) 
                VALUES (?, ?, ?, ?, 'pending', NOW())
            ", [$contactId, $phone, $message, $type]);
            
        } catch (Exception $e) {
            $this->logError('Failed to log message to database: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تحديث حالة الرسالة
     */
    private function updateMessageStatus($messageId, $status, $error = null, $whatsappId = null) {
        if (!$this->db || !$messageId) return false;
        
        try {
            $sql = "UPDATE sent_messages SET status = ?, updated_at = NOW()";
            $params = [$status];
            
            if ($error) {
                $sql .= ", error_message = ?";
                $params[] = $error;
            }
            
            if ($whatsappId) {
                $sql .= ", whatsapp_message_id = ?";
                $params[] = $whatsappId;
            }
            
            if ($status === 'sent') {
                $sql .= ", sent_at = NOW()";
            }
            
            $sql .= " WHERE id = ?";
            $params[] = $messageId;
            
            return $this->db->execute($sql, $params);
            
        } catch (Exception $e) {
            $this->logError('Failed to update message status: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تحديث الإحصائيات اليومية
     */
    private function updateDailyStats($type) {
        if (!$this->db) return false;
        
        try {
            $field = ($type === 'sent') ? 'messages_sent' : 'messages_failed';
            
            return $this->db->execute("
                INSERT INTO daily_stats (date, $field) 
                VALUES (CURDATE(), 1)
                ON DUPLICATE KEY UPDATE $field = $field + 1
            ");
            
        } catch (Exception $e) {
            $this->logError('Failed to update daily stats: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تحديث آخر تفاعل مع جهة الاتصال
     */
    private function updateContactLastInteraction($contactId) {
        if (!$this->db || !$contactId) return false;
        
        try {
            return $this->db->execute("
                UPDATE contacts 
                SET last_interaction = NOW(), interaction_count = interaction_count + 1 
                WHERE id = ?
            ", [$contactId]);
            
        } catch (Exception $e) {
            $this->logError('Failed to update contact interaction: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * قطع الاتصال
     */
    public function disconnect() {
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
            $this->cleanSession();
            
            // تحديث قاعدة البيانات
            $this->updateSessionInDB([
                'is_connected' => false,
                'qr_code' => null,
                'phone_number' => null,
                'session_data' => null
            ]);
            
            $this->isConnected = false;
            $this->logActivity('whatsapp_disconnect', 'WhatsApp disconnected successfully');
            
            return true;
            
        } catch (Exception $e) {
            $this->logError('Disconnect error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تنظيف ملفات الجلسة
     */
    private function cleanSession() {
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
    private function cleanOldSessions() {
        $files = glob($this->sessionPath . '*');
        foreach ($files as $file) {
            if (is_file($file) && (time() - filemtime($file)) > 3600) { // ساعة واحدة
                unlink($file);
            }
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
            
            $sql = "UPDATE whatsapp_sessions SET " . implode(', ', $setParts) . ", last_seen = NOW() WHERE id = 1";
            
            return $this->db->execute($sql, $params);
            
        } catch (Exception $e) {
            $this->logError('Failed to update session in database: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * تسجيل النشاط
     */
    private function logActivity($action, $description) {
        if (!$this->db) return false;
        
        try {
            return $this->db->execute("
                INSERT INTO activity_log (action, description, ip_address, user_agent, created_at) 
                VALUES (?, ?, ?, ?, NOW())
            ", [
                $action,
                $description,
                getRealIP(),
                $_SERVER['HTTP_USER_AGENT'] ?? 'WhatsApp Manager'
            ]);
            
        } catch (Exception $e) {
            if (function_exists('logError')) {
                logError('Failed to log activity: ' . $e->getMessage());
            }
            return false;
        }
    }
    
    /**
     * تسجيل الأخطاء
     */
    private function logError($message) {
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[$timestamp] WhatsApp Manager Error: $message";
        
        if (function_exists('logError')) {
            logError($message, $this->logFile);
        } else {
            error_log($logMessage);
        }
        
        $this->logActivity('whatsapp_error', $message);
    }
    
    /**
     * الحصول على الإحصائيات
     */
    public function getStats() {
        if (!$this->db) {
            return [
                'sent_today' => 0,
                'failed_today' => 0,
                'total_contacts' => 0,
                'active_campaigns' => 0,
                'total_sent' => 0,
                'success_rate' => 0
            ];
        }
        
        try {
            return $this->db->selectOne("
                SELECT 
                    (SELECT COUNT(*) FROM sent_messages WHERE DATE(created_at) = CURDATE() AND status IN ('sent', 'delivered')) as sent_today,
                    (SELECT COUNT(*) FROM sent_messages WHERE DATE(created_at) = CURDATE() AND status = 'failed') as failed_today,
                    (SELECT COUNT(*) FROM contacts WHERE is_active = 1) as total_contacts,
                    (SELECT COUNT(*) FROM campaigns WHERE status = 'running') as active_campaigns,
                    (SELECT COUNT(*) FROM sent_messages WHERE status IN ('sent', 'delivered')) as total_sent,
                    (SELECT COUNT(*) FROM sent_messages) as total_messages,
                    CASE 
                        WHEN (SELECT COUNT(*) FROM sent_messages) > 0 
                        THEN ROUND(((SELECT COUNT(*) FROM sent_messages WHERE status IN ('sent', 'delivered')) / (SELECT COUNT(*) FROM sent_messages)) * 100, 1)
                        ELSE 0 
                    END as success_rate
            ") ?: [
                'sent_today' => 0,
                'failed_today' => 0,
                'total_contacts' => 0,
                'active_campaigns' => 0,
                'total_sent' => 0,
                'success_rate' => 0
            ];
            
        } catch (Exception $e) {
            $this->logError('Failed to get stats: ' . $e->getMessage());
            return [
                'sent_today' => 0,
                'failed_today' => 0,
                'total_contacts' => 0,
                'active_campaigns' => 0,
                'total_sent' => 0,
                'success_rate' => 0
            ];
        }
    }
    
    /**
     * فحص صحة النظام
     */
    public function healthCheck() {
        $checks = [
            'database' => $this->db !== null,
            'session_directory' => is_writable($this->sessionPath),
            'node_client' => $this->checkNodeClient(),
            'connection' => $this->isConnected,
            'recent_activity' => false
        ];
        
        // فحص النشاط الأخير
        if ($this->lastActivity && (time() - $this->lastActivity) < 300) { // 5 دقائق
            $checks['recent_activity'] = true;
        }
        
        // فحص إضافي لقاعدة البيانات
        if ($checks['database']) {
            try {
                $this->db->selectOne("SELECT 1");
                $checks['database_query'] = true;
            } catch (Exception $e) {
                $checks['database_query'] = false;
            }
        }
        
        return $checks;
    }
    
    /**
     * مراقبة الرسائل الواردة
     */
    public function processIncomingMessages() {
        $messagesDir = $this->sessionPath . 'incoming/';
        if (!is_dir($messagesDir)) return [];
        
        $processedMessages = [];
        $files = glob($messagesDir . '*.json');
        
        foreach ($files as $file) {
            try {
                $messageData = json_decode(file_get_contents($file), true);
                
                if ($messageData) {
                    // معالجة الرسالة حسب النوع
                    if (isset($messageData['message_id'])) {
                        // تحديث حالة رسالة
                        $this->processMessageStatusUpdate($messageData);
                    } else {
                        // رسالة واردة جديدة
                        $this->processNewIncomingMessage($messageData);
                    }
                    
                    $processedMessages[] = $messageData;
                }
                
                // حذف الملف بعد المعالجة
                unlink($file);
                
            } catch (Exception $e) {
                $this->logError('Failed to process incoming message: ' . $e->getMessage());
            }
        }
        
        return $processedMessages;
    }
    
    /**
     * معالجة تحديث حالة الرسالة
     */
    private function processMessageStatusUpdate($statusData) {
        if (!$this->db || !isset($statusData['message_id'])) return;
        
        try {
            $whatsappId = $statusData['message_id'];
            $status = $statusData['status'];
            
            $updateField = '';
            switch ($status) {
                case 'delivered':
                    $updateField = ', delivered_at = NOW()';
                    break;
                case 'read':
                    $updateField = ', read_at = NOW()';
                    break;
            }
            
            $this->db->execute("
                UPDATE sent_messages 
                SET status = ?, updated_at = NOW() $updateField
                WHERE whatsapp_message_id = ?
            ", [$status, $whatsappId]);
            
        } catch (Exception $e) {
            $this->logError('Failed to process status update: ' . $e->getMessage());
        }
    }
    
    /**
     * معالجة الرسالة الواردة الجديدة
     */
    private function processNewIncomingMessage($messageData) {
        if (!$this->db) return;
        
        try {
            // البحث عن جهة الاتصال
            $phone = preg_replace('/[^0-9]/', '', $messageData['from']);
            $contact = $this->db->selectOne("
                SELECT id FROM contacts WHERE phone LIKE ?
            ", ["%$phone%"]);
            
            // حفظ الرسالة الواردة
            $this->db->execute("
                INSERT INTO incoming_messages 
                (whatsapp_message_id, from_phone, to_phone, contact_id, message, message_type, 
                 is_group_message, timestamp, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ", [
                $messageData['id'],
                $messageData['from'],
                $messageData['to'],
                $contact['id'] ?? null,
                $messageData['body'],
                $messageData['type'],
                $messageData['isGroupMsg'] ? 1 : 0,
                date('Y-m-d H:i:s', $messageData['timestamp'])
            ]);
            
            // تحديث آخر تفاعل مع جهة الاتصال
            if ($contact) {
                $this->db->execute("
                    UPDATE contacts 
                    SET last_interaction = NOW() 
                    WHERE id = ?
                ", [$contact['id']]);
            }
            
        } catch (Exception $e) {
            $this->logError('Failed to process incoming message: ' . $e->getMessage());
        }
    }
}

// إنشاء الكائن العام للاستخدام
if (!isset($whatsappManager)) {
    try {
        $whatsappManager = new EnhancedWhatsAppManager($database ?? null);
    } catch (Exception $e) {
        if (function_exists('logError')) {
            logError('Failed to initialize WhatsApp Manager: ' . $e->getMessage());
        }
        $whatsappManager = null;
    }
}
?>