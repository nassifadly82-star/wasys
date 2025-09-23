<?php
/**
 * =====================================================
 * WaSys - Header Component
 * =====================================================
 * مكون رأس الصفحة المحدث
 * 
 * @file includes/header.php
 * @version 2.0.0
 * @author WaSys Development Team
 */

// التحقق من وجود الجلسة
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$current_page = basename($_SERVER['PHP_SELF'], '.php');
$user_name = $_SESSION['username'] ?? 'المستخدم';
$user_role = $_SESSION['user_role'] ?? 'user';
?>

<header class="topbar">
    <!-- Mobile Menu Toggle -->
    <button class="mobile-menu-toggle md:hidden" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>
    
    <!-- Search Bar -->
    <div class="search-container">
        <input type="text" class="search" placeholder="ابحث..." id="globalSearch">
        <i class="fas fa-search search-icon"></i>
    </div>
    
    <!-- Top Actions -->
    <div class="top-actions">
        <!-- Notifications -->
        <div class="notification-dropdown">
            <button class="icon-btn" aria-label="الإشعارات" onclick="toggleNotifications()">
                <i class="fas fa-bell"></i>
                <span class="notification-badge" id="notificationCount">3</span>
            </button>
            
            <!-- Notification Dropdown -->
            <div class="dropdown-menu notification-menu" id="notificationDropdown">
                <div class="dropdown-header">
                    <h4>الإشعارات</h4>
                    <span class="mark-all-read" onclick="markAllAsRead()">تمييز الكل كمقروء</span>
                </div>
                <div class="dropdown-body">
                    <div class="notification-item unread">
                        <div class="notification-icon">
                            <i class="fas fa-whatsapp text-green-500"></i>
                        </div>
                        <div class="notification-content">
                            <p>تم إرسال 250 رسالة بنجاح</p>
                            <span class="notification-time">منذ 5 دقائق</span>
                        </div>
                    </div>
                    <div class="notification-item">
                        <div class="notification-icon">
                            <i class="fas fa-user text-blue-500"></i>
                        </div>
                        <div class="notification-content">
                            <p>تم إضافة جهة اتصال جديدة</p>
                            <span class="notification-time">منذ ساعة</span>
                        </div>
                    </div>
                    <div class="notification-item">
                        <div class="notification-icon">
                            <i class="fas fa-chart-bar text-purple-500"></i>
                        </div>
                        <div class="notification-content">
                            <p>تقرير الرسائل الأسبوعي جاهز</p>
                            <span class="notification-time">منذ يومين</span>
                        </div>
                    </div>
                </div>
                <div class="dropdown-footer">
                    <a href="notifications.php" class="view-all">عرض جميع الإشعارات</a>
                </div>
            </div>
        </div>
        
        <!-- Settings -->
        <button class="icon-btn" aria-label="الإعدادات" onclick="window.location.href='settings.php'">
            <i class="fas fa-cog"></i>
        </button>
        
        <!-- User Profile Dropdown -->
        <div class="user-dropdown">
            <button class="user-profile-btn" onclick="toggleUserMenu()">
                <div class="avatar">
                    <?= strtoupper(substr($user_name, 0, 1)) ?>
                </div>
                <div class="user-info">
                    <span class="user-name"><?= htmlspecialchars($user_name) ?></span>
                    <span class="user-role"><?= $user_role === 'admin' ? 'مدير' : 'مستخدم' ?></span>
                </div>
                <i class="fas fa-chevron-down"></i>
            </button>
            
            <!-- User Dropdown Menu -->
            <div class="dropdown-menu user-menu" id="userDropdown">
                <div class="dropdown-header">
                    <div class="user-avatar-large">
                        <?= strtoupper(substr($user_name, 0, 1)) ?>
                    </div>
                    <div class="user-details">
                        <strong><?= htmlspecialchars($user_name) ?></strong>
                        <span><?= htmlspecialchars($_SESSION['email'] ?? '') ?></span>
                    </div>
                </div>
                
                <div class="dropdown-body">
                    <a href="profile.php" class="dropdown-item">
                        <i class="fas fa-user"></i>
                        <span>الملف الشخصي</span>
                    </a>
                    <a href="settings.php" class="dropdown-item">
                        <i class="fas fa-cog"></i>
                        <span>الإعدادات</span>
                    </a>
                    <a href="help.php" class="dropdown-item">
                        <i class="fas fa-question-circle"></i>
                        <span>المساعدة</span>
                    </a>
                    <div class="dropdown-divider"></div>
                    <a href="logout.php" class="dropdown-item text-danger">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>تسجيل الخروج</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- Page Loading Indicator -->
<div class="page-loader" id="pageLoader">
    <div class="loader-spinner"></div>
</div>

<script>
// Toggle functions
function toggleNotifications() {
    const dropdown = document.getElementById('notificationDropdown');
    dropdown.classList.toggle('show');
    
    // Close user menu if open
    document.getElementById('userDropdown').classList.remove('show');
}

function toggleUserMenu() {
    const dropdown = document.getElementById('userDropdown');
    dropdown.classList.toggle('show');
    
    // Close notifications if open
    document.getElementById('notificationDropdown').classList.remove('show');
}

function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const content = document.querySelector('.content');
    
    sidebar.classList.toggle('mobile-hidden');
    content.classList.toggle('sidebar-mobile-hidden');
}

function markAllAsRead() {
    const notificationItems = document.querySelectorAll('.notification-item.unread');
    notificationItems.forEach(item => {
        item.classList.remove('unread');
    });
    
    const badge = document.getElementById('notificationCount');
    badge.style.display = 'none';
}

// Close dropdowns when clicking outside
document.addEventListener('click', function(event) {
    const dropdowns = document.querySelectorAll('.dropdown-menu.show');
    const isClickInsideDropdown = event.target.closest('.notification-dropdown, .user-dropdown');
    
    if (!isClickInsideDropdown) {
        dropdowns.forEach(dropdown => {
            dropdown.classList.remove('show');
        });
    }
});

// Search functionality
document.getElementById('globalSearch').addEventListener('input', function(e) {
    const query = e.target.value;
    if (query.length > 2) {
        // Implement search functionality
        console.log('Searching for:', query);
    }
});
</script>