<?php
/**
 * Ultimate WordPress Audit Tool
 *
 * Enterprise-grade forensic audit system for WordPress installations.
 * Production-safe, step-based execution with comprehensive analysis.
 *
 * @package Ultimate_WP_Audit_Tool
 * @version 2.0.0
 * @author Muzammil
 * @license GPL-2.0+
 *
 * Plugin Name: Ultimate WP Audit Tool
 * Description: Enterprise forensic audit: Database + Logs + Hooks + Cron + Security + Performance. Production-safe, step-based execution with live progress.
 * Version: 2.0.0
 * Author: Muzammil
 * Author URI: https://muzammil.dev
 * Requires PHP: 7.4
 * Requires at least: 5.0
 * License: GPL-2.0+
 * Text Domain: ultimate-wp-audit-tool
 *
 * INSTALLATION:
 * 1. Upload to wp-content/plugins/ultimate-wp-audit-tool/ (or install via admin)
 * 2. Activate the plugin
 * 3. Go to WP Admin → Ultimate WP Audit
 * 4. Click "Start Audit" and watch live progress
 * 5. Download comprehensive HTML/JSON reports
 *
 * FEATURES:
 * - Deep database forensics with growth pattern detection
 * - Log file intelligence with issue clustering
 * - Runtime hooks & execution profiling
 * - Cron & background job analysis
 * - Filesystem health scanning
 * - Security configuration audit
 * - Performance risk scoring
 * - Plugin impact analysis with risk categorization
 * - Step-based execution (survives timeouts/refreshes)
 * - Client-ready HTML reports + machine JSON
 *
 * SAFETY: READ-ONLY by default. No data is modified during audit.
 * Compatible with: WP Engine, high-traffic production sites
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit('Direct access not permitted.');
}

// Define constants
define('UWPAT_VERSION', '2.0.0');
define('UWPAT_PATH', __DIR__);
define('UWPAT_URL', plugins_url('', __FILE__));
define('UWPAT_SLUG', 'ultimate-wp-audit-tool');

// Legacy compatibility
define('WP_AUDIT_TOOL_VERSION', UWPAT_VERSION);
define('WP_AUDIT_TOOL_PATH', UWPAT_PATH);
define('WP_AUDIT_TOOL_URL', UWPAT_URL);

/**
 * Main Audit Tool Class
 *
 * Orchestrates the entire audit process and manages security
 */
class WP_Audit_Tool {
    
    /**
     * Singleton instance
     */
    private static $instance = null;
    
    /**
     * Audit configuration
     */
    private $config = [];
    
    /**
     * Results storage
     */
    private $results = [];
    
    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor - Initialize the audit tool
     */
    private function __construct() {
        $this->set_default_config();
        $this->load_dependencies();
        $this->init_hooks();
    }
    
    /**
     * Set default configuration
     */
    private function set_default_config() {
        $this->config = [
            // Security settings
            'cli_only' => false, // Set to true to disable browser access
            'require_admin' => true,
            'nonce_action' => 'wp_audit_tool_run',
            
            // Performance settings
            'batch_size' => 1000,
            'max_execution_time' => 300,
            'memory_limit' => '512M',
            
            // Thresholds for alerts
            'thresholds' => [
                'table_size_warning_mb' => 100,
                'table_size_critical_mb' => 500,
                'autoload_warning_kb' => 500,
                'autoload_critical_kb' => 1000,
                'revisions_warning' => 10,
                'revisions_critical' => 50,
                'transients_warning' => 1000,
                'transients_critical' => 5000,
                'cron_events_warning' => 50,
                'cron_events_critical' => 200,
                'postmeta_ratio_warning' => 5.0, // postmeta rows / posts
                'postmeta_ratio_critical' => 10.0,
            ],
            
            // Output settings
            'output_formats' => ['console', 'html', 'json'],
            'output_dir' => WP_CONTENT_DIR . '/uploads/wp-audit-reports',
            'include_sql_queries' => false, // Include cleanup SQL (commented out)
            
            // Analysis depth
            'analyze_top_meta_keys' => 50,
            'analyze_top_tables' => 100,
        ];
    }
    
