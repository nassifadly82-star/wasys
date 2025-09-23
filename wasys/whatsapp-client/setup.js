/**
 * =====================================================
 * WaSys - WhatsApp Client Setup Script
 * =====================================================
 * سكريبت إعداد وتهيئة عميل WhatsApp
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * @license MIT
 * =====================================================
 */

const fs = require('fs-extra');
const path = require('path');
const { execSync } = require('child_process');
const readline = require('readline');
const colors = require('colors');

// إعداد واجهة الإدخال
const rl = readline.createInterface({
    input: process.stdin,
    output: process.stdout
});

// إعداد المسارات
const PROJECT_ROOT = path.resolve(__dirname, '..');
const CLIENT_DIR = __dirname;
const SESSION_PATH = path.resolve(PROJECT_ROOT, 'sessions/whatsapp/');
const LOG_PATH = path.resolve(PROJECT_ROOT, 'logs/');
const UPLOAD_PATH = path.resolve(PROJECT_ROOT, 'uploads/');
const CONFIG_PATH = path.resolve(PROJECT_ROOT, 'config/');

// قائمة المجلدات المطلوبة
const REQUIRED_DIRECTORIES = [
    SESSION_PATH,
    `${SESSION_PATH}/auth`,
    `${SESSION_PATH}/requests`,
    `${SESSION_PATH}/responses`,
    `${SESSION_PATH}/temp`,
    `${SESSION_PATH}/incoming`,
    `${SESSION_PATH}/qr`,
    `${SESSION_PATH}/media`,
    `${SESSION_PATH}/backups`,
    LOG_PATH,
    UPLOAD_PATH,
    `${UPLOAD_PATH}/images`,
    `${UPLOAD_PATH}/documents`,
    `${UPLOAD_PATH}/audio`,
    `${UPLOAD_PATH}/video`,
    CONFIG_PATH
];

// إعدادات افتراضية
const DEFAULT_CONFIG = {
    whatsapp: {
        session_name: 'wasys-main-session',
        auto_restart: true,
        max_retries: 3,
        retry_delay: 5000,
        qr_timeout: 300000,
        connection_timeout: 60000
    },
    server: {
        port: 3000,
        host: 'localhost',
        webhook_url: '',
        api_endpoint: ''
    },
    logging: {
        level: 'info',
        max_file_size: 5242880, // 5MB
        max_files: 10,
        console_output: true
    },
    media: {
        max_file_size: 67108864, // 64MB
        allowed_types: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'mp3', 'mp4'],
        auto_compress: true,
        thumbnail_size: 150
    },
    security: {
        enable_ip_whitelist: false,
        ip_whitelist: [],
        rate_limiting: true,
        max_requests_per_minute: 30
    },
    performance: {
        message_queue_size: 100,
        concurrent_requests: 5,
        health_check_interval: 30000,
        cleanup_interval: 3600000,
        backup_interval: 86400000
    }
};

// دوال المساعدة
const log = {
    info: (msg) => console.log(`ℹ️  ${msg}`.cyan),
    success: (msg) => console.log(`✅ ${msg}`.green),
    warning: (msg) => console.log(`⚠️  ${msg}`.yellow),
    error: (msg) => console.log(`❌ ${msg}`.red),
    step: (msg) => console.log(`\n🔧 ${msg}`.bold.blue)
};

const question = (query) => {
    return new Promise(resolve => rl.question(query, resolve));
};

// فحص النظام
const checkSystem = () => {
    log.step('فحص متطلبات النظام...');
    
    // فحص Node.js
    try {
        const nodeVersion = process.version;
        const majorVersion = parseInt(nodeVersion.slice(1).split('.')[0]);
        
        if (majorVersion < 16) {
            log.error(`Node.js version ${nodeVersion} غير مدعوم. يتطلب النظام Node.js 16.0.0 أو أحدث`);
            return false;
        }
        log.success(`Node.js ${nodeVersion} ✓`);
    } catch (error) {
        log.error('Node.js غير مثبت');
        return false;
    }
    
    // فحص npm
    try {
        const npmVersion = execSync('npm --version', { encoding: 'utf8' }).trim();
        log.success(`npm ${npmVersion} ✓`);
    } catch (error) {
        log.error('npm غير متاح');
        return false;
    }
    
    // فحص المساحة المتاحة
    try {
        const stats = fs.statSync(PROJECT_ROOT);
        log.success('مجلد المشروع متاح ✓');
    } catch (error) {
        log.error('لا يمكن الوصول لمجلد المشروع');
        return false;
    }
    
    // فحص الصلاحيات
    try {
        const testFile = path.join(PROJECT_ROOT, 'test_write.tmp');
        fs.writeFileSync(testFile, 'test');
        fs.unlinkSync(testFile);
        log.success('صلاحيات الكتابة متاحة ✓');
    } catch (error) {
        log.error('لا توجد صلاحيات كتابة في مجلد المشروع');
        return false;
    }
    
    return true;
};

