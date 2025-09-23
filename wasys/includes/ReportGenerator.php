<?php
/**
 * =====================================================
 * WaSys - Report Generator
 * =====================================================
 * مولد التقارير المتقدم مع تحليلات شاملة ورسوم بيانية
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
 * فئة مولد التقارير المتقدمة
 */
class ReportGenerator {
    private $db;
    private $reportTypes;
    private $dateFormats;
    private $exportFormats;
    private $chartTypes;
    private $defaultTimeZone;
    
    /**
     * إنشاء مولد التقارير
     */
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->defaultTimeZone = DEFAULT_TIMEZONE;
        
        // أنواع التقارير المدعومة
        $this->reportTypes = [
            'messages' => 'تقرير الرسائل',
            'campaigns' => 'تقرير الحملات',
            'contacts' => 'تقرير جهات الاتصال',
            'performance' => 'تقرير الأداء',
            'analytics' => 'تقرير التحليلات',
            'financial' => 'التقرير المالي',
            'usage' => 'تقرير الاستخدام',
            'custom' => 'تقرير مخصص'
        ];
        
        // تنسيقات التاريخ
        $this->dateFormats = [
            'daily' => 'Y-m-d',
            'weekly' => 'Y-W',
            'monthly' => 'Y-m',
            'quarterly' => 'Y-Q',
            'yearly' => 'Y'
        ];
        
        // تنسيقات التصدير
        $this->exportFormats = ['pdf', 'excel', 'csv', 'json', 'html'];
        
        // أنواع المخططات
        $this->chartTypes = ['line', 'bar', 'pie', 'area', 'column', 'scatter'];
        