    /**
     * Load required dependencies
     */
    private function load_dependencies() {
        $includes = [
            // Core analyzers
            'includes/class-database-analyzer.php',
            'includes/class-plugin-impact-analyzer.php',
            'includes/class-wordpress-health-checker.php',
            'includes/class-log-analyzer.php',
            'includes/class-post-type-analyzer.php',
            'includes/class-hooks-analyzer.php',
            'includes/class-cron-analyzer.php',
            // New v2.0 analyzers
            'includes/class-filesystem-analyzer.php',
            'includes/class-security-checker.php',
            'includes/class-performance-scorer.php',
            'includes/class-meta-analyzer-resilient.php',
            'includes/class-enterprise-report-generator.php',
            // Report and orchestration
            'includes/class-report-generator.php',
            'includes/class-audit-orchestrator.php',
            'includes/class-audit-controller.php',
            // Admin UI
            'admin/class-admin-ui.php',
        ];
        
        foreach ($includes as $file) {
            $filepath = WP_AUDIT_TOOL_PATH . '/' . $file;
            if (file_exists($filepath)) {
                require_once $filepath;
            } else {
                $this->log_error("Missing required file: {$file}");
            }
        }
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // WP-CLI command
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('audit', [$this, 'run_cli_audit']);
        }
        
        // REST API endpoints
        add_action('rest_api_init', [$this, 'register_rest_routes']);
        
