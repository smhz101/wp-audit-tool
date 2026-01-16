# WP Audit Tool - Example Configuration

/**
 * Custom configuration examples
 * 
 * Place these in wp-config.php or a custom mu-plugin
 */

// ============================================
// SECURITY CONFIGURATIONS
// ============================================

// Force CLI-only mode (disable browser access)
define('WP_AUDIT_CLI_ONLY', true);

// Restrict to specific admin users
add_filter('wp_audit_can_access', function($can_access) {
    $current_user = wp_get_current_user();
    $allowed_users = ['admin', 'superadmin'];
    return in_array($current_user->user_login, $allowed_users);
});

// ============================================
// PERFORMANCE CONFIGURATIONS
// ============================================

// Increase execution time for very large databases
define('WP_AUDIT_MAX_TIME', 600); // 10 minutes

// Increase memory limit
define('WP_AUDIT_MEMORY_LIMIT', '1024M'); // 1GB

// Adjust batch size for queries
define('WP_AUDIT_BATCH_SIZE', 500); // Lower for slower servers

// ============================================
// OUTPUT CONFIGURATIONS
// ============================================

// Custom output directory
define('WP_AUDIT_OUTPUT_DIR', '/home/user/secure-reports');

// Default output formats
add_filter('wp_audit_default_formats', function($formats) {
    return ['html', 'json']; // Exclude console
});

// Auto-include SQL queries in reports
add_filter('wp_audit_include_sql', function($include) {
    return true; // Always include cleanup SQL
});

// ============================================
// THRESHOLD CONFIGURATIONS
// ============================================

// Custom alert thresholds
add_filter('wp_audit_thresholds', function($thresholds) {
    return array_merge($thresholds, [
        'table_size_warning_mb' => 200,    // Increase warning threshold
        'table_size_critical_mb' => 1000,  // Increase critical threshold
        'autoload_warning_kb' => 800,      // More lenient autoload warning
        'postmeta_ratio_warning' => 8.0,   // Adjust postmeta ratio
    ]);
});

// ============================================
// NOTIFICATION CONFIGURATIONS
// ============================================

// Email report after completion
add_action('wp_audit_complete', function($results) {
    $summary = $results['executive_summary'];
    
    // Only email if risk is HIGH or CRITICAL
    if (in_array($summary['risk_level'], ['HIGH', 'CRITICAL'])) {
        wp_mail(
            'admin@example.com',
            'WordPress Audit Alert: ' . $summary['risk_level'],
            'Health Score: ' . $summary['health_score'] . '/100' . "\n" .
            'View full report in wp-content/audit-reports/'
        );
    }
});

// ============================================
// SCHEDULED AUDITS
// ============================================

// Schedule automatic monthly audit
add_action('init', function() {
    if (!wp_next_scheduled('wp_audit_scheduled_run')) {
        wp_schedule_event(
            strtotime('first day of next month 2:00am'),
            'monthly',
            'wp_audit_scheduled_run'
        );
    }
});

add_action('wp_audit_scheduled_run', function() {
    if (defined('WP_CLI') && WP_CLI) {
        WP_CLI::runcommand('audit --format=html,json');
    }
});

// ============================================
// CUSTOM PLUGIN PATTERNS
// ============================================

// Add custom plugin detection patterns
add_filter('wp_audit_plugin_patterns', function($patterns) {
    return array_merge($patterns, [
        'custom_crm_' => 'Custom CRM Plugin',
        'my_plugin_' => 'My Custom Plugin',
    ]);
});

// ============================================
// CLEANUP AUTOMATION (ADVANCED)
// ============================================

/**
 * DANGER: This enables automatic cleanup
 * Only use if you know what you're doing!
 * 
 * Uncomment to enable automatic cleanup of expired transients
 */
/*
add_action('wp_audit_complete', function($results) {
    $transients = $results['database']['transients'];
    
    if ($transients['expired_transients'] > 1000) {
        // Backup first!
        // ... your backup code ...
        
        // Clean expired transients
        global $wpdb;
        $wpdb->query("
            DELETE FROM {$wpdb->options}
            WHERE option_name LIKE '_transient_timeout_%'
            AND option_value < UNIX_TIMESTAMP()
            LIMIT 1000
        ");
    }
});
*/

// ============================================
// INTEGRATION WITH MONITORING
// ============================================

// Send results to monitoring service
add_action('wp_audit_complete', function($results) {
    $summary = $results['executive_summary'];
    
    // Example: New Relic custom event
    if (extension_loaded('newrelic')) {
        newrelic_record_custom_event('WordPressAudit', [
            'health_score' => $summary['health_score'],
            'risk_level' => $summary['risk_level'],
            'database_size_gb' => $summary['database_size']['total_gb'],
            'potential_savings_gb' => $summary['potential_savings']['gb'],
        ]);
    }
    
    // Example: Send to custom API
    wp_remote_post('https://monitoring.example.com/api/wp-audit', [
        'body' => json_encode($summary),
        'headers' => ['Content-Type' => 'application/json'],
    ]);
});

// ============================================
// CUSTOM REPORT FORMATTING
// ============================================

// Add company branding to HTML report
add_filter('wp_audit_html_header', function($header) {
    return $header . '<div class="company-logo"><img src="' . 
           get_stylesheet_directory_uri() . '/logo.png"></div>';
});

// Customize report title
add_filter('wp_audit_report_title', function($title, $site_name) {
    return "Database Health Report - {$site_name} - " . date('F Y');
}, 10, 2);

// ============================================
// DEBUGGING
// ============================================

// Enable verbose logging
define('WP_AUDIT_DEBUG', true);

// Log all queries (for troubleshooting)
add_filter('wp_audit_log_queries', function() {
    return true;
});

// ============================================
// WP ENGINE SPECIFIC
// ============================================

// Override WP Engine detection
add_filter('wp_audit_is_wp_engine', function($is_wp_engine) {
    return true; // Force WP Engine mode
});

// Adjust limits for WP Engine environment
if (class_exists('WpeCommon')) {
    define('WP_AUDIT_MAX_TIME', 120); // WP Engine limit
    define('WP_AUDIT_BATCH_SIZE', 500); // Smaller batches
}
