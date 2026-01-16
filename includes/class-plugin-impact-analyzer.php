<?php
/**
 * Plugin Impact Analyzer Class
 *
 * Maps database tables to plugins and estimates per-plugin database footprint
 * Identifies plugins causing excessive logging, cron jobs, and database writes
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Plugin_Impact_Analyzer {
    
    /**
     * WordPress database object
     */
    private $wpdb;
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * Analysis results
     */
    private $results = [];
    
    /**
     * Constructor
     *
     * @param array $config Configuration settings
     */
    public function __construct($config = []) {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->config = $config;
    }
    
    /**
     * Run complete plugin impact analysis
     *
     * @param array $db_data Database analysis data
     * @return array Plugin impact analysis
     */
    public function analyze($db_data = []) {
        $this->log_progress('Analyzing plugin impacts...');
        
        // Safety check for tables data
        $tables = isset($db_data['tables']) && is_array($db_data['tables']) ? $db_data['tables'] : [];
        
        $this->results = [
            'installed_plugins' => $this->get_installed_plugins(),
            'plugin_database_footprint' => $this->map_tables_to_plugins($tables),
            'cron_analysis' => $this->analyze_cron_jobs(),
            'high_impact_plugins' => [],
            'logging_plugins' => $this->detect_logging_plugins(),
            'cleanup_recommendations' => [],
        ];
        
        // Identify high-impact plugins
        $this->results['high_impact_plugins'] = $this->identify_high_impact_plugins();
        
        // Generate cleanup recommendations
        $this->results['cleanup_recommendations'] = $this->generate_cleanup_recommendations();
        
        return $this->results;
    }
    
    /**
     * Get list of installed plugins
     *
     * @return array Plugin list with metadata
     */
    private function get_installed_plugins() {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        
        $all_plugins = get_plugins();
        $active_plugins = get_option('active_plugins', []);
        $network_active = is_multisite() ? get_site_option('active_sitewide_plugins', []) : [];
        
        $plugin_list = [];
        
        foreach ($all_plugins as $plugin_file => $plugin_data) {
            $is_active = in_array($plugin_file, $active_plugins, true) || isset($network_active[$plugin_file]);
            
            $plugin_list[] = [
                'name' => $plugin_data['Name'],
                'version' => $plugin_data['Version'],
                'author' => $plugin_data['Author'],
                'file' => $plugin_file,
                'slug' => dirname($plugin_file),
                'is_active' => $is_active,
                'description' => $plugin_data['Description'],
            ];
        }
        
        return $plugin_list;
    }
    
    /**
     * Map database tables to their owning plugins (public for step-based execution)
     *
     * @param array $tables Table data from database analyzer
     * @return array Plugin-to-table mapping
     */
    public function map_tables_to_plugins($tables) {
        $this->log_progress('Mapping tables to plugins...');
        
        $plugin_footprints = [];
        
        // Initialize counters for known plugin patterns
        $plugin_patterns = $this->get_plugin_table_patterns();
        
        foreach ($tables as $table) {
            $plugin_name = $table['estimated_plugin'];
            
            if (!isset($plugin_footprints[$plugin_name])) {
                $plugin_footprints[$plugin_name] = [
                    'plugin' => $plugin_name,
                    'tables' => [],
                    'total_size_mb' => 0,
                    'total_rows' => 0,
                    'table_count' => 0,
                ];
            }
            
            $plugin_footprints[$plugin_name]['tables'][] = [
                'name' => $table['name'],
                'size_mb' => $table['total_size_mb'],
                'rows' => $table['row_count'],
            ];
            
            $plugin_footprints[$plugin_name]['total_size_mb'] += $table['total_size_mb'];
            $plugin_footprints[$plugin_name]['total_rows'] += $table['row_count'];
            $plugin_footprints[$plugin_name]['table_count']++;
        }
        
        // Sort by size descending
        usort($plugin_footprints, function($a, $b) {
            return $b['total_size_mb'] <=> $a['total_size_mb'];
        });
        
        return $plugin_footprints;
    }
    
    /**
     * Analyze WordPress cron jobs (public for step-based execution)
     *
     * @return array Cron analysis
     */
    public function analyze_cron_jobs() {
        $this->log_progress('Analyzing scheduled cron jobs...');
        
        $cron_array = _get_cron_array();
        
        if (!$cron_array || !is_array($cron_array)) {
            return [
                'total_events' => 0,
                'by_plugin' => [],
                'warning_level' => 'OK',
            ];
        }
        
        $total_events = 0;
        $events_by_hook = [];
        
        foreach ($cron_array as $timestamp => $hooks) {
            foreach ($hooks as $hook => $events) {
                $total_events += count($events);
                
                if (!isset($events_by_hook[$hook])) {
                    $events_by_hook[$hook] = 0;
                }
                $events_by_hook[$hook] += count($events);
            }
        }
        
        // Sort by frequency
        arsort($events_by_hook);
        
        // Map hooks to plugins
        $events_by_plugin = [];
        foreach ($events_by_hook as $hook => $count) {
            $plugin = $this->estimate_plugin_from_hook($hook);
            
            if (!isset($events_by_plugin[$plugin])) {
                $events_by_plugin[$plugin] = [
                    'plugin' => $plugin,
                    'event_count' => 0,
                    'hooks' => [],
                ];
            }
            
            $events_by_plugin[$plugin]['event_count'] += $count;
            $events_by_plugin[$plugin]['hooks'][] = [
                'hook' => $hook,
                'count' => $count,
            ];
        }
        
        // Sort by event count
        usort($events_by_plugin, function($a, $b) {
            return $b['event_count'] <=> $a['event_count'];
        });
        
        // Determine warning level
        $warning_level = 'OK';
        if ($total_events > $this->config['thresholds']['cron_events_critical']) {
            $warning_level = 'CRITICAL';
        } elseif ($total_events > $this->config['thresholds']['cron_events_warning']) {
            $warning_level = 'WARNING';
        }
        
        return [
            'total_events' => $total_events,
            'unique_hooks' => count($events_by_hook),
            'top_hooks' => array_slice($events_by_hook, 0, 25, true),
            'by_plugin' => $events_by_plugin,
            'warning_level' => $warning_level,
        ];
    }
    
    /**
     * Detect security and logging plugins (public for step-based execution)
     *
     * @return array Logging plugin analysis
     */
    public function detect_logging_plugins() {
        $this->log_progress('Detecting logging plugins...');
        
        $logging_plugins = [];
        
        // Known logging plugin patterns
        $logging_patterns = [
            'wordfence' => [
                'name' => 'Wordfence Security',
                'tables' => ['wfls_*', 'wflogins', 'wfhits', 'wflocs', 'wfblockediplog'],
                'logs_traffic' => true,
                'logs_logins' => true,
                'logs_404s' => true,
            ],
            'ithemes-security' => [
                'name' => 'iThemes Security',
                'tables' => ['itsec_*'],
                'logs_traffic' => true,
                'logs_logins' => true,
            ],
            'simple-history' => [
                'name' => 'Simple History',
                'tables' => ['simple_history', 'simple_history_contexts'],
                'logs_changes' => true,
            ],
            'activity-log' => [
                'name' => 'Activity Log',
                'tables' => ['aryo_activity_log'],
                'logs_changes' => true,
            ],
            'wp-security-audit-log' => [
                'name' => 'WP Activity Log',
                'tables' => ['wsal_*'],
                'logs_changes' => true,
            ],
            'redirection' => [
                'name' => 'Redirection',
                'tables' => ['redirection_*'],
                'logs_404s' => true,
            ],
            'email-log' => [
                'name' => 'Email Log',
                'tables' => ['wpml_mails'],
                'logs_emails' => true,
            ],
        ];
        
        $prefix = $this->wpdb->prefix;
        
        foreach ($logging_patterns as $slug => $pattern) {
            $found_tables = [];
            
            foreach ($pattern['tables'] as $table_pattern) {
                if (strpos($table_pattern, '*') !== false) {
                    // Wildcard search
                    $like_pattern = $prefix . str_replace('*', '%', $table_pattern);
                    $tables = $this->wpdb->get_col(
                        $this->wpdb->prepare(
                            "SHOW TABLES LIKE %s",
                            $like_pattern
                        )
                    );
                    $found_tables = array_merge($found_tables, $tables);
                } else {
                    // Exact table
                    $table_name = $prefix . $table_pattern;
                    $exists = $this->wpdb->get_var(
                        $this->wpdb->prepare(
                            "SHOW TABLES LIKE %s",
                            $table_name
                        )
                    );
                    if ($exists) {
                        $found_tables[] = $table_name;
                    }
                }
            }
            
            if (!empty($found_tables)) {
                // Calculate size
                $total_size = 0;
                $total_rows = 0;
                
                foreach ($found_tables as $table) {
                    $size_data = $this->wpdb->get_row(
                        $this->wpdb->prepare(
                            "SELECT 
                                TABLE_ROWS as rows,
                                (DATA_LENGTH + INDEX_LENGTH) as size
                            FROM information_schema.TABLES
                            WHERE table_schema = %s AND table_name = %s",
                            DB_NAME,
                            $table
                        )
                    );
                    
                    if ($size_data) {
                        $total_size += $size_data->size;
                        $total_rows += $size_data->rows;
                    }
                }
                
                $logging_plugins[] = [
                    'name' => $pattern['name'],
                    'slug' => $slug,
                    'tables' => $found_tables,
                    'total_size_mb' => round($total_size / 1024 / 1024, 2),
                    'total_rows' => $total_rows,
                    'logs_traffic' => $pattern['logs_traffic'] ?? false,
                    'logs_logins' => $pattern['logs_logins'] ?? false,
                    'logs_404s' => $pattern['logs_404s'] ?? false,
                    'logs_emails' => $pattern['logs_emails'] ?? false,
                    'logs_changes' => $pattern['logs_changes'] ?? false,
                    'has_retention_settings' => $this->check_retention_settings($slug),
                ];
            }
        }
        
        return $logging_plugins;
    }
    
    /**
     * Identify high-impact plugins (public for step-based execution)
     *
     * @return array High-impact plugins
     */
    public function identify_high_impact_plugins() {
        $high_impact = [];
        
        // From database footprint
        foreach ($this->results['plugin_database_footprint'] as $plugin) {
            if ($plugin['total_size_mb'] > 100 || $plugin['total_rows'] > 100000) {
                $high_impact[] = [
                    'plugin' => $plugin['plugin'],
                    'reason' => 'Large database footprint',
                    'size_mb' => $plugin['total_size_mb'],
                    'rows' => $plugin['total_rows'],
                    'impact_level' => $this->calculate_impact_level($plugin['total_size_mb']),
                ];
            }
        }
        
        // From cron jobs
        foreach ($this->results['cron_analysis']['by_plugin'] as $plugin) {
            if ($plugin['event_count'] > 20) {
                $high_impact[] = [
                    'plugin' => $plugin['plugin'],
                    'reason' => 'Excessive cron jobs',
                    'cron_events' => $plugin['event_count'],
                    'impact_level' => 'MEDIUM',
                ];
            }
        }
        
        // From logging plugins
        foreach ($this->results['logging_plugins'] as $plugin) {
            if ($plugin['total_size_mb'] > 50) {
                $high_impact[] = [
                    'plugin' => $plugin['name'],
                    'reason' => 'Large log storage',
                    'size_mb' => $plugin['total_size_mb'],
                    'has_retention' => $plugin['has_retention_settings'],
                    'impact_level' => 'HIGH',
                ];
            }
        }
        
        return $high_impact;
    }
    
    /**
     * Generate cleanup recommendations (public for step-based execution)
     *
     * @return array Recommendations
     */
    public function generate_cleanup_recommendations() {
        $recommendations = [];
        
        // Check Action Scheduler (WooCommerce)
        $action_scheduler_size = 0;
        foreach ($this->results['plugin_database_footprint'] as $plugin) {
            if (stripos($plugin['plugin'], 'Action Scheduler') !== false) {
                $action_scheduler_size = $plugin['total_size_mb'];
                break;
            }
        }
        
        if ($action_scheduler_size > 50) {
            $recommendations[] = [
                'priority' => 'HIGH',
                'plugin' => 'Action Scheduler (WooCommerce)',
                'issue' => "Action Scheduler tables are {$action_scheduler_size} MB",
                'recommendation' => 'Configure Action Scheduler retention or clean old completed actions',
                'estimated_savings_mb' => round($action_scheduler_size * 0.7, 2),
                'sql_cleanup' => $this->get_action_scheduler_cleanup_sql(),
            ];
        }
        
        // Check logging plugins without retention
        foreach ($this->results['logging_plugins'] as $plugin) {
            if (!$plugin['has_retention_settings'] && $plugin['total_size_mb'] > 20) {
                $recommendations[] = [
                    'priority' => 'HIGH',
                    'plugin' => $plugin['name'],
                    'issue' => "No retention settings detected, {$plugin['total_size_mb']} MB of logs",
                    'recommendation' => 'Enable log retention/rotation settings in plugin configuration',
                    'estimated_savings_mb' => round($plugin['total_size_mb'] * 0.5, 2),
                ];
            }
        }
        
        // Check excessive cron events
        if ($this->results['cron_analysis']['total_events'] > $this->config['thresholds']['cron_events_warning']) {
            $recommendations[] = [
                'priority' => 'MEDIUM',
                'plugin' => 'Various',
                'issue' => "{$this->results['cron_analysis']['total_events']} scheduled cron events",
                'recommendation' => 'Review and disable unnecessary scheduled tasks',
                'performance_impact' => 'May cause periodic slowdowns',
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * Helper: Get plugin table patterns
     */
    private function get_plugin_table_patterns() {
        return [
            'woocommerce' => ['wc_', 'woocommerce_', 'actionscheduler'],
            'wordfence' => ['wf', 'wfls_'],
            'yoast' => ['yoast_'],
            'rank_math' => ['rank_math_'],
            'wpforms' => ['wpforms_'],
            'gravity_forms' => ['gf_'],
            'elementor' => ['elementor_'],
            'mailchimp' => ['mailchimp_'],
            'newsletter' => ['newsletter_'],
        ];
    }
    
    /**
     * Helper: Estimate plugin from hook name
     */
    private function estimate_plugin_from_hook($hook) {
        $patterns = [
            'woocommerce' => 'WooCommerce',
            'wc_' => 'WooCommerce',
            'action_scheduler' => 'Action Scheduler (WooCommerce)',
            'wordfence' => 'Wordfence Security',
            'itsec_' => 'iThemes Security',
            'wp_mail' => 'WordPress Core',
            'wp_version_check' => 'WordPress Core',
            'wp_update' => 'WordPress Core',
            'delete_expired_transients' => 'WordPress Core',
            'yoast' => 'Yoast SEO',
            'rank_math' => 'Rank Math SEO',
            'elementor' => 'Elementor',
            'gravityforms' => 'Gravity Forms',
            'wpforms' => 'WPForms',
        ];
        
        $hook_lower = strtolower($hook);
        
        foreach ($patterns as $pattern => $plugin) {
            if (stripos($hook_lower, $pattern) !== false) {
                return $plugin;
            }
        }
        
        return 'Unknown / Custom';
    }
    
    /**
     * Helper: Check if plugin has retention settings
     */
    private function check_retention_settings($plugin_slug) {
        // Check for known retention options in wp_options
        $retention_options = [
            'wordfence' => 'wordfence_ls_duration',
            'ithemes-security' => 'itsec_logs_days_to_keep',
            'simple-history' => 'simple_history_db_purge_days_interval',
            'activity-log' => 'aryo_activity_log_retention_days',
        ];
        
        if (isset($retention_options[$plugin_slug])) {
            $value = get_option($retention_options[$plugin_slug]);
            return $value !== false;
        }
        
        return false;
    }
    
    /**
     * Helper: Calculate impact level
     */
    private function calculate_impact_level($size_mb) {
        if ($size_mb > 500) {
            return 'CRITICAL';
        } elseif ($size_mb > 200) {
            return 'HIGH';
        } elseif ($size_mb > 100) {
            return 'MEDIUM';
        }
        return 'LOW';
    }
    
    /**
     * Helper: Get Action Scheduler cleanup SQL
     */
    private function get_action_scheduler_cleanup_sql() {
        if (!$this->config['include_sql_queries']) {
            return null;
        }
        
        $prefix = $this->wpdb->prefix;
        
        return "
-- OPTIONAL: Clean Action Scheduler completed actions older than 30 days
-- BACKUP YOUR DATABASE BEFORE RUNNING THIS!
-- Uncomment to execute:

/*
DELETE FROM {$prefix}actionscheduler_actions 
WHERE status = 'complete' 
AND scheduled_date_gmt < DATE_SUB(NOW(), INTERVAL 30 DAY)
LIMIT 1000;

DELETE FROM {$prefix}actionscheduler_logs 
WHERE log_date_gmt < DATE_SUB(NOW(), INTERVAL 30 DAY)
LIMIT 1000;
*/
        ";
    }
    
    /**
     * Helper: Log progress
     */
    private function log_progress($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::line("  → {$message}");
        }
        
        set_transient('wp_audit_progress', [
            'stage' => 'plugin_analysis',
            'message' => $message,
            'timestamp' => time(),
        ], 300);
    }
}
