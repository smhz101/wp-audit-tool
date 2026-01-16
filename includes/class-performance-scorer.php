<?php
/**
 * Performance Scorer Class
 *
 * Calculates overall performance risk score from all audit data
 *
 * @package Ultimate_WP_Audit_Tool
 * @since 2.0.0
 */

class UWPAT_Performance_Scorer {
    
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
     * Calculate performance score from all audit data
     *
     * @param array $audit_results Complete audit results
     * @return array Performance score and analysis
     */
    public function calculate_score($audit_results) {
        $results = [
            'overall_score' => 0,
            'risk_level' => 'unknown',
            'factor_scores' => [],
            'critical_issues' => [],
            'performance_bottlenecks' => [],
            'quick_wins' => [],
            'recommendations' => [],
        ];
        
        // Calculate scores for each factor
        $results['factor_scores'] = [
            'database' => $this->score_database($audit_results),
            'plugins' => $this->score_plugins($audit_results),
            'logs' => $this->score_logs($audit_results),
            'hooks' => $this->score_hooks($audit_results),
            'cron' => $this->score_cron($audit_results),
            'filesystem' => $this->score_filesystem($audit_results),
            'security' => $this->score_security($audit_results),
            'caching' => $this->score_caching($audit_results),
        ];
        
        // Calculate overall score (weighted average)
        $results['overall_score'] = $this->calculate_weighted_score($results['factor_scores']);
        
        // Determine risk level
        $results['risk_level'] = $this->determine_risk_level($results['overall_score']);
        
        // Identify critical issues
        $results['critical_issues'] = $this->identify_critical_issues($audit_results, $results['factor_scores']);
        
        // Identify performance bottlenecks
        $results['performance_bottlenecks'] = $this->identify_bottlenecks($audit_results, $results['factor_scores']);
        
        // Identify quick wins
        $results['quick_wins'] = $this->identify_quick_wins($audit_results, $results['factor_scores']);
        
        // Generate prioritized recommendations
        $results['recommendations'] = $this->generate_prioritized_recommendations($results);
        
        return $results;
    }
    
