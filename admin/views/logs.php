<?php
if (!defined('ABSPATH')) exit;

// Get logs from database
global $wpdb;
$table = $wpdb->prefix . 'aiuic_logs';
$logs = $wpdb->get_results("SELECT * FROM {$table} ORDER BY created_at DESC LIMIT 200");
?>

<div class="wrap aiuic-wrap">
    <div class="aiuic-header">
        <div>
            <h1>
                <span class="dashicons dashicons-list-view aiuic-dashicon-aligned"></span>
                Activity Logs
            </h1>
            <p class="aiuic-subtitle">Track all plugin activity including scans, deletions, and restorations</p>
        </div>
        
        <?php if (!empty($logs)): ?>
        <div>
            <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=aiuic-logs&action=clear_logs'), 'aiuic_clear_logs', 'nonce'); ?>" 
               class="button button-secondary" 
               onclick="return confirm('Are you sure you want to clear all logs?\nThis action cannot be undone.');">
                <span class="dashicons dashicons-trash"></span>
                Clear All Logs
            </a>
        </div>
        <?php endif; ?>
    </div>

    <?php if (isset($_GET['cleared'])): ?>
        <div class="notice notice-success is-dismissible">
            <p><strong>Success!</strong> All logs have been cleared.</p>
        </div>
    <?php endif; ?>

    <?php if (empty($logs)): ?>
        <div class="aiuic-empty-state">
            <div class="aiuic-empty-icon">
                <span class="dashicons dashicons-list-view aiuic-dashicon-aligned"></span>
            </div>
            <h2>No Activity Logs Yet</h2>
            <p class="aiuic-logs-empty-intro">
                Activity logs are created automatically when you perform scans, move images to backup, or restore files.
            </p>
            <p class="aiuic-empty-button-wrapper">
                <a href="<?php echo admin_url('admin.php?page=aiuic-main'); ?>" class="button button-primary">
                    Go to Dashboard
                </a>
            </p>
        </div>
    <?php else: ?>
        <!-- Statistics Cards -->
        <div class="aiuic-stats-grid">
            <?php
            $stats = [
                'scan' => ['count' => 0, 'label' => 'Manual Scans', 'icon' => 'search', 'color' => '#2271b1'],
                'delete' => ['count' => 0, 'label' => 'Deletions', 'icon' => 'trash', 'color' => '#d63638'],
                'restore' => ['count' => 0, 'label' => 'Restorations', 'icon' => 'backup', 'color' => '#00a32a'],
                'permanent_delete' => ['count' => 0, 'label' => 'Permanent Deletions', 'icon' => 'dismiss', 'color' => '#a00'],
                'cron' => ['count' => 0, 'label' => 'Auto Scans', 'icon' => 'clock', 'color' => '#646970']
            ];
            
            foreach ($logs as $log) {
                if (isset($stats[$log->action])) {
                    $stats[$log->action]['count']++;
                }
            }
            
            foreach ($stats as $key => $stat):
            ?>
                <div class="aiuic-stat-card">
                    <div class="aiuic-stat-icon aiuic-color-<?php echo $key === 'scan' || $key === 'cron' ? 'info' : ($key === 'restore' ? 'success' : 'danger'); ?>">
                        <span class="dashicons dashicons-<?php echo $stat['icon']; ?>"></span>
                    </div>
                    <div class="aiuic-stat-content">
                        <div class="aiuic-stat-label"><?php echo $stat['label']; ?></div>
                        <div class="aiuic-stat-value"><?php echo number_format($stat['count']); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Logs Table Section -->
        <div class="aiuic-card">
            <div class="aiuic-card-header">
                <h2>
                    <span class="dashicons dashicons-backup"></span>
                    Recent Activity
                </h2>
                <span class="aiuic-badge aiuic-badge-info">Last 200 entries</span>
            </div>

            <div class="aiuic-table-wrapper">
                <table class="widefat aiuic-table aiuic-logs-table">
                    <thead>
                        <tr>
                            <th class="aiuic-col-icon"></th>
                            <th class="aiuic-col-datetime">Date & Time</th>
                            <th class="aiuic-col-action">Action</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $count = 0;
                        foreach ($logs as $log): 
                            $count++;
                            // Action styling
                            $action_config = [
                                'scan' => ['class' => 'info', 'icon' => 'search', 'label' => 'Scan'],
                                'delete' => ['class' => 'danger', 'icon' => 'trash', 'label' => 'Delete'],
                                'restore' => ['class' => 'success', 'icon' => 'backup', 'label' => 'Restore'],
                                'permanent_delete' => ['class' => 'danger', 'icon' => 'dismiss', 'label' => 'Permanent Delete'],
                                'cron' => ['class' => 'default', 'icon' => 'clock', 'label' => 'Auto Scan']
                            ];
                            
                            $config = isset($action_config[$log->action]) 
                                ? $action_config[$log->action] 
                                : ['class' => 'default', 'icon' => 'admin-generic', 'label' => ucfirst($log->action)];
                        ?>
                            <tr class="aiuic-log-row">
                                <td class="aiuic-log-number">
                                    <span class="aiuic-log-count">#<?php echo $count; ?></span>
                                </td>
                                <td class="aiuic-log-date">
                                    <div class="aiuic-date-wrapper">
                                        <strong class="aiuic-date-primary">
                                            <?php echo date_i18n('M j, Y', strtotime($log->created_at)); ?>
                                        </strong>
                                        <span class="aiuic-date-secondary">
                                            <?php echo date_i18n('g:i A', strtotime($log->created_at)); ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="aiuic-log-action">
                                    <span class="aiuic-badge aiuic-badge-<?php echo $config['class']; ?>">
                                        <span class="dashicons dashicons-<?php echo $config['icon']; ?>"></span>
                                        <?php echo $config['label']; ?>
                                    </span>
                                </td>
                                <td class="aiuic-log-details">
                                    <div class="aiuic-log-message">
                                        <?php echo esc_html($log->message); ?>
                                    </div>
                                    <?php if (!empty($log->metadata)): 
                                        $meta = json_decode($log->metadata, true);
                                        if ($meta && is_array($meta)):
                                    ?>
                                        <div class="aiuic-log-metadata">
                                            <?php foreach($meta as $key => $value): ?>
                                                <span class="aiuic-meta-item">
                                                    <strong><?php echo esc_html(ucfirst(str_replace('_', ' ', $key))); ?>:</strong> 
                                                    <?php echo esc_html(is_array($value) ? implode(', ', $value) : $value); ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
