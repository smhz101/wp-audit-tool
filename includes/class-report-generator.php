<?php
/**
 * Report Generator Class
 *
 * Generates human-readable reports in multiple formats (HTML, JSON, Console)
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Report_Generator {
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * Output directory
     */
    private $output_dir;
    
    /**
     * Constructor
     *
     * @param array $config Configuration settings
     */
    public function __construct($config = []) {
        $this->config = $config;
        $this->output_dir = $config['output_dir'];
        
        // Ensure output directory exists
        if (!file_exists($this->output_dir)) {
            wp_mkdir_p($this->output_dir);
        }
    }
    
    /**
     * Generate all requested report formats
     *
     * @param array $results Audit results
     * @return array Report file paths
     */
    public function generate_reports($results) {
        $report_files = [];
        $timestamp = date('Y-m-d_H-i-s');
        
        foreach ($this->config['output_formats'] as $format) {
            switch ($format) {
                case 'console':
                    $this->output_console_report($results);
                    break;
                    
                case 'html':
                    $filename = "audit-report_{$timestamp}.html";
                    $filepath = $this->output_dir . '/' . $filename;
                    $this->generate_html_report($results, $filepath);
                    $report_files['html'] = $filepath;
                    break;
                    
                case 'json':
                    $filename = "audit-report_{$timestamp}.json";
                    $filepath = $this->output_dir . '/' . $filename;
                    $this->generate_json_report($results, $filepath);
                    $report_files['json'] = $filepath;
                    break;
            }
        }
        
        return $report_files;
    }
    
    /**
     * Output console report (CLI-friendly)
     *
     * @param array $results Audit results
     */
    private function output_console_report($results) {
        if (!defined('WP_CLI') || !WP_CLI) {
            return;
        }
        
        $summary = $results['executive_summary'];
        
        WP_CLI::line('');
        WP_CLI::line(str_repeat('=', 70));
        WP_CLI::line('EXECUTIVE SUMMARY');
        WP_CLI::line(str_repeat('=', 70));
        WP_CLI::line('');
        
        WP_CLI::line("Site: {$summary['site_name']}");
        WP_CLI::line("Audit Date: {$summary['audit_date']}");
        WP_CLI::line("Database Size: {$summary['database_size']['total_gb']} GB ({$summary['database_size']['total_mb']} MB)");
        WP_CLI::line("Health Score: {$summary['health_score']}/100");
        WP_CLI::line("Risk Level: {$summary['risk_level']}");
        WP_CLI::line('');
        
        WP_CLI::line('Content Overview:');
        WP_CLI::line("  Posts: " . number_format($summary['content_overview']['posts']));
        WP_CLI::line("  Post Meta: " . number_format($summary['content_overview']['postmeta']));
        WP_CLI::line("  Users: " . number_format($summary['content_overview']['users']));
        WP_CLI::line("  Comments: " . number_format($summary['content_overview']['comments']));
        WP_CLI::line('');
        
        WP_CLI::line('Potential Space Savings:');
        WP_CLI::line("  Total: {$summary['potential_savings']['gb']} GB ({$summary['potential_savings']['mb']} MB)");
        WP_CLI::line("  Percentage: {$summary['potential_savings']['percentage']}% of total database");
        WP_CLI::line('');
        
        if (!empty($summary['top_issues'])) {
            WP_CLI::line(str_repeat('-', 70));
            WP_CLI::line('TOP ISSUES');
            WP_CLI::line(str_repeat('-', 70));
            foreach ($summary['top_issues'] as $issue) {
                $type = $issue['type'] ?? $issue['severity'] ?? 'INFO';
                $problem = $issue['issue'] ?? $issue['details'] ?? 'Unknown issue';
                WP_CLI::line("  [{$type}] {$problem}");
            }
            WP_CLI::line('');
        }
        
        if (!empty($summary['quick_wins'])) {
            WP_CLI::line(str_repeat('-', 70));
            WP_CLI::line('QUICK WINS (Immediate Actions)');
            WP_CLI::line(str_repeat('-', 70));
            foreach ($summary['quick_wins'] as $win) {
                WP_CLI::line("  → {$win['action']} (Save: {$win['savings_mb']} MB)");
            }
            WP_CLI::line('');
        }
        
        // Database table breakdown
        WP_CLI::line(str_repeat('-', 70));
        WP_CLI::line('TOP 10 LARGEST TABLES');
        WP_CLI::line(str_repeat('-', 70));
        
        $tables = array_slice($results['database']['tables'], 0, 10);
        foreach ($tables as $table) {
            $name = str_pad($table['name'], 40);
            $size = str_pad($table['total_size_mb'] . ' MB', 12, ' ', STR_PAD_LEFT);
            $rows = str_pad(number_format($table['row_count']), 15, ' ', STR_PAD_LEFT);
            WP_CLI::line("  {$name} {$size} {$rows} rows");
        }
        WP_CLI::line('');
        
        // Plugin footprint
        if (!empty($results['plugins']['plugin_database_footprint'])) {
            WP_CLI::line(str_repeat('-', 70));
            WP_CLI::line('PLUGIN DATABASE FOOTPRINT');
            WP_CLI::line(str_repeat('-', 70));
            
            $footprints = array_slice($results['plugins']['plugin_database_footprint'], 0, 10);
            foreach ($footprints as $plugin) {
                $name = str_pad($plugin['plugin'], 40);
                $size = str_pad($plugin['total_size_mb'] . ' MB', 12, ' ', STR_PAD_LEFT);
                $tables = str_pad($plugin['table_count'] . ' tables', 12, ' ', STR_PAD_LEFT);
                WP_CLI::line("  {$name} {$size} {$tables}");
            }
            WP_CLI::line('');
        }
        
        // Cleanup opportunities
        WP_CLI::line(str_repeat('-', 70));
        WP_CLI::line('CLEANUP OPPORTUNITIES');
        WP_CLI::line(str_repeat('-', 70));
        
        foreach ($results['cleanup_opportunities'] as $opportunity) {
            $priority = "[{$opportunity['priority']}]";
            $category = str_pad($opportunity['category'], 20);
            $savings = $opportunity['estimated_savings_mb'] . ' MB';
            WP_CLI::line("  {$priority} {$category} - {$opportunity['action']} (Save: {$savings})");
        }
        WP_CLI::line('');
        
        WP_CLI::line(str_repeat('=', 70));
        WP_CLI::line('For detailed HTML and JSON reports, check the output directory:');
        WP_CLI::line($this->output_dir);
        WP_CLI::line(str_repeat('=', 70));
    }
    
    /**
     * Generate HTML report
     *
     * @param array $results Audit results
     * @param string $filepath Output file path
     */
    private function generate_html_report($results, $filepath) {
        $summary = $results['executive_summary'];
        $db = $results['database'];
        $plugins = $results['plugins'];
        $health = $results['health'];
        $metrics = $results['performance_metrics'];
        
        ob_start();
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WordPress Database Audit Report - <?php echo esc_html($summary['site_name']); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            background: #f5f5f5;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        h1 {
            color: #0073aa;
            border-bottom: 3px solid #0073aa;
            padding-bottom: 15px;
            margin-bottom: 30px;
        }
        h2 {
            color: #23282d;
            margin-top: 40px;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e5e5e5;
        }
        h3 {
            color: #555;
            margin-top: 25px;
            margin-bottom: 15px;
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }
        .summary-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 6px;
            border-left: 4px solid #0073aa;
        }
        .summary-card.warning { border-left-color: #f0ad4e; }
        .summary-card.danger { border-left-color: #dc3545; }
        .summary-card.success { border-left-color: #28a745; }
        .summary-card h4 {
            color: #555;
            font-size: 14px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .summary-card .value {
            font-size: 32px;
            font-weight: bold;
            color: #23282d;
        }
        .summary-card .subvalue {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }
        .risk-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 14px;
        }
        .risk-low { background: #d4edda; color: #155724; }
        .risk-medium { background: #fff3cd; color: #856404; }
        .risk-high { background: #f8d7da; color: #721c24; }
        .risk-critical { background: #721c24; color: white; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        th {
            background: #23282d;
            color: white;
            padding: 12px;
            text-align: left;
            font-weight: 600;
        }
        td {
            padding: 10px 12px;
            border-bottom: 1px solid #e5e5e5;
        }
        tr:hover { background: #f8f9fa; }
        .priority-high { color: #dc3545; font-weight: bold; }
        .priority-medium { color: #f0ad4e; font-weight: bold; }
        .priority-low { color: #6c757d; }
        .sql-query {
            background: #f4f4f4;
            padding: 15px;
            border-radius: 4px;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            overflow-x: auto;
            margin: 10px 0;
            border-left: 3px solid #dc3545;
        }
        .note {
            background: #fff3cd;
            padding: 15px;
            border-radius: 4px;
            border-left: 4px solid #f0ad4e;
            margin: 20px 0;
        }
        .footer {
            margin-top: 50px;
            padding-top: 20px;
            border-top: 2px solid #e5e5e5;
            text-align: center;
            color: #666;
            font-size: 14px;
        }
        code {
            background: #f4f4f4;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: 'Courier New', monospace;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>WordPress Database Audit Report</h1>
        
        <div class="summary-grid">
            <div class="summary-card">
                <h4>Site</h4>
                <div class="value" style="font-size: 20px;"><?php echo esc_html($summary['site_name']); ?></div>
                <div class="subvalue"><?php echo esc_html($summary['audit_date']); ?></div>
            </div>
            <div class="summary-card">
                <h4>Database Size</h4>
                <div class="value"><?php echo esc_html($summary['database_size']['total_gb']); ?> GB</div>
                <div class="subvalue"><?php echo number_format($summary['database_size']['total_mb']); ?> MB</div>
            </div>
            <div class="summary-card <?php echo $summary['health_score'] > 70 ? 'success' : ($summary['health_score'] > 50 ? 'warning' : 'danger'); ?>">
                <h4>Health Score</h4>
                <div class="value"><?php echo esc_html($summary['health_score']); ?>/100</div>
                <div class="subvalue">Risk: <?php echo esc_html($summary['risk_level']); ?></div>
            </div>
            <div class="summary-card success">
                <h4>Potential Savings</h4>
                <div class="value"><?php echo esc_html($summary['potential_savings']['gb']); ?> GB</div>
                <div class="subvalue"><?php echo esc_html($summary['potential_savings']['percentage']); ?>% reclaimable</div>
            </div>
        </div>
        
        <h2>📊 Executive Summary</h2>
        
        <h3>Content Overview</h3>
        <table>
            <tr>
                <th>Metric</th>
                <th>Count</th>
            </tr>
            <tr>
                <td>Posts</td>
                <td><?php echo number_format($summary['content_overview']['posts']); ?></td>
            </tr>
            <tr>
                <td>Post Meta Entries</td>
                <td><?php echo number_format($summary['content_overview']['postmeta']); ?></td>
            </tr>
            <tr>
                <td>Users</td>
                <td><?php echo number_format($summary['content_overview']['users']); ?></td>
            </tr>
            <tr>
                <td>Comments</td>
                <td><?php echo number_format($summary['content_overview']['comments']); ?></td>
            </tr>
        </table>
        
        <?php if (!empty($summary['top_issues'])): ?>
        <h3>🚨 Top Issues</h3>
        <table>
            <tr>
                <th width="15%">Severity</th>
                <th>Issue</th>
            </tr>
            <?php foreach ($summary['top_issues'] as $issue): 
                $severity = $issue['type'] ?? $issue['severity'] ?? 'INFO';
                $severity_class = 'risk-' . strtolower($severity);
            ?>
            <tr>
                <td><span class="risk-badge <?php echo $severity_class; ?>"><?php echo esc_html($severity); ?></span></td>
                <td><?php echo esc_html($issue['issue'] ?? $issue['details'] ?? 'N/A'); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <h2>💾 Database Analysis</h2>
        
        <h3>Top 20 Largest Tables</h3>
        <table>
            <tr>
                <th>Table Name</th>
                <th>Size (MB)</th>
                <th>Rows</th>
                <th>Type</th>
                <th>Plugin/Source</th>
            </tr>
            <?php foreach (array_slice($db['tables'], 0, 20) as $table): ?>
            <tr>
                <td><code><?php echo esc_html($table['name']); ?></code></td>
                <td><?php echo number_format($table['total_size_mb'], 2); ?></td>
                <td><?php echo number_format($table['row_count']); ?></td>
                <td><?php echo $table['is_wp_core'] ? 'Core' : 'Plugin'; ?></td>
                <td><?php echo esc_html($table['estimated_plugin']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        
        <h3>Meta Keys Analysis (Top 25 Postmeta Keys)</h3>
        <table>
            <tr>
                <th>Meta Key</th>
                <th>Count</th>
                <th>Size (KB)</th>
                <th>Est. Plugin</th>
            </tr>
            <?php foreach (array_slice($db['meta_keys']['postmeta']['top_keys'], 0, 25) as $key): ?>
            <tr>
                <td><code><?php echo esc_html($key['meta_key']); ?></code></td>
                <td><?php echo number_format($key['count']); ?></td>
                <td><?php echo number_format($key['total_size_kb'], 2); ?></td>
                <td><?php echo esc_html($key['estimated_plugin']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        
        <h2>🔌 Plugin Impact Analysis</h2>
        
        <h3>Database Footprint by Plugin</h3>
        <table>
            <tr>
                <th>Plugin</th>
                <th>Size (MB)</th>
                <th>Tables</th>
                <th>Total Rows</th>
            </tr>
            <?php foreach (array_slice($plugins['plugin_database_footprint'], 0, 15) as $plugin): ?>
            <tr>
                <td><?php echo esc_html($plugin['plugin']); ?></td>
                <td><?php echo number_format($plugin['total_size_mb'], 2); ?></td>
                <td><?php echo $plugin['table_count']; ?></td>
                <td><?php echo number_format($plugin['total_rows']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        
        <?php if (!empty($plugins['logging_plugins'])): ?>
        <h3>Logging & Security Plugins</h3>
        <table>
            <tr>
                <th>Plugin</th>
                <th>Size (MB)</th>
                <th>Rows</th>
                <th>Has Retention</th>
            </tr>
            <?php foreach ($plugins['logging_plugins'] as $logger): ?>
            <tr>
                <td><?php echo esc_html($logger['name']); ?></td>
                <td><?php echo number_format($logger['total_size_mb'], 2); ?></td>
                <td><?php echo number_format($logger['total_rows']); ?></td>
                <td><?php echo $logger['has_retention_settings'] ? '✓ Yes' : '✗ No'; ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <h2>🧹 Cleanup Opportunities</h2>
        
        <div class="note">
            <strong>⚠️ Important:</strong> All cleanup operations should be performed after backing up your database.
            SQL queries provided are commented out and optional.
        </div>
        
        <table>
            <tr>
                <th width="12%">Priority</th>
                <th width="18%">Category</th>
                <th>Action</th>
                <th width="15%">Potential Savings</th>
            </tr>
            <?php foreach ($results['cleanup_opportunities'] as $opportunity): 
                $priority_class = 'priority-' . strtolower($opportunity['priority']);
            ?>
            <tr>
                <td class="<?php echo $priority_class; ?>"><?php echo esc_html($opportunity['priority']); ?></td>
                <td><?php echo esc_html($opportunity['category']); ?></td>
                <td>
                    <?php echo esc_html($opportunity['action']); ?>
                    <?php if (!empty($opportunity['note'])): ?>
                        <br><small><em><?php echo esc_html($opportunity['note']); ?></em></small>
                    <?php endif; ?>
                </td>
                <td><?php echo number_format($opportunity['estimated_savings_mb'], 2); ?> MB</td>
            </tr>
            <?php if (!empty($opportunity['sql_query'])): ?>
            <tr>
                <td colspan="4">
                    <div class="sql-query"><?php echo esc_html($opportunity['sql_query']); ?></div>
                </td>
            </tr>
            <?php endif; ?>
            <?php endforeach; ?>
        </table>
        
        <h2>💡 Recommendations</h2>
        
        <table>
            <tr>
                <th width="15%">Priority</th>
                <th width="20%">Category</th>
                <th>Recommendation</th>
            </tr>
            <?php foreach ($results['recommendations'] as $rec): 
                $priority_class = 'priority-' . strtolower($rec['priority']);
            ?>
            <tr>
                <td class="<?php echo $priority_class; ?>"><?php echo esc_html($rec['priority']); ?></td>
                <td><?php echo esc_html($rec['category']); ?></td>
                <td><?php echo esc_html($rec['recommendation']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        
        <h2>⚙️ WordPress Health</h2>
        
        <h3>Environment</h3>
        <table>
            <tr>
                <th width="30%">Setting</th>
                <th>Value</th>
            </tr>
            <tr>
                <td>WordPress Version</td>
                <td><?php echo esc_html($health['wordpress']['version']); ?></td>
            </tr>
            <tr>
                <td>PHP Version</td>
                <td><?php echo esc_html($health['php']['version']); ?></td>
            </tr>
            <tr>
                <td>Memory Limit</td>
                <td><?php echo esc_html($health['php']['memory_limit']); ?></td>
            </tr>
            <tr>
                <td>Object Cache</td>
                <td><?php echo $health['caching']['object_cache'] ? '✓ Enabled (' . esc_html($health['caching']['object_cache_type']) . ')' : '✗ Disabled'; ?></td>
            </tr>
            <tr>
                <td>Page Cache</td>
                <td><?php echo $health['caching']['page_cache'] ? '✓ ' . esc_html($health['caching']['page_cache_plugin']) : '✗ None'; ?></td>
            </tr>
            <tr>
                <td>Hosting Provider</td>
                <td><?php echo esc_html($health['hosting_detection']['provider']); ?></td>
            </tr>
        </table>
        
        <?php if (!empty($results['logs'])): ?>
        <h2>📋 Log File Analysis</h2>
        
        <h3>Summary</h3>
        <div class="summary-grid">
            <div class="summary-card">
                <h4>Total Log Files</h4>
                <div class="value"><?php echo number_format($results['logs']['log_summary']['total_log_files'] ?? 0); ?></div>
                <div class="subvalue"><?php echo number_format($results['logs']['log_summary']['total_log_size_mb'] ?? 0, 2); ?> MB total</div>
            </div>
            <div class="summary-card <?php echo ($results['logs']['log_summary']['total_errors'] ?? 0) > 100 ? 'danger' : 'warning'; ?>">
                <h4>Total Errors</h4>
                <div class="value"><?php echo number_format($results['logs']['log_summary']['total_errors'] ?? 0); ?></div>
                <div class="subvalue"><?php echo number_format($results['logs']['log_summary']['unique_issues_count'] ?? 0); ?> unique issues</div>
            </div>
            <div class="summary-card <?php 
                $risk = $results['logs']['operational_risk'] ?? 'low';
                echo $risk === 'critical' || $risk === 'high' ? 'danger' : ($risk === 'medium' ? 'warning' : 'success');
            ?>">
                <h4>Operational Risk</h4>
                <div class="value"><?php echo strtoupper($results['logs']['operational_risk'] ?? 'LOW'); ?></div>
            </div>
        </div>
        
        <?php if (!empty($results['logs']['top_recurring_errors'])): ?>
        <h3>Top Recurring Errors (Last 5000 Lines)</h3>
        <table>
            <tr>
                <th width="10%">Type</th>
                <th width="10%">Count</th>
                <th width="20%">Component</th>
                <th>Error Message</th>
            </tr>
            <?php foreach (array_slice($results['logs']['top_recurring_errors'], 0, 15) as $error): ?>
            <tr>
                <td><span class="risk-badge risk-<?php echo strtolower($error['type']); ?>"><?php echo esc_html($error['type']); ?></span></td>
                <td><?php echo number_format($error['occurrences']); ?></td>
                <td><?php echo esc_html($error['component'] ?? 'Unknown'); ?></td>
                <td><code><?php echo esc_html(substr($error['message'], 0, 100)); ?></code></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($results['logs']['responsible_plugins'])): ?>
        <h3>Plugins with Errors</h3>
        <table>
            <tr>
                <th>Plugin</th>
                <th>Error Count</th>
                <th>Fatal Errors</th>
                <th>Total Occurrences</th>
            </tr>
            <?php foreach (array_slice($results['logs']['responsible_plugins'], 0, 10) as $plugin): ?>
            <tr>
                <td><?php echo esc_html($plugin['name']); ?></td>
                <td><?php echo number_format($plugin['error_count']); ?></td>
                <td class="<?php echo $plugin['fatal_count'] > 0 ? 'priority-high' : ''; ?>"><?php echo number_format($plugin['fatal_count']); ?></td>
                <td><?php echo number_format($plugin['total_occurrences']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($results['post_types'])): ?>
        <h2>📝 Post Types & Content Structure</h2>
        
        <h3>Statistics</h3>
        <div class="summary-grid">
            <div class="summary-card">
                <h4>Total Post Types</h4>
                <div class="value"><?php echo number_format($results['post_types']['statistics']['total_post_types'] ?? 0); ?></div>
                <div class="subvalue"><?php echo number_format($results['post_types']['statistics']['custom_post_types_count'] ?? 0); ?> custom</div>
            </div>
            <div class="summary-card">
                <h4>Total Posts</h4>
                <div class="value"><?php echo number_format($results['post_types']['statistics']['total_posts'] ?? 0); ?></div>
            </div>
            <div class="summary-card">
                <h4>Average Health Score</h4>
                <div class="value"><?php echo number_format($results['post_types']['statistics']['avg_health_score'] ?? 0); ?>%</div>
            </div>
        </div>
        
        <?php if (!empty($results['post_types']['custom_post_types'])): ?>
        <h3>Custom Post Types</h3>
        <table>
            <tr>
                <th>Post Type</th>
                <th>Label</th>
                <th>Post Count</th>
                <th>Avg Meta/Post</th>
                <th>Health Score</th>
                <th>Status</th>
            </tr>
            <?php foreach (array_slice($results['post_types']['custom_post_types'], 0, 20) as $cpt): ?>
            <tr>
                <td><code><?php echo esc_html($cpt['name']); ?></code></td>
                <td><?php echo esc_html($cpt['label']); ?></td>
                <td><?php echo number_format($cpt['post_count']); ?></td>
                <td><?php echo number_format($cpt['avg_meta_per_post'], 1); ?></td>
                <td><?php echo number_format($cpt['health_score']); ?>%</td>
                <td><?php echo esc_html($cpt['status']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($results['hooks'])): ?>
        <h2>🔗 Hooks & Runtime Analysis</h2>
        
        <h3>Statistics</h3>
        <div class="summary-grid">
            <div class="summary-card">
                <h4>Total Hooks</h4>
                <div class="value"><?php echo number_format($results['hooks']['statistics']['total_hooks'] ?? 0); ?></div>
                <div class="subvalue"><?php echo number_format($results['hooks']['statistics']['custom_hooks_count'] ?? 0); ?> custom</div>
            </div>
            <div class="summary-card">
                <h4>Total Callbacks</h4>
                <div class="value"><?php echo number_format($results['hooks']['statistics']['total_callbacks'] ?? 0); ?></div>
                <div class="subvalue"><?php echo number_format($results['hooks']['statistics']['avg_callbacks_per_hook'] ?? 0, 1); ?> avg/hook</div>
            </div>
            <div class="summary-card <?php echo ($results['hooks']['statistics']['hooks_with_10plus_callbacks'] ?? 0) > 10 ? 'warning' : 'success'; ?>">
                <h4>Heavy Hooks</h4>
                <div class="value"><?php echo number_format($results['hooks']['statistics']['hooks_with_10plus_callbacks'] ?? 0); ?></div>
                <div class="subvalue">10+ callbacks</div>
            </div>
        </div>
        
        <?php if (!empty($results['hooks']['hook_density'])): ?>
        <h3>Critical Hook Density</h3>
        <table>
            <tr>
                <th>Hook</th>
                <th>Description</th>
                <th>Callbacks</th>
                <th>Risk Level</th>
            </tr>
            <?php foreach ($results['hooks']['hook_density'] as $density): ?>
            <tr>
                <td><code><?php echo esc_html($density['hook']); ?></code></td>
                <td><?php echo esc_html($density['description']); ?></td>
                <td><?php echo number_format($density['callbacks']); ?></td>
                <td><span class="risk-badge risk-<?php echo esc_html($density['risk_level']); ?>"><?php echo strtoupper($density['risk_level']); ?></span></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($results['cron'])): ?>
        <h2>⏰ Cron & Scheduled Events</h2>
        
        <h3>Statistics</h3>
        <div class="summary-grid">
            <div class="summary-card">
                <h4>WP-Cron Events</h4>
                <div class="value"><?php echo number_format($results['cron']['statistics']['wp_cron']['total_events'] ?? 0); ?></div>
                <div class="subvalue"><?php echo number_format($results['cron']['statistics']['wp_cron']['unique_hooks'] ?? 0); ?> unique hooks</div>
            </div>
            <?php if (!empty($results['cron']['statistics']['action_scheduler']['enabled'])): ?>
            <div class="summary-card">
                <h4>Action Scheduler</h4>
                <div class="value"><?php echo number_format($results['cron']['statistics']['action_scheduler']['pending_actions'] ?? 0); ?></div>
                <div class="subvalue">pending actions</div>
            </div>
            <?php endif; ?>
            <div class="summary-card <?php echo ($results['cron']['statistics']['wp_cron']['orphaned_events'] ?? 0) > 0 ? 'warning' : 'success'; ?>">
                <h4>Orphaned Events</h4>
                <div class="value"><?php echo number_format($results['cron']['statistics']['wp_cron']['orphaned_events'] ?? 0); ?></div>
            </div>
        </div>
        
        <?php if (!empty($results['cron']['wp_cron']['events'])): ?>
        <h3>Scheduled Cron Events (Next 24 hours)</h3>
        <table>
            <tr>
                <th>Hook</th>
                <th>Schedule</th>
                <th>Next Run</th>
                <th>Source</th>
            </tr>
            <?php 
            $shown = 0;
            foreach ($results['cron']['wp_cron']['events'] as $event): 
                if ($shown >= 15) break;
                if ($event['time_until'] > 86400) continue; // Skip events > 24h
                $shown++;
            ?>
            <tr>
                <td><code><?php echo esc_html($event['hook']); ?></code></td>
                <td><?php echo esc_html($event['interval_human']); ?></td>
                <td><?php echo esc_html($event['next_run_human']); ?></td>
                <td><?php echo esc_html($event['source']['name']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($results['filesystem'])): ?>
        <h2>📁 Filesystem Health Analysis</h2>
        
        <h3>Statistics</h3>
        <div class="summary-grid">
            <div class="summary-card">
                <h4>Total wp-content Size</h4>
                <div class="value"><?php echo number_format($results['filesystem']['statistics']['total_size_mb'] ?? 0); ?> MB</div>
                <div class="subvalue"><?php echo number_format($results['filesystem']['statistics']['total_size_gb'] ?? 0, 2); ?> GB</div>
            </div>
            <div class="summary-card <?php echo ($results['filesystem']['statistics']['total_cache_mb'] ?? 0) > 1000 ? 'warning' : 'success'; ?>">
                <h4>Cache Size</h4>
                <div class="value"><?php echo number_format($results['filesystem']['statistics']['total_cache_mb'] ?? 0); ?> MB</div>
            </div>
            <div class="summary-card <?php echo ($results['filesystem']['statistics']['total_backups'] ?? 0) > 5 ? 'warning' : 'success'; ?>">
                <h4>Backup Files</h4>
                <div class="value"><?php echo number_format($results['filesystem']['statistics']['total_backups'] ?? 0); ?></div>
            </div>
            <div class="summary-card">
                <h4>Log Files</h4>
                <div class="value"><?php echo number_format($results['filesystem']['statistics']['total_logs_mb'] ?? 0); ?> MB</div>
            </div>
        </div>
        
        <?php if (!empty($results['filesystem']['folder_breakdown'])): ?>
        <h3>Folder Breakdown</h3>
        <table>
            <tr>
                <th>Folder</th>
                <th>Size (MB)</th>
                <th>Percentage</th>
            </tr>
            <?php foreach ($results['filesystem']['folder_breakdown'] as $folder): ?>
            <tr>
                <td><code><?php echo esc_html($folder['path']); ?></code></td>
                <td><?php echo number_format($folder['size_mb']); ?></td>
                <td><?php echo number_format($folder['percentage'], 1); ?>%</td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($results['filesystem']['growth_risks'])): ?>
        <h3>🚨 Growth Risks</h3>
        <table>
            <tr>
                <th width="15%">Risk Level</th>
                <th>Issue</th>
                <th>Reclaim Potential</th>
            </tr>
            <?php foreach ($results['filesystem']['growth_risks'] as $risk): ?>
            <tr>
                <td><span class="risk-badge risk-<?php echo strtolower($risk['risk_level']); ?>"><?php echo esc_html($risk['risk_level']); ?></span></td>
                <td><?php echo esc_html($risk['issue']); ?></td>
                <td><?php echo esc_html($risk['reclaim_potential']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($results['filesystem']['recommendations'])): ?>
        <h3>💡 Filesystem Recommendations</h3>
        <table>
            <tr>
                <th width="15%">Priority</th>
                <th>Action</th>
            </tr>
            <?php foreach (array_slice($results['filesystem']['recommendations'], 0, 10) as $rec): ?>
            <tr>
                <td><span class="priority-<?php echo strtolower($rec['priority']); ?>"><?php echo esc_html(strtoupper($rec['priority'])); ?></span></td>
                <td><?php echo esc_html($rec['action']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($results['security'])): ?>
        <h2>🔒 Security Configuration Audit</h2>
        
        <div class="summary-grid">
            <div class="summary-card <?php echo ($results['security']['security_score'] ?? 0) > 80 ? 'success' : (($results['security']['security_score'] ?? 0) > 60 ? 'warning' : 'danger'); ?>">
                <h4>Security Score</h4>
                <div class="value"><?php echo esc_html($results['security']['security_score'] ?? 0); ?>/100</div>
                <div class="subvalue"><?php echo count($results['security']['vulnerabilities'] ?? []); ?> vulnerabilities</div>
            </div>
            <div class="summary-card">
                <h4>Security Checks</h4>
                <div class="value"><?php echo count(array_filter($results['security']['checks'] ?? [], function($c) { return $c['status'] === 'pass'; })); ?>/<?php echo count($results['security']['checks'] ?? []); ?></div>
                <div class="subvalue">passed</div>
            </div>
            <div class="summary-card <?php echo ($results['security']['users']['admin_user_count'] ?? 0) > 3 ? 'warning' : 'success'; ?>">
                <h4>Admin Users</h4>
                <div class="value"><?php echo number_format($results['security']['users']['admin_user_count'] ?? 0); ?></div>
                <div class="subvalue"><?php echo number_format($results['security']['users']['total_users'] ?? 0); ?> total users</div>
            </div>
        </div>
        
        <?php if (!empty($results['security']['checks'])): ?>
        <h3>Security Checks</h3>
        <table>
            <tr>
                <th width="30%">Check</th>
                <th width="12%">Status</th>
                <th width="15%">Severity</th>
                <th>Details</th>
            </tr>
            <?php foreach ($results['security']['checks'] as $check): ?>
            <tr>
                <td><?php echo esc_html($check['check']); ?></td>
                <td>
                    <?php if ($check['status'] === 'pass'): ?>
                        <span class="risk-badge risk-low">PASS</span>
                    <?php else: ?>
                        <span class="risk-badge risk-high">FAIL</span>
                    <?php endif; ?>
                </td>
                <td><span class="risk-badge risk-<?php echo strtolower($check['severity']); ?>"><?php echo esc_html(strtoupper($check['severity'])); ?></span></td>
                <td><?php echo esc_html($check['details'] ?? 'N/A'); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($results['security']['recommendations'])): ?>
        <h3>🔐 Security Recommendations</h3>
        <table>
            <tr>
                <th width="15%">Priority</th>
                <th>Action</th>
            </tr>
            <?php foreach (array_slice($results['security']['recommendations'], 0, 10) as $rec): ?>
            <tr>
                <td><span class="priority-<?php echo strtolower($rec['priority']); ?>"><?php echo esc_html(strtoupper($rec['priority'])); ?></span></td>
                <td><?php echo esc_html($rec['action']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($results['performance_metrics']) && isset($results['performance_metrics']['overall_score'])): ?>
        <h2>⚡ Performance Risk Assessment</h2>
        
        <div class="summary-grid">
            <div class="summary-card <?php 
                $score = $results['performance_metrics']['overall_score'];
                echo $score >= 80 ? 'success' : ($score >= 60 ? 'warning' : 'danger'); 
            ?>">
                <h4>Overall Performance Score</h4>
                <div class="value"><?php echo esc_html($results['performance_metrics']['overall_score']); ?>/100</div>
                <div class="subvalue">Risk Level: <?php echo esc_html($results['performance_metrics']['risk_level']); ?></div>
            </div>
        </div>
        
        <?php if (!empty($results['performance_metrics']['factor_scores'])): ?>
        <h3>Performance Factor Breakdown</h3>
        <table>
            <tr>
                <th>Factor</th>
                <th>Score</th>
                <th>Weight</th>
                <th>Issues</th>
            </tr>
            <?php foreach ($results['performance_metrics']['factor_scores'] as $name => $factor): ?>
            <tr>
                <td><?php echo esc_html(ucfirst($name)); ?></td>
                <td>
                    <span class="risk-badge risk-<?php 
                        $s = $factor['score'];
                        echo $s >= 80 ? 'low' : ($s >= 60 ? 'medium' : 'high'); 
                    ?>"><?php echo esc_html($factor['score']); ?>/100</span>
                </td>
                <td><?php echo esc_html($factor['weight']); ?>%</td>
                <td><?php echo esc_html(implode(', ', array_slice($factor['issues'], 0, 3))); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($results['performance_metrics']['performance_bottlenecks'])): ?>
        <h3>🚨 Performance Bottlenecks</h3>
        <table>
            <tr>
                <th width="20%">Area</th>
                <th width="15%">Score</th>
                <th width="15%">Impact</th>
                <th>Top Issues</th>
            </tr>
            <?php foreach ($results['performance_metrics']['performance_bottlenecks'] as $bottleneck): ?>
            <tr>
                <td><?php echo esc_html($bottleneck['area']); ?></td>
                <td><span class="risk-badge risk-high"><?php echo esc_html($bottleneck['score']); ?>/100</span></td>
                <td><?php echo esc_html($bottleneck['impact']); ?></td>
                <td><?php echo esc_html(implode(', ', $bottleneck['issues'])); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($results['performance_metrics']['quick_wins'])): ?>
        <h3>🎯 Quick Wins</h3>
        <table>
            <tr>
                <th width="30%">Action</th>
                <th width="12%">Effort</th>
                <th width="12%">Impact</th>
                <th>Estimated Gain</th>
            </tr>
            <?php foreach ($results['performance_metrics']['quick_wins'] as $win): ?>
            <tr>
                <td><?php echo esc_html($win['action']); ?></td>
                <td><?php echo esc_html($win['effort']); ?></td>
                <td><span class="priority-<?php echo strtolower($win['impact']); ?>"><?php echo esc_html($win['impact']); ?></span></td>
                <td><?php echo esc_html($win['estimated_gain']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        
        <?php if (!empty($results['performance_metrics']['recommendations'])): ?>
        <h3>💡 Prioritized Recommendations</h3>
        <table>
            <tr>
                <th width="15%">Priority</th>
                <th width="15%">Category</th>
                <th>Action</th>
            </tr>
            <?php foreach ($results['performance_metrics']['recommendations'] as $rec): ?>
            <tr>
                <td><span class="priority-<?php echo strtolower($rec['priority']); ?>"><?php echo esc_html(strtoupper($rec['priority'])); ?></span></td>
                <td><?php echo esc_html($rec['category']); ?></td>
                <td><?php echo esc_html($rec['action']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
        <?php endif; ?>
        
        <div class="footer">
            <p>Generated by Ultimate WP Audit Tool v<?php echo UWPAT_VERSION; ?></p>
            <p>Execution Time: <?php echo esc_html($results['metadata']['execution_time'] ?? 'N/A'); ?> seconds</p>
            <p><strong>READ-ONLY AUDIT</strong> - No data was modified during this audit</p>
        </div>
    </div>
</body>
</html>
        <?php
        $html = ob_get_clean();
        
        file_put_contents($filepath, $html);
        
        $this->log_info("HTML report generated: {$filepath}");
    }
    
    /**
     * Generate JSON report
     *
     * @param array $results Audit results
     * @param string $filepath Output file path
     */
    private function generate_json_report($results, $filepath) {
        $json = json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents($filepath, $json);
        
        $this->log_info("JSON report generated: {$filepath}");
    }
    
    /**
     * Helper: Log info
     */
    private function log_info($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::line($message);
        }
    }
}
