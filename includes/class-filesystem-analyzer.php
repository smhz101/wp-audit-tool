<?php
/**
 * Filesystem Analyzer Class
 *
 * Analyzes WordPress filesystem for size, growth risks, and health issues
 *
 * @package Ultimate_WP_Audit_Tool
 * @since 2.0.0
 */

class UWPAT_Filesystem_Analyzer {
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * Maximum directory depth to scan
     */
    private $max_depth = 3;
    
    /**
     * Size threshold for large files (bytes)
     */
    private $large_file_threshold = 10485760; // 10MB
    
    /**
     * Constructor
     *
     * @param array $config Configuration settings
     */
    public function __construct($config = []) {
        $this->config = $config;
    }
    
    /**
     * Main analysis method
     *
     * @return array Filesystem analysis results
     */
    public function analyze() {
        $results = [
            'wp_content_size' => [],
            'folder_breakdown' => [],
            'cache_folders' => [],
            'backup_files' => [],
            'log_files' => [],
            'large_files' => [],
            'uploads_analysis' => [],
            'growth_risks' => [],
            'recommendations' => [],
            'statistics' => [],
        ];
        
        // Analyze wp-content directory
        $results['wp_content_size'] = $this->analyze_wp_content_size();
        
        // Breakdown by major folders
        $results['folder_breakdown'] = $this->get_folder_breakdown();
        
        // Detect cache folders
        $results['cache_folders'] = $this->detect_cache_folders();
        
        // Find backup files
        $results['backup_files'] = $this->find_backup_files();
        
        // Analyze log files
        $results['log_files'] = $this->analyze_log_files();
        
        // Find large files
        $results['large_files'] = $this->find_large_files();
        
        // Analyze uploads folder
        $results['uploads_analysis'] = $this->analyze_uploads_folder();
        
        // Identify growth risks
        $results['growth_risks'] = $this->identify_growth_risks($results);
        
        // Generate recommendations
        $results['recommendations'] = $this->generate_recommendations($results);
        
        // Calculate statistics
        $results['statistics'] = $this->calculate_statistics($results);
        
        return $results;
    }
    
    /**
     * Analyze wp-content directory size
     *
     * @return array Size information
     */
    private function analyze_wp_content_size() {
        $wp_content = WP_CONTENT_DIR;
        
        return [
            'path' => $wp_content,
            'total_size_mb' => 0, // Will be calculated from breakdown
            'total_size_gb' => 0,
            'accessible' => is_readable($wp_content),
        ];
    }
    
    /**
     * Get breakdown by major folders
     *
     * @return array Folder sizes
     */
    private function get_folder_breakdown() {
        $folders = [
            'plugins' => WP_CONTENT_DIR . '/plugins',
            'mu-plugins' => WP_CONTENT_DIR . '/mu-plugins',
            'themes' => WP_CONTENT_DIR . '/themes',
            'uploads' => WP_CONTENT_DIR . '/uploads',
            'cache' => WP_CONTENT_DIR . '/cache',
            'upgrade' => WP_CONTENT_DIR . '/upgrade',
        ];
        
        $breakdown = [];
        
        foreach ($folders as $name => $path) {
            if (file_exists($path) && is_dir($path)) {
                $size = $this->get_directory_size($path, 1); // Quick estimate
                
                $breakdown[$name] = [
                    'path' => $path,
                    'size_mb' => round($size / 1024 / 1024, 2),
                    'size_gb' => round($size / 1024 / 1024 / 1024, 3),
                    'exists' => true,
                ];
            } else {
                $breakdown[$name] = [
                    'path' => $path,
                    'size_mb' => 0,
                    'size_gb' => 0,
                    'exists' => false,
                ];
            }
        }
        
        return $breakdown;
    }
    
    /**
     * Get directory size (with depth limit for performance)
     *
     * @param string $directory Directory path
     * @param int $current_depth Current depth level
     * @return int Size in bytes
     */
    private function get_directory_size($directory, $current_depth = 0) {
        if ($current_depth > $this->max_depth) {
            return 0;
        }
        
        $size = 0;
        
        try {
            if (!is_readable($directory)) {
                return 0;
            }
            
            $files = @scandir($directory);
            if (!$files) {
                return 0;
            }
            
            foreach ($files as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                
                $path = $directory . '/' . $file;
                
                if (is_link($path)) {
                    continue; // Skip symlinks
                }
                
                if (is_file($path)) {
                    $size += @filesize($path);
                } elseif (is_dir($path)) {
                    $size += $this->get_directory_size($path, $current_depth + 1);
                }
            }
        } catch (Exception $e) {
            // Silently handle permission errors
        }
        
        return $size;
    }
    
