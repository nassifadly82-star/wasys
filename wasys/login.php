<?php
/**
 * =====================================================
 * WaSys - Login Page
 * =====================================================
 * صفحة تسجيل الدخول مع الأمان المحسّن
 * 
 * @version 1.0.0
 * @author WaSys Development Team
 * =====================================================
 */

session_start();
define('WASYS_ACCESS', true);

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'middleware/security.php';
require_once 'includes/helpers.php';

// إعادة توجيه إذا كان المستخدم مسجل دخوله بالفعل
if (isset($_SESSION['authenticated']) && $_SESSION['authenticated']) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';

// معالجة طلب تسجيل الدخول
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $security = new SecurityManager();
        
        // فحص CSRF Token
        if (!$security->validateCSRFToken($_POST['csrf_token'] ?? '')) {
            throw new Exception('Invalid security token');
        }
        
        // فحص Rate Limiting
        $rateCheck = $security->checkRateLimit('login_attempt');
        if (!$rateCheck['allowed']) {
            throw new Exception($rateCheck['message']);
        }
        
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);
        
        if (empty($username) || empty($password)) {
            throw new Exception('يرجى إدخال اسم المستخدم وكلمة المرور');
        }
        
        // التحقق من بيانات الدخول
        $stmt = $pdo->prepare("
            SELECT id, username, password_hash, role, is_active, failed_login_attempts, locked_until 
            FROM users 
            WHERE username = ? OR email = ?
        ");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            throw new Exception('بيانات تسجيل الدخول غير صحيحة');
        }
        
        // فحص حالة المستخدم
        if (!$user['is_active']) {
            throw new Exception('الحساب غير مفعل');
        }
        
        // فحص القفل
        if ($user['locked_until'] && strtotime($user['locked_until']) > time()) {
            $lockTime = date('H:i', strtotime($user['locked_until']));
            throw new Exception("الحساب مقفل حتى الساعة $lockTime");
        }
        
        // التحقق من كلمة المرور
        if (!password_verify($password, $user['password_hash'])) {
            // زيادة عداد المحاولات الفاشلة
            $failedAttempts = $user['failed_login_attempts'] + 1;
            $lockUntil = null;
            
            if ($failedAttempts >= 5) {
                $lockUntil = date('Y-m-d H:i:s', time() + (30 * 60)); // قفل لمدة 30 دقيقة
            }
            
            $stmt = $pdo->prepare("
                UPDATE users 
                SET failed_login_attempts = ?, locked_until = ? 
                WHERE id = ?
            ");
            $stmt->execute([$failedAttempts, $lockUntil, $user['id']]);
            
            throw new Exception('بيانات تسجيل الدخول غير صحيحة');
        }
        
        // تسجيل دخول ناجح
        session_regenerate_id(true);
        
        $_SESSION['authenticated'] = true;
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['last_activity'] = time();
        $_SESSION['ip_address'] = getRealIP();
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $_SESSION['csrf_token'] = generateSecureToken(32);
        
        // تحديث بيانات المستخدم
        $stmt = $pdo->prepare("
            UPDATE users 
            SET last_login = NOW(), login_count = login_count + 1, 
                failed_login_attempts = 0, locked_until = NULL 
            WHERE id = ?
        ");
        $stmt->execute([$user['id']]);
        
        // تسجيل النشاط
        logActivity('user_login', "User {$user['username']} logged in successfully");
        
        // تذكر المستخدم
        if ($remember) {
            $token = generateSecureToken(64);
            $expires = time() + (30 * 24 * 3600); // 30 يوم
            
            setcookie('remember_token', $token, $expires, '/', '', true, true);
            
            // حفظ التوكن في قاعدة البيانات
            $stmt = $pdo->prepare("
                INSERT INTO user_sessions (user_id, session_token, expires_at) 
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', $expires)]);
        }
        
        // إعادة التوجيه
        $redirect = $_GET['redirect'] ?? 'dashboard.php';
        header('Location: ' . $redirect);
        exit;
        
    } catch (Exception $e) {
        $error = $e->getMessage();
        logError('Login error: ' . $error);
    }
}

// إنشاء CSRF Token
$csrf_token = $_SESSION['csrf_token'] ?? generateSecureToken(32);
$_SESSION['csrf_token'] = $csrf_token;
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول - WaSys</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/tailwindcss/2.2.19/tailwind.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .login-container {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        .login-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }
        .input-field {
            transition: all 0.3s ease;
        }
        .input-field:focus {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }
        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: all 0.3s ease;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
        }
    </style>