        // Admin UI (unless CLI-only mode)
        if (!$this->config['cli_only']) {
            $controller = new WP_Audit_Controller($this->config);
            $admin_ui = new WP_Audit_Admin_UI($controller);
            $admin_ui->init();
        }
    }
    
    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        // Start audit
        register_rest_route('wp-audit/v1', '/start', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_start_audit'],
            'permission_callback' => [$this, 'rest_permission_check'],
        ]);
        
        // Execute next step
        register_rest_route('wp-audit/v1', '/step', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_execute_step'],
            'permission_callback' => [$this, 'rest_permission_check'],
        ]);
        
        // Get status
        register_rest_route('wp-audit/v1', '/status', [
            'methods' => 'GET',
            'callback' => [$this, 'rest_get_status'],
            'permission_callback' => [$this, 'rest_permission_check'],
        ]);
        
        // Cancel audit
        register_rest_route('wp-audit/v1', '/cancel', [
            'methods' => 'POST',
            'callback' => [$this, 'rest_cancel_audit'],
            'permission_callback' => [$this, 'rest_permission_check'],
        ]);
        
        // Get results
        register_rest_route('wp-audit/v1', '/results', [
            'methods' => 'GET',
            'callback' => [$this, 'rest_get_results'],
            'permission_callback' => [$this, 'rest_permission_check'],
        ]);
    }
    
    /**
     * REST API permission check
     */
    public function rest_permission_check() {
        return current_user_can('manage_options');
    }
    
    /**
     * REST: Start audit
     */
    public function rest_start_audit($request) {
        $controller = new WP_Audit_Controller($this->config);
        $state = $controller->initialize_audit();
        
        return rest_ensure_response([
            'success' => true,
            'message' => 'Audit initialized',
            'state' => $state,
        ]);
    }
    
    /**
     * REST: Execute step
     */
    public function rest_execute_step($request) {
        try {
            $controller = new WP_Audit_Controller($this->config);
            $response = $controller->execute_next_step();
            
            return rest_ensure_response($response);
        } catch (Exception $e) {
            error_log('WP Audit Tool Error: ' . $e->getMessage());
            error_log('Stack trace: ' . $e->getTraceAsString());
            
            return new WP_Error(
                'audit_step_failed',
                'Step execution failed: ' . $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * REST: Get status
     */
    public function rest_get_status($request) {
        $controller = new WP_Audit_Controller($this->config);
        $state = $controller->get_state();
        
        if (!$state) {
            return rest_ensure_response([
                'status' => 'idle',
                'message' => 'No audit running',
            ]);
        }
        
        return rest_ensure_response($state);
    }
    
    /**
     * REST: Cancel audit
     */
    public function rest_cancel_audit($request) {
        $controller = new WP_Audit_Controller($this->config);
        $success = $controller->cancel_audit();
        
        return rest_ensure_response([
            'success' => $success,
            'message' => $success ? 'Audit cancelled' : 'No audit to cancel',
        ]);
    }
    
    /**
     * REST: Get results
     */
    public function rest_get_results($request) {
        $controller = new WP_Audit_Controller($this->config);
        $results = $controller->get_results();
        
        return rest_ensure_response($results);
    }
    
    /**
     * Add admin menu page (legacy method)
     */
    public function add_admin_menu() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        add_management_page(
            'WP Audit Tool',
            'Database Audit',
            'manage_options',
            'wp-audit-tool',
            [$this, 'render_admin_page']
        );
    }
    
    /**
     * Render admin page
     */
    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized access');
        }
        
        wp_nonce_field($this->config['nonce_action'], 'audit_nonce');
        
        ?>
        <div class="wrap">
            <h1>WordPress Database & Performance Audit</h1>
            <div class="notice notice-info">
                <p><strong>READ-ONLY MODE:</strong> This audit tool will NOT modify any data.</p>
                <p>Expected runtime: 2-10 minutes depending on database size.</p>
            </div>
            
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="run_audit">
                <?php wp_nonce_field($this->config['nonce_action'], 'audit_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">Output Format</th>
                        <td>
                            <label><input type="checkbox" name="format[]" value="console" checked> Console Output</label><br>
                            <label><input type="checkbox" name="format[]" value="html" checked> HTML Report</label><br>
                            <label><input type="checkbox" name="format[]" value="json" checked> JSON Export</label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Include SQL Queries</th>
                        <td>
                            <label>
                                <input type="checkbox" name="include_sql" value="1">
                                Include cleanup SQL (commented, optional)
                            </label>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <input type="submit" name="submit" id="submit" class="button button-primary" value="Run Audit">
                </p>
            </form>
            
            <div id="audit-results" style="margin-top: 30px;"></div>
        </div>
        
        <style>
            #audit-results {
                background: #f0f0f1;
                padding: 20px;
                border-radius: 4px;
            }
        </style>
        <?php
    }
    
    /**
     * Handle admin audit request
     */
    public function handle_admin_audit() {
        // Security checks
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized access');
        }
        
        if (!isset($_POST['audit_nonce']) || !wp_verify_nonce($_POST['audit_nonce'], $this->config['nonce_action'])) {
            wp_die('Security check failed');
        }
        
        // Update config based on form input
        if (isset($_POST['format']) && is_array($_POST['format'])) {
            $this->config['output_formats'] = array_map('sanitize_text_field', $_POST['format']);
        }
        
        if (isset($_POST['include_sql'])) {
            $this->config['include_sql_queries'] = true;
        }
        
        // Run audit
        $this->run_audit();
        
        // Redirect back with success message
        wp_redirect(add_query_arg([
            'page' => 'wp-audit-tool',
            'audit' => 'complete'
        ], admin_url('tools.php')));
        exit;
    }
    
    /**
     * Run audit via WP-CLI
     *
     * @param array $args Positional arguments
     * @param array $assoc_args Named arguments
     */
    public function run_cli_audit($args, $assoc_args) {
        WP_CLI::line('===========================================');
        WP_CLI::line('WordPress Database & Performance Audit');
        WP_CLI::line('Version: ' . WP_AUDIT_TOOL_VERSION);
        WP_CLI::line('===========================================');
        WP_CLI::line('');
        
        // Parse CLI arguments
        if (isset($assoc_args['format'])) {
            $this->config['output_formats'] = explode(',', $assoc_args['format']);
        }
        
        if (isset($assoc_args['include-sql'])) {
            $this->config['include_sql_queries'] = true;
        }
        
        if (isset($assoc_args['output-dir'])) {
            $this->config['output_dir'] = $assoc_args['output-dir'];
        }
        
        // Run the audit
        try {
            $results = $this->run_audit();
            
            if ($results) {
                WP_CLI::success('Audit completed successfully!');
                WP_CLI::line('');
                WP_CLI::line('Reports generated:');
                
                if (!empty($results['report_files'])) {
                    foreach ($results['report_files'] as $format => $file) {
                        WP_CLI::line("  - {$format}: {$file}");
                    }
                }
            } else {
                WP_CLI::error('Audit failed to complete.');
            }
            
        } catch (Exception $e) {
            WP_CLI::error('Audit error: ' . $e->getMessage());
        }
    }
    
    /**
     * Main audit execution method
     *
     * @return array Results array
     */
    public function run_audit() {
        // Increase limits for large sites
        @ini_set('memory_limit', $this->config['memory_limit']);
        @set_time_limit($this->config['max_execution_time']);
        
        $start_time = microtime(true);
        
        $this->log_info('Starting WordPress audit...');
        
        try {
            // Initialize orchestrator
            $orchestrator = new WP_Audit_Orchestrator($this->config);
            
            // Run all audit modules
            $this->results = $orchestrator->run();
            
            // Add execution metadata
            $this->results['metadata'] = [
                'audit_version' => WP_AUDIT_TOOL_VERSION,
                'execution_time' => round(microtime(true) - $start_time, 2),
                'timestamp' => current_time('mysql'),
                'site_url' => get_site_url(),
                'wp_version' => get_bloginfo('version'),
                'php_version' => PHP_VERSION,
            ];
            
            // Generate reports
            $report_generator = new WP_Audit_Report_Generator($this->config);
            $this->results['report_files'] = $report_generator->generate_reports($this->results);
            
            $this->log_success('Audit completed in ' . $this->results['metadata']['execution_time'] . ' seconds');
            
            return $this->results;
            
        } catch (Exception $e) {
            $this->log_error('Audit failed: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * AJAX handler for progress updates
     */
    public function ajax_get_progress() {
        check_ajax_referer($this->config['nonce_action']);
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }
        
        // Get progress from transient
        $progress = get_transient('wp_audit_progress');
        
        wp_send_json_success($progress ? $progress : []);
    }
    
    /**
     * Logging methods
     */
    private function log_info($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::line($message);
        } else {
            error_log('[WP Audit Tool] INFO: ' . $message);
        }
    }
    
    private function log_success($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::success($message);
        } else {
            error_log('[WP Audit Tool] SUCCESS: ' . $message);
        }
    }
    
    private function log_error($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::error($message, false);
        } else {
            error_log('[WP Audit Tool] ERROR: ' . $message);
        }
    }
    
    /**
     * Get configuration
     */
    public function get_config() {
        return $this->config;
    }
    
    /**
     * Update configuration
     */
    public function update_config($key, $value) {
        $this->config[$key] = $value;
    }
}

// Initialize the audit tool
function wp_audit_tool_init() {
    return WP_Audit_Tool::get_instance();
}

// Bootstrap
add_action('plugins_loaded', 'wp_audit_tool_init');

// Register activation hook
register_activation_hook(__FILE__, function() {
    // Create output directory if it doesn't exist
    $output_dir = WP_CONTENT_DIR . '/uploads/wp-audit-reports';
    if (!file_exists($output_dir)) {
        wp_mkdir_p($output_dir);
        
        // Add .htaccess for security (prevent direct access to reports)
        $htaccess = $output_dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            $htaccess_content = "# Protect WP Audit Reports\n";
            $htaccess_content .= "<Files ~ \"\\.(html|json)$\">\n";
            $htaccess_content .= "    Order allow,deny\n";
            $htaccess_content .= "    Deny from all\n";
            $htaccess_content .= "</Files>\n";
            file_put_contents($htaccess, $htaccess_content);
        }
    }
});