    /**
     * Detect cache folders
     *
     * @return array Cache folders found
     */
    private function detect_cache_folders() {
        $cache_patterns = [
            '/cache',
            '/wp-rocket',
            '/w3tc-cache',
            '/litespeed',
            '/autoptimize',
            '/wp-fastest-cache',
            '/wp-super-cache',
            '/nginx-cache',
            '/redis-cache',
            '/object-cache',
        ];
        
        $found_caches = [];
        
        foreach ($cache_patterns as $pattern) {
            $path = WP_CONTENT_DIR . $pattern;
            if (file_exists($path) && is_dir($path)) {
                $size = $this->get_directory_size($path, 1);
                
                $found_caches[] = [
                    'name' => basename($path),
                    'path' => $path,
                    'size_mb' => round($size / 1024 / 1024, 2),
                    'type' => $this->identify_cache_type(basename($path)),
                ];
            }
        }
        
        // Check plugin-specific cache folders
        $plugins_dir = WP_CONTENT_DIR . '/plugins';
        if (is_dir($plugins_dir)) {
            $plugins = @scandir($plugins_dir);
            if ($plugins) {
                foreach ($plugins as $plugin) {
                    if ($plugin === '.' || $plugin === '..') {
                        continue;
                    }
                    
                    $plugin_cache = $plugins_dir . '/' . $plugin . '/cache';
                    if (is_dir($plugin_cache)) {
                        $size = $this->get_directory_size($plugin_cache, 1);
                        if ($size > 1048576) { // > 1MB
                            $found_caches[] = [
                                'name' => $plugin . '/cache',
                                'path' => $plugin_cache,
                                'size_mb' => round($size / 1024 / 1024, 2),
                                'type' => 'plugin',
                            ];
                        }
                    }
                }
            }
        }
        
        return $found_caches;
    }
    
    /**
     * Identify cache type
     *
     * @param string $name Folder name
     * @return string Cache type
     */
    private function identify_cache_type($name) {
        $types = [
            'wp-rocket' => 'page',
            'w3tc-cache' => 'page',
            'litespeed' => 'page',
            'autoptimize' => 'asset',
            'redis-cache' => 'object',
            'object-cache' => 'object',
        ];
        
        return $types[$name] ?? 'unknown';
    }
    
    /**
     * Find backup files
     *
     * @return array Backup files found
     */
    private function find_backup_files() {
        $backup_extensions = ['zip', 'tar', 'tar.gz', 'tgz', 'sql', 'sql.gz', 'bak'];
        $search_paths = [
            WP_CONTENT_DIR . '/uploads',
            WP_CONTENT_DIR,
            ABSPATH,
        ];
        
        $backups = [];
        
        foreach ($search_paths as $search_path) {
            if (!is_readable($search_path)) {
                continue;
            }
            
            $files = @scandir($search_path);
            if (!$files) {
                continue;
            }
            
            foreach ($files as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                
                $filepath = $search_path . '/' . $file;
                
                if (!is_file($filepath)) {
                    continue;
                }
                
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                
                // Check for backup patterns
                if (in_array($ext, $backup_extensions) || 
                    preg_match('/backup|bak|old|archive/i', $file)) {
                    
                    $size = @filesize($filepath);
                    if ($size > 1048576) { // > 1MB
                        $backups[] = [
                            'filename' => $file,
                            'path' => $filepath,
                            'size_mb' => round($size / 1024 / 1024, 2),
                            'modified' => date('Y-m-d H:i:s', filemtime($filepath)),
                        ];
                    }
                }
            }
            
            // Limit to prevent excessive scanning
            if (count($backups) > 20) {
                break;
            }
        }
        
        // Sort by size descending
        usort($backups, function($a, $b) {
            return $b['size_mb'] - $a['size_mb'];
        });
        
        return array_slice($backups, 0, 20);
    }
    