        if (!$this->db) {
            throw new Exception('Database connection required for ReportGenerator');
        }
    }
    
    /**
     * إنشاء تقرير شامل
     */
    public function generateReport($reportType, $parameters = []) {
        try {
            // التحقق من نوع التقرير
            if (!array_key_exists($reportType, $this->reportTypes)) {
                return [
                    'success' => false,
                    'message' => 'Invalid report type',
                    'available_types' => array_keys($this->reportTypes)
                ];
            }
            
            // معالجة المعاملات وتعيين القيم الافتراضية
            $params = $this->processParameters($parameters);
            
            // التحقق من صحة المعاملات
            $validation = $this->validateParameters($params);
            if (!$validation['valid']) {
                return [
                    'success' => false,
                    'message' => $validation['message'],
                    'errors' => $validation['errors']
                ];
            }
            
            // إنشاء التقرير حسب النوع
            $reportData = $this->createReportByType($reportType, $params);
            
            if (!$reportData['success']) {
                return $reportData;
            }
            
            // إضافة معلومات إضافية للتقرير
            $report = [
                'success' => true,
                'report_info' => [
                    'type' => $reportType,
                    'title' => $this->reportTypes[$reportType],
                    'generated_at' => date('Y-m-d H:i:s'),
                    'parameters' => $params,
                    'data_range' => [
                        'from' => $params['date_from'],
                        'to' => $params['date_to']
                    ]
                ],
                'data' => $reportData['data'],
                'summary' => $reportData['summary'] ?? [],
                'charts' => $reportData['charts'] ?? [],
                'insights' => $this->generateInsights($reportData['data'], $reportType)
            ];
            
            // حفظ التقرير إذا كان مطلوباً
            if ($params['save_report']) {
                $reportId = $this->saveReport($report);
                $report['report_id'] = $reportId;
            }
            
            // تصدير التقرير إذا كان مطلوباً
            if (!empty($params['export_format'])) {
                $exportResult = $this->exportReport($report, $params['export_format']);
                $report['export'] = $exportResult;
            }
            
            // تسجيل النشاط
            $this->logActivity('report_generated', "تم إنشاء تقرير: {$this->reportTypes[$reportType]}");
            
            return $report;
            
        } catch (Exception $e) {
            $this->logError('Generate report error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error while generating report'
            ];
        }
    }
    
    /**
     * تقرير الرسائل
     */
    private function generateMessagesReport($params) {
        try {
            $dateCondition = $this->buildDateCondition('sent_at', $params['date_from'], $params['date_to']);
            
            // إحصائيات عامة
            $summary = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_messages,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_count,
                    COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered_count,
                    COUNT(CASE WHEN status = 'read' THEN 1 END) as read_count,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_count,
                    COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
                    AVG(CHAR_LENGTH(message)) as avg_message_length,
                    COUNT(DISTINCT phone) as unique_recipients,
                    COUNT(DISTINCT DATE(sent_at)) as active_days
                FROM sent_messages 
                WHERE $dateCondition
            ");
            
            // حساب المعدلات
            $summary['success_rate'] = $summary['total_messages'] > 0 
                ? round(($summary['sent_count'] / $summary['total_messages']) * 100, 2) 
                : 0;
            
            $summary['delivery_rate'] = $summary['sent_count'] > 0 
                ? round(($summary['delivered_count'] / $summary['sent_count']) * 100, 2) 
                : 0;
            
            $summary['read_rate'] = $summary['delivered_count'] > 0 
                ? round(($summary['read_count'] / $summary['delivered_count']) * 100, 2) 
                : 0;
            
            $summary['failure_rate'] = $summary['total_messages'] > 0 
                ? round(($summary['failed_count'] / $summary['total_messages']) * 100, 2) 
                : 0;
            
            // التوزيع اليومي
            $dailyData = $this->db->select("
                SELECT 
                    DATE(sent_at) as date,
                    COUNT(*) as total,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent,
                    COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered,
                    COUNT(CASE WHEN status = 'read' THEN 1 END) as read_messages,
                    COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed,
                    ROUND(AVG(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) * 100, 2) as success_rate
                FROM sent_messages 
                WHERE $dateCondition
                GROUP BY DATE(sent_at)
                ORDER BY date ASC
            ");
            
            // التوزيع الساعي
            $hourlyData = $this->db->select("
                SELECT 
                    HOUR(sent_at) as hour,
                    COUNT(*) as total,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent,
                    ROUND(AVG(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) * 100, 2) as success_rate
                FROM sent_messages 
                WHERE $dateCondition
                GROUP BY HOUR(sent_at)
                ORDER BY hour ASC
            ");
            
            // أكثر المستقبلين نشاطاً
            $topRecipients = $this->db->select("
                SELECT 
                    sm.phone,
                    c.name,
                    COUNT(*) as message_count,
                    COUNT(CASE WHEN sm.status = 'sent' THEN 1 END) as sent_count,
                    MAX(sm.sent_at) as last_message,
                    ROUND(AVG(CASE WHEN sm.status = 'sent' THEN 1 ELSE 0 END) * 100, 2) as success_rate
                FROM sent_messages sm
                LEFT JOIN contacts c ON sm.contact_id = c.id
                WHERE $dateCondition
                GROUP BY sm.phone
                ORDER BY message_count DESC
                LIMIT 10
            ");
            
            // التوزيع حسب نوع الرسالة
            $typeDistribution = $this->db->select("
                SELECT 
                    message_type,
                    COUNT(*) as count,
                    COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_count,
                    ROUND(AVG(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) * 100, 2) as success_rate
                FROM sent_messages 
                WHERE $dateCondition
                GROUP BY message_type
                ORDER BY count DESC
            ");
            
            // الحملات الأكثر نشاطاً
            $campaignData = $this->db->select("
                SELECT 
                    c.name as campaign_name,
                    COUNT(sm.id) as message_count,
                    COUNT(CASE WHEN sm.status = 'sent' THEN 1 END) as sent_count,
                    ROUND(AVG(CASE WHEN sm.status = 'sent' THEN 1 ELSE 0 END) * 100, 2) as success_rate
                FROM sent_messages sm
                LEFT JOIN campaigns c ON sm.campaign_id = c.id
                WHERE $dateCondition AND sm.campaign_id IS NOT NULL
                GROUP BY sm.campaign_id
                ORDER BY message_count DESC
                LIMIT 10
            ");
            
            // إنشاء المخططات
            $charts = [
                [
                    'type' => 'line',
                    'title' => 'اتجاه الرسائل اليومي',
                    'data' => $dailyData,
                    'x_axis' => 'date',
                    'y_axis' => ['total', 'sent', 'failed']
                ],
                [
                    'type' => 'bar',
                    'title' => 'التوزيع الساعي للرسائل',
                    'data' => $hourlyData,
                    'x_axis' => 'hour',
                    'y_axis' => 'total'
                ],
                [
                    'type' => 'pie',
                    'title' => 'توزيع حالات الرسائل',
                    'data' => [
                        ['label' => 'مرسلة', 'value' => $summary['sent_count']],
                        ['label' => 'مسلمة', 'value' => $summary['delivered_count']],
                        ['label' => 'مقروءة', 'value' => $summary['read_count']],
                        ['label' => 'فاشلة', 'value' => $summary['failed_count']]
                    ]
                ]
            ];
            
            return [
                'success' => true,
                'data' => [
                    'daily_trend' => $dailyData,
                    'hourly_distribution' => $hourlyData,
                    'top_recipients' => $topRecipients,
                    'type_distribution' => $typeDistribution,
                    'campaign_performance' => $campaignData
                ],
                'summary' => $summary,
                'charts' => $charts
            ];
            
        } catch (Exception $e) {
            $this->logError('Messages report error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to generate messages report'
            ];
        }
    }
    
    /**
     * تقرير الحملات
     */
    private function generateCampaignsReport($params) {
        try {
            $dateCondition = $this->buildDateCondition('created_at', $params['date_from'], $params['date_to']);
            
            // إحصائيات عامة للحملات
            $summary = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_campaigns,
                    COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_campaigns,
                    COUNT(CASE WHEN status = 'running' THEN 1 END) as running_campaigns,
                    COUNT(CASE WHEN status = 'paused' THEN 1 END) as paused_campaigns,
                    COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_campaigns,
                    SUM(total_contacts) as total_targeted_contacts,
                    SUM(sent_count) as total_sent_messages,
                    SUM(delivered_count) as total_delivered_messages,
                    SUM(read_count) as total_read_messages,
                    SUM(failed_count) as total_failed_messages,
                    AVG(CASE WHEN total_contacts > 0 THEN (sent_count / total_contacts) * 100 ELSE 0 END) as avg_send_rate,
                    AVG(CASE WHEN sent_count > 0 THEN (delivered_count / sent_count) * 100 ELSE 0 END) as avg_delivery_rate
                FROM campaigns 
                WHERE $dateCondition
            ");
            
            // أداء الحملات الفردية
            $campaignPerformance = $this->db->select("
                SELECT 
                    name,
                    status,
                    priority,
                    total_contacts,
                    sent_count,
                    delivered_count,
                    read_count,
                    failed_count,
                    created_at,
                    started_at,
                    completed_at,
                    CASE 
                        WHEN total_contacts > 0 THEN ROUND((sent_count / total_contacts) * 100, 2)
                        ELSE 0 
                    END as send_rate,
                    CASE 
                        WHEN sent_count > 0 THEN ROUND((delivered_count / sent_count) * 100, 2)
                        ELSE 0 
                    END as delivery_rate,
                    CASE 
                        WHEN delivered_count > 0 THEN ROUND((read_count / delivered_count) * 100, 2)
                        ELSE 0 
                    END as read_rate,
                    TIMESTAMPDIFF(HOUR, started_at, completed_at) as duration_hours
                FROM campaigns 
                WHERE $dateCondition
                ORDER BY created_at DESC
            ");
            
            // التوزيع حسب الحالة
            $statusDistribution = $this->db->select("
                SELECT 
                    status,
                    COUNT(*) as count,
                    SUM(total_contacts) as total_contacts,
                    SUM(sent_count) as sent_count
                FROM campaigns 
                WHERE $dateCondition
                GROUP BY status
                ORDER BY count DESC
            ");
            
            // التوزيع حسب الأولوية
            $priorityDistribution = $this->db->select("
                SELECT 
                    priority,
                    COUNT(*) as count,
                    AVG(CASE WHEN sent_count > 0 AND total_contacts > 0 THEN (sent_count / total_contacts) * 100 ELSE 0 END) as avg_success_rate
                FROM campaigns 
                WHERE $dateCondition
                GROUP BY priority
                ORDER BY count DESC
            ");
            
            // اتجاه إنشاء الحملات
            $creationTrend = $this->db->select("
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as campaigns_created,
                    COUNT(CASE WHEN status = 'completed' THEN 1 END) as campaigns_completed,
                    SUM(total_contacts) as total_contacts_targeted
                FROM campaigns 
                WHERE $dateCondition
                GROUP BY DATE(created_at)
                ORDER BY date ASC
            ");
            
            // أفضل وأسوأ الحملات أداءً
            $bestPerforming = $this->db->select("
                SELECT 
                    name,
                    sent_count,
                    total_contacts,
                    CASE 
                        WHEN total_contacts > 0 THEN ROUND((sent_count / total_contacts) * 100, 2)
                        ELSE 0 
                    END as success_rate
                FROM campaigns 
                WHERE $dateCondition AND total_contacts > 0
                ORDER BY success_rate DESC
                LIMIT 5
            ");
            
            $worstPerforming = $this->db->select("
                SELECT 
                    name,
                    sent_count,
                    total_contacts,
                    failed_count,
                    CASE 
                        WHEN total_contacts > 0 THEN ROUND((sent_count / total_contacts) * 100, 2)
                        ELSE 0 
                    END as success_rate
                FROM campaigns 
                WHERE $dateCondition AND total_contacts > 0
                ORDER BY success_rate ASC
                LIMIT 5
            ");
            
            // إنشاء المخططات
            $charts = [
                [
                    'type' => 'pie',
                    'title' => 'توزيع حالات الحملات',
                    'data' => array_map(function($item) {
                        return ['label' => $item['status'], 'value' => $item['count']];
                    }, $statusDistribution)
                ],
                [
                    'type' => 'bar',
                    'title' => 'اتجاه إنشاء الحملات',
                    'data' => $creationTrend,
                    'x_axis' => 'date',
                    'y_axis' => 'campaigns_created'
                ],
                [
                    'type' => 'column',
                    'title' => 'الأداء حسب الأولوية',
                    'data' => $priorityDistribution,
                    'x_axis' => 'priority',
                    'y_axis' => 'avg_success_rate'
                ]
            ];
            
            return [
                'success' => true,
                'data' => [
                    'performance' => $campaignPerformance,
                    'status_distribution' => $statusDistribution,
                    'priority_distribution' => $priorityDistribution,
                    'creation_trend' => $creationTrend,
                    'best_performing' => $bestPerforming,
                    'worst_performing' => $worstPerforming
                ],
                'summary' => $summary,
                'charts' => $charts
            ];
            
        } catch (Exception $e) {
            $this->logError('Campaigns report error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to generate campaigns report'
            ];
        }
    }
    
    /**
     * تقرير جهات الاتصال
     */
    private function generateContactsReport($params) {
        try {
            $dateCondition = $this->buildDateCondition('created_at', $params['date_from'], $params['date_to']);
            
            // إحصائيات عامة
            $summary = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_contacts,
                    COUNT(CASE WHEN is_active = 1 THEN 1 END) as active_contacts,
                    COUNT(CASE WHEN is_active = 0 THEN 1 END) as inactive_contacts,
                    COUNT(CASE WHEN is_blocked = 1 THEN 1 END) as blocked_contacts,
                    COUNT(DISTINCT group_name) as total_groups,
                    COUNT(CASE WHEN email IS NOT NULL AND email != '' THEN 1 END) as contacts_with_email,
                    COUNT(CASE WHEN company IS NOT NULL AND company != '' THEN 1 END) as contacts_with_company
                FROM contacts 
                WHERE $dateCondition
            ");
            
            // التوزيع حسب المجموعات
            $groupDistribution = $this->db->select("
                SELECT 
                    c.group_name,
                    cg.description as group_description,
                    COUNT(*) as contact_count,
                    COUNT(CASE WHEN c.is_active = 1 THEN 1 END) as active_count,
                    COUNT(CASE WHEN sm.contact_id IS NOT NULL THEN 1 END) as messaged_count,
                    MAX(c.created_at) as last_addition
                FROM contacts c
                LEFT JOIN contact_groups cg ON c.group_name = cg.group_name
                LEFT JOIN sent_messages sm ON c.id = sm.contact_id
                WHERE c.$dateCondition
                GROUP BY c.group_name
                ORDER BY contact_count DESC
            ");
            
            // اتجاه النمو
            $growthTrend = $this->db->select("
                SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as new_contacts,
                    COUNT(CASE WHEN is_active = 1 THEN 1 END) as active_new_contacts
                FROM contacts 
                WHERE $dateCondition
                GROUP BY DATE(created_at)
                ORDER BY date ASC
            ");
            
            // أكثر جهات الاتصال تفاعلاً
            $mostActive = $this->db->select("
                SELECT 
                    c.name,
                    c.phone,
                    c.group_name,
                    c.interaction_count,
                    COUNT(sm.id) as messages_sent,
                    COUNT(im.id) as messages_received,
                    MAX(c.last_interaction) as last_interaction_date
                FROM contacts c
                LEFT JOIN sent_messages sm ON c.id = sm.contact_id
                LEFT JOIN incoming_messages im ON c.id = im.contact_id
                WHERE c.$dateCondition
                GROUP BY c.id
                ORDER BY c.interaction_count DESC
                LIMIT 10
            ");
            
            // إحصائيات الشركات
            $companyStats = $this->db->select("
                SELECT 
                    company,
                    COUNT(*) as contact_count,
                    COUNT(CASE WHEN is_active = 1 THEN 1 END) as active_count
                FROM contacts 
                WHERE $dateCondition AND company IS NOT NULL AND company != ''
                GROUP BY company
                ORDER BY contact_count DESC
                LIMIT 10
            ");
            
            // معدل التفاعل الشهري
            $monthlyEngagement = $this->db->select("
                SELECT 
                    YEAR(c.created_at) as year,
                    MONTH(c.created_at) as month,
                    COUNT(c.id) as new_contacts,
                    AVG(c.interaction_count) as avg_interactions,
                    COUNT(CASE WHEN c.last_interaction >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 END) as recently_active
                FROM contacts c
                WHERE c.$dateCondition
                GROUP BY YEAR(c.created_at), MONTH(c.created_at)
                ORDER BY year DESC, month DESC
            ");
            
            // إنشاء المخططات
            $charts = [
                [
                    'type' => 'pie',
                    'title' => 'توزيع جهات الاتصال حسب المجموعات',
                    'data' => array_map(function($item) {
                        return ['label' => $item['group_name'], 'value' => $item['contact_count']];
                    }, array_slice($groupDistribution, 0, 8))
                ],
                [
                    'type' => 'line',
                    'title' => 'اتجاه نمو جهات الاتصال',
                    'data' => $growthTrend,
                    'x_axis' => 'date',
                    'y_axis' => 'new_contacts'
                ],
                [
                    'type' => 'bar',
                    'title' => 'أكثر الشركات تمثيلاً',
                    'data' => array_slice($companyStats, 0, 10),
                    'x_axis' => 'company',
                    'y_axis' => 'contact_count'
                ]
            ];
            
            return [
                'success' => true,
                'data' => [
                    'group_distribution' => $groupDistribution,
                    'growth_trend' => $growthTrend,
                    'most_active' => $mostActive,
                    'company_stats' => $companyStats,
                    'monthly_engagement' => $monthlyEngagement
                ],
                'summary' => $summary,
                'charts' => $charts
            ];
            
        } catch (Exception $e) {
            $this->logError('Contacts report error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to generate contacts report'
            ];
        }
    }
    
    /**
     * تقرير الأداء
     */
    private function generatePerformanceReport($params) {
        try {
            $dateCondition = $this->buildDateCondition('created_at', $params['date_from'], $params['date_to']);
            
            // مؤشرات الأداء الرئيسية (KPIs)
            $kpis = $this->calculateKPIs($params['date_from'], $params['date_to']);
            
            // مقارنة الأداء بالفترة السابقة
            $previousPeriod = $this->calculatePreviousPeriod($params['date_from'], $params['date_to']);
            $previousKpis = $this->calculateKPIs($previousPeriod['from'], $previousPeriod['to']);
            
            // حساب التحسن/التراجع
            $performance_comparison = $this->comparePerformance($kpis, $previousKpis);
            
            // الأداء اليومي
            $dailyPerformance = $this->getDailyPerformance($params['date_from'], $params['date_to']);
            
            // أفضل وأسوأ الأيام أداءً
            $bestDays = $this->getBestPerformingDays($dailyPerformance, 5);
            $worstDays = $this->getWorstPerformingDays($dailyPerformance, 5);
            
            // تحليل الاتجاهات
            $trends = $this->analyzeTrends($dailyPerformance);
            
            // توصيات التحسين
            $recommendations = $this->generateRecommendations($kpis, $trends);
            
            $charts = [
                [
                    'type' => 'line',
                    'title' => 'اتجاه الأداء اليومي',
                    'data' => $dailyPerformance,
                    'x_axis' => 'date',
                    'y_axis' => ['success_rate', 'delivery_rate', 'read_rate']
                ],
                [
                    'type' => 'bar',
                    'title' => 'مقارنة المؤشرات الرئيسية',
                    'data' => [
                        ['metric' => 'معدل النجاح', 'current' => $kpis['success_rate'], 'previous' => $previousKpis['success_rate']],
                        ['metric' => 'معدل التسليم', 'current' => $kpis['delivery_rate'], 'previous' => $previousKpis['delivery_rate']],
                        ['metric' => 'معدل القراءة', 'current' => $kpis['read_rate'], 'previous' => $previousKpis['read_rate']]
                    ],
                    'x_axis' => 'metric',
                    'y_axis' => ['current', 'previous']
                ]
            ];
            
            return [
                'success' => true,
                'data' => [
                    'kpis' => $kpis,
                    'performance_comparison' => $performance_comparison,
                    'daily_performance' => $dailyPerformance,
                    'best_days' => $bestDays,
                    'worst_days' => $worstDays,
                    'trends' => $trends,
                    'recommendations' => $recommendations
                ],
                'summary' => array_merge($kpis, ['comparison_period' => $previousPeriod]),
                'charts' => $charts
            ];
            
        } catch (Exception $e) {
            $this->logError('Performance report error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to generate performance report'
            ];
        }
    }
    
    /**
     * إنشاء التقرير حسب النوع
     */
    private function createReportByType($reportType, $params) {
        switch ($reportType) {
            case 'messages':
                return $this->generateMessagesReport($params);
                
            case 'campaigns':
                return $this->generateCampaignsReport($params);
                
            case 'contacts':
                return $this->generateContactsReport($params);
                
            case 'performance':
                return $this->generatePerformanceReport($params);
                
            case 'analytics':
                return $this->generateAnalyticsReport($params);
                
            case 'financial':
                return $this->generateFinancialReport($params);
                
            case 'usage':
                return $this->generateUsageReport($params);
                
            case 'custom':
                return $this->generateCustomReport($params);
                
            default:
                return [
                    'success' => false,
                    'message' => 'Unknown report type'
                ];
        }
    }
    
    /**
     * معالجة المعاملات
     */
    private function processParameters($parameters) {
        $defaults = [
            'date_from' => date('Y-m-d', strtotime('-30 days')),
            'date_to' => date('Y-m-d'),
            'timezone' => $this->defaultTimeZone,
            'include_charts' => true,
            'include_insights' => true,
            'save_report' => false,
            'export_format' => null,
            'group_by' => 'day',
            'filters' => []
        ];
        
        return array_merge($defaults, $parameters);
    }
    
    /**
     * التحقق من صحة المعاملات
     */
    private function validateParameters($params) {
        $errors = [];
        
        // التحقق من التواريخ
        if (!strtotime($params['date_from'])) {
            $errors[] = 'Invalid date_from format';
        }
        
        if (!strtotime($params['date_to'])) {
            $errors[] = 'Invalid date_to format';
        }
        
        if (strtotime($params['date_from']) > strtotime($params['date_to'])) {
            $errors[] = 'date_from cannot be after date_to';
        }
        
        // التحقق من تنسيق التصدير
        if (!empty($params['export_format']) && !in_array($params['export_format'], $this->exportFormats)) {
            $errors[] = 'Invalid export format. Allowed: ' . implode(', ', $this->exportFormats);
        }
        
        return [
            'valid' => empty($errors),
            'message' => empty($errors) ? 'Valid' : implode(', ', $errors),
            'errors' => $errors
        ];
    }
    
    /**
     * بناء شرط التاريخ
     */
    private function buildDateCondition($dateField, $dateFrom, $dateTo) {
        return "$dateField BETWEEN '$dateFrom 00:00:00' AND '$dateTo 23:59:59'";
    }
    
    /**
     * إنشاء الرؤى والتحليلات
     */
    private function generateInsights($data, $reportType) {
        $insights = [];
        
        switch ($reportType) {
            case 'messages':
                if (isset($data['daily_trend']) && !empty($data['daily_trend'])) {
                    $totalDays = count($data['daily_trend']);
                    $avgDailyMessages = array_sum(array_column($data['daily_trend'], 'total')) / $totalDays;
                    
                    $insights[] = [
                        'type' => 'trend',
                        'title' => 'اتجاه الرسائل اليومية',
                        'description' => "متوسط الرسائل اليومية: " . round($avgDailyMessages, 0) . " رسالة",
                        'icon' => 'trending-up'
                    ];
                    
                    // البحث عن أفضل يوم
                    $bestDay = max($data['daily_trend']);
                    $insights[] = [
                        'type' => 'highlight',
                        'title' => 'أفضل يوم',
                        'description' => "أعلى نشاط في {$bestDay['date']} بـ {$bestDay['total']} رسالة",
                        'icon' => 'star'
                    ];
                }
                break;
                
            case 'campaigns':
                // رؤى خاصة بالحملات
                break;
                
            case 'contacts':
                // رؤى خاصة بجهات الاتصال
                break;
        }
        
        return $insights;
    }
    
    /**
     * حفظ التقرير
     */
    private function saveReport($report) {
        try {
            return $this->db->insert("
                INSERT INTO saved_reports 
                (type, title, data, parameters, created_at) 
                VALUES (?, ?, ?, ?, NOW())
            ", [
                $report['report_info']['type'],
                $report['report_info']['title'],
                json_encode($report),
                json_encode($report['report_info']['parameters'])
            ]);
        } catch (Exception $e) {
            $this->logError('Save report error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * تصدير التقرير
     */
    private function exportReport($report, $format) {
        try {
            $fileName = 'report_' . $report['report_info']['type'] . '_' . date('Y-m-d_H-i-s');
            
            switch ($format) {
                case 'pdf':
                    return $this->exportToPDF($report, $fileName);
                case 'excel':
                    return $this->exportToExcel($report, $fileName);
                case 'csv':
                    return $this->exportToCSV($report, $fileName);
                case 'json':
                    return $this->exportToJSON($report, $fileName);
                case 'html':
                    return $this->exportToHTML($report, $fileName);
                default:
                    return ['success' => false, 'message' => 'Unsupported export format'];
            }
        } catch (Exception $e) {
            $this->logError('Export report error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Export failed'];
        }
    }
    
    // ===== دوال مساعدة إضافية =====
    
    private function calculateKPIs($dateFrom, $dateTo) {
        $dateCondition = $this->buildDateCondition('sent_at', $dateFrom, $dateTo);
        
        return $this->db->selectOne("
            SELECT 
                COUNT(*) as total_messages,
                COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_messages,
                COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered_messages,
                COUNT(CASE WHEN status = 'read' THEN 1 END) as read_messages,
                COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_messages,
                CASE 
                    WHEN COUNT(*) > 0 THEN ROUND((COUNT(CASE WHEN status = 'sent' THEN 1 END) / COUNT(*)) * 100, 2)
                    ELSE 0 
                END as success_rate,
                CASE 
                    WHEN COUNT(CASE WHEN status = 'sent' THEN 1 END) > 0 THEN ROUND((COUNT(CASE WHEN status = 'delivered' THEN 1 END) / COUNT(CASE WHEN status = 'sent' THEN 1 END)) * 100, 2)
                    ELSE 0 
                END as delivery_rate,
                CASE 
                    WHEN COUNT(CASE WHEN status = 'delivered' THEN 1 END) > 0 THEN ROUND((COUNT(CASE WHEN status = 'read' THEN 1 END) / COUNT(CASE WHEN status = 'delivered' THEN 1 END)) * 100, 2)
                    ELSE 0 
                END as read_rate
            FROM sent_messages 
            WHERE $dateCondition
        ");
    }
    
    private function calculatePreviousPeriod($dateFrom, $dateTo) {
        $fromTimestamp = strtotime($dateFrom);
        $toTimestamp = strtotime($dateTo);
        $periodLength = $toTimestamp - $fromTimestamp;
        
        return [
            'from' => date('Y-m-d', $fromTimestamp - $periodLength),
            'to' => date('Y-m-d', $fromTimestamp - 1)
        ];
    }
    
    private function comparePerformance($current, $previous) {
        $comparison = [];
        
        foreach ($current as $key => $value) {
            if (isset($previous[$key]) && is_numeric($value) && is_numeric($previous[$key])) {
                $change = $value - $previous[$key];
                $changePercent = $previous[$key] != 0 ? round(($change / $previous[$key]) * 100, 2) : 0;
                
                $comparison[$key] = [
                    'current' => $value,
                    'previous' => $previous[$key],
                    'change' => $change,
                    'change_percent' => $changePercent,
                    'trend' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'stable')
                ];
            }
        }
        
        return $comparison;
    }
    
    private function getDailyPerformance($dateFrom, $dateTo) {
        $dateCondition = $this->buildDateCondition('sent_at', $dateFrom, $dateTo);
        
        return $this->db->select("
            SELECT 
                DATE(sent_at) as date,
                COUNT(*) as total_messages,
                COUNT(CASE WHEN status = 'sent' THEN 1 END) as sent_messages,
                COUNT(CASE WHEN status = 'delivered' THEN 1 END) as delivered_messages,
                COUNT(CASE WHEN status = 'read' THEN 1 END) as read_messages,
                ROUND(AVG(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) * 100, 2) as success_rate,
                ROUND(AVG(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) * 100, 2) as delivery_rate,
                ROUND(AVG(CASE WHEN status = 'read' THEN 1 ELSE 0 END) * 100, 2) as read_rate
            FROM sent_messages 
            WHERE $dateCondition
            GROUP BY DATE(sent_at)
            ORDER BY date ASC
        ");
    }
    
    private function getBestPerformingDays($dailyData, $limit) {
        usort($dailyData, function($a, $b) {
            return $b['success_rate'] <=> $a['success_rate'];
        });
        
        return array_slice($dailyData, 0, $limit);
    }
    
    private function getWorstPerformingDays($dailyData, $limit) {
        usort($dailyData, function($a, $b) {
            return $a['success_rate'] <=> $b['success_rate'];
        });
        
        return array_slice($dailyData, 0, $limit);
    }
    
    private function analyzeTrends($dailyData) {
        if (count($dailyData) < 2) {
            return ['trend' => 'insufficient_data'];
        }
        
        $successRates = array_column($dailyData, 'success_rate');
        $firstHalf = array_slice($successRates, 0, ceil(count($successRates) / 2));
        $secondHalf = array_slice($successRates, floor(count($successRates) / 2));
        
        $firstAvg = array_sum($firstHalf) / count($firstHalf);
        $secondAvg = array_sum($secondHalf) / count($secondHalf);
        
        $trendDirection = $secondAvg > $firstAvg ? 'improving' : ($secondAvg < $firstAvg ? 'declining' : 'stable');
        $trendStrength = abs($secondAvg - $firstAvg) > 5 ? 'strong' : 'weak';
        
        return [
            'trend' => $trendDirection,
            'strength' => $trendStrength,
            'first_half_avg' => round($firstAvg, 2),
            'second_half_avg' => round($secondAvg, 2),
            'change' => round($secondAvg - $firstAvg, 2)
        ];
    }
    
    private function generateRecommendations($kpis, $trends) {
        $recommendations = [];
        
        if ($kpis['success_rate'] < 80) {
            $recommendations[] = [
                'priority' => 'high',
                'title' => 'تحسين معدل نجاح الرسائل',
                'description' => 'معدل النجاح الحالي ' . $kpis['success_rate'] . '% يحتاج تحسين',
                'action' => 'فحص جودة أرقام الهواتف وأوقات الإرسال'
            ];
        }
        
        if ($kpis['delivery_rate'] < 90) {
            $recommendations[] = [
                'priority' => 'medium',
                'title' => 'تحسين معدل التسليم',
                'description' => 'معدل التسليم ' . $kpis['delivery_rate'] . '% يمكن تحسينه',
                'action' => 'تحسين محتوى الرسائل وتجنب الكلمات المحظورة'
            ];
        }
        
        if ($trends['trend'] === 'declining') {
            $recommendations[] = [
                'priority' => 'high',
                'title' => 'معالجة الاتجاه السلبي',
                'description' => 'الأداء في تراجع مستمر',
                'action' => 'مراجعة استراتيجية الرسائل والتوقيتات'
            ];
        }
        
        return $recommendations;
    }
    
    private function exportToJSON($report, $fileName) {
        $filePath = TEMP_DIR . $fileName . '.json';
        $success = file_put_contents($filePath, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        return [
            'success' => $success !== false,
            'file_path' => $filePath,
            'download_url' => APP_URL . '/temp/' . $fileName . '.json'
        ];
    }
    
    private function exportToCSV($report, $fileName) {
        // تنفيذ مبسط لتصدير CSV
        return ['success' => false, 'message' => 'CSV export not implemented yet'];
    }
    
    private function exportToPDF($report, $fileName) {
        // تنفيذ مبسط لتصدير PDF
        return ['success' => false, 'message' => 'PDF export not implemented yet'];
    }
    
    private function exportToExcel($report, $fileName) {
        // تنفيذ مبسط لتصدير Excel
        return ['success' => false, 'message' => 'Excel export not implemented yet'];
    }
    
    private function exportToHTML($report, $fileName) {
        // تنفيذ مبسط لتصدير HTML
        return ['success' => false, 'message' => 'HTML export not implemented yet'];
    }
    
    // دوال إضافية للتقارير الأخرى
    private function generateAnalyticsReport($params) {
        return ['success' => false, 'message' => 'Analytics report not implemented yet'];
    }
    
    private function generateFinancialReport($params) {
        return ['success' => false, 'message' => 'Financial report not implemented yet'];
    }
    
    private function generateUsageReport($params) {
        return ['success' => false, 'message' => 'Usage report not implemented yet'];
    }
    
    private function generateCustomReport($params) {
        return ['success' => false, 'message' => 'Custom report not implemented yet'];
    }
    
    /**
     * تسجيل النشاط
     */
    private function logActivity($action, $description) {
        if (!$this->db) return;
        
        try {
            $this->db->execute("
                INSERT INTO activity_log 
                (action, description, resource_type, ip_address, user_agent, created_at) 
                VALUES (?, ?, 'report', ?, ?, NOW())
            ", [
                $action,
                $description,
                getRealIP(),
                $_SERVER['HTTP_USER_AGENT'] ?? 'ReportGenerator'
            ]);
        } catch (Exception $e) {
            // تجاهل أخطاء التسجيل
        }
    }
    
    /**
     * تسجيل الأخطاء
     */
    private function logError($message) {
        if (function_exists('logError')) {
            logError($message, 'reports');
        } else {
            error_log('[ReportGenerator] ' . $message);
        }
    }
}
?>