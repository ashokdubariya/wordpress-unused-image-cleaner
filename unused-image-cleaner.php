<?php
/**
 * Plugin Name: Unused Image Cleaner
 * Description: A smart, lightweight plugin that helps you identify and safely clean unused images from your WordPress uploads folder. Featuring an heuristic scoring system, built-in backup and restore, a clean admin dashboard, and automated scheduled scans for worry-free maintenance.
 * Version: 1.0.0
 * Author: Ashokkumar Dubariya
 * Text Domain: unused-image-cleaner
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.8
 * Requires PHP: 7.0
 */

if (!defined('ABSPATH')) exit;

define('AIUIC_DIR', plugin_dir_path(__FILE__));
define('AIUIC_URL', plugin_dir_url(__FILE__));
define('AIUIC_VERSION', '1.0.0');

// Load core functionality (always needed)
require_once AIUIC_DIR . 'includes/class-aiuic-helpers.php';
require_once AIUIC_DIR . 'includes/class-aiuic-scanner.php';
require_once AIUIC_DIR . 'includes/class-aiuic-ai-score.php';
require_once AIUIC_DIR . 'includes/class-aiuic-backup.php';
require_once AIUIC_DIR . 'includes/class-aiuic-logger.php';
require_once AIUIC_DIR . 'includes/class-aiuic-cron.php';

// Load admin functionality only in admin (Envato requirement)
if (is_admin()) {
    require_once AIUIC_DIR . 'admin/class-aiuic-admin.php';
}

// Init
function aiuic_init_plugin() {
    // Initialize admin only if in admin area
    if (is_admin()) {
        AIUIC_Admin::get_instance();
    }
    
    // Core functionality initialization
    AIUIC_Scanner::get_instance();
    AIUIC_Backup::get_instance();
    AIUIC_Logger::get_instance();
    AIUIC_Cron::get_instance();
}
add_action('plugins_loaded', 'aiuic_init_plugin');

// Activation / Deactivation hooks
register_activation_hook(__FILE__, ['AIUIC_Cron', 'activate']);
register_deactivation_hook(__FILE__, ['AIUIC_Cron', 'deactivate']);

// Add Settings link on plugins page
function aiuic_add_settings_link($links) {
    $settings_link = '<a href="' . admin_url('admin.php?page=aiuic-settings') . '">' . __('Settings', 'unused-image-cleaner') . '</a>';
    array_unshift($links, $settings_link);
    return $links;
}
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'aiuic_add_settings_link');
