<?php
if (!defined('ABSPATH')) exit;

class AIUIC_Backup {
    private static $instance = null;
    private $backup_dir;
    private $upload_base;
    private $meta_file;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function __construct() {
        $upload = wp_get_upload_dir();
        $this->upload_base = wp_normalize_path($upload['basedir']);
        $this->backup_dir = wp_normalize_path($upload['basedir'] . '/wp-unused-backup');
        $this->meta_file = $this->backup_dir . '/.backup-meta.json';
        AIUIC_Helpers::ensure_dir($this->backup_dir);
    }

    public function move_to_backup($path) {
        $path = AIUIC_Helpers::sanitize_path($path);
        if (!file_exists($path)) {
            error_log("AIUIC Backup: File does not exist: {$path}");
            return false;
        }

        // Normalize the path
        $path = wp_normalize_path($path);
        $upload_base = wp_normalize_path($this->upload_base);
        
        // Get relative path from uploads directory
        $relative_path = str_replace($upload_base . '/', '', $path);
        
        // Double check we got a relative path
        if ($relative_path === $path) {
            // Path might not have trailing slash, try without it
            $relative_path = str_replace($upload_base, '', $path);
            $relative_path = ltrim($relative_path, '/');
        }
        
        error_log("AIUIC Backup: Moving file. Original: {$path}, Relative: {$relative_path}");
        
        // Create unique backup filename with timestamp
        $timestamp = time();
        $basename = basename($path);
        $backup_filename = $timestamp . '_' . $basename;
        $dest = $this->backup_dir . '/' . $backup_filename;
        
        // Avoid overwrite
        $dest = $this->uniquify($dest);
        $backup_filename = basename($dest);

        // Copy file to backup location first
        if (@copy($path, $dest)) {
            // Verify the copy was successful
            if (file_exists($dest) && filesize($dest) === filesize($path)) {
                // Try multiple methods to delete the original file
                $deleted = false;
                $error_details = '';
                
                // Method 1: Try direct unlink
                if (@unlink($path)) {
                    $deleted = true;
                } else {
                    $error_details .= 'Method 1 (unlink) failed. ';
                    
                    // Method 2: Try chmod first then unlink
                    @chmod($path, 0666);
                    if (@unlink($path)) {
                        $deleted = true;
                    } else {
                        $error_details .= 'Method 2 (chmod+unlink) failed. ';
                        
                        // Method 3: Try changing directory permissions
                        $dir = dirname($path);
                        $old_dir_perms = @fileperms($dir);
                        @chmod($dir, 0777);
                        @chmod($path, 0666);
                        
                        if (@unlink($path)) {
                            $deleted = true;
                        } else {
                            $error_details .= 'Method 3 (dir chmod) failed. ';
                            
                            // Method 4: Try using WordPress delete function
                            if (function_exists('wp_delete_file')) {
                                if (wp_delete_file($path)) {
                                    $deleted = true;
                                } else {
                                    $error_details .= 'Method 4 (wp_delete_file) failed. ';
                                }
                            }
                        }
                        
                        // Restore directory permissions
                        if ($old_dir_perms !== false) {
                            @chmod($dir, $old_dir_perms);
                        }
                    }
                }
                
                if ($deleted) {
                    $this->save_metadata($backup_filename, $relative_path);
                    error_log("AIUIC Backup: Success! File moved to: {$dest}");
                    return $dest;
                } else {
                    // Couldn't delete original, remove backup copy and report error
                    @unlink($dest);
                    
                    // Get file ownership info for better error message
                    $file_owner = function_exists('posix_getpwuid') ? posix_getpwuid(fileowner($path)) : null;
                    $file_group = function_exists('posix_getgrgid') ? posix_getgrgid(filegroup($path)) : null;
                    $current_user = function_exists('posix_getpwuid') ? posix_getpwuid(posix_geteuid()) : null;
                    
                    $ownership_info = '';
                    if ($file_owner && $current_user) {
                        $ownership_info = sprintf(
                            'File owned by %s:%s, PHP running as %s',
                            $file_owner['name'],
                            $file_group ? $file_group['name'] : 'unknown',
                            $current_user['name']
                        );
                    }
                    
                    error_log("AIUIC Backup: PERMISSION DENIED - Cannot delete: {$path}");
                    error_log("AIUIC Backup: {$error_details}");
                    if ($ownership_info) {
                        error_log("AIUIC Backup: {$ownership_info}");
                    }
                    error_log("AIUIC Backup: FIX: Run this command in terminal:");
                    error_log("AIUIC Backup: sudo chown -R www-data:www-data /var/www/html/wordpress/wordpress_683/wp-content/uploads/");
                    
                    return false;
                }
            } else {
                @unlink($dest);
                error_log("AIUIC Backup: Copy verification failed for: {$path}");
                return false;
            }
        } else {
            $error = error_get_last();
            $error_msg = $error ? $error['message'] : 'Unknown error';
            error_log("AIUIC Backup: Failed to copy {$path} to {$dest} - Error: {$error_msg}");
            return false;
        }
    }

