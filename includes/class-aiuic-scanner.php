<?php
if (!defined('ABSPATH')) exit;

class AIUIC_Scanner {
    private static $instance = null;
    private $upload_base;
    private $upload_url;
    private $last_scan_info = [];

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        $upload = wp_get_upload_dir();
        $this->upload_base = $upload['basedir'];
        $this->upload_url = $upload['baseurl'];
    }
    
    public function get_last_scan_info() {
        return $this->last_scan_info;
    }

    // Returns array of image file paths found in uploads
    public function get_all_images() {
        $files = [];
        
        // Check if upload directory exists and is readable
        if (!is_dir($this->upload_base) || !is_readable($this->upload_base)) {
            error_log('AIUIC Scanner: Upload directory not accessible: ' . $this->upload_base);
            return $files;
        }
        
        // Get file types from settings
        $settings = get_option('aiuic_settings', []);
        $exts = isset($settings['file_types']) && !empty($settings['file_types']) 
            ? $settings['file_types'] 
            : ['jpg','jpeg','png','gif','webp','svg'];

        // Get exclude folders from settings
        $exclude_folders = isset($settings['exclude_folders']) ? $settings['exclude_folders'] : '';
        $exclude_list = array_filter(array_map('trim', explode("\n", $exclude_folders)));
        $exclude_list[] = 'wp-unused-backup'; // Always exclude backup folder

        try {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->upload_base));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $path = $file->getPathname();
                    
                    // Check if file is in excluded folder
                    $skip = false;
                    foreach ($exclude_list as $excluded) {
                        if (!empty($excluded) && strpos($path, DIRECTORY_SEPARATOR . $excluded . DIRECTORY_SEPARATOR) !== false) {
                            $skip = true;
                            break;
                        }
                    }
                    if ($skip) continue;
                
                    $ext = strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION));
                    if (in_array($ext, $exts)) {
                        $files[] = $path;
                    }
                }
            }
        } catch (Exception $e) {
            error_log('AIUIC Scanner: Error scanning directory: ' . $e->getMessage());
        }
        
        return $files;
    }

    // Main scan: returns array of candidates with metadata and score
    public function scan() {
        global $wpdb;
        
        // Increase memory limit for large sites using WordPress standard function
        if (function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }
        
        // NOTE: We do NOT use ini_set() as it's prohibited by WordPress plugin guidelines
        // The wp_raise_memory_limit() function above is the WordPress-approved way
        // For very large sites, admins should configure wp-config.php:
        // define('WP_MEMORY_LIMIT', '512M');
        // define('WP_MAX_MEMORY_LIMIT', '512M');
        
        $results = [];
        $all = $this->get_all_images();
        $total_images = count($all);
        
        // Get settings
        $settings = get_option('aiuic_settings', []);
        $min_score = isset($settings['min_score']) ? (int)$settings['min_score'] : 0;
        
        // Performance optimization: Adjust limits based on site size AND threshold level
        $start_time = microtime(true);
        
        // Dynamic timeout based on threshold confidence level
        if ($min_score >= 70) {
            $max_execution_time = 10; // High confidence: very fast scan
        } elseif ($min_score >= 40) {
            $max_execution_time = 15; // Medium confidence: balanced speed
        } else {
            $max_execution_time = 20; // Low confidence: allow more time for accuracy
        }
        
        // Dynamic file limit based on total images and threshold
        if ($min_score >= 70) {
            // High confidence (70-100): Very aggressive limits
            if ($total_images > 50000) {
                $max_files_to_check = 1000;
            } elseif ($total_images > 20000) {
                $max_files_to_check = 1500;
            } elseif ($total_images > 10000) {
                $max_files_to_check = 2000;
            } else {
                $max_files_to_check = 3000;
            }
        } elseif ($min_score >= 40) {
            // Medium confidence (40-69): Moderate limits
            if ($total_images > 50000) {
                $max_files_to_check = 1500;
            } elseif ($total_images > 20000) {
                $max_files_to_check = 2000;
            } elseif ($total_images > 10000) {
                $max_files_to_check = 3000;
            } else {
                $max_files_to_check = 5000;
            }
        } else {
            // Low confidence (0-39): Conservative limits for accuracy
            if ($total_images > 50000) {
                $max_files_to_check = 2000;
            } elseif ($total_images > 20000) {
                $max_files_to_check = 3000;
            } elseif ($total_images > 10000) {
                $max_files_to_check = 5000;
            } else {
                $max_files_to_check = 10000;
            }
        }
        
        $files_checked = 0;
        $high_score_found = 0; // Track high-scoring files found
        
        // Dynamic early stop limit based on threshold
        if ($min_score >= 70) {
            $early_stop_limit = 500; // High confidence: can find many quickly
        } elseif ($min_score >= 40) {
            $early_stop_limit = 300; // Medium confidence: moderate limit
        } else {
            $early_stop_limit = 200; // Low confidence: fewer matches expected
        }
        
        $db_queries_made = 0; // Track DB queries for performance
        
        // Aggressive DB query limit based on threshold confidence level
        if ($min_score >= 70) {
            $max_db_queries = 150; // High confidence: minimal DB queries (trust score)
        } elseif ($min_score >= 60) {
            $max_db_queries = 200; // Upper medium: reduced queries
        } elseif ($min_score >= 50) {
            $max_db_queries = 250; // Medium: balanced queries
        } elseif ($min_score >= 40) {
            $max_db_queries = 300; // Lower medium: more validation
        } else {
            $max_db_queries = 500; // Low confidence: thorough validation needed
        }

        foreach ($all as $path) {
            // Check execution time limit
            if ((microtime(true) - $start_time) > $max_execution_time) {
                error_log('AIUIC Scanner: Scan timeout reached after ' . $files_checked . ' files.');
                break;
            }
            
            // Check file limit
            if ($files_checked >= $max_files_to_check) {
                error_log('AIUIC Scanner: File limit reached (' . $max_files_to_check . ' files). Stopping scan.');
                break;
            }
            
            // Early stop if we found enough high-scoring results
            if ($high_score_found >= $early_stop_limit) {
                error_log('AIUIC Scanner: Found ' . $early_stop_limit . ' high-scoring files. Stopping early.');
                break;
            }
            
            // Stop if too many DB queries (prevents slow scans)
            if ($db_queries_made >= $max_db_queries) {
                error_log('AIUIC Scanner: DB query limit reached (' . $max_db_queries . '). Stopping for performance.');
                break;
            }
            
            $files_checked++;
            $rel_url = str_replace($this->upload_base, $this->upload_url, $path);
            $basename = basename($path);
            
            // Calculate file age (use floor to ensure consistent day boundaries)
            $file_age_days = floor((time() - filemtime($path)) / 86400);

            // Skip backup folder
            if (strpos($path, wp_normalize_path($this->upload_base . '/wp-unused-backup/')) === 0) continue;

            // Pre-filter: Get quick score and skip low-scoring files early
            $preliminary_score = AIUIC_AIScore::score($basename, $path);
            
            // Smart early filtering optimized for three confidence levels
            if ($min_score > 0) {
                // HIGH CONFIDENCE (70-100): Very aggressive filtering
                if ($min_score >= 80 && $preliminary_score < 70) {
                    continue; // Skip if 10+ points below threshold
                } elseif ($min_score >= 70 && $preliminary_score < 60) {
                    continue; // Skip if 10+ points below threshold
                }
                
                // MEDIUM CONFIDENCE (40-69): Moderate filtering
                elseif ($min_score >= 60 && $preliminary_score < 50) {
                    continue; // Skip if 10+ points below
                } elseif ($min_score >= 50 && $preliminary_score < 42) {
                    continue; // Skip if 8+ points below
                } elseif ($min_score >= 40 && $preliminary_score < 35) {
                    continue; // Skip if 5+ points below
                }
                
                // LOW CONFIDENCE (0-39): Conservative filtering for accuracy
                elseif ($min_score >= 30 && $preliminary_score < 25) {
                    continue; // Skip if 5+ points below
                } elseif ($min_score >= 20 && $preliminary_score < 15) {
                    continue; // Skip if 5+ points below
                } elseif ($min_score >= 10 && $preliminary_score < 5) {
                    continue; // Skip if 5+ points below
                }
            }
            
            // Optimize DB queries: Skip attachment checks based on confidence level
            $skip_db_check = false;
            
            // HIGH CONFIDENCE (70-100): Aggressive DB skipping - trust score more
            if ($min_score >= 70) {
                // Skip DB for old files with good scores
                if ($file_age_days > 180 && $preliminary_score >= 65) {
                    $skip_db_check = true; // 6+ months old, high score
                }
                if ($file_age_days > 365 && $preliminary_score >= 60) {
                    $skip_db_check = true; // 1+ year old, good score
                }
                if ($file_age_days > 730 && $preliminary_score >= 50) {
                    $skip_db_check = true; // 2+ years old, decent score
                }
                // Skip for very high preliminary scores regardless of age
                if ($preliminary_score >= 85) {
                    $skip_db_check = true; // Almost certainly unused (thumbnail pattern)
                }
            }
            
            // MEDIUM CONFIDENCE (40-69): Moderate DB skipping - balance speed and accuracy
            elseif ($min_score >= 60) {
                // Threshold 60-69: Moderate skipping
                if ($file_age_days > 365 && $preliminary_score >= 65) {
                    $skip_db_check = true; // 1+ year old, high score
                }
                if ($file_age_days > 730 && $preliminary_score >= 55) {
                    $skip_db_check = true; // 2+ years old, good score
                }
                if ($preliminary_score >= 90) {
                    $skip_db_check = true; // Very high score pattern
                }
            } elseif ($min_score >= 50) {
                // Threshold 50-59: Conservative skipping
                if ($file_age_days > 730 && $preliminary_score >= 60) {
                    $skip_db_check = true; // 2+ years old, high score only
                }
                if ($file_age_days > 1095 && $preliminary_score >= 55) {
                    $skip_db_check = true; // 3+ years old, good score
                }
                if ($preliminary_score >= 90) {
                    $skip_db_check = true; // Very high score pattern
                }
            } elseif ($min_score >= 40) {
                // Threshold 40-49: Minimal skipping
                if ($file_age_days > 1095 && $preliminary_score >= 65) {
                    $skip_db_check = true; // 3+ years old, high score only
                }
                if ($preliminary_score >= 95) {
                    $skip_db_check = true; // Extremely high score
                }
            }
            
            // LOW CONFIDENCE (0-39): No DB skipping - need full validation for accuracy
            // All files in this range require database verification
            
            if (!$skip_db_check) {
                $db_queries_made++; // Increment query counter
                // Direct DB check for attachment (bypass WordPress caching for consistency)
                // Check if this URL exists in postmeta as _wp_attached_file
                $relative_path = str_replace(trailingslashit($this->upload_url), '', $rel_url);
                $like = '%' . $wpdb->esc_like($basename) . '%';
                
                // HIGH CONFIDENCE (70-100): Ultra-fast single combined query, skip options
                if ($min_score >= 70) {
                    // Single UNION query for maximum speed
                    $is_used = $wpdb->get_var($wpdb->prepare(
                        "SELECT 1 FROM (
                            SELECT 1 FROM {$wpdb->postmeta} 
                            WHERE (meta_key = '_wp_attached_file' AND meta_value = %s)
                               OR (meta_key IN ('_thumbnail_id', '_wp_attachment_metadata') AND meta_value LIKE %s)
                            LIMIT 1
                        ) AS postmeta_check
                        UNION ALL
                        SELECT 1 FROM {$wpdb->posts} 
                        WHERE post_content LIKE %s 
                        LIMIT 1",
                        $relative_path,
                        $like,
                        $like
                    ));
                    
                    if ($is_used) continue; // Skip options table entirely for speed
                }
                
                // MEDIUM CONFIDENCE (40-69): Balanced approach
                elseif ($min_score >= 40) {
                    // For large sites (10K+), use combined query
                    if ($total_images > 10000) {
                        // Single UNION query combining postmeta + posts
                        $is_used = $wpdb->get_var($wpdb->prepare(
                            "SELECT 1 FROM (
                                SELECT 1 FROM {$wpdb->postmeta} 
                                WHERE (meta_key = '_wp_attached_file' AND meta_value = %s)
                                   OR (meta_key IN ('_thumbnail_id', '_wp_attachment_metadata') AND meta_value LIKE %s)
                                LIMIT 1
                            ) AS postmeta_check
                            UNION ALL
                            SELECT 1 FROM {$wpdb->posts} 
                            WHERE post_content LIKE %s 
                            LIMIT 1",
                            $relative_path,
                            $like,
                            $like
                        ));
                        
                        if ($is_used) continue;
                        
                        // Skip options for large sites with threshold 50+ (rarely needed)
                        if (!($total_images > 20000 && $min_score >= 50)) {
                            $in_options = $wpdb->get_var($wpdb->prepare(
                                "SELECT 1 FROM {$wpdb->options} WHERE option_value LIKE %s LIMIT 1", 
                                $like
                            ));
                            if ($in_options) continue;
                        }
                    } else {
                        // Standard approach for smaller sites
                        $is_used = $wpdb->get_var($wpdb->prepare(
                            "SELECT 1 FROM {$wpdb->postmeta} 
                            WHERE (meta_key = '_wp_attached_file' AND meta_value = %s)
                               OR (meta_key IN ('_thumbnail_id', '_wp_attachment_metadata') AND meta_value LIKE %s)
                            LIMIT 1",
                            $relative_path,
                            $like
                        ));
                        
                        if ($is_used) continue;

                        $in_content = $wpdb->get_var($wpdb->prepare(
                            "SELECT 1 FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT 1", 
                            $like
                        ));
                        if ($in_content) continue;
                        
                        $in_options = $wpdb->get_var($wpdb->prepare(
                            "SELECT 1 FROM {$wpdb->options} WHERE option_value LIKE %s LIMIT 1", 
                            $like
                        ));
                        if ($in_options) continue;
                    }
                }
                
                // LOW CONFIDENCE (0-39): Thorough validation - check all tables
                else {
                    // Check postmeta
                    $is_used = $wpdb->get_var($wpdb->prepare(
                        "SELECT 1 FROM {$wpdb->postmeta} 
                        WHERE (meta_key = '_wp_attached_file' AND meta_value = %s)
                           OR (meta_key IN ('_thumbnail_id', '_wp_attachment_metadata') AND meta_value LIKE %s)
                        LIMIT 1",
                        $relative_path,
                        $like
                    ));
                    
                    if ($is_used) continue;

                    // Check post content
                    $in_content = $wpdb->get_var($wpdb->prepare(
                        "SELECT 1 FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT 1", 
                        $like
                    ));
                    if ($in_content) continue;
                    
                    // Always check options for low confidence (accuracy critical)
                    $in_options = $wpdb->get_var($wpdb->prepare(
                        "SELECT 1 FROM {$wpdb->options} WHERE option_value LIKE %s LIMIT 1", 
                        $like
                    ));
                    if ($in_options) continue;
                }
            }

            // Use preliminary score if DB check was skipped, otherwise recalculate
            $score = $skip_db_check ? $preliminary_score : AIUIC_AIScore::score($basename, $path);
            
            // Apply threshold filter during scan (not after) to save memory
            if ($min_score > 0 && $score < $min_score) {
                continue; // Skip files below threshold
            }
            
            // Track high-scoring files for early stop (optimized per confidence level)
            if ($min_score >= 70) {
                // High confidence: count all matching results
                $high_score_found++;
            } elseif ($min_score >= 40) {
                // Medium confidence: count scores 60+ for early stop
                if ($score >= 60) {
                    $high_score_found++;
                }
            } else {
                // Low confidence: count scores 40+ for early stop
                if ($score >= 40) {
                    $high_score_found++;
                }
            }

            $results[] = [
                'path' => $path,
                'url'  => $rel_url,
                'name' => $basename,
                'size' => filesize($path),
                'mtime'=> filemtime($path),
                'score'=> $score,
                'age_days' => $file_age_days,
            ];
        }

        // Sort by score desc (highest chance unused first)
        usort($results, function($a,$b){return $b['score'] <=> $a['score'];});
        
        // Store scan info for reporting
        $candidates_found = count($results);
        $files_excluded = $files_checked - $candidates_found;
        
        $this->last_scan_info = [
            'files_checked' => $files_checked,
            'total_images' => $total_images,
            'candidates_found' => $candidates_found,
            'files_excluded' => $files_excluded,
            'scan_completed' => $files_checked >= $total_images,
            'scan_limited' => $files_checked < $total_images
        ];
        
        // Log scan completion with details
        error_log(sprintf(
            'AIUIC Scanner: Checked %d of %d files, Found %d unused candidates (score >= %d), Excluded %d files (used or low score)', 
            $files_checked, $total_images, $candidates_found, $min_score, $files_excluded
        ));
        
        // Threshold filtering already applied during scan for performance
        return $results;
    }
}
