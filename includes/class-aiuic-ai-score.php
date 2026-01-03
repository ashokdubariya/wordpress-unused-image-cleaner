<?php
if (!defined('ABSPATH')) exit;

class AIUIC_AIScore {
    /**
     * Heuristic scoring (0-100): higher = more likely UNUSED
     * 
     * The scoring algorithm analyzes multiple factors:
     * - File naming patterns (WordPress auto-generated thumbnails)
     * - File age (older files more likely forgotten)
     * - File size (tiny thumbnails vs. original images)
     * - File location patterns
     * - Duplicate detection patterns
     * 
     * @param string $file_name The filename
     * @param string $path Full file path
     * @return int Score from 0-100
     */
    public static function score($file_name, $path) {
        $score = 0;
        $factors = [];

        // 1. WordPress auto-generated thumbnail patterns (HIGH CONFIDENCE)
        if (preg_match('/-\d+x\d+\.(jpg|jpeg|png|gif|webp)$/i', $file_name)) {
            $score += 30;
            $factors[] = "WordPress thumbnail (+30)";
        }
        
        // 2. Scaled images (WordPress 5.3+)
        if (preg_match('/-scaled\.(jpg|jpeg|png|gif|webp)$/i', $file_name)) {
            $score += 25;
            $factors[] = "Scaled version (+25)";
        }

        // 3. Hash-like filenames (likely auto-generated/temp files)
        if (preg_match('/^[a-f0-9]{32,}/i', $file_name)) {
            $score += 20;
            $factors[] = 'Hash filename (+20)';
        } elseif (preg_match('/[a-f0-9]{8,}/i', $file_name)) {
            $score += 10;
            $factors[] = 'Contains hash (+10)';
        }

        // 4. File age analysis
        $age_days = (time() - filemtime($path)) / 86400;
        if ($age_days > 730) { // 2+ years
            $score += 25;
            $factors[] = '2+ years old (+25)';
        } elseif ($age_days > 365) { // 1+ year
            $score += 20;
            $factors[] = '1+ year old (+20)';
        } elseif ($age_days > 180) { // 6+ months
            $score += 10;
            $factors[] = '6+ months old (+10)';
        } elseif ($age_days > 90) { // 3+ months
            $score += 5;
            $factors[] = '3+ months old (+5)';
        }

        // 5. File size analysis
        $size = filesize($path);
        if ($size < 5120) { // <5KB (likely tiny thumbnail/icon)
            $score += 15;
            $factors[] = 'Very small <5KB (+15)';
        } elseif ($size < 10240) { // <10KB
            $score += 10;
            $factors[] = 'Small <10KB (+10)';
        } elseif ($size > 5242880) { // >5MB (very large, possibly unused original)
            $score += 5;
            $factors[] = 'Very large >5MB (+5)';
        }

        // 6. Common unused patterns
        if (preg_match('/(tmp|temp|cache|backup|old|copy|\(\d+\))/i', $file_name)) {
            $score += 15;
            $factors[] = 'Temporary/backup pattern (+15)';
        }

        // 7. File extension adjustments
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        
        // SVG often used as permanent icons - reduce score
        if ($ext === 'svg') {
            $score = max(0, $score - 20);
            $factors[] = 'SVG (-20, likely used)';
        }
        
        // ICO files usually kept
        if ($ext === 'ico') {
            $score = max(0, $score - 15);
            $factors[] = 'ICO (-15, likely favicon)';
        }
        
        // WebP modern format, likely intentionally used
        if ($ext === 'webp' && $age_days < 180) {
            $score = max(0, $score - 10);
            $factors[] = 'Recent WebP';
        }

        // 8. Duplicate suffix pattern (image-1.jpg, image-2.jpg)
        if (preg_match('/-\d+\.(jpg|jpeg|png|gif)$/i', $file_name) && !preg_match('/-\d+x\d+\./', $file_name)) {
            $score += 10;
            $factors[] = 'Duplicate suffix (+10)';
        }
        
        // 9. Baseline score for files that passed database checks
        // If a file has NO database references (passed scanner checks), give it a small baseline
        // This ensures even "normal" filenames get some score if they're truly unused
        if ($score < 15 && $age_days > 60) {
            $score += 15;
            $factors[] = 'Baseline (no DB references, +15)';
        }

        // Store factors for debugging (can be retrieved later)
        $final_score = min(100, max(0, (int)$score));
        
        // Optional: log high-confidence scores for review
        if (defined('AIUIC_DEBUG') && AIUIC_DEBUG && $final_score > 80) {
            error_log("AIUIC High Score ({$final_score}): {$file_name} - Factors: " . implode(', ', $factors));
        }

        return $final_score;
    }
}
