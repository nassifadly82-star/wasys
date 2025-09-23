<?php
/**
 * =====================================================
 * WaSys - Analytics Service
 * =====================================================
 * خدمة التحليلات والإحصائيات المتقدمة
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
 * فئة خدمة التحليلات
 */
class AnalyticsService {
    private $db;
    private $cacheEnabled;
    private $cacheTTL;
    private $metricsCollectors;
    
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->cacheEnabled = CACHE_ENABLED;
        $this->cacheTTL = CACHE_DEFAULT_TTL;
        $this->metricsCollectors = $this->initializeMetricsCollectors();
    }
    
    /**
     * تهيئة جامعي المقاييس
     */
    private function initializeMetricsCollectors() {
        return [
            'messages' => new MessageMetrics($this->db),
            'campaigns' => new CampaignMetrics($this->db),
            'contacts' => new ContactMetrics($this->db),
            'performance' => new PerformanceMetrics($this->db),
            'security' => new SecurityMetrics($this->db),
            'system' => new SystemMetrics($this->db)
        ];
    }
    
    /**
     * الحصول على لوحة المعلومات الرئيسية
     */
    public function getDashboard($timeframe = '24h') {
        $cacheKey = "dashboard_$timeframe";
        
        if ($this->cacheEnabled) {
            $cached = $this->getFromCache($cacheKey);
            if ($cached) return $cached;
        }
        
        try {
            $dashboard = [
                'overview' => $this->getOverviewMetrics($timeframe),
                'messages' => $this->metricsCollectors['messages']->getMetrics($timeframe),
                'campaigns' => $this->metricsCollectors['campaigns']->getMetrics($timeframe),
                'contacts' => $this->metricsCollectors['contacts']->getMetrics($timeframe),
                'performance' => $this->metricsCollectors['performance']->getMetrics($timeframe),
                'trends' => $this->getTrendAnalysis($timeframe),
                'alerts' => $this->getActiveAlerts(),
                'generated_at' => date('Y-m-d H:i:s'),
                'timeframe' => $timeframe
            ];
            
            if ($this->cacheEnabled) {
                $this->saveToCache($cacheKey, $dashboard, $this->cacheTTL);
            }
            
            return $dashboard;
            
        } catch (Exception $e) {
            logError('Dashboard generation failed: ' . $e->getMessage());
            return $this->getEmptyDashboard();
        }
    }
    
    /**
     * الحصول على المقاييس العامة
     */
    private function getOverviewMetrics($timeframe) {
        if (!$this->db) return $this->getEmptyOverview();
        
        try {
            $dateCondition = $this->getDateCondition($timeframe);
            
            $metrics = $this->db->selectOne("
                SELECT 
                    COUNT(CASE WHEN sm.status IN ('sent', 'delivered') THEN 1 END) as messages_sent,
                    COUNT(CASE WHEN sm.status = 'failed' THEN 1 END) as messages_failed,
                    COUNT(CASE WHEN sm.status = 'pending' THEN 1 END) as messages_pending,
                    COUNT(DISTINCT sm.contact_id) as unique_contacts_messaged,
                    COUNT(DISTINCT sm.phone) as unique_phones_messaged,
                    ROUND(AVG(CASE 
                        WHEN sm.status IN ('sent', 'delivered') THEN 1 
                        ELSE 0 
                    END) * 100, 2) as success_rate,
                    COUNT(CASE WHEN c.status = 'running' THEN 1 END) as active_campaigns,
                    COUNT(CASE WHEN c.status = 'completed' THEN 1 END) as completed_campaigns,
                    ROUND(AVG(sm.processing_time), 3) as avg_processing_time,
                    COUNT(CASE WHEN im.id IS NOT NULL THEN 1 END) as replies_received
                FROM sent_messages sm
                LEFT JOIN campaigns c ON sm.campaign_id = c.id
                LEFT JOIN incoming_messages im ON im.from_phone = sm.phone AND DATE(im.timestamp) = DATE(sm.sent_at)
                WHERE $dateCondition
            ");
            
            // حساب معدل الاستجابة
            $totalSent = $metrics['messages_sent'] ?? 0;
            $repliesReceived = $metrics['replies_received'] ?? 0;
            $responseRate = $totalSent > 0 ? round(($repliesReceived / $totalSent) * 100, 2) : 0;
            
            return array_merge($metrics ?: [], [
                'response_rate' => $responseRate,
                'total_messages' => ($metrics['messages_sent'] ?? 0) + ($metrics['messages_failed'] ?? 0) + ($metrics['messages_pending'] ?? 0),
                'delivery_rate' => $this->calculateDeliveryRate($timeframe)
            ]);
            
        } catch (Exception $e) {
            logError('Overview metrics calculation failed: ' . $e->getMessage());
            return $this->getEmptyOverview();
        }
    }
    
    /**
     * تحليل الاتجاهات
     */
    public function getTrendAnalysis($timeframe = '7d', $metric = 'messages') {
        $cacheKey = "trends_{$metric}_$timeframe";
        
        if ($this->cacheEnabled) {
            $cached = $this->getFromCache($cacheKey);
            if ($cached) return $cached;
        }
        
        try {
            $trends = [];
            
            switch ($metric) {
                case 'messages':
                    $trends = $this->getMessageTrends($timeframe);
                    break;
                case 'campaigns':
                    $trends = $this->getCampaignTrends($timeframe);
                    break;
                case 'contacts':
                    $trends = $this->getContactTrends($timeframe);
                    break;
                case 'performance':
                    $trends = $this->getPerformanceTrends($timeframe);
                    break;
                default:
                    $trends = $this->getMessageTrends($timeframe);
            }
            
            // حساب التغيير النسبي
            $trends['percentage_change'] = $this->calculatePercentageChange($trends['data'] ?? []);
            $trends['trend_direction'] = $this->determineTrendDirection($trends['data'] ?? []);
            
            if ($this->cacheEnabled) {
                $this->saveToCache($cacheKey, $trends, $this->cacheTTL);
            }
            
            return $trends;
            
        } catch (Exception $e) {
            logError('Trend analysis failed: ' . $e->getMessage());
            return ['data' => [], 'percentage_change' => 0, 'trend_direction' => 'stable'];
        }
    }
    
    /**
     * اتجاهات الرسائل
     */
    private function getMessageTrends($timeframe) {
        if (!$this->db) return ['data' => []];
        
        $groupBy = $this->getGroupByClause($timeframe);
        $dateCondition = $this->getDateCondition($timeframe);
        
        $data = $this->db->select("
            SELECT 
                $groupBy as period,
                COUNT(*) as total_messages,
                COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful_messages,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_messages,
                ROUND(AVG(CASE WHEN status IN ('sent', 'delivered') THEN 1 ELSE 0 END) * 100, 2) as success_rate,
                COUNT(DISTINCT contact_id) as unique_contacts
            FROM sent_messages 
            WHERE $dateCondition
            GROUP BY $groupBy
            ORDER BY period ASC
        ");
        
        return [
            'data' => $data,
            'metric' => 'messages',
            'timeframe' => $timeframe,
            'summary' => [
                'total_periods' => count($data),
                'avg_messages_per_period' => count($data) > 0 ? round(array_sum(array_column($data, 'total_messages')) / count($data), 2) : 0,
                'best_period' => $this->findBestPeriod($data, 'total_messages'),
                'worst_period' => $this->findWorstPeriod($data, 'total_messages')
            ]
        ];
    }
    
    /**
     * اتجاهات الحملات
     */
    private function getCampaignTrends($timeframe) {
        if (!$this->db) return ['data' => []];
        
        $groupBy = $this->getGroupByClause($timeframe);
        $dateCondition = $this->getDateCondition($timeframe);
        
        $data = $this->db->select("
            SELECT 
                $groupBy as period,
                COUNT(*) as total_campaigns,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_campaigns,
                COUNT(CASE WHEN status = 'running' THEN 1 END) as active_campaigns,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_campaigns,
                ROUND(AVG(CASE WHEN total_contacts > 0 THEN (sent_count / total_contacts) * 100 ELSE 0 END), 2) as avg_completion_rate
            FROM campaigns 
            WHERE $dateCondition
            GROUP BY $groupBy
            ORDER BY period ASC
        ");
        
        return [
            'data' => $data,
            'metric' => 'campaigns',
            'timeframe' => $timeframe
        ];
    }
    
    /**
     * اتجاهات جهات الاتصال
     */
    private function getContactTrends($timeframe) {
        if (!$this->db) return ['data' => []];
        
        $groupBy = $this->getGroupByClause($timeframe);
        $dateCondition = $this->getDateCondition($timeframe);
        
        $data = $this->db->select("
            SELECT 
                $groupBy as period,
                COUNT(*) as new_contacts,
                COUNT(CASE WHEN is_active = 1 THEN 1 END) as active_contacts,
                COUNT(DISTINCT group_name) as unique_groups
            FROM contacts 
            WHERE $dateCondition
            GROUP BY $groupBy
            ORDER BY period ASC
        ");
        
        return [
            'data' => $data,
            'metric' => 'contacts',
            'timeframe' => $timeframe
        ];
    }
    
    /**
     * اتجاهات الأداء
     */
    private function getPerformanceTrends($timeframe) {
        if (!$this->db) return ['data' => []];
        
        $groupBy = $this->getGroupByClause($timeframe);
        $dateCondition = $this->getDateCondition($timeframe);
        
        $data = $this->db->select("
            SELECT 
                $groupBy as period,
                ROUND(AVG(processing_time), 3) as avg_processing_time,
                MAX(processing_time) as max_processing_time,
                MIN(processing_time) as min_processing_time,
                COUNT(CASE WHEN processing_time > 5 THEN 1 END) as slow_messages
            FROM sent_messages 
            WHERE $dateCondition AND processing_time IS NOT NULL
            GROUP BY $groupBy
            ORDER BY period ASC
        ");
        
        return [
            'data' => $data,
            'metric' => 'performance',
            'timeframe' => $timeframe
        ];
    }
    
    /**
     * تحليل مفصل للحملات
     */
    public function getCampaignAnalysis($campaignId = null, $includeComparison = true) {
        try {
            if ($campaignId) {
                return $this->getSingleCampaignAnalysis($campaignId, $includeComparison);
            } else {
                return $this->getAllCampaignsAnalysis();
            }
        } catch (Exception $e) {
            logError('Campaign analysis failed: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * تحليل حملة واحدة
     */
    private function getSingleCampaignAnalysis($campaignId, $includeComparison) {
        if (!$this->db) return [];
        
        // معلومات الحملة الأساسية
        $campaign = $this->db->selectOne("
            SELECT c.*, 
                TIMESTAMPDIFF(MINUTE, c.started_at, c.completed_at) as duration_minutes,
                ROUND((c.sent_count / GREATEST(c.total_contacts, 1)) * 100, 2) as completion_rate,
                ROUND((c.delivered_count / GREATEST(c.sent_count, 1)) * 100, 2) as delivery_rate,
                ROUND((c.read_count / GREATEST(c.delivered_count, 1)) * 100, 2) as read_rate,
                ROUND((c.reply_count / GREATEST(c.read_count, 1)) * 100, 2) as response_rate
            FROM campaigns c 
            WHERE c.id = ?
        ", [$campaignId]);
        
        if (!$campaign) {
            return ['error' => 'Campaign not found'];
        }
        
        // تفاصيل الرسائل
        $messageStats = $this->db->select("
            SELECT 
                status,
                COUNT(*) as count,
                ROUND(AVG(processing_time), 3) as avg_processing_time
            FROM sent_messages 
            WHERE campaign_id = ?
            GROUP BY status
        ", [$campaignId]);
        
        // التوزيع الزمني
        $timeDistribution = $this->db->select("
            SELECT 
                HOUR(sent_at) as hour,
                COUNT(*) as message_count,
                ROUND(AVG(processing_time), 3) as avg_processing_time
            FROM sent_messages 
            WHERE campaign_id = ? AND sent_at IS NOT NULL
            GROUP BY HOUR(sent_at)
            ORDER BY hour
        ", [$campaignId]);
        
        // توزيع المجموعات
        $groupDistribution = $this->db->select("
            SELECT 
                c.group_name,
                COUNT(sm.id) as message_count,
                COUNT(CASE WHEN sm.status = 'sent' THEN 1 END) as sent_count,
                COUNT(CASE WHEN sm.status = 'failed' THEN 1 END) as failed_count
            FROM sent_messages sm
            JOIN contacts c ON sm.contact_id = c.id
            WHERE sm.campaign_id = ?
            GROUP BY c.group_name
        ", [$campaignId]);
        
        $analysis = [
            'campaign' => $campaign,
            'message_stats' => $messageStats,
            'time_distribution' => $timeDistribution,
            'group_distribution' => $groupDistribution,
            'performance_metrics' => $this->calculateCampaignPerformanceMetrics($campaignId),
            'recommendations' => $this->generateCampaignRecommendations($campaign)
        ];
        
        // إضافة مقارنة مع الحملات الأخرى
        if ($includeComparison) {
            $analysis['comparison'] = $this->getCampaignComparison($campaignId);
        }
        
        return $analysis;
    }
    
    /**
     * تحليل جميع الحملات
     */
    private function getAllCampaignsAnalysis() {
        if (!$this->db) return [];
        
        $campaigns = $this->db->select("
            SELECT 
                c.*,
                ROUND((c.sent_count / GREATEST(c.total_contacts, 1)) * 100, 2) as completion_rate,
                ROUND((c.delivered_count / GREATEST(c.sent_count, 1)) * 100, 2) as delivery_rate,
                ROUND((c.read_count / GREATEST(c.delivered_count, 1)) * 100, 2) as read_rate,
                ROUND((c.reply_count / GREATEST(c.read_count, 1)) * 100, 2) as response_rate,
                TIMESTAMPDIFF(MINUTE, c.started_at, c.completed_at) as duration_minutes
            FROM campaigns c 
            ORDER BY c.created_at DESC
        ");
        
        // إحصائيات عامة
        $overallStats = $this->db->selectOne("
            SELECT 
                COUNT(*) as total_campaigns,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_campaigns,
                COUNT(CASE WHEN status = 'running' THEN 1 END) as active_campaigns,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_campaigns,
                AVG(CASE WHEN total_contacts > 0 THEN (sent_count / total_contacts) * 100 ELSE 0 END) as avg_completion_rate,
                AVG(CASE WHEN sent_count > 0 THEN (delivered_count / sent_count) * 100 ELSE 0 END) as avg_delivery_rate,
                SUM(sent_count) as total_messages_sent,
                SUM(total_contacts) as total_contacts_targeted
            FROM campaigns
        ");
        
        return [
            'campaigns' => $campaigns,
            'overall_stats' => $overallStats,
            'top_performers' => $this->getTopPerformingCampaigns(),
            'worst_performers' => $this->getWorstPerformingCampaigns()
        ];
    }
    
    /**
     * تحليل سلوك جهات الاتصال
     */
    public function getContactBehaviorAnalysis($contactId = null, $timeframe = '30d') {
        try {
            if ($contactId) {
                return $this->getSingleContactAnalysis($contactId, $timeframe);
            } else {
                return $this->getContactSegmentationAnalysis($timeframe);
            }
        } catch (Exception $e) {
            logError('Contact behavior analysis failed: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * تحليل جهة اتصال واحدة
     */
    private function getSingleContactAnalysis($contactId, $timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        // معلومات جهة الاتصال
        $contact = $this->db->selectOne("
            SELECT c.*,
                COUNT(sm.id) as total_messages_received,
                COUNT(CASE WHEN sm.status = 'sent' THEN 1 END) as messages_delivered,
                COUNT(CASE WHEN sm.status = 'read' THEN 1 END) as messages_read,
                COUNT(im.id) as replies_sent,
                MAX(sm.sent_at) as last_message_received,
                MAX(im.timestamp) as last_reply_sent,
                ROUND(AVG(TIMESTAMPDIFF(MINUTE, sm.sent_at, im.timestamp)), 2) as avg_response_time_minutes
            FROM contacts c
            LEFT JOIN sent_messages sm ON c.id = sm.contact_id AND $dateCondition
            LEFT JOIN incoming_messages im ON c.phone = REPLACE(im.from_phone, '@c.us', '') AND DATE(im.timestamp) = DATE(sm.sent_at)
            WHERE c.id = ?
            GROUP BY c.id
        ", [$contactId]);
        
        if (!$contact) {
            return ['error' => 'Contact not found'];
        }
        
        // تاريخ التفاعل
        $interactionHistory = $this->db->select("
            SELECT 
                DATE(sm.sent_at) as date,
                COUNT(sm.id) as messages_received,
                COUNT(CASE WHEN sm.status = 'read' THEN 1 END) as messages_read,
                COUNT(im.id) as replies_sent
            FROM sent_messages sm
            LEFT JOIN incoming_messages im ON sm.phone = im.from_phone AND DATE(sm.sent_at) = DATE(im.timestamp)
            WHERE sm.contact_id = ? AND $dateCondition
            GROUP BY DATE(sm.sent_at)
            ORDER BY date DESC
        ", [$contactId]);
        
        // أنواع الحملات المشارك فيها
        $campaignParticipation = $this->db->select("
            SELECT 
                c.name as campaign_name,
                c.status as campaign_status,
                COUNT(sm.id) as messages_received,
                COUNT(CASE WHEN sm.status = 'read' THEN 1 END) as messages_read
            FROM sent_messages sm
            JOIN campaigns c ON sm.campaign_id = c.id
            WHERE sm.contact_id = ?
            GROUP BY c.id
            ORDER BY COUNT(sm.id) DESC
        ", [$contactId]);
        
        return [
            'contact' => $contact,
            'interaction_history' => $interactionHistory,
            'campaign_participation' => $campaignParticipation,
            'engagement_score' => $this->calculateEngagementScore($contact),
            'behavior_pattern' => $this->identifyBehaviorPattern($interactionHistory),
            'recommendations' => $this->generateContactRecommendations($contact)
        ];
    }
    
    /**
     * تحليل تقسيم جهات الاتصال
     */
    private function getContactSegmentationAnalysis($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        // تقسيم حسب مستوى النشاط
        $activitySegments = $this->db->select("
            SELECT 
                CASE 
                    WHEN message_count = 0 THEN 'غير نشط'
                    WHEN message_count BETWEEN 1 AND 5 THEN 'نشاط منخفض'
                    WHEN message_count BETWEEN 6 AND 15 THEN 'نشاط متوسط'
                    WHEN message_count > 15 THEN 'نشاط عالي'
                END as activity_level,
                COUNT(*) as contact_count,
                ROUND(AVG(response_rate), 2) as avg_response_rate
            FROM (
                SELECT 
                    c.id,
                    COUNT(sm.id) as message_count,
                    CASE 
                        WHEN COUNT(sm.id) > 0 THEN (COUNT(im.id) / COUNT(sm.id)) * 100 
                        ELSE 0 
                    END as response_rate
                FROM contacts c
                LEFT JOIN sent_messages sm ON c.id = sm.contact_id AND $dateCondition
                LEFT JOIN incoming_messages im ON c.phone = REPLACE(im.from_phone, '@c.us', '') AND DATE(im.timestamp) = DATE(sm.sent_at)
                WHERE c.is_active = 1
                GROUP BY c.id
            ) contact_activity
            GROUP BY activity_level
        ");
        
        // تقسيم حسب المجموعات
        $groupSegments = $this->db->select("
            SELECT 
                c.group_name,
                COUNT(DISTINCT c.id) as contact_count,
                COUNT(sm.id) as total_messages,
                ROUND(AVG(CASE WHEN sm.status = 'read' THEN 1 ELSE 0 END) * 100, 2) as read_rate,
                COUNT(im.id) as total_replies
            FROM contacts c
            LEFT JOIN sent_messages sm ON c.id = sm.contact_id AND $dateCondition
            LEFT JOIN incoming_messages im ON c.phone = REPLACE(im.from_phone, '@c.us', '') AND DATE(im.timestamp) = DATE(sm.sent_at)
            WHERE c.is_active = 1
            GROUP BY c.group_name
            ORDER BY contact_count DESC
        ");
        
        // تحليل أوقات الاستجابة
        $responseTimeAnalysis = $this->db->select("
            SELECT 
                CASE 
                    WHEN TIMESTAMPDIFF(MINUTE, sm.sent_at, im.timestamp) <= 5 THEN 'فوري (0-5 دقائق)'
                    WHEN TIMESTAMPDIFF(MINUTE, sm.sent_at, im.timestamp) <= 30 THEN 'سريع (5-30 دقيقة)'
                    WHEN TIMESTAMPDIFF(MINUTE, sm.sent_at, im.timestamp) <= 120 THEN 'متوسط (30 دقيقة - 2 ساعة)'
                    WHEN TIMESTAMPDIFF(MINUTE, sm.sent_at, im.timestamp) <= 1440 THEN 'بطيء (2-24 ساعة)'
                    ELSE 'متأخر جداً (+24 ساعة)'
                END as response_time_category,
                COUNT(*) as reply_count
            FROM sent_messages sm
            JOIN incoming_messages im ON sm.phone = im.from_phone 
                AND im.timestamp >= sm.sent_at 
                AND im.timestamp <= DATE_ADD(sm.sent_at, INTERVAL 7 DAY)
            WHERE $dateCondition
            GROUP BY response_time_category
        ");
        
        return [
            'activity_segments' => $activitySegments,
            'group_segments' => $groupSegments,
            'response_time_analysis' => $responseTimeAnalysis,
            'total_active_contacts' => array_sum(array_column($activitySegments, 'contact_count')),
            'most_responsive_group' => $this->findMostResponsiveGroup($groupSegments),
            'engagement_insights' => $this->generateEngagementInsights($activitySegments, $groupSegments)
        ];
    }
    
    /**
     * تحليل الأداء والاستجابة
     */
    public function getPerformanceAnalysis($timeframe = '7d', $includeComparison = true) {
        $cacheKey = "performance_analysis_$timeframe";
        
        if ($this->cacheEnabled) {
            $cached = $this->getFromCache($cacheKey);
            if ($cached) return $cached;
        }
        
        try {
            $analysis = [
                'response_times' => $this->getResponseTimeAnalysis($timeframe),
                'throughput' => $this->getThroughputAnalysis($timeframe),
                'error_analysis' => $this->getErrorAnalysis($timeframe),
                'peak_hours' => $this->getPeakHoursAnalysis($timeframe),
                'system_health' => $this->getSystemHealthMetrics(),
                'recommendations' => []
            ];
            
            if ($includeComparison) {
                $analysis['comparison'] = $this->getPerformanceComparison($timeframe);
            }
            
            // إضافة التوصيات
            $analysis['recommendations'] = $this->generatePerformanceRecommendations($analysis);
            
            if ($this->cacheEnabled) {
                $this->saveToCache($cacheKey, $analysis, $this->cacheTTL);
            }
            
            return $analysis;
            
        } catch (Exception $e) {
            logError('Performance analysis failed: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * تحليل أوقات الاستجابة
     */
    private function getResponseTimeAnalysis($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        return $this->db->selectOne("
            SELECT 
                COUNT(*) as total_messages,
                ROUND(AVG(processing_time), 3) as avg_response_time,
                ROUND(MIN(processing_time), 3) as min_response_time,
                ROUND(MAX(processing_time), 3) as max_response_time,
                ROUND(STDDEV(processing_time), 3) as response_time_stddev,
                COUNT(CASE WHEN processing_time > 5 THEN 1 END) as slow_messages,
                COUNT(CASE WHEN processing_time <= 1 THEN 1 END) as fast_messages,
                ROUND((COUNT(CASE WHEN processing_time <= 1 THEN 1 END) / COUNT(*)) * 100, 2) as fast_message_percentage
            FROM sent_messages 
            WHERE $dateCondition AND processing_time IS NOT NULL
        ") ?: [];
    }
    
    /**
     * تحليل الإنتاجية
     */
    private function getThroughputAnalysis($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        $groupBy = $this->getGroupByClause($timeframe);
        
        return $this->db->select("
            SELECT 
                $groupBy as period,
                COUNT(*) as total_messages,
                COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful_messages,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_messages,
                ROUND(COUNT(*) / 24, 2) as messages_per_hour,
                ROUND(AVG(processing_time), 3) as avg_processing_time
            FROM sent_messages 
            WHERE $dateCondition
            GROUP BY $groupBy
            ORDER BY period DESC
        ");
    }
    
    /**
     * تحليل الأخطاء
     */
    private function getErrorAnalysis($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        $errorStats = $this->db->selectOne("
            SELECT 
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as total_errors,
                COUNT(*) as total_messages,
                ROUND((COUNT(CASE WHEN status = 'failed' THEN 1 END) / COUNT(*)) * 100, 2) as error_rate
            FROM sent_messages 
            WHERE $dateCondition
        ");
        
        $errorTypes = $this->db->select("
            SELECT 
                SUBSTRING_INDEX(error_message, ':', 1) as error_type,
                COUNT(*) as count,
                ROUND((COUNT(*) / (SELECT COUNT(*) FROM sent_messages WHERE status = 'failed' AND $dateCondition)) * 100, 2) as percentage
            FROM sent_messages 
            WHERE status = 'failed' AND $dateCondition AND error_message IS NOT NULL
            GROUP BY error_type
            ORDER BY count DESC
            LIMIT 10
        ");
        
        return [
            'stats' => $errorStats ?: [],
            'error_types' => $errorTypes
        ];
    }
    
    /**
     * تحليل ساعات الذروة
     */
    private function getPeakHoursAnalysis($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        return $this->db->select("
            SELECT 
                HOUR(sent_at) as hour,
                COUNT(*) as message_count,
                COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as successful_count,
                ROUND(AVG(processing_time), 3) as avg_processing_time,
                ROUND((COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) / COUNT(*)) * 100, 2) as success_rate
            FROM sent_messages 
            WHERE $dateCondition AND sent_at IS NOT NULL
            GROUP BY HOUR(sent_at)
            ORDER BY message_count DESC
        ");
    }
    
    /**
     * مقاييس صحة النظام
     */
    private function getSystemHealthMetrics() {
        $health = [
            'database' => $this->checkDatabaseHealth(),
            'memory' => $this->getMemoryUsage(),
            'disk' => $this->getDiskUsage(),
            'connections' => $this->getConnectionMetrics(),
            'uptime' => $this->getSystemUptime()
        ];
        
        return $health;
    }
    
    /**
     * فحص صحة قاعدة البيانات
     */
    private function checkDatabaseHealth() {
        if (!$this->db) return ['status' => 'unavailable'];
        
        try {
            $start = microtime(true);
            $this->db->selectOne("SELECT 1");
            $responseTime = round((microtime(true) - $start) * 1000, 2);
            
            $stats = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_tables,
                    (SELECT COUNT(*) FROM sent_messages) as total_messages,
                    (SELECT COUNT(*) FROM contacts) as total_contacts,
                    (SELECT COUNT(*) FROM campaigns) as total_campaigns
            ");
            
            return [
                'status' => 'healthy',
                'response_time' => $responseTime . ' ms',
                'stats' => $stats
            ];
            
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * استخدام الذاكرة
     */
    private function getMemoryUsage() {
        return [
            'current' => formatFileSize(memory_get_usage()),
            'peak' => formatFileSize(memory_get_peak_usage()),
            'limit' => ini_get('memory_limit'),
            'usage_percentage' => round((memory_get_usage() / $this->parseMemoryLimit(ini_get('memory_limit'))) * 100, 2)
        ];
    }
    
    /**
     * استخدام القرص
     */
    private function getDiskUsage() {
        $total = disk_total_space('.');
        $free = disk_free_space('.');
        $used = $total - $free;
        
        return [
            'total' => formatFileSize($total),
            'used' => formatFileSize($used),
            'free' => formatFileSize($free),
            'usage_percentage' => round(($used / $total) * 100, 2)
        ];
    }
    
    /**
     * مقاييس الاتصالات
     */
    private function getConnectionMetrics() {
        if (!$this->db) return [];
        
        try {
            return $this->db->selectOne("
                SELECT 
                    (SELECT COUNT(*) FROM user_sessions WHERE expires_at > NOW()) as active_sessions,
                    (SELECT COUNT(*) FROM whatsapp_sessions WHERE is_connected = 1) as whatsapp_connections
            ") ?: [];
            
        } catch (Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
    
    /**
     * وقت تشغيل النظام
     */
    private function getSystemUptime() {
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            return [
                'load_average' => $load,
                'load_1min' => $load[0] ?? 0,
                'load_5min' => $load[1] ?? 0,
                'load_15min' => $load[2] ?? 0
            ];
        }
        
        return ['status' => 'unavailable'];
    }
    
    /**
     * تحليل مقارن للأداء
     */
    private function getPerformanceComparison($timeframe) {
        // مقارنة مع الفترة السابقة
        $previousTimeframe = $this->getPreviousTimeframe($timeframe);
        
        $current = $this->getResponseTimeAnalysis($timeframe);
        $previous = $this->getResponseTimeAnalysis($previousTimeframe);
        
        return [
            'current_period' => $current,
            'previous_period' => $previous,
            'improvements' => $this->calculateImprovements($current, $previous),
            'comparison_summary' => $this->generateComparisonSummary($current, $previous)
        ];
    }
    
    /**
     * إنشاء تقرير مخصص
     */
    public function generateCustomReport($config) {
        try {
            $report = [
                'config' => $config,
                'generated_at' => date('Y-m-d H:i:s'),
                'data' => []
            ];
            
            foreach ($config['metrics'] as $metric) {
                switch ($metric) {
                    case 'overview':
                        $report['data']['overview'] = $this->getOverviewMetrics($config['timeframe']);
                        break;
                    case 'campaigns':
                        $report['data']['campaigns'] = $this->getCampaignAnalysis();
                        break;
                    case 'contacts':
                        $report['data']['contacts'] = $this->getContactBehaviorAnalysis(null, $config['timeframe']);
                        break;
                    case 'performance':
                        $report['data']['performance'] = $this->getPerformanceAnalysis($config['timeframe']);
                        break;
                    case 'trends':
                        $report['data']['trends'] = $this->getTrendAnalysis($config['timeframe']);
                        break;
                }
            }
            
            // حفظ التقرير إذا طُلب ذلك
            if ($config['save_report'] ?? false) {
                $this->saveReport($report);
            }
            
            return $report;
            
        } catch (Exception $e) {
            logError('Custom report generation failed: ' . $e->getMessage());
            return ['error' => $e->getMessage()];
        }
    }
    
    /**
     * تتبع الأهداف والإنجازات
     */
    public function trackGoals($goals = []) {
        try {
            $tracking = [];
            
            foreach ($goals as $goal) {
                $current = $this->getCurrentValue($goal['metric'], $goal['timeframe']);
                $target = $goal['target'];
                $progress = min(($current / $target) * 100, 100);
                
                $tracking[] = [
                    'goal' => $goal,
                    'current_value' => $current,
                    'target_value' => $target,
                    'progress_percentage' => round($progress, 2),
                    'status' => $this->getGoalStatus($progress),
                    'days_remaining' => $this->calculateDaysRemaining($goal['deadline'] ?? null)
                ];
            }
            
            return [
                'goals' => $tracking,
                'overall_progress' => $this->calculateOverallProgress($tracking),
                'recommendations' => $this->generateGoalRecommendations($tracking)
            ];
            
        } catch (Exception $e) {
            logError('Goal tracking failed: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * تحليل التوقعات المستقبلية
     */
    public function generateForecast($metric, $timeframe = '30d', $forecastDays = 30) {
        try {
            // الحصول على البيانات التاريخية
            $historicalData = $this->getHistoricalData($metric, $timeframe);
            
            if (count($historicalData) < 7) {
                return ['error' => 'Insufficient historical data for forecasting'];
            }
            
            // حساب الاتجاه
            $trend = $this->calculateTrend($historicalData);
            
            // إنشاء التوقع
            $forecast = $this->generateForecastData($historicalData, $trend, $forecastDays);
            
            return [
                'metric' => $metric,
                'historical_data' => $historicalData,
                'trend' => $trend,
                'forecast' => $forecast,
                'confidence_level' => $this->calculateConfidenceLevel($historicalData),
                'assumptions' => $this->getForecastAssumptions($trend)
            ];
            
        } catch (Exception $e) {
            logError('Forecast generation failed: ' . $e->getMessage());
            return ['error' => $e->getMessage()];
        }
    }
    
    // ===== دوال مساعدة =====
    
    /**
     * الحصول على شرط التاريخ
     */
    private function getDateCondition($timeframe) {
        switch ($timeframe) {
            case '1h':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)";
            case '24h':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            case '7d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case '30d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            case '90d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
            case '1y':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
            default:
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        }
    }
    
    /**
     * الحصول على جملة GROUP BY
     */
    private function getGroupByClause($timeframe) {
        switch ($timeframe) {
            case '1h':
                return "CONCAT(DATE(created_at), ' ', HOUR(created_at), ':00')";
            case '24h':
                return "HOUR(created_at)";
            case '7d':
            case '30d':
                return "DATE(created_at)";
            case '90d':
                return "YEARWEEK(created_at)";
            case '1y':
                return "DATE_FORMAT(created_at, '%Y-%m')";
            default:
                return "DATE(created_at)";
        }
    }
    
    /**
     * حساب التغيير النسبي
     */
    private function calculatePercentageChange($data) {
        if (count($data) < 2) return 0;
        
        $first = reset($data);
        $last = end($data);
        
        $firstValue = $first['total_messages'] ?? $first['count'] ?? 0;
        $lastValue = $last['total_messages'] ?? $last['count'] ?? 0;
        
        if ($firstValue == 0) return $lastValue > 0 ? 100 : 0;
        
        return round((($lastValue - $firstValue) / $firstValue) * 100, 2);
    }
    
    /**
     * تحديد اتجاه التريند
     */
    private function determineTrendDirection($data) {
        $change = $this->calculatePercentageChange($data);
        
        if ($change > 5) return 'up';
        if ($change < -5) return 'down';
        return 'stable';
    }
    
    /**
     * العثور على أفضل فترة
     */
    private function findBestPeriod($data, $metric) {
        if (empty($data)) return null;
        
        $best = null;
        $maxValue = 0;
        
        foreach ($data as $period) {
            if (($period[$metric] ?? 0) > $maxValue) {
                $maxValue = $period[$metric];
                $best = $period;
            }
        }
        
        return $best;
    }
    
    /**
     * العثور على أسوأ فترة
     */
    private function findWorstPeriod($data, $metric) {
        if (empty($data)) return null;
        
        $worst = null;
        $minValue = PHP_INT_MAX;
        
        foreach ($data as $period) {
            if (($period[$metric] ?? PHP_INT_MAX) < $minValue) {
                $minValue = $period[$metric];
                $worst = $period;
            }
        }
        
        return $worst;
    }
    
    /**
     * حساب معدل التسليم
     */
    private function calculateDeliveryRate($timeframe) {
        if (!$this->db) return 0;
        
        try {
            $dateCondition = $this->getDateCondition($timeframe);
            
            $result = $this->db->selectOne("
                SELECT 
                    COUNT(CASE WHEN status IN ('sent', 'delivered') THEN 1 END) as delivered,
                    COUNT(*) as total
                FROM sent_messages 
                WHERE $dateCondition
            ");
            
            if (!$result || $result['total'] == 0) return 0;
            
            return round(($result['delivered'] / $result['total']) * 100, 2);
            
        } catch (Exception $e) {
            return 0;
        }
    }
    
    /**
     * حساب درجة المشاركة
     */
    private function calculateEngagementScore($contact) {
        $score = 0;
        
        // عوامل الحساب
        $factors = [
            'messages_read' => ($contact['messages_read'] ?? 0) * 2,
            'replies_sent' => ($contact['replies_sent'] ?? 0) * 5,
            'response_time' => $this->getResponseTimeScore($contact['avg_response_time_minutes'] ?? 0),
            'consistency' => $this->getConsistencyScore($contact)
        ];
        
        $score = array_sum($factors);
        
        // تطبيع النتيجة (0-100)
        return min(100, max(0, $score));
    }
    
    /**
     * تحديد نمط السلوك
     */
    private function identifyBehaviorPattern($history) {
        if (empty($history)) return 'unknown';
        
        $totalDays = count($history);
        $activeDays = count(array_filter($history, function($day) {
            return ($day['replies_sent'] ?? 0) > 0;
        }));
        
        $activityRate = $activeDays / $totalDays;
        
        if ($activityRate >= 0.8) return 'highly_engaged';
        if ($activityRate >= 0.5) return 'moderately_engaged';
        if ($activityRate >= 0.2) return 'occasionally_engaged';
        return 'rarely_engaged';
    }
    
    /**
     * إنشاء توصيات للحملة
     */
    private function generateCampaignRecommendations($campaign) {
        $recommendations = [];
        
        if (($campaign['delivery_rate'] ?? 0) < 90) {
            $recommendations[] = [
                'type' => 'delivery',
                'priority' => 'high',
                'message' => 'معدل التسليم منخفض. تحقق من صحة أرقام الهواتف'
            ];
        }
        
        if (($campaign['response_rate'] ?? 0) < 5) {
            $recommendations[] = [
                'type' => 'engagement',
                'priority' => 'medium',
                'message' => 'معدل الاستجابة منخفض. فكر في تحسين محتوى الرسالة'
            ];
        }
        
        if (($campaign['duration_minutes'] ?? 0) > 1440) { // أكثر من يوم
            $recommendations[] = [
                'type' => 'timing',
                'priority' => 'low',
                'message' => 'الحملة استغرقت وقتاً طويلاً. فكر في تقسيمها لدفعات أصغر'
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * حفظ في الكاش
     */
    private function saveToCache($key, $data, $ttl) {
        try {
            $cacheFile = CACHE_DIR . md5($key) . '.cache';
            $cacheData = [
                'data' => $data,
                'expires' => time() + $ttl
            ];
            file_put_contents($cacheFile, serialize($cacheData));
        } catch (Exception $e) {
            logError('Cache save failed: ' . $e->getMessage());
        }
    }
    
    /**
     * قراءة من الكاش
     */
    private function getFromCache($key) {
        try {
            $cacheFile = CACHE_DIR . md5($key) . '.cache';
            
            if (!file_exists($cacheFile)) return null;
            
            $cacheData = unserialize(file_get_contents($cacheFile));
            
            if ($cacheData['expires'] < time()) {
                unlink($cacheFile);
                return null;
            }
            
            return $cacheData['data'];
        } catch (Exception $e) {
            return null;
        }
    }
    
    /**
     * لوحة معلومات فارغة
     */
    private function getEmptyDashboard() {
        return [
            'overview' => $this->getEmptyOverview(),
            'messages' => [],
            'campaigns' => [],
            'contacts' => [],
            'performance' => [],
            'trends' => ['data' => []],
            'alerts' => [],
            'generated_at' => date('Y-m-d H:i:s'),
            'error' => 'Data unavailable'
        ];
    }
    
    /**
     * نظرة عامة فارغة
     */
    private function getEmptyOverview() {
        return [
            'messages_sent' => 0,
            'messages_failed' => 0,
            'messages_pending' => 0,
            'unique_contacts_messaged' => 0,
            'success_rate' => 0,
            'active_campaigns' => 0,
            'completed_campaigns' => 0,
            'response_rate' => 0,
            'total_messages' => 0
        ];
    }
    
    /**
     * تحليل الذاكرة
     */
    private function parseMemoryLimit($limit) {
        $limit = trim($limit);
        $lastChar = strtolower($limit[strlen($limit) - 1]);
        $number = (int) $limit;
        
        switch ($lastChar) {
            case 'g':
                $number *= 1024;
            case 'm':
                $number *= 1024;
            case 'k':
                $number *= 1024;
        }
        
        return $number;
    }
    
    /**
     * الحصول على التنبيهات النشطة
     */
    private function getActiveAlerts() {
        $alerts = [];
        
        // فحص الحدود اليومية
        if ($this->db) {
            try {
                $dailyCount = $this->db->selectOne("
                    SELECT COUNT(*) as count 
                    FROM sent_messages 
                    WHERE DATE(created_at) = CURDATE()
                ")['count'] ?? 0;
                
                $dailyLimit = MAX_MESSAGES_PER_DAY;
                $usage = ($dailyCount / $dailyLimit) * 100;
                
                if ($usage >= 90) {
                    $alerts[] = [
                        'type' => 'limit_warning',
                        'severity' => 'high',
                        'message' => "تم استخدام {$usage}% من الحد اليومي للرسائل",
                        'action' => 'monitor_usage'
                    ];
                }
                
                // فحص معدل الأخطاء
                $errorRate = $this->db->selectOne("
                    SELECT 
                        (COUNT(CASE WHEN status = 'failed' THEN 1 END) / COUNT(*)) * 100 as error_rate
                    FROM sent_messages 
                    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
                ")['error_rate'] ?? 0;
                
                if ($errorRate >= 10) {
                    $alerts[] = [
                        'type' => 'error_rate',
                        'severity' => 'medium',
                        'message' => "معدل الأخطاء عالي: {$errorRate}% في الساعة الأخيرة",
                        'action' => 'investigate_errors'
                    ];
                }
                
            } catch (Exception $e) {
                $alerts[] = [
                    'type' => 'system_error',
                    'severity' => 'critical',
                    'message' => 'خطأ في النظام: ' . $e->getMessage(),
                    'action' => 'check_system'
                ];
            }
        }
        
        return $alerts;
    }
}

/**
 * فئات المقاييس المتخصصة
 */

class MessageMetrics {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function getMetrics($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        return $this->db->selectOne("
            SELECT 
                COUNT(*) as total_messages,
                COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_messages,
                COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered_messages,
                COUNT(CASE WHEN status = 'read' THEN 1 END) as read_messages,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_messages,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_messages,
                ROUND(AVG(processing_time), 3) as avg_processing_time,
                COUNT(DISTINCT phone) as unique_recipients
            FROM sent_messages 
            WHERE $dateCondition
        ") ?: [];
    }
    
    private function getDateCondition($timeframe) {
        switch ($timeframe) {
            case '24h':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            case '7d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case '30d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            default:
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        }
    }
}

class CampaignMetrics {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function getMetrics($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        return $this->db->selectOne("
            SELECT 
                COUNT(*) as total_campaigns,
                COUNT(CASE WHEN status = 'running' THEN 1 END) as active_campaigns,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_campaigns,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_campaigns,
                ROUND(AVG(CASE WHEN total_contacts > 0 THEN (sent_count / total_contacts) * 100 ELSE 0 END), 2) as avg_completion_rate,
                SUM(sent_count) as total_messages_sent,
                SUM(total_contacts) as total_contacts_targeted
            FROM campaigns 
            WHERE $dateCondition
        ") ?: [];
    }
    
    private function getDateCondition($timeframe) {
        switch ($timeframe) {
            case '24h':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            case '7d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case '30d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            default:
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        }
    }
}

class ContactMetrics {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function getMetrics($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        $newContacts = $this->db->selectOne("
            SELECT COUNT(*) as new_contacts 
            FROM contacts 
            WHERE $dateCondition
        ")['new_contacts'] ?? 0;
        
        $totalActive = $this->db->selectOne("
            SELECT COUNT(*) as total_active 
            FROM contacts 
            WHERE is_active = 1
        ")['total_active'] ?? 0;
        
        return [
            'new_contacts' => $newContacts,
            'total_active_contacts' => $totalActive,
            'growth_rate' => $this->calculateGrowthRate($timeframe)
        ];
    }
    
    private function calculateGrowthRate($timeframe) {
        // حساب معدل النمو مقارنة بالفترة السابقة
        return 0; // تبسيط للمثال
    }
    
    private function getDateCondition($timeframe) {
        switch ($timeframe) {
            case '24h':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            case '7d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case '30d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            default:
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        }
    }
}

class PerformanceMetrics {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function getMetrics($timeframe) {
        return [
            'avg_response_time' => $this->getAverageResponseTime($timeframe),
            'system_load' => $this->getSystemLoad(),
            'memory_usage' => memory_get_usage(),
            'peak_memory' => memory_get_peak_usage()
        ];
    }
    
    private function getAverageResponseTime($timeframe) {
        if (!$this->db) return 0;
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        $result = $this->db->selectOne("
            SELECT AVG(processing_time) as avg_time 
            FROM sent_messages 
            WHERE $dateCondition AND processing_time IS NOT NULL
        ");
        
        return round($result['avg_time'] ?? 0, 3);
    }
    
    private function getSystemLoad() {
        if (function_exists('sys_getloadavg')) {
            $load = sys_getloadavg();
            return $load[0] ?? 0;
        }
        return 0;
    }
    
    private function getDateCondition($timeframe) {
        switch ($timeframe) {
            case '24h':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            case '7d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case '30d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            default:
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        }
    }
}

class SecurityMetrics {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function getMetrics($timeframe) {
        if (!$this->db) return [];
        
        $dateCondition = $this->getDateCondition($timeframe);
        
        return $this->db->selectOne("
            SELECT 
                COUNT(CASE WHEN action LIKE '%failed%' THEN 1 END) as failed_attempts,
                COUNT(CASE WHEN action LIKE '%blocked%' THEN 1 END) as blocked_attempts,
                COUNT(CASE WHEN action LIKE '%threat%' THEN 1 END) as threat_detections,
                COUNT(DISTINCT ip_address) as unique_ips
            FROM activity_log 
            WHERE $dateCondition
        ") ?: [];
    }
    
    private function getDateCondition($timeframe) {
        switch ($timeframe) {
            case '24h':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
            case '7d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            case '30d':
                return "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            default:
                return "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
        }
    }
}

class SystemMetrics {
    private $db;
    
    public function __construct($database) {
        $this->db = $database;
    }
    
    public function getMetrics($timeframe) {
        return [
            'uptime' => $this->getUptime(),
            'memory_usage' => formatFileSize(memory_get_usage()),
            'disk_usage' => $this->getDiskUsage(),
            'database_size' => $this->getDatabaseSize()
        ];
    }
    
    private function getUptime() {
        return 'Unknown'; // يمكن تحسينها لاحقاً
    }
    
    private function getDiskUsage() {
        $total = disk_total_space('.');
        $free = disk_free_space('.');
        return [
            'used_percentage' => round((($total - $free) / $total) * 100, 2),
            'free_space' => formatFileSize($free)
        ];
    }
    
    private function getDatabaseSize() {
        if (!$this->db) return 'Unknown';
        
        try {
            $result = $this->db->selectOne("
                SELECT 
                    ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb
                FROM information_schema.tables 
                WHERE table_schema = DATABASE()
            ");
            
            return ($result['size_mb'] ?? 0) . ' MB';
        } catch (Exception $e) {
            return 'Unknown';
        }
    }
}

// إنشاء الكائن العام
global $analyticsService;
if (!isset($analyticsService)) {
    try {
        $analyticsService = new AnalyticsService();
    } catch (Exception $e) {
        logError('Failed to initialize Analytics Service: ' . $e->getMessage());
        $analyticsService = null;
    }
}

/**
 * دوال مساعدة سريعة
 */

function getAnalytics($type = 'dashboard', $timeframe = '24h') {
    global $analyticsService;
    if (!$analyticsService) return [];
    
    switch ($type) {
        case 'dashboard':
            return $analyticsService->getDashboard($timeframe);
        case 'trends':
            return $analyticsService->getTrendAnalysis($timeframe);
        case 'campaigns':
            return $analyticsService->getCampaignAnalysis();
        case 'performance':
            return $analyticsService->getPerformanceAnalysis($timeframe);
        default:
            return $analyticsService->getDashboard($timeframe);
    }
}

function generateReport($config) {
    global $analyticsService;
    if (!$analyticsService) return ['error' => 'Analytics service not available'];
    
    return $analyticsService->generateCustomReport($config);
}
?>