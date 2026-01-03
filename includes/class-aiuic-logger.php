<?php
if (!defined('ABSPATH')) exit;

class AIUIC_Logger {
    private static $instance = null;
    private $table;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'aiuic_logs';
        $this->maybe_create_table();
    }

    public function maybe_create_table() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE IF NOT EXISTS {$this->table} (
            id BIGINT NOT NULL AUTO_INCREMENT,
            action VARCHAR(32) NOT NULL,
            message TEXT NOT NULL,
            metadata TEXT NULL,
            user_id BIGINT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id)
        ) {$charset_collate};";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        
        // Check if we need to add new columns to existing table
        $columns = $wpdb->get_results("SHOW COLUMNS FROM {$this->table}");
        $column_names = array_column($columns, 'Field');
        
        if (!in_array('message', $column_names)) {
            $wpdb->query("ALTER TABLE {$this->table} ADD COLUMN message TEXT NOT NULL AFTER action");
        }
        if (!in_array('metadata', $column_names)) {
            $wpdb->query("ALTER TABLE {$this->table} ADD COLUMN metadata TEXT NULL AFTER message");
        }
    }

    public static function log($action, $message, $metadata = null) {
        global $wpdb;
        $table = $wpdb->prefix . 'aiuic_logs';
        
        $data = [
            'action' => $action,
            'message' => $message,
            'metadata' => is_array($metadata) ? json_encode($metadata) : $metadata,
            'user_id' => get_current_user_id(),
            'created_at' => current_time('mysql')
        ];
        
        $wpdb->insert($table, $data);
    }
}
