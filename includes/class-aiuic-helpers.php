<?php
if (!defined('ABSPATH')) exit;

class AIUIC_Helpers {
    public static function sanitize_path($path) {
        $path = str_replace('..', '', $path);
        return wp_normalize_path($path);
    }

    public static function human_filesize($bytes, $decimals = 2) {
        return size_format($bytes, $decimals);
    }

    public static function ensure_dir($dir) {
        if (!file_exists($dir)) wp_mkdir_p($dir);
    }
}