    public function restore_from_backup($backup_filename) {
        $backup_filename = basename($backup_filename);
        $src = $this->backup_dir . '/' . $backup_filename;
        
        if (!file_exists($src)) return false;

        // Get original path from metadata
        $original_relative_path = $this->get_metadata($backup_filename);
        
        if ($original_relative_path) {
            // Restore to original location
            $dest = wp_normalize_path($this->upload_base . '/' . $original_relative_path);
        } else {
            // Fallback: Try to extract from old naming convention or restore to root
            // Check if filename has timestamp prefix
            if (preg_match('/^\d+_(.+)$/', $backup_filename, $matches)) {
                $original_name = $matches[1];
            } else {
                $original_name = $backup_filename;
            }
            
            // Try to find original location by checking if file had year/month pattern
            // This is a best-effort guess for files backed up before metadata system
            $dest = wp_normalize_path($this->upload_base . '/' . $original_name);
            
            // Log warning that original location is unknown
            error_log("AIUIC: No metadata found for {$backup_filename}, restoring to uploads root");
        }

        // Ensure destination directory exists
        $dest_dir = dirname($dest);
        if (!file_exists($dest_dir)) {
            wp_mkdir_p($dest_dir);
        }

        // If file already exists at destination, make it unique
        if (file_exists($dest)) {
            $dest = $this->uniquify($dest);
        }

        if (@rename($src, $dest)) {
            // Remove metadata entry if exists
            $this->remove_metadata($backup_filename);
            // Note: Logging is handled by the admin handler for batch operations
            return $dest;
        }
        
        return false;
    }

    private function save_metadata($backup_filename, $original_path) {
        $metadata = $this->load_all_metadata();
        $metadata[$backup_filename] = $original_path;
        
        $json = json_encode($metadata, JSON_PRETTY_PRINT);
        if ($json === false) {
            error_log("AIUIC: Failed to encode metadata JSON: " . json_last_error_msg());
            return false;
        }
        
        $result = file_put_contents($this->meta_file, $json);
        if ($result === false) {
            error_log("AIUIC: Failed to write metadata file: {$this->meta_file}");
            return false;
        }
        
        error_log("AIUIC: Metadata saved successfully. File: {$backup_filename}, Path: {$original_path}");
        return true;
    }

    private function get_metadata($backup_filename) {
        $metadata = $this->load_all_metadata();
        return isset($metadata[$backup_filename]) ? $metadata[$backup_filename] : null;
    }

    public function remove_metadata($backup_filename) {
        $metadata = $this->load_all_metadata();
        if (isset($metadata[$backup_filename])) {
            unset($metadata[$backup_filename]);
            file_put_contents($this->meta_file, json_encode($metadata, JSON_PRETTY_PRINT));
        }
    }

    private function load_all_metadata() {
        if (file_exists($this->meta_file)) {
            $content = file_get_contents($this->meta_file);
            if ($content === false) {
                error_log("AIUIC: Failed to read metadata file: {$this->meta_file}");
                return $this->attempt_metadata_recovery();
            }
            
            if (empty(trim($content))) {
                error_log("AIUIC: Metadata file is empty");
                return $this->attempt_metadata_recovery();
            }
            
            $metadata = json_decode($content, true);
            if ($metadata === null && json_last_error() !== JSON_ERROR_NONE) {
                error_log("AIUIC: Failed to decode metadata JSON: " . json_last_error_msg());
                return $this->attempt_metadata_recovery();
            }
            
            return is_array($metadata) ? $metadata : [];
        }
        
        // File doesn't exist - attempt recovery
        error_log("AIUIC: Metadata file missing: {$this->meta_file} - Attempting recovery");
        return $this->attempt_metadata_recovery();
    }
    
    /**
     * Attempt to recover metadata by analyzing backup filenames
     * Backup files are named: timestamp_originalfilename.ext
     * We can extract the original filename but not the full path
     */
    private function attempt_metadata_recovery() {
        if (!is_dir($this->backup_dir)) {
            return [];
        }
        
        $files = scandir($this->backup_dir);
        $recovered_metadata = [];
        
        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || $file === '.backup-meta.json') {
                continue;
            }
            
            // Try to extract original filename from timestamp prefix
            // Format: 1234567890_originalfile.jpg
            if (preg_match('/^\d+_(.+)$/', $file, $matches)) {
                $original_filename = $matches[1];
                // Store with unknown path marker - will restore to uploads root
                $recovered_metadata[$file] = 'unknown/' . $original_filename;
                error_log("AIUIC Recovery: Found backup file {$file}, original likely: {$original_filename}");
            }
        }
        
        // Save recovered metadata
        if (!empty($recovered_metadata)) {
            file_put_contents($this->meta_file, json_encode($recovered_metadata, JSON_PRETTY_PRINT));
            error_log("AIUIC Recovery: Saved metadata for " . count($recovered_metadata) . " files");
        }
        
        return $recovered_metadata;
    }

    private function uniquify($path) {
        if (!file_exists($path)) return $path;
        
        $dir = dirname($path);
        $filename = basename($path);
        $parts = pathinfo($filename);
        
        $i = 1;
        while (file_exists($path)) {
            if (isset($parts['extension'])) {
                $new_filename = $parts['filename'] . '_' . $i . '.' . $parts['extension'];
            } else {
                $new_filename = $filename . '_' . $i;
            }
            $path = $dir . '/' . $new_filename;
            $i++;
        }
        return $path;
    }

    // Get original path for display purposes
    public function get_original_path($backup_filename) {
        return $this->get_metadata($backup_filename);
    }
}
