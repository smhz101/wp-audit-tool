<?php
/**
 * Enterprise Report Generator
 *
 * Generates comprehensive, client-ready HTML reports with narrative structure.
 * Produces multiple outputs: report.html, appendix.html, report.json, summary.json
 *
 * @package Ultimate_WP_Audit_Tool
 * @since 2.0.0
 */

class UWPAT_Enterprise_Report_Generator {
    
    private $config;
    private $output_dir;
    private $run_id;
    
    public function __construct($config = [], $run_id = null) {
        $this->config = $config;
        // Use WordPress uploads directory for portability (WP Engine, multisite, custom content dirs).
        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir() : null;
        $default_out = $uploads && !empty($uploads['basedir'])
            ? rtrim($uploads['basedir'], '/\\') . '/wp-audit-reports'
            : (WP_CONTENT_DIR . '/uploads/wp-audit-reports');

        $this->output_dir = $config['output_dir'] ?? $default_out;
        $this->run_id = $run_id ?? date('Y-m-d_H-i-s');
        
        // Create run-specific directory
        $run_dir = $this->output_dir . '/' . $this->run_id;
        if (!file_exists($run_dir)) {
            wp_mkdir_p($run_dir);
        }

        // Best-effort protection to reduce accidental public browsing (hosting dependent).
        $this->write_directory_protection($this->output_dir);
        $this->write_directory_protection($run_dir);
    }

