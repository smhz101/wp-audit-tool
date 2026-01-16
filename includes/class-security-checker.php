<?php
/**
 * Security Configuration Checker Class
 *
 * Analyzes WordPress security configuration and settings
 *
 * @package Ultimate_WP_Audit_Tool
 * @since 2.0.0
 */

class UWPAT_Security_Checker {
    
    /**
     * Configuration array
     */
    private $config;
    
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
     * @return array Security analysis results
     */
    public function analyze() {
        $results = [
            'security_score' => 0,
            'checks' => [],
            'users' => [],
            'configuration' => [],
            'vulnerabilities' => [],
            'recommendations' => [],
        ];
        
        // Run all security checks
        $results['checks'] = $this->run_security_checks();
        
        // Analyze users
        $results['users'] = $this->analyze_users();
        
        // Check configuration
        $results['configuration'] = $this->check_configuration();
        
        // Identify vulnerabilities
        $results['vulnerabilities'] = $this->identify_vulnerabilities($results);
        
        // Calculate security score
        $results['security_score'] = $this->calculate_security_score($results['checks']);
        
        // Generate recommendations
        $results['recommendations'] = $this->generate_recommendations($results);
        
        return $results;
    }
    
    /**
     * Run all security checks
     *
     * @return array Check results
     */
    private function run_security_checks() {
        $checks = [];
        
        // Check file editing
        $checks['file_editing'] = [
            'name' => 'File Editing Disabled',
            'status' => defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT,
            'severity' => 'high',
            'description' => 'WordPress file editor should be disabled in production',
        ];
        
        // Check debug mode
        $checks['debug_mode'] = [
            'name' => 'Debug Mode',
            'status' => !(defined('WP_DEBUG') && WP_DEBUG),
            'severity' => 'medium',
            'description' => 'Debug mode should be disabled in production',
            'details' => [
                'WP_DEBUG' => defined('WP_DEBUG') ? (WP_DEBUG ? 'true' : 'false') : 'undefined',
                'WP_DEBUG_LOG' => defined('WP_DEBUG_LOG') ? (WP_DEBUG_LOG ? 'true' : 'false') : 'undefined',
                'WP_DEBUG_DISPLAY' => defined('WP_DEBUG_DISPLAY') ? (WP_DEBUG_DISPLAY ? 'true' : 'false') : 'undefined',
            ],
        ];
        
        // Check salts and keys
        $checks['salts'] = [
            'name' => 'Security Salts',
            'status' => $this->check_salts(),
            'severity' => 'critical',
            'description' => 'All security salts and keys should be defined',
        ];
        
        // Check SSL
        $checks['ssl'] = [
            'name' => 'SSL/HTTPS',
            'status' => is_ssl(),
            'severity' => 'high',
            'description' => 'Site should use HTTPS',
            'site_url' => get_site_url(),
        ];
        
        // Check xmlrpc
        $checks['xmlrpc'] = [
            'name' => 'XML-RPC',
            'status' => $this->check_xmlrpc(),
            'severity' => 'medium',
            'description' => 'XML-RPC can be a security risk if not needed',
        ];
        
        // Check REST API
        $checks['rest_api'] = [
            'name' => 'REST API User Enumeration',
            'status' => !$this->check_rest_user_enumeration(),
            'severity' => 'medium',
            'description' => 'User enumeration via REST API should be restricted',
        ];
        
        // Check directory listing
        $checks['directory_listing'] = [
            'name' => 'Directory Listing Protection',
            'status' => $this->check_directory_listing(),
            'severity' => 'high',
            'description' => 'Directory listing should be disabled',
        ];
        
        // Check wp-config.php permissions
        $checks['wp_config_permissions'] = [
            'name' => 'wp-config.php Permissions',
            'status' => $this->check_wp_config_permissions(),
            'severity' => 'critical',
            'description' => 'wp-config.php should not be publicly accessible',
        ];
        
        // Check database prefix
        $checks['db_prefix'] = [
            'name' => 'Database Table Prefix',
            'status' => $this->check_db_prefix(),
            'severity' => 'low',
            'description' => 'Custom database prefix can add security through obscurity',
            'details' => [
                'prefix' => $this->get_db_prefix(),
                'is_default' => $this->get_db_prefix() === 'wp_',
            ],
        ];
        
        // Check auto-updates
        $checks['auto_updates'] = [
            'name' => 'Automatic Updates',
            'status' => $this->check_auto_updates(),
            'severity' => 'medium',
            'description' => 'Automatic core updates should be enabled',
        ];
        
        return $checks;
    }
    
