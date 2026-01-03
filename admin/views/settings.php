<?php 
if (!defined('ABSPATH')) exit;

$settings = get_option('aiuic_settings', []);
$saved = isset($_GET['settings-updated']) && $_GET['settings-updated'] === 'true';
?>
<div class="wrap aiuic-wrap">
    <div class="aiuic-header">
        <div>
            <h1>
                <span class="dashicons dashicons-admin-settings"></span>
                Settings
            </h1>
            <p class="aiuic-subtitle">Configure scan behavior, scoring algorithm, and automatic scanning.</p>
        </div>
    </div>

    <?php if ($saved): ?>
        <div class="notice notice-success is-dismissible">
            <p><strong>Settings saved successfully!</strong></p>
        </div>
    <?php endif; ?>

    <div class="aiuic-settings-grid">
        <div class="aiuic-settings-main">
            <form method="post" action="options.php" id="aiuic-settings-form">
                <?php settings_fields('aiuic_settings_group'); ?>
                
                <div class="aiuic-settings-section">
                    <h2>
                        <span class="dashicons dashicons-search"></span>
                        Scan Settings
                    </h2>
                    <p class="description">Configure how the plugin scans for unused images.</p>

                    <table class="form-table" role="presentation">
                        <tbody>
                            <?php do_settings_fields('aiuic-settings', 'aiuic_main_section'); ?>
                        </tbody>
                    </table>
                </div>

                <?php submit_button('Save Settings', 'primary large'); ?>
            </form>
        </div>

        <div class="aiuic-settings-sidebar">
            <div class="aiuic-info-box aiuic-stats-box">
                <h3><span class="dashicons dashicons-chart-bar"></span> Current Stats</h3>
                <?php
                $upload_dir = wp_get_upload_dir()['basedir'];
                $backup_dir = $upload_dir . '/wp-unused-backup';
                $backup_count = 0;
                $backup_size = 0;
                
                if (is_dir($backup_dir)) {
                    $backups = array_diff(scandir($backup_dir), ['.', '..', '.backup-meta.json']);
                    $backup_count = count($backups);
                    foreach($backups as $file) {
                        if ($file !== '.backup-meta.json') {
                            $file_path = $backup_dir . '/' . $file;
                            if (is_file($file_path)) {
                                $backup_size += filesize($file_path);
                            }
                        }
                    }
                }
                
                $next_scan = wp_next_scheduled('aiuic_weekly_scan');
                ?>
                
                <div class="aiuic-stats-grid">
                    <div class="aiuic-stat-item">
                        <div class="aiuic-stat-details">
                            <div class="aiuic-stat-label">Backup Files</div>
                            <div class="aiuic-stat-value"><?php echo number_format($backup_count); ?></div>
                        </div>
                    </div>
                    
                    <div class="aiuic-stat-item">
                        <div class="aiuic-stat-details">
                            <div class="aiuic-stat-label">Backup Size</div>
                            <div class="aiuic-stat-value"><?php echo size_format($backup_size); ?></div>
                        </div>
                    </div>
                    
                    <div class="aiuic-stat-item">
                        <div class="aiuic-stat-details">
                            <div class="aiuic-stat-label">Next Auto Scan</div>
                            <?php 
                            if ($next_scan) {
                                echo '<div class="aiuic-stat-value aiuic-next-scan">' . date_i18n('M j, g:i A', $next_scan) . '</div>';
                                echo '<div class="aiuic-stat-countdown">' . human_time_diff($next_scan, current_time('timestamp')) . '</div>';
                            } else {
                                echo '<div class="aiuic-stat-value aiuic-scan-disabled">Disabled</div>';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="aiuic-info-box aiuic-safety-box">
                <h3><span class="dashicons dashicons-shield"></span> Safety Tips</h3>
                <p class="aiuic-info-description">Follow these best practices to safely clean your media library.</p>
                
                <ul class="aiuic-safety-list">
                    <li>
                        <span class="aiuic-safety-icon dashicons dashicons-yes-alt"></span>
                        <div class="aiuic-safety-content">
                            <strong>Start with high score thresholds</strong>
                            <p>Begin with 70+ for your first scan to be extra safe</p>
                        </div>
                    </li>
                    <li>
                        <span class="aiuic-safety-icon dashicons dashicons-visibility"></span>
                        <div class="aiuic-safety-content">
                            <strong>Always review images before deletion</strong>
                            <p>Check thumbnails and scores carefully before bulk operations</p>
                        </div>
                    </li>
                    <li>
                        <span class="aiuic-safety-icon dashicons dashicons-admin-site-alt3"></span>
                        <div class="aiuic-safety-content">
                            <strong>Test on staging environment first</strong>
                            <p>Try the plugin on a test site before using in production</p>
                        </div>
                    </li>
                    <li>
                        <span class="aiuic-safety-icon dashicons dashicons-backup"></span>
                        <div class="aiuic-safety-content">
                            <strong>Backups are automatically created</strong>
                            <p>All deleted files can be restored from the Dashboard</p>
                        </div>
                    </li>
                    <li>
                        <span class="aiuic-safety-icon dashicons dashicons-calendar"></span>
                        <div class="aiuic-safety-content">
                            <strong>Protect recent uploads (7-30 days)</strong>
                            <p>Safety buffer prevents deleting newly uploaded images</p>
                        </div>
                    </li>
                    <li>
                        <span class="aiuic-safety-icon dashicons dashicons-list-view"></span>
                        <div class="aiuic-safety-content">
                            <strong>Check Activity Logs regularly</strong>
                            <p>Track all scans, deletions, and restorations</p>
                        </div>
                    </li>
                </ul>
            </div>

            <div class="aiuic-info-box">
                <h3><span class="dashicons dashicons-lightbulb"></span> About Scoring</h3>
                <p class="aiuic-info-description">Advanced pattern recognition analyzes <strong>8+ factors</strong> to predict unused images with confidence scores from 0-100.</p>
                
                <div class="aiuic-scoring-factors">
                    <h4>Scoring Factors:</h4>
                    <ul class="aiuic-factor-list">
                        <li>
                            <span class="aiuic-icon dashicons dashicons-format-image"></span>
                            <div class="aiuic-factor-content">
                                <strong>Thumbnail Patterns</strong>
                                <p>WordPress auto-generated thumbnails like <code>image-150x150.jpg</code> or <code>image-scaled.jpg</code> <span class="aiuic-badge">up to 45pts</span></p>
                            </div>
                        </li>
                        <li>
                            <span class="aiuic-icon dashicons dashicons-clock"></span>
                            <div class="aiuic-factor-content">
                                <strong>File Age</strong>
                                <p>2+ years (+25pts), 1+ year (+20pts), 6+ months (+10pts) <span class="aiuic-badge">up to 25pts</span></p>
                            </div>
                        </li>
                        <li>
                            <span class="aiuic-icon dashicons dashicons-tag"></span>
                            <div class="aiuic-factor-content">
                                <strong>Hash Filenames</strong>
                                <p>Auto-generated names like <code>a3f4b2c8d9e0.jpg</code> <span class="aiuic-badge">up to 20pts</span></p>
                            </div>
                        </li>
                        <li>
                            <span class="aiuic-icon dashicons dashicons-database"></span>
                            <div class="aiuic-factor-content">
                                <strong>File Size</strong>
                                <p>Very small &lt;5KB or very large &gt;5MB files <span class="aiuic-badge">up to 15pts</span></p>
                            </div>
                        </li>
                        <li>
                            <span class="aiuic-icon dashicons dashicons-warning"></span>
                            <div class="aiuic-factor-content">
                                <strong>Temp Patterns</strong>
                                <p>Contains: <code>tmp</code>, <code>cache</code>, <code>backup</code>, <code>copy</code> <span class="aiuic-badge">15pts</span></p>
                            </div>
                        </li>
                        <li>
                            <span class="aiuic-icon dashicons dashicons-admin-page"></span>
                            <div class="aiuic-factor-content">
                                <strong>Duplicates</strong>
                                <p>Files with suffix: <code>-2</code>, <code>-3</code>, <code>(1)</code> <span class="aiuic-badge">10pts</span></p>
                            </div>
                        </li>
                    </ul>
                </div>

                <div class="aiuic-confidence-levels">
                    <h4>Confidence Levels:</h4>
                    <div class="aiuic-confidence-grid">
                        <div class="aiuic-confidence-item aiuic-very-high">
                            <span class="aiuic-score">70-100</span>
                            <span class="aiuic-label">High</span>
                            <span class="aiuic-description">Safe to delete</span>
                        </div>
                        <div class="aiuic-confidence-item aiuic-medium">
                            <span class="aiuic-score">40-69</span>
                            <span class="aiuic-label">Medium</span>
                            <span class="aiuic-description">Review recommended</span>
                        </div>
                        <div class="aiuic-confidence-item aiuic-low">
                            <span class="aiuic-score">0-39</span>
                            <span class="aiuic-label">Low</span>
                            <span class="aiuic-description">Likely in use</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
