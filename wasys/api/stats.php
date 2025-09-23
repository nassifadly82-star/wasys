<?php
/**
 * =====================================================
 * WaSys - Statistics & Analytics API
 * =====================================================
 * API الإحصائيات والتحليلات المتقدمة للنظام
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

// Headers للاستجابة
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

// معالجة OPTIONS request للـ CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// التحقق من طريقة الطلب
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => [
            'message' => 'Method not allowed. Use GET only.',
            'code' => 405,
            'allowed_methods' => ['GET']
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// تضمين الملفات المطلوبة
require_once '../config/database.php';
require_once '../config/config.php';
require_once '../middleware/security.php';

/**
 * فئة API الإحصائيات المتقدمة
 */
class AdvancedStatsAPI {
    private $db;
    private $startTime;
    private $cacheTime = 300; // 5 دقائق
    
    public function __construct($database) {
        $this->db = $database;
        $this->startTime = microtime(true);
        
        // تسجيل الطلب
        $this->logRequest();
    }
    
    /**
     * معالجة طلب الإحصائيات
     */
    public function handleRequest() {
        try {
            // الحصول على معاملات الطلب
            $type = $this->getQueryParam('type', 'overview');
            $period = $this->getQueryParam('period', 'today');
            $format = $this->getQueryParam('format', 'json');
            $refresh = $this->getQueryParam('refresh', false);
            
            // التحقق من Cache إذا لم يكن refresh
            if (!$refresh) {
                $cached = $this->getCachedStats($type, $period);
                if ($cached) {
                    return $this->sendResponse($cached);
                }
            }
            
            // معالجة الطلب حسب النوع
            switch($type) {
                case 'overview':
                    $result = $this->getOverviewStats($period);
                    break;
                case 'messages':
                    $result = $this->getMessageStats($period);
                    break;
                case 'contacts':
                    $result = $this->getContactStats();
                    break;
                case 'campaigns':
                    $result = $this->getCampaignStats($period);
                    break;
                case 'performance':
                    $result = $this->getPerformanceStats($period);
                    break;
                case 'realtime':
                    $result = $this->getRealtimeStats();
                    break;
                case 'detailed':
                    $result = $this->getDetailedStats($period);
                    break;
                case 'dashboard':
                    $result = $this->getDashboardStats();
                    break;
                case 'export':
                    $result = $this->getExportableStats($period);
                    break;
                default:
                    $result = $this->getBasicStats();
                    break;
            }
            
            // حفظ في Cache
            if ($result['success']) {
                $this->setCachedStats($type, $period, $result);
            }
            
            return $this->sendResponse($result);
            
        } catch (Exception $e) {
            $this->logError('Stats API error: ' . $e->getMessage());
            return $this->sendResponse([
                'success' => false,
                'error' => [
                    'message' => 'Internal server error',
                    'code' => 500
                ]
            ], 500);
        }
    }
    
