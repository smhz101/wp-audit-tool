<?php
/**
 * Audit Controller Class
 *
 * Manages audit execution state, progress tracking, and step-based execution.
 * Handles REST API endpoints for non-blocking audit runs.
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Controller {
    
    /**
     * Audit state option key
     */
    const STATE_OPTION = 'wp_audit_state';
    
    /**
     * Audit results option key
     */
    const RESULTS_OPTION = 'wp_audit_results';
    
    /**
     * Maximum execution time per step (seconds)
     */
    const MAX_STEP_TIME = 5;
    
    /**
     * Audit steps configuration
     */
    private $steps = [
        'database_overview' => [
            'label' => 'Database Overview',
            'weight' => 5,
        ],
        'table_analysis' => [
            'label' => 'Table Analysis',
            'weight' => 10,
        ],
        'meta_analysis' => [
            'label' => 'Meta Key Analysis',
            'weight' => 10,
        ],
        'orphaned_data' => [
            'label' => 'Orphaned Data Detection',
            'weight' => 8,
        ],
        'revisions' => [
            'label' => 'Revision Analysis',
            'weight' => 4,
        ],
        'autoload' => [
            'label' => 'Autoload Options',
            'weight' => 4,
        ],
        'transients' => [
            'label' => 'Transient Analysis',
            'weight' => 4,
        ],
        'plugin_analysis' => [
            'label' => 'Plugin Impact Analysis',
            'weight' => 10,
        ],
        'health_check' => [
            'label' => 'WordPress Health Check',
            'weight' => 8,
        ],
        'log_analysis' => [
            'label' => 'Log File Analysis',
            'weight' => 10,
        ],
        'post_type_analysis' => [
            'label' => 'Post Type Analysis',
            'weight' => 8,
        ],
        'hooks_analysis' => [
            'label' => 'Hooks & Runtime Analysis',
            'weight' => 8,
        ],
        'cron_analysis' => [
            'label' => 'Cron & Scheduled Events',
            'weight' => 8,
        ],
        'filesystem_analysis' => [
            'label' => 'Filesystem Health Analysis',
            'weight' => 8,
        ],
        'security_check' => [
            'label' => 'Security Configuration Check',
            'weight' => 8,
        ],
        'performance_metrics' => [
            'label' => 'Performance Risk Scoring',
            'weight' => 6,
        ],
        'cleanup_opportunities' => [
            'label' => 'Cleanup Opportunities',
            'weight' => 4,
        ],
        'report_generation' => [
            'label' => 'Report Generation',
            'weight' => 5,
        ],
    ];
    
    /**
     * Configuration
     */
    private $config;
    
    /**
     * Constructor
     */
    public function __construct($config = []) {
        $this->config = $config;
    }
    
    /**
     * Initialize audit state
     *
     * @return array Initial state
     */
    public function initialize_audit() {
        $state = [
            'status' => 'running',
            'current_step' => '',
            'completed_steps' => [],
            'step_results' => [],
            'progress' => 0,
            'started_at' => current_time('mysql'),
            'completed_at' => null,
            'errors' => [],
            'total_weight' => array_sum(array_column($this->steps, 'weight')),
        ];
        
        update_option(self::STATE_OPTION, $state, false);
        delete_option(self::RESULTS_OPTION);
        
        return $state;
    }
    
    /**
     * Get current audit state
     *
     * @return array|null State or null if no audit
     */
    public function get_state() {
        return get_option(self::STATE_OPTION, null);
    }
    
    /**
     * Update audit state
     *
     * @param array $updates State updates
     */
    private function update_state($updates) {
        $state = $this->get_state();
        if (!$state) {
            return;
        }
        
        $state = array_merge($state, $updates);
        update_option(self::STATE_OPTION, $state, false);
    }
    
    /**
     * Execute next audit step
     *
     * @return array Response with status and progress
     */
    public function execute_next_step() {
        $state = $this->get_state();
        
        if (!$state || $state['status'] !== 'running') {
            return [
                'success' => false,
                'message' => 'No active audit',
            ];
        }
        
        // Find next step to execute
        $next_step = $this->get_next_step($state);
        
        if (!$next_step) {
            // All steps complete, finalize
            return $this->finalize_audit($state);
        }
        
        // Update current step
        $this->update_state(['current_step' => $next_step]);
        
        try {
            // Execute step with time limit
            $start_time = microtime(true);
            $result = $this->execute_step($next_step, $state);
            $execution_time = microtime(true) - $start_time;
            
            // Check if step needs to continue (multi-phase execution)
            if (is_array($result) && isset($result['continue']) && $result['continue']) {
                // Step is not complete, needs another execution
                return [
                    'success' => true,
                    'step' => $next_step,
                    'step_label' => $this->steps[$next_step]['label'],
                    'progress' => $state['progress'],
                    'execution_time' => round($execution_time, 2),
                    'completed' => false,
                    'continue' => true,
                    'message' => $result['progress_message'] ?? 'Step in progress...',
                ];
            }
            
            // Mark step as complete
            $state = $this->get_state();
            $state['completed_steps'][] = $next_step;
            $state['step_results'][$next_step] = $result;
            
            // Calculate progress
            $completed_weight = 0;
            foreach ($state['completed_steps'] as $step) {
                $completed_weight += $this->steps[$step]['weight'];
            }
            $state['progress'] = round(($completed_weight / $state['total_weight']) * 100);
            
            $this->update_state($state);
            
            return [
                'success' => true,
                'step' => $next_step,
                'step_label' => $this->steps[$next_step]['label'],
                'progress' => $state['progress'],
                'execution_time' => round($execution_time, 2),
                'completed' => false,
            ];
            
        } catch (Exception $e) {
            // Log error and continue
            $state = $this->get_state();
            $state['errors'][] = [
                'step' => $next_step,
                'error' => $e->getMessage(),
                'time' => current_time('mysql'),
            ];
            $state['completed_steps'][] = $next_step; // Mark as complete to skip
            $this->update_state($state);
            
            return [
                'success' => false,
                'step' => $next_step,
                'error' => $e->getMessage(),
                'progress' => $state['progress'],
            ];
        }
    }
    
    /**
     * Get next step to execute
     *
     * @param array $state Current state
     * @return string|null Next step key or null
     */
    private function get_next_step($state) {
        foreach (array_keys($this->steps) as $step) {
            if (!in_array($step, $state['completed_steps'])) {
                return $step;
            }
        }
        return null;
    }
    
    /**
     * Execute a specific audit step
     *
     * @param string $step Step key
     * @param array $state Current state
     * @return mixed Step result
     */
    private function execute_step($step, $state) {
        // Set time limit for this step
        @set_time_limit(self::MAX_STEP_TIME + 5);
        
        $step_results = $state['step_results'];
        
        switch ($step) {
            case 'database_overview':
                return $this->step_database_overview();
                
            case 'table_analysis':
                return $this->step_table_analysis();
                
            case 'meta_analysis':
                $result = $this->step_meta_analysis($state);
                // Check if step needs to continue
                if (is_array($result) && isset($result['continue']) && $result['continue']) {
                    // Update state and return continue signal
                    $state = array_merge($state, $result['state'] ?? []);
                    update_option(self::STATE_OPTION, $state);
                    return $result;
                }
                return $result;
                
            case 'orphaned_data':
                return $this->step_orphaned_data();
                
            case 'revisions':
                return $this->step_revisions();
                
            case 'autoload':
                return $this->step_autoload();
                
            case 'transients':
                return $this->step_transients();
                
            case 'plugin_analysis':
                $database_data = [
                    'tables' => $step_results['table_analysis']['tables'] ?? [],
                ];
                return $this->step_plugin_analysis($database_data);
                
            case 'health_check':
                return $this->step_health_check();
                
            case 'log_analysis':
                return $this->step_log_analysis();
                
            case 'post_type_analysis':
                return $this->step_post_type_analysis();
                
            case 'hooks_analysis':
                return $this->step_hooks_analysis();
                
            case 'cron_analysis':
                return $this->step_cron_analysis();
                
            case 'filesystem_analysis':
                return $this->step_filesystem_analysis();
                
            case 'security_check':
                return $this->step_security_check();
                
            case 'performance_metrics':
                return $this->step_performance_metrics($step_results);
                
            case 'cleanup_opportunities':
                return $this->step_cleanup_opportunities($step_results);
                
            case 'report_generation':
                return $this->step_report_generation($step_results);
                
            default:
                throw new Exception("Unknown step: {$step}");
        }
    }
    
    /**
     * Step: Database Overview
     */
    private function step_database_overview() {
        $analyzer = new WP_Audit_Database_Analyzer($this->config);
        return $analyzer->get_database_overview();
    }
    
    /**
     * Step: Table Analysis
     */
    private function step_table_analysis() {
        $analyzer = new WP_Audit_Database_Analyzer($this->config);
        return ['tables' => $analyzer->analyze_all_tables()];
    }
    
    /**
     * Step: Meta Analysis (Resilient)
     * 
     * Uses multi-phase execution to handle large datasets
     */
    private function step_meta_analysis($state = []) {
        // Get meta analysis state from main state
        $meta_state = $state['meta_analysis_state'] ?? [];
        
        $analyzer = new UWPAT_Meta_Analyzer_Resilient($this->config);
        $result = $analyzer->analyze_with_state($meta_state);
        
        if ($result['continue']) {
            // Save state and indicate step should continue
            $state['meta_analysis_state'] = $result['state'];
            return [
                'continue' => true,
                'state' => $state,
                'partial_results' => $result['results'],
                'progress_message' => 'Meta analysis in progress (Phase: ' . ($result['state']['phase'] ?? 'unknown') . ')'
            ];
        }
        
        // Analysis complete
        return $result['results'];
    }
    
    /**
     * Step: Orphaned Data
     */
    private function step_orphaned_data() {
        $analyzer = new WP_Audit_Database_Analyzer($this->config);
        return $analyzer->detect_orphaned_data();
    }
    
    /**
     * Step: Revisions
     */
    private function step_revisions() {
        $analyzer = new WP_Audit_Database_Analyzer($this->config);
        return $analyzer->analyze_revisions();
    }
    
    /**
     * Step: Autoload
     */
    private function step_autoload() {
        $analyzer = new WP_Audit_Database_Analyzer($this->config);
        return $analyzer->analyze_autoload();
    }
    
    /**
     * Step: Transients
     */
    private function step_transients() {
        $analyzer = new WP_Audit_Database_Analyzer($this->config);
        return $analyzer->analyze_transients();
    }
    
    /**
     * Step: Plugin Analysis
     */
    private function step_plugin_analysis($database_data) {
        $analyzer = new WP_Audit_Plugin_Impact_Analyzer($this->config);
        return $analyzer->analyze($database_data);
    }
    
    /**
     * Step: Health Check
     */
    private function step_health_check() {
        $checker = new WP_Audit_WordPress_Health_Checker($this->config);
        return $checker->check();
    }
    
    /**
     * Step: Log Analysis
     */
    private function step_log_analysis() {
        $analyzer = new WP_Audit_Log_Analyzer($this->config);
        return $analyzer->analyze();
    }
    
    /**
     * Step: Post Type Analysis
     */
    private function step_post_type_analysis() {
        $analyzer = new WP_Audit_Post_Type_Analyzer($this->config);
        return $analyzer->analyze();
    }
    
    /**
     * Step: Hooks Analysis
     */
    private function step_hooks_analysis() {
        $analyzer = new WP_Audit_Hooks_Analyzer($this->config);
        return $analyzer->analyze();
    }
    
    /**
     * Step: Cron Analysis
     */
    private function step_cron_analysis() {
        $analyzer = new WP_Audit_Cron_Analyzer($this->config);
        return $analyzer->analyze();
    }
    
    /**
     * Step: Filesystem Analysis
     */
    private function step_filesystem_analysis() {
        $analyzer = new UWPAT_Filesystem_Analyzer($this->config);
        return $analyzer->analyze();
    }
    
    /**
     * Step: Security Check
     */
    private function step_security_check() {
        $checker = new UWPAT_Security_Checker($this->config);
        return $checker->analyze();
    }
    
    /**
     * Step: Performance Metrics
     */
    private function step_performance_metrics($step_results) {
        $scorer = new UWPAT_Performance_Scorer($this->config);
        
        // Compile all audit results
        $audit_results = [
            'database' => [
                'overview' => $step_results['database_overview'] ?? [],
                'tables' => $step_results['table_analysis']['tables'] ?? [],
                'meta_keys' => $step_results['meta_analysis'] ?? [],
                'orphaned_data' => $step_results['orphaned_data'] ?? [],
                'revisions' => $step_results['revisions'] ?? [],
                'autoload' => $step_results['autoload'] ?? [],
                'transients' => $step_results['transients'] ?? [],
            ],
            'plugins' => $step_results['plugin_analysis'] ?? [],
            'health' => $step_results['health_check'] ?? [],
            'logs' => $step_results['log_analysis'] ?? [],
            'hooks' => $step_results['hooks_analysis'] ?? [],
            'cron' => $step_results['cron_analysis'] ?? [],
            'filesystem' => $step_results['filesystem_analysis'] ?? [],
            'security' => $step_results['security_check'] ?? [],
        ];
        
        return $scorer->calculate_score($audit_results);
    }
    
    /**
     * Step: Cleanup Opportunities
     */
    private function step_cleanup_opportunities($step_results) {
        $orchestrator = new WP_Audit_Orchestrator($this->config);
        
        $database = [
            'orphaned_data' => $step_results['orphaned_data'] ?? [],
            'revisions' => $step_results['revisions'] ?? [],
            'transients' => $step_results['transients'] ?? [],
            'autoload' => $step_results['autoload'] ?? [],
        ];
        
        $plugins = $step_results['plugin_analysis'] ?? [];
        
        return $orchestrator->identify_cleanup_opportunities_from_data($database, $plugins);
    }
    
    /**
     * Step: Report Generation
     */
    private function step_report_generation($step_results) {
        // Compile all results
        $results = [
            'database' => [
                'overview' => $step_results['database_overview'] ?? [],
                'tables' => $step_results['table_analysis']['tables'] ?? [],
                'meta_keys' => $step_results['meta_analysis'] ?? [],
                'orphaned_data' => $step_results['orphaned_data'] ?? [],
                'revisions' => $step_results['revisions'] ?? [],
                'autoload' => $step_results['autoload'] ?? [],
                'transients' => $step_results['transients'] ?? [],
            ],
            'plugins' => $step_results['plugin_analysis'] ?? [],
            'health' => $step_results['health_check'] ?? [],
            'logs' => $step_results['log_analysis'] ?? [],
            'post_types' => $step_results['post_type_analysis'] ?? [],
            'hooks' => $step_results['hooks_analysis'] ?? [],
            'cron' => $step_results['cron_analysis'] ?? [],
            'performance_metrics' => $step_results['performance_metrics'] ?? [],
            'cleanup_opportunities' => $step_results['cleanup_opportunities'] ?? [],
            'filesystem' => $step_results['filesystem_analysis'] ?? [],
            'performance' => $step_results['performance_scoring'] ?? [],
            'security' => $step_results['security_check'] ?? [],
            'plugin_impact' => $step_results['plugin_impact'] ?? [],
        ];
        
        // Generate executive summary
        $orchestrator = new WP_Audit_Orchestrator($this->config);
        $results['executive_summary'] = $orchestrator->generate_executive_summary_from_data($results);
        $results['recommendations'] = $orchestrator->consolidate_recommendations_from_data($results);
        $results['estimated_savings'] = $orchestrator->calculate_estimated_savings_from_data($results);
        
        // Add metadata with run_id
        $run_id = uniqid('audit-', true);
        $results['metadata'] = [
            'run_id' => $run_id,
            'audit_version' => WP_AUDIT_TOOL_VERSION,
            'timestamp' => current_time('mysql'),
            'site_url' => get_site_url(),
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
        ];
        
        // Use enterprise report generator for professional 4-file output
        // NOTE: Constructor signature is (config array, run_id). Passing run_id as config breaks output.
        $enterprise_generator = new UWPAT_Enterprise_Report_Generator($this->config, $run_id);
        $report_files = $enterprise_generator->generate_all_reports($results);
        
        // Store results for later retrieval
        update_option(self::RESULTS_OPTION, $results, false);
        
        return [
            'report_files' => $report_files,
            'summary' => $results['executive_summary'],
        ];
    }
    
    /**
     * Finalize audit
     *
     * @param array $state Current state
     * @return array Response
     */
    private function finalize_audit($state) {
        $this->update_state([
            'status' => 'completed',
            'progress' => 100,
            'completed_at' => current_time('mysql'),
            'current_step' => '',
        ]);
        
        $report_files = $state['step_results']['report_generation']['report_files'] ?? [];
        
        return [
            'success' => true,
            'completed' => true,
            'progress' => 100,
            'report_files' => $report_files,
            'duration' => $this->calculate_duration($state),
        ];
    }
    
    /**
     * Calculate audit duration
     *
     * @param array $state Audit state
     * @return string Duration string
     */
    private function calculate_duration($state) {
        if (!isset($state['started_at']) || !isset($state['completed_at'])) {
            return 'Unknown';
        }
        
        $start = strtotime($state['started_at']);
        $end = strtotime($state['completed_at']);
        $duration = $end - $start;
        
        return sprintf('%d seconds', $duration);
    }
    
    /**
     * Cancel audit
     *
     * @return bool Success
     */
    public function cancel_audit() {
        $state = $this->get_state();
        if (!$state) {
            return false;
        }
        
        $this->update_state([
            'status' => 'cancelled',
            'completed_at' => current_time('mysql'),
        ]);
        
        return true;
    }
    
    /**
     * Clear audit state
     */
    public function clear_state() {
        delete_option(self::STATE_OPTION);
        delete_option(self::RESULTS_OPTION);
    }
    
    /**
     * Get audit results
     *
     * @return array|null Results or null
     */
    public function get_results() {
        return get_option(self::RESULTS_OPTION, null);
    }
    
    /**
     * Get all steps configuration
     *
     * @return array Steps
     */
    public function get_steps() {
        return $this->steps;
    }
}
