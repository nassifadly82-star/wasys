<?php
/**
 * =====================================================
 * WaSys - File Manager
 * =====================================================
 * مدير الملفات والمرفقات المتقدم مع الأمان الشامل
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
 * فئة إدارة الملفات المتقدمة
 */
class FileManager {
    private $db;
    private $uploadDir;
    private $allowedTypes;
    private $maxSizes;
    private $securityLevels;
    private $imageFormats;
    private $documentFormats;
    private $audioFormats;
    private $videoFormats;
    
    /**
     * إنشاء مدير الملفات
     */
    public function __construct($database = null) {
        global $pdo;
        $this->db = $database ?: $pdo;
        $this->uploadDir = UPLOAD_DIR;
        
        // إعداد أنواع الملفات المسموحة
        $this->imageFormats = ALLOWED_IMAGE_TYPES;
        $this->documentFormats = ALLOWED_DOCUMENT_TYPES;
        $this->audioFormats = ALLOWED_AUDIO_TYPES;
        $this->videoFormats = ALLOWED_VIDEO_TYPES;
        
        $this->allowedTypes = array_merge(
            $this->imageFormats,
            $this->documentFormats,
            $this->audioFormats,
            $this->videoFormats
        );
        
        // إعداد الحدود القصوى لأحجام الملفات
        $this->maxSizes = [
            'image' => MAX_IMAGE_SIZE,
            'document' => MAX_DOCUMENT_SIZE,
            'audio' => MAX_AUDIO_SIZE,
            'video' => MAX_VIDEO_SIZE,
            'default' => MAX_FILE_SIZE
        ];
        
        // مستويات الأمان
        $this->securityLevels = ['low', 'medium', 'high', 'strict'];
        
        $this->initializeDirectories();
        
        if (!$this->db) {
            throw new Exception('Database connection required for FileManager');
        }
    }
    
    /**
     * رفع ملف جديد
     */
    public function uploadFile($fileData, $options = []) {
        try {
            // التحقق من بيانات الملف
            $validation = $this->validateFileUpload($fileData, $options);
            if (!$validation['valid']) {
                return [
                    'success' => false,
                    'message' => $validation['message'],
                    'errors' => $validation['errors']
                ];
            }
            
            $fileInfo = $validation['file_info'];
            $securityLevel = $options['security_level'] ?? 'medium';
            
            // إجراء فحوصات الأمان
            $securityCheck = $this->performSecurityChecks($fileData['tmp_name'], $fileInfo, $securityLevel);
            if (!$securityCheck['safe']) {
                return [
                    'success' => false,
                    'message' => 'File failed security checks',
                    'security_issues' => $securityCheck['issues']
                ];
            }
            
            // إنشاء اسم ملف آمن وفريد
            $safeFileName = $this->generateSafeFileName($fileInfo);
            $targetDir = $this->getTargetDirectory($fileInfo['category']);
            $targetPath = $targetDir . $safeFileName;
            
            // رفع الملف
            if (!move_uploaded_file($fileData['tmp_name'], $targetPath)) {
                return [
                    'success' => false,
                    'message' => 'Failed to move uploaded file'
                ];
            }
            
            // معالجة الملف حسب النوع
            $processingResult = $this->processUploadedFile($targetPath, $fileInfo);
            
            // حفظ معلومات الملف في قاعدة البيانات
            $fileId = $this->saveFileRecord($safeFileName, $targetPath, $fileInfo, $options, $processingResult);
            
            if ($fileId) {
                // تسجيل النشاط
                $this->logActivity('file_uploaded', "تم رفع ملف: {$fileInfo['original_name']}", $fileId);
                
                return [
                    'success' => true,
                    'message' => 'File uploaded successfully',
                    'file_id' => $fileId,
                    'file_info' => array_merge($fileInfo, [
                        'id' => $fileId,
                        'file_name' => $safeFileName,
                        'file_path' => $targetPath,
                        'url' => $this->getFileUrl($safeFileName, $fileInfo['category']),
                        'processing_result' => $processingResult
                    ])
                ];
            } else {
                // حذف الملف في حالة فشل حفظ البيانات
                if (file_exists($targetPath)) {
                    unlink($targetPath);
                }
                
                return [
                    'success' => false,
                    'message' => 'Failed to save file information'
                ];
            }
            
        } catch (Exception $e) {
            $this->logError('Upload file error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error during file upload'
            ];
        }
    }
    