/* Activity Logs Specific Styles */
.aiuic-logs-table {
    background: white;
}

.aiuic-logs-table thead th {
    background: #f8f9fa;
    color: #1e293b;
    font-weight: 600;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    padding: 16px 20px;
    border-bottom: 2px solid #e5e7eb;
}

.aiuic-log-row {
    border-bottom: 1px solid #f1f3f5;
    transition: all 0.2s ease;
}

.aiuic-log-row:hover {
    background: #f8f9fa;
    transform: translateX(2px);
}

.aiuic-log-row td {
    padding: 16px 20px;
    vertical-align: top;
}

.aiuic-log-number {
    text-align: center;
}

.aiuic-log-count {
    display: inline-block;
    width: 32px;
    height: 32px;
    line-height: 32px;
    text-align: center;
    background: #f1f3f5;
    color: #64748b;
    border-radius: 50%;
    font-size: 11px;
    font-weight: 600;
}

.aiuic-log-row:hover .aiuic-log-count {
    background: #e5e7eb;
    color: #475569;
}

.aiuic-date-wrapper {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.aiuic-date-primary {
    font-size: 14px;
    color: #1e293b;
}

.aiuic-date-secondary {
    font-size: 12px;
    color: #64748b;
}

.aiuic-log-action {
    padding: 16px 20px !important;
}

.aiuic-log-details {
    line-height: 1.6;
}

.aiuic-log-message {
    font-size: 14px;
    color: #334155;
    margin-bottom: 8px;
    line-height: 1.6;
}

.aiuic-log-metadata {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    padding: 12px 16px;
    background: #f8f9fa;
    border-left: 3px solid #cbd5e1;
    border-radius: 4px;
    margin-top: 8px;
}

.aiuic-meta-item {
    font-size: 12px;
    color: #475569;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.aiuic-meta-item strong {
    color: #1e293b;
    font-weight: 600;
}

/* Badge Styles */
.aiuic-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    transition: all 0.2s ease;
}