    /**
     * إحصائيات عامة شاملة
     */
    private function getOverviewStats($period) {
        try {
            $dateCondition = $this->getDateCondition($period);
            
            // الإحصائيات الأساسية
            $basicStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_messages,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful_messages,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_messages,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_messages,
                    COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered_messages,
                    COUNT(CASE WHEN status = 'read' THEN 1 END) as read_messages,
                    COUNT(DISTINCT contact_id) as unique_contacts_messaged,
                    COUNT(DISTINCT phone) as unique_phones_messaged,
                    AVG(CASE WHEN processing_time IS NOT NULL THEN processing_time END) as avg_processing_time,
                    MIN(created_at) as first_message_date,
                    MAX(created_at) as last_message_date
                FROM sent_messages 
                WHERE $dateCondition
            ");
            
            // حساب معدلات النجاح والتسليم
            $totalMessages = $basicStats['total_messages'];
            $successRate = $totalMessages > 0 ? round(($basicStats['successful_messages'] / $totalMessages) * 100, 2) : 0;
            $deliveryRate = $basicStats['successful_messages'] > 0 ? round(($basicStats['delivered_messages'] / $basicStats['successful_messages']) * 100, 2) : 0;
            $readRate = $basicStats['delivered_messages'] > 0 ? round(($basicStats['read_messages'] / $basicStats['delivered_messages']) * 100, 2) : 0;
            
            // إحصائيات جهات الاتصال
            $contactStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_contacts,
                    COUNT(CASE WHEN is_active = 1 THEN 1 END) as active_contacts,
                    COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as new_contacts_week,
                    COUNT(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as new_contacts_month,
                    COUNT(DISTINCT group_name) as total_groups
                FROM contacts
            ");
            
            // إحصائيات الحملات
            $campaignStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_campaigns,
                    COUNT(CASE WHEN status = 'running' THEN 1 END) as active_campaigns,
                    COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_campaigns,
                    COUNT(CASE WHEN status = 'scheduled' THEN 1 END) as scheduled_campaigns,
                    SUM(sent_count) as total_campaign_messages,
                    AVG(CASE WHEN total_contacts > 0 THEN (sent_count / total_contacts) * 100 END) as avg_campaign_success_rate
                FROM campaigns
            ");
            
            // الرسائل الواردة
            $incomingStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_incoming,
                    COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread_incoming,
                    COUNT(CASE WHEN is_replied = 1 THEN 1 END) as replied_incoming,
                    COUNT(CASE WHEN timestamp >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 END) as incoming_today
                FROM incoming_messages
                WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            ");
            
            // إحصائيات الأداء
            $performanceStats = $this->db->selectOne("
                SELECT 
                    COUNT(CASE WHEN processing_time <= 5 THEN 1 END) as fast_messages,
                    COUNT(CASE WHEN processing_time > 5 AND processing_time <= 15 THEN 1 END) as medium_messages,
                    COUNT(CASE WHEN processing_time > 15 THEN 1 END) as slow_messages,
                    MAX(processing_time) as slowest_message,
                    MIN(processing_time) as fastest_message
                FROM sent_messages 
                WHERE processing_time IS NOT NULL AND $dateCondition
            ");
            
            // الاتجاهات (مقارنة مع الفترة السابقة)
            $previousPeriod = $this->getPreviousPeriodCondition($period);
            $previousStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as prev_total_messages,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as prev_successful_messages
                FROM sent_messages 
                WHERE $previousPeriod
            ");
            
            $messagesTrend = $this->calculateTrend($totalMessages, $previousStats['prev_total_messages']);
            $successTrend = $this->calculateTrend($basicStats['successful_messages'], $previousStats['prev_successful_messages']);
            
            return [
                'success' => true,
                'data' => [
                    'period_info' => [
                        'period' => $period,
                        'description' => $this->getPeriodDescription($period),
                        'date_range' => $this->getDateRange($period),
                        'generated_at' => date('Y-m-d H:i:s')
                    ],
                    'messages' => [
                        'total' => (int)$totalMessages,
                        'successful' => (int)$basicStats['successful_messages'],
                        'failed' => (int)$basicStats['failed_messages'],
                        'pending' => (int)$basicStats['pending_messages'],
                        'delivered' => (int)$basicStats['delivered_messages'],
                        'read' => (int)$basicStats['read_messages'],
                        'success_rate' => $successRate,
                        'delivery_rate' => $deliveryRate,
                        'read_rate' => $readRate,
                        'avg_processing_time' => round($basicStats['avg_processing_time'] ?? 0, 3),
                        'unique_contacts' => (int)$basicStats['unique_contacts_messaged'],
                        'unique_phones' => (int)$basicStats['unique_phones_messaged']
                    ],
                    'contacts' => [
                        'total' => (int)$contactStats['total_contacts'],
                        'active' => (int)$contactStats['active_contacts'],
                        'inactive' => (int)$contactStats['total_contacts'] - (int)$contactStats['active_contacts'],
                        'new_this_week' => (int)$contactStats['new_contacts_week'],
                        'new_this_month' => (int)$contactStats['new_contacts_month'],
                        'total_groups' => (int)$contactStats['total_groups']
                    ],
                    'campaigns' => [
                        'total' => (int)$campaignStats['total_campaigns'],
                        'active' => (int)$campaignStats['active_campaigns'],
                        'completed' => (int)$campaignStats['completed_campaigns'],
                        'scheduled' => (int)$campaignStats['scheduled_campaigns'],
                        'total_messages' => (int)$campaignStats['total_campaign_messages'],
                        'avg_success_rate' => round($campaignStats['avg_campaign_success_rate'] ?? 0, 2)
                    ],
                    'incoming' => [
                        'total' => (int)$incomingStats['total_incoming'],
                        'unread' => (int)$incomingStats['unread_incoming'],
                        'replied' => (int)$incomingStats['replied_incoming'],
                        'today' => (int)$incomingStats['incoming_today'],
                        'response_rate' => $incomingStats['total_incoming'] > 0 ? 
                            round(($incomingStats['replied_incoming'] / $incomingStats['total_incoming']) * 100, 2) : 0
                    ],
                    'performance' => [
                        'fast_messages' => (int)$performanceStats['fast_messages'],
                        'medium_messages' => (int)$performanceStats['medium_messages'],
                        'slow_messages' => (int)$performanceStats['slow_messages'],
                        'fastest_time' => round($performanceStats['fastest_message'] ?? 0, 3),
                        'slowest_time' => round($performanceStats['slowest_message'] ?? 0, 3)
                    ],
                    'trends' => [
                        'messages' => [
                            'current' => (int)$totalMessages,
                            'previous' => (int)$previousStats['prev_total_messages'],
                            'change' => $messagesTrend['change'],
                            'percentage' => $messagesTrend['percentage'],
                            'direction' => $messagesTrend['direction']
                        ],
                        'success' => [
                            'current' => (int)$basicStats['successful_messages'],
                            'previous' => (int)$previousStats['prev_successful_messages'],
                            'change' => $successTrend['change'],
                            'percentage' => $successTrend['percentage'],
                            'direction' => $successTrend['direction']
                        ]
                    ]
                ],
                'metadata' => [
                    'cache_status' => 'fresh',
                    'query_time' => $this->getExecutionTime(),
                    'data_freshness' => 'real-time'
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get overview stats: ' . $e->getMessage());
        }
    }
    
    /**
     * إحصائيات الرسائل المفصلة
     */
    private function getMessageStats($period) {
        try {
            $dateCondition = $this->getDateCondition($period);
            
            // التوزيع حسب النوع والحالة
            $typeStatus = $this->db->select("
                SELECT 
                    message_type,
                    status,
                    COUNT(*) as count,
                    AVG(processing_time) as avg_time,
                    MAX(created_at) as last_sent
                FROM sent_messages 
                WHERE $dateCondition
                GROUP BY message_type, status
                ORDER BY message_type, status
            ");
            
            // التوزيع الساعي (آخر 24 ساعة إذا كان اليوم)
            $hourlyStats = [];
            if ($period === 'today') {
                $hourlyStats = $this->db->select("
                    SELECT 
                        HOUR(created_at) as hour,
                        COUNT(*) as total,
                        COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful,
                        COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed,
                        AVG(processing_time) as avg_processing_time
                    FROM sent_messages 
                    WHERE DATE(created_at) = CURDATE()
                    GROUP BY HOUR(created_at)
                    ORDER BY hour
                ");
            }
            
            // أكثر الأرقام المرسل إليها
            $topRecipients = $this->db->select("
                SELECT 
                    sm.phone,
                    c.name as contact_name,
                    c.group_name,
                    COUNT(sm.id) as message_count,
                    COUNT(CASE WHEN sm.status IN ('sent', 'delivered') THEN 1 END) as successful_count,
                    MAX(sm.created_at) as last_message,
                    AVG(sm.processing_time) as avg_processing_time
                FROM sent_messages sm
                LEFT JOIN contacts c ON sm.contact_id = c.id
                WHERE $dateCondition
                GROUP BY sm.phone
                ORDER BY message_count DESC
                LIMIT 10
            ");
            
            // أحدث الرسائل الفاشلة
            $recentFailures = $this->db->select("
                SELECT 
                    sm.phone,
                    c.name as contact_name,
                    sm.message,
                    sm.error_message,
                    sm.created_at,
                    sm.retry_count
                FROM sent_messages sm
                LEFT JOIN contacts c ON sm.contact_id = c.id
                WHERE sm.status = 'failed' AND $dateCondition
                ORDER BY sm.created_at DESC
                LIMIT 10
            ");
            
            // إحصائيات الأداء بالتفصيل
            $performanceBreakdown = $this->db->selectOne("
                SELECT 
                    COUNT(CASE WHEN processing_time <= 1 THEN 1 END) as very_fast,
                    COUNT(CASE WHEN processing_time > 1 AND processing_time <= 3 THEN 1 END) as fast,
                    COUNT(CASE WHEN processing_time > 3 AND processing_time <= 5 THEN 1 END) as normal,
                    COUNT(CASE WHEN processing_time > 5 AND processing_time <= 10 THEN 1 END) as slow,
                    COUNT(CASE WHEN processing_time > 10 THEN 1 END) as very_slow,
                    PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY processing_time) as median_time,
                    PERCENTILE_CONT(0.95) WITHIN GROUP (ORDER BY processing_time) as p95_time
                FROM sent_messages 
                WHERE processing_time IS NOT NULL AND $dateCondition
            ");
            
            return [
                'success' => true,
                'data' => [
                    'period' => $period,
                    'breakdown_by_type_status' => $typeStatus,
                    'hourly_distribution' => $hourlyStats,
                    'top_recipients' => $topRecipients,
                    'recent_failures' => $recentFailures,
                    'performance_breakdown' => $performanceBreakdown,
                    'summary' => [
                        'total_analyzed' => array_sum(array_column($typeStatus, 'count')),
                        'unique_recipients' => count($topRecipients),
                        'failure_rate' => $this->calculateFailureRate($typeStatus)
                    ]
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get message stats: ' . $e->getMessage());
        }
    }
    
    /**
     * إحصائيات جهات الاتصال
     */
    private function getContactStats() {
        try {
            // إحصائيات بالمجموعات
            $groupStats = $this->db->select("
                SELECT 
                    cg.group_name,
                    cg.description,
                    cg.color,
                    COUNT(c.id) as contact_count,
                    COUNT(CASE WHEN c.is_active = 1 THEN 1 END) as active_count,
                    COUNT(CASE WHEN c.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as new_this_week,
                    COUNT(CASE WHEN c.last_interaction >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as active_recently,
                    AVG(c.interaction_count) as avg_interactions,
                    MAX(c.last_interaction) as last_group_interaction
                FROM contact_groups cg
                LEFT JOIN contacts c ON cg.group_name = c.group_name
                GROUP BY cg.group_name
                ORDER BY contact_count DESC
            ");
            
            // النمو التاريخي
            $growthHistory = $this->db->select("
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as new_contacts
                FROM contacts
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY DATE(created_at)
                ORDER BY date DESC
                LIMIT 30
            ");
            
            // جهات الاتصال الأكثر تفاعلاً
            $mostActive = $this->db->select("
                SELECT 
                    c.name,
                    c.phone,
                    c.group_name,
                    c.interaction_count,
                    c.last_interaction,
                    COUNT(sm.id) as total_messages_sent,
                    COUNT(im.id) as total_messages_received,
                    MAX(GREATEST(
                        COALESCE(sm.created_at, '1970-01-01'),
                        COALESCE(im.timestamp, '1970-01-01')
                    )) as last_activity
                FROM contacts c
                LEFT JOIN sent_messages sm ON c.id = sm.contact_id
                LEFT JOIN incoming_messages im ON c.id = im.contact_id
                WHERE c.is_active = 1
                GROUP BY c.id
                HAVING total_messages_sent > 0 OR total_messages_received > 0
                ORDER BY c.interaction_count DESC, last_activity DESC
                LIMIT 15
            ");
            
            // التوزيع الجغرافي (بناءً على أكواد الدول)
            $geographicDistribution = $this->db->select("
                SELECT 
                    CASE 
                        WHEN phone LIKE '201%' OR phone LIKE '2010%' OR phone LIKE '2011%' OR phone LIKE '2012%' THEN 'مصر'
                        WHEN phone LIKE '966%' THEN 'السعودية'
                        WHEN phone LIKE '971%' THEN 'الإمارات'
                        WHEN phone LIKE '974%' THEN 'قطر'
                        WHEN phone LIKE '965%' THEN 'الكويت'
                        WHEN phone LIKE '973%' THEN 'البحرين'
                        WHEN phone LIKE '968%' THEN 'عُمان'
                        WHEN phone LIKE '962%' THEN 'الأردن'
                        WHEN phone LIKE '961%' THEN 'لبنان'
                        WHEN phone LIKE '963%' THEN 'سوريا'
                        WHEN phone LIKE '964%' THEN 'العراق'
                        WHEN phone LIKE '967%' THEN 'اليمن'
                        WHEN phone LIKE '212%' THEN 'المغرب'
                        WHEN phone LIKE '213%' THEN 'الجزائر'
                        WHEN phone LIKE '216%' THEN 'تونس'
                        WHEN phone LIKE '218%' THEN 'ليبيا'
                        WHEN phone LIKE '249%' THEN 'السودان'
                        ELSE 'أخرى'
                    END as country,
                    COUNT(*) as contact_count,
                    COUNT(CASE WHEN is_active = 1 THEN 1 END) as active_count
                FROM contacts
                GROUP BY country
                ORDER BY contact_count DESC
            ");
            
            // جهات الاتصال غير النشطة
            $inactiveContacts = $this->db->selectOne("
                SELECT 
                    COUNT(CASE WHEN last_interaction IS NULL THEN 1 END) as never_contacted,
                    COUNT(CASE WHEN last_interaction < DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as inactive_30_days,
                    COUNT(CASE WHEN last_interaction < DATE_SUB(NOW(), INTERVAL 90 DAY) THEN 1 END) as inactive_90_days,
                    COUNT(CASE WHEN last_interaction < DATE_SUB(NOW(), INTERVAL 180 DAY) THEN 1 END) as inactive_180_days
                FROM contacts
                WHERE is_active = 1
            ");
            
            return [
                'success' => true,
                'data' => [
                    'groups' => $groupStats,
                    'growth_history' => $growthHistory,
                    'most_active' => $mostActive,
                    'geographic_distribution' => $geographicDistribution,
                    'inactive_analysis' => $inactiveContacts,
                    'summary' => [
                        'total_groups' => count($groupStats),
                        'total_contacts' => array_sum(array_column($groupStats, 'contact_count')),
                        'active_contacts' => array_sum(array_column($groupStats, 'active_count')),
                        'new_this_week' => array_sum(array_column($groupStats, 'new_this_week')),
                        'recently_active' => array_sum(array_column($groupStats, 'active_recently'))
                    ]
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get contact stats: ' . $e->getMessage());
        }
    }
    
    /**
     * إحصائيات الحملات
     */
    private function getCampaignStats($period) {
        try {
            $dateCondition = $this->getDateCondition($period);
            
            // إحصائيات الحملات العامة
            $campaignOverview = $this->db->select("
                SELECT 
                    c.*,
                    CASE 
                        WHEN c.total_contacts > 0 THEN ROUND((c.sent_count / c.total_contacts) * 100, 2)
                        ELSE 0 
                    END as completion_rate,
                    CASE 
                        WHEN c.sent_count > 0 THEN ROUND((c.delivered_count / c.sent_count) * 100, 2)
                        ELSE 0 
                    END as delivery_rate,
                    CASE 
                        WHEN c.delivered_count > 0 THEN ROUND((c.read_count / c.delivered_count) * 100, 2)
                        ELSE 0 
                    END as read_rate,
                    TIMESTAMPDIFF(MINUTE, c.started_at, c.completed_at) as duration_minutes
                FROM campaigns c
                WHERE c.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                ORDER BY c.created_at DESC
            ");
            
            // أداء الحملات بالتفصيل
            $campaignPerformance = $this->db->select("
                SELECT 
                    c.id as campaign_id,
                    c.name,
                    c.status,
                    COUNT(sm.id) as total_messages,
                    COUNT(CASE WHEN sm.status = 'sent' THEN 1 END) as sent_messages,
                    COUNT(CASE WHEN sm.status = 'failed' THEN 1 END) as failed_messages,
                    AVG(sm.processing_time) as avg_processing_time,
                    MIN(sm.created_at) as first_message,
                    MAX(sm.created_at) as last_message
                FROM campaigns c
                LEFT JOIN sent_messages sm ON c.id = sm.campaign_id
                WHERE c.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY c.id
                ORDER BY total_messages DESC
            ");
            
            return [
                'success' => true,
                'data' => [
                    'period' => $period,
                    'campaign_overview' => $campaignOverview,
                    'campaign_performance' => $campaignPerformance,
                    'summary' => [
                        'total_campaigns' => count($campaignOverview),
                        'avg_completion_rate' => count($campaignOverview) > 0 ? 
                            round(array_sum(array_column($campaignOverview, 'completion_rate')) / count($campaignOverview), 2) : 0
                    ]
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get campaign stats: ' . $e->getMessage());
        }
    }
    
    /**
     * إحصائيات الأداء
     */
    private function getPerformanceStats($period) {
        try {
            $dateCondition = $this->getDateCondition($period);
            
            // الأداء اليومي
            $dailyPerformance = $this->db->select("
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as total,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful,
                    ROUND(AVG(CASE WHEN status IN ('sent', 'delivered') THEN 1 ELSE 0 END) * 100, 1) as success_rate,
                    AVG(processing_time) as avg_processing_time
                FROM sent_messages 
                WHERE $dateCondition
                GROUP BY DATE(created_at)
                ORDER BY date DESC
                LIMIT 30
            ");
            
            // أوقات الذروة
            $peakHours = $this->db->select("
                SELECT 
                    HOUR(created_at) as hour,
                    COUNT(*) as message_count,
                    ROUND(AVG(CASE WHEN status IN ('sent', 'delivered') THEN 1 ELSE 0 END) * 100, 1) as success_rate,
                    AVG(processing_time) as avg_processing_time
                FROM sent_messages 
                WHERE $dateCondition
                GROUP BY HOUR(created_at)
                ORDER BY message_count DESC
                LIMIT 10
            ");
            
            // إحصائيات سرعة المعالجة
            $processingStats = $this->db->selectOne("
                SELECT 
                    MIN(processing_time) as fastest,
                    MAX(processing_time) as slowest,
                    AVG(processing_time) as average,
                    COUNT(CASE WHEN processing_time <= 2 THEN 1 END) as fast_count,
                    COUNT(CASE WHEN processing_time > 2 AND processing_time <= 5 THEN 1 END) as normal_count,
                    COUNT(CASE WHEN processing_time > 5 THEN 1 END) as slow_count
                FROM sent_messages 
                WHERE processing_time IS NOT NULL AND $dateCondition
            ");
            
            return [
                'success' => true,
                'data' => [
                    'period' => $period,
                    'daily_performance' => $dailyPerformance,
                    'peak_hours' => $peakHours,
                    'processing_stats' => $processingStats,
                    'analysis' => [
                        'best_performing_day' => $this->getBestDay($dailyPerformance),
                        'most_active_hour' => $this->getMostActiveHour($peakHours),
                        'average_success_rate' => $this->calculateAverageSuccessRate($dailyPerformance)
                    ]
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get performance stats: ' . $e->getMessage());
        }
    }
    
    /**
     * إحصائيات فورية
     */
    private function getRealtimeStats() {
        try {
            // الإحصائيات في آخر ساعة
            $lastHourStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_messages,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful_messages,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_messages,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_messages,
                    AVG(processing_time) as avg_processing_time
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
            ");
            
            // النشاط في آخر 10 دقائق
            $last10MinStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as messages_10min,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful_10min
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
            ");
            
            // حالة النظام الحالية
            $systemStatus = $this->db->selectOne("
                SELECT 
                    (SELECT is_connected FROM whatsapp_sessions WHERE id = 1) as whatsapp_connected,
                    (SELECT COUNT(*) FROM scheduled_messages WHERE status = 'pending' AND scheduled_at <= NOW()) as pending_scheduled,
                    (SELECT COUNT(*) FROM campaigns WHERE status = 'running') as active_campaigns
            ");
            
            // آخر الرسائل
            $recentMessages = $this->db->select("
                SELECT 
                    phone,
                    LEFT(message, 50) as message_preview,
                    status,
                    processing_time,
                    created_at
                FROM sent_messages 
                ORDER BY created_at DESC 
                LIMIT 10
            ");
            
            return [
                'success' => true,
                'data' => [
                    'last_hour' => $lastHourStats,
                    'last_10_minutes' => $last10MinStats,
                    'system_status' => $systemStatus,
                    'recent_messages' => $recentMessages,
                    'current_time' => date('Y-m-d H:i:s'),
                    'refresh_recommended' => 30
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get realtime stats: ' . $e->getMessage());
        }
    }
    
    /**
     * إحصائيات مفصلة شاملة
     */
    private function getDetailedStats($period) {
        try {
            // دمج جميع الإحصائيات
            $overview = $this->getOverviewStats($period);
            $messages = $this->getMessageStats($period);
            $contacts = $this->getContactStats();
            $campaigns = $this->getCampaignStats($period);
            $performance = $this->getPerformanceStats($period);
            $realtime = $this->getRealtimeStats();
            
            return [
                'success' => true,
                'data' => [
                    'overview' => $overview['data'] ?? [],
                    'messages' => $messages['data'] ?? [],
                    'contacts' => $contacts['data'] ?? [],
                    'campaigns' => $campaigns['data'] ?? [],
                    'performance' => $performance['data'] ?? [],
                    'realtime' => $realtime['data'] ?? [],
                    'generated_for_period' => $period,
                    'report_generated_at' => date('Y-m-d H:i:s')
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get detailed stats: ' . $e->getMessage());
        }
    }
    
    /**
     * إحصائيات قابلة للتصدير
     */
    private function getExportableStats($period) {
        try {
            $dateCondition = $this->getDateCondition($period);
            
            // بيانات الرسائل للتصدير
            $exportData = $this->db->select("
                SELECT 
                    sm.id,
                    sm.phone,
                    c.name as contact_name,
                    c.group_name,
                    LEFT(sm.message, 100) as message_preview,
                    sm.message_type,
                    sm.status,
                    sm.processing_time,
                    sm.created_at,
                    sm.sent_at,
                    sm.delivered_at,
                    sm.read_at,
                    CASE WHEN sm.campaign_id IS NOT NULL THEN 'Campaign' ELSE 'Individual' END as source_type
                FROM sent_messages sm
                LEFT JOIN contacts c ON sm.contact_id = c.id
                WHERE $dateCondition
                ORDER BY sm.created_at DESC
                LIMIT 1000
            ");
            
            // ملخص للتصدير
            $exportSummary = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_records,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_count,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_count,
                    MIN(created_at) as earliest_date,
                    MAX(created_at) as latest_date
                FROM sent_messages
                WHERE $dateCondition
            ");
            
            return [
                'success' => true,
                'data' => [
                    'export_data' => $exportData,
                    'export_summary' => $exportSummary,
                    'export_info' => [
                        'period' => $period,
                        'generated_at' => date('Y-m-d H:i:s'),
                        'total_records' => count($exportData),
                        'format' => 'json',
                        'max_records' => 1000
                    ]
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get exportable stats: ' . $e->getMessage());
        }
    }
    private function getDashboardStats() {
        try {
            // الإحصائيات السريعة لليوم
            $todayStats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as messages_today,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as sent_today,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_today,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_today,
                    COUNT(DISTINCT contact_id) as contacts_messaged_today
                FROM sent_messages 
                WHERE DATE(created_at) = CURDATE()
            ");
            
            // الحالة العامة للنظام
            $systemStatus = $this->db->selectOne("
                SELECT 
                    (SELECT is_connected FROM whatsapp_sessions WHERE id = 1) as whatsapp_connected,
                    (SELECT COUNT(*) FROM contacts WHERE is_active = 1) as total_active_contacts,
                    (SELECT COUNT(*) FROM campaigns WHERE status = 'running') as active_campaigns,
                    (SELECT COUNT(*) FROM scheduled_messages WHERE status = 'pending' AND scheduled_at <= NOW()) as pending_scheduled
                FROM dual
            ");
            
            // آخر الأنشطة
            $recentActivity = $this->db->select("
                SELECT 
                    'message' as type,
                    CONCAT('رسالة إلى ', phone) as description,
                    status,
                    created_at as timestamp
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 2 HOUR)
                
                UNION ALL
                
                SELECT 
                    'contact' as type,
                    CONCAT('جهة اتصال جديدة: ', name) as description,
                    'added' as status,
                    created_at as timestamp
                FROM contacts 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                
                ORDER BY timestamp DESC 
                LIMIT 10
            ");
            
            // الأداء في آخر ساعة
            $hourlyPerformance = $this->db->select("
                SELECT 
                    HOUR(created_at) as hour,
                    COUNT(*) as total,
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful,
                    AVG(processing_time) as avg_time
                FROM sent_messages 
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR)
                GROUP BY HOUR(created_at)
                ORDER BY hour DESC
            ");
            
            // حساب معدل النجاح
            $successRate = $todayStats['messages_today'] > 0 ? 
                round(($todayStats['sent_today'] / $todayStats['messages_today']) * 100, 1) : 0;
            
            return [
                'success' => true,
                'data' => [
                    'today' => [
                        'total_messages' => (int)$todayStats['messages_today'],
                        'sent_messages' => (int)$todayStats['sent_today'],
                        'failed_messages' => (int)$todayStats['failed_today'],
                        'pending_messages' => (int)$todayStats['pending_today'],
                        'contacts_messaged' => (int)$todayStats['contacts_messaged_today'],
                        'success_rate' => $successRate
                    ],
                    'system_status' => [
                        'whatsapp_connected' => (bool)$systemStatus['whatsapp_connected'],
                        'total_contacts' => (int)$systemStatus['total_active_contacts'],
                        'active_campaigns' => (int)$systemStatus['active_campaigns'],
                        'pending_scheduled' => (int)$systemStatus['pending_scheduled']
                    ],
                    'recent_activity' => $recentActivity,
                    'hourly_performance' => $hourlyPerformance,
                    'quick_actions' => [
                        'send_message' => '/send-message',
                        'add_contact' => '/contacts/add',
                        'create_campaign' => '/campaigns/create',
                        'view_reports' => '/reports'
                    ]
                ],
                'generated_at' => date('Y-m-d H:i:s'),
                'refresh_interval' => 30
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get dashboard stats: ' . $e->getMessage());
        }
    }
    
    // ===== دوال مساعدة =====
    
    /**
     * الحصول على شرط التاريخ
     */
    private function getDateCondition($period) {
        switch($period) {
            case 'today':
                return "DATE(created_at) = CURDATE()";
            case 'yesterday':
                return "DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
            case 'week':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case 'month':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
            case 'quarter':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 3 MONTH)";
            case 'year':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
            case 'all':
                return "1=1";
            default:
                return "DATE(created_at) = CURDATE()";
        }
    }
    
    /**
     * الحصول على شرط الفترة السابقة للمقارنة
     */
    private function getPreviousPeriodCondition($period) {
        switch($period) {
            case 'today':
                return "DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
            case 'week':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case 'month':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 2 MONTH) AND created_at < DATE_SUB(NOW(), INTERVAL 1 MONTH)";
            default:
                return "DATE(created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
        }
    }
    
    /**
     * وصف الفترة
     */
    private function getPeriodDescription($period) {
        switch($period) {
            case 'today':
                return 'اليوم';
            case 'yesterday':
                return 'أمس';
            case 'week':
                return 'آخر 7 أيام';
            case 'month':
                return 'آخر شهر';
            case 'quarter':
                return 'آخر 3 أشهر';
            case 'year':
                return 'آخر سنة';
            case 'all':
                return 'جميع البيانات';
            default:
                return 'فترة مخصصة';
        }
    }
    
    /**
     * الحصول على نطاق التاريخ
     */
    private function getDateRange($period) {
        $today = date('Y-m-d');
        
        switch($period) {
            case 'today':
                return ['from' => $today, 'to' => $today];
            case 'yesterday':
                return [
                    'from' => date('Y-m-d', strtotime('-1 day')), 
                    'to' => date('Y-m-d', strtotime('-1 day'))
                ];
            case 'week':
                return ['from' => date('Y-m-d', strtotime('-7 days')), 'to' => $today];
            case 'month':
                return ['from' => date('Y-m-d', strtotime('-1 month')), 'to' => $today];
            case 'quarter':
                return ['from' => date('Y-m-d', strtotime('-3 months')), 'to' => $today];
            case 'year':
                return ['from' => date('Y-m-d', strtotime('-1 year')), 'to' => $today];
            default:
                return ['from' => null, 'to' => null];
        }
    }
    
    /**
     * الحصول على أفضل يوم
     */
    private function getBestDay($dailyPerformance) {
        if (empty($dailyPerformance)) return 'لا توجد بيانات';
        
        $bestDay = null;
        $bestRate = 0;
        
        foreach ($dailyPerformance as $day) {
            if ($day['success_rate'] > $bestRate) {
                $bestRate = $day['success_rate'];
                $bestDay = $day;
            }
        }
        
        return $bestDay ? $bestDay['date'] . ' (' . $bestDay['success_rate'] . '%)' : 'غير محدد';
    }
    
    /**
     * الحصول على أكثر الساعات نشاطاً
     */
    private function getMostActiveHour($peakHours) {
        if (empty($peakHours)) return 'لا توجد بيانات';
        
        $mostActive = $peakHours[0];
        return $mostActive['hour'] . ':00 (' . $mostActive['message_count'] . ' رسالة)';
    }
    
    /**
     * حساب متوسط معدل النجاح
     */
    private function calculateAverageSuccessRate($dailyPerformance) {
        if (empty($dailyPerformance)) return 0;
        
        $totalRate = array_sum(array_column($dailyPerformance, 'success_rate'));
        return round($totalRate / count($dailyPerformance), 1);
    }
    private function calculateTrend($current, $previous) {
        $change = $current - $previous;
        $percentage = $previous > 0 ? round(($change / $previous) * 100, 2) : 0;
        
        return [
            'change' => $change,
            'percentage' => $percentage,
            'direction' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'stable')
        ];
    }
    
    /**
     * حساب معدل الفشل
     */
    private function calculateFailureRate($typeStatus) {
        $total = array_sum(array_column($typeStatus, 'count'));
        $failed = 0;
        
        foreach ($typeStatus as $item) {
            if ($item['status'] === 'failed') {
                $failed += $item['count'];
            }
        }
        
        return $total > 0 ? round(($failed / $total) * 100, 2) : 0;
    }
    
    /**
     * الحصول على معامل الطلب
     */
    private function getQueryParam($key, $default = null) {
        return isset($_GET[$key]) ? sanitizeInput($_GET[$key]) : $default;
    }
    
    /**
     * Cache operations
     */
    private function getCachedStats($type, $period) {
        $cacheKey = "stats_{$type}_{$period}";
        $cacheFile = CACHE_DIR . $cacheKey . '.json';
        
        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $this->cacheTime) {
            return json_decode(file_get_contents($cacheFile), true);
        }
        
        return null;
    }
    
    private function setCachedStats($type, $period, $data) {
        $cacheKey = "stats_{$type}_{$period}";
        $cacheFile = CACHE_DIR . $cacheKey . '.json';
        
        file_put_contents($cacheFile, json_encode($data));
    }
    
    /**
     * تسجيل الطلب
     */
    private function logRequest() {
        $ip = getRealIP();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        logMessage("Stats API request from $ip - UA: $userAgent", 'INFO', 'api');
    }
    
    /**
     * تسجيل الأخطاء
     */
    private function logError($message) {
        logError($message, 'api_error');
    }
    
    /**
     * حساب وقت التنفيذ
     */
    private function getExecutionTime() {
        return round((microtime(true) - $this->startTime) * 1000, 2);
    }
    
    /**
     * إرسال الاستجابة
     */
    private function sendResponse($data, $httpCode = 200) {
        http_response_code($httpCode);
        
        if (!isset($data['metadata'])) {
            $data['metadata'] = [];
        }
        
        $data['metadata'] = array_merge($data['metadata'], [
            'execution_time' => $this->getExecutionTime() . 'ms',
            'timestamp' => date('Y-m-d H:i:s'),
            'api_version' => '1.0',
            'server_time' => date('c')
        ]);
        
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
    
    /**
     * إحصائيات أساسية سريعة
     */
    private function getBasicStats() {
        try {
            $stats = $this->db->selectOne("
                SELECT 
                    (SELECT COUNT(*) FROM sent_messages WHERE DATE(created_at) = CURDATE() AND status IN ('sent', 'delivered')) as sent_today,
                    (SELECT COUNT(*) FROM sent_messages WHERE DATE(created_at) = CURDATE() AND status = 'failed') as failed_today,
                    (SELECT COUNT(*) FROM contacts WHERE is_active = 1) as total_contacts,
                    (SELECT COUNT(*) FROM campaigns WHERE status = 'running') as active_campaigns,
                    (SELECT COUNT(*) FROM sent_messages WHERE status IN ('sent', 'delivered')) as total_sent,
                    (SELECT is_connected FROM whatsapp_sessions WHERE id = 1) as whatsapp_connected
            ");
            
            $successRate = ($stats['sent_today'] + $stats['failed_today']) > 0 ? 
                round(($stats['sent_today'] / ($stats['sent_today'] + $stats['failed_today'])) * 100, 1) : 0;
            
            return [
                'success' => true,
                'data' => [
                    'sent_today' => (int)$stats['sent_today'],
                    'failed_today' => (int)$stats['failed_today'],
                    'total_contacts' => (int)$stats['total_contacts'],
                    'active_campaigns' => (int)$stats['active_campaigns'],
                    'total_sent' => (int)$stats['total_sent'],
                    'success_rate' => $successRate,
                    'whatsapp_connected' => (bool)$stats['whatsapp_connected']
                ]
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to get basic stats: ' . $e->getMessage());
        }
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
    
    // تشغيل API
    $api = new AdvancedStatsAPI($pdo);
    $api->handleRequest();
    
} catch (Throwable $e) {
    logError('Critical stats API error: ' . $e->getMessage(), 'critical');
    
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