// إنشاء المجلدات
const createDirectories = () => {
    log.step('إنشاء المجلدات المطلوبة...');
    
    let createdCount = 0;
    
    for (const dir of REQUIRED_DIRECTORIES) {
        try {
            if (!fs.existsSync(dir)) {
                fs.mkdirSync(dir, { recursive: true });
                createdCount++;
                
                // إنشاء ملف .htaccess للحماية
                const htaccessContent = `Order deny,allow
Deny from all
<Files "*.log">
    Order allow,deny
    Deny from all
</Files>`;
                
                const htaccessPath = path.join(dir, '.htaccess');
                fs.writeFileSync(htaccessPath, htaccessContent);
                
                // إنشاء index.php للحماية
                const indexPath = path.join(dir, 'index.php');
                fs.writeFileSync(indexPath, '<?php /* Access Denied */ ?>');
            }
        } catch (error) {
            log.error(`فشل في إنشاء المجلد: ${dir} - ${error.message}`);
            return false;
        }
    }
    
    log.success(`تم إنشاء ${createdCount} مجلد جديد`);
    return true;
};

// تثبيت التبعيات
const installDependencies = async () => {
    log.step('تثبيت التبعيات المطلوبة...');
    
    const installChoice = await question('هل تريد تثبيت التبعيات الآن؟ (y/n): ');
    
    if (installChoice.toLowerCase() !== 'y') {
        log.warning('تم تخطي تثبيت التبعيات. يمكنك تثبيتها لاحقاً باستخدام: npm install');
        return true;
    }
    
    try {
        log.info('جاري تثبيت التبعيات... (قد يستغرق هذا عدة دقائق)');
        
        // تثبيت التبعيات الأساسية
        execSync('npm install', { 
            cwd: CLIENT_DIR, 
            stdio: 'inherit'
        });
        
        log.success('تم تثبيت التبعيات بنجاح ✓');
        return true;
        
    } catch (error) {
        log.error(`فشل في تثبيت التبعيات: ${error.message}`);
        log.info('يمكنك المحاولة مرة أخرى باستخدام: npm install');
        return false;
    }
};

// إنشاء ملف التكوين
const createConfigFile = async () => {
    log.step('إنشاء ملف التكوين...');
    
    const configPath = path.join(CLIENT_DIR, 'config.json');
    
    if (fs.existsSync(configPath)) {
        const overwrite = await question('ملف التكوين موجود مسبقاً. هل تريد استبداله؟ (y/n): ');
        if (overwrite.toLowerCase() !== 'y') {
            log.info('تم الاحتفاظ بملف التكوين الموجود');
            return true;
        }
    }
    
    try {
        // جمع الإعدادات من المستخدم
        log.info('\nإعداد التكوين الأساسي:');
        
        const webhookUrl = await question('رابط Webhook (اختياري): ');
        if (webhookUrl) {
            DEFAULT_CONFIG.server.webhook_url = webhookUrl;
        }
        
        const apiEndpoint = await question('رابط API (اختياري): ');
        if (apiEndpoint) {
            DEFAULT_CONFIG.server.api_endpoint = apiEndpoint;
        }
        
        const logLevel = await question('مستوى التسجيل (debug/info/warning/error) [info]: ');
        if (logLevel && ['debug', 'info', 'warning', 'error'].includes(logLevel)) {
            DEFAULT_CONFIG.logging.level = logLevel;
        }
        
        const enableSecurity = await question('تفعيل الأمان المتقدم؟ (y/n) [n]: ');
        if (enableSecurity.toLowerCase() === 'y') {
            DEFAULT_CONFIG.security.enable_ip_whitelist = true;
            
            const ipWhitelist = await question('قائمة IPs المسموحة (مفصولة بفواصل، اختياري): ');
            if (ipWhitelist) {
                DEFAULT_CONFIG.security.ip_whitelist = ipWhitelist.split(',').map(ip => ip.trim());
            }
        }
        
        // حفظ ملف التكوين
        fs.writeFileSync(configPath, JSON.stringify(DEFAULT_CONFIG, null, 2));
        log.success('تم إنشاء ملف التكوين بنجاح ✓');
        
        return true;
        
    } catch (error) {
        log.error(`فشل في إنشاء ملف التكوين: ${error.message}`);
        return false;
    }
};

