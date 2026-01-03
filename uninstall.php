<?php
/**
 * Uninstall Handler for Unused Image Cleaner
 * 
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Check if user has opted-in to delete data on uninstall (set in plugin settings)
$settings = get_option('aiuic_settings', []);
$delete_on_uninstall = isset($settings['delete_on_uninstall']) && $settings['delete_on_uninstall'] === true;

if ($delete_on_uninstall) {    
    // Delete plugin settings
    delete_option('aiuic_settings');
    
    // Delete logs table
    global $wpdb;
    $log_table = $wpdb->prefix . 'aiuic_logs';
    $wpdb->query("DROP TABLE IF EXISTS {$log_table}");
    
    // Delete transients
    delete_transient('aiuic_last_scan');
}