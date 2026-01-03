<?php
if (!defined('ABSPATH')) exit;

class AIUIC_Admin {
    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        // Initialize default settings if empty
        $this->maybe_init_defaults();
        
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_init', [$this, 'handle_clear_logs']);
        add_action('admin_post_aiuic_delete', [$this, 'handle_delete']);
        add_action('admin_post_aiuic_restore', [$this, 'handle_restore']);
        add_action('admin_post_aiuic_permanent_delete', [$this, 'handle_permanent_delete']);
    }
    
    /**
     * Initialize default settings if not set
     */
    private function maybe_init_defaults() {
        $settings = get_option('aiuic_settings', []);
        
        // If settings are completely empty or missing critical keys, set defaults
        if (empty($settings) || !isset($settings['min_score'])) {
            $defaults = [
                'min_score' => 50,
                'auto_scan' => 0,
                'file_types' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'],
                'exclude_folders' => ''
            ];
            
            $settings = array_merge($defaults, $settings);
            update_option('aiuic_settings', $settings);
        }
    }

    public function add_menu() {
        // Add main menu below Settings (position 81, Settings is at 80)
        add_menu_page('Unused Cleaner','Unused Images','manage_options','aiuic-main',[$this,'page_dashboard'],'dashicons-trash',81);
        add_submenu_page('aiuic-main','Dashboard','Dashboard','manage_options','aiuic-main',[$this,'page_dashboard']);
        add_submenu_page('aiuic-main','Activity Logs','Activity Logs','manage_options','aiuic-logs',[$this,'page_logs']);
        add_submenu_page('aiuic-main','Settings','Settings','manage_options','aiuic-settings',[$this,'page_settings']);
    }

    public function enqueue($hook) {
        // Only load on plugin pages (Envato requirement: proper asset loading)
        if (strpos($hook, 'aiuic') === false) return;
        
        // Enqueue styles and scripts with version for cache busting
        wp_enqueue_style('aiuic-admin', AIUIC_URL . 'admin/css/admin-style.css', [], AIUIC_VERSION);
        wp_enqueue_script('aiuic-admin-js', AIUIC_URL . 'assets/js/admin.js', ['jquery'], AIUIC_VERSION, true);
        wp_localize_script('aiuic-admin-js','aiuic',['ajax_url' => admin_url('admin-ajax.php')]);
    }

    public function page_dashboard() {
        if (!current_user_can('manage_options')) wp_die('Unauthorized');
        
        // Get pagination and filter parameters
        $paged = isset($_GET['paged']) ? max(1, absint($_GET['paged'])) : 1;
        $per_page = isset($_GET['per_page']) ? absint($_GET['per_page']) : 50;
        $per_page = min(500, max(10, $per_page)); // Between 10-500
        
        // Get filter parameters
        $filter_score = isset($_GET['filter_score']) ? absint($_GET['filter_score']) : 0;
        $filter_type = isset($_GET['filter_type']) ? sanitize_text_field($_GET['filter_type']) : '';
        $filter_age = isset($_GET['filter_age']) ? absint($_GET['filter_age']) : 0;
        $search_term = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
        
        // Perform scan (no caching)
        $scanner = AIUIC_Scanner::get_instance();
        $all_results = $scanner->scan();
        
        // Store scan info for display warnings
        $scan_info = $scanner->get_last_scan_info();
        
        // Log the scan operation
        if (!isset($_GET['paged']) && !isset($_GET['s']) && !isset($_GET['filter_score']) && !isset($_GET['filter_type']) && !isset($_GET['filter_age'])) {
            $message = "Manual scan completed";
            $metadata = [
                'total_found' => count($all_results),
                'scan_time' => date('Y-m-d H:i:s'),
                'files_scanned' => isset($scan_info['files_checked']) ? $scan_info['files_checked'] : 0,
                'total_images' => isset($scan_info['total_images']) ? $scan_info['total_images'] : 0
            ];
            AIUIC_Logger::log('scan', $message, $metadata);
        }
        
        // Apply additional filters
        $filtered_results = $all_results;
        
        // Search filter
        if (!empty($search_term)) {
            $filtered_results = array_filter($filtered_results, function($item) use ($search_term) {
                return stripos($item['name'], $search_term) !== false;
            });
        }
        
        // Score filter (additional to settings minimum)
        if ($filter_score > 0) {
            $filtered_results = array_filter($filtered_results, function($item) use ($filter_score) {
                return $item['score'] >= $filter_score;
            });
        }
        
        // File type filter
        if (!empty($filter_type)) {
            $filtered_results = array_filter($filtered_results, function($item) use ($filter_type) {
                $ext = strtolower(pathinfo($item['name'], PATHINFO_EXTENSION));
                return $ext === $filter_type;
            });
        }
        
        // Age filter (in days)
        if ($filter_age > 0) {
            $filtered_results = array_filter($filtered_results, function($item) use ($filter_age) {
                return $item['age_days'] >= $filter_age;
            });
        }
        
        // Calculate pagination
        $total_items = count($filtered_results);
        $total_pages = ceil($total_items / $per_page);
        $offset = ($paged - 1) * $per_page;
        
        // Slice results for current page
        $results = array_slice($filtered_results, $offset, $per_page);
        
        // Prepare pagination data
        $pagination = [
            'total_items' => $total_items,
            'total_pages' => $total_pages,
            'current_page' => $paged,
            'per_page' => $per_page,
            'showing_from' => $total_items > 0 ? $offset + 1 : 0,
            'showing_to' => min($offset + $per_page, $total_items)
        ];
        
        // Make filtered_results available to view for correct stats calculation
        include AIUIC_DIR . 'admin/views/dashboard.php';
    }
    
    public function page_logs() {
        if (!current_user_can('manage_options')) wp_die('Unauthorized');
        include AIUIC_DIR . 'admin/views/logs.php';
    }
    
    public function page_settings() {
        if (!current_user_can('manage_options')) wp_die('Unauthorized');
        include AIUIC_DIR . 'admin/views/settings.php';
    }

    public function register_settings() {
        register_setting('aiuic_settings_group', 'aiuic_settings', [$this, 'sanitize_settings']);

        // Main Scan Settings Section
        add_settings_section(
            'aiuic_main_section',
            'Scan Settings',
            [$this, 'section_callback'],
            'aiuic-settings'
        );

        add_settings_field(
            'min_score',
            'Minimum Score Threshold',
            [$this, 'min_score_callback'],
            'aiuic-settings',
            'aiuic_main_section'
        );

        add_settings_field(
            'auto_scan',
            'Automatic Scanning',
            [$this, 'auto_scan_callback'],
            'aiuic-settings',
            'aiuic_main_section'
        );

        add_settings_field(
            'file_types',
            'Image File Types',
            [$this, 'file_types_callback'],
            'aiuic-settings',
            'aiuic_main_section'
        );

        add_settings_field(
            'exclude_folders',
            'Exclude Folders',
            [$this, 'exclude_folders_callback'],
            'aiuic-settings',
            'aiuic_main_section'
        );

        // Envato requirement: Option to delete data on uninstall
        add_settings_field(
            'delete_on_uninstall',
            'Delete Data on Uninstall',
            [$this, 'delete_on_uninstall_callback'],
            'aiuic-settings',
            'aiuic_main_section'
        );
    }

    public function section_callback() {
        echo '<p>Configure how the plugin scans for unused images. The scoring system analyzes multiple factors to predict if an image is unused.</p>';
    }

    public function min_score_callback() {
        $options = get_option('aiuic_settings', []);
        $value = isset($options['min_score']) ? $options['min_score'] : 50;
        ?>
        <div class="aiuic-settings-slider-wrapper">
            <input type="range" name="aiuic_settings[min_score]" id="min_score_range" 
                   value="<?php echo esc_attr($value); ?>" min="0" max="100" step="5" 
                   class="aiuic-slider-input" oninput="document.getElementById('min_score_value').textContent = this.value" />
            <strong id="min_score_value" class="aiuic-slider-value"><?php echo $value; ?></strong>
        </div>
        <p class="description">
            <strong>Score Explained:</strong> The system analyzes file patterns, age, size, and naming conventions to calculate a score (0-100).
            <br>• <strong>0-39:</strong> Low confidence (may be in use)
            <br>• <strong>40-69:</strong> Medium confidence (review carefully)
            <br>• <strong>70-100:</strong> High confidence (likely unused - e.g., auto-generated thumbnails, old files)
            <br><br>Only images with scores <strong><?php echo $value; ?> or higher</strong> will be shown in the dashboard.
        </p>
        <?php
    }

    public function auto_scan_callback() {
        $options = get_option('aiuic_settings', []);
        $auto_scan_enabled = isset($options['auto_scan']) && $options['auto_scan'];
        $checked = $auto_scan_enabled ? 'checked' : '';
        
        // Get next scheduled scan time ONLY if auto scan is enabled
        $next_scan = false;
        $next_scan_text = '';
        $next_scan_date = '';
        
        if ($auto_scan_enabled) {
            $next_scan = wp_next_scheduled('aiuic_weekly_scan');
            if ($next_scan) {
                $time_until = human_time_diff($next_scan, current_time('timestamp'));
                $next_scan_date = date_i18n('l, F j, Y \a\t g:i A', $next_scan);
                $next_scan_text = ' (Next scan: ' . $time_until . ' from now)';
            }
        }
        ?>
        <label class="aiuic-auto-scan-label">
            <input type="checkbox" name="aiuic_settings[auto_scan]" value="1" <?php echo $checked; ?> 
                   id="aiuic_auto_scan_toggle" />
            <strong>Enable weekly automatic scanning</strong>
            <?php if ($auto_scan_enabled && $next_scan_text): ?>
                <span class="dashicons dashicons-clock aiuic-icon-info"></span>
                <span class="aiuic-next-scan-text"><?php echo $next_scan_text; ?></span>
            <?php endif; ?>
        </label>
        
        <?php if ($auto_scan_enabled && $next_scan_date): ?>
        <div class="aiuic-schedule-notice">
            <p>
                <span class="dashicons dashicons-calendar-alt"></span>
                <strong>Scheduled:</strong> <?php echo $next_scan_date; ?>
            </p>
        </div>
        <?php endif; ?>
        
        <div class="aiuic-auto-scan-info">
            <p><strong>What happens during automatic scans:</strong></p>
            <ul>
                <li><strong>Runs every Sunday at 2:00 AM</strong> (site timezone - low traffic time)</li>
                <li><strong>No files are deleted</strong> - this is scan-only for monitoring</li>
                <li><strong>Results are logged</strong> in the Activity Log</li>
                <li><strong>Email notification</strong> sent to site admin with summary (count + total size)</li>
                <li><strong>Uses current settings</strong> (minimum score, file types, age filters, etc.)</li>
            </ul>
            
            <p>
                <strong>Pro Tip:</strong> Enable this to track unused images growth over time. Review logs weekly and manually delete candidates from the dashboard.
            </p>
        </div>
        
        <?php if (!$checked): ?>
        <p class="description aiuic-settings-description-warning">
            <span class="dashicons dashicons-warning aiuic-icon-danger"></span>
            <strong>Currently disabled. No automatic scans will run. You can still manually scan from the Dashboard.</strong>
        </p>
        <?php endif; ?>
        <?php
    }

    public function file_types_callback() {
        $options = get_option('aiuic_settings', []);
        $types = isset($options['file_types']) ? $options['file_types'] : ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
        $all_types = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'ico'];
        
        foreach ($all_types as $type) {
            $checked = in_array($type, $types) ? 'checked' : '';
            echo '<label class="aiuic-file-type-label">';
            echo '<input type="checkbox" name="aiuic_settings[file_types][]" value="' . esc_attr($type) . '" ' . $checked . ' /> ';
            echo strtoupper($type);
            echo '</label>';
        }
        echo '<p class="description">Select which image types to scan for</p>';
    }

    public function exclude_folders_callback() {
        $options = get_option('aiuic_settings', []);
        $value = isset($options['exclude_folders']) ? $options['exclude_folders'] : '';
        ?>
        <textarea name="aiuic_settings[exclude_folders]" rows="3" class="large-text" placeholder="e.g., my-folder, another-folder"><?php echo esc_textarea($value); ?></textarea>
        <p class="description">Comma-separated list of folder names to exclude from scanning (within uploads directory)</p>
        <?php
    }

    /**
     * Callback for Delete Data on Uninstall option
     * 
     * Per Envato Requirements:
     * - Plugin must NOT delete data on uninstall without user consent
     * - User must opt-in to data deletion
     * - Must receive confirmation before deleting data
     */
    public function delete_on_uninstall_callback() {
        $options = get_option('aiuic_settings', []);
        $delete_on_uninstall = isset($options['delete_on_uninstall']) && $options['delete_on_uninstall'];
        $checked = $delete_on_uninstall ? 'checked' : '';
        ?>
        <label class="aiuic-danger-label">
            <input type="checkbox" name="aiuic_settings[delete_on_uninstall]" value="1" <?php echo $checked; ?> />
            <strong>Delete all plugin data when uninstalling</strong>
        </label>
        <p class="description" style="color: #d63638;">
            <span class="dashicons dashicons-warning"></span>
            <strong>Warning:</strong> If enabled, uninstalling this plugin will permanently delete:
        </p>
        <ul class="description" style="margin-left: 25px; color: #646970;">
            <li>• All plugin settings and configuration</li>
            <li>• Activity logs and scan history</li>
        </ul>
        <p class="description">
            <strong>Note:</strong> Backup files in <code>wp-content/uploads/wp-unused-backup/</code> will NOT be deleted automatically.
            <br>You can manually delete the backup folder if desired.
        </p>
        <p class="description">
            <strong>Recommended:</strong> Keep this disabled to preserve your settings if you reinstall the plugin later.
        </p>
        <?php
    }

    public function sanitize_settings($input) {
        $sanitized = [];
        
        // Min score threshold
        if (isset($input['min_score'])) {
            $sanitized['min_score'] = absint($input['min_score']);
            if ($sanitized['min_score'] > 100) $sanitized['min_score'] = 100;
        }
        
        // Auto scan
        $sanitized['auto_scan'] = isset($input['auto_scan']) ? 1 : 0;
        
        // File types
        if (isset($input['file_types']) && is_array($input['file_types'])) {
            $sanitized['file_types'] = array_map('sanitize_text_field', $input['file_types']);
        } else {
            $sanitized['file_types'] = ['jpg', 'jpeg', 'png', 'gif'];
        }
        
        // Exclude folders
        if (isset($input['exclude_folders'])) {
            $sanitized['exclude_folders'] = sanitize_textarea_field($input['exclude_folders']);
        }
        
        // Delete on uninstall
        $sanitized['delete_on_uninstall'] = isset($input['delete_on_uninstall']) ? 1 : 0;
        
        return $sanitized;
    }

    // Handle delete action
    public function handle_delete() {
        if (!current_user_can('manage_options')) wp_die('Unauthorized');
        check_admin_referer('aiuic_delete_action','aiuic_nonce');

        $files = isset($_POST['files']) ? (array) $_POST['files'] : [];
        
        // Validation: ensure files array is not empty
        if (empty($files)) {
            wp_safe_redirect(admin_url('admin.php?page=aiuic-main&error=nofiles'));
            exit;
        }

        // Validation: limit to reasonable number
        if (count($files) > 500) {
            wp_safe_redirect(admin_url('admin.php?page=aiuic-main&error=toolarge'));
            exit;
        }

        $backup = AIUIC_Backup::get_instance();
        $success_count = 0;
        $failed_count = 0;
        $upload_base = wp_normalize_path(wp_get_upload_dir()['basedir']);
        $deleted_files = [];
        $failed_files = [];
        $total_size = 0;
        
        foreach ($files as $file) {
            $file = AIUIC_Helpers::sanitize_path($file);
            $file = wp_normalize_path($file);
            
            // Additional validation: ensure file is in uploads directory
            if (strpos($file, $upload_base) !== 0) {
                error_log("AIUIC: File outside uploads directory: {$file}");
                $failed_files[] = basename($file) . ' (invalid path)';
                $failed_count++;
                continue; // Skip files outside uploads
            }
            
            // Ensure file exists
            if (!file_exists($file)) {
                error_log("AIUIC: File does not exist: {$file}");
                $failed_files[] = basename($file) . ' (not found)';
                $failed_count++;
                continue;
            }
            
            // Check if it's an image file by extension (more reliable than getimagesize)
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'ico'];
            
            if (!in_array($ext, $allowed_exts)) {
                error_log("AIUIC: Not an allowed image type: {$file}");
                $failed_files[] = basename($file) . ' (invalid type)';
                $failed_count++;
                continue;
            }
            
            // Track size before deletion
            $size = filesize($file);
            
            // Move to backup
            $result = $backup->move_to_backup($file);
            if ($result) {
                $success_count++;
                $deleted_files[] = basename($file);
                $total_size += $size;
            } else {
                error_log("AIUIC: Failed to backup file: {$file}");
                // Check file ownership
                $file_owner = function_exists('posix_getpwuid') ? @posix_getpwuid(@fileowner($file)) : null;
                $reason = 'permission denied';
                if ($file_owner && isset($file_owner['name']) && $file_owner['name'] !== 'www-data') {
                    $reason = 'owned by ' . $file_owner['name'];
                }
                $failed_files[] = basename($file) . ' (' . $reason . ')';
                $failed_count++;
            }
        }
        
        // Log the deletion
        if ($success_count > 0) {
            $message = "Deleted {$success_count} image(s)";
            $metadata = [
                'count' => $success_count,
                'total_size' => size_format($total_size),
                'files' => implode(', ', array_slice($deleted_files, 0, 5)) . ($success_count > 5 ? '...' : '')
            ];
            AIUIC_Logger::log('delete', $message, $metadata);
        }
        
        // Build redirect URL with status
        $redirect_url = admin_url('admin.php?page=aiuic-main&deleted=' . $success_count);
        if ($failed_count > 0) {
            $redirect_url .= '&failed=' . $failed_count;
            $redirect_url .= '&failed_files=' . urlencode(implode('|', array_slice($failed_files, 0, 3)));
        }
        
        wp_safe_redirect($redirect_url);
        exit;
    }

    public function handle_restore() {
        if (!current_user_can('manage_options')) wp_die('Unauthorized');
        check_admin_referer('aiuic_restore_action','aiuic_nonce');

        $files = isset($_POST['backup_files']) ? (array) $_POST['backup_files'] : [];
        
        // Validation: ensure files array is not empty
        if (empty($files)) {
            wp_safe_redirect(admin_url('admin.php?page=aiuic-main&error=nofiles'));
            exit;
        }

        // Validation: limit to reasonable number
        if (count($files) > 500) {
            wp_safe_redirect(admin_url('admin.php?page=aiuic-main&error=toolarge'));
            exit;
        }

        $backup = AIUIC_Backup::get_instance();
        $success_count = 0;
        $restored_files = [];
        $total_size = 0;
        
        foreach ($files as $file) {
            // Sanitize filename only (basename)
            $file = basename($file);
            
            // Get file size before restoring
            $backup_dir = wp_get_upload_dir()['basedir'] . '/wp-unused-backup';
            $backup_path = $backup_dir . '/' . $file;
            if (file_exists($backup_path)) {
                $total_size += filesize($backup_path);
            }
            
            if ($backup->restore_from_backup($file)) {
                $success_count++;
                $restored_files[] = $file;
            }
        }
        
        // Log the restoration
        if ($success_count > 0) {
            $message = "Restored {$success_count} image(s)";
            $metadata = [
                'count' => $success_count,
                'total_size' => size_format($total_size),
                'files' => implode(', ', array_slice($restored_files, 0, 5)) . ($success_count > 5 ? '...' : '')
            ];
            AIUIC_Logger::log('restore', $message, $metadata);
        }
        
        wp_safe_redirect(admin_url('admin.php?page=aiuic-main&restored=' . $success_count));
        exit;
    }

    public function handle_permanent_delete() {
        if (!current_user_can('manage_options')) wp_die('Unauthorized');
        check_admin_referer('aiuic_permanent_delete_action','aiuic_nonce');

        $files = isset($_POST['permanent_delete_files']) ? (array) $_POST['permanent_delete_files'] : [];
        
        // Validation: ensure files array is not empty
        if (empty($files)) {
            wp_safe_redirect(admin_url('admin.php?page=aiuic-main&error=nofiles'));
            exit;
        }

        // Validation: limit to reasonable number
        if (count($files) > 500) {
            wp_safe_redirect(admin_url('admin.php?page=aiuic-main&error=toolarge'));
            exit;
        }

        $backup_dir = wp_get_upload_dir()['basedir'] . '/wp-unused-backup';
        $success_count = 0;
        $deleted_files = [];
        $total_size = 0;
        
        foreach ($files as $file) {
            // Sanitize filename only (basename)
            $file = basename($file);
            $backup_path = $backup_dir . '/' . $file;
            
            // Verify file exists and is within backup directory
            if (file_exists($backup_path) && strpos(realpath($backup_path), realpath($backup_dir)) === 0) {
                // Get file size before deleting
                $total_size += filesize($backup_path);
                
                // Permanently delete the file
                if (@unlink($backup_path)) {
                    $success_count++;
                    $deleted_files[] = $file;
                    
                    // Also remove from metadata
                    $backup_instance = AIUIC_Backup::get_instance();
                    $backup_instance->remove_metadata($file);
                }
            }
        }
        
        // Log the permanent deletion
        if ($success_count > 0) {
            $message = "Permanently deleted {$success_count} backup file(s)";
            $metadata = [
                'count' => $success_count,
                'total_size' => size_format($total_size),
                'files' => implode(', ', array_slice($deleted_files, 0, 5)) . ($success_count > 5 ? '...' : '')
            ];
            AIUIC_Logger::log('permanent_delete', $message, $metadata);
        }
        
        wp_safe_redirect(admin_url('admin.php?page=aiuic-main&permanent_deleted=' . $success_count));
        exit;
    }

    public function handle_clear_logs() {
        // Only handle on logs page with clear action
        if (!isset($_GET['page']) || $_GET['page'] !== 'aiuic-logs') {
            return;
        }
        
        if (!isset($_GET['action']) || $_GET['action'] !== 'clear_logs') {
            return;
        }
        
        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die('You do not have sufficient permissions to access this page.');
        }
        
        // Verify nonce
        if (!isset($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'aiuic_clear_logs')) {
            wp_die('Security check failed. Please try again.');
        }
        
        // Clear logs
        global $wpdb;
        $table = $wpdb->prefix . 'aiuic_logs';
        $wpdb->query("TRUNCATE TABLE {$table}");
        
        // Redirect back to logs page with success message
        wp_safe_redirect(admin_url('admin.php?page=aiuic-logs&cleared=1'));
        exit;
    }
}