// إنشاء ملف البيئة
const createEnvFile = async () => {
    log.step('إنشاء ملف متغيرات البيئة...');
    
    const envPath = path.join(CLIENT_DIR, '.env');
    
    if (fs.existsSync(envPath)) {
        const overwrite = await question('ملف .env موجود مسبقاً. هل تريد استبداله؟ (y/n): ');
        if (overwrite.toLowerCase() !== 'y') {
            log.info('تم الاحتفاظ بملف .env الموجود');
            return true;
        }
    }
    
    try {
        const envContent = `# WaSys WhatsApp Client Environment Variables
# Generated on ${new Date().toISOString()}

# Node Environment
NODE_ENV=production

# Session Configuration
SESSION_PATH=${SESSION_PATH}
LOG_PATH=${LOG_PATH}
UPLOAD_PATH=${UPLOAD_PATH}

# Chrome/Chromium Path (optional)
# CHROME_PATH=/usr/bin/google-chrome

# Webhook Configuration
WEBHOOK_URL=${DEFAULT_CONFIG.server.webhook_url || ''}
API_ENDPOINT=${DEFAULT_CONFIG.server.api_endpoint || ''}

# Logging
LOG_LEVEL=${DEFAULT_CONFIG.logging.level}
LOG_TO_CONSOLE=${DEFAULT_CONFIG.logging.console_output}

# Performance
MAX_RETRIES=${DEFAULT_CONFIG.whatsapp.max_retries}
RETRY_DELAY=${DEFAULT_CONFIG.whatsapp.retry_delay}
QR_TIMEOUT=${DEFAULT_CONFIG.whatsapp.qr_timeout}

# Security
ENABLE_IP_WHITELIST=${DEFAULT_CONFIG.security.enable_ip_whitelist}
RATE_LIMITING=${DEFAULT_CONFIG.security.rate_limiting}
MAX_REQUESTS_PER_MINUTE=${DEFAULT_CONFIG.security.max_requests_per_minute}

# Media Settings
MAX_FILE_SIZE=${DEFAULT_CONFIG.media.max_file_size}
AUTO_COMPRESS=${DEFAULT_CONFIG.media.auto_compress}
THUMBNAIL_SIZE=${DEFAULT_CONFIG.media.thumbnail_size}
`;
        
        fs.writeFileSync(envPath, envContent);
        log.success('تم إنشاء ملف .env بنجاح ✓');
        
        return true;
        
    } catch (error) {
        log.error(`فشل في إنشاء ملف .env: ${error.message}`);
        return false;
    }
};

// إنشاء سكريبتات التشغيل
const createRunScripts = () => {
    log.step('إنشاء سكريبتات التشغيل...');
    
    try {
        // سكريبت Linux/Mac
        const startScript = `#!/bin/bash
# WaSys WhatsApp Client Start Script

echo "Starting WaSys WhatsApp Client..."

# Check if Node.js is installed
if ! command -v node &> /dev/null; then
    echo "Error: Node.js is not installed"
    exit 1
fi

# Check if npm dependencies are installed
if [ ! -d "node_modules" ]; then
    echo "Installing dependencies..."
    npm install
fi

# Start the client
cd "${CLIENT_DIR}"
node whatsapp-client.js

echo "WaSys WhatsApp Client stopped"
`;
        
        const startScriptPath = path.join(CLIENT_DIR, 'start.sh');
        fs.writeFileSync(startScriptPath, startScript);
        
        // جعل السكريبت قابل للتنفيذ
        try {
            execSync(`chmod +x "${startScriptPath}"`);
        } catch (error) {
            // تجاهل الخطأ في Windows
        }
        
        // سكريبت Windows
        const startBat = `@echo off
REM WaSys WhatsApp Client Start Script

echo Starting WaSys WhatsApp Client...

REM Check if Node.js is installed
node --version >nul 2>&1
if errorlevel 1 (
    echo Error: Node.js is not installed
    pause
    exit /b 1
)

REM Check if npm dependencies are installed
if not exist "node_modules" (
    echo Installing dependencies...
    npm install
)

REM Start the client
cd /d "${CLIENT_DIR}"
node whatsapp-client.js

echo WaSys WhatsApp Client stopped
pause
`;
        
        const startBatPath = path.join(CLIENT_DIR, 'start.bat');
        fs.writeFileSync(startBatPath, startBat);
        
        log.success('تم إنشاء سكريبتات التشغيل ✓');
        return true;
        
    } catch (error) {
        log.error(`فشل في إنشاء سكريبتات التشغيل: ${error.message}`);
        return false;
    }
};