    /**
     * Best-effort directory protection for Apache-like environments.
     * On Nginx/WP Engine this may be ignored, but it is harmless.
     */
    private function write_directory_protection($dir) {
        if (!is_dir($dir) || !is_writable($dir)) {
            return;
        }

        $index = rtrim($dir, '/\\') . '/index.html';
        if (!file_exists($index)) {
            @file_put_contents($index, "<!doctype html><meta charset=\"utf-8\"><title>Not Found</title>");
        }

        $htaccess = rtrim($dir, '/\\') . '/.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
        }
    }
    
    /**
     * Generate all report files
     *
     * @param array $results Full audit results
     * @return array Paths to generated files
     */
    public function generate_all_reports($results) {
        $files = [];
        
        // Detect environment
        $environment = $this->detect_environment();
        
        // Calculate executive summary
        $executive_summary = $this->calculate_executive_summary($results, $environment);
        
        // Generate findings
        $findings = $this->generate_findings($results);
        
        // Generate action plan
        $action_plan = $this->generate_action_plan($results, $findings);
        
        // Generate files
        $run_dir = $this->output_dir . '/' . $this->run_id;
        
        $files['summary_json'] = $run_dir . '/summary.json';
        file_put_contents($files['summary_json'], json_encode($executive_summary, JSON_PRETTY_PRINT));
        
        $files['report_json'] = $run_dir . '/report.json';
        file_put_contents($files['report_json'], json_encode($results, JSON_PRETTY_PRINT));
        
        $files['report_html'] = $run_dir . '/report.html';
        file_put_contents($files['report_html'], $this->generate_main_report_html(
            $results, $executive_summary, $findings, $action_plan, $environment
        ));
        
        $files['appendix_html'] = $run_dir . '/appendix.html';
        file_put_contents($files['appendix_html'], $this->generate_appendix_html($results));
        
        return $files;
    }
    
    /**
     * Detect hosting environment with confidence level and constraints
     * TASK 1: Passive detection using constants, paths, server vars
     */
    private function detect_environment() {
        $signals = [];
        $confidence = 'unknown';
        $provider = 'Generic / Unknown';
        $constraints = [];
        
        // WP Engine detection
        if (defined('WPE_APIKEY')) {
            $provider = 'WP Engine';
            $confidence = 'high';
            $signals[] = 'WPE_APIKEY constant detected';
            $constraints = [
                'Limited direct filesystem writes',
                'Object cache (Memcached) available',
                'Forced HTTPS in production',
                'Auto-managed cron via system',
            ];
        }
        // Kinsta detection
        elseif (defined('KINSTA_CACHE_ZONE')) {
            $provider = 'Kinsta';
            $confidence = 'high';
            $signals[] = 'KINSTA_CACHE_ZONE constant detected';
            $constraints = [
                'Redis object cache available',
                'Nginx (no .htaccess)',
                'Automated backups',
                'CDN integration available',
            ];
        }
        // WordPress.com detection
        elseif (defined('IS_ATOMIC') || defined('WPCOMSH_VERSION')) {
            $provider = 'WordPress.com';
            $confidence = 'high';
            $signals[] = defined('IS_ATOMIC') ? 'IS_ATOMIC constant' : 'WPCOMSH_VERSION constant';
            $constraints = [
                'Restricted plugin installation',
                'Limited filesystem access',
                'Managed platform updates',
                'Integrated Jetpack features',
            ];
        }
        // Pressable detection
        elseif (defined('IS_PRESSABLE')) {
            $provider = 'Pressable';
            $confidence = 'high';
            $signals[] = 'IS_PRESSABLE constant detected';
            $constraints = ['Managed WordPress hosting', 'Object cache available'];
        }
        // GoDaddy detection
        elseif (defined('GD_SYSTEM_PLUGIN_DIR')) {
            $provider = 'GoDaddy';
            $confidence = 'high';
            $signals[] = 'GD_SYSTEM_PLUGIN_DIR constant detected';
            $constraints = ['Shared hosting environment', 'May have resource limits'];
        }
        // Hostinger detection
        elseif (isset($_SERVER['HTTP_X_HOSTINGER']) || strpos($_SERVER['SERVER_NAME'] ?? '', 'hostinger') !== false) {
            $provider = 'Hostinger';
            $confidence = 'medium';
            $signals[] = 'Hostinger server signature';
            $constraints = ['Shared hosting typical', 'Check resource limits'];
        }
        // SiteGround detection
        elseif (strpos($_SERVER['SERVER_NAME'] ?? '', 'siteground') !== false || class_exists('SG_CachePress')) {
            $provider = 'SiteGround';
            $confidence = 'medium';
            $signals[] = class_exists('SG_CachePress') ? 'SG_CachePress plugin' : 'Server signature';
            $constraints = ['SuperCacher available', 'SG Optimizer recommended'];
        }
        // Cloudways detection
        elseif (strpos($_SERVER['SERVER_NAME'] ?? '', 'cloudways') !== false || defined('CLOUDWAYS_APP_HOOK')) {
            $provider = 'Cloudways';
            $confidence = 'medium';
            $signals[] = 'Cloudways signature detected';
            $constraints = ['Managed cloud VPS', 'Redis/Varnish available'];
        }
        // Generic fallback
        else {
            $confidence = 'low';
            $signals[] = 'No specific hosting signatures found';
            $constraints = ['Unknown hosting constraints', 'Assume standard shared/VPS limits'];
        }
        
        return [
            'hosting_provider' => $provider,
            'detection_confidence' => $confidence,
            'detection_signals' => $signals,
            'hosting_constraints' => $constraints,
            'wordpress_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'mysql_version' => $GLOBALS['wpdb']->db_version(),
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'unknown',
            'is_multisite' => is_multisite(),
            'site_url' => get_site_url(),
            'home_url' => get_home_url(),
        ];
    }
    
    /**
     * Calculate executive summary with risk scoring
     * TASK 2: Use cautious language and ranges for reclaimable space
     */
    private function calculate_executive_summary($results, $environment) {
        $performance = $results['performance_metrics'] ?? [];
        $database = $results['database'] ?? [];
        $security = $results['security'] ?? [];
        $filesystem = $results['filesystem'] ?? [];
        
        // Calculate overall risk score
        $overall_score = $performance['overall_score'] ?? 50;
        $risk_level = $performance['risk_level'] ?? 'MEDIUM';
        
        // TASK 2: Calculate reclaimable size as RANGE with cautious language
        $reclaimable_min_mb = 0;
        $reclaimable_max_mb = 0;
        $reclaimable_sources = [];
        $reclaimable_confidence = 'low';
        
        if (isset($results['cleanup_opportunities'])) {
            foreach ($results['cleanup_opportunities'] as $opp) {
                $estimated_mb = $opp['estimated_savings_mb'] ?? 0;
                // Conservative minimum (50% of estimate)
                $reclaimable_min_mb += $estimated_mb * 0.5;
                // Optimistic maximum (100% of estimate)
                $reclaimable_max_mb += $estimated_mb;
                
                if ($estimated_mb > 100) {
                    $source_label = $opp['action'] ?? 'Unknown';
                    $reclaimable_sources[] = [
                        'source' => $source_label,
                        'likely_range_mb' => round($estimated_mb * 0.5) . '-' . round($estimated_mb),
                        'confidence' => $opp['confidence'] ?? 'medium',
                    ];
                }
            }
            
            // Overall confidence based on number of sources
            if (count($reclaimable_sources) >= 3) {
                $reclaimable_confidence = 'medium';
            } elseif (count($reclaimable_sources) >= 1) {
                $reclaimable_confidence = 'low';
            }
        }
        
        // Top 5 findings
        $top_findings = $this->get_top_5_findings($results);
        
        return [
            'run_id' => $this->run_id,
            'site_name' => get_bloginfo('name'),
            'site_url' => get_site_url(),
            'audit_timestamp' => current_time('Y-m-d H:i:s'),
            'environment' => $environment,
            'overall_risk_score' => $overall_score,
            'risk_level' => $risk_level,
            'database_size_gb' => round(($database['overview']['total_size_mb'] ?? 0) / 1024, 2),
            'filesystem_size_gb' => round(($filesystem['statistics']['total_size_mb'] ?? 0) / 1024, 2),
            'security_score' => $security['security_score'] ?? null,
            // TASK 2: Provide range instead of single number
            'reclaimable_size_range' => [
                'min_mb' => round($reclaimable_min_mb, 0),
                'max_mb' => round($reclaimable_max_mb, 0),
                'min_gb' => round($reclaimable_min_mb / 1024, 2),
                'max_gb' => round($reclaimable_max_mb / 1024, 2),
                'confidence' => $reclaimable_confidence,
                'label' => round($reclaimable_min_mb) . '-' . round($reclaimable_max_mb) . ' MB (estimated)',
            ],
            'main_reclaimable_sources' => $reclaimable_sources,
            'top_5_findings' => $top_findings,
            'quick_wins_count' => count($performance['quick_wins'] ?? []),
            'critical_issues_count' => count($performance['critical_issues'] ?? []),
        ];
    }
    
    /**
     * Get top 5 critical findings with evidence
     * TASK 2 & TASK 7: Use cautious language (likely, suspected, probable)
     */
    private function get_top_5_findings($results) {
        $findings = [];
        
        // Security vulnerabilities
        if (!empty($results['security']['vulnerabilities'])) {
            foreach ($results['security']['vulnerabilities'] as $vuln) {
                if (in_array($vuln['severity'] ?? '', ['critical', 'high'])) {
                    $findings[] = [
                        'severity' => strtoupper($vuln['severity']),
                        'title' => $vuln['check'] ?? 'Security Issue',
                        'evidence' => $vuln['details'] ?? '',
                        'why_it_matters' => $this->get_security_impact_narrative($vuln['check']),
                        'confidence' => 'high',
                        'section' => 'security',
                    ];
                }
            }
        }
        
        // Database issues - use cautious language
        if (($results['database']['autoload']['total_size_kb'] ?? 0) > 1000) {
            $autoload_kb = round($results['database']['autoload']['total_size_kb']);
            $findings[] = [
                'severity' => 'HIGH',
                'title' => 'Excessive Autoload Data Detected',
                'evidence' => $autoload_kb . ' KB autoloaded on every page load',
                'why_it_matters' => 'This data is loaded on EVERY page request, likely causing memory overhead and slower initial page generation. Industry recommendation is typically under 800 KB.',
                'confidence' => 'high',
                'section' => 'database',
            ];
        }
        
        // Filesystem issues - cautious language
        if (($results['filesystem']['statistics']['total_cache_mb'] ?? 0) > 1000) {
            $cache_mb = round($results['filesystem']['statistics']['total_cache_mb']);
            $findings[] = [
                'severity' => 'MEDIUM',
                'title' => 'Substantial Cache Accumulation',
                'evidence' => $cache_mb . ' MB in cache directories',
                'why_it_matters' => 'This may indicate cache purging is not functioning correctly, potentially filling disk space over time.',
                'confidence' => 'medium',
                'section' => 'filesystem',
            ];
        }
        
        // Performance bottlenecks - use probable language
        if (!empty($results['performance_metrics']['performance_bottlenecks'])) {
            foreach ($results['performance_metrics']['performance_bottlenecks'] as $bottleneck) {
                $findings[] = [
                    'severity' => 'HIGH',
                    'title' => 'Probable Performance Bottleneck: ' . $bottleneck['area'],
                    'evidence' => 'Score: ' . $bottleneck['score'] . '/100. ' . implode(', ', array_slice($bottleneck['issues'], 0, 2)),
                    'why_it_matters' => 'This area likely impacts page load times and overall user experience.',
                    'confidence' => 'medium',
                    'section' => 'performance',
                ];
            }
        }
        
        // Caching issues - cautious recommendation
        if (empty($results['health']['caching']['object_cache'])) {
            $findings[] = [
                'severity' => 'MEDIUM',
                'title' => 'Object Cache Not Detected',
                'evidence' => 'No Redis/Memcached object cache appears to be configured',
                'why_it_matters' => 'Object caching typically improves performance by reducing database queries for frequently-accessed data. Impact varies by site traffic and query patterns.',
                'confidence' => 'high',
                'section' => 'caching',
            ];
        }
        
        // Sort by severity and limit to 5
        usort($findings, function($a, $b) {
            $order = ['CRITICAL' => 0, 'HIGH' => 1, 'MEDIUM' => 2, 'LOW' => 3];
            return ($order[$a['severity']] ?? 99) - ($order[$b['severity']] ?? 99);
        });
        
        return array_slice($findings, 0, 5);
    }
    
    /**
     * Generate all findings categorized
     */
    private function generate_findings($results) {
        $findings = [
            'critical' => [],
            'high' => [],
            'medium' => [],
            'low' => [],
        ];
        
        // Collect from all sources
        foreach ($this->get_top_5_findings($results) as $finding) {
            $severity = strtolower($finding['severity']);
            $findings[$severity][] = $finding;
        }
        
        return $findings;
    }
    
    /**
     * Generate prioritized action plan
     */
    private function generate_action_plan($results, $findings) {
        $actions = [];
        
        // From quick wins
        if (!empty($results['performance_metrics']['quick_wins'])) {
            foreach ($results['performance_metrics']['quick_wins'] as $win) {
                $actions[] = [
                    'priority' => 'HIGH',
                    'action' => $win['action'],
                    'effort' => $win['effort'],
                    'impact' => $win['impact'],
                    'expected_benefit' => $win['estimated_gain'],
                    'risk_level' => 'Low',
                    'owner' => $this->determine_owner($win['action']),
                ];
            }
        }
        
        // From security recommendations
        if (!empty($results['security']['recommendations'])) {
            foreach (array_slice($results['security']['recommendations'], 0, 5) as $rec) {
                $actions[] = [
                    'priority' => $rec['priority'] ?? 'MEDIUM',
                    'action' => $rec['action'],
                    'effort' => 'Medium',
                    'impact' => 'High',
                    'expected_benefit' => 'Improved security posture',
                    'risk_level' => 'Low',
                    'owner' => 'DevOps/Admin',
                ];
            }
        }
        
        // From filesystem recommendations
        if (!empty($results['filesystem']['recommendations'])) {
            foreach (array_slice($results['filesystem']['recommendations'], 0, 3) as $rec) {
                $actions[] = [
                    'priority' => $rec['priority'] ?? 'MEDIUM',
                    'action' => $rec['action'],
                    'effort' => 'Low',
                    'impact' => 'Medium',
                    'expected_benefit' => 'Disk space recovery',
                    'risk_level' => 'Low',
                    'owner' => 'DevOps',
                ];
            }
        }
        
        // Sort by priority
        usort($actions, function($a, $b) {
            $order = ['CRITICAL' => 0, 'HIGH' => 1, 'MEDIUM' => 2, 'LOW' => 3];
            return ($order[$a['priority']] ?? 99) - ($order[$b['priority']] ?? 99);
        });
        
        return array_slice($actions, 0, 10);
    }
    
    /**
     * Determine action owner
     */
    private function determine_owner($action) {
        if (stripos($action, 'plugin') !== false) return 'Plugin Developer';
        if (stripos($action, 'cache') !== false) return 'DevOps';
        if (stripos($action, 'database') !== false) return 'Database Admin';
        if (stripos($action, 'security') !== false) return 'Security Team';
        return 'Site Admin';
    }
    
    /**
     * Get security impact narrative
     */
    private function get_security_impact_narrative($check) {
        $narratives = [
            'File Editing Disabled' => 'Preventing file editing via admin prevents unauthorized code injection if an account is compromised.',
            'Debug Mode Disabled' => 'Debug mode exposes sensitive information including database queries, file paths, and error messages to potential attackers.',
            'Security Keys/Salts Set' => 'Unique security keys prevent session hijacking and ensure encrypted data remains secure.',
            'SSL/HTTPS Enforced' => 'HTTPS encryption prevents man-in-the-middle attacks and protects user data in transit.',
            'XML-RPC Disabled' => 'XML-RPC is a common attack vector for DDoS and brute force attempts.',
        ];
        
        return $narratives[$check] ?? 'This configuration impacts site security.';
    }
    
    /**
     * Generate main report HTML
     */
    private function generate_main_report_html($results, $summary, $findings, $action_plan, $environment) {
        ob_start();
        include __DIR__ . '/../templates/enterprise-report-template.php';
        return ob_get_clean();
    }
    
    /**
     * Generate appendix HTML
     */
    private function generate_appendix_html($results) {
        ob_start();
        include __DIR__ . '/../templates/appendix-template.php';
        return ob_get_clean();
    }
}