    /**
     * Score database performance
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_database($audit_results) {
        $db = $audit_results['database'] ?? [];
        $score = 100;
        $issues = [];
        
        // Check autoload size
        $autoload_kb = $db['autoload']['total_size_kb'] ?? 0;
        if ($autoload_kb > 1000) {
            $score -= 20;
            $issues[] = "Large autoload: {$autoload_kb} KB";
        } elseif ($autoload_kb > 500) {
            $score -= 10;
            $issues[] = "Moderate autoload: {$autoload_kb} KB";
        }
        
        // Check revisions
        $revisions = $db['revisions']['total_revisions'] ?? 0;
        if ($revisions > 10000) {
            $score -= 15;
            $issues[] = "Excessive revisions: {$revisions}";
        } elseif ($revisions > 5000) {
            $score -= 8;
            $issues[] = "High revisions: {$revisions}";
        }
        
        // Check orphaned data
        $orphaned = $db['orphaned_data'] ?? [];
        $total_orphaned = array_sum(array_filter($orphaned, 'is_numeric'));
        if ($total_orphaned > 10000) {
            $score -= 15;
            $issues[] = "Large orphaned data: {$total_orphaned} rows";
        } elseif ($total_orphaned > 1000) {
            $score -= 8;
            $issues[] = "Orphaned data: {$total_orphaned} rows";
        }
        
        // Check expired transients
        $expired = $db['transients']['expired_transients'] ?? 0;
        if ($expired > 1000) {
            $score -= 10;
            $issues[] = "Many expired transients: {$expired}";
        }
        
        // Check table sizes
        $total_size_gb = $db['overview']['total_size_gb'] ?? 0;
        if ($total_size_gb > 10) {
            $score -= 10;
            $issues[] = "Large database: {$total_size_gb} GB";
        }
        
        return [
            'score' => max(0, $score),
            'weight' => 25,
            'issues' => $issues,
        ];
    }
    
    /**
     * Score plugin performance impact
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_plugins($audit_results) {
        $plugins = $audit_results['plugins'] ?? [];
        $score = 100;
        $issues = [];
        
        // Count active plugins
        $active_plugins = count(get_option('active_plugins', []));
        if ($active_plugins > 50) {
            $score -= 25;
            $issues[] = "Too many plugins: {$active_plugins}";
        } elseif ($active_plugins > 30) {
            $score -= 15;
            $issues[] = "High plugin count: {$active_plugins}";
        } elseif ($active_plugins > 20) {
            $score -= 8;
            $issues[] = "Moderate plugin count: {$active_plugins}";
        }
        
        // Check plugin database footprint
        $plugin_footprints = $plugins['by_plugin'] ?? [];
        foreach ($plugin_footprints as $plugin) {
            if (($plugin['total_size_mb'] ?? 0) > 500) {
                $score -= 10;
                $issues[] = "Large plugin DB: {$plugin['plugin']}";
                break;
            }
        }
        
        return [
            'score' => max(0, $score),
            'weight' => 15,
            'issues' => $issues,
        ];
    }
    
    /**
     * Score log health
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_logs($audit_results) {
        $logs = $audit_results['logs'] ?? [];
        $score = 100;
        $issues = [];
        
        // Check error count
        $errors = $logs['total_errors'] ?? 0;
        if ($errors > 1000) {
            $score -= 30;
            $issues[] = "Critical error count: {$errors}";
        } elseif ($errors > 100) {
            $score -= 15;
            $issues[] = "High error count: {$errors}";
        } elseif ($errors > 20) {
            $score -= 5;
            $issues[] = "Errors detected: {$errors}";
        }
        
        // Check operational risk
        $risk = $logs['operational_risk'] ?? 'low';
        if ($risk === 'critical') {
            $score -= 25;
            $issues[] = "Critical operational risk";
        } elseif ($risk === 'high') {
            $score -= 15;
            $issues[] = "High operational risk";
        }
        
        // Check log file sizes
        $log_size = $logs['log_summary']['total_log_size_mb'] ?? 0;
        if ($log_size > 100) {
            $score -= 10;
            $issues[] = "Large log files: {$log_size} MB";
        }
        
        return [
            'score' => max(0, $score),
            'weight' => 15,
            'issues' => $issues,
        ];
    }
    
    /**
     * Score hook density
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_hooks($audit_results) {
        $hooks = $audit_results['hooks'] ?? [];
        $score = 100;
        $issues = [];
        
        // Check total callbacks
        $callbacks = $hooks['statistics']['total_callbacks'] ?? 0;
        if ($callbacks > 5000) {
            $score -= 20;
            $issues[] = "Excessive callbacks: {$callbacks}";
        } elseif ($callbacks > 2000) {
            $score -= 10;
            $issues[] = "High callbacks: {$callbacks}";
        }
        
        // Check heavy hooks
        $heavy = $hooks['statistics']['hooks_with_10plus_callbacks'] ?? 0;
        if ($heavy > 20) {
            $score -= 15;
            $issues[] = "Many heavy hooks: {$heavy}";
        } elseif ($heavy > 10) {
            $score -= 8;
            $issues[] = "Heavy hooks detected: {$heavy}";
        }
        
        return [
            'score' => max(0, $score),
            'weight' => 10,
            'issues' => $issues,
        ];
    }
    
    /**
     * Score cron health
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_cron($audit_results) {
        $cron = $audit_results['cron'] ?? [];
        $score = 100;
        $issues = [];
        
        // Check orphaned events
        $orphaned = $cron['statistics']['wp_cron']['orphaned_events'] ?? 0;
        if ($orphaned > 10) {
            $score -= 15;
            $issues[] = "Orphaned cron events: {$orphaned}";
        } elseif ($orphaned > 5) {
            $score -= 8;
            $issues[] = "Some orphaned events: {$orphaned}";
        }
        
        // Check high frequency events
        $high_freq = $cron['statistics']['wp_cron']['high_frequency_events'] ?? 0;
        if ($high_freq > 10) {
            $score -= 15;
            $issues[] = "High-frequency cron: {$high_freq}";
        }
        
        // Check Action Scheduler if present
        if (isset($cron['statistics']['action_scheduler']['enabled'])) {
            $pending = $cron['statistics']['action_scheduler']['pending_actions'] ?? 0;
            if ($pending > 5000) {
                $score -= 20;
                $issues[] = "Large Action Scheduler backlog: {$pending}";
            } elseif ($pending > 1000) {
                $score -= 10;
                $issues[] = "Action Scheduler backlog: {$pending}";
            }
        }
        
        return [
            'score' => max(0, $score),
            'weight' => 10,
            'issues' => $issues,
        ];
    }
    
    /**
     * Score filesystem health
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_filesystem($audit_results) {
        $fs = $audit_results['filesystem'] ?? [];
        $score = 100;
        $issues = [];
        
        // Check cache size
        $cache_size = $fs['statistics']['total_cache_mb'] ?? 0;
        if ($cache_size > 2000) {
            $score -= 15;
            $issues[] = "Large cache: {$cache_size} MB";
        } elseif ($cache_size > 1000) {
            $score -= 8;
            $issues[] = "Moderate cache: {$cache_size} MB";
        }
        
        // Check backup files
        $backups = $fs['statistics']['total_backups'] ?? 0;
        if ($backups > 10) {
            $score -= 10;
            $issues[] = "Many backup files: {$backups}";
        }
        
        // Check log files
        $log_size = $fs['statistics']['total_logs_mb'] ?? 0;
        if ($log_size > 100) {
            $score -= 10;
            $issues[] = "Large log files: {$log_size} MB";
        }
        
        return [
            'score' => max(0, $score),
            'weight' => 10,
            'issues' => $issues,
        ];
    }
    
    /**
     * Score security configuration
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_security($audit_results) {
        $security = $audit_results['security'] ?? [];
        $security_score = $security['security_score'] ?? 100;
        
        return [
            'score' => $security_score,
            'weight' => 5,
            'issues' => array_column($security['vulnerabilities'] ?? [], 'check'),
        ];
    }
    
    /**
     * Score caching setup
     *
     * @param array $audit_results Audit results
     * @return array Score and details
     */
    private function score_caching($audit_results) {
        $health = $audit_results['health'] ?? [];
        $score = 100;
        $issues = [];
        
        // Check object cache
        if (!($health['caching']['object_cache'] ?? false)) {
            $score -= 30;
            $issues[] = "No object cache";
        }
        
        // Check page cache
        if (!($health['caching']['page_cache'] ?? false)) {
            $score -= 20;
            $issues[] = "No page cache";
        }
        
        return [
            'score' => max(0, $score),
            'weight' => 10,
            'issues' => $issues,
        ];
    }
    
