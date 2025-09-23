-- =====================================================
-- WaSys Database Schema - Complete & Enhanced
-- =====================================================
-- نظام إدارة التسويق عبر الواتساب - قاعدة البيانات الكاملة
-- تاريخ الإنشاء: 2024
-- الإصدار: 2.0.0
-- الوصف: هيكل قاعدة البيانات الشامل والمحسّن
-- =====================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";

-- إعدادات الترميز
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- =====================================================
-- إنشاء قاعدة البيانات
-- =====================================================
CREATE DATABASE IF NOT EXISTS `wasys_db` 
DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `wasys_db`;

-- =====================================================
-- 1. جدول إدارة المستخدمين
-- =====================================================
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('super_admin','admin','manager','operator','viewer') DEFAULT 'operator',
  `permissions` json DEFAULT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `last_login` timestamp NULL DEFAULT NULL,
  `login_count` int(11) DEFAULT 0,
  `failed_login_attempts` int(11) DEFAULT 0,
  `locked_until` timestamp NULL DEFAULT NULL,
  `password_reset_token` varchar(255) DEFAULT NULL,
  `password_reset_expires` timestamp NULL DEFAULT NULL,
  `email_verification_token` varchar(255) DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `two_factor_enabled` tinyint(1) DEFAULT 0,
  `two_factor_secret` varchar(255) DEFAULT NULL,
  `api_token` varchar(255) DEFAULT NULL,
  `api_token_expires` timestamp NULL DEFAULT NULL,
  `preferences` json DEFAULT NULL,
  `timezone` varchar(50) DEFAULT 'Asia/Riyadh',
  `language` varchar(10) DEFAULT 'ar',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `api_token` (`api_token`),
  KEY `idx_role` (`role`),
  KEY `idx_active` (`is_active`),
  KEY `idx_last_login` (`last_login`),
  KEY `idx_email_verified` (`email_verified_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 2. جدول جلسات المستخدمين
-- =====================================================
CREATE TABLE `user_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `session_token` varchar(255) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `user_agent` text,
  `last_activity` timestamp DEFAULT CURRENT_TIMESTAMP,
  `expires_at` timestamp NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `session_token` (`session_token`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_active` (`is_active`),
  CONSTRAINT `fk_user_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 3. جدول إعدادات النظام
-- =====================================================
CREATE TABLE `settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` longtext COLLATE utf8mb4_unicode_ci,
  `setting_type` enum('text','number','boolean','json','encrypted','file') DEFAULT 'text',
  `category` varchar(50) DEFAULT 'general',
  `title` varchar(255) DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `validation_rules` json DEFAULT NULL,
  `options` json DEFAULT NULL,
  `is_system` tinyint(1) DEFAULT 0,
  `is_encrypted` tinyint(1) DEFAULT 0,
  `is_public` tinyint(1) DEFAULT 0,
  `requires_restart` tinyint(1) DEFAULT 0,
  `sort_order` int(11) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`),
  KEY `idx_category` (`category`),
  KEY `idx_system` (`is_system`),
  KEY `idx_public` (`is_public`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 4. جدول مجموعات جهات الاتصال
-- =====================================================
CREATE TABLE `contact_groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_name` varchar(100) NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `color` varchar(7) DEFAULT '#3B82F6',
  `icon` varchar(50) DEFAULT 'users',
  `tags` json DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `group_name` (`group_name`),
  KEY `idx_active` (`is_active`),
  KEY `idx_sort` (`sort_order`),
  KEY `idx_created_by` (`created_by`),
  CONSTRAINT `fk_contact_groups_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 5. جدول جهات الاتصال
-- =====================================================
CREATE TABLE `contacts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `whatsapp_id` varchar(100) DEFAULT NULL,
  `group_id` int(11) DEFAULT NULL,
  `company` varchar(255) DEFAULT NULL,
  `job_title` varchar(255) DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci,
  `city` varchar(100) DEFAULT NULL,
  `country` varchar(100) DEFAULT 'السعودية',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `tags` json DEFAULT NULL,
  `custom_fields` json DEFAULT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT NULL,
  `preferred_language` varchar(10) DEFAULT 'ar',
  `interaction_count` int(11) DEFAULT 0,
  `last_interaction` timestamp NULL DEFAULT NULL,
  `last_message_sent` timestamp NULL DEFAULT NULL,
  `last_message_received` timestamp NULL DEFAULT NULL,
  `is_whatsapp_user` tinyint(1) DEFAULT NULL,
  `is_blocked` tinyint(1) DEFAULT 0,
  `is_favorite` tinyint(1) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `source` varchar(100) DEFAULT 'manual',
  `utm_source` varchar(100) DEFAULT NULL,
  `utm_medium` varchar(100) DEFAULT NULL,
  `utm_campaign` varchar(100) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone` (`phone`),
  KEY `idx_email` (`email`),
  KEY `idx_group` (`group_id`),
  KEY `idx_active` (`is_active`),
  KEY `idx_blocked` (`is_blocked`),
  KEY `idx_favorite` (`is_favorite`),
  KEY `idx_whatsapp_user` (`is_whatsapp_user`),
  KEY `idx_last_interaction` (`last_interaction`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_name_phone` (`name`, `phone`),
  KEY `idx_source` (`source`),
  CONSTRAINT `fk_contacts_group` FOREIGN KEY (`group_id`) REFERENCES `contact_groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_contacts_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_contacts_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 6. جدول جلسات الواتساب
-- =====================================================
CREATE TABLE `whatsapp_sessions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `session_name` varchar(100) NOT NULL DEFAULT 'main_session',
  `session_data` longtext COLLATE utf8mb4_unicode_ci,
  `qr_code` text COLLATE utf8mb4_unicode_ci,
  `qr_code_image` longtext COLLATE utf8mb4_unicode_ci,
  `is_connected` tinyint(1) DEFAULT 0,
  `phone_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `device_info` json DEFAULT NULL,
  `client_info` json DEFAULT NULL,
  `last_seen` timestamp NULL DEFAULT NULL,
  `connection_count` int(11) DEFAULT 0,
  `disconnection_count` int(11) DEFAULT 0,
  `last_error` text COLLATE utf8mb4_unicode_ci,
  `status` enum('disconnected','connecting','qr_ready','authenticated','connected','error') DEFAULT 'disconnected',
  `version` varchar(50) DEFAULT NULL,
  `battery_percentage` int(11) DEFAULT NULL,
  `is_charging` tinyint(1) DEFAULT NULL,
  `platform` varchar(50) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `session_name` (`session_name`),
  KEY `idx_connected` (`is_connected`),
  KEY `idx_status` (`status`),
  KEY `idx_last_seen` (`last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 7. جدول قوالب الرسائل
-- =====================================================
CREATE TABLE `message_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `content` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `category` varchar(100) DEFAULT 'general',
  `variables` json DEFAULT NULL,
  `media_type` enum('none','image','video','audio','document') DEFAULT 'none',
  `media_path` varchar(255) DEFAULT NULL,
  `language` varchar(10) DEFAULT 'ar',
  `usage_count` int(11) DEFAULT 0,
  `last_used` timestamp NULL DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `is_system` tinyint(1) DEFAULT 0,
  `tags` json DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category`),
  KEY `idx_active` (`is_active`),
  KEY `idx_system` (`is_system`),
  KEY `idx_usage` (`usage_count`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_language` (`language`),
  CONSTRAINT `fk_message_templates_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 8. جدول الحملات التسويقية
-- =====================================================
CREATE TABLE `campaigns` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `message_template` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `template_id` int(11) DEFAULT NULL,
  `target_group` varchar(100) DEFAULT NULL,
  `target_contacts` json DEFAULT NULL,
  `total_contacts` int(11) DEFAULT 0,
  `sent_count` int(11) DEFAULT 0,
  `delivered_count` int(11) DEFAULT 0,
  `read_count` int(11) DEFAULT 0,
  `failed_count` int(11) DEFAULT 0,
  `reply_count` int(11) DEFAULT 0,
  `status` enum('draft','scheduled','running','paused','completed','cancelled','failed') DEFAULT 'draft',
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `scheduled_at` timestamp NULL DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `send_rate` int(11) DEFAULT 10,
  `delay_between_messages` int(11) DEFAULT 5,
  `media_type` enum('none','image','video','audio','document') DEFAULT 'none',
  `media_path` varchar(255) DEFAULT NULL,
  `settings` json DEFAULT NULL,
  `filters` json DEFAULT NULL,
  `utm_parameters` json DEFAULT NULL,
  `budget` decimal(10,2) DEFAULT NULL,
  `cost_per_message` decimal(10,4) DEFAULT NULL,
  `total_cost` decimal(10,2) DEFAULT NULL,
  `success_rate` decimal(5,2) DEFAULT NULL,
  `click_through_rate` decimal(5,2) DEFAULT NULL,
  `conversion_rate` decimal(5,2) DEFAULT NULL,
  `roi` decimal(10,2) DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_by` int(11) DEFAULT NULL,
  `updated_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_scheduled` (`scheduled_at`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_template_id` (`template_id`),
  KEY `idx_priority` (`priority`),
  KEY `idx_target_group` (`target_group`),
  CONSTRAINT `fk_campaigns_template` FOREIGN KEY (`template_id`) REFERENCES `message_templates` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_campaigns_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_campaigns_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 9. جدول الرسائل المرسلة
-- =====================================================
CREATE TABLE `sent_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `message_id` varchar(255) DEFAULT NULL,
  `whatsapp_message_id` varchar(255) DEFAULT NULL,
  `contact_id` int(11) DEFAULT NULL,
  `campaign_id` int(11) DEFAULT NULL,
  `template_id` int(11) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `message_type` enum('text','image','video','audio','document','location','contact') DEFAULT 'text',
  `media_path` varchar(255) DEFAULT NULL,
  `media_caption` text COLLATE utf8mb4_unicode_ci,
  `media_size` int(11) DEFAULT NULL,
  `media_mime_type` varchar(100) DEFAULT NULL,
  `status` enum('pending','sent','delivered','read','failed','cancelled') DEFAULT 'pending',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `retry_count` int(11) DEFAULT 0,
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `scheduled_at` timestamp NULL DEFAULT NULL,
  `sent_at` timestamp NULL DEFAULT NULL,
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `failed_at` timestamp NULL DEFAULT NULL,
  `response_time` int(11) DEFAULT NULL,
  `cost` decimal(10,4) DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `tracking_data` json DEFAULT NULL,
  `is_reply` tinyint(1) DEFAULT 0,
  `reply_to_message_id` varchar(255) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `whatsapp_message_id` (`whatsapp_message_id`),
  KEY `idx_contact_id` (`contact_id`),
  KEY `idx_campaign_id` (`campaign_id`),
  KEY `idx_template_id` (`template_id`),
  KEY `idx_phone` (`phone`),
  KEY `idx_status` (`status`),
  KEY `idx_sent_at` (`sent_at`),
  KEY `idx_message_type` (`message_type`),
  KEY `idx_priority` (`priority`),
  KEY `idx_scheduled` (`scheduled_at`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_is_reply` (`is_reply`),
  CONSTRAINT `fk_sent_messages_contact` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sent_messages_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sent_messages_template` FOREIGN KEY (`template_id`) REFERENCES `message_templates` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sent_messages_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 10. جدول الرسائل الواردة
-- =====================================================
CREATE TABLE `received_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `whatsapp_message_id` varchar(255) NOT NULL,
  `contact_id` int(11) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `sender_name` varchar(255) DEFAULT NULL,
  `message` text COLLATE utf8mb4_unicode_ci,
  `message_type` enum('text','image','video','audio','document','location','contact','sticker','gif') DEFAULT 'text',
  `media_path` varchar(255) DEFAULT NULL,
  `media_caption` text COLLATE utf8mb4_unicode_ci,
  `media_size` int(11) DEFAULT NULL,
  `media_mime_type` varchar(100) DEFAULT NULL,
  `is_forwarded` tinyint(1) DEFAULT 0,
  `is_group_message` tinyint(1) DEFAULT 0,
  `group_name` varchar(255) DEFAULT NULL,
  `quoted_message_id` varchar(255) DEFAULT NULL,
  `quoted_message_content` text COLLATE utf8mb4_unicode_ci,
  `is_read` tinyint(1) DEFAULT 0,
  `is_starred` tinyint(1) DEFAULT 0,
  `is_important` tinyint(1) DEFAULT 0,
  `sentiment` enum('positive','neutral','negative') DEFAULT NULL,
  `intent` varchar(100) DEFAULT NULL,
  `keywords` json DEFAULT NULL,
  `auto_reply_sent` tinyint(1) DEFAULT 0,
  `auto_reply_template_id` int(11) DEFAULT NULL,
  `assigned_to` int(11) DEFAULT NULL,
  `status` enum('new','read','replied','resolved','archived') DEFAULT 'new',
  `tags` json DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `received_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `read_at` timestamp NULL DEFAULT NULL,
  `replied_at` timestamp NULL DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `whatsapp_message_id` (`whatsapp_message_id`),
  KEY `idx_contact_id` (`contact_id`),
  KEY `idx_phone` (`phone`),
  KEY `idx_message_type` (`message_type`),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_status` (`status`),
  KEY `idx_received_at` (`received_at`),
  KEY `idx_assigned_to` (`assigned_to`),
  KEY `idx_auto_reply_template` (`auto_reply_template_id`),
  KEY `idx_sentiment` (`sentiment`),
  KEY `idx_is_group` (`is_group_message`),
  CONSTRAINT `fk_received_messages_contact` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_received_messages_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_received_messages_template` FOREIGN KEY (`auto_reply_template_id`) REFERENCES `message_templates` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 11. جدول الرسائل المجدولة
-- =====================================================
CREATE TABLE `scheduled_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `contact_id` int(11) DEFAULT NULL,
  `campaign_id` int(11) DEFAULT NULL,
  `template_id` int(11) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `message_type` enum('text','image','video','audio','document') DEFAULT 'text',
  `media_path` varchar(255) DEFAULT NULL,
  `media_caption` text COLLATE utf8mb4_unicode_ci,
  `scheduled_at` timestamp NOT NULL,
  `timezone` varchar(50) DEFAULT 'Asia/Riyadh',
  `status` enum('pending','processing','sent','failed','cancelled') DEFAULT 'pending',
  `sent_message_id` int(11) DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `retry_count` int(11) DEFAULT 0,
  `max_retries` int(11) DEFAULT 3,
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `repeat_type` enum('none','daily','weekly','monthly','yearly') DEFAULT 'none',
  `repeat_interval` int(11) DEFAULT 1,
  `repeat_end_date` date DEFAULT NULL,
  `repeat_count` int(11) DEFAULT NULL,
  `repeat_on_days` json DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contact_id` (`contact_id`),
  KEY `idx_campaign_id` (`campaign_id`),
  KEY `idx_template_id` (`template_id`),
  KEY `idx_phone` (`phone`),
  KEY `idx_scheduled_at` (`scheduled_at`),
  KEY `idx_status` (`status`),
  KEY `idx_priority` (`priority`),
  KEY `idx_repeat_type` (`repeat_type`),
  KEY `idx_created_by` (`created_by`),
  CONSTRAINT `fk_scheduled_messages_contact` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_scheduled_messages_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_scheduled_messages_template` FOREIGN KEY (`template_id`) REFERENCES `message_templates` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_scheduled_messages_sent` FOREIGN KEY (`sent_message_id`) REFERENCES `sent_messages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_scheduled_messages_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 12. جدول مرفقات الرسائل
-- =====================================================
CREATE TABLE `message_attachments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `message_id` int(11) DEFAULT NULL,
  `received_message_id` int(11) DEFAULT NULL,
  `file_name` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_type` varchar(100) NOT NULL,
  `mime_type` varchar(100) NOT NULL,
  `file_size` bigint(20) NOT NULL,
  `file_hash` varchar(64) DEFAULT NULL,
  `thumbnail_path` varchar(500) DEFAULT NULL,
  `width` int(11) DEFAULT NULL,
  `height` int(11) DEFAULT NULL,
  `duration` int(11) DEFAULT NULL,
  `is_processed` tinyint(1) DEFAULT 0,
  `is_compressed` tinyint(1) DEFAULT 0,
  `compression_ratio` decimal(5,2) DEFAULT NULL,
  `download_count` int(11) DEFAULT 0,
  `last_downloaded` timestamp NULL DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `virus_scan_status` enum('pending','clean','infected','error') DEFAULT 'pending',
  `virus_scan_result` text COLLATE utf8mb4_unicode_ci,
  `is_deleted` tinyint(1) DEFAULT 0,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_message_id` (`message_id`),
  KEY `idx_received_message_id` (`received_message_id`),
  KEY `idx_file_type` (`file_type`),
  KEY `idx_file_hash` (`file_hash`),
  KEY `idx_is_processed` (`is_processed`),
  KEY `idx_virus_scan` (`virus_scan_status`),
  KEY `idx_is_deleted` (`is_deleted`),
  CONSTRAINT `fk_attachments_sent_message` FOREIGN KEY (`message_id`) REFERENCES `sent_messages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_attachments_received_message` FOREIGN KEY (`received_message_id`) REFERENCES `received_messages` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 13. جدول الإحصائيات اليومية
-- =====================================================
CREATE TABLE `daily_stats` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` date NOT NULL,
  `total_messages_sent` int(11) DEFAULT 0,
  `total_messages_delivered` int(11) DEFAULT 0,
  `total_messages_read` int(11) DEFAULT 0,
  `total_messages_failed` int(11) DEFAULT 0,
  `total_messages_received` int(11) DEFAULT 0,
  `total_contacts_added` int(11) DEFAULT 0,
  `total_contacts_updated` int(11) DEFAULT 0,
  `total_campaigns_created` int(11) DEFAULT 0,
  `total_campaigns_completed` int(11) DEFAULT 0,
  `total_media_sent` int(11) DEFAULT 0,
  `total_media_received` int(11) DEFAULT 0,
  `total_file_size_sent` bigint(20) DEFAULT 0,
  `total_file_size_received` bigint(20) DEFAULT 0,
  `active_users` int(11) DEFAULT 0,
  `unique_senders` int(11) DEFAULT 0,
  `unique_recipients` int(11) DEFAULT 0,
  `peak_hour` int(11) DEFAULT NULL,
  `peak_hour_count` int(11) DEFAULT 0,
  `success_rate` decimal(5,2) DEFAULT NULL,
  `delivery_rate` decimal(5,2) DEFAULT NULL,
  `response_rate` decimal(5,2) DEFAULT NULL,
  `average_response_time` decimal(10,2) DEFAULT NULL,
  `total_cost` decimal(10,2) DEFAULT 0,
  `revenue` decimal(10,2) DEFAULT 0,
  `roi` decimal(10,2) DEFAULT NULL,
  `system_uptime` decimal(5,2) DEFAULT NULL,
  `whatsapp_uptime` decimal(5,2) DEFAULT NULL,
  `error_count` int(11) DEFAULT 0,
  `warning_count` int(11) DEFAULT 0,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `date` (`date`),
  KEY `idx_date_range` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 14. جدول سجل الأنشطة
-- =====================================================
CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `entity_type` varchar(100) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `old_values` json DEFAULT NULL,
  `new_values` json DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `session_id` varchar(255) DEFAULT NULL,
  `severity` enum('low','medium','high','critical') DEFAULT 'low',
  `status` enum('success','failed','pending') DEFAULT 'success',
  `execution_time` decimal(8,3) DEFAULT NULL,
  `memory_usage` int(11) DEFAULT NULL,
  `additional_data` json DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_entity` (`entity_type`, `entity_id`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_severity` (`severity`),
  KEY `idx_status` (`status`),
  CONSTRAINT `fk_activity_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 15. جدول قوائم الحظر
-- =====================================================
CREATE TABLE `blocklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `phone` varchar(20) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `blocked_by` int(11) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `phone` (`phone`),
  KEY `idx_email` (`email`),
  KEY `idx_active` (`is_active`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_blocked_by` (`blocked_by`),
  CONSTRAINT `fk_blocklist_user` FOREIGN KEY (`blocked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 16. جدول الردود التلقائية
-- =====================================================
CREATE TABLE `auto_replies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `trigger_type` enum('keyword','exact_match','contains','starts_with','ends_with','regex','time_based','welcome') DEFAULT 'keyword',
  `trigger_value` text COLLATE utf8mb4_unicode_ci,
  `trigger_conditions` json DEFAULT NULL,
  `response_template_id` int(11) DEFAULT NULL,
  `response_message` text COLLATE utf8mb4_unicode_ci,
  `response_delay` int(11) DEFAULT 0,
  `is_active` tinyint(1) DEFAULT 1,
  `usage_count` int(11) DEFAULT 0,
  `priority` int(11) DEFAULT 0,
  `applies_to_groups` tinyint(1) DEFAULT 0,
  `applies_to_contacts` tinyint(1) DEFAULT 1,
  `specific_contacts` json DEFAULT NULL,
  `specific_groups` json DEFAULT NULL,
  `time_restrictions` json DEFAULT NULL,
  `max_uses_per_contact` int(11) DEFAULT NULL,
  `cooldown_minutes` int(11) DEFAULT NULL,
  `forward_to_user` int(11) DEFAULT NULL,
  `mark_as_important` tinyint(1) DEFAULT 0,
  `add_tags` json DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_trigger_type` (`trigger_type`),
  KEY `idx_active` (`is_active`),
  KEY `idx_priority` (`priority`),
  KEY `idx_template_id` (`response_template_id`),
  KEY `idx_created_by` (`created_by`),
  KEY `idx_forward_to` (`forward_to_user`),
  CONSTRAINT `fk_auto_replies_template` FOREIGN KEY (`response_template_id`) REFERENCES `message_templates` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_auto_replies_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_auto_replies_forward_to` FOREIGN KEY (`forward_to_user`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 17. جدول سجل الردود التلقائية
-- =====================================================
CREATE TABLE `auto_reply_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `auto_reply_id` int(11) NOT NULL,
  `received_message_id` int(11) NOT NULL,
  `sent_message_id` int(11) DEFAULT NULL,
  `contact_id` int(11) DEFAULT NULL,
  `phone` varchar(20) NOT NULL,
  `trigger_matched` text COLLATE utf8mb4_unicode_ci,
  `response_sent` text COLLATE utf8mb4_unicode_ci,
  `success` tinyint(1) DEFAULT 1,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `execution_time` decimal(8,3) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_auto_reply_id` (`auto_reply_id`),
  KEY `idx_received_message` (`received_message_id`),
  KEY `idx_sent_message` (`sent_message_id`),
  KEY `idx_contact_id` (`contact_id`),
  KEY `idx_phone` (`phone`),
  KEY `idx_success` (`success`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_auto_reply_log_auto_reply` FOREIGN KEY (`auto_reply_id`) REFERENCES `auto_replies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_auto_reply_log_received` FOREIGN KEY (`received_message_id`) REFERENCES `received_messages` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_auto_reply_log_sent` FOREIGN KEY (`sent_message_id`) REFERENCES `sent_messages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_auto_reply_log_contact` FOREIGN KEY (`contact_id`) REFERENCES `contacts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 18. جدول النسخ الاحتياطية
-- =====================================================
CREATE TABLE `backups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `backup_name` varchar(255) NOT NULL,
  `backup_type` enum('full','incremental','differential','database_only','files_only') DEFAULT 'full',
  `file_path` varchar(500) NOT NULL,
  `file_size` bigint(20) DEFAULT NULL,
  `compressed_size` bigint(20) DEFAULT NULL,
  `compression_ratio` decimal(5,2) DEFAULT NULL,
  `backup_status` enum('pending','running','completed','failed','corrupted') DEFAULT 'pending',
  `progress_percentage` decimal(5,2) DEFAULT 0,
  `tables_included` json DEFAULT NULL,
  `files_included` json DEFAULT NULL,
  `checksum` varchar(64) DEFAULT NULL,
  `encryption_key` varchar(255) DEFAULT NULL,
  `is_encrypted` tinyint(1) DEFAULT 0,
  `is_compressed` tinyint(1) DEFAULT 1,
  `restore_count` int(11) DEFAULT 0,
  `last_restored` timestamp NULL DEFAULT NULL,
  `retention_date` timestamp NULL DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `execution_time` decimal(10,3) DEFAULT NULL,
  `memory_usage` bigint(20) DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_backup_type` (`backup_type`),
  KEY `idx_status` (`backup_status`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_retention` (`retention_date`),
  KEY `idx_created_by` (`created_by`),
  CONSTRAINT `fk_backups_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 19. جدول مراقبة النظام
-- =====================================================
CREATE TABLE `system_monitoring` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `check_time` timestamp DEFAULT CURRENT_TIMESTAMP,
  `system_status` enum('healthy','warning','critical','down') DEFAULT 'healthy',
  `cpu_usage` decimal(5,2) DEFAULT NULL,
  `memory_usage` decimal(5,2) DEFAULT NULL,
  `disk_usage` decimal(5,2) DEFAULT NULL,
  `network_latency` decimal(8,3) DEFAULT NULL,
  `database_status` enum('connected','disconnected','slow','error') DEFAULT 'connected',
  `database_response_time` decimal(8,3) DEFAULT NULL,
  `whatsapp_status` enum('connected','disconnected','error','qr_required') DEFAULT 'disconnected',
  `whatsapp_response_time` decimal(8,3) DEFAULT NULL,
  `queue_size` int(11) DEFAULT 0,
  `active_connections` int(11) DEFAULT 0,
  `error_count` int(11) DEFAULT 0,
  `warning_count` int(11) DEFAULT 0,
  `uptime_seconds` bigint(20) DEFAULT NULL,
  `load_average` decimal(5,2) DEFAULT NULL,
  `swap_usage` decimal(5,2) DEFAULT NULL,
  `inode_usage` decimal(5,2) DEFAULT NULL,
  `log_file_sizes` json DEFAULT NULL,
  `backup_status` varchar(50) DEFAULT NULL,
  `last_backup` timestamp NULL DEFAULT NULL,
  `security_alerts` json DEFAULT NULL,
  `performance_metrics` json DEFAULT NULL,
  `custom_metrics` json DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_check_time` (`check_time`),
  KEY `idx_system_status` (`system_status`),
  KEY `idx_database_status` (`database_status`),
  KEY `idx_whatsapp_status` (`whatsapp_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- 20. جدول التنبيهات والإشعارات
-- =====================================================
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `type` enum('info','success','warning','error','system','campaign','message','security') DEFAULT 'info',
  `title` varchar(255) NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `color` varchar(7) DEFAULT NULL,
  `action_url` varchar(500) DEFAULT NULL,
  `action_text` varchar(100) DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `is_dismissed` tinyint(1) DEFAULT 0,
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `expires_at` timestamp NULL DEFAULT NULL,
  `metadata` json DEFAULT NULL,
  `delivery_method` enum('in_app','email','sms','webhook') DEFAULT 'in_app',
  `delivered_at` timestamp NULL DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `dismissed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_id` (`user_id`),
  KEY `idx_type` (`type`),
  KEY `idx_is_read` (`is_read`),
  KEY `idx_priority` (`priority`),
  KEY `idx_expires` (`expires_at`),
  KEY `idx_created_at` (`created_at`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================
-- Views للاستعلامات المتكررة
-- =====================================================

-- عرض إحصائيات الاتصال
CREATE VIEW `contact_stats` AS
SELECT 
    c.id,
    c.name,
    c.phone,
    c.email,
    cg.group_name,
    COUNT(sm.id) as total_messages_sent,
    COUNT(CASE WHEN sm.status IN ('delivered', 'read') THEN 1 END) as messages_delivered,
    COUNT(rm.id) as total_messages_received,
    MAX(sm.sent_at) as last_message_sent,
    MAX(rm.received_at) as last_message_received,
    COALESCE(
        CASE 
            WHEN COUNT(sm.id) > 0 
            THEN ROUND((COUNT(CASE WHEN sm.status IN ('delivered', 'read') THEN 1 END) / COUNT(sm.id)) * 100, 2)
            ELSE 0
        END, 0
    ) as success_rate
FROM contacts c
LEFT JOIN contact_groups cg ON c.group_id = cg.id
LEFT JOIN sent_messages sm ON c.id = sm.contact_id
LEFT JOIN received_messages rm ON c.id = rm.contact_id
WHERE c.is_active = 1
GROUP BY c.id, c.name, c.phone, c.email, cg.group_name;

-- عرض إحصائيات الحملات
CREATE VIEW `campaign_stats` AS
SELECT 
    c.id,
    c.name,
    c.status,
    c.total_contacts,
    c.sent_count,
    c.delivered_count,
    c.read_count,
    c.failed_count,
    c.reply_count,
    ROUND((c.delivered_count / NULLIF(c.sent_count, 0)) * 100, 2) as delivery_rate,
    ROUND((c.read_count / NULLIF(c.delivered_count, 0)) * 100, 2) as read_rate,
    ROUND((c.reply_count / NULLIF(c.sent_count, 0)) * 100, 2) as response_rate,
    c.total_cost,
    CASE 
        WHEN c.sent_count > 0 THEN ROUND(c.total_cost / c.sent_count, 4)
        ELSE 0
    END as cost_per_message,
    c.created_at,
    c.started_at,
    c.completed_at,
    CASE 
        WHEN c.started_at IS NOT NULL AND c.completed_at IS NOT NULL 
        THEN TIMESTAMPDIFF(SECOND, c.started_at, c.completed_at)
        ELSE NULL
    END as duration_seconds
FROM campaigns c;

-- عرض الإحصائيات اليومية الموجزة
CREATE VIEW `daily_summary` AS
SELECT 
    ds.date,
    ds.total_messages_sent,
    ds.total_messages_delivered,
    ds.total_messages_received,
    ds.success_rate,
    ds.delivery_rate,
    ds.response_rate,
    ds.total_cost,
    ds.active_users,
    ds.whatsapp_uptime,
    CASE 
        WHEN ds.total_messages_sent > 0 
        THEN ROUND(ds.total_cost / ds.total_messages_sent, 4)
        ELSE 0
    END as cost_per_message
FROM daily_stats ds
ORDER BY ds.date DESC;

-- =====================================================
-- Stored Procedures
-- =====================================================

DELIMITER $$

-- إجراء لحساب الإحصائيات اليومية
CREATE PROCEDURE `CalculateDailyStats`(IN target_date DATE)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    INSERT INTO daily_stats (
        date,
        total_messages_sent,
        total_messages_delivered,
        total_messages_read,
        total_messages_failed,
        total_messages_received,
        total_contacts_added,
        total_campaigns_created,
        total_campaigns_completed,
        total_media_sent,
        total_media_received,
        success_rate,
        delivery_rate
    )
    SELECT 
        target_date,
        (SELECT COUNT(*) FROM sent_messages WHERE DATE(sent_at) = target_date),
        (SELECT COUNT(*) FROM sent_messages WHERE DATE(delivered_at) = target_date),
        (SELECT COUNT(*) FROM sent_messages WHERE DATE(read_at) = target_date),
        (SELECT COUNT(*) FROM sent_messages WHERE DATE(failed_at) = target_date AND status = 'failed'),
        (SELECT COUNT(*) FROM received_messages WHERE DATE(received_at) = target_date),
        (SELECT COUNT(*) FROM contacts WHERE DATE(created_at) = target_date),
        (SELECT COUNT(*) FROM campaigns WHERE DATE(created_at) = target_date),
        (SELECT COUNT(*) FROM campaigns WHERE DATE(completed_at) = target_date),
        (SELECT COUNT(*) FROM sent_messages WHERE DATE(sent_at) = target_date AND message_type != 'text'),
        (SELECT COUNT(*) FROM received_messages WHERE DATE(received_at) = target_date AND message_type != 'text'),
        (SELECT 
            CASE 
                WHEN COUNT(*) > 0 
                THEN ROUND((SUM(CASE WHEN status IN ('delivered', 'read') THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2)
                ELSE 0
            END
         FROM sent_messages WHERE DATE(sent_at) = target_date),
        (SELECT 
            CASE 
                WHEN COUNT(*) > 0 
                THEN ROUND((SUM(CASE WHEN status = 'delivered' OR status = 'read' THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2)
                ELSE 0
            END
         FROM sent_messages WHERE DATE(sent_at) = target_date)
    ON DUPLICATE KEY UPDATE
        total_messages_sent = VALUES(total_messages_sent),
        total_messages_delivered = VALUES(total_messages_delivered),
        total_messages_read = VALUES(total_messages_read),
        total_messages_failed = VALUES(total_messages_failed),
        total_messages_received = VALUES(total_messages_received),
        total_contacts_added = VALUES(total_contacts_added),
        total_campaigns_created = VALUES(total_campaigns_created),
        total_campaigns_completed = VALUES(total_campaigns_completed),
        total_media_sent = VALUES(total_media_sent),
        total_media_received = VALUES(total_media_received),
        success_rate = VALUES(success_rate),
        delivery_rate = VALUES(delivery_rate),
        updated_at = CURRENT_TIMESTAMP;

    COMMIT;
END$$

-- إجراء لتنظيف البيانات القديمة
CREATE PROCEDURE `CleanupOldData`(IN retention_days INT)
BEGIN
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    -- حذف الرسائل القديمة
    DELETE FROM sent_messages 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL retention_days DAY)
    AND status IN ('delivered', 'read', 'failed');

    -- حذف سجل الأنشطة القديم
    DELETE FROM activity_log 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL retention_days DAY);

    -- حذف الإحصائيات اليومية القديمة
    DELETE FROM daily_stats 
    WHERE date < DATE_SUB(CURDATE(), INTERVAL (retention_days * 2) DAY);

    -- حذف المرفقات المحذوفة
    DELETE FROM message_attachments 
    WHERE is_deleted = 1 
    AND deleted_at < DATE_SUB(NOW(), INTERVAL 7 DAY);

    -- حذف الجلسات المنتهية الصلاحية
    DELETE FROM user_sessions 
    WHERE expires_at < NOW();

    -- حذف الإشعارات القديمة المقروءة
    DELETE FROM notifications 
    WHERE is_read = 1 
    AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY);

    COMMIT;
END$$

DELIMITER ;

-- =====================================================
-- Triggers لتحديث الإحصائيات
-- =====================================================

DELIMITER $$

-- تحديث عداد الرسائل في جدول جهات الاتصال
CREATE TRIGGER `tr_update_contact_interaction`
AFTER INSERT ON `sent_messages`
FOR EACH ROW
BEGIN
    IF NEW.contact_id IS NOT NULL THEN
        UPDATE contacts 
        SET 
            interaction_count = interaction_count + 1,
            last_interaction = COALESCE(NEW.sent_at, NOW()),
            last_message_sent = COALESCE(NEW.sent_at, NOW())
        WHERE id = NEW.contact_id;
    END IF;
END$$

-- تحديث عداد استخدام القوالب
CREATE TRIGGER `tr_update_template_usage`
AFTER INSERT ON `sent_messages`
FOR EACH ROW
BEGIN
    IF NEW.template_id IS NOT NULL THEN
        UPDATE message_templates 
        SET 
            usage_count = usage_count + 1,
            last_used = COALESCE(NEW.sent_at, NOW())
        WHERE id = NEW.template_id;
    END IF;
END$$

-- تحديث إحصائيات الحملة
CREATE TRIGGER `tr_update_campaign_stats`
AFTER UPDATE ON `sent_messages`
FOR EACH ROW
BEGIN
    IF NEW.campaign_id IS NOT NULL AND OLD.status != NEW.status THEN
        UPDATE campaigns SET
            sent_count = (
                SELECT COUNT(*) FROM sent_messages 
                WHERE campaign_id = NEW.campaign_id AND status != 'pending'
            ),
            delivered_count = (
                SELECT COUNT(*) FROM sent_messages 
                WHERE campaign_id = NEW.campaign_id AND status IN ('delivered', 'read')
            ),
            read_count = (
                SELECT COUNT(*) FROM sent_messages 
                WHERE campaign_id = NEW.campaign_id AND status = 'read'
            ),
            failed_count = (
                SELECT COUNT(*) FROM sent_messages 
                WHERE campaign_id = NEW.campaign_id AND status = 'failed'
            ),
            success_rate = (
                SELECT 
                    CASE 
                        WHEN COUNT(*) > 0 
                        THEN ROUND((SUM(CASE WHEN status IN ('delivered', 'read') THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2)
                        ELSE 0
                    END
                FROM sent_messages 
                WHERE campaign_id = NEW.campaign_id AND status != 'pending'
            )
        WHERE id = NEW.campaign_id;
    END IF;
END$$

-- تحديث إحصائيات الرسائل الواردة
CREATE TRIGGER `tr_update_received_message_stats`
AFTER INSERT ON `received_messages`
FOR EACH ROW
BEGIN
    IF NEW.contact_id IS NOT NULL THEN
        UPDATE contacts 
        SET 
            interaction_count = interaction_count + 1,
            last_interaction = COALESCE(NEW.received_at, NOW()),
            last_message_received = COALESCE(NEW.received_at, NOW())
        WHERE id = NEW.contact_id;
    END IF;
END$$

DELIMITER ;

-- =====================================================
-- إدراج البيانات الأساسية
-- =====================================================

-- إدراج المستخدم الافتراضي (admin)
INSERT INTO `users` (
    `username`, `email`, `password_hash`, `full_name`, `role`, 
    `is_active`, `email_verified_at`
) VALUES (
    'admin', 
    'admin@wasys.com', 
    '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', -- password: password
    'مدير النظام', 
    'super_admin', 
    1, 
    NOW()
);

-- إدراج جلسة WhatsApp الافتراضية
INSERT INTO `whatsapp_sessions` (
    `session_name`, `status`
) VALUES (
    'main_session', 'disconnected'
);

-- إدراج مجموعات جهات الاتصال الافتراضية
INSERT INTO `contact_groups` (
    `group_name`, `description`, `color`, `icon`, `sort_order`
) VALUES 
('العملاء', 'العملاء الحاليين', '#10B981', 'users', 1),
('العملاء المحتملين', 'عملاء محتملين جدد', '#3B82F6', 'user-plus', 2),
('الشركاء', 'الشركاء التجاريين', '#8B5CF6', 'handshake', 3),
('VIP', 'العملاء المميزين', '#F59E0B', 'star', 4),
('متوقفين', 'عملاء متوقفين عن التعامل', '#6B7280', 'user-x', 5);

-- إدراج قوالب الرسائل الافتراضية
INSERT INTO `message_templates` (
    `name`, `content`, `category`, `variables`, `is_system`
) VALUES 
('ترحيب جديد', 'مرحباً {name}، أهلاً بك في {company_name}! نحن سعداء بانضمامك إلينا.', 'welcome', 
 JSON_ARRAY('name', 'company_name'), 1),
('تأكيد الطلب', 'شكراً لك {name}، تم تأكيد طلبك رقم {order_number}. سيتم التواصل معك قريباً.', 'orders', 
 JSON_ARRAY('name', 'order_number'), 1),
('تذكير موعد', 'مرحباً {name}، نذكرك بموعدك غداً في تمام الساعة {time}.', 'reminders', 
 JSON_ARRAY('name', 'time'), 1),
('شكر للعميل', 'شكراً لك {name} على ثقتك بنا. نتطلع للتعامل معك مرة أخرى.', 'thanks', 
 JSON_ARRAY('name'), 1);

-- إدراج إعدادات النظام الافتراضية
INSERT INTO `settings` (
    `setting_key`, `setting_value`, `setting_type`, `category`, `title`, `description`
) VALUES 
('app_name', 'WaSys', 'text', 'general', 'اسم التطبيق', 'اسم التطبيق الذي يظهر في الواجهة'),
('app_timezone', 'Asia/Riyadh', 'text', 'general', 'المنطقة الزمنية', 'المنطقة الزمنية الافتراضية للنظام'),
('app_language', 'ar', 'text', 'general', 'اللغة الافتراضية', 'لغة واجهة النظام الافتراضية'),
('max_message_length', '4096', 'number', 'whatsapp', 'الحد الأقصى لطول الرسالة', 'أقصى عدد أحرف في الرسالة الواحدة'),
('message_delay', '5', 'number', 'whatsapp', 'التأخير بين الرسائل', 'التأخير بالثواني بين إرسال الرسائل'),
('auto_backup_enabled', '1', 'boolean', 'backup', 'تفعيل النسخ الاحتياطي التلقائي', 'تفعيل إنشاء نسخ احتياطية تلقائية'),
('backup_retention_days', '30', 'number', 'backup', 'مدة الاحتفاظ بالنسخ الاحتياطية', 'عدد الأيام للاحتفاظ بالنسخ الاحتياطية'),
('notification_email', 'admin@wasys.com', 'text', 'notifications', 'بريد التنبيهات', 'عنوان البريد الإلكتروني لإرسال التنبيهات'),
('max_file_size', '64', 'number', 'media', 'الحد الأقصى لحجم الملف', 'أقصى حجم للملفات المرفقة بالميجابايت'),
('allowed_file_types', 'jpg,jpeg,png,gif,pdf,doc,docx,mp3,mp4', 'text', 'media', 'أنواع الملفات المسموحة', 'قائمة أنواع الملفات المسموحة'),
('rate_limit_per_minute', '60', 'number', 'security', 'حد الطلبات في الدقيقة', 'عدد الطلبات المسموحة لكل مستخدم في الدقيقة الواحدة'),
('session_timeout', '3600', 'number', 'security', 'انتهاء صلاحية الجلسة', 'مدة انتهاء صلاحية الجلسة بالثواني'),
('enable_2fa', '0', 'boolean', 'security', 'تفعيل المصادقة الثنائية', 'تفعيل المصادقة الثنائية للمستخدمين'),
('whatsapp_webhook_url', '', 'text', 'whatsapp', 'رابط Webhook', 'رابط webhook لاستقبال تحديثات WhatsApp'),
('smtp_host', '', 'text', 'email', 'خادم SMTP', 'عنوان خادم البريد الإلكتروني'),
('smtp_port', '587', 'number', 'email', 'منفذ SMTP', 'رقم منفذ خادم البريد الإلكتروني'),
('smtp_username', '', 'text', 'email', 'اسم مستخدم SMTP', 'اسم المستخدم لخادم البريد الإلكتروني'),
('smtp_password', '', 'encrypted', 'email', 'كلمة مرور SMTP', 'كلمة المرور لخادم البريد الإلكتروني'),
('enable_email_notifications', '1', 'boolean', 'notifications', 'تفعيل إشعارات البريد الإلكتروني', 'إرسال الإشعارات عبر البريد الإلكتروني'),
('daily_message_limit', '1000', 'number', 'limits', 'الحد الأقصى للرسائل اليومية', 'عدد الرسائل المسموحة في اليوم الواحد'),
('contact_import_limit', '10000', 'number', 'limits', 'حد استيراد جهات الاتصال', 'أقصى عدد جهات اتصال يمكن استيرادها'),
('log_retention_days', '90', 'number', 'logging', 'مدة الاحتفاظ بالسجلات', 'عدد الأيام للاحتفاظ بملفات السجلات'),
('enable_debug_mode', '0', 'boolean', 'system', 'تفعيل وضع التطوير', 'تفعيل وضع التطوير وعرض رسائل الأخطاء التفصيلية'),
('maintenance_mode', '0', 'boolean', 'system', 'وضع الصيانة', 'تفعيل وضع الصيانة للنظام'),
('company_name', 'شركتي', 'text', 'company', 'اسم الشركة', 'اسم الشركة أو المؤسسة'),
('company_phone', '', 'text', 'company', 'هاتف الشركة', 'رقم هاتف الشركة'),
('company_email', '', 'text', 'company', 'بريد الشركة', 'عنوان البريد الإلكتروني للشركة'),
('company_address', '', 'text', 'company', 'عنوان الشركة', 'العنوان الفيزيائي للشركة'),
('currency', 'SAR', 'text', 'localization', 'العملة', 'رمز العملة المستخدمة'),
('date_format', 'd/m/Y', 'text', 'localization', 'تنسيق التاريخ', 'تنسيق عرض التواريخ'),
('time_format', 'H:i', 'text', 'localization', 'تنسيق الوقت', 'تنسيق عرض الأوقات');

-- إدراج ردود تلقائية أساسية
INSERT INTO `auto_replies` (
    `name`, `trigger_type`, `trigger_value`, `response_message`, `is_active`, `priority`
) VALUES 
('ترحيب تلقائي', 'welcome', '', 'مرحباً بك! شكراً لتواصلك معنا. سيتم الرد عليك في أسرع وقت ممكن.', 1, 1),
('رد على الشكر', 'contains', 'شكرا,شكراً,تسلم,يعطيك العافية', 'العفو! نحن في خدمتك دائماً 😊', 1, 2),
('معلومات الدعم', 'keyword', 'مساعدة,دعم,help,support', 'للحصول على المساعدة، يرجى الاتصال بنا على الرقم: 920000000 أو مراسلتنا عبر البريد الإلكتروني: support@company.com', 1, 3),
('ساعات العمل', 'contains', 'ساعات العمل,أوقات العمل,متى مفتوحين', 'ساعات عملنا: من السبت إلى الخميس من 9 صباحاً حتى 6 مساءً. الجمعة مغلق.', 1, 4);

-- =====================================================
-- Functions مساعدة
-- =====================================================

DELIMITER $

-- دالة لحساب المسافة بين تاريخين بالأيام
CREATE FUNCTION `DaysBetween`(date1 DATE, date2 DATE) 
RETURNS INT
READS SQL DATA
DETERMINISTIC
BEGIN
    RETURN DATEDIFF(date2, date1);
END$

-- دالة لتنسيق رقم الهاتف السعودي
CREATE FUNCTION `FormatSaudiPhone`(phone VARCHAR(20)) 
RETURNS VARCHAR(20)
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE formatted_phone VARCHAR(20);
    
    -- إزالة جميع الأحرف غير الرقمية
    SET formatted_phone = REGEXP_REPLACE(phone, '[^0-9]', '');
    
    -- تنسيق الرقم السعودي
    IF LEFT(formatted_phone, 3) = '966' THEN
        SET formatted_phone = CONCAT('0', SUBSTRING(formatted_phone, 4));
    ELSEIF LEFT(formatted_phone, 2) = '05' THEN
        -- الرقم صحيح بالفعل
        SET formatted_phone = formatted_phone;
    ELSEIF LEFT(formatted_phone, 1) = '5' AND LENGTH(formatted_phone) = 9 THEN
        SET formatted_phone = CONCAT('0', formatted_phone);
    END IF;
    
    RETURN formatted_phone;
END$

-- دالة لحساب معدل النجاح
CREATE FUNCTION `CalculateSuccessRate`(delivered INT, total INT) 
RETURNS DECIMAL(5,2)
READS SQL DATA
DETERMINISTIC
BEGIN
    IF total = 0 THEN
        RETURN 0.00;
    END IF;
    
    RETURN ROUND((delivered / total) * 100, 2);
END$

-- دالة لتوليد رقم مرجعي فريد
CREATE FUNCTION `GenerateReferenceNumber`(prefix VARCHAR(10)) 
RETURNS VARCHAR(50)
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE ref_number VARCHAR(50);
    DECLARE timestamp_part VARCHAR(20);
    DECLARE random_part VARCHAR(10);
    
    SET timestamp_part = DATE_FORMAT(NOW(), '%Y%m%d%H%i%s');
    SET random_part = LPAD(FLOOR(RAND() * 10000), 4, '0');
    SET ref_number = CONCAT(prefix, '-', timestamp_part, '-', random_part);
    
    RETURN ref_number;
END$

DELIMITER ;

-- =====================================================
-- Indexes إضافية للأداء
-- =====================================================

-- فهارس مركبة للاستعلامات المتكررة
CREATE INDEX `idx_sent_messages_contact_status` ON `sent_messages` (`contact_id`, `status`);
CREATE INDEX `idx_sent_messages_campaign_status` ON `sent_messages` (`campaign_id`, `status`);
CREATE INDEX `idx_sent_messages_date_status` ON `sent_messages` (`sent_at`, `status`);
CREATE INDEX `idx_received_messages_contact_date` ON `received_messages` (`contact_id`, `received_at`);
CREATE INDEX `idx_contacts_group_active` ON `contacts` (`group_id`, `is_active`);
CREATE INDEX `idx_campaigns_status_date` ON `campaigns` (`status`, `created_at`);
CREATE INDEX `idx_activity_log_user_date` ON `activity_log` (`user_id`, `created_at`);
CREATE INDEX `idx_notifications_user_read` ON `notifications` (`user_id`, `is_read`);

-- فهارس النص الكامل للبحث
CREATE FULLTEXT INDEX `ft_contacts_search` ON `contacts` (`name`, `notes`);
CREATE FULLTEXT INDEX `ft_campaigns_search` ON `campaigns` (`name`, `description`);
CREATE FULLTEXT INDEX `ft_templates_search` ON `message_templates` (`name`, `content`);
CREATE FULLTEXT INDEX `ft_messages_search` ON `sent_messages` (`message`);

-- =====================================================
-- Events للمهام المجدولة
-- =====================================================

DELIMITER $

-- حدث لحساب الإحصائيات اليومية
CREATE EVENT IF NOT EXISTS `evt_daily_stats`
ON SCHEDULE EVERY 1 DAY
STARTS '2024-01-01 02:00:00'
COMMENT 'حساب الإحصائيات اليومية'
DO
BEGIN
    CALL CalculateDailyStats(CURDATE() - INTERVAL 1 DAY);
END$

-- حدث لتنظيف البيانات القديمة
CREATE EVENT IF NOT EXISTS `evt_cleanup_old_data`
ON SCHEDULE EVERY 1 WEEK
STARTS '2024-01-01 03:00:00'
COMMENT 'تنظيف البيانات القديمة'
DO
BEGIN
    CALL CleanupOldData(90); -- الاحتفاظ بـ 90 يوم
END$

-- حدث لتحديث إحصائيات النظام
CREATE EVENT IF NOT EXISTS `evt_update_system_stats`
ON SCHEDULE EVERY 1 HOUR
COMMENT 'تحديث إحصائيات النظام'
DO
BEGIN
    INSERT INTO system_monitoring (
        check_time,
        system_status,
        database_status,
        queue_size,
        error_count,
        warning_count
    ) VALUES (
        NOW(),
        'healthy',
        'connected',
        (SELECT COUNT(*) FROM scheduled_messages WHERE status = 'pending'),
        (SELECT COUNT(*) FROM activity_log WHERE created_at >= NOW() - INTERVAL 1 HOUR AND action LIKE '%error%'),
        (SELECT COUNT(*) FROM activity_log WHERE created_at >= NOW() - INTERVAL 1 HOUR AND action LIKE '%warning%')
    );
    
    -- حذف السجلات القديمة (الاحتفاظ بآخر 24 ساعة فقط)
    DELETE FROM system_monitoring 
    WHERE check_time < NOW() - INTERVAL 24 HOUR;
END$

-- حدث لإرسال الرسائل المجدولة
CREATE EVENT IF NOT EXISTS `evt_process_scheduled_messages`
ON SCHEDULE EVERY 1 MINUTE
COMMENT 'معالجة الرسائل المجدولة'
DO
BEGIN
    -- تحديث حالة الرسائل التي حان وقت إرسالها
    UPDATE scheduled_messages 
    SET status = 'processing' 
    WHERE status = 'pending' 
    AND scheduled_at <= NOW() 
    AND retry_count < max_retries;
END$

-- حدث لتنظيف الجلسات المنتهية
CREATE EVENT IF NOT EXISTS `evt_cleanup_expired_sessions`
ON SCHEDULE EVERY 6 HOUR
COMMENT 'تنظيف الجلسات المنتهية الصلاحية'
DO
BEGIN
    DELETE FROM user_sessions 
    WHERE expires_at < NOW() 
    OR last_activity < NOW() - INTERVAL 7 DAY;
END$

DELIMITER ;

-- تفعيل Event Scheduler
SET GLOBAL event_scheduler = ON;

-- =====================================================
-- إدراج بيانات تجريبية (اختيارية)
-- =====================================================

-- جهات اتصال تجريبية
INSERT INTO `contacts` (
    `name`, `phone`, `email`, `group_id`, `notes`, `created_by`
) VALUES 
('أحمد محمد علي', '0501234567', 'ahmed@example.com', 1, 'عميل مهم - يحتاج متابعة دورية', 1),
('فاطمة أحمد حسن', '0509876543', 'fatima@example.com', 2, 'عميل محتمل - مهتم بالمنتجات الرقمية', 1),
('محمد علي أحمد', '0551234567', 'mohamed@example.com', 1, 'عميل منتظم - يطلب كل شهر', 1),
('سارة حسن محمود', '0559876543', 'sara@example.com', 3, 'شريك تجاري - متعاون منذ سنتين', 1),
('يوسف أحمد علي', '0561234567', 'youssef@example.com', 4, 'عميل VIP - خصومات خاصة', 1),
('نور محمد حسن', '0569876543', 'nour@example.com', 2, 'محتمل - تم التواصل الأولي', 1),
('خالد عبدالله', '0571234567', 'khaled@example.com', 1, 'عميل جديد - مهتم بالخدمات', 1),
('مريم علي', '0579876543', 'mariam@example.com', 4, 'عميل VIP - عضو ذهبي', 1),
('عبدالرحمن محمد', '0581234567', 'abdulrahman@example.com', 3, 'شريك استراتيجي', 1),
('هند أحمد', '0589876543', 'hind@example.com', 2, 'عميل محتمل - في مرحلة التقييم', 1);

-- حملة تجريبية
INSERT INTO `campaigns` (
    `name`, `description`, `message_template`, `target_group`, `total_contacts`, 
    `status`, `created_by`, `template_id`
) VALUES 
('حملة الترحيب بالعملاء الجدد', 
 'حملة ترحيبية للعملاء الجدد مع عرض خصم 10%', 
 'مرحباً {name}، أهلاً بك في عائلة عملائنا! احصل على خصم 10% على أول طلب باستخدام الكود: WELCOME10', 
 'العملاء المحتملين', 
 0, 
 'draft', 
 1, 
 1);

-- رسائل تجريبية
INSERT INTO `sent_messages` (
    `contact_id`, `phone`, `message`, `status`, `sent_at`, `created_by`
) VALUES 
(1, '0501234567', 'مرحباً أحمد، شكراً لك على اهتمامك بمنتجاتنا', 'delivered', NOW() - INTERVAL 1 HOUR, 1),
(2, '0509876543', 'أهلاً فاطمة، لدينا عرض خاص لك اليوم', 'sent', NOW() - INTERVAL 30 MINUTE, 1),
(3, '0551234567', 'محمد، طلبك جاهز للاستلام', 'read', NOW() - INTERVAL 2 HOUR, 1),
(4, '0559876543', 'سارة، نشكرك على الشراكة المثمرة', 'delivered', NOW() - INTERVAL 3 HOUR, 1),
(5, '0561234567', 'يوسف، لديك خصم VIP خاص ينتهي غداً', 'read', NOW() - INTERVAL 4 HOUR, 1);

-- رسائل واردة تجريبية
INSERT INTO `received_messages` (
    `whatsapp_message_id`, `contact_id`, `phone`, `sender_name`, `message`, `received_at`
) VALUES 
('msg_001', 1, '0501234567', 'أحمد محمد علي', 'شكراً لكم، الخدمة ممتازة!', NOW() - INTERVAL 30 MINUTE),
('msg_002', 3, '0551234567', 'محمد علي أحمد', 'متى يمكنني استلام الطلب؟', NOW() - INTERVAL 1 HOUR),
('msg_003', 5, '0561234567', 'يوسف أحمد علي', 'أريد الاستفادة من العرض', NOW() - INTERVAL 2 HOUR);

-- إشعارات تجريبية
INSERT INTO `notifications` (
    `user_id`, `type`, `title`, `message`, `priority`
) VALUES 
(1, 'success', 'مرحباً بك!', 'تم إعداد النظام بنجاح وهو جاهز للاستخدام', 'normal'),
(1, 'info', 'تحديث النظام', 'تم تحديث قاعدة البيانات إلى الإصدار الأحدث', 'low'),
(1, 'warning', 'فحص الاتصال', 'يرجى التأكد من اتصال WhatsApp', 'high');

-- =====================================================
-- أمان قاعدة البيانات
-- =====================================================

-- إنشاء مستخدم قاعدة بيانات مخصص (يُنفذ بصلاحيات المدير)
-- CREATE USER 'wasys_user'@'localhost' IDENTIFIED BY 'secure_password_here';
-- GRANT SELECT, INSERT, UPDATE, DELETE ON wasys_db.* TO 'wasys_user'@'localhost';
-- GRANT EXECUTE ON wasys_db.* TO 'wasys_user'@'localhost';
-- FLUSH PRIVILEGES;

-- =====================================================
-- التحقق من سلامة البيانات
-- =====================================================

-- فحص سلامة الجداول
CHECK TABLE contacts, campaigns, sent_messages, received_messages;

-- إحصائيات الجداول
SELECT 
    table_name,
    table_rows,
    ROUND(((data_length + index_length) / 1024 / 1024), 2) AS 'Size_MB'
FROM information_schema.tables 
WHERE table_schema = 'wasys_db' 
ORDER BY (data_length + index_length) DESC;

-- =====================================================
-- سجل التثبيت
-- =====================================================

INSERT INTO `activity_log` (
    `action`, `description`, `severity`
) VALUES 
('database_installation', 'تم تثبيت قاعدة البيانات بنجاح - الإصدار 2.0.0', 'medium'),
('initial_data_insertion', 'تم إدراج البيانات الأولية والتجريبية', 'low'),
('system_ready', 'النظام جاهز للاستخدام', 'high');

-- =====================================================
-- تأكيد العمليات
-- =====================================================

COMMIT;

-- إعادة تعيين المتغيرات
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- =====================================================
-- رسالة النجاح والإحصائيات النهائية
-- =====================================================

SELECT 'WaSys Database Installation Completed Successfully!' AS Status;

SELECT 
    'Database Setup Summary' AS Summary,
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = 'wasys_db') AS 'Total Tables Created',
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.VIEWS WHERE TABLE_SCHEMA = 'wasys_db') AS 'Views Created',
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.ROUTINES WHERE ROUTINE_SCHEMA = 'wasys_db' AND ROUTINE_TYPE = 'PROCEDURE') AS 'Procedures Created',
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.ROUTINES WHERE ROUTINE_SCHEMA = 'wasys_db' AND ROUTINE_TYPE = 'FUNCTION') AS 'Functions Created',
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.TRIGGERS WHERE TRIGGER_SCHEMA = 'wasys_db') AS 'Triggers Created',
    (SELECT COUNT(*) FROM INFORMATION_SCHEMA.EVENTS WHERE EVENT_SCHEMA = 'wasys_db') AS 'Events Created';

SELECT 
    'Initial Data Summary' AS Summary,
    (SELECT COUNT(*) FROM users) AS 'Users',
    (SELECT COUNT(*) FROM contact_groups) AS 'Contact Groups',
    (SELECT COUNT(*) FROM message_templates) AS 'Message Templates',
    (SELECT COUNT(*) FROM contacts) AS 'Sample Contacts',
    (SELECT COUNT(*) FROM campaigns) AS 'Sample Campaigns',
    (SELECT COUNT(*) FROM settings) AS 'System Settings';

-- =====================================================
-- ملاحظات مهمة للتثبيت
-- =====================================================

/*
ملاحظات مهمة بعد التثبيت:

1. تأكد من تحديث بيانات الاتصال بقاعدة البيانات في ملف config/database.php

2. قم بتغيير كلمة مرور المدير الافتراضية:
   - اسم المستخدم: admin
   - كلمة المرور: password

3. تحديث الإعدادات في جدول settings حسب احتياجاتك

4. تأكد من صلاحيات الملفات والمجلدات:
   - مجلد uploads قابل للكتابة
   - مجلد logs قابل للكتابة
   - مجلد cache قابل للكتابة
   - مجلد sessions قابل للكتابة

5. تفعيل SSL للموقع لضمان الأمان

6. تفعيل النسخ الاحتياطية التلقائية

7. مراجعة إعدادات البريد الإلكتروني في جدول settings

8. تحديث معلومات الشركة في جدول settings

9. اختبار اتصال WhatsApp Web من لوحة التحكم

10. مراجعة سجلات النظام بانتظام

للدعم الفني: support@wasys.com
التوثيق: https://docs.wasys.com
*/