// إنشاء ملف الخدمة (Systemd)
const createSystemdService = async () => {
    const createService = await question('هل تريد إنشاء خدمة systemd للتشغيل التلقائي؟ (y/n): ');
    
    if (createService.toLowerCase() !== 'y') {
        return true;
    }
    
    log.step('إنشاء خدمة systemd...');
    
    try {
        const serviceContent = `[Unit]
Description=WaSys WhatsApp Client
After=network.target
StartLimitBurst=5
StartLimitIntervalSec=10

[Service]
Type=simple
User=www-data
WorkingDirectory=${CLIENT_DIR}
ExecStart=/usr/bin/node whatsapp-client.js
Restart=always
RestartSec=5
Environment=NODE_ENV=production
Environment=PATH=/usr/bin:/usr/local/bin
StandardOutput=syslog
StandardError=syslog
SyslogIdentifier=wasys-whatsapp

[Install]
WantedBy=multi-user.target
`;
        
        const servicePath = path.join(CLIENT_DIR, 'wasys-whatsapp.service');
        fs.writeFileSync(servicePath, serviceContent);
        
        log.success('تم إنشاء ملف الخدمة ✓');
        log.info(`لتثبيت الخدمة، قم بتشغيل الأوامر التالية كـ root:`);
        log.info(`sudo cp ${servicePath} /etc/systemd/system/`);
        log.info(`sudo systemctl enable wasys-whatsapp`);
        log.info(`sudo systemctl start wasys-whatsapp`);
        
        return true;
        
    } catch (error) {
        log.error(`فشل في إنشاء خدمة systemd: ${error.message}`);
        return false;
    }
};

// إنشاء ملف التوثيق
const createDocumentation = () => {
    log.step('إنشاء ملف التوثيق...');
    
    try {
        const readmeContent = `# WaSys WhatsApp Client

نظام عميل WhatsApp Web لمنصة WaSys.

## التثبيت والإعداد

### المتطلبات
- Node.js 16.0.0 أو أحدث
- npm 8.0.0 أو أحدث
- Chrome/Chromium مثبت

### التشغيل
\`\`\`bash
# Linux/Mac
./start.sh

# Windows
start.bat

# أو مباشرة
node whatsapp-client.js
\`\`\`

### الأوامر المتاحة
\`\`\`bash
npm start          # تشغيل العميل
npm run dev        # تشغيل مع مراقبة التغييرات
npm test           # اختبار الاتصال
npm run health     # فحص صحة النظام
npm run logs       # عرض السجلات
npm run backup     # إنشاء نسخة احتياطية
npm run restore    # استعادة نسخة احتياطية
\`\`\`

### المجلدات
- \`auth/\` - بيانات المصادقة
- \`requests/\` - طلبات PHP الواردة
- \`responses/\` - ردود العميل
- \`incoming/\` - الرسائل الواردة
- \`media/\` - ملفات الوسائط
- \`qr/\` - رموز QR
- \`temp/\` - ملفات مؤقتة
- \`backups/\` - نسخ احتياطية

### الملفات المهمة
- \`status.json\` - حالة الاتصال
- \`health.json\` - صحة النظام
- \`client-status.json\` - حالة العميل التفصيلية
- \`config.json\` - إعدادات العميل
- \`.env\` - متغيرات البيئة

### استكشاف الأخطاء

#### مشكلة: لا يظهر QR Code
- تحقق من مجلد \`qr/\`
- تأكد من صلاحيات الكتابة
- راجع ملف السجل

#### مشكلة: فشل في الاتصال
- تحقق من اتصال الإنترنت
- تأكد من تثبيت Chrome
- احذف مجلد \`auth/\` وأعد المحاولة

#### مشكلة: توقف العميل
- راجع ملف السجل للأخطاء
- تحقق من استخدام الذاكرة
- أعد تشغيل العميل

### الدعم
لمزيد من المساعدة، راجع الوثائق الكاملة أو اتصل بفريق الدعم.

---
تم الإنشاء بواسطة WaSys Setup Script
التاريخ: ${new Date().toLocaleString('ar-EG')}
`;
        
        const readmePath = path.join(CLIENT_DIR, 'README.md');
        fs.writeFileSync(readmePath, readmeContent);
        
        log.success('تم إنشاء ملف التوثيق ✓');
        return true;
        
    } catch (error) {
        log.error(`فشل في إنشاء ملف التوثيق: ${error.message}`);
        return false;
    }
};