    /**
     * Calculate weighted score
     *
     * @param array $factor_scores Factor scores with weights
     * @return int Overall score
     */
    private function calculate_weighted_score($factor_scores) {
        $total = 0;
        $total_weight = 0;
        
        foreach ($factor_scores as $factor) {
            $total += $factor['score'] * $factor['weight'];
            $total_weight += $factor['weight'];
        }
        
        return $total_weight > 0 ? round($total / $total_weight) : 0;
    }
    
    /**
     * Determine risk level from score
     *
     * @param int $score Overall score
     * @return string Risk level
     */
    private function determine_risk_level($score) {
        if ($score >= 80) {
            return 'LOW';
        } elseif ($score >= 60) {
            return 'MEDIUM';
        } elseif ($score >= 40) {
            return 'HIGH';
        } else {
            return 'CRITICAL';
        }
    }
    
    /**
     * Identify critical issues
     *
     * @param array $audit_results Audit results
     * @param array $factor_scores Factor scores
     * @return array Critical issues
     */
    private function identify_critical_issues($audit_results, $factor_scores) {
        $critical = [];
        
        foreach ($factor_scores as $factor_name => $factor) {
            if ($factor['score'] < 50 && !empty($factor['issues'])) {
                $critical[] = [
                    'area' => ucfirst($factor_name),
                    'score' => $factor['score'],
                    'issues' => $factor['issues'],
                ];
            }
        }
        
        return $critical;
    }
    
