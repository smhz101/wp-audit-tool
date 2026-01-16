<?php
/**
 * Audit Orchestrator Class
 *
 * Coordinates all audit modules and compiles comprehensive results
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Orchestrator {
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * Compiled results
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
     * Run all audit modules
     *
     * @return array Complete audit results
     */
    public function run() {
        $start_time = microtime(true);
        
        $this->log_info('Starting comprehensive audit...');
        $this->log_info('');
        
        // Initialize result structure
        $this->results = [
            'executive_summary' => [],
            'database' => [],
            'plugins' => [],
            'health' => [],
            'logs' => [],
            'post_types' => [],
            'hooks' => [],
            'cron' => [],
            'performance_metrics' => [],
            'cleanup_opportunities' => [],
            'recommendations' => [],
            'estimated_savings' => [],
        ];
        
        // Module 1: Database Analysis
        $this->log_section('DATABASE ANALYSIS');
        $db_analyzer = new WP_Audit_Database_Analyzer($this->config);
        $this->results['database'] = $db_analyzer->analyze();
        $this->log_success('Database analysis complete');
        $this->log_info('');
        
        // Module 2: Plugin Impact Analysis
        $this->log_section('PLUGIN IMPACT ANALYSIS');
        $plugin_analyzer = new WP_Audit_Plugin_Impact_Analyzer($this->config);
        $this->results['plugins'] = $plugin_analyzer->analyze($this->results['database']);
        $this->log_success('Plugin analysis complete');
        $this->log_info('');
        
        // Module 3: WordPress Health Check
        $this->log_section('WORDPRESS HEALTH CHECK');
        $health_checker = new WP_Audit_WordPress_Health_Checker($this->config);
        $this->results['health'] = $health_checker->check();
        $this->log_success('Health check complete');
        $this->log_info('');
        
        // Module 4: Log File Analysis
        $this->log_section('LOG FILE ANALYSIS');
        $log_analyzer = new WP_Audit_Log_Analyzer($this->config);
        $this->results['logs'] = $log_analyzer->analyze();
        $this->log_success('Log analysis complete');
        $this->log_info('');
        
        // Module 5: Post Type Analysis
        $this->log_section('POST TYPE ANALYSIS');
        $post_type_analyzer = new WP_Audit_Post_Type_Analyzer($this->config);
        $this->results['post_types'] = $post_type_analyzer->analyze();
        $this->log_success('Post type analysis complete');
        $this->log_info('');
        
        // Module 6: Hooks & Runtime Analysis
        $this->log_section('HOOKS & RUNTIME ANALYSIS');
        $hooks_analyzer = new WP_Audit_Hooks_Analyzer($this->config);
        $this->results['hooks'] = $hooks_analyzer->analyze();
        $this->log_success('Hooks analysis complete');
        $this->log_info('');
        
        // Module 7: Cron & Scheduled Events Analysis
        $this->log_section('CRON & SCHEDULED EVENTS ANALYSIS');
        $cron_analyzer = new WP_Audit_Cron_Analyzer($this->config);
        $this->results['cron'] = $cron_analyzer->analyze();
        $this->log_success('Cron analysis complete');
        $this->log_info('');
        
        // Module 8: Performance Metrics
        $this->log_section('PERFORMANCE METRICS');
        $this->results['performance_metrics'] = $this->calculate_performance_metrics();
        $this->log_success('Performance metrics calculated');
        $this->log_info('');
        
        // Module 9: Cleanup Opportunities
        $this->log_section('CLEANUP OPPORTUNITIES');
        $this->results['cleanup_opportunities'] = $this->identify_cleanup_opportunities();
        $this->log_success('Cleanup opportunities identified');
        $this->log_info('');
        
        // Module 10: Estimated Savings
        $this->results['estimated_savings'] = $this->calculate_estimated_savings();
        
        // Module 11: Executive Summary
        $this->results['executive_summary'] = $this->generate_executive_summary();
        
        // Module 12: Consolidated Recommendations
        $this->results['recommendations'] = $this->consolidate_recommendations();
        
        $execution_time = round(microtime(true) - $start_time, 2);
        $this->log_info('');
        $this->log_success("Audit completed in {$execution_time} seconds");
        
        return $this->results;
    }
    
    /**
     * Calculate performance metrics
     *
     * @return array Performance metrics
     */
    private function calculate_performance_metrics() {
        $metrics = [];
        
        $db = $this->results['database']['overview'];
        
        // Database efficiency metrics
        $metrics['database_efficiency'] = [
            'total_size_gb' => $db['total_size_gb'],
            'posts_count' => $db['post_count'],
            'size_per_post_kb' => $db['post_count'] > 0 ? 
                round(($db['total_size_bytes'] / $db['post_count']) / 1024, 2) : 0,
            'postmeta_ratio' => $db['postmeta_to_post_ratio'],
            'index_efficiency' => round(($db['index_size_mb'] / $db['total_size_mb']) * 100, 1),
        ];
        
        // Assess efficiency
        $size_per_post = $metrics['database_efficiency']['size_per_post_kb'];
        if ($size_per_post > 500) {
            $metrics['database_efficiency']['assessment'] = 'POOR - Very high size per post';
        } elseif ($size_per_post > 200) {
            $metrics['database_efficiency']['assessment'] = 'FAIR - High size per post';
        } elseif ($size_per_post > 100) {
            $metrics['database_efficiency']['assessment'] = 'GOOD - Moderate size per post';
        } else {
            $metrics['database_efficiency']['assessment'] = 'EXCELLENT - Efficient database';
        }
        
        // Bloat indicators
        $metrics['bloat_indicators'] = [
            'orphaned_rows' => array_sum(array_filter($this->results['database']['orphaned_data'], 'is_numeric')),
            'revisions' => $this->results['database']['revisions']['total_revisions'],
            'expired_transients' => $this->results['database']['transients']['expired_transients'],
            'autoload_size_kb' => $this->results['database']['autoload']['total_size_kb'],
        ];
        
        // Calculate bloat score (0-100)
        $bloat_score = 0;
        
        if ($metrics['bloat_indicators']['orphaned_rows'] > 1000) $bloat_score += 15;
        if ($metrics['bloat_indicators']['revisions'] > 5000) $bloat_score += 20;
        if ($metrics['bloat_indicators']['expired_transients'] > 500) $bloat_score += 15;
        if ($metrics['bloat_indicators']['autoload_size_kb'] > 800) $bloat_score += 25;
        if ($db['postmeta_to_post_ratio'] > 10) $bloat_score += 25;
        
        $metrics['bloat_score'] = min($bloat_score, 100);
        $metrics['health_score'] = 100 - $metrics['bloat_score'];
        
        // Performance risk level
        if ($metrics['bloat_score'] >= 70) {
            $metrics['overall_risk'] = 'CRITICAL';
        } elseif ($metrics['bloat_score'] >= 50) {
            $metrics['overall_risk'] = 'HIGH';
        } elseif ($metrics['bloat_score'] >= 30) {
            $metrics['overall_risk'] = 'MEDIUM';
        } else {
            $metrics['overall_risk'] = 'LOW';
        }
        
        return $metrics;
    }
    
    /**
     * Identify all cleanup opportunities
     *
     * @return array Cleanup opportunities
     */
    private function identify_cleanup_opportunities() {
        $opportunities = [];
        
        // Orphaned data
        $orphaned = $this->results['database']['orphaned_data'];
        if ($orphaned['postmeta'] > 0) {
            $opportunities[] = [
                'priority' => 'HIGH',
                'category' => 'Orphaned Data',
                'issue' => "{$orphaned['postmeta']} orphaned postmeta rows",
                'action' => 'Clean orphaned postmeta entries',
                'estimated_savings_mb' => round($orphaned['postmeta'] / 1024, 2),
                'sql_query' => $this->get_orphaned_postmeta_cleanup_sql(),
            ];
        }
        
        if ($orphaned['commentmeta'] > 0) {
            $opportunities[] = [
                'priority' => 'MEDIUM',
                'category' => 'Orphaned Data',
                'issue' => "{$orphaned['commentmeta']} orphaned commentmeta rows",
                'action' => 'Clean orphaned commentmeta entries',
                'estimated_savings_mb' => round($orphaned['commentmeta'] / 1024, 2),
                'sql_query' => $this->get_orphaned_commentmeta_cleanup_sql(),
            ];
        }
        
        if ($orphaned['usermeta'] > 0) {
            $opportunities[] = [
                'priority' => 'MEDIUM',
                'category' => 'Orphaned Data',
                'issue' => "{$orphaned['usermeta']} orphaned usermeta rows",
                'action' => 'Clean orphaned usermeta entries',
                'estimated_savings_mb' => round($orphaned['usermeta'] / 1024, 2),
                'sql_query' => $this->get_orphaned_usermeta_cleanup_sql(),
            ];
        }
        
        // Revisions
        $revisions = $this->results['database']['revisions'];
        if ($revisions['total_revisions'] > 1000) {
            $opportunities[] = [
                'priority' => 'HIGH',
                'category' => 'Post Revisions',
                'issue' => "{$revisions['total_revisions']} post revisions",
                'action' => 'Remove old/excessive revisions',
                'estimated_savings_mb' => $revisions['estimated_size_mb'],
                'sql_query' => $this->get_revisions_cleanup_sql(),
            ];
        }
        
        // Expired transients
        $transients = $this->results['database']['transients'];
        if ($transients['expired_transients'] > 100) {
            $opportunities[] = [
                'priority' => 'MEDIUM',
                'category' => 'Transients',
                'issue' => "{$transients['expired_transients']} expired transients",
                'action' => 'Delete expired transients',
                'estimated_savings_mb' => round($transients['total_size_mb'] * 0.5, 2),
                'sql_query' => $this->get_transients_cleanup_sql(),
            ];
        }
        
        // Large autoload
        $autoload = $this->results['database']['autoload'];
        if ($autoload['total_size_kb'] > 800) {
            $opportunities[] = [
                'priority' => 'HIGH',
                'category' => 'Autoload Options',
                'issue' => "{$autoload['total_size_kb']} KB of autoloaded options",
                'action' => 'Review and optimize autoloaded options',
                'estimated_savings_mb' => round($autoload['total_size_kb'] * 0.3 / 1024, 2),
                'note' => 'Manual review required - see top offenders in report',
            ];
        }
        
        // Plugin-specific opportunities
        foreach ($this->results['plugins']['cleanup_recommendations'] as $recommendation) {
            $opportunities[] = [
                'priority' => $recommendation['priority'],
                'category' => 'Plugin Data',
                'issue' => $recommendation['issue'],
                'action' => $recommendation['recommendation'],
                'estimated_savings_mb' => $recommendation['estimated_savings_mb'] ?? 0,
                'plugin' => $recommendation['plugin'],
                'sql_query' => $recommendation['sql_cleanup'] ?? null,
            ];
        }
        
        // Sort by priority and savings
        usort($opportunities, function($a, $b) {
            $priority_order = ['CRITICAL' => 0, 'HIGH' => 1, 'MEDIUM' => 2, 'LOW' => 3];
            $a_priority = $priority_order[$a['priority']] ?? 99;
            $b_priority = $priority_order[$b['priority']] ?? 99;
            
            if ($a_priority !== $b_priority) {
                return $a_priority <=> $b_priority;
            }
            
            return ($b['estimated_savings_mb'] ?? 0) <=> ($a['estimated_savings_mb'] ?? 0);
        });
        
        return $opportunities;
    }
    
    /**
     * Calculate total estimated savings
     *
     * @return array Savings estimates
     */
    private function calculate_estimated_savings() {
        $total_savings_mb = 0;
        $breakdown = [];
        
        // Safety check for cleanup_opportunities
        if (!isset($this->results['cleanup_opportunities']) || !is_array($this->results['cleanup_opportunities'])) {
            return [
                'total_mb' => 0,
                'total_gb' => 0,
                'percentage_of_total' => 0,
                'breakdown' => [],
            ];
        }
        
        foreach ($this->results['cleanup_opportunities'] as $opportunity) {
            $savings = $opportunity['estimated_savings_mb'] ?? 0;
            $total_savings_mb += $savings;
            
            $category = $opportunity['category'] ?? 'unknown';
            if (!isset($breakdown[$category])) {
                $breakdown[$category] = 0;
            }
            $breakdown[$category] += $savings;
        }
        
        arsort($breakdown);
        
        // Get total database size safely
        $total_db_size = $this->results['database']['overview']['total_size_mb'] ?? 1;
        
        return [
            'total_mb' => round($total_savings_mb, 2),
            'total_gb' => round($total_savings_mb / 1024, 3),
            'percentage_of_total' => $total_db_size > 0 ? round(($total_savings_mb / $total_db_size) * 100, 1) : 0,
            'breakdown' => $breakdown,
        ];
    }
    
    /**
     * Generate executive summary
     *
     * @return array Executive summary
     */
    private function generate_executive_summary() {
        // Safety checks for required data
        $db = $this->results['database']['overview'] ?? [];
        $metrics = $this->results['performance_metrics'] ?? [];
        $savings = $this->results['estimated_savings'] ?? [];
        $security = $this->results['security'] ?? [];
        $filesystem = $this->results['filesystem'] ?? [];
        
        // Calculate health score from new performance metrics or fallback to old method
        $health_score = isset($metrics['overall_score']) ? $metrics['overall_score'] : ($metrics['health_score'] ?? 50);
        $risk_level = isset($metrics['risk_level']) ? $metrics['risk_level'] : ($metrics['overall_risk'] ?? 'UNKNOWN');
        
        $summary = [
            'site_name' => get_bloginfo('name'),
            'audit_date' => current_time('Y-m-d H:i:s'),
            'database_size' => [
                'total_gb' => $db['total_size_gb'] ?? 0,
                'total_mb' => $db['total_size_mb'] ?? 0,
                'table_count' => $db['table_count'] ?? 0,
            ],
            'filesystem_size' => [
                'total_gb' => ($filesystem['statistics']['total_size_gb'] ?? 0),
                'total_mb' => ($filesystem['statistics']['total_size_mb'] ?? 0),
                'cache_mb' => ($filesystem['statistics']['total_cache_mb'] ?? 0),
                'logs_mb' => ($filesystem['statistics']['total_logs_mb'] ?? 0),
            ],
            'content_overview' => [
                'posts' => $db['post_count'] ?? 0,
                'postmeta' => $db['postmeta_count'] ?? 0,
                'users' => $db['user_count'] ?? 0,
                'comments' => $db['comment_count'] ?? 0,
            ],
            'health_score' => $health_score,
            'risk_level' => $risk_level,
            'security_score' => $security['security_score'] ?? null,
            'potential_savings' => [
                'mb' => $savings['total_mb'] ?? 0,
                'gb' => $savings['total_gb'] ?? 0,
                'percentage' => $savings['percentage_of_total'] ?? 0,
            ],
            'top_issues' => $this->get_top_issues(),
            'quick_wins' => $this->get_quick_wins(),
        ];
        
        return $summary;
    }
    
    /**
     * Get top issues
     *
     * @return array Top issues
     */
    private function get_top_issues() {
        $issues = [];
        
        // Safety checks for data existence
        $growth_patterns = $this->results['database']['growth_patterns'] ?? [];
        $health_issues = $this->results['health']['issues'] ?? [];
        $security_vulnerabilities = $this->results['security']['vulnerabilities'] ?? [];
        $filesystem_risks = $this->results['filesystem']['growth_risks'] ?? [];
        $performance_critical = $this->results['performance_metrics']['critical_issues'] ?? [];
        
        // Ensure all are arrays
        if (!is_array($growth_patterns)) $growth_patterns = [];
        if (!is_array($health_issues)) $health_issues = [];
        if (!is_array($security_vulnerabilities)) $security_vulnerabilities = [];
        if (!is_array($filesystem_risks)) $filesystem_risks = [];
        if (!is_array($performance_critical)) $performance_critical = [];
        
        // Add security vulnerabilities (highest priority critical/high severity)
        foreach ($security_vulnerabilities as $vuln) {
            if (in_array($vuln['severity'] ?? '', ['critical', 'high'])) {
                $issues[] = [
                    'type' => strtoupper($vuln['severity']),
                    'severity' => strtoupper($vuln['severity']),
                    'issue' => $vuln['check'] ?? 'Security issue detected',
                    'details' => $vuln['details'] ?? '',
                ];
            }
        }
        
        // Add filesystem growth risks
        foreach ($filesystem_risks as $risk) {
            if (in_array(strtolower($risk['risk_level'] ?? ''), ['critical', 'high'])) {
                $issues[] = [
                    'type' => strtoupper($risk['risk_level']),
                    'severity' => strtoupper($risk['risk_level']),
                    'issue' => $risk['issue'] ?? 'Filesystem issue',
                    'details' => $risk['reclaim_potential'] ?? '',
                ];
            }
        }
        
        // Add performance critical issues
        foreach ($performance_critical as $critical) {
            $issues[] = [
                'type' => 'CRITICAL',
                'severity' => 'CRITICAL',
                'issue' => "Performance: {$critical['area']} (Score: {$critical['score']})",
                'details' => implode(', ', array_slice($critical['issues'] ?? [], 0, 2)),
            ];
        }
        
        // Combine with existing issues
        $all_issues = array_merge($issues, $growth_patterns, $health_issues);
        
        // Return empty if no issues
        if (empty($all_issues)) {
            return [];
        }
        
        // Sort by severity
        usort($all_issues, function($a, $b) {
            $severity_order = ['CRITICAL' => 0, 'HIGH' => 1, 'WARNING' => 2, 'MEDIUM' => 3, 'LOW' => 4];
            $a_sev = $severity_order[$a['type'] ?? $a['severity'] ?? 'LOW'] ?? 99;
            $b_sev = $severity_order[$b['type'] ?? $b['severity'] ?? 'LOW'] ?? 99;
            return $a_sev <=> $b_sev;
        });
        
        return array_slice($all_issues, 0, 10);
    }
    
    /**
     * Get quick wins
     *
     * @return array Quick win opportunities
     */
    private function get_quick_wins() {
        $quick_wins = [];
        
        // Add performance quick wins from new performance scorer
        if (isset($this->results['performance_metrics']['quick_wins']) 
            && is_array($this->results['performance_metrics']['quick_wins'])) {
            foreach ($this->results['performance_metrics']['quick_wins'] as $win) {
                $quick_wins[] = [
                    'action' => $win['action'] ?? 'Unknown action',
                    'effort' => $win['effort'] ?? 'Unknown',
                    'impact' => $win['impact'] ?? 'Unknown',
                    'savings' => $win['estimated_gain'] ?? 'N/A',
                ];
                if (count($quick_wins) >= 5) break;
            }
        }
        
        // Fallback to cleanup opportunities if no performance quick wins
        if (empty($quick_wins) && isset($this->results['cleanup_opportunities']) 
            && is_array($this->results['cleanup_opportunities'])) {
            foreach ($this->results['cleanup_opportunities'] as $opportunity) {
                if (($opportunity['estimated_savings_mb'] ?? 0) > 10 && !isset($opportunity['note'])) {
                    $quick_wins[] = [
                        'action' => $opportunity['action'] ?? 'Unknown action',
                        'savings_mb' => $opportunity['estimated_savings_mb'] ?? 0,
                    ];
                    
                    if (count($quick_wins) >= 3) break;
                }
            }
        }
        
        return $quick_wins;
    }
    
    /**
     * Consolidate all recommendations
     *
     * @return array All recommendations
     */
    private function consolidate_recommendations() {
        $all_recommendations = [];
        
        // Database recommendations
        if (isset($this->results['database']['risk_assessment']['overall_risk']) 
            && $this->results['database']['risk_assessment']['overall_risk'] !== 'LOW') {
            $factors = $this->results['database']['risk_assessment']['factors'] ?? [];
            foreach ($factors as $factor) {
                $all_recommendations[] = [
                    'priority' => 'HIGH',
                    'category' => 'Database',
                    'recommendation' => "Address: {$factor}",
                ];
            }
        }
        
        // Health recommendations
        if (isset($this->results['health']['recommendations']) && is_array($this->results['health']['recommendations'])) {
            foreach ($this->results['health']['recommendations'] as $rec) {
                $all_recommendations[] = $rec;
            }
        }
        
        // Plugin recommendations
        if (isset($this->results['plugins']['cleanup_recommendations']) && is_array($this->results['plugins']['cleanup_recommendations'])) {
            foreach ($this->results['plugins']['cleanup_recommendations'] as $rec) {
                $all_recommendations[] = [
                    'priority' => $rec['priority'] ?? 'MEDIUM',
                    'category' => 'Plugins',
                    'recommendation' => $rec['recommendation'] ?? 'Plugin cleanup recommended',
                ];
            }
        }
        
        // Log file recommendations
        if (isset($this->results['logs']['recommendations']) && is_array($this->results['logs']['recommendations'])) {
            foreach ($this->results['logs']['recommendations'] as $rec) {
                $all_recommendations[] = [
                    'priority' => strtoupper($rec['priority'] ?? 'MEDIUM'),
                    'category' => $rec['category'] ?? 'Logs',
                    'recommendation' => $rec['issue'] . ' - ' . $rec['action'],
                ];
            }
        }
        
        // Post type recommendations
        if (isset($this->results['post_types']['recommendations']) && is_array($this->results['post_types']['recommendations'])) {
            foreach ($this->results['post_types']['recommendations'] as $rec) {
                $all_recommendations[] = [
                    'priority' => strtoupper($rec['priority'] ?? 'MEDIUM'),
                    'category' => $rec['category'] ?? 'Post Types',
                    'recommendation' => $rec['issue'] . ' - ' . $rec['action'],
                ];
            }
        }
        
        // Hooks recommendations
        if (isset($this->results['hooks']['recommendations']) && is_array($this->results['hooks']['recommendations'])) {
            foreach ($this->results['hooks']['recommendations'] as $rec) {
                $all_recommendations[] = [
                    'priority' => strtoupper($rec['priority'] ?? 'MEDIUM'),
                    'category' => $rec['category'] ?? 'Hooks',
                    'recommendation' => $rec['issue'] . ' - ' . $rec['action'],
                ];
            }
        }
        
        // Cron recommendations
        if (isset($this->results['cron']['recommendations']) && is_array($this->results['cron']['recommendations'])) {
            foreach ($this->results['cron']['recommendations'] as $rec) {
                $all_recommendations[] = [
                    'priority' => strtoupper($rec['priority'] ?? 'MEDIUM'),
                    'category' => $rec['category'] ?? 'Cron',
                    'recommendation' => $rec['issue'] . ' - ' . $rec['action'],
                ];
            }
        }
        
        // Preventive recommendations
        $all_recommendations[] = [
            'priority' => 'MEDIUM',
            'category' => 'Prevention',
            'recommendation' => 'Implement regular database maintenance schedule',
        ];
        
        $all_recommendations[] = [
            'priority' => 'MEDIUM',
            'category' => 'Prevention',
            'recommendation' => 'Enable object caching if not already active',
        ];
        
        $all_recommendations[] = [
            'priority' => 'LOW',
            'category' => 'Prevention',
            'recommendation' => 'Review and limit post revisions in wp-config.php',
        ];
        
        return $all_recommendations;
    }
    
    /**
     * SQL cleanup queries (all commented out for safety)
     */
    
    private function get_orphaned_postmeta_cleanup_sql() {
        if (!$this->config['include_sql_queries']) return null;
        
        global $wpdb;
        return "
-- OPTIONAL: Clean orphaned postmeta
-- BACKUP YOUR DATABASE FIRST!
-- Test with SELECT first, then uncomment DELETE

/*
DELETE pm FROM {$wpdb->postmeta} pm
LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID
WHERE p.ID IS NULL
LIMIT 1000;
*/
        ";
    }
    
    private function get_orphaned_commentmeta_cleanup_sql() {
        if (!$this->config['include_sql_queries']) return null;
        
        global $wpdb;
        return "
-- OPTIONAL: Clean orphaned commentmeta
-- BACKUP YOUR DATABASE FIRST!

/*
DELETE cm FROM {$wpdb->commentmeta} cm
LEFT JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
WHERE c.comment_ID IS NULL
LIMIT 1000;
*/
        ";
    }
    
    private function get_orphaned_usermeta_cleanup_sql() {
        if (!$this->config['include_sql_queries']) return null;
        
        global $wpdb;
        return "
-- OPTIONAL: Clean orphaned usermeta
-- BACKUP YOUR DATABASE FIRST!

/*
DELETE um FROM {$wpdb->usermeta} um
LEFT JOIN {$wpdb->users} u ON um.user_id = u.ID
WHERE u.ID IS NULL
LIMIT 1000;
*/
        ";
    }
    
    private function get_revisions_cleanup_sql() {
        if (!$this->config['include_sql_queries']) return null;
        
        global $wpdb;
        return "
-- OPTIONAL: Delete post revisions older than 90 days
-- BACKUP YOUR DATABASE FIRST!

/*
DELETE FROM {$wpdb->posts}
WHERE post_type = 'revision'
AND post_modified < DATE_SUB(NOW(), INTERVAL 90 DAY)
LIMIT 1000;
*/
        ";
    }
    
    private function get_transients_cleanup_sql() {
        if (!$this->config['include_sql_queries']) return null;
        
        global $wpdb;
        return "
-- OPTIONAL: Clean expired transients
-- This is generally safe to run

/*
DELETE FROM {$wpdb->options}
WHERE option_name LIKE '_transient_timeout_%'
AND option_value < UNIX_TIMESTAMP()
LIMIT 1000;

DELETE FROM {$wpdb->options}
WHERE option_name LIKE '_site_transient_timeout_%'
AND option_value < UNIX_TIMESTAMP()
LIMIT 1000;
*/
        ";
    }
    
    /**
     * Logging methods
     */
    
    private function log_section($title) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::line(str_repeat('=', 60));
            WP_CLI::line($title);
            WP_CLI::line(str_repeat('=', 60));
        }
    }
    
    private function log_info($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::line($message);
        }
    }
    
    private function log_success($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::success($message);
        }
    }
    
    /**
     * Helper methods for step-based execution
     */
    
    /**
     * Calculate performance metrics from database data
     *
     * @param array $database Database analysis data
     * @return array Performance metrics
     */
    public function calculate_performance_metrics_from_data($database) {
        $this->results = ['database' => $database];
        return $this->calculate_performance_metrics();
    }
    
    /**
     * Identify cleanup opportunities from data
     *
     * @param array $database Database data
     * @param array $plugins Plugin data
     * @return array Cleanup opportunities
     */
    public function identify_cleanup_opportunities_from_data($database, $plugins) {
        $this->results = [
            'database' => $database,
            'plugins' => $plugins,
        ];
        return $this->identify_cleanup_opportunities();
    }
    
    /**
     * Generate executive summary from compiled data
     *
     * @param array $results All audit results
     * @return array Executive summary
     */
    public function generate_executive_summary_from_data($results) {
        $this->results = $results;
        return $this->generate_executive_summary();
    }
    
    /**
     * Consolidate recommendations from data
     *
     * @param array $results All audit results
     * @return array Recommendations
     */
    public function consolidate_recommendations_from_data($results) {
        $this->results = $results;
        return $this->consolidate_recommendations();
    }
    
    /**
     * Calculate estimated savings from data
     *
     * @param array $results All audit results
     * @return array Estimated savings
     */
    public function calculate_estimated_savings_from_data($results) {
        $this->results = $results;
        return $this->calculate_estimated_savings();
    }
}
