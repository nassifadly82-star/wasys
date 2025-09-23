<?php
/**
 * =====================================================
 * WaSys - Sidebar Navigation Component
 * =====================================================
 * مكون التنقل الجانبي المحدث
 * 
 * @file includes/sidebar.php
 * @version 2.0.0
 * @author WaSys Development Team
 */

$current_page = basename($_SERVER['PHP_SELF'], '.php');
$user_role = $_SESSION['user_role'] ?? 'user';

// تحديد عناصر القائمة
$menu_items = [
    [
        'id' => 'dashboard',
        'title' => 'لوحة التحكم',
        'icon' => 'fas fa-tachometer-alt',
        'url' => 'dashboard.php',
        'active' => $current_page === 'dashboard'
    ],
    [
        'id' => 'contacts',
        'title' => 'جهات الاتصال',
        'icon' => 'fas fa-address-book',
        'url' => 'contacts.php',
        'active' => $current_page === 'contacts',
        'badge' => '1,247'
    ],
    [
        'id' => 'messages',
        'title' => 'الرسائل',
        'icon' => 'fas fa-comments',
        'url' => 'messages.php',
        'active' => $current_page === 'messages',
        'submenu' => [
            [
                'title' => 'رسالة جديدة',
                'url' => 'messages.php?action=new',
                'icon' => 'fas fa-plus'
            ],
            [
                'title' => 'الرسائل المرسلة',
                'url' => 'messages.php?status=sent',
                'icon' => 'fas fa-paper-plane'
            ],
            [
                'title' => 'قوالب الرسائل',
                'url' => 'templates.php',
                'icon' => 'fas fa-file-alt'
            ]
        ]
    ],
    [
        'id' => 'campaigns',
        'title' => 'الحملات',
        'icon' => 'fas fa-bullhorn',
        'url' => 'campaigns.php',
        'active' => $current_page === 'campaigns'
    ],
    [
        'id' => 'reports',
        'title' => 'التقارير',
        'icon' => 'fas fa-chart-bar',
        'url' => 'reports.php',
        'active' => $current_page === 'reports',
        'submenu' => [
            [
                'title' => 'تقرير الرسائل',
                'url' => 'reports.php?type=messages',
                'icon' => 'fas fa-envelope'
            ],
            [
                'title' => 'تقرير الحملات',
                'url' => 'reports.php?type=campaigns',
                'icon' => 'fas fa-chart-line'
            ],
            [
                'title' => 'إحصائيات مفصلة',
                'url' => 'reports.php?type=detailed',
                'icon' => 'fas fa-chart-pie'
            ]
        ]
    ],
    [
        'id' => 'files',
        'title' => 'الملفات',
        'icon' => 'fas fa-folder',
        'url' => 'files.php',
        'active' => $current_page === 'files'
    ],
    [
        'id' => 'whatsapp',
        'title' => 'إعداد WhatsApp',
        'icon' => 'fab fa-whatsapp',
        'url' => 'whatsapp-setup.php',
        'active' => $current_page === 'whatsapp-setup'
    ]
];

// إضافة عناصر المدير
if ($user_role === 'admin') {
    $menu_items[] = [
        'id' => 'users',
        'title' => 'المستخدمين',
        'icon' => 'fas fa-users',
        'url' => 'users.php',
        'active' => $current_page === 'users'
    ];
    $menu_items[] = [
        'id' => 'settings',
        'title' => 'الإعدادات',
        'icon' => 'fas fa-cog',
        'url' => 'settings.php',
        'active' => $current_page === 'settings',
        'submenu' => [
            [
                'title' => 'الإعدادات العامة',
                'url' => 'settings.php?tab=general',
                'icon' => 'fas fa-sliders-h'
            ],
            [
                'title' => 'إعدادات WhatsApp',
                'url' => 'settings.php?tab=whatsapp',
                'icon' => 'fab fa-whatsapp'
            ],
            [
                'title' => 'النسخ الاحتياطي',
                'url' => 'settings.php?tab=backup',
                'icon' => 'fas fa-download'
            ]
        ]
    ];
}
?>