</head>
<body>
    <div class="login-container flex items-center justify-center p-4">
        <div class="login-card w-full max-w-md p-8">
            <!-- Header -->
            <div class="text-center mb-8">
                <div class="mx-auto w-20 h-20 bg-gradient-to-r from-blue-500 to-purple-600 rounded-full flex items-center justify-center mb-4">
                    <i class="fas fa-comment-dots text-white text-2xl"></i>
                </div>
                <h1 class="text-3xl font-bold text-gray-800 mb-2">WaSys</h1>
                <p class="text-gray-600">نظام إدارة التسويق عبر الواتساب</p>
            </div>
            
            <!-- Error Message -->
            <?php if ($error): ?>
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-lg mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle ml-2"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Success Message -->
            <?php if ($success): ?>
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle ml-2"></i>
                        <span><?= htmlspecialchars($success) ?></span>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Login Form -->
            <form method="POST" action="" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                
                <!-- Username Field -->
                <div>
                    <label for="username" class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-user ml-2"></i>
                        اسم المستخدم أو البريد الإلكتروني
                    </label>
                    <input 
                        type="text" 
                        id="username" 
                        name="username" 
                        required
                        class="input-field w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                        placeholder="أدخل اسم المستخدم"
                        value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                    >
                </div>
                
                <!-- Password Field -->
                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700 mb-2">
                        <i class="fas fa-lock ml-2"></i>
                        كلمة المرور
                    </label>
                    <div class="relative">
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            required
                            class="input-field w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent pl-12"
                            placeholder="أدخل كلمة المرور"
                        >
                        <button 
                            type="button" 
                            class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600"
                            onclick="togglePassword()"
                        >
                            <i class="fas fa-eye" id="toggleIcon"></i>
                        </button>
                    </div>
                </div>
                
                <!-- Remember Me -->
                <div class="flex items-center justify-between">
                    <label class="flex items-center">
                        <input type="checkbox" name="remember" class="rounded border-gray-300 text-blue-600">
                        <span class="mr-2 text-sm text-gray-600">تذكرني</span>
                    </label>
                    <a href="forgot-password.php" class="text-sm text-blue-600 hover:text-blue-800">
                        نسيت كلمة المرور؟
                    </a>
                </div>
                
                <!-- Submit Button -->
                <button 
                    type="submit" 
                    class="btn-login w-full py-3 px-4 text-white font-medium rounded-lg"
                >
                    <i class="fas fa-sign-in-alt ml-2"></i>
                    تسجيل الدخول
                </button>
            </form>
            
            <!-- Footer -->
            <div class="mt-8 text-center">
                <p class="text-sm text-gray-600">
                    &copy; <?= date('Y') ?> WaSys. جميع الحقوق محفوظة.
                </p>
            </div>
        </div>
    </div>
    
    <script>
        function togglePassword() {
            const passwordField = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordField.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }
        
        // Auto-focus on username field
        document.getElementById('username').focus();
        
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const username = document.getElementById('username').value.trim();
            const password = document.getElementById('password').value;
            
            if (!username || !password) {
                e.preventDefault();
                alert('يرجى ملء جميع الحقول المطلوبة');
                return false;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('كلمة المرور يجب أن تكون 6 أحرف على الأقل');
                return false;
            }
        });
    </script>
</body>
</html>