.aiuic-badge .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
}

.aiuic-badge-info {
    background: #e0f2fe;
    color: #0369a1;
}

.aiuic-badge-success {
    background: #dcfce7;
    color: #166534;
}

.aiuic-badge-danger {
    background: #fee2e2;
    color: #991b1b;
}

.aiuic-badge-default {
    background: #f1f3f5;
    color: #64748b;
}

/* Stat Cards */
.aiuic-stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
}

.aiuic-stat-card {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 20px;
    background: white;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    transition: all 0.3s ease;
}

.aiuic-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    border-color: #cbd5e1;
}

.aiuic-stat-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 56px;
    height: 56px;
    border-radius: 12px;
    flex-shrink: 0;
}

.aiuic-stat-icon .dashicons {
    font-size: 28px;
    width: 28px;
    height: 28px;
}

.aiuic-stat-content {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.aiuic-stat-label {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.aiuic-stat-value {
    font-size: 28px;
    font-weight: 700;
    color: #1e293b;
    line-height: 1;
}

/* Card Styles */
.aiuic-card {
    background: white;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    overflow: hidden;
}

.aiuic-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    background: #f8f9fa;
    border-bottom: 1px solid #e5e7eb;
}

.aiuic-card-header h2 {
    margin: 0;
    font-size: 18px;
    font-weight: 600;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}

.aiuic-card-header h2 .dashicons {
    color: #2271b1;
    font-size: 20px;
    width: 20px;
    height: 20px;
}

/* Header Improvements */
.aiuic-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 2px solid #e5e7eb;
}

.aiuic-header h1 {
    margin: 0 0 8px 0;
    font-size: 28px;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 12px;
}

.aiuic-header h1 .dashicons {
    color: #2271b1;
    font-size: 32px;
    width: 32px;
    height: 32px;
}

.aiuic-subtitle {
    margin: 0;
    font-size: 14px;
    color: #64748b;
    font-weight: normal;
}

.aiuic-header .button {
    height: 40px;
    padding: 0 20px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 500;
}

/* Empty State */
.aiuic-empty-state {
    text-align: center;
    padding: 60px 40px;
    background: white;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
}

.aiuic-empty-icon {
    width: 80px;
    height: 80px;
    margin: 0 auto 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f1f3f5;
    border-radius: 50%;
}

.aiuic-empty-icon .dashicons {
    font-size: 40px;
    width: 40px;
    height: 40px;
    color: #94a3b8;
    line-height: 1;
    margin: 0px;
}

.aiuic-empty-state h2 {
    font-size: 24px;
    color: #1e293b;
    margin: 0 0 12px 0;
}

.aiuic-empty-state ul {
    max-width: 400px;
    margin: 20px auto;
    font-size: 14px;
    color: #475569;
    text-align: left;
}

.aiuic-empty-state ul li {
    padding: 8px 0;
}

.aiuic-empty-state .button-large {
    margin-top: 12px;
    padding: 12px 24px;
    height: auto;
    font-size: 15px;
}

/* Responsive Design */
@media (max-width: 782px) {
    .aiuic-stats-grid {
        grid-template-columns: 1fr;
    }
    
    .aiuic-header {
        flex-direction: column;
        gap: 16px;
    }
    
    .aiuic-header .button {
        width: 100%;
        justify-content: center;
    }
    
    .aiuic-logs-table thead th:first-child {
        display: none;
    }
    
    .aiuic-log-row td:first-child {
        display: none;
    }
}
</style>