    /**
     * Check if all salts are defined
     *
     * @return bool True if all salts are properly set
     */
    private function check_salts() {
        $required_salts = [
            'AUTH_KEY',
            'SECURE_AUTH_KEY',
            'LOGGED_IN_KEY',
            'NONCE_KEY',
            'AUTH_SALT',
            'SECURE_AUTH_SALT',
            'LOGGED_IN_SALT',
            'NONCE_SALT',
        ];
        
        foreach ($required_salts as $salt) {
            if (!defined($salt) || empty(constant($salt)) || constant($salt) === 'put your unique phrase here') {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Check xmlrpc status
     *
     * @return bool True if xmlrpc is disabled
     */
    private function check_xmlrpc() {
        // Check if xmlrpc.php file exists
        $xmlrpc_file = ABSPATH . 'xmlrpc.php';
        
        // Note: This just checks if file exists, doesn't check if it's filtered
        return !file_exists($xmlrpc_file) || apply_filters('xmlrpc_enabled', false) === false;
    }
    
    /**
     * Check if REST API allows user enumeration
     *
     * @return bool True if enumeration is possible
     */
    private function check_rest_user_enumeration() {
        // Simple check - in production this endpoint should be restricted
        return true; // Assume it's exposed unless specifically filtered
    }
    
    /**
     * Check directory listing protection
     *
     * @return bool True if protected
     */
    private function check_directory_listing() {
        // Check for index.php in uploads
        $uploads_dir = wp_upload_dir();
        $index_file = $uploads_dir['basedir'] . '/index.php';
        
        return file_exists($index_file);
    }
    
    /**
     * Check wp-config.php permissions
     *
     * @return bool True if properly secured
     */
    private function check_wp_config_permissions() {
        $wp_config = ABSPATH . 'wp-config.php';
        
        if (!file_exists($wp_config)) {
            return false;
        }
        
        $perms = fileperms($wp_config);
        $perms_octal = substr(sprintf('%o', $perms), -4);
        
        // Check if it's readable by others (xxx4, xxx5, xxx6, xxx7)
        return !in_array(substr($perms_octal, -1), ['4', '5', '6', '7']);
    }
    
    /**
     * Check database prefix
     *
     * @return bool True if not using default prefix
     */
    private function check_db_prefix() {
        global $wpdb;
        return $wpdb->prefix !== 'wp_';
    }
    
    /**
     * Get database prefix
     *
     * @return string Database prefix
     */
    private function get_db_prefix() {
        global $wpdb;
        return $wpdb->prefix;
    }
    
    /**
     * Check auto-updates configuration
     *
     * @return bool True if enabled
     */
    private function check_auto_updates() {
        // Check if major auto-updates are enabled
        return !defined('WP_AUTO_UPDATE_CORE') || WP_AUTO_UPDATE_CORE !== false;
    }
    
    /**
     * Analyze users
     *
     * @return array User analysis
     */
    private function analyze_users() {
        $user_counts = count_users();
        
        // Get admin users count (without personal data)
        $admin_users = get_users(['role' => 'administrator', 'fields' => 'ID']);
        
        return [
            'total_users' => $user_counts['total_users'],
            'roles' => $user_counts['avail_roles'],
            'admin_count' => count($admin_users),
            'admin_warning' => count($admin_users) > 3,
        ];
    }
    
    /**
     * Check configuration
     *
     * @return array Configuration details
     */
    private function check_configuration() {
        return [
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'php_version_ok' => version_compare(PHP_VERSION, '7.4', '>='),
            'multisite' => is_multisite(),
            'permalink_structure' => get_option('permalink_structure'),
            'timezone' => get_option('timezone_string') ?: 'UTC',
            'language' => get_locale(),
        ];
    }
    
    /**
     * Identify vulnerabilities
     *
     * @param array $results Current results
     * @return array Vulnerabilities found
     */
    private function identify_vulnerabilities($results) {
        $vulnerabilities = [];
        
        foreach ($results['checks'] as $key => $check) {
            if (!$check['status']) {
                $vulnerability = [
                    'check' => $check['name'],
                    'severity' => $check['severity'],
                    'description' => $check['description'],
                ];
                
                if (isset($check['details'])) {
                    $vulnerability['details'] = $check['details'];
                }
                
                $vulnerabilities[] = $vulnerability;
            }
        }
        
        // Add user-related vulnerabilities
        if ($results['users']['admin_warning']) {
            $vulnerabilities[] = [
                'check' => 'Multiple Admin Users',
                'severity' => 'medium',
                'description' => "Site has {$results['users']['admin_count']} administrator accounts",
            ];
        }
        
        return $vulnerabilities;
    }
    
    /**
     * Calculate security score
     *
     * @param array $checks Security checks
     * @return int Score 0-100
     */
    private function calculate_security_score($checks) {
        $total = 0;
        $max_score = 0;
        
        $severity_weights = [
            'critical' => 20,
            'high' => 15,
            'medium' => 10,
            'low' => 5,
        ];
        
        foreach ($checks as $check) {
            $weight = $severity_weights[$check['severity']] ?? 10;
            $max_score += $weight;
            
            if ($check['status']) {
                $total += $weight;
            }
        }
        
        return $max_score > 0 ? round(($total / $max_score) * 100) : 0;
    }
    
    /**
     * Generate recommendations
     *
     * @param array $results Current results
     * @return array Recommendations
     */
    private function generate_recommendations($results) {
        $recommendations = [];
        
        foreach ($results['vulnerabilities'] as $vuln) {
            $priority = $vuln['severity'];
            
            $recommendation = [
                'priority' => $priority,
                'category' => 'Security',
                'issue' => $vuln['check'],
                'action' => $this->get_remediation_action($vuln),
                'impact' => 'Improved security posture',
            ];
            
            $recommendations[] = $recommendation;
        }
        
        // Add general security recommendations
        if ($results['security_score'] < 70) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'Security Hardening',
                'issue' => "Security score is {$results['security_score']}/100",
                'action' => 'Review and implement security best practices',
                'impact' => 'Significantly improved security',
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * Get remediation action for vulnerability
     *
     * @param array $vulnerability Vulnerability details
     * @return string Remediation action
     */
    private function get_remediation_action($vulnerability) {
        $actions = [
            'File Editing Disabled' => 'Add define(\'DISALLOW_FILE_EDIT\', true); to wp-config.php',
            'Debug Mode' => 'Set WP_DEBUG to false in wp-config.php for production',
            'Security Salts' => 'Generate and add security salts from WordPress.org',
            'SSL/HTTPS' => 'Install SSL certificate and force HTTPS',
            'XML-RPC' => 'Disable XML-RPC if not needed via plugin or .htaccess',
            'REST API User Enumeration' => 'Restrict REST API user endpoint access',
            'Directory Listing Protection' => 'Add index.php files to prevent directory listing',
            'wp-config.php Permissions' => 'Set wp-config.php permissions to 400 or 440',
            'Database Table Prefix' => 'Consider changing default wp_ prefix (requires migration)',
            'Automatic Updates' => 'Enable automatic core updates in wp-config.php',
            'Multiple Admin Users' => 'Review and remove unnecessary admin accounts',
        ];
        
        return $actions[$vulnerability['check']] ?? 'Review security configuration';
    }
}