    /**
     * Analyze log files
     *
     * @return array Log files information
     */
    private function analyze_log_files() {
        $log_locations = [
            WP_CONTENT_DIR . '/debug.log',
            WP_CONTENT_DIR . '/error_log',
            WP_CONTENT_DIR . '/php_errors.log',
            WP_CONTENT_DIR . '/uploads',
        ];
        
        $logs = [];
        $total_size = 0;
        
        foreach ($log_locations as $location) {
            if (is_file($location)) {
                $size = @filesize($location);
                $logs[] = [
                    'filename' => basename($location),
                    'path' => $location,
                    'size_mb' => round($size / 1024 / 1024, 2),
                    'modified' => date('Y-m-d H:i:s', filemtime($location)),
                ];
                $total_size += $size;
            } elseif (is_dir($location)) {
                // Scan for .log files
                $files = @scandir($location);
                if ($files) {
                    foreach ($files as $file) {
                        if (substr($file, -4) === '.log') {
                            $filepath = $location . '/' . $file;
                            if (is_file($filepath)) {
                                $size = @filesize($filepath);
                                $logs[] = [
                                    'filename' => $file,
                                    'path' => $filepath,
                                    'size_mb' => round($size / 1024 / 1024, 2),
                                    'modified' => date('Y-m-d H:i:s', filemtime($filepath)),
                                ];
                                $total_size += $size;
                            }
                        }
                    }
                }
            }
        }
        
        return [
            'files' => $logs,
            'total_count' => count($logs),
            'total_size_mb' => round($total_size / 1024 / 1024, 2),
        ];
    }
    
    /**
     * Find large files
     *
     * @return array Large files found
     */
    private function find_large_files() {
        $search_paths = [
            WP_CONTENT_DIR . '/uploads',
            WP_CONTENT_DIR . '/plugins',
        ];
        
        $large_files = [];
        
        foreach ($search_paths as $search_path) {
            $this->find_large_files_recursive($search_path, $large_files, 0);
            
            // Limit results
            if (count($large_files) > 30) {
                break;
            }
        }
        
        // Sort by size descending
        usort($large_files, function($a, $b) {
            return $b['size_mb'] - $a['size_mb'];
        });
        
        return array_slice($large_files, 0, 20);
    }
    
    /**
     * Find large files recursively
     *
     * @param string $directory Directory to search
     * @param array &$results Results array (by reference)
     * @param int $depth Current depth
     */
    private function find_large_files_recursive($directory, &$results, $depth = 0) {
        if ($depth > 2 || count($results) > 30) {
            return;
        }
        
        if (!is_readable($directory)) {
            return;
        }
        
        $files = @scandir($directory);
        if (!$files) {
            return;
        }
        
        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }
            
            $filepath = $directory . '/' . $file;
            
            if (is_link($filepath)) {
                continue;
            }
            
