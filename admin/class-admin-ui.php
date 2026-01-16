<?php
/**
 * Admin UI Class
 *
 * Renders the WordPress admin interface for the audit tool
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Admin_UI {
    
    /**
     * Controller instance
     */
    private $controller;
    
    /**
     * Constructor
     */
    public function __construct($controller) {
        $this->controller = $controller;
    }
    
    /**
     * Register admin hooks
     */
    public function init() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            'WP Audit',
            'WP Audit',
            'manage_options',
            'wp-audit-tool',
            [$this, 'render_page'],
            'dashicons-analytics',
            80
        );
    }
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_assets($hook) {
        if ($hook !== 'toplevel_page_wp-audit-tool') {
            return;
        }
        
        // Enqueue styles
        wp_enqueue_style(
            'wp-audit-admin',
            WP_AUDIT_TOOL_URL . '/assets/css/admin-style.css',
            [],
            WP_AUDIT_TOOL_VERSION
        );
        
        // Enqueue script
        wp_enqueue_script(
            'wp-audit-progress',
            WP_AUDIT_TOOL_URL . '/assets/js/audit-progress.js',
            ['jquery'],
            WP_AUDIT_TOOL_VERSION,
            true
        );
        
        // Localize script
        wp_localize_script('wp-audit-progress', 'wpAudit', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'restUrl' => rest_url('wp-audit/v1'),
            'nonce' => wp_create_nonce('wp_rest'),
            'steps' => $this->controller->get_steps(),
            'contentUrl' => content_url(),
        ]);
    }
    
    /**
     * Render admin page
     */
    public function render_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }
        
        $state = $this->controller->get_state();
        $results = $this->controller->get_results();
        
        ?>
        <div class="wrap wp-audit-wrap">
            <h1 class="wp-audit-title">
                <span class="dashicons dashicons-analytics"></span>
                WordPress Database Audit Tool
            </h1>
            
            <div class="wp-audit-notice notice notice-info">
                <p>
                    <strong>🔒 Read-Only Mode:</strong> This audit tool will NOT modify any data. 
                    All analysis is completely safe and non-destructive.
                </p>
            </div>
            
            <?php if ($state && $state['status'] === 'running'): ?>
                <div class="wp-audit-notice notice notice-warning">
                    <p><strong>⚠️ Audit in Progress:</strong> An audit is currently running. You can refresh this page to check progress.</p>
                </div>
            <?php endif; ?>
            
            <!-- Main Container -->
            <div class="wp-audit-container">
                
                <!-- Left Column: Controls and Progress -->
                <div class="wp-audit-column-left wp-audit-column">
                    
                    <!-- Control Panel -->
                    <div class="wp-audit-card">
                        <h2>Audit Control</h2>
                        
                        <div class="wp-audit-controls">
                            <button id="wp-audit-start" class="button button-primary button-hero" <?php echo ($state && $state['status'] === 'running') ? 'disabled' : ''; ?>>
                                <span class="dashicons dashicons-search"></span>
                                Start New Audit
                            </button>
                            
                            <button id="wp-audit-cancel" class="button button-secondary" style="display:none;">
                                <span class="dashicons dashicons-no"></span>
                                Cancel Audit
                            </button>
                            
                            <button id="wp-audit-resume" class="button button-secondary" style="display:none;">
                                <span class="dashicons dashicons-controls-play"></span>
                                Resume Audit
                            </button>
                        </div>
                        
                        <div class="wp-audit-info">
                            <p><strong>Expected Duration:</strong> 2-10 minutes (longer for large sites)</p>
                            <p><strong>Database Size:</strong> <span id="wp-audit-db-size">Calculating...</span></p>
                            <p><em>Note: Large sites (millions of rows) use multi-phase processing to avoid timeouts</em></p>
                        </div>
                    </div>
                    
                    <!-- Progress Section -->
                    <div id="wp-audit-progress-section" class="wp-audit-card" style="display:none;">
                        <h2>Audit Progress</h2>
                        
                        <div class="wp-audit-progress-bar-container">
                            <div class="wp-audit-progress-bar">
                                <div id="wp-audit-progress-fill" class="wp-audit-progress-fill" style="width: 0%;">
                                    <span id="wp-audit-progress-text">0%</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="wp-audit-status">
                            <p>
                                <strong>Status:</strong> 
                                <span id="wp-audit-status-text">Idle</span>
                            </p>
                            <p>
                                <strong>Current Step:</strong> 
                                <span id="wp-audit-current-step">-</span>
                            </p>
                            <p>
                                <strong>Elapsed Time:</strong> 
                                <span id="wp-audit-elapsed-time">0s</span>
                            </p>
                        </div>
                    </div>
                    
                    <!-- Steps List -->
                    <div id="wp-audit-steps-section" class="wp-audit-card" style="display:none;">
                        <h2>Audit Steps</h2>
                        <ul id="wp-audit-steps-list" class="wp-audit-steps-list">
                            <!-- Steps will be populated by JS -->
                        </ul>
                    </div>
                    
                </div>
                
                <!-- Right Column: Results and Logs -->
                <div class="wp-audit-column-right wp-audit-column">
                    
                    <!-- Results Section -->
                    <div id="wp-audit-results-section" class="wp-audit-card" style="display:none;">
                        <h2>Audit Results</h2>
                        
                        <div id="wp-audit-results-summary" class="wp-audit-results-summary">
                            <!-- Summary will be populated by JS -->
                        </div>
                        
                        <div class="wp-audit-report-links">
                            <a id="wp-audit-download-html" href="#" class="button button-primary" style="display:none;">
                                <span class="dashicons dashicons-media-document"></span>
                                Download HTML Report
                            </a>
                            <a id="wp-audit-download-json" href="#" class="button button-secondary" style="display:none;">
                                <span class="dashicons dashicons-media-code"></span>
                                Download JSON Report
                            </a>
                        </div>
                    </div>
                    
                    <!-- Activity Log -->
                    <div id="wp-audit-log-section" class="wp-audit-card">
                        <h2>Activity Log</h2>
                        <div id="wp-audit-log" class="wp-audit-log">
                            <p class="wp-audit-log-entry"><span class="wp-audit-log-time"><?php echo current_time('H:i:s'); ?></span> Ready to start audit...</p>
                        </div>
                    </div>
                    
                </div>
                
            </div>
            
            <!-- Previous Results -->
            <?php if ($results && (!$state || $state['status'] !== 'running')): ?>
            <div class="wp-audit-previous-results">
                <div class="wp-audit-card">
                    <h2>Previous Audit Results</h2>
                    
                    <div class="wp-audit-summary-grid">
                        <?php 
                        $summary = $results['executive_summary'] ?? [];
                        if ($summary):
                        ?>
                        <div class="wp-audit-summary-card">
                            <div class="wp-audit-summary-label">Database Size</div>
                            <div class="wp-audit-summary-value"><?php echo esc_html($summary['database_size']['total_gb'] ?? '0'); ?> GB</div>
                        </div>
                        <div class="wp-audit-summary-card">
                            <div class="wp-audit-summary-label">Health Score</div>
                            <div class="wp-audit-summary-value"><?php echo esc_html($summary['health_score'] ?? '0'); ?>/100</div>
                        </div>
                        <div class="wp-audit-summary-card">
                            <div class="wp-audit-summary-label">Risk Level</div>
                            <div class="wp-audit-summary-value wp-audit-risk-<?php echo strtolower($summary['risk_level'] ?? 'low'); ?>">
                                <?php echo esc_html($summary['risk_level'] ?? 'Unknown'); ?>
                            </div>
                        </div>
                        <div class="wp-audit-summary-card">
                            <div class="wp-audit-summary-label">Potential Savings</div>
                            <div class="wp-audit-summary-value"><?php echo esc_html($summary['potential_savings']['gb'] ?? '0'); ?> GB</div>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (isset($results['metadata']['timestamp'])): ?>
                    <p class="wp-audit-timestamp">
                        <em>Last audit: <?php echo esc_html($results['metadata']['timestamp']); ?></em>
                    </p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
        </div>
        <?php
    }
}
