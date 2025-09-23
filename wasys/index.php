<?php
// index.php - الصفحة الرئيسية الكاملة
session_start();

// إعدادات قاعدة البيانات
require_once 'config/database.php';

try {
    // التحقق من حالة الاتصال بالواتساب
    $stmt = $pdo->prepare("SELECT * FROM whatsapp_sessions WHERE id = 1");
    $stmt->execute();
    $session = $stmt->fetch(PDO::FETCH_ASSOC);

    $qr_code = $session['qr_code'] ?? '';
    $is_connected = $session['is_connected'] ?? false;
    $last_seen = $session['last_seen'] ?? '';
} catch (Exception $e) {
    $qr_code = '';
    $is_connected = false;
    $last_seen = '';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WaSys - WhatsApp Marketing Tool</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/tailwindcss/2.2.19/tailwind.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .rtl { direction: rtl; }
        .qr-code { max-width: 300px; margin: 20px auto; }
        .status-connected { background: linear-gradient(135deg, #10B981, #059669); }
        .status-disconnected { background: linear-gradient(135deg, #EF4444, #DC2626); }
        .glassmorphism {
            background: rgba(255, 255, 255, 0.25);
            box-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.37);
            backdrop-filter: blur(4px);
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.18);
        }
        .tab-btn.active {
            background: #3B82F6;
            color: white;
        }
        .tab-btn {
            color: #6B7280;
        }
        .tab-btn:hover {
            background: #F3F4F6;
        }
        .toast {
            transform: translateX(100%);
            transition: transform 0.3s ease;
        }
        .toast.show {
            transform: translateX(0);
        }
    </style>
</head>
<body class="bg-gradient-to-br from-blue-50 to-indigo-100 min-h-screen">
    
    <!-- Header -->
    <header class="bg-white shadow-lg">
        <div class="container mx-auto px-4 py-4">
            <div class="flex justify-between items-center">
                <div class="flex items-center space-x-4 space-x-reverse">
                    <i class="fab fa-whatsapp text-4xl text-green-500"></i>
                    <h1 class="text-2xl font-bold text-gray-800">WaSys</h1>
                </div>
                <div class="flex items-center space-x-4 space-x-reverse">
                    <?php if ($is_connected): ?>
                        <div class="flex items-center status-connected text-white px-4 py-2 rounded-full">
                            <i class="fas fa-check-circle ml-2"></i>
                            متصل
                        </div>
                    <?php else: ?>
                        <div class="flex items-center status-disconnected text-white px-4 py-2 rounded-full">
                            <i class="fas fa-exclamation-circle ml-2"></i>
                            غير متصل
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <div class="container mx-auto px-4 py-8">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            
            <!-- WhatsApp Connection Panel -->
            <div class="lg:col-span-1">
                <div class="glassmorphism p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-4 flex items-center">
                        <i class="fas fa-link ml-2"></i>
                        حالة الاتصال
                    </h2>
                    
                    <?php if (!$is_connected && $qr_code): ?>
                        <div class="text-center">
                            <p class="text-gray-600 mb-4">امسح الكود للاتصال:</p>
                            <div class="qr-code bg-white p-4 rounded-lg">
                                <img src="<?php echo $qr_code; ?>" alt="QR Code" class="w-full">
                            </div>
                            <button onclick="refreshQR()" class="mt-4 bg-blue-500 text-white px-4 py-2 rounded-lg hover:bg-blue-600">
                                <i class="fas fa-refresh ml-2"></i>
                                تحديث الكود
                            </button>
                        </div>
                    <?php elseif (!$is_connected): ?>
                        <div class="text-center">
                            <p class="text-gray-600 mb-4">اضغط للاتصال بالواتساب</p>
                            <button onclick="connectWhatsApp()" class="bg-green-500 text-white px-6 py-3 rounded-lg hover:bg-green-600">
                                <i class="fab fa-whatsapp ml-2"></i>
                                اتصال بالواتساب
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="text-center">
                            <div class="bg-green-100 text-green-800 p-4 rounded-lg mb-4">
                                <i class="fas fa-check-circle text-2xl mb-2"></i>
                                <p class="font-semibold">متصل بنجاح!</p>
                                <p class="text-sm">آخر نشاط: <?php echo $last_seen ? date('H:i d/m/Y', strtotime($last_seen)) : 'غير محدد'; ?></p>
                            </div>
                            <button onclick="disconnectWhatsApp()" class="bg-red-500 text-white px-4 py-2 rounded-lg hover:bg-red-600">
                                <i class="fas fa-sign-out-alt ml-2"></i>
                                قطع الاتصال
                            </button>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Statistics -->
                <div class="glassmorphism p-6 mt-6">
                    <h3 class="text-lg font-bold text-gray-800 mb-4">إحصائيات اليوم</h3>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">الرسائل المرسلة:</span>
                            <span class="font-bold text-green-600" id="sent-today">0</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">رسائل فاشلة:</span>
                            <span class="font-bold text-red-600" id="failed-today">0</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">جهات الاتصال:</span>
                            <span class="font-bold text-blue-600" id="total-contacts">0</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Content Area -->
            <div class="lg:col-span-2">
                
                <!-- Tabs Navigation -->
                <div class="glassmorphism p-1 mb-6">
                    <div class="flex space-x-1 space-x-reverse">
                        <button onclick="showTab('send-message')" class="tab-btn active flex-1 py-3 px-4 text-center rounded-lg transition-colors">
                            <i class="fas fa-paper-plane ml-2"></i>
                            إرسال رسالة
                        </button>
                        <button onclick="showTab('contacts')" class="tab-btn flex-1 py-3 px-4 text-center rounded-lg transition-colors">
                            <i class="fas fa-address-book ml-2"></i>
                            جهات الاتصال
                        </button>
                        <button onclick="showTab('campaigns')" class="tab-btn flex-1 py-3 px-4 text-center rounded-lg transition-colors">
                            <i class="fas fa-bullhorn ml-2"></i>
                            الحملات
                        </button>
                        <button onclick="showTab('history')" class="tab-btn flex-1 py-3 px-4 text-center rounded-lg transition-colors">
                            <i class="fas fa-history ml-2"></i>
                            السجل
                        </button>
                    </div>
                </div>

                <!-- Send Message Tab -->
                <div id="send-message" class="tab-content glassmorphism p-6">
                    <h2 class="text-xl font-bold text-gray-800 mb-6">إرسال رسالة جديدة</h2>
                    
                    <form id="message-form" class="space-y-4">
                        <div>
                            <label class="block text-gray-700 font-semibold mb-2">رقم الهاتف:</label>
                            <input type="text" id="phone" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" 
                                   placeholder="مثال: 201234567890" dir="ltr">
                        </div>
                        
                        <div>
                            <label class="block text-gray-700 font-semibold mb-2">الرسالة:</label>
                            <textarea id="message" rows="6" class="w-full p-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500" 
                                      placeholder="اكتب رسالتك هنا..."></textarea>
                            <div class="text-sm text-gray-500 mt-1">
                                عدد الأحرف: <span id="char-count">0</span>
                            </div>
                        </div>

                        <div class="flex space-x-4 space-x-reverse">
                            <button type="submit" class="bg-green-500 text-white px-6 py-3 rounded-lg hover:bg-green-600 flex items-center">
                                <i class="fas fa-paper-plane ml-2"></i>
                                إرسال الآن
                            </button>
                            <button type="button" onclick="previewMessage()" class="bg-blue-500 text-white px-6 py-3 rounded-lg hover:bg-blue-600 flex items-center">
                                <i class="fas fa-eye ml-2"></i>
                                معاينة
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Contacts Tab -->
                <div id="contacts" class="tab-content glassmorphism p-6 hidden">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-xl font-bold text-gray-800">إدارة جهات الاتصال</h2>
                        <button onclick="showAddContactModal()" class="bg-blue-500 text-white px-4 py-2 rounded-lg hover:bg-blue-600">
                            <i class="fas fa-plus ml-2"></i>
                            إضافة جهة اتصال
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full bg-white rounded-lg overflow-hidden shadow">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-right">الاسم</th>
                                    <th class="px-4 py-3 text-right">رقم الهاتف</th>
                                    <th class="px-4 py-3 text-right">المجموعة</th>
                                    <th class="px-4 py-3 text-right">آخر رسالة</th>
                                    <th class="px-4 py-3 text-right">الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody id="contacts-table">
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-gray-500">
                                        جاري تحميل جهات الاتصال...
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Campaigns Tab -->
                <div id="campaigns" class="tab-content glassmorphism p-6 hidden">
                    <div class="flex justify-between items-center mb-6">
                        <h2 class="text-xl font-bold text-gray-800">إدارة الحملات</h2>
                        <button onclick="showCreateCampaignModal()" class="bg-blue-500 text-white px-4 py-2 rounded-lg hover:bg-blue-600">
                            <i class="fas fa-plus ml-2"></i>
                            حملة جديدة
                        </button>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4" id="campaigns-grid">
                        <div class="bg-white p-6 rounded-lg shadow text-center">
                            <i class="fas fa-bullhorn text-4xl text-blue-500 mb-4"></i>
                            <h3 class="text-lg font-semibold mb-2">لا توجد حملات</h3>
                            <p class="text-gray-600">ابدأ بإنشاء حملتك الأولى</p>
                        </div>
                    </div>
                </div>

                <!-- History Tab -->
                <div id="history" class="tab-content glassmorphism p-6 hidden">
                    <h2 class="text-xl font-bold text-gray-800 mb-6">سجل الرسائل</h2>
                    
                    <div class="bg-white rounded-lg shadow overflow-hidden">
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-3 text-right">التاريخ</th>
                                        <th class="px-4 py-3 text-right">رقم الهاتف</th>
                                        <th class="px-4 py-3 text-right">الرسالة</th>
                                        <th class="px-4 py-3 text-right">الحالة</th>
                                    </tr>
                                </thead>
                                <tbody id="history-table">
                                    <tr>
                                        <td colspan="4" class="text-center py-4 text-gray-500">
                                            جاري تحميل السجل...
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notifications -->
    <div id="toast-container" class="fixed top-4 left-4 z-50"></div>

    <!-- Contact Modal -->
    <div id="contact-modal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
        <div class="bg-white rounded-lg p-6 m-4 max-w-md w-full">
            <h3 class="text-lg font-bold mb-4">إضافة جهة اتصال جديدة</h3>
            <form id="contact-form" class="space-y-4">
                <input type="text" id="contact-name" placeholder="الاسم" class="w-full p-2 border rounded-lg">
                <input type="text" id="contact-phone" placeholder="رقم الهاتف" class="w-full p-2 border rounded-lg" dir="ltr">
                <input type="email" id="contact-email" placeholder="البريد الإلكتروني" class="w-full p-2 border rounded-lg" dir="ltr">
                <textarea id="contact-notes" placeholder="ملاحظات" class="w-full p-2 border rounded-lg" rows="3"></textarea>
                <div class="flex space-x-2 space-x-reverse">
                    <button type="submit" class="flex-1 bg-blue-500 text-white py-2 rounded-lg hover:bg-blue-600">حفظ</button>
                    <button type="button" onclick="hideAddContactModal()" class="flex-1 bg-gray-300 text-gray-700 py-2 rounded-lg hover:bg-gray-400">إلغاء</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Tab functionality
        function showTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.add('hidden');
            });
            
            // Remove active class from all buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active', 'bg-blue-500', 'text-white');
                btn.classList.add('text-gray-600', 'hover:bg-gray-100');
            });
            
            // Show selected tab
            document.getElementById(tabName).classList.remove('hidden');
            
            // Add active class to clicked button
            event.target.closest('.tab-btn').classList.add('active', 'bg-blue-500', 'text-white');
            event.target.closest('.tab-btn').classList.remove('text-gray-600', 'hover:bg-gray-100');
            
            // Load content for specific tabs
            if (tabName === 'contacts') {
                loadContacts();
            } else if (tabName === 'history') {
                loadHistory();
            }
        }

        // Character counter
        document.getElementById('message').addEventListener('input', function() {
            document.getElementById('char-count').textContent = this.value.length;
        });

        // WhatsApp connection functions
        async function connectWhatsApp() {
            try {
                const response = await fetch('api/whatsapp.php?action=connect', {
                    method: 'POST'
                });
                const result = await response.json();
                
                if (result.success) {
                    showToast('جاري الاتصال...', 'info');
                    setTimeout(() => location.reload(), 2000);
                } else {
                    showToast('خطأ في الاتصال: ' + result.message, 'error');
                }
            } catch (error) {
                showToast('خطأ في الشبكة', 'error');
            }
        }

        async function refreshQR() {
            try {
                const response = await fetch('api/whatsapp.php?action=refresh_qr');
                const result = await response.json();
                
                if (result.success) {
                    location.reload();
                }
            } catch (error) {
                showToast('خطأ في تحديث الكود', 'error');
            }
        }

        async function disconnectWhatsApp() {
            try {
                const response = await fetch('api/whatsapp.php?action=disconnect', {
                    method: 'POST'
                });
                const result = await response.json();
                
                if (result.success) {
                    showToast('تم قطع الاتصال', 'info');
                    setTimeout(() => location.reload(), 1000);
                }
            } catch (error) {
                showToast('خطأ في قطع الاتصال', 'error');
            }
        }

        // Message sending
        document.getElementById('message-form').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const phone = document.getElementById('phone').value.trim();
            const message = document.getElementById('message').value.trim();
            
            if (!phone || !message) {
                showToast('يرجى ملء جميع الحقول', 'error');
                return;
            }

            try {
                const response = await fetch('api/send_message.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        phone: phone,
                        message: message
                    })
                });

                const result = await response.json();
                
                if (result.success) {
                    showToast('تم إرسال الرسالة بنجاح!', 'success');
                    document.getElementById('message-form').reset();
                    document.getElementById('char-count').textContent = '0';
                    updateStats();
                } else {
                    showToast('خطأ في الإرسال: ' + result.message, 'error');
                }
            } catch (error) {
                showToast('خطأ في الشبكة', 'error');
            }
        });

        // Contact management
        function showAddContactModal() {
            document.getElementById('contact-modal').classList.remove('hidden');
            document.getElementById('contact-modal').classList.add('flex');
        }

        function hideAddContactModal() {
            document.getElementById('contact-modal').classList.add('hidden');
            document.getElementById('contact-modal').classList.remove('flex');
            document.getElementById('contact-form').reset();
        }

        document.getElementById('contact-form').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const name = document.getElementById('contact-name').value.trim();
            const phone = document.getElementById('contact-phone').value.trim();
            const email = document.getElementById('contact-email').value.trim();
            const notes = document.getElementById('contact-notes').value.trim();
            
            if (!name || !phone) {
                showToast('يرجى ملء الاسم ورقم الهاتف على الأقل', 'error');
                return;
            }

            try {
                const response = await fetch('api/contacts.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        name: name,
                        phone: phone,
                        email: email,
                        notes: notes,
                        group_name: 'default'
                    })
                });

                const result = await response.json();
                
                if (result.success) {
                    showToast('تم إضافة جهة الاتصال بنجاح!', 'success');
                    hideAddContactModal();
                    loadContacts();
                    updateStats();
                } else {
                    showToast('خطأ: ' + result.message, 'error');
                }
            } catch (error) {
                showToast('خطأ في الشبكة', 'error');
            }
        });

        async function loadContacts() {
            try {
                const response = await fetch('api/contacts.php');
                const result = await response.json();
                
                if (result.success) {
                    const tbody = document.getElementById('contacts-table');
                    tbody.innerHTML = '';
                    
                    if (result.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-gray-500">لا توجد جهات اتصال</td></tr>';
                        return;
                    }
                    
                    result.data.forEach(contact => {
                        const row = document.createElement('tr');
                        row.innerHTML = `
                            <td class="px-4 py-2">${contact.name}</td>
                            <td class="px-4 py-2" dir="ltr">${contact.phone}</td>
                            <td class="px-4 py-2">${contact.group_name}</td>
                            <td class="px-4 py-2">${contact.created_at || 'لا توجد'}</td>
                            <td class="px-4 py-2">
                                <button onclick="sendToContact('${contact.phone}', '${contact.name}')" class="text-green-600 hover:text-green-800 ml-2">
                                    <i class="fas fa-paper-plane"></i>
                                </button>
                                <button onclick="deleteContact(${contact.id})" class="text-red-600 hover:text-red-800">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        `;
                        tbody.appendChild(row);
                    });
                }
            } catch (error) {
                console.error('Error loading contacts:', error);
                document.getElementById('contacts-table').innerHTML = '<tr><td colspan="5" class="text-center py-4 text-red-500">خطأ في تحميل جهات الاتصال</td></tr>';
            }
        }

        async function loadHistory() {
            try {
                const response = await fetch('api/history.php');
                const result = await response.json();
                
                if (result.success) {
                    const tbody = document.getElementById('history-table');
                    tbody.innerHTML = '';
                    
                    if (result.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-4 text-gray-500">لا توجد رسائل</td></tr>';
                        return;
                    }
                    
                    result.data.forEach(message => {
                        const statusClass = message.status === 'sent' ? 'text-green-600' : 'text-red-600';
                        const statusText = message.status === 'sent' ? 'مرسل' : 'فشل';
                        
                        const row = document.createElement('tr');
                        row.innerHTML = `
                            <td class="px-4 py-2">${new Date(message.sent_at).toLocaleString('ar-EG')}</td>
                            <td class="px-4 py-2" dir="ltr">${message.phone}</td>
                            <td class="px-4 py-2">${message.message.substring(0, 50)}${message.message.length > 50 ? '...' : ''}</td>
                            <td class="px-4 py-2">
                                <span class="${statusClass}">${statusText}</span>
                            </td>
                        `;
                        tbody.appendChild(row);
                    });
                }
            } catch (error) {
                console.error('Error loading history:', error);
                document.getElementById('history-table').innerHTML = '<tr><td colspan="4" class="text-center py-4 text-red-500">خطأ في تحميل السجل</td></tr>';
            }
        }

        function sendToContact(phone, name) {
            showTab('send-message');
            document.getElementById('phone').value = phone;
            document.getElementById('message').value = `مرحباً ${name}، `;
            document.getElementById('message').focus();
        }

        function previewMessage() {
            const phone = document.getElementById('phone').value;
            const message = document.getElementById('message').value;
            
            if (!phone || !message) {
                showToast('يرجى ملء رقم الهاتف والرسالة', 'error');
                return;
            }
            
            alert(`معاينة الرسالة:\n\nإلى: ${phone}\n\nالرسالة:\n${message}`);
        }

        // Toast notifications
        function showToast(message, type = 'info') {
            const toast = document.createElement('div');
            toast.className = `toast mb-4 p-4 rounded-lg shadow-lg text-white max-w-sm`;
            
            switch(type) {
                case 'success':
                    toast.classList.add('bg-green-500');
                    break;
                case 'error':
                    toast.classList.add('bg-red-500');
                    break;
                case 'info':
                default:
                    toast.classList.add('bg-blue-500');
            }
            
            toast.textContent = message;
            document.getElementById('toast-container').appendChild(toast);
            
            // Show toast
            setTimeout(() => {
                toast.classList.add('show');
            }, 100);
            
            // Hide toast after 3 seconds
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => {
                    if (toast.parentNode) {
                        toast.parentNode.removeChild(toast);
                    }
                }, 300);
            }, 3000);
        }

        // Update statistics
        async function updateStats() {
            try {
                const response = await fetch('api/stats.php');
                const result = await response.json();
                
                if (result.success) {
                    document.getElementById('sent-today').textContent = result.data.sent_today || 0;
                    document.getElementById('failed-today').textContent = result.data.failed_today || 0;
                    document.getElementById('total-contacts').textContent = result.data.total_contacts || 0;
                }
            } catch (error) {
                console.error('Error updating stats:', error);
            }
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Set first tab as active
            showTab('send-message');
            updateStats();
            
            // Check connection status every 30 seconds
            setInterval(updateStats, 30000);
        });

        // Close modal when clicking outside
        document.getElementById('contact-modal').addEventListener('click', function(e) {
            if (e.target === this) {
                hideAddContactModal();
            }
        });

        function deleteContact(contactId) {
            if (!confirm('هل أنت متأكد من حذف جهة الاتصال؟')) {
                return;
            }

            fetch('api/contacts.php', {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    id: contactId
                })
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    showToast('تم حذف جهة الاتصال بنجاح', 'success');
                    loadContacts();
                    updateStats();
                } else {
                    showToast('خطأ في الحذف: ' + result.message, 'error');
                }
            })
            .catch(error => {
                showToast('خطأ في الشبكة', 'error');
            });
        }

        function showCreateCampaignModal() {
            showToast('ميزة الحملات قيد التطوير', 'info');
        }
    </script>

</body>
</html>