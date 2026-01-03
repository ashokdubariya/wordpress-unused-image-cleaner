<?php
if (!defined('ABSPATH')) exit;
// $results variable available from admin class

$deleted = isset($_GET['deleted']) ? (int)$_GET['deleted'] : 0;
$restored = isset($_GET['restored']) ? (int)$_GET['restored'] : 0;
$permanent_deleted = isset($_GET['permanent_deleted']) ? (int)$_GET['permanent_deleted'] : 0;
$failed = isset($_GET['failed']) ? (int)$_GET['failed'] : 0;
$failed_files = isset($_GET['failed_files']) ? explode('|', $_GET['failed_files']) : [];
$settings = get_option('aiuic_settings', []);

// Get actual min_score being used (must match scanner default)
$min_score = isset($settings['min_score']) ? (int)$settings['min_score'] : 50;

// Calculate total size from ALL filtered results, not just paginated ones
$total_size = 0;
if (isset($filtered_results)) {
    foreach($filtered_results as $r) {
        $total_size += $r['size'];
    }
} else {
    // Fallback if filtered_results not available
    foreach($results as $r) {
        $total_size += $r['size'];
    }
}
?>
<div class="wrap aiuic-wrap">
    <div class="aiuic-header">
        <div>
            <h1>
                <span class="dashicons dashicons-trash"></span>
                Unused Image Cleaner
            </h1>
            <p class="aiuic-subtitle">Intelligent image cleanup with heuristic scoring and safe backup system.</p>
        </div>
    </div>

    <?php if ($deleted): ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <span class="dashicons dashicons-yes-alt aiuic-icon-success"></span>
                <strong>Success!</strong> <?php echo number_format($deleted); ?> image(s) safely moved to backup folder. 
                You can restore them anytime from the Backup & Restore section below.
            </p>
        </div>
    <?php endif; ?>
    
    <?php if ($failed): ?>
        <div class="notice notice-error is-dismissible">
            <p>
                <span class="dashicons dashicons-warning"></span>
                <strong>Permission Error!</strong> <?php echo number_format($failed); ?> file(s) could not be moved to backup due to file ownership issues.
                <?php if (!empty($failed_files)): ?>
                    <br><strong>Failed files:</strong> <?php echo esc_html(implode(', ', $failed_files)); ?>
                    <?php if ($failed > count($failed_files)): ?>
                        ... and <?php echo $failed - count($failed_files); ?> more
                    <?php endif; ?>
                <?php endif; ?>
            </p>
            <p style="margin-top: 12px; padding: 12px; background: #fff3cd; border-left: 4px solid #ffc107;">
                <strong>Fix:</strong> These files are owned by a different user and cannot be deleted by WordPress.<br>
                <strong>Solution:</strong> Run this command in your terminal to fix ownership:<br>
                <code style="background: #f0f0f1; padding: 4px 8px; display: inline-block; margin-top: 8px;">
                    sudo chown -R www-data:www-data /var/www/html/wordpress/wordpress_683/wp-content/uploads/
                </code><br>
                <small style="color: #666; margin-top: 8px; display: block;">This will change the owner of all files to www-data (the web server user), allowing WordPress to manage them.</small>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($restored): ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <span class="dashicons dashicons-backup aiuic-icon-success"></span>
                <strong>Restored!</strong> <?php echo number_format($restored); ?> image(s) have been successfully restored to their original locations.
            </p>
        </div>
    <?php endif; ?>

    <?php if ($permanent_deleted): ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <span class="dashicons dashicons-warning aiuic-icon-warning"></span>
                <strong>Permanently Deleted!</strong> <?php echo number_format($permanent_deleted); ?> backup file(s) have been permanently removed from the server and cannot be recovered.
            </p>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <?php if ($_GET['error'] === 'nofiles'): ?>
            <div class="notice notice-error is-dismissible">
                <p>
                    <span class="dashicons dashicons-dismiss aiuic-icon-danger"></span>
                    <strong>Error:</strong> No files were selected. Please select at least one file to continue.
                </p>
            </div>
        <?php elseif ($_GET['error'] === 'toolarge'): ?>
            <div class="notice notice-error is-dismissible">
                <p>
                    <span class="dashicons dashicons-warning aiuic-icon-danger"></span>
                    <strong>Error:</strong> Too many files selected (maximum 500 per operation). Please select fewer files and try again.
                </p>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php 
    // Show info notice for large sites
    if (isset($scan_info) && isset($scan_info['total_images']) && $scan_info['total_images'] > 20000): 
        $scan_limited = isset($scan_info['scan_limited']) && $scan_info['scan_limited'];
        $candidates = $scan_info['candidates_found'];
    ?>
        <div class="notice notice-info aiuic-notice-spacing">
            <p>
                <span class="dashicons dashicons-performance"></span>
                <strong>Smart Scan for Large Sites:</strong> Your site has <?php echo number_format($scan_info['total_images']); ?> total images.
                <?php if ($scan_limited): ?>
                    We scanned <?php echo number_format($scan_info['files_checked']); ?> files and found <strong><?php echo number_format($candidates); ?> unused images</strong> matching your threshold (<?php echo $min_score; ?>+).
                <?php else: ?>
                    All files were scanned - found <strong><?php echo number_format($candidates); ?> unused images</strong> (score <?php echo $min_score; ?>+).
                <?php endif; ?>
                <br>
                <small>
                    <strong>🚀 Performance Tips:</strong> 
                    • High thresholds (70-95) scan 10-20x faster by skipping low-scoring files
                    • We check 2,000-3,000 files per scan to prevent timeouts
                    • Refresh the page to scan the next batch of files
                    <?php if ($candidates >= 500): ?>
                    <br><strong>✅ Great!</strong> We found plenty of candidates. Start deleting these, then scan again for more.
                    <?php endif; ?>
                </small>
            </p>
        </div>
    <?php endif; ?>

    <div class="aiuic-stats-cards">
        <div class="aiuic-stat-card">
            <div class="aiuic-stat-icon dashicons dashicons-images-alt2"></div>
            <div class="aiuic-stat-content">
                <div class="aiuic-stat-value"><?php echo isset($pagination) ? number_format($pagination['total_items']) : count($results); ?></div>
                <div class="aiuic-stat-label">Unused Images Found</div>
            </div>
        </div>
        <div class="aiuic-stat-card">
            <div class="aiuic-stat-icon dashicons dashicons-database"></div>
            <div class="aiuic-stat-content">
                <div class="aiuic-stat-value"><?php echo size_format($total_size); ?></div>
                <div class="aiuic-stat-label">Total Size</div>
            </div>
        </div>
        <div class="aiuic-stat-card">
            <div class="aiuic-stat-icon dashicons dashicons-filter"></div>
            <div class="aiuic-stat-content">
                <div class="aiuic-stat-value"><?php echo $min_score; ?>+</div>
                <div class="aiuic-stat-label">Score Threshold</div>
            </div>
        </div>
    </div>

    <?php if (count($results) > 0 || !empty($_GET['s']) || !empty($_GET['filter_score']) || !empty($_GET['filter_type']) || !empty($_GET['filter_age'])): ?>
        <div class="aiuic-section">
            <div class="aiuic-section-header">
                <h2>
                    <span class="dashicons dashicons-images-alt2"></span>
                    Candidate Unused Images
                    <?php if (isset($pagination)): ?>
                        <span class="aiuic-total-count">
                            (<?php echo number_format($pagination['total_items']); ?> total)
                        </span>
                    <?php endif; ?>
                </h2>
                <p class="description">Review carefully before deleting. Images will be moved to backup folder, not permanently deleted.</p>
            </div>

            <!-- Advanced Filters -->
            <div class="aiuic-filters-bar">
                <form method="get" action="" class="aiuic-filters-form">
                    <input type="hidden" name="page" value="aiuic-main" />
                    
                    <div class="aiuic-filter-group">
                        <label for="filter-search">
                            <span class="dashicons dashicons-search"></span>
                            Search:
                        </label>
                        <input type="text" id="filter-search" name="s" value="<?php echo esc_attr(isset($_GET['s']) ? $_GET['s'] : ''); ?>" placeholder="Filename..." />
                    </div>
                    
                    <div class="aiuic-filter-group">
                        <label for="filter-score">
                            <span class="dashicons dashicons-chart-line aiuic-dashicon-sm"></span>
                            Min Score:
                        </label>
                        <select id="filter-score" name="filter_score" title="Filter by minimum confidence score">
                            <option value="0" <?php selected(isset($_GET['filter_score']) ? $_GET['filter_score'] : 0, 0); ?>>All Scores</option>
                            <option value="40" <?php selected(isset($_GET['filter_score']) ? $_GET['filter_score'] : 0, 40); ?>>40+ (Medium Confidence)</option>
                            <option value="60" <?php selected(isset($_GET['filter_score']) ? $_GET['filter_score'] : 0, 60); ?>>60+ (High Confidence)</option>
                            <option value="80" <?php selected(isset($_GET['filter_score']) ? $_GET['filter_score'] : 0, 80); ?>>80+ (Very High Confidence)</option>
                        </select>
                    </div>
                    
                    <div class="aiuic-filter-group">
                        <label for="filter-type">
                            <span class="dashicons dashicons-format-image aiuic-dashicon-sm"></span>
                            File Type:
                        </label>
                        <select id="filter-type" name="filter_type" title="Filter by image file type">
                            <option value="" <?php selected(isset($_GET['filter_type']) ? $_GET['filter_type'] : '', ''); ?>>All Types</option>
                            <option value="jpg" <?php selected(isset($_GET['filter_type']) ? $_GET['filter_type'] : '', 'jpg'); ?>>JPG/JPEG</option>
                            <option value="png" <?php selected(isset($_GET['filter_type']) ? $_GET['filter_type'] : '', 'png'); ?>>PNG</option>
                            <option value="gif" <?php selected(isset($_GET['filter_type']) ? $_GET['filter_type'] : '', 'gif'); ?>>GIF</option>
                            <option value="webp" <?php selected(isset($_GET['filter_type']) ? $_GET['filter_type'] : '', 'webp'); ?>>WebP</option>
                            <option value="svg" <?php selected(isset($_GET['filter_type']) ? $_GET['filter_type'] : '', 'svg'); ?>>SVG</option>
                        </select>
                    </div>
                    
                    <div class="aiuic-filter-group">
                        <label for="filter-age">
                            <span class="dashicons dashicons-calendar-alt aiuic-dashicon-sm"></span>
                            Min Age:
                        </label>
                        <select id="filter-age" name="filter_age" title="Filter by minimum file age">
                            <option value="0" <?php selected(isset($_GET['filter_age']) ? $_GET['filter_age'] : 0, 0); ?>>All Ages</option>
                            <option value="30" <?php selected(isset($_GET['filter_age']) ? $_GET['filter_age'] : 0, 30); ?>>30+ days</option>
                            <option value="90" <?php selected(isset($_GET['filter_age']) ? $_GET['filter_age'] : 0, 90); ?>>90+ days (3 months)</option>
                            <option value="180" <?php selected(isset($_GET['filter_age']) ? $_GET['filter_age'] : 0, 180); ?>>180+ days (6 months)</option>
                            <option value="365" <?php selected(isset($_GET['filter_age']) ? $_GET['filter_age'] : 0, 365); ?>>365+ days (1 year)</option>
                        </select>
                    </div>
                    
                    <div class="aiuic-filter-group">
                        <label for="per-page">Per Page:</label>
                        <select id="per-page" name="per_page">
                            <option value="25" <?php selected(isset($_GET['per_page']) ? $_GET['per_page'] : 50, 25); ?>>25</option>
                            <option value="50" <?php selected(isset($_GET['per_page']) ? $_GET['per_page'] : 50, 50); ?>>50</option>
                            <option value="100" <?php selected(isset($_GET['per_page']) ? $_GET['per_page'] : 50, 100); ?>>100</option>
                            <option value="200" <?php selected(isset($_GET['per_page']) ? $_GET['per_page'] : 50, 200); ?>>200</option>
                            <option value="500" <?php selected(isset($_GET['per_page']) ? $_GET['per_page'] : 50, 500); ?>>500</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="button button-primary">
                        <span class="dashicons dashicons-filter"></span>
                        Apply Filters
                    </button>
                    
                    <?php if (!empty($_GET['s']) || !empty($_GET['filter_score']) || !empty($_GET['filter_type']) || !empty($_GET['filter_age'])): ?>
                        <a href="<?php echo admin_url('admin.php?page=aiuic-main'); ?>" class="button">
                            <span class="dashicons dashicons-dismiss"></span>
                            Clear Filters
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Pagination Info -->
            <?php if (isset($pagination) && $pagination['total_items'] > 0): ?>
                <div class="aiuic-pagination-info">
                    <span class="displaying-num">
                        Showing <?php echo number_format($pagination['showing_from']); ?>-<?php echo number_format($pagination['showing_to']); ?> 
                        of <?php echo number_format($pagination['total_items']); ?> items
                    </span>
                </div>
            <?php endif; ?>

            <?php if (count($results) > 0): ?>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" id="aiuic-delete-form">
                <?php wp_nonce_field('aiuic_delete_action','aiuic_nonce'); ?>
                <input type="hidden" name="action" value="aiuic_delete" />

                <div class="aiuic-table-actions">
                    <label>
                        <input type="checkbox" id="aiuic-select-all" />
                        Select All <?php echo count($results); ?> on this page
                    </label>
                </div>

                <div class="aiuic-table-wrapper">
                    <table class="widefat fixed striped aiuic-table">
                        <thead>
                            <tr>
                                <th class="check-column aiuic-col-checkbox">
                                    <input type="checkbox" class="aiuic-select-all-check" />
                                </th>
                                <th class="aiuic-col-preview">Preview</th>
                                <th>File Name</th>
                                <th class="aiuic-col-size">Size</th>
                                <th class="aiuic-col-age">Age</th>
                                <th class="aiuic-col-score">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($results as $r): 
                                $score_class = $r['score'] >= 70 ? 'score-high' : ($r['score'] >= 50 ? 'score-medium' : 'score-low');
                            ?>
                                <tr data-score="<?php echo $r['score']; ?>" class="aiuic-row">
                                    <td class="check-column">
                                        <input type="checkbox" name="files[]" value="<?php echo esc_attr($r['path']); ?>" class="aiuic-file-checkbox" />
                                    </td>
                                    <td>
                                        <div class="aiuic-preview">
                                            <img src="<?php echo esc_url($r['url']); ?>" alt="<?php echo esc_attr($r['name']); ?>" />
                                        </div>
                                    </td>
                                    <td>
                                        <strong><?php echo esc_html($r['name']); ?></strong>
                                        <div class="aiuic-file-path"><?php echo esc_html(str_replace(wp_get_upload_dir()['basedir'], '', dirname($r['path']))); ?></div>
                                    </td>
                                    <td><?php echo esc_html(size_format($r['size'])); ?></td>
                                    <td>
                                        <?php 
                                        $age_days = isset($r['age_days']) ? $r['age_days'] : 0;
                                        if ($age_days >= 365) {
                                            echo '<strong>' . round($age_days/365, 1) . ' years</strong>';
                                        } elseif ($age_days >= 30) {
                                            echo round($age_days/30, 1) . ' months';
                                        } else {
                                            echo $age_days . ' days';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <span class="aiuic-score <?php echo $score_class; ?>">
                                            <?php echo esc_html($r['score']); ?>/100
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="aiuic-form-footer">
                    <button type="submit" class="button button-primary button-large" id="aiuic-delete-btn" disabled title="Select files to enable this button">
                        <span class="dashicons dashicons-trash"></span>
                        Move to Backup (<span id="aiuic-selected-count">0</span> selected)
                    </button>
                    <p class="description aiuic-description-with-icon">
                        <span class="dashicons dashicons-info aiuic-icon-info"></span>
                        <strong>Safe Operation:</strong> Files will be moved to <code>wp-content/uploads/wp-unused-backup/</code> and can be restored anytime.
                    </p>
                </div>
            </form>

            <!-- Pagination -->
            <?php if (isset($pagination) && $pagination['total_pages'] > 1): ?>
                <div class="aiuic-pagination">
                    <?php
                    $base_url = admin_url('admin.php?page=aiuic-main');
                    $params = [];
                    if (!empty($_GET['s'])) $params['s'] = $_GET['s'];
                    if (!empty($_GET['filter_score'])) $params['filter_score'] = $_GET['filter_score'];
                    if (!empty($_GET['filter_type'])) $params['filter_type'] = $_GET['filter_type'];
                    if (!empty($_GET['filter_age'])) $params['filter_age'] = $_GET['filter_age'];
                    if (!empty($_GET['per_page'])) $params['per_page'] = $_GET['per_page'];
                    
                    $query_string = !empty($params) ? '&' . http_build_query($params) : '';
                    $current = $pagination['current_page'];
                    $total = $pagination['total_pages'];
                    ?>
                    
                    <div class="tablenav">
                        <div class="tablenav-pages">
                            <span class="displaying-num"><?php echo number_format($pagination['total_items']); ?> items</span>
                            
                            <?php if ($current > 1): ?>
                                <a class="first-page button" href="<?php echo $base_url . '&paged=1' . $query_string; ?>">
                                    <span class="screen-reader-text">First page</span>
                                    <span aria-hidden="true">«</span>
                                </a>
                                <a class="prev-page button" href="<?php echo $base_url . '&paged=' . ($current - 1) . $query_string; ?>">
                                    <span class="screen-reader-text">Previous page</span>
                                    <span aria-hidden="true">‹</span>
                                </a>
                            <?php else: ?>
                                <span class="tablenav-pages-navspan button disabled" aria-hidden="true">«</span>
                                <span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span>
                            <?php endif; ?>
                            
                            <span class="paging-input">
                                <label for="current-page-selector" class="screen-reader-text">Current Page</label>
                                <input class="current-page" id="current-page-selector" type="text" 
                                       name="paged" value="<?php echo $current; ?>" size="<?php echo strlen($total); ?>" 
                                       aria-describedby="table-paging" readonly />
                                <span class="tablenav-paging-text"> of 
                                    <span class="total-pages"><?php echo number_format($total); ?></span>
                                </span>
                            </span>
                            
                            <?php if ($current < $total): ?>
                                <a class="next-page button" href="<?php echo $base_url . '&paged=' . ($current + 1) . $query_string; ?>">
                                    <span class="screen-reader-text">Next page</span>
                                    <span aria-hidden="true">›</span>
                                </a>
                                <a class="last-page button" href="<?php echo $base_url . '&paged=' . $total . $query_string; ?>">
                                    <span class="screen-reader-text">Last page</span>
                                    <span aria-hidden="true">»</span>
                                </a>
                            <?php else: ?>
                                <span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>
                                <span class="tablenav-pages-navspan button disabled" aria-hidden="true">»</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <?php else: ?>
                <div class="aiuic-empty-state">
                    <div class="aiuic-empty-state-icon-wrapper">
                        <span class="dashicons dashicons-search aiuic-dashicon-2xl aiuic-icon-muted"></span>
                    </div>
                    <h2>No Images Match Your Filters</h2>
                    <p>
                        Try adjusting your search criteria or clearing filters to see more results.
                    </p>
                    <?php if (!empty($_GET['s']) || !empty($_GET['filter_score']) || !empty($_GET['filter_type']) || !empty($_GET['filter_age'])): ?>
                        <p class="aiuic-empty-state-filters">
                            <strong>Active filters:</strong>
                            <?php
                            $active_filters = [];
                            if (!empty($_GET['s'])) $active_filters[] = 'Search: "' . esc_html($_GET['s']) . '"';
                            if (!empty($_GET['filter_score'])) $active_filters[] = 'Score: ' . $_GET['filter_score'] . '+';
                            if (!empty($_GET['filter_type'])) $active_filters[] = 'Type: ' . strtoupper($_GET['filter_type']);
                            if (!empty($_GET['filter_age'])) $active_filters[] = 'Age: ' . $_GET['filter_age'] . '+ days';
                            echo implode(' • ', $active_filters);
                            ?>
                        </p>
                    <?php endif; ?>
                    <a href="<?php echo admin_url('admin.php?page=aiuic-main'); ?>" class="button button-primary button-large">Clear All Filters</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="aiuic-section">
        <div class="aiuic-section-header">
            <h2>
                <span class="dashicons dashicons-backup"></span>
                Backup & Restore
            </h2>
            <p class="description">Deleted images are stored here. You can restore them at any time.</p>
        </div>

        <?php
            $backup_dir = wp_get_upload_dir()['basedir'] . '/wp-unused-backup';
            $all_backups = is_dir($backup_dir) ? scandir($backup_dir) : [];
            $all_backups = array_filter($all_backups, function($f){
                return !in_array($f,['.','..', '.backup-meta.json']);
            });
            
            // Sort by modification time (newest first)
            usort($all_backups, function($a, $b) use ($backup_dir) {
                $time_a = filemtime($backup_dir . '/' . $a);
                $time_b = filemtime($backup_dir . '/' . $b);
                return $time_b - $time_a;
            });
            
            $backup_total_size = 0;
            foreach($all_backups as $b) {
                if (file_exists($backup_dir . '/' . $b)) {
                    $backup_total_size += filesize($backup_dir . '/' . $b);
                }
            }
            
            // Pagination for backups
            $backup_paged = isset($_GET['backup_page']) ? max(1, absint($_GET['backup_page'])) : 1;
            $backup_per_page = isset($_GET['backup_per_page']) ? absint($_GET['backup_per_page']) : 20;
            // Validate per page value
            if (!in_array($backup_per_page, [20, 50, 100, 200, 500])) {
                $backup_per_page = 20;
            }
            $total_backups = count($all_backups);
            $total_backup_pages = ceil($total_backups / $backup_per_page);
            $backup_offset = ($backup_paged - 1) * $backup_per_page;
            
            // Get backups for current page
            $backups = array_slice($all_backups, $backup_offset, $backup_per_page);
        ?>

        <?php if (!empty($backups)): ?>
            <?php 
            // Check if metadata file exists
            $meta_file = $backup_dir . '/.backup-meta.json';
            $metadata_exists = file_exists($meta_file);
            $metadata_valid = false;
            if ($metadata_exists) {
                $content = @file_get_contents($meta_file);
                $metadata_valid = !empty($content) && json_decode($content, true) !== null;
            }
            ?>
            
            <?php if (!$metadata_exists || !$metadata_valid): ?>
                <div class="notice notice-warning aiuic-notice-spacing">
                    <p>
                        <strong>Warning:</strong> Backup metadata file is missing or corrupted. 
                        Original file locations may not be available. 
                        Files will be restored to <code>wp-content/uploads/</code> root directory if original paths are unknown.
                        <?php if (!$metadata_exists): ?>
                        <br><small>Missing file: <code>.backup-meta.json</code></small>
                        <?php endif; ?>
                    </p>
                </div>
            <?php endif; ?>
            
            <div class="aiuic-backup-info">
                <p>
                    <strong><?php echo number_format($total_backups); ?></strong> files in backup (<?php echo size_format($backup_total_size); ?>)
                    <?php if ($total_backup_pages > 1): ?>
                        &nbsp;•&nbsp; Showing <?php echo number_format($backup_offset + 1); ?>-<?php echo number_format(min($backup_offset + $backup_per_page, $total_backups)); ?> of <?php echo number_format($total_backups); ?>
                    <?php endif; ?>
                </p>
            </div>
            
            <!-- Top Toolbar: Per Page and Pagination -->
            <div class="tablenav top" style="padding: 0px 25px;">
                <div class="alignleft actions" style="margin: 0px 0 20px 0;">
                    <label for="backup-per-page" class="screen-reader-text">Items per page</label>
                    <select id="backup-per-page" name="backup_per_page" style="width: auto; height: 32px;">
                        <option value="20" <?php selected($backup_per_page, 20); ?>>20 per page</option>
                        <option value="50" <?php selected($backup_per_page, 50); ?>>50 per page</option>
                        <option value="100" <?php selected($backup_per_page, 100); ?>>100 per page</option>
                        <option value="200" <?php selected($backup_per_page, 200); ?>>200 per page</option>
                        <option value="500" <?php selected($backup_per_page, 500); ?>>500 per page</option>
                    </select>
                </div>
                
                <?php if ($total_backup_pages > 1): ?>
                    <div class="tablenav-pages">
                        <span class="displaying-num"><?php echo number_format($total_backups); ?> items</span>
                        <span class="pagination-links">
                            <?php
                            $base_url = remove_query_arg(['backup_page', 'deleted', 'restored', 'permanently_deleted'], $_SERVER['REQUEST_URI']);
                            $base_url = add_query_arg('page', 'aiuic-main', admin_url('admin.php'));
                            
                            // Preserve filters
                            if (!empty($_GET['s'])) $base_url = add_query_arg('s', $_GET['s'], $base_url);
                            if (!empty($_GET['filter_score'])) $base_url = add_query_arg('filter_score', $_GET['filter_score'], $base_url);
                            if (!empty($_GET['filter_type'])) $base_url = add_query_arg('filter_type', $_GET['filter_type'], $base_url);
                            if (!empty($_GET['filter_age'])) $base_url = add_query_arg('filter_age', $_GET['filter_age'], $base_url);
                            if (!empty($_GET['paged'])) $base_url = add_query_arg('paged', $_GET['paged'], $base_url);
                            if (!empty($_GET['backup_per_page'])) $base_url = add_query_arg('backup_per_page', $_GET['backup_per_page'], $base_url);
                            
                            // First page
                            if ($backup_paged > 1) {
                                echo '<a class="first-page button" href="' . esc_url(add_query_arg('backup_page', 1, $base_url)) . '">&laquo;</a>';
                            } else {
                                echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span>';
                            }
                            
                            // Previous page
                            if ($backup_paged > 1) {
                                echo '<a class="prev-page button" href="' . esc_url(add_query_arg('backup_page', $backup_paged - 1, $base_url)) . '">&lsaquo;</a>';
                            } else {
                                echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span>';
                            }
                            
                            // Current page
                            echo '<span class="paging-input">';
                            echo '<span class="tablenav-paging-text">';
                            echo number_format($backup_paged) . ' of <span class="total-pages">' . number_format($total_backup_pages) . '</span>';
                            echo '</span>';
                            echo '</span>';
                            
                            // Next page
                            if ($backup_paged < $total_backup_pages) {
                                echo '<a class="next-page button" href="' . esc_url(add_query_arg('backup_page', $backup_paged + 1, $base_url)) . '">&rsaquo;</a>';
                            } else {
                                echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&rsaquo;</span>';
                            }
                            
                            // Last page
                            if ($backup_paged < $total_backup_pages) {
                                echo '<a class="last-page button" href="' . esc_url(add_query_arg('backup_page', $total_backup_pages, $base_url)) . '">&raquo;</a>';
                            } else {
                                echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&raquo;</span>';
                            }
                            ?>
                        </span>
                    </div>
                <?php endif; ?>
            </div>

            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" id="aiuic-restore-form">
                <?php wp_nonce_field('aiuic_restore_action','aiuic_nonce'); ?>
                <input type="hidden" name="action" value="aiuic_restore" />
                <input type="hidden" name="backup_files_source" id="backup-files-source" value="" />

                <div class="aiuic-table-wrapper">
                    <table class="widefat fixed striped aiuic-table">
                        <thead>
                            <tr>
                                <th class="check-column aiuic-col-checkbox">
                                    <input type="checkbox" id="aiuic-select-all-restore" />
                                </th>
                                <th>File Name</th>
                                <th>Original Location</th>
                                <th class="aiuic-col-size">Size</th>
                                <th class="aiuic-col-backedup">Backed Up</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php 
                        $backup_instance = AIUIC_Backup::get_instance();
                        foreach($backups as $b): 
                            $fp = $backup_dir . '/' . $b;
                            $original_path = $backup_instance->get_original_path($b);
                            // Remove timestamp prefix for display
                            $display_name = preg_replace('/^\d+_/', '', $b);
                        ?>
                            <tr>
                                <td class="check-column">
                                    <input type="checkbox" name="backup_files[]" value="<?php echo esc_attr($b); ?>" class="aiuic-backup-checkbox">
                                </td>
                                <td><strong><?php echo esc_html($display_name); ?></strong></td>
                                <td>
                                    <?php if ($original_path && strpos($original_path, 'unknown/') !== 0): ?>
                                        <span class="aiuic-file-path"><?php echo esc_html($original_path); ?></span>
                                    <?php elseif ($original_path && strpos($original_path, 'unknown/') === 0): ?>
                                        <span class="aiuic-file-path aiuic-error" title="Metadata was lost - original path unknown">
                                            Unknown (will restore to: /uploads/<?php echo esc_html(str_replace('unknown/', '', $original_path)); ?>)
                                        </span>
                                    <?php else: ?>
                                        <span class="aiuic-file-path aiuic-error">Unknown (will restore to uploads root)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html(size_format(filesize($fp))); ?></td>
                                <td>
                                    <?php 
                                    // Use filectime() to get when file was moved to backup (inode change time)
                                    // This shows actual backup time, not original upload time
                                    $backup_time = filectime($fp);
                                    echo esc_html(human_time_diff($backup_time, current_time('timestamp')) . ' ago'); 
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Bottom Pagination -->
                <?php if ($total_backup_pages > 1): ?>
                    <div class="tablenav bottom" style="margin: 10px 0;">
                        <div class="tablenav-pages">
                            <span class="displaying-num"><?php echo number_format($total_backups); ?> items</span>
                            <span class="pagination-links">
                                <?php
                                // Reuse the same base URL logic
                                $base_url = remove_query_arg(['backup_page', 'deleted', 'restored', 'permanently_deleted'], $_SERVER['REQUEST_URI']);
                                $base_url = add_query_arg('page', 'aiuic-main', admin_url('admin.php'));
                                
                                // Preserve filters
                                if (!empty($_GET['s'])) $base_url = add_query_arg('s', $_GET['s'], $base_url);
                                if (!empty($_GET['filter_score'])) $base_url = add_query_arg('filter_score', $_GET['filter_score'], $base_url);
                                if (!empty($_GET['filter_type'])) $base_url = add_query_arg('filter_type', $_GET['filter_type'], $base_url);
                                if (!empty($_GET['filter_age'])) $base_url = add_query_arg('filter_age', $_GET['filter_age'], $base_url);
                                if (!empty($_GET['paged'])) $base_url = add_query_arg('paged', $_GET['paged'], $base_url);
                                if (!empty($_GET['backup_per_page'])) $base_url = add_query_arg('backup_per_page', $_GET['backup_per_page'], $base_url);
                                
                                // First page
                                if ($backup_paged > 1) {
                                    echo '<a class="first-page button" href="' . esc_url(add_query_arg('backup_page', 1, $base_url)) . '">&laquo;</a>';
                                } else {
                                    echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span>';
                                }
                                
                                // Previous page
                                if ($backup_paged > 1) {
                                    echo '<a class="prev-page button" href="' . esc_url(add_query_arg('backup_page', $backup_paged - 1, $base_url)) . '">&lsaquo;</a>';
                                } else {
                                    echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span>';
                                }
                                
                                // Current page
                                echo '<span class="paging-input">';
                                echo '<span class="tablenav-paging-text">';
                                echo number_format($backup_paged) . ' of <span class="total-pages">' . number_format($total_backup_pages) . '</span>';
                                echo '</span>';
                                echo '</span>';
                                
                                // Next page
                                if ($backup_paged < $total_backup_pages) {
                                    echo '<a class="next-page button" href="' . esc_url(add_query_arg('backup_page', $backup_paged + 1, $base_url)) . '">&rsaquo;</a>';
                                } else {
                                    echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&rsaquo;</span>';
                                }
                                
                                // Last page
                                if ($backup_paged < $total_backup_pages) {
                                    echo '<a class="last-page button" href="' . esc_url(add_query_arg('backup_page', $total_backup_pages, $base_url)) . '">&raquo;</a>';
                                } else {
                                    echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&raquo;</span>';
                                }
                                ?>
                            </span>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="aiuic-form-footer">
                    <button type="submit" class="button button-secondary button-large" id="aiuic-restore-btn" disabled title="Select files to enable this button">
                        <span class="dashicons dashicons-backup"></span>
                        Restore Selected (<span id="aiuic-backup-count">0</span>)
                    </button>
                    <button type="button" class="button button-link-delete button-large aiuic-btn-permanent-delete" id="aiuic-permanent-delete-btn" disabled title="Select files to enable this button">
                        <span class="dashicons dashicons-trash"></span>
                        Delete Permanently (<span id="aiuic-backup-count-2">0</span>)
                    </button>
                    <p class="description aiuic-description-with-icon">
                        <span class="dashicons dashicons-warning aiuic-icon-warning"></span>
                        <strong>Note:</strong> Restore returns files to their original locations. Permanent Delete removes files forever (cannot be undone).
                    </p>
                </div>
            </form>

            <!-- Hidden form for permanent delete -->
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" id="aiuic-permanent-delete-form" class="aiuic-hidden-form">
                <?php wp_nonce_field('aiuic_permanent_delete_action','aiuic_nonce'); ?>
                <input type="hidden" name="action" value="aiuic_permanent_delete" />
                <div id="permanent-delete-files-container"></div>
            </form>
        <?php else: ?>
            <div class="aiuic-empty-state-small">
                <div class="aiuic-backup-icon-wrapper">
                    <span class="dashicons dashicons-portfolio aiuic-dashicon-xl aiuic-icon-primary"></span>
                </div>
                <h3>No Backup Files</h3>
                <p>
                    When you move images to backup, they'll appear here.<br>
                    All backup files can be restored or permanently deleted at any time.
                </p>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
jQuery(document).ready(function($) {
    // Handle backup per page change
    $('#backup-per-page').on('change', function() {
        var perPage = $(this).val();
        var url = new URL(window.location.href);
        url.searchParams.set('backup_per_page', perPage);
        url.searchParams.delete('backup_page'); // Reset to first page
        window.location.href = url.toString();
    });
});
</script>