            if (is_file($filepath)) {
                $size = @filesize($filepath);
                if ($size > $this->large_file_threshold) {
                    $results[] = [
                        'filename' => $file,
                        'path' => $filepath,
                        'size_mb' => round($size / 1024 / 1024, 2),
                        'type' => pathinfo($file, PATHINFO_EXTENSION),
                    ];
                }
            } elseif (is_dir($filepath)) {
                $this->find_large_files_recursive($filepath, $results, $depth + 1);
            }
        }
    }
    
    /**
     * Analyze uploads folder
     *
     * @return array Uploads analysis
     */
    private function analyze_uploads_folder() {
        $uploads_dir = wp_upload_dir();
        $base_dir = $uploads_dir['basedir'];
        
        if (!is_dir($base_dir)) {
            return [
                'exists' => false,
                'total_size_mb' => 0,
            ];
        }
        
        $total_size = $this->get_directory_size($base_dir, 2);
        
        // Sample image sizes (check a few attachments)
        $image_sizes = $this->sample_image_sizes();
        
        return [
            'exists' => true,
            'path' => $base_dir,
            'total_size_mb' => round($total_size / 1024 / 1024, 2),
            'total_size_gb' => round($total_size / 1024 / 1024 / 1024, 3),
            'image_sizes_registered' => $image_sizes['registered_count'],
            'avg_sizes_per_image' => $image_sizes['avg_per_image'],
            'potential_bloat' => $image_sizes['avg_per_image'] > 10,
        ];
    }
    
    /**
     * Sample image sizes from attachments
     *
     * @return array Image size statistics
     */
    private function sample_image_sizes() {
        global $wpdb;
        
        // Get registered image sizes
        $registered_sizes = count(get_intermediate_image_sizes());
        
        // Sample 10 recent image attachments
        $sample = $wpdb->get_results("
            SELECT post_id 
            FROM {$wpdb->posts} 
            WHERE post_type = 'attachment' 
            AND post_mime_type LIKE 'image/%'
            ORDER BY ID DESC 
            LIMIT 10
        ");
        
        if (empty($sample)) {
            return [
                'registered_count' => $registered_sizes,
                'avg_per_image' => 0,
            ];
        }
        
        $total_sizes = 0;
        $count = 0;
        
        foreach ($sample as $attachment) {
            $metadata = wp_get_attachment_metadata($attachment->post_id);
            if (isset($metadata['sizes']) && is_array($metadata['sizes'])) {
                $total_sizes += count($metadata['sizes']);
                $count++;
            }
        }
        
        return [
            'registered_count' => $registered_sizes,
            'avg_per_image' => $count > 0 ? round($total_sizes / $count, 1) : 0,
        ];
    }
    
    /**
     * Identify growth risks
     *
     * @param array $results Current results
     * @return array Growth risks
     */
    private function identify_growth_risks($results) {
        $risks = [];
        
        // Large cache folders
        foreach ($results['cache_folders'] as $cache) {
            if ($cache['size_mb'] > 500) {
                $risks[] = [
                    'severity' => 'medium',
                    'category' => 'Cache Growth',
                    'issue' => "Cache folder '{$cache['name']}' is {$cache['size_mb']} MB",
                    'recommendation' => 'Review cache settings and implement regular purging',
                ];
            }
        }
        
        // Large log files
        if ($results['log_files']['total_size_mb'] > 100) {
            $risks[] = [
                'severity' => 'high',
                'category' => 'Log Growth',
                'issue' => "Log files total {$results['log_files']['total_size_mb']} MB",
                'recommendation' => 'Implement log rotation and reduce error logging',
            ];
        }
        
        // Backup files
        if (count($results['backup_files']) > 5) {
            $total_backup_size = array_sum(array_column($results['backup_files'], 'size_mb'));
            $risks[] = [
                'severity' => 'medium',
                'category' => 'Backup Accumulation',
                'issue' => count($results['backup_files']) . " backup files totaling {$total_backup_size} MB",
                'recommendation' => 'Move backups to external storage, clean old backups',
            ];
        }
        
        // Image size bloat
        if (isset($results['uploads_analysis']['potential_bloat']) && $results['uploads_analysis']['potential_bloat']) {
            $risks[] = [
                'severity' => 'medium',
                'category' => 'Image Size Bloat',
                'issue' => "Average {$results['uploads_analysis']['avg_sizes_per_image']} sizes per image",
                'recommendation' => 'Review registered image sizes, disable unused sizes',
            ];
        }
        
        return $risks;
    }
    
    /**
     * Generate recommendations
     *
     * @param array $results Current results
     * @return array Recommendations
     */
    private function generate_recommendations($results) {
        $recommendations = [];
        
        // Cache recommendations
        if (!empty($results['cache_folders'])) {
            $total_cache = array_sum(array_column($results['cache_folders'], 'size_mb'));
            if ($total_cache > 1000) {
                $recommendations[] = [
                    'priority' => 'medium',
                    'category' => 'Cache Management',
                    'issue' => "{$total_cache} MB in cache folders",
                    'action' => 'Implement automated cache purging schedule',
                    'impact' => 'Reduced disk usage',
                ];
            }
        }
        
        // Log recommendations
        foreach ($results['log_files']['files'] as $log) {
            if ($log['size_mb'] > 50) {
                $recommendations[] = [
                    'priority' => 'high',
                    'category' => 'Log Management',
                    'issue' => "{$log['filename']} is {$log['size_mb']} MB",
                    'action' => 'Enable log rotation or archive/delete large logs',
                    'impact' => 'Reduced disk usage and improved performance',
                ];
            }
        }
        
        // Backup recommendations
        if (count($results['backup_files']) > 3) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'Backup Management',
                'issue' => count($results['backup_files']) . ' backup files found in web root',
                'action' => 'Move backups to secure external storage',
                'impact' => 'Improved security and disk space',
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * Calculate statistics
     *
     * @param array $results Current results
     * @return array Statistics
     */
    private function calculate_statistics($results) {
        $total_size_mb = array_sum(array_column($results['folder_breakdown'], 'size_mb'));
        
        return [
            'total_wp_content_mb' => round($total_size_mb, 2),
            'total_wp_content_gb' => round($total_size_mb / 1024, 3),
            'largest_folder' => $this->get_largest_folder($results['folder_breakdown']),
            'total_cache_mb' => array_sum(array_column($results['cache_folders'], 'size_mb')),
            'total_logs_mb' => $results['log_files']['total_size_mb'],
            'total_backups' => count($results['backup_files']),
            'total_backups_mb' => array_sum(array_column($results['backup_files'], 'size_mb')),
            'growth_risks_count' => count($results['growth_risks']),
        ];
    }
    
    /**
     * Get largest folder from breakdown
     *
     * @param array $breakdown Folder breakdown
     * @return string Largest folder name
     */
    private function get_largest_folder($breakdown) {
        $largest = '';
        $largest_size = 0;
        
        foreach ($breakdown as $name => $data) {
            if ($data['size_mb'] > $largest_size) {
                $largest_size = $data['size_mb'];
                $largest = $name;
            }
        }
        
        return $largest . ' (' . round($largest_size, 2) . ' MB)';
    }
}