    /**
     * حذف ملف
     */
    public function deleteFile($fileId, $permanent = false) {
        try {
            // الحصول على معلومات الملف
            $file = $this->getFileById($fileId);
            if (!$file) {
                return [
                    'success' => false,
                    'message' => 'File not found'
                ];
            }
            
            if ($permanent) {
                // حذف نهائي
                $this->db->beginTransaction();
                
                // حذف الملف الفعلي
                if (file_exists($file['file_path'])) {
                    unlink($file['file_path']);
                }
                
                // حذف الصورة المصغرة إن وجدت
                if (!empty($file['thumbnail_path']) && file_exists($file['thumbnail_path'])) {
                    unlink($file['thumbnail_path']);
                }
                
                // حذف السجل من قاعدة البيانات
                $deleted = $this->db->execute("DELETE FROM message_attachments WHERE id = ?", [$fileId]);
                
                $this->db->commit();
                
                $this->logActivity('file_permanently_deleted', "تم حذف ملف نهائياً: {$file['original_name']}", $fileId);
                
            } else {
                // حذف مؤقت - نقل إلى سلة المحذوفات
                $deleted = $this->moveToTrash($fileId);
                
                $this->logActivity('file_deleted', "تم حذف ملف: {$file['original_name']}", $fileId);
            }
            
            if ($deleted) {
                return [
                    'success' => true,
                    'message' => $permanent ? 'File permanently deleted' : 'File moved to trash',
                    'deleted_file' => [
                        'id' => $fileId,
                        'name' => $file['original_name'],
                        'size' => $file['file_size']
                    ]
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'Failed to delete file'
                ];
            }
            
        } catch (Exception $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollback();
            }
            
            $this->logError('Delete file error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error while deleting file'
            ];
        }
    }
    
    /**
     * الحصول على ملف بالمعرف
     */
    public function getFileById($fileId) {
        try {
            $file = $this->db->selectOne("
                SELECT 
                    *,
                    CASE 
                        WHEN file_type IN ('" . implode("','", $this->imageFormats) . "') THEN 'image'
                        WHEN file_type IN ('" . implode("','", $this->documentFormats) . "') THEN 'document'
                        WHEN file_type IN ('" . implode("','", $this->audioFormats) . "') THEN 'audio'
                        WHEN file_type IN ('" . implode("','", $this->videoFormats) . "') THEN 'video'
                        ELSE 'other'
                    END as category
                FROM message_attachments 
                WHERE id = ?
            ", [$fileId]);
            
            if ($file) {
                // إضافة معلومات إضافية
                $file['url'] = $this->getFileUrl($file['file_name'], $file['category']);
                $file['download_url'] = $this->getDownloadUrl($fileId);
                $file['thumbnail_url'] = !empty($file['thumbnail_path']) ? $this->getThumbnailUrl($file['file_name']) : null;
                $file['metadata'] = json_decode($file['metadata'], true) ?: [];
                
                // تحويل البيانات الرقمية
                $file['file_size'] = (int)$file['file_size'];
                $file['width'] = $file['width'] ? (int)$file['width'] : null;
                $file['height'] = $file['height'] ? (int)$file['height'] : null;
                $file['duration'] = $file['duration'] ? (int)$file['duration'] : null;
                $file['is_processed'] = (bool)$file['is_processed'];
                
                // معلومات الحجم المقروءة
                $file['size_formatted'] = $this->formatFileSize($file['file_size']);
                
                // معلومات الأمان
                $file['is_safe'] = $this->isFileSafe($file);
            }
            
            return $file;
            
        } catch (Exception $e) {
            $this->logError('Get file by ID error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * البحث في الملفات
     */
    public function searchFiles($filters = [], $pagination = []) {
        try {
            $page = max(1, $pagination['page'] ?? 1);
            $limit = min(100, max(10, $pagination['limit'] ?? 20));
            $offset = ($page - 1) * $limit;
            
            // بناء شروط البحث
            $whereConditions = [];
            $params = [];
            
            // فلتر بنوع الملف
            if (!empty($filters['file_type'])) {
                $whereConditions[] = "file_type = ?";
                $params[] = $filters['file_type'];
            }
            
            // فلتر بفئة الملف
            if (!empty($filters['category'])) {
                $categoryTypes = $this->getCategoryTypes($filters['category']);
                if (!empty($categoryTypes)) {
                    $placeholders = implode(',', array_fill(0, count($categoryTypes), '?'));
                    $whereConditions[] = "file_type IN ($placeholders)";
                    $params = array_merge($params, $categoryTypes);
                }
            }
            
            // فلتر بحجم الملف
            if (!empty($filters['min_size'])) {
                $whereConditions[] = "file_size >= ?";
                $params[] = (int)$filters['min_size'];
            }
            
            if (!empty($filters['max_size'])) {
                $whereConditions[] = "file_size <= ?";
                $params[] = (int)$filters['max_size'];
            }
            
            // فلتر بالتاريخ
            if (!empty($filters['uploaded_from'])) {
                $whereConditions[] = "DATE(created_at) >= ?";
                $params[] = $filters['uploaded_from'];
            }
            
            if (!empty($filters['uploaded_to'])) {
                $whereConditions[] = "DATE(created_at) <= ?";
                $params[] = $filters['uploaded_to'];
            }
            
            // البحث النصي
            if (!empty($filters['search'])) {
                $searchTerm = '%' . $filters['search'] . '%';
                $whereConditions[] = "(original_name LIKE ? OR file_name LIKE ?)";
                $params = array_merge($params, [$searchTerm, $searchTerm]);
            }
            
            $whereClause = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';
            
            // ترتيب النتائج
            $sort = $filters['sort'] ?? 'created_at';
            $order = strtoupper($filters['order'] ?? 'DESC');
            
            $allowedSorts = ['original_name', 'file_size', 'created_at', 'file_type'];
            $sort = in_array($sort, $allowedSorts) ? $sort : 'created_at';
            $order = in_array($order, ['ASC', 'DESC']) ? $order : 'DESC';
            
            // حساب العدد الإجمالي
            $countSql = "SELECT COUNT(*) as total FROM message_attachments $whereClause";
            $totalCount = $this->db->selectOne($countSql, $params)['total'];
            
            // الحصول على النتائج
            $sql = "
                SELECT 
                    *,
                    CASE 
                        WHEN file_type IN ('" . implode("','", $this->imageFormats) . "') THEN 'image'
                        WHEN file_type IN ('" . implode("','", $this->documentFormats) . "') THEN 'document'
                        WHEN file_type IN ('" . implode("','", $this->audioFormats) . "') THEN 'audio'
                        WHEN file_type IN ('" . implode("','", $this->videoFormats) . "') THEN 'video'
                        ELSE 'other'
                    END as category
                FROM message_attachments
                $whereClause
                ORDER BY $sort $order
                LIMIT $limit OFFSET $offset
            ";
            
            $files = $this->db->select($sql, $params);
            
            // تنسيق البيانات
            foreach ($files as &$file) {
                $file['url'] = $this->getFileUrl($file['file_name'], $file['category']);
                $file['thumbnail_url'] = !empty($file['thumbnail_path']) ? $this->getThumbnailUrl($file['file_name']) : null;
                $file['metadata'] = json_decode($file['metadata'], true) ?: [];
                $file['file_size'] = (int)$file['file_size'];
                $file['size_formatted'] = $this->formatFileSize($file['file_size']);
                $file['is_processed'] = (bool)$file['is_processed'];
            }
            
            return [
                'success' => true,
                'files' => $files,
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => (int)$totalCount,
                    'total_pages' => ceil($totalCount / $limit),
                    'has_next' => $page * $limit < $totalCount,
                    'has_prev' => $page > 1
                ],
                'search_info' => [
                    'filters' => $filters,
                    'results_count' => count($files)
                ]
            ];
            
        } catch (Exception $e) {
            $this->logError('Search files error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Search failed',
                'files' => [],
                'pagination' => null
            ];
        }
    }
    
    /**
     * تحسين الصور
     */
    public function optimizeImage($fileId, $options = []) {
        try {
            $file = $this->getFileById($fileId);
            if (!$file || !in_array($file['file_type'], $this->imageFormats)) {
                return [
                    'success' => false,
                    'message' => 'File not found or not an image'
                ];
            }
            
            if (!file_exists($file['file_path'])) {
                return [
                    'success' => false,
                    'message' => 'Original file not found on disk'
                ];
            }
            
            $quality = $options['quality'] ?? 85;
            $maxWidth = $options['max_width'] ?? 1920;
            $maxHeight = $options['max_height'] ?? 1080;
            
            $optimized = $this->processImageOptimization($file['file_path'], $quality, $maxWidth, $maxHeight);
            
            if ($optimized['success']) {
                // تحديث معلومات الملف
                $this->db->execute("
                    UPDATE message_attachments 
                    SET file_size = ?, width = ?, height = ?, metadata = ?, is_processed = 1
                    WHERE id = ?
                ", [
                    $optimized['new_size'],
                    $optimized['new_width'],
                    $optimized['new_height'],
                    json_encode(array_merge($file['metadata'], ['optimized' => true, 'optimization_date' => date('Y-m-d H:i:s')])),
                    $fileId
                ]);
                
                $this->logActivity('image_optimized', "تم تحسين صورة: {$file['original_name']}", $fileId);
                
                return [
                    'success' => true,
                    'message' => 'Image optimized successfully',
                    'original_size' => $file['file_size'],
                    'new_size' => $optimized['new_size'],
                    'size_reduction' => $file['file_size'] - $optimized['new_size'],
                    'reduction_percentage' => round((($file['file_size'] - $optimized['new_size']) / $file['file_size']) * 100, 1)
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'Failed to optimize image: ' . $optimized['error']
                ];
            }
            
        } catch (Exception $e) {
            $this->logError('Optimize image error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error during image optimization'
            ];
        }
    }
    
    /**
     * إنشاء صورة مصغرة
     */
    public function generateThumbnail($fileId, $size = 150) {
        try {
            $file = $this->getFileById($fileId);
            if (!$file || !in_array($file['file_type'], $this->imageFormats)) {
                return [
                    'success' => false,
                    'message' => 'File not found or not an image'
                ];
            }
            
            if (!file_exists($file['file_path'])) {
                return [
                    'success' => false,
                    'message' => 'Original file not found'
                ];
            }
            
            $thumbnailPath = $this->generateThumbnailPath($file['file_name']);
            $thumbnail = $this->createThumbnail($file['file_path'], $thumbnailPath, $size);
            
            if ($thumbnail['success']) {
                // تحديث مسار الصورة المصغرة
                $this->db->execute("
                    UPDATE message_attachments 
                    SET thumbnail_path = ? 
                    WHERE id = ?
                ", [$thumbnailPath, $fileId]);
                
                return [
                    'success' => true,
                    'message' => 'Thumbnail generated successfully',
                    'thumbnail_path' => $thumbnailPath,
                    'thumbnail_url' => $this->getThumbnailUrl($file['file_name'])
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'Failed to generate thumbnail: ' . $thumbnail['error']
                ];
            }
            
        } catch (Exception $e) {
            $this->logError('Generate thumbnail error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'System error during thumbnail generation'
            ];
        }
    }
    
    /**
     * تنظيف الملفات القديمة
     */
    public function cleanupOldFiles($days = 30) {
        try {
            $results = [
                'cleaned_files' => 0,
                'freed_space' => 0,
                'errors' => []
            ];
            
            // الحصول على الملفات القديمة
            $oldFiles = $this->db->select("
                SELECT id, file_path, thumbnail_path, file_size, original_name
                FROM message_attachments 
                WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
                AND (message_id IS NULL OR message_id IN (
                    SELECT id FROM sent_messages WHERE is_deleted = 1
                ))
            ", [$days]);
            
            foreach ($oldFiles as $file) {
                try {
                    // حذف الملف الفعلي
                    if (file_exists($file['file_path'])) {
                        if (unlink($file['file_path'])) {
                            $results['freed_space'] += $file['file_size'];
                        }
                    }
                    
                    // حذف الصورة المصغرة
                    if (!empty($file['thumbnail_path']) && file_exists($file['thumbnail_path'])) {
                        unlink($file['thumbnail_path']);
                    }
                    
                    // حذف السجل من قاعدة البيانات
                    $this->db->execute("DELETE FROM message_attachments WHERE id = ?", [$file['id']]);
                    
                    $results['cleaned_files']++;
                    
                } catch (Exception $e) {
                    $results['errors'][] = "Failed to delete file {$file['original_name']}: " . $e->getMessage();
                }
            }
            
            // تنظيف الملفات المؤقتة
            $tempFiles = glob(TEMP_DIR . '*');
            foreach ($tempFiles as $tempFile) {
                if (is_file($tempFile) && (time() - filemtime($tempFile)) > (24 * 3600)) { // أكثر من يوم
                    if (unlink($tempFile)) {
                        $results['freed_space'] += filesize($tempFile);
                    }
                }
            }
            
            $this->logActivity('files_cleanup', "تم تنظيف {$results['cleaned_files']} ملف وتوفير " . $this->formatFileSize($results['freed_space']));
            
            return [
                'success' => true,
                'message' => 'Cleanup completed successfully',
                'results' => $results
            ];
            
        } catch (Exception $e) {
            $this->logError('Cleanup files error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Cleanup failed'
            ];
        }
    }
    
    /**
     * إحصائيات الملفات
     */
    public function getFileStatistics() {
        try {
            // إحصائيات عامة
            $general = $this->db->selectOne("
                SELECT 
                    COUNT(*) as total_files,
                    SUM(file_size) as total_size,
                    AVG(file_size) as avg_size,
                    MIN(created_at) as oldest_file,
                    MAX(created_at) as newest_file
                FROM message_attachments
            ");
            
            // إحصائيات بحسب النوع
            $byType = $this->db->select("
                SELECT 
                    CASE 
                        WHEN file_type IN ('" . implode("','", $this->imageFormats) . "') THEN 'image'
                        WHEN file_type IN ('" . implode("','", $this->documentFormats) . "') THEN 'document'
                        WHEN file_type IN ('" . implode("','", $this->audioFormats) . "') THEN 'audio'
                        WHEN file_type IN ('" . implode("','", $this->videoFormats) . "') THEN 'video'
                        ELSE 'other'
                    END as category,
                    COUNT(*) as count,
                    SUM(file_size) as total_size,
                    AVG(file_size) as avg_size
                FROM message_attachments
                GROUP BY category
                ORDER BY count DESC
            ");
            
            // إحصائيات شهرية
            $monthly = $this->db->select("
                SELECT 
                    YEAR(created_at) as year,
                    MONTH(created_at) as month,
                    COUNT(*) as files_count,
                    SUM(file_size) as total_size
                FROM message_attachments
                WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
                GROUP BY YEAR(created_at), MONTH(created_at)
                ORDER BY year DESC, month DESC
            ");
            
            // أكبر الملفات
            $largestFiles = $this->db->select("
                SELECT original_name, file_size, file_type, created_at
                FROM message_attachments
                ORDER BY file_size DESC
                LIMIT 10
            ");
            
            // تنسيق البيانات
            $general['total_size_formatted'] = $this->formatFileSize($general['total_size']);
            $general['avg_size_formatted'] = $this->formatFileSize($general['avg_size']);
            
            foreach ($byType as &$type) {
                $type['total_size_formatted'] = $this->formatFileSize($type['total_size']);
                $type['avg_size_formatted'] = $this->formatFileSize($type['avg_size']);
            }
            
            foreach ($largestFiles as &$file) {
                $file['size_formatted'] = $this->formatFileSize($file['file_size']);
            }
            
            return [
                'success' => true,
                'statistics' => [
                    'general' => $general,
                    'by_type' => $byType,
                    'monthly_growth' => $monthly,
                    'largest_files' => $largestFiles
                ],
                'generated_at' => date('Y-m-d H:i:s')
            ];
            
        } catch (Exception $e) {
            $this->logError('Get file statistics error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to retrieve file statistics'
            ];
        }
    }
    
    // ===== دوال مساعدة خاصة =====
    
    /**
     * تهيئة المجلدات المطلوبة
     */
    private function initializeDirectories() {
        $directories = [
            $this->uploadDir,
            $this->uploadDir . 'images/',
            $this->uploadDir . 'documents/',
            $this->uploadDir . 'audio/',
            $this->uploadDir . 'video/',
            $this->uploadDir . 'thumbnails/',
            TEMP_DIR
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
     * التحقق من صحة رفع الملف
     */
    private function validateFileUpload($fileData, $options) {
        $errors = [];
        
        // التحقق من وجود بيانات الملف
        if (!isset($fileData['tmp_name']) || !is_uploaded_file($fileData['tmp_name'])) {
            $errors[] = 'Invalid file upload';
        }
        
        // التحقق من أخطاء الرفع
        if ($fileData['error'] !== UPLOAD_ERR_OK) {
            $errors[] = $this->getUploadErrorMessage($fileData['error']);
        }
        
        // معلومات الملف
        $fileInfo = [
            'original_name' => basename($fileData['name']),
            'size' => $fileData['size'],
            'type' => $fileData['type'],
            'tmp_name' => $fileData['tmp_name']
        ];
        
        // استخراج امتداد الملف
        $extension = strtolower(pathinfo($fileInfo['original_name'], PATHINFO_EXTENSION));
        $fileInfo['extension'] = $extension;
        
        // تحديد فئة الملف
        if (in_array($extension, $this->imageFormats)) {
            $fileInfo['category'] = 'image';
        } elseif (in_array($extension, $this->documentFormats)) {
            $fileInfo['category'] = 'document';
        } elseif (in_array($extension, $this->audioFormats)) {
            $fileInfo['category'] = 'audio';
        } elseif (in_array($extension, $this->videoFormats)) {
            $fileInfo['category'] = 'video';
        } else {
            $fileInfo['category'] = 'other';
        }
        
        // التحقق من نوع الملف المسموح
        if (!in_array($extension, $this->allowedTypes)) {
            $errors[] = "File type '$extension' is not allowed";
        }
        
        // التحقق من حجم الملف
        $maxSize = $this->maxSizes[$fileInfo['category']] ?? $this->maxSizes['default'];
        if ($fileInfo['size'] > $maxSize) {
            $errors[] = "File size exceeds maximum allowed size (" . $this->formatFileSize($maxSize) . ")";
        }
        
        // التحقق من اسم الملف
        if (strlen($fileInfo['original_name']) > 255) {
            $errors[] = "File name too long (max 255 characters)";
        }
        
        return [
            'valid' => empty($errors),
            'message' => empty($errors) ? 'Valid' : implode(', ', $errors),
            'errors' => $errors,
            'file_info' => $fileInfo
        ];
    }
    
    /**
     * إجراء فحوصات الأمان
     */
    private function performSecurityChecks($filePath, $fileInfo, $securityLevel) {
        $issues = [];
        
        // فحص MIME type الحقيقي
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $realMimeType = finfo_file($finfo, $filePath);
            finfo_close($finfo);
            
            $expectedMimes = $this->getExpectedMimeTypes($fileInfo['extension']);
            if (!in_array($realMimeType, $expectedMimes)) {
                $issues[] = "MIME type mismatch: expected " . implode('/', $expectedMimes) . ", got $realMimeType";
            }
        }
        
        // فحص محتوى الملف للبحث عن أكواد ضارة
        if (in_array($securityLevel, ['high', 'strict'])) {
            $content = file_get_contents($filePath, false, null, 0, 8192); // أول 8KB
            
            $dangerousPatterns = [
                '/<\?php/i',
                '/<script/i',
                '/eval\s*\(/i',
                '/exec\s*\(/i',
                '/shell_exec/i',
                '/system\s*\(/i',
                '/base64_decode/i'
            ];
            
            foreach ($dangerousPatterns as $pattern) {
                if (preg_match($pattern, $content)) {
                    $issues[] = "Suspicious content detected: $pattern";
                }
            }
        }
        
        // فحص رؤوس الملفات
        if ($securityLevel === 'strict') {
            $fileHeader = bin2hex(file_get_contents($filePath, false, null, 0, 16));
            if (!$this->validateFileHeader($fileHeader, $fileInfo['extension'])) {
                $issues[] = "Invalid file header for extension {$fileInfo['extension']}";
            }
        }
        
        return [
            'safe' => empty($issues),
            'issues' => $issues,
            'security_level' => $securityLevel
        ];
    }
    
    /**
     * إنشاء اسم ملف آمن وفريد
     */
    private function generateSafeFileName($fileInfo) {
        // تنظيف اسم الملف الأصلي
        $originalName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileInfo['original_name']);
        $originalName = trim($originalName, '._-');
        
        // إنشاء اسم فريد
        $timestamp = time();
        $random = bin2hex(random_bytes(8));
        $extension = $fileInfo['extension'];
        
        return "{$timestamp}_{$random}_{$originalName}";
    }
    
    /**
     * الحصول على مجلد الهدف
     */
    private function getTargetDirectory($category) {
        $subDirs = [
            'image' => 'images/',
            'document' => 'documents/',
            'audio' => 'audio/',
            'video' => 'video/',
            'other' => ''
        ];
        
        return $this->uploadDir . ($subDirs[$category] ?? '');
    }
    
    /**
     * معالجة الملف المرفوع حسب النوع
     */
    private function processUploadedFile($filePath, $fileInfo) {
        $result = [
            'processed' => true,
            'metadata' => []
        ];
        
        switch ($fileInfo['category']) {
            case 'image':
                $result = $this->processImage($filePath);
                break;
                
            case 'audio':
                $result = $this->processAudio($filePath);
                break;
                
            case 'video':
                $result = $this->processVideo($filePath);
                break;
                
            case 'document':
                $result = $this->processDocument($filePath);
                break;
        }
        
        return $result;
    }
    
    /**
     * معالجة الصور
     */
    private function processImage($imagePath) {
        $result = ['processed' => false, 'metadata' => []];
        
        try {
            $imageInfo = getimagesize($imagePath);
            if ($imageInfo) {
                $result['metadata'] = [
                    'width' => $imageInfo[0],
                    'height' => $imageInfo[1],
                    'type' => $imageInfo[2],
                    'mime' => $imageInfo['mime'],
                    'channels' => $imageInfo['channels'] ?? null,
                    'bits' => $imageInfo['bits'] ?? null
                ];
                
                // إنشاء صورة مصغرة تلقائياً
                $thumbnailPath = $this->generateThumbnailPath(basename($imagePath));
                $thumbnail = $this->createThumbnail($imagePath, $thumbnailPath, 150);
                
                if ($thumbnail['success']) {
                    $result['metadata']['thumbnail_created'] = true;
                    $result['metadata']['thumbnail_path'] = $thumbnailPath;
                }
                
                $result['processed'] = true;
            }
        } catch (Exception $e) {
            $result['metadata']['error'] = $e->getMessage();
        }
        
        return $result;
    }
    
    /**
     * إنشاء صورة مصغرة
     */
    private function createThumbnail($sourcePath, $thumbnailPath, $size) {
        try {
            $imageInfo = getimagesize($sourcePath);
            if (!$imageInfo) {
                return ['success' => false, 'error' => 'Invalid image'];
            }
            
            $originalWidth = $imageInfo[0];
            $originalHeight = $imageInfo[1];
            $imageType = $imageInfo[2];
            
            // حساب الأبعاد الجديدة
            if ($originalWidth > $originalHeight) {
                $newWidth = $size;
                $newHeight = ($originalHeight / $originalWidth) * $size;
            } else {
                $newHeight = $size;
                $newWidth = ($originalWidth / $originalHeight) * $size;
            }
            
            // إنشاء الصورة المصدر
            switch ($imageType) {
                case IMAGETYPE_JPEG:
                    $source = imagecreatefromjpeg($sourcePath);
                    break;
                case IMAGETYPE_PNG:
                    $source = imagecreatefrompng($sourcePath);
                    break;
                case IMAGETYPE_GIF:
                    $source = imagecreatefromgif($sourcePath);
                    break;
                case IMAGETYPE_WEBP:
                    $source = imagecreatefromwebp($sourcePath);
                    break;
                default:
                    return ['success' => false, 'error' => 'Unsupported image type'];
            }
            
            if (!$source) {
                return ['success' => false, 'error' => 'Failed to create source image'];
            }
            
            // إنشاء الصورة المصغرة
            $thumbnail = imagecreatetruecolor($newWidth, $newHeight);
            
            // الحفاظ على الشفافية للـ PNG
            if ($imageType === IMAGETYPE_PNG) {
                imagealphablending($thumbnail, false);
                imagesavealpha($thumbnail, true);
                $transparent = imagecolorallocatealpha($thumbnail, 255, 255, 255, 127);
                imagefill($thumbnail, 0, 0, $transparent);
            }
            
            // تغيير حجم الصورة
            imagecopyresampled($thumbnail, $source, 0, 0, 0, 0, $newWidth, $newHeight, $originalWidth, $originalHeight);
            
            // حفظ الصورة المصغرة
            $success = false;
            switch ($imageType) {
                case IMAGETYPE_JPEG:
                    $success = imagejpeg($thumbnail, $thumbnailPath, 85);
                    break;
                case IMAGETYPE_PNG:
                    $success = imagepng($thumbnail, $thumbnailPath);
                    break;
                case IMAGETYPE_GIF:
                    $success = imagegif($thumbnail, $thumbnailPath);
                    break;
                case IMAGETYPE_WEBP:
                    $success = imagewebp($thumbnail, $thumbnailPath, 85);
                    break;
            }
            
            // تنظيف الذاكرة
            imagedestroy($source);
            imagedestroy($thumbnail);
            
            return [
                'success' => $success,
                'width' => $newWidth,
                'height' => $newHeight
            ];
            
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * حفظ سجل الملف في قاعدة البيانات
     */
    private function saveFileRecord($fileName, $filePath, $fileInfo, $options, $processingResult) {
        try {
            return $this->db->insert("
                INSERT INTO message_attachments 
                (file_name, original_name, file_path, file_type, mime_type, file_size, file_hash, 
                 thumbnail_path, width, height, duration, is_processed, metadata, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ", [
                $fileName,
                $fileInfo['original_name'],
                $filePath,
                $fileInfo['extension'],
                $fileInfo['type'],
                $fileInfo['size'],
                hash_file('sha256', $filePath),
                $processingResult['metadata']['thumbnail_path'] ?? null,
                $processingResult['metadata']['width'] ?? null,
                $processingResult['metadata']['height'] ?? null,
                $processingResult['metadata']['duration'] ?? null,
                $processingResult['processed'] ? 1 : 0,
                json_encode($processingResult['metadata'])
            ]);
            
        } catch (Exception $e) {
            $this->logError('Save file record error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * الحصول على رابط الملف
     */
    private function getFileUrl($fileName, $category) {
        $subPath = $category === 'other' ? '' : $category . '/';
        return APP_URL . '/uploads/' . $subPath . $fileName;
    }
    
    /**
     * الحصول على رابط التحميل
     */
    private function getDownloadUrl($fileId) {
        return APP_URL . '/api/files.php?action=download&id=' . $fileId;
    }
    
    /**
     * الحصول على رابط الصورة المصغرة
     */
    private function getThumbnailUrl($fileName) {
        return APP_URL . '/uploads/thumbnails/thumb_' . $fileName;
    }
    
    /**
     * إنشاء مسار الصورة المصغرة
     */
    private function generateThumbnailPath($fileName) {
        return $this->uploadDir . 'thumbnails/thumb_' . $fileName;
    }
    
    /**
     * تنسيق حجم الملف
     */
    private function formatFileSize($size) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $unit = 0;
        
        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }
        
        return round($size, 2) . ' ' . $units[$unit];
    }
    
    /**
     * تسجيل النشاط
     */
    private function logActivity($action, $description, $fileId = null) {
        if (!$this->db) return;
        
        try {
            $this->db->execute("
                INSERT INTO activity_log 
                (action, description, resource_type, resource_id, ip_address, user_agent, created_at) 
                VALUES (?, ?, 'file', ?, ?, ?, NOW())
            ", [
                $action,
                $description,
                $fileId,
                getRealIP(),
                $_SERVER['HTTP_USER_AGENT'] ?? 'FileManager'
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
            logError($message, 'files');
        } else {
            error_log('[FileManager] ' . $message);
        }
    }
    
    /**
     * دوال مساعدة إضافية
     */
    
    private function getUploadErrorMessage($error) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize directive',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'File upload stopped by extension'
        ];
        
        return $messages[$error] ?? 'Unknown upload error';
    }
    
    private function getExpectedMimeTypes($extension) {
        $mimeMap = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'mp3' => ['audio/mpeg'],
            'mp4' => ['video/mp4'],
            'wav' => ['audio/wav']
        ];
        
        return $mimeMap[$extension] ?? [];
    }
    
    private function validateFileHeader($header, $extension) {
        $signatures = [
            'jpg' => ['ffd8ff'],
            'jpeg' => ['ffd8ff'],
            'png' => ['89504e47'],
            'gif' => ['474946383761', '474946383961'],
            'pdf' => ['255044462d'],
            'mp3' => ['494433', 'fffb']
        ];
        
        if (!isset($signatures[$extension])) {
            return true; // لا يوجد توقيع معروف، السماح
        }
        
        foreach ($signatures[$extension] as $signature) {
            if (str_starts_with($header, $signature)) {
                return true;
            }
        }
        
        return false;
    }
    
    private function getCategoryTypes($category) {
        $typeMap = [
            'image' => $this->imageFormats,
            'document' => $this->documentFormats,
            'audio' => $this->audioFormats,
            'video' => $this->videoFormats
        ];
        
        return $typeMap[$category] ?? [];
    }
    
    private function processAudio($audioPath) {
        // معالجة ملفات الصوت (يمكن إضافة مكتبات متخصصة)
        return ['processed' => false, 'metadata' => []];
    }
    
    private function processVideo($videoPath) {
        // معالجة ملفات الفيديو (يمكن إضافة مكتبات متخصصة)
        return ['processed' => false, 'metadata' => []];
    }
    
    private function processDocument($documentPath) {
        // معالجة المستندات (يمكن إضافة مكتبات متخصصة)
        return ['processed' => false, 'metadata' => []];
    }
    
    private function processImageOptimization($imagePath, $quality, $maxWidth, $maxHeight) {
        // تحسين الصور (تنفيذ مبسط)
        return ['success' => false, 'error' => 'Image optimization not implemented'];
    }
    
    private function moveToTrash($fileId) {
        // نقل إلى سلة المحذوفات (تنفيذ مستقبلي)
        return $this->db->execute("UPDATE message_attachments SET is_deleted = 1 WHERE id = ?", [$fileId]);
    }
    
    private function isFileSafe($file) {
        // فحص أمان الملف
        return !isset($file['metadata']['security_issues']);
    }
}
?>