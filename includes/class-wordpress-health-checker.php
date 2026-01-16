<?php
/**
 * WordPress Health Checker Class
 *
 * Audits WordPress configuration, PHP settings, and hosting environment
 * Identifies misconfigurations and performance issues
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_WordPress_Health_Checker {
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * Health check results
     */
    private $results = [];
    
    /**
     * Constructor
     *
     * @param array $config Configuration settings
     */
    public function __construct($config = []) {
        $this->config = $config;
    }
    
    /**
     * Run complete WordPress health check
     *
     * @return array Health check results
     */
    public function check() {
        $this->log_progress('Checking WordPress health...');
        
        $this->results = [
            'wordpress' => $this->check_wordpress_version(),
            'php' => $this->check_php_environment(),
            'server' => $this->check_server_environment(),
            'database' => $this->check_database_config(),
            'caching' => $this->check_caching_status(),
            'cron' => $this->check_cron_health(),
            'rest_api' => $this->check_rest_api(),
            'constants' => $this->check_wp_constants(),
            'file_permissions' => $this->check_file_permissions(),
            'hosting_detection' => $this->detect_hosting_environment(),
            'issues' => [],
            'recommendations' => [],
        ];
        
        // Compile issues and recommendations
        $this->compile_issues();
        $this->generate_recommendations();
        
        return $this->results;
    }
    
    /**
     * Check WordPress version
     *
     * @return array WordPress version info
     */
    private function check_wordpress_version() {
        global $wp_version;
        
        $info = [
            'version' => $wp_version,
            'is_multisite' => is_multisite(),
            'site_url' => get_site_url(),
            'home_url' => get_home_url(),
            'admin_email' => get_option('admin_email'),
            'language' => get_locale(),
            'timezone' => get_option('timezone_string') ?: 'UTC',
            'date_format' => get_option('date_format'),
            'time_format' => get_option('time_format'),
        ];
        
        // Check if version is outdated
        $latest_version = $this->get_latest_wp_version();
        $info['latest_version'] = $latest_version;
        $info['is_outdated'] = version_compare($wp_version, $latest_version, '<');
        
        return $info;
    }
    
    /**
     * Check PHP environment
     *
     * @return array PHP environment info
     */
    private function check_php_environment() {
        $info = [
            'version' => PHP_VERSION,
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'max_input_vars' => ini_get('max_input_vars'),
            'max_input_time' => ini_get('max_input_time'),
            'display_errors' => ini_get('display_errors'),
            'error_reporting' => error_reporting(),
            'opcache_enabled' => function_exists('opcache_get_status') && opcache_get_status(),
            'extensions' => [],
        ];
        
        // Check critical extensions
        $critical_extensions = [
            'curl', 'gd', 'mbstring', 'mysqli', 'zip', 'xml', 'json', 'openssl'
        ];
        
        foreach ($critical_extensions as $ext) {
            $info['extensions'][$ext] = extension_loaded($ext);
        }
        
        // Check recommended PHP version
        $info['meets_recommended'] = version_compare(PHP_VERSION, '7.4', '>=');
        $info['meets_minimum'] = version_compare(PHP_VERSION, '7.4', '>=');
        
        // Parse memory limit
        $info['memory_limit_bytes'] = $this->parse_size(ini_get('memory_limit'));
        $info['memory_limit_mb'] = round($info['memory_limit_bytes'] / 1024 / 1024, 0);
        
        return $info;
    }
    
    /**
     * Check server environment
     *
     * @return array Server info
     */
    private function check_server_environment() {
        $info = [
            'software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'protocol' => $_SERVER['SERVER_PROTOCOL'] ?? 'Unknown',
            'https' => is_ssl(),
            'hostname' => gethostname(),
            'server_ip' => $_SERVER['SERVER_ADDR'] ?? 'Unknown',
            'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? 'Unknown',
        ];
        
        // Detect web server type
        $software_lower = strtolower($info['software']);
        if (stripos($software_lower, 'nginx') !== false) {
            $info['server_type'] = 'nginx';
        } elseif (stripos($software_lower, 'apache') !== false) {
            $info['server_type'] = 'apache';
        } elseif (stripos($software_lower, 'litespeed') !== false) {
            $info['server_type'] = 'litespeed';
        } else {
            $info['server_type'] = 'unknown';
        }
        
        return $info;
    }
    
    /**
     * Check database configuration
     *
     * @return array Database config info
     */
    private function check_database_config() {
        global $wpdb;
        
        $info = [
            'host' => DB_HOST,
            'name' => DB_NAME,
            'charset' => DB_CHARSET,
            'collate' => DB_COLLATE,
            'prefix' => $wpdb->prefix,
        ];
        
        // Get MySQL/MariaDB version
        $db_version = $wpdb->db_version();
        $info['version'] = $db_version;
        
        // Check if MariaDB
        $is_mariadb = $wpdb->get_var("SELECT VERSION()");
        $info['is_mariadb'] = stripos($is_mariadb, 'mariadb') !== false;
        
        // Get database variables
        $variables = [
            'max_allowed_packet',
            'max_connections',
            'wait_timeout',
            'innodb_buffer_pool_size',
        ];
        
        foreach ($variables as $var) {
            $value = $wpdb->get_var($wpdb->prepare(
                "SHOW VARIABLES LIKE %s",
                $var
            ));
            
            if ($value) {
                $result = $wpdb->get_row($wpdb->prepare(
                    "SHOW VARIABLES LIKE %s",
                    $var
                ), ARRAY_N);
                $info['variables'][$var] = $result[1] ?? null;
            }
        }
        
        return $info;
    }
    
    /**
     * Check caching status
     *
     * @return array Caching info
     */
    private function check_caching_status() {
        $info = [
            'object_cache' => false,
            'object_cache_type' => 'none',
            'page_cache' => false,
            'page_cache_plugin' => 'none',
            'cdn' => false,
            'cdn_provider' => 'none',
        ];
        
        // Check object cache
        if (wp_using_ext_object_cache()) {
            $info['object_cache'] = true;
            
            // Try to detect type
            if (class_exists('Redis')) {
                $info['object_cache_type'] = 'Redis';
            } elseif (class_exists('Memcached')) {
                $info['object_cache_type'] = 'Memcached';
            } elseif (function_exists('apcu_cache_info')) {
                $info['object_cache_type'] = 'APCu';
            } else {
                $info['object_cache_type'] = 'Custom';
            }
        }
        
        // Check for page cache plugins
        $cache_plugins = [
            'wp-rocket/wp-rocket.php' => 'WP Rocket',
            'wp-super-cache/wp-cache.php' => 'WP Super Cache',
            'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache',
            'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
            'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
            'wp-optimize/wp-optimize.php' => 'WP-Optimize',
            'autoptimize/autoptimize.php' => 'Autoptimize',
        ];
        
        foreach ($cache_plugins as $plugin => $name) {
            if (is_plugin_active($plugin)) {
                $info['page_cache'] = true;
                $info['page_cache_plugin'] = $name;
                break;
            }
        }
        
        // Check for CDN
        $cdn_plugins = [
            'cloudflare' => 'Cloudflare',
            'cdn-enabler' => 'CDN Enabler',
        ];
        
        foreach ($cdn_plugins as $slug => $name) {
            if (is_plugin_active("{$slug}/{$slug}.php")) {
                $info['cdn'] = true;
                $info['cdn_provider'] = $name;
                break;
            }
        }
        
        return $info;
    }
    
    /**
     * Check cron health
     *
     * @return array Cron health info
     */
    private function check_cron_health() {
        $info = [
            'disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
            'alternate_cron' => defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON,
            'last_run' => null,
            'status' => 'unknown',
        ];
        
        // Check last cron run
        $doing_cron = get_transient('doing_cron');
        if ($doing_cron) {
            $info['last_run'] = $doing_cron;
            $info['currently_running'] = true;
        }
        
        // Test cron spawn
        $cron_request = apply_filters('cron_request', [
            'url' => site_url('wp-cron.php'),
            'args' => [
                'timeout' => 3,
                'blocking' => false,
                'sslverify' => apply_filters('https_local_ssl_verify', false),
            ],
        ]);
        
        if ($info['disabled']) {
            $info['status'] = 'disabled';
        } else {
            $info['status'] = 'enabled';
        }
        
        return $info;
    }
    
    /**
     * Check REST API health
     *
     * @return array REST API info
     */
    private function check_rest_api() {
        $info = [
            'enabled' => true,
            'url' => get_rest_url(),
            'status' => 'unknown',
        ];
        
        // Test REST API
        $response = wp_remote_get(rest_url('wp/v2/types/post'), [
            'timeout' => 5,
            'sslverify' => false,
        ]);
        
        if (is_wp_error($response)) {
            $info['enabled'] = false;
            $info['status'] = 'error';
            $info['error'] = $response->get_error_message();
        } else {
            $code = wp_remote_retrieve_response_code($response);
            $info['status'] = ($code === 200) ? 'working' : 'error';
            $info['response_code'] = $code;
        }
        
        return $info;
    }
    
    /**
     * Check important WordPress constants
     *
     * @return array Constants info
     */
    private function check_wp_constants() {
        $constants = [
            'WP_DEBUG' => defined('WP_DEBUG') ? WP_DEBUG : false,
            'WP_DEBUG_LOG' => defined('WP_DEBUG_LOG') ? WP_DEBUG_LOG : false,
            'WP_DEBUG_DISPLAY' => defined('WP_DEBUG_DISPLAY') ? WP_DEBUG_DISPLAY : false,
            'SCRIPT_DEBUG' => defined('SCRIPT_DEBUG') ? SCRIPT_DEBUG : false,
            'SAVEQUERIES' => defined('SAVEQUERIES') ? SAVEQUERIES : false,
            'WP_POST_REVISIONS' => defined('WP_POST_REVISIONS') ? WP_POST_REVISIONS : true,
            'AUTOSAVE_INTERVAL' => defined('AUTOSAVE_INTERVAL') ? AUTOSAVE_INTERVAL : 60,
            'EMPTY_TRASH_DAYS' => defined('EMPTY_TRASH_DAYS') ? EMPTY_TRASH_DAYS : 30,
            'WP_MEMORY_LIMIT' => defined('WP_MEMORY_LIMIT') ? WP_MEMORY_LIMIT : '40M',
            'WP_MAX_MEMORY_LIMIT' => defined('WP_MAX_MEMORY_LIMIT') ? WP_MAX_MEMORY_LIMIT : '256M',
            'DISABLE_WP_CRON' => defined('DISABLE_WP_CRON') ? DISABLE_WP_CRON : false,
            'WP_CACHE' => defined('WP_CACHE') ? WP_CACHE : false,
        ];
        
        return $constants;
    }
    
    /**
     * Check file permissions
     *
     * @return array File permission info
     */
    private function check_file_permissions() {
        $info = [];
        
        $paths_to_check = [
            'wp-config.php' => ABSPATH . 'wp-config.php',
            'wp-content' => WP_CONTENT_DIR,
            'uploads' => wp_upload_dir()['basedir'],
            'plugins' => WP_PLUGIN_DIR,
            'themes' => get_theme_root(),
        ];
        
        foreach ($paths_to_check as $name => $path) {
            if (file_exists($path)) {
                $perms = fileperms($path);
                $info[$name] = [
                    'path' => $path,
                    'permissions' => substr(sprintf('%o', $perms), -4),
                    'writable' => is_writable($path),
                    'readable' => is_readable($path),
                ];
            }
        }
        
        return $info;
    }
    
    /**
     * Detect hosting environment
     *
     * @return array Hosting detection info
     */
    private function detect_hosting_environment() {
        $info = [
            'provider' => 'Unknown',
            'is_wp_engine' => false,
            'is_managed' => false,
            'features' => [],
        ];
        
        // WP Engine detection
        if (class_exists('WpeCommon') || defined('WPE_PLUGIN_VERSION')) {
            $info['provider'] = 'WP Engine';
            $info['is_wp_engine'] = true;
            $info['is_managed'] = true;
            $info['features'][] = 'Managed WordPress Hosting';
            $info['features'][] = 'EverCache (built-in caching)';
            $info['features'][] = 'CDN Available';
        }
        
        // Other hosting providers
        $server_name = gethostname();
        $server_software = $_SERVER['SERVER_SOFTWARE'] ?? '';
        
        if (stripos($server_software, 'kinsta') !== false) {
            $info['provider'] = 'Kinsta';
            $info['is_managed'] = true;
        } elseif (stripos($server_name, 'cloudways') !== false) {
            $info['provider'] = 'Cloudways';
            $info['is_managed'] = true;
        } elseif (stripos($server_name, 'siteground') !== false) {
            $info['provider'] = 'SiteGround';
            $info['is_managed'] = true;
        } elseif (function_exists('is_pressable') || defined('IS_PRESSABLE')) {
            $info['provider'] = 'Pressable';
            $info['is_managed'] = true;
        } elseif (defined('GD_SYSTEM_PLUGIN_DIR')) {
            $info['provider'] = 'GoDaddy Managed WordPress';
            $info['is_managed'] = true;
        }
        
        return $info;
    }
    
    /**
     * Compile issues from health checks
     */
    private function compile_issues() {
        $issues = [];
        
        // Debug mode in production
        if ($this->results['constants']['WP_DEBUG'] || $this->results['constants']['WP_DEBUG_DISPLAY']) {
            $issues[] = [
                'severity' => 'HIGH',
                'category' => 'Security',
                'issue' => 'Debug mode enabled in production',
                'details' => 'WP_DEBUG or WP_DEBUG_DISPLAY is enabled',
            ];
        }
        
        // Outdated WordPress
        if ($this->results['wordpress']['is_outdated']) {
            $issues[] = [
                'severity' => 'HIGH',
                'category' => 'Security',
                'issue' => 'Outdated WordPress version',
                'details' => "Current: {$this->results['wordpress']['version']}, Latest: {$this->results['wordpress']['latest_version']}",
            ];
        }
        
        // No object cache
        if (!$this->results['caching']['object_cache']) {
            $issues[] = [
                'severity' => 'MEDIUM',
                'category' => 'Performance',
                'issue' => 'No object cache detected',
                'details' => 'Consider enabling Redis or Memcached',
            ];
        }
        
        // Low PHP memory
        if ($this->results['php']['memory_limit_mb'] < 256) {
            $issues[] = [
                'severity' => 'MEDIUM',
                'category' => 'Performance',
                'issue' => 'Low PHP memory limit',
                'details' => "Current: {$this->results['php']['memory_limit']}, Recommended: 256M+",
            ];
        }
        
        // Unlimited revisions
        if ($this->results['constants']['WP_POST_REVISIONS'] === true) {
            $issues[] = [
                'severity' => 'LOW',
                'category' => 'Performance',
                'issue' => 'Unlimited post revisions',
                'details' => 'Consider limiting revisions to reduce database bloat',
            ];
        }
        
        $this->results['issues'] = $issues;
    }
    
    /**
     * Generate recommendations
     */
    private function generate_recommendations() {
        $recommendations = [];
        
        // WP Engine specific
        if ($this->results['hosting_detection']['is_wp_engine']) {
            $recommendations[] = [
                'priority' => 'INFO',
                'recommendation' => 'WP Engine detected - EverCache is built-in, no additional page cache plugin needed',
            ];
        }
        
        // Object cache
        if (!$this->results['caching']['object_cache'] && !$this->results['hosting_detection']['is_managed']) {
            $recommendations[] = [
                'priority' => 'HIGH',
                'recommendation' => 'Enable object caching (Redis/Memcached) for improved performance',
            ];
        }
        
        // Revisions
        if ($this->results['constants']['WP_POST_REVISIONS'] === true) {
            $recommendations[] = [
                'priority' => 'MEDIUM',
                'recommendation' => "Add to wp-config.php: define('WP_POST_REVISIONS', 5);",
            ];
        }
        
        // Cron
        if (!$this->results['cron']['disabled'] && !$this->results['hosting_detection']['is_managed']) {
            $recommendations[] = [
                'priority' => 'MEDIUM',
                'recommendation' => 'Consider disabling WP-Cron and using system cron for better reliability',
            ];
        }
        
        $this->results['recommendations'] = $recommendations;
    }
    
    /**
     * Helper: Get latest WordPress version
     */
    private function get_latest_wp_version() {
        global $wp_version;
        
        // Try to get from transient first
        $latest = get_transient('wp_audit_latest_version');
        if ($latest) {
            return $latest;
        }
        
        // Fallback to current version if unable to check
        return $wp_version;
    }
    
    /**
     * Helper: Parse size string to bytes
     */
    private function parse_size($size) {
        $unit = preg_replace('/[^bkmgtpezy]/i', '', $size);
        $size = preg_replace('/[^0-9\.]/', '', $size);
        
        if ($unit) {
            return round($size * pow(1024, stripos('bkmgtpezy', $unit[0])));
        }
        
        return round($size);
    }
    
    /**
     * Helper: Log progress
     */
    private function log_progress($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::line("  → {$message}");
        }
        
        set_transient('wp_audit_progress', [
            'stage' => 'health_check',
            'message' => $message,
            'timestamp' => time(),
        ], 300);
    }
}
