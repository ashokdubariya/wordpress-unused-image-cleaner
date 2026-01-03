<?php
if (!defined('ABSPATH')) exit;

class AIUIC_Cron {
    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function activate() {
        // Initialize default settings if not already set
        $settings = get_option('aiuic_settings', []);
        
        // Set defaults for new installations
        $defaults = [
            'min_score' => 50,  // Medium-high confidence default
            'auto_scan' => 0,   // Disabled by default (user should enable manually)
            'file_types' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
            'exclude_folders' => ''
        ];
        
        // Merge with existing settings (preserve user changes)
        $settings = array_merge($defaults, $settings);
        update_option('aiuic_settings', $settings);
        
        // Check if auto scan is enabled in settings
        $auto_scan_enabled = isset($settings['auto_scan']) ? $settings['auto_scan'] : 0;
        
        if ($auto_scan_enabled && !wp_next_scheduled('aiuic_weekly_scan')) {
            // Schedule for next Sunday at 2:00 AM (site timezone)
            $next_sunday = self::get_next_scan_time();
            wp_schedule_event($next_sunday, 'weekly', 'aiuic_weekly_scan');
        }
    }
    
    /**
     * Get next scheduled scan time (Sunday 2:00 AM in site timezone)
     */
    public static function get_next_scan_time() {
        $current_time = current_time('timestamp');
        $current_day = (int) date('w', $current_time); // 0=Sunday, 6=Saturday
        
        // Calculate days until next Sunday
        if ($current_day === 0) {
            // Today is Sunday, check if it's past 2 AM
            $today_2am = strtotime('today 2:00 AM', $current_time);
            if ($current_time < $today_2am) {
                // Before 2 AM today, schedule for today
                return $today_2am;
            } else {
                // Past 2 AM, schedule for next Sunday
                $days_until = 7;
            }
        } else {
            // Calculate days until next Sunday
            $days_until = 7 - $current_day;
        }
        
        // Get next Sunday at 2:00 AM
        return strtotime("+{$days_until} days 2:00 AM", strtotime('today', $current_time));
    }

    public static function deactivate() {
        wp_clear_scheduled_hook('aiuic_weekly_scan');
    }

    public function __construct() {
        add_action('aiuic_weekly_scan', [$this, 'do_weekly_scan']);
        add_action('update_option_aiuic_settings', [$this, 'handle_settings_update'], 10, 2);
    }
    
    // Handle enabling/disabling cron when settings change
    public function handle_settings_update($old_value, $new_value) {
        $old_auto = isset($old_value['auto_scan']) ? $old_value['auto_scan'] : 0;
        $new_auto = isset($new_value['auto_scan']) ? $new_value['auto_scan'] : 0;
        
        // If auto scan was enabled
        if ($new_auto && !$old_auto) {
            if (!wp_next_scheduled('aiuic_weekly_scan')) {
                // Schedule for next Sunday at 2:00 AM
                $next_sunday = self::get_next_scan_time();
                wp_schedule_event($next_sunday, 'weekly', 'aiuic_weekly_scan');
            }
        }
        // If auto scan was disabled
        elseif (!$new_auto && $old_auto) {
            wp_clear_scheduled_hook('aiuic_weekly_scan');
        }
    }

    public function do_weekly_scan() {
        $scanner = AIUIC_Scanner::get_instance();
        $results = $scanner->scan();
        
        // Calculate total size
        $total_size = 0;
        foreach ($results as $r) {
            $total_size += isset($r['size']) ? $r['size'] : 0;
        }
        
        // Log the scan with metadata
        $message = 'Automatic weekly scan completed';
        $metadata = [
            'found' => count($results),
            'total_size' => size_format($total_size),
            'threshold' => get_option('aiuic_settings')['min_score'] ?? 0
        ];
        
        AIUIC_Logger::log('cron', $message, $metadata);
        
        // Send email notification to admin
        $admin_email = get_option('admin_email');
        $subject = 'Unused Image Cleaner - Weekly Scan Report';
        $body = "Automatic scan completed:\n\n";
        $body .= "Found: " . count($results) . " unused images\n";
        $body .= "Total Size: " . size_format($total_size) . "\n";
        $body .= "View details: " . admin_url('admin.php?page=aiuic-logs') . "\n";
        
        wp_mail($admin_email, $subject, $body);
    }
}
