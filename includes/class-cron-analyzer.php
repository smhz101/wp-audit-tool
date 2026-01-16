<?php
/**
 * Cron & Scheduled Events Analyzer Class
 *
 * Analyzes WordPress cron jobs and Action Scheduler events
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Cron_Analyzer {
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * WordPress database instance
     */
    private $wpdb;
    
    /**
     * Constructor
     *
     * @param array $config Configuration settings
     */
    public function __construct($config = []) {
        global $wpdb;
        $this->config = $config;
        $this->wpdb = $wpdb;
    }
    
    /**
     * Main analysis method
     *
     * @return array Cron analysis results
     */
    public function analyze() {
        $results = [
            'wp_cron' => [],
            'action_scheduler' => [],
            'statistics' => [],
            'issues' => [],
            'recommendations' => [],
        ];
        
        // Analyze WordPress Cron
        $results['wp_cron'] = $this->analyze_wp_cron();
        
        // Analyze Action Scheduler (if present)
        if ($this->is_action_scheduler_active()) {
            $results['action_scheduler'] = $this->analyze_action_scheduler();
        }
        
        // Calculate statistics
        $results['statistics'] = $this->calculate_statistics($results);
        
        // Identify issues
        $results['issues'] = $this->identify_issues($results);
        
        // Generate recommendations
        $results['recommendations'] = $this->generate_recommendations($results);
        
        return $results;
    }
    
    /**
     * Analyze WordPress Cron
     *
     * @return array WP Cron analysis
     */
    private function analyze_wp_cron() {
        $cron_array = _get_cron_array();
        
        $analysis = [
            'total_events' => 0,
            'unique_hooks' => [],
            'events' => [],
            'schedules' => [],
            'by_frequency' => [],
            'by_source' => [
                'core' => [],
                'plugin' => [],
                'theme' => [],
                'unknown' => [],
            ],
            'orphaned_events' => [],
            'high_frequency_events' => [],
            'next_24h_events' => 0,
        ];
        
        if (empty($cron_array)) {
            return $analysis;
        }
        
        $now = time();
        $next_24h = $now + (24 * HOUR_IN_SECONDS);
        
        // Get all registered schedules
        $schedules = wp_get_schedules();
        $analysis['schedules'] = $schedules;
        
        // Analyze each scheduled event
        foreach ($cron_array as $timestamp => $cron_events) {
            foreach ($cron_events as $hook => $events) {
                foreach ($events as $event_key => $event) {
                    $analysis['total_events']++;
                    
                    // Track unique hooks
                    if (!in_array($hook, $analysis['unique_hooks'])) {
                        $analysis['unique_hooks'][] = $hook;
                    }
                    
                    $schedule = $event['schedule'] ?? 'single';
                    $interval = isset($event['interval']) ? $event['interval'] : 0;
                    $next_run = $timestamp;
                    
                    $event_data = [
                        'hook' => $hook,
                        'schedule' => $schedule,
                        'interval' => $interval,
                        'interval_human' => $this->format_interval($interval),
                        'next_run' => $next_run,
                        'next_run_human' => $this->format_next_run($next_run),
                        'time_until' => $next_run - $now,
                        'args' => $event['args'] ?? [],
                        'source' => $this->identify_cron_source($hook),
                    ];
                    
                    $analysis['events'][] = $event_data;
                    
                    // Count by frequency
                    if (!isset($analysis['by_frequency'][$schedule])) {
                        $analysis['by_frequency'][$schedule] = 0;
                    }
                    $analysis['by_frequency'][$schedule]++;
                    
                    // Count by source
                    $source_type = $event_data['source']['type'];
                    $analysis['by_source'][$source_type][] = $event_data;
                    
                    // Check if event is in next 24 hours
                    if ($next_run <= $next_24h) {
                        $analysis['next_24h_events']++;
                    }
                    
                    // Identify high-frequency events (run more than once per hour)
                    if ($interval > 0 && $interval < 3600) {
                        $analysis['high_frequency_events'][] = $event_data;
                    }
                    
                    // Check for orphaned events (hook has no callbacks)
                    if (!has_action($hook)) {
                        $analysis['orphaned_events'][] = $event_data;
                    }
                }
            }
        }
        
        // Sort events by next run time
        usort($analysis['events'], function($a, $b) {
            return $a['next_run'] - $b['next_run'];
        });
        
        return $analysis;
    }
    
    /**
     * Check if Action Scheduler is active
     *
     * @return bool True if Action Scheduler is active
     */
    private function is_action_scheduler_active() {
        // Check if Action Scheduler tables exist
        $table_name = $this->wpdb->prefix . 'actionscheduler_actions';
        $table_exists = $this->wpdb->get_var("SHOW TABLES LIKE '{$table_name}'") === $table_name;
        
        return $table_exists && class_exists('ActionScheduler');
    }
    
    /**
     * Analyze Action Scheduler
     *
     * @return array Action Scheduler analysis
     */
    private function analyze_action_scheduler() {
        $analysis = [
            'enabled' => true,
            'total_actions' => 0,
            'by_status' => [],
            'by_group' => [],
            'by_hook' => [],
            'failed_actions' => [],
            'pending_actions' => 0,
            'table_sizes' => [],
        ];
        
        $actions_table = $this->wpdb->prefix . 'actionscheduler_actions';
        
        // Get status counts
        $status_counts = $this->wpdb->get_results("
            SELECT status, COUNT(*) as count
            FROM {$actions_table}
            GROUP BY status
        ");
        
        if ($status_counts) {
            foreach ($status_counts as $row) {
                $analysis['by_status'][$row->status] = (int)$row->count;
                $analysis['total_actions'] += (int)$row->count;
                
                if ($row->status === 'pending') {
                    $analysis['pending_actions'] = (int)$row->count;
                }
            }
        }
        
        // Get group counts
        $group_counts = $this->wpdb->get_results("
            SELECT g.slug as group_name, COUNT(*) as count
            FROM {$actions_table} a
            LEFT JOIN {$this->wpdb->prefix}actionscheduler_groups g ON a.group_id = g.group_id
            WHERE a.status IN ('pending', 'in-progress')
            GROUP BY g.slug
            ORDER BY count DESC
            LIMIT 20
        ");
        
        if ($group_counts) {
            foreach ($group_counts as $row) {
                $analysis['by_group'][$row->group_name] = (int)$row->count;
            }
        }
        
        // Get hook counts for pending/in-progress actions
        $hook_counts = $this->wpdb->get_results("
            SELECT hook, COUNT(*) as count
            FROM {$actions_table}
            WHERE status IN ('pending', 'in-progress')
            GROUP BY hook
            ORDER BY count DESC
            LIMIT 20
        ");
        
        if ($hook_counts) {
            foreach ($hook_counts as $row) {
                $analysis['by_hook'][$row->hook] = (int)$row->count;
            }
        }
        
        // Get failed actions
        $failed_actions = $this->wpdb->get_results("
            SELECT hook, COUNT(*) as count, MAX(scheduled_date_gmt) as last_failure
            FROM {$actions_table}
            WHERE status = 'failed'
            GROUP BY hook
            ORDER BY count DESC
            LIMIT 10
        ");
        
        if ($failed_actions) {
            foreach ($failed_actions as $row) {
                $analysis['failed_actions'][] = [
                    'hook' => $row->hook,
                    'count' => (int)$row->count,
                    'last_failure' => $row->last_failure,
                ];
            }
        }
        
        // Get table sizes
        $analysis['table_sizes'] = $this->get_action_scheduler_table_sizes();
        
        return $analysis;
    }
    
    /**
     * Get Action Scheduler table sizes
     *
     * @return array Table sizes
     */
    private function get_action_scheduler_table_sizes() {
        $tables = [
            'actions' => $this->wpdb->prefix . 'actionscheduler_actions',
            'claims' => $this->wpdb->prefix . 'actionscheduler_claims',
            'groups' => $this->wpdb->prefix . 'actionscheduler_groups',
            'logs' => $this->wpdb->prefix . 'actionscheduler_logs',
        ];
        
        $sizes = [];
        
        foreach ($tables as $key => $table) {
            $size_query = $this->wpdb->get_row($this->wpdb->prepare("
                SELECT 
                    ROUND((data_length + index_length) / 1024 / 1024, 2) AS size_mb,
                    table_rows as row_count
                FROM information_schema.TABLES
                WHERE table_schema = %s
                AND table_name = %s
            ", DB_NAME, $table));
            
            if ($size_query) {
                $sizes[$key] = [
                    'size_mb' => (float)$size_query->size_mb,
                    'row_count' => (int)$size_query->row_count,
                ];
            }
        }
        
        return $sizes;
    }
    
    /**
     * Identify the source of a cron hook
     *
     * @param string $hook Hook name
     * @return array Source information
     */
    private function identify_cron_source($hook) {
        $source = [
            'name' => 'unknown',
            'type' => 'unknown',
        ];
        
        // Core WordPress cron hooks
        $core_hooks = [
            'wp_version_check',
            'wp_update_plugins',
            'wp_update_themes',
            'wp_scheduled_delete',
            'wp_scheduled_auto_draft_delete',
            'wp_site_health_scheduled_check',
            'recovery_mode_clean_expired_keys',
            'delete_expired_transients',
            'wp_privacy_delete_old_export_files',
            'wp_update_user_counts',
        ];
        
        if (in_array($hook, $core_hooks)) {
            $source['name'] = 'WordPress Core';
            $source['type'] = 'core';
            return $source;
        }
        
        // Try to identify from hook name patterns
        // Common plugin prefixes
        $plugin_patterns = [
            'woocommerce_' => 'WooCommerce',
            'wc_' => 'WooCommerce',
            'jetpack_' => 'Jetpack',
            'wordfence_' => 'Wordfence',
            'updraft_' => 'UpdraftPlus',
            'itsec_' => 'iThemes Security',
            'mailchimp_' => 'Mailchimp',
            'wpforms_' => 'WPForms',
            'litespeed_' => 'LiteSpeed Cache',
        ];
        
        foreach ($plugin_patterns as $pattern => $plugin_name) {
            if (strpos($hook, $pattern) === 0) {
                $source['name'] = $plugin_name;
                $source['type'] = 'plugin';
                return $source;
            }
        }
        
        // Try to get callbacks to determine source
        global $wp_filter;
        if (isset($wp_filter[$hook])) {
            $callbacks = $wp_filter[$hook]->callbacks ?? [];
            
            foreach ($callbacks as $priority => $callback_group) {
                foreach ($callback_group as $callback_data) {
                    $function = $callback_data['function'] ?? null;
                    
                    if ($function) {
                        $file = null;
                        
                        try {
                            if (is_string($function) && function_exists($function)) {
                                $reflection = new ReflectionFunction($function);
                                $file = $reflection->getFileName();
                            } elseif (is_array($function)) {
                                $reflection = new ReflectionMethod($function[0], $function[1]);
                                $file = $reflection->getFileName();
                            }
                        } catch (ReflectionException $e) {
                            // Unable to reflect
                        }
                        
                        if ($file) {
                            // Check for plugin
                            if (preg_match('#/wp-content/plugins/([^/]+)#', $file, $matches)) {
                                $source['name'] = $matches[1];
                                $source['type'] = 'plugin';
                                return $source;
                            }
                            
                            // Check for theme
                            if (preg_match('#/wp-content/themes/([^/]+)#', $file, $matches)) {
                                $source['name'] = $matches[1];
                                $source['type'] = 'theme';
                                return $source;
                            }
                        }
                    }
                }
            }
        }
        
        // Default to plugin (most custom crons are from plugins)
        $source['type'] = 'plugin';
        return $source;
    }
    
    /**
     * Format interval in human-readable form
     *
     * @param int $seconds Interval in seconds
     * @return string Formatted interval
     */
    private function format_interval($seconds) {
        if ($seconds == 0) {
            return 'Once';
        }
        
        if ($seconds < 60) {
            return $seconds . ' seconds';
        }
        
        if ($seconds < 3600) {
            return round($seconds / 60) . ' minutes';
        }
        
        if ($seconds < 86400) {
            return round($seconds / 3600, 1) . ' hours';
        }
        
        return round($seconds / 86400, 1) . ' days';
    }
    
    /**
     * Format next run time in human-readable form
     *
     * @param int $timestamp Unix timestamp
     * @return string Formatted time
     */
    private function format_next_run($timestamp) {
        $now = time();
        $diff = $timestamp - $now;
        
        if ($diff < 0) {
            return 'Overdue by ' . human_time_diff($timestamp, $now);
        }
        
        return 'In ' . human_time_diff($now, $timestamp);
    }
    
    /**
     * Calculate statistics
     *
     * @param array $results Analysis results
     * @return array Statistics
     */
    private function calculate_statistics($results) {
        $wp_cron = $results['wp_cron'];
        $action_scheduler = $results['action_scheduler'];
        
        $stats = [
            'wp_cron' => [
                'total_events' => $wp_cron['total_events'] ?? 0,
                'unique_hooks' => count($wp_cron['unique_hooks'] ?? []),
                'orphaned_events' => count($wp_cron['orphaned_events'] ?? []),
                'high_frequency_events' => count($wp_cron['high_frequency_events'] ?? []),
                'next_24h_events' => $wp_cron['next_24h_events'] ?? 0,
            ],
        ];
        
        if (!empty($action_scheduler['enabled'])) {
            $stats['action_scheduler'] = [
                'enabled' => true,
                'total_actions' => $action_scheduler['total_actions'] ?? 0,
                'pending_actions' => $action_scheduler['pending_actions'] ?? 0,
                'failed_actions_count' => count($action_scheduler['failed_actions'] ?? []),
                'total_size_mb' => array_sum(array_column($action_scheduler['table_sizes'] ?? [], 'size_mb')),
            ];
        } else {
            $stats['action_scheduler'] = [
                'enabled' => false,
            ];
        }
        
        return $stats;
    }
    
    /**
     * Identify issues
     *
     * @param array $results Analysis results
     * @return array Issues found
     */
    private function identify_issues($results) {
        $issues = [];
        $wp_cron = $results['wp_cron'];
        $action_scheduler = $results['action_scheduler'];
        
        // Orphaned cron events
        if (!empty($wp_cron['orphaned_events'])) {
            $issues[] = [
                'severity' => 'medium',
                'category' => 'Orphaned Cron Events',
                'description' => count($wp_cron['orphaned_events']) . ' cron events have no callbacks',
                'affected' => array_column($wp_cron['orphaned_events'], 'hook'),
            ];
        }
        
        // High-frequency events
        if (count($wp_cron['high_frequency_events'] ?? []) > 5) {
            $issues[] = [
                'severity' => 'medium',
                'category' => 'High-Frequency Cron',
                'description' => count($wp_cron['high_frequency_events']) . ' events run more than once per hour',
                'affected' => array_unique(array_column($wp_cron['high_frequency_events'], 'hook')),
            ];
        }
        
        // Too many scheduled events
        if (($wp_cron['total_events'] ?? 0) > 100) {
            $issues[] = [
                'severity' => 'low',
                'category' => 'Excessive Cron Events',
                'description' => $wp_cron['total_events'] . ' total cron events scheduled',
                'note' => 'Consider reviewing and consolidating cron jobs',
            ];
        }
        
        // Action Scheduler issues
        if (!empty($action_scheduler['enabled'])) {
            // Many failed actions
            if (count($action_scheduler['failed_actions'] ?? []) > 10) {
                $issues[] = [
                    'severity' => 'high',
                    'category' => 'Action Scheduler Failures',
                    'description' => count($action_scheduler['failed_actions']) . ' hooks have failed actions',
                    'affected' => array_column($action_scheduler['failed_actions'], 'hook'),
                ];
            }
            
            // Many pending actions
            if (($action_scheduler['pending_actions'] ?? 0) > 1000) {
                $issues[] = [
                    'severity' => 'medium',
                    'category' => 'Action Scheduler Backlog',
                    'description' => $action_scheduler['pending_actions'] . ' pending actions in queue',
                    'note' => 'May indicate processing bottleneck',
                ];
            }
            
            // Large log table
            $log_size = $action_scheduler['table_sizes']['logs']['size_mb'] ?? 0;
            if ($log_size > 100) {
                $issues[] = [
                    'severity' => 'medium',
                    'category' => 'Action Scheduler Bloat',
                    'description' => "Action Scheduler logs table is {$log_size} MB",
                    'note' => 'Consider cleaning old logs',
                ];
            }
        }
        
        return $issues;
    }
    
    /**
     * Generate recommendations
     *
     * @param array $results Analysis results
     * @return array Recommendations
     */
    private function generate_recommendations($results) {
        $recommendations = [];
        $wp_cron = $results['wp_cron'];
        $action_scheduler = $results['action_scheduler'];
        
        // Orphaned events
        if (!empty($wp_cron['orphaned_events'])) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'Cron Cleanup',
                'issue' => count($wp_cron['orphaned_events']) . ' orphaned cron events',
                'action' => 'Remove cron events from deactivated/removed plugins',
                'impact' => 'Reduced cron execution overhead',
            ];
        }
        
        // High-frequency events
        if (count($wp_cron['high_frequency_events'] ?? []) > 3) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'Cron Optimization',
                'issue' => count($wp_cron['high_frequency_events']) . ' high-frequency cron jobs',
                'action' => 'Review necessity of sub-hourly cron jobs',
                'impact' => 'Lower server resource usage',
            ];
        }
        
        // System cron recommendation
        if (($wp_cron['total_events'] ?? 0) > 50) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'Cron System',
                'issue' => 'Many scheduled events rely on WP-Cron',
                'action' => 'Consider using system cron instead of WP-Cron',
                'impact' => 'More reliable cron execution',
            ];
        }
        
        // Action Scheduler recommendations
        if (!empty($action_scheduler['enabled'])) {
            // Failed actions
            if (!empty($action_scheduler['failed_actions'])) {
                $top_failed = $action_scheduler['failed_actions'][0];
                $recommendations[] = [
                    'priority' => 'high',
                    'category' => 'Action Scheduler Failures',
                    'issue' => "Hook '{$top_failed['hook']}' has {$top_failed['count']} failures",
                    'action' => 'Investigate and fix failing scheduled actions',
                    'impact' => 'Restored background processing functionality',
                ];
            }
            
            // Log cleanup
            $log_size = $action_scheduler['table_sizes']['logs']['size_mb'] ?? 0;
            if ($log_size > 50) {
                $recommendations[] = [
                    'priority' => 'medium',
                    'category' => 'Action Scheduler Maintenance',
                    'issue' => "Logs table is {$log_size} MB",
                    'action' => 'Clean old Action Scheduler logs (older than 30 days)',
                    'impact' => 'Reduced database size',
                ];
            }
        }
        
        return $recommendations;
    }
}