<aside class="sidebar" id="sidebar">
    <!-- Brand Section -->
    <div class="brand">
        <img src="assets/logo-21st.png" alt="21st WAsys" class="logo" />
        <span class="product-name">WAsys</span>
        <div class="version-badge">v1.0</div>
    </div>
    
    <!-- Connection Status -->
    <div class="connection-status">
        <div class="status-indicator" id="connectionStatus">
            <div class="status-dot"></div>
            <span class="status-text">جاري الاتصال...</span>
        </div>
    </div>
    
    <!-- Navigation Menu -->
    <nav class="menu">
        <?php foreach ($menu_items as $item): ?>
            <div class="menu-group">
                <a href="<?= $item['url'] ?>" 
                   class="menu-item <?= $item['active'] ? 'is-active' : '' ?>"
                   data-page="<?= $item['id'] ?>">
                    <span class="menu-icon">
                        <i class="<?= $item['icon'] ?>"></i>
                    </span>
                    <span class="menu-text"><?= $item['title'] ?></span>
                    
                    <?php if (isset($item['badge'])): ?>
                        <span class="menu-badge"><?= $item['badge'] ?></span>
                    <?php endif; ?>
                    
                    <?php if (isset($item['submenu'])): ?>
                        <span class="submenu-toggle">
                            <i class="fas fa-chevron-left"></i>
                        </span>
                    <?php endif; ?>
                </a>
                
                <?php if (isset($item['submenu']) && $item['active']): ?>
                    <div class="submenu">
                        <?php foreach ($item['submenu'] as $subitem): ?>
                            <a href="<?= $subitem['url'] ?>" class="submenu-item">
                                <i class="<?= $subitem['icon'] ?>"></i>
                                <span><?= $subitem['title'] ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </nav>
    
    <!-- Quick Actions -->
    <div class="quick-actions">
        <div class="section-title">إجراءات سريعة</div>
        
        <div class="quick-action-item">
            <button class="quick-btn" onclick="openNewMessageModal()">
                <i class="fas fa-paper-plane"></i>
                <span>رسالة سريعة</span>
            </button>
        </div>
        
        <div class="quick-action-item">
            <button class="quick-btn" onclick="importContacts()">
                <i class="fas fa-upload"></i>
                <span>استيراد جهات اتصال</span>
            </button>
        </div>
        
        <div class="quick-action-item">
            <button class="quick-btn" onclick="generateReport()">
                <i class="fas fa-chart-line"></i>
                <span>تقرير سريع</span>
            </button>
        </div>
    </div>
    
    <!-- Storage Info -->
    <div class="storage-info">
        <div class="section-title">مساحة التخزين</div>
        <div class="storage-bar">
            <div class="storage-used" style="width: 65%"></div>
        </div>
        <div class="storage-text">
            <span>6.5 GB مُستخدم من 10 GB</span>
        </div>
    </div>
    
    <!-- Sidebar Footer -->
    <div class="sidebar-footer">
        <div class="help-section">
            <a href="help.php" class="help-link">
                <i class="fas fa-question-circle"></i>
                <span>المساعدة والدعم</span>
            </a>
        </div>
        
        <div class="version-info">
            <span>WaSys v1.0.0</span>
            <span>© 2024 21st Technology</span>
        </div>
    </div>
    
    <!-- Sidebar Toggle for Mobile -->
    <div class="sidebar-overlay" onclick="toggleSidebar()"></div>
</aside>

<script>
// Sidebar functionality
document.addEventListener('DOMContentLoaded', function() {
    // Update connection status
    updateConnectionStatus();
    
    // Auto-update connection status every 30 seconds
    setInterval(updateConnectionStatus, 30000);
    
    // Submenu toggles
    const menuItems = document.querySelectorAll('.menu-item');
    menuItems.forEach(item => {
        const toggle = item.querySelector('.submenu-toggle');
        if (toggle) {
            item.addEventListener('click', function(e) {
                if (e.target === toggle || toggle.contains(e.target)) {
                    e.preventDefault();
                    toggleSubmenu(item);
                }
            });
        }
    });
});

function updateConnectionStatus() {
    fetch('api/whatsapp-status.php')
        .then(response => response.json())
        .then(data => {
            const statusDot = document.querySelector('.status-dot');
            const statusText = document.querySelector('.status-text');
            
            statusDot.className = 'status-dot';
            
            if (data.connected) {
                statusDot.classList.add('connected');
                statusText.textContent = 'متصل - ' + (data.phone || 'WhatsApp');
            } else if (data.connecting) {
                statusText.textContent = 'جاري الاتصال...';
            } else {
                statusDot.classList.add('disconnected');
                statusText.textContent = 'غير متصل';
            }
        })
        .catch(error => {
            console.error('Error updating status:', error);
            const statusDot = document.querySelector('.status-dot');
            const statusText = document.querySelector('.status-text');
            
            statusDot.className = 'status-dot disconnected';
            statusText.textContent = 'خطأ في الاتصال';
        });
}

function toggleSubmenu(menuItem) {
    const submenu = menuItem.querySelector('.submenu');
    const toggle = menuItem.querySelector('.submenu-toggle i');
    
    if (submenu.style.display === 'none' || !submenu.style.display) {
        submenu.style.display = 'flex';
        toggle.style.transform = 'rotate(90deg)';
    } else {
        submenu.style.display = 'none';
        toggle.style.transform = 'rotate(0deg)';
    }
}

// Quick action functions
function openNewMessageModal() {
    // Redirect to new message page or open modal
    window.location.href = 'messages.php?action=new';
}

function importContacts() {
    // Redirect to contacts import page
    window.location.href = 'contacts.php?action=import';
}

function generateReport() {
    // Redirect to quick report generation
    window.location.href = 'reports.php?action=quick';
}
</script>