// اختبار الإعداد
const testSetup = async () => {
    log.step('اختبار الإعداد...');
    
    const runTest = await question('هل تريد اختبار الإعداد الآن؟ (y/n): ');
    
    if (runTest.toLowerCase() !== 'y') {
        return true;
    }
    
    try {
        log.info('جاري اختبار النظام...');
        
        // اختبار تشغيل Node.js
        execSync('node --version', { cwd: CLIENT_DIR });
        log.success('Node.js يعمل بشكل صحيح ✓');
        
        // اختبار وجود التبعيات
        if (fs.existsSync(path.join(CLIENT_DIR, 'node_modules'))) {
            log.success('التبعيات مثبتة ✓');
        } else {
            log.warning('التبعيات غير مثبتة - قم بتشغيل: npm install');
        }
        
        // اختبار إنشاء ملف تجريبي
        const testFile = path.join(SESSION_PATH, 'test.tmp');
        fs.writeFileSync(testFile, 'test');
        fs.unlinkSync(testFile);
        log.success('صلاحيات الكتابة تعمل ✓');
        
        // اختبار تحميل الوحدات الأساسية
        try {
            require('whatsapp-web.js');
            log.success('whatsapp-web.js متاح ✓');
        } catch (error) {
            log.error('whatsapp-web.js غير متاح - قم بتشغيل: npm install');
            return false;
        }
        
        log.success('جميع الاختبارات نجحت! النظام جاهز للتشغيل ✓');
        return true;
        
    } catch (error) {
        log.error(`فشل في الاختبار: ${error.message}`);
        return false;
    }
};

// الدالة الرئيسية
const main = async () => {
    console.clear();
    console.log('🚀 مرحباً بك في معالج إعداد WaSys WhatsApp Client\n'.bold.green);
    
    try {
        // فحص النظام
        if (!checkSystem()) {
            log.error('فشل في فحص النظام. يرجى إصلاح المشاكل والمحاولة مرة أخرى');
            process.exit(1);
        }
        
        // إنشاء المجلدات
        if (!createDirectories()) {
            log.error('فشل في إنشاء المجلدات المطلوبة');
            process.exit(1);
        }
        
        // تثبيت التبعيات
        await installDependencies();
        
        // إنشاء ملفات التكوين
        if (!await createConfigFile()) {
            log.error('فشل في إنشاء ملف التكوين');
            process.exit(1);
        }
        
        if (!await createEnvFile()) {
            log.error('فشل في إنشاء ملف البيئة');
            process.exit(1);
        }
        
        // إنشاء سكريبتات التشغيل
        createRunScripts();
        
        // إنشاء خدمة systemd (اختياري)
        await createSystemdService();
        
        // إنشاء التوثيق
        createDocumentation();
        
        // اختبار الإعداد
        await testSetup();
        
        console.log('\n🎉 تم إكمال الإعداد بنجاح!'.bold.green);
        console.log('\nالخطوات التالية:'.bold.yellow);
        console.log('1. قم بتشغيل العميل: npm start أو ./start.sh');
        console.log('2. امسح QR Code بهاتفك');
        console.log('3. ابدأ في إرسال الرسائل من خلال WaSys');
        
        console.log('\nملفات مهمة:'.bold.cyan);
        console.log(`- التكوين: ${path.join(CLIENT_DIR, 'config.json')}`);
        console.log(`- البيئة: ${path.join(CLIENT_DIR, '.env')}`);
        console.log(`- السجلات: ${LOG_PATH}`);
        console.log(`- الجلسة: ${SESSION_PATH}`);
        
        console.log('\nللمساعدة: راجع ملف README.md أو اتصل بفريق الدعم'.gray);
        
    } catch (error) {
        log.error(`خطأ غير متوقع: ${error.message}`);
        console.error(error.stack);
        process.exit(1);
    } finally {
        rl.close();
    }
};

// تشغيل المعالج
if (require.main === module) {
    main().catch(error => {
        console.error('خطأ في تشغيل معالج الإعداد:', error);
        process.exit(1);
    });
}

module.exports = {
    checkSystem,
    createDirectories,
    installDependencies,
    createConfigFile,
    createEnvFile,
    DEFAULT_CONFIG
};