    /**
     * Identify performance bottlenecks
     *
     * @param array $audit_results Audit results
     * @param array $factor_scores Factor scores
     * @return array Bottlenecks
     */
    private function identify_bottlenecks($audit_results, $factor_scores) {
        $bottlenecks = [];
        
        // Sort factors by score (ascending)
        $sorted = $factor_scores;
        uasort($sorted, function($a, $b) {
            return $a['score'] - $b['score'];
        });
        
        // Take top 3 worst factors
        $count = 0;
        foreach ($sorted as $name => $factor) {
            if ($count >= 3) break;
            if ($factor['score'] < 70) {
                $bottlenecks[] = [
                    'area' => ucfirst($name),
                    'score' => $factor['score'],
                    'impact' => 'High',
                    'issues' => array_slice($factor['issues'], 0, 3),
                ];
                $count++;
            }
        }
        
        return $bottlenecks;
    }
    
    /**
     * Identify quick wins
     *
     * @param array $audit_results Audit results
     * @param array $factor_scores Factor scores
     * @return array Quick wins
     */
    private function identify_quick_wins($audit_results, $factor_scores) {
        $quick_wins = [];
        
        // Check for expired transients
        $expired_transients = $audit_results['database']['transients']['expired_transients'] ?? 0;
        if ($expired_transients > 100) {
            $quick_wins[] = [
                'action' => 'Delete expired transients',
                'effort' => 'Low',
                'impact' => 'Medium',
                'estimated_gain' => 'Reduced database queries',
            ];
        }
        
        // Check for no object cache
        if (!($audit_results['health']['caching']['object_cache'] ?? false)) {
            $quick_wins[] = [
                'action' => 'Enable object caching (Redis/Memcached)',
                'effort' => 'Medium',
                'impact' => 'High',
                'estimated_gain' => '30-50% performance improvement',
            ];
        }
        
        // Check for large autoload
        $autoload_kb = $audit_results['database']['autoload']['total_size_kb'] ?? 0;
        if ($autoload_kb > 800) {
            $quick_wins[] = [
                'action' => 'Optimize autoloaded options',
                'effort' => 'Medium',
                'impact' => 'High',
                'estimated_gain' => 'Faster page loads',
            ];
        }
        
        // Check for orphaned data
        $orphaned = $audit_results['database']['orphaned_data'] ?? [];
        $total_orphaned = array_sum(array_filter($orphaned, 'is_numeric'));
        if ($total_orphaned > 1000) {
            $quick_wins[] = [
                'action' => 'Clean orphaned database rows',
                'effort' => 'Low',
                'impact' => 'Medium',
                'estimated_gain' => 'Reduced database size',
            ];
        }
        
        return array_slice($quick_wins, 0, 5);
    }
    
    /**
     * Generate prioritized recommendations
     *
     * @param array $results Performance results
     * @return array Recommendations
     */
    private function generate_prioritized_recommendations($results) {
        $recommendations = [];
        
        // Add recommendations based on bottlenecks
        foreach ($results['performance_bottlenecks'] as $bottleneck) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'Performance',
                'area' => $bottleneck['area'],
                'action' => "Address {$bottleneck['area']} performance issues",
                'current_score' => $bottleneck['score'],
                'issues' => $bottleneck['issues'],
            ];
        }
        
        // Add quick win recommendations
        foreach ($results['quick_wins'] as $win) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'Quick Win',
                'action' => $win['action'],
                'effort' => $win['effort'],
                'impact' => $win['impact'],
                'estimated_gain' => $win['estimated_gain'],
            ];
        }
        
        return $recommendations;
    }
}
