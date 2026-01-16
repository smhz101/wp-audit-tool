<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WordPress Audit Report - <?php echo esc_html($summary['site_name']); ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            line-height: 1.6;
            color: #2c3e50;
            background: #f8f9fa;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
        }
        
        /* Cover Page */
        .cover {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 80px 60px;
            text-align: center;
        }
        .cover h1 {
            font-size: 48px;
            margin-bottom: 20px;
            font-weight: 700;
        }
        .cover .subtitle {
            font-size: 24px;
            opacity: 0.9;
            margin-bottom: 40px;
        }
        .cover .meta {
            font-size: 16px;
            opacity: 0.8;
            margin-top: 40px;
        }
        .cover .meta div {
            margin: 8px 0;
        }
        
        /* Content */
        .content {
            padding: 60px;
        }
        
        /* Table of Contents */
        .toc {
            background: #f8f9fa;
            border-left: 4px solid #667eea;
            padding: 30px;
            margin-bottom: 40px;
        }
        .toc h2 {
            font-size: 24px;
            margin-bottom: 20px;
            color: #2c3e50;
        }
        .toc ul {
            list-style: none;
        }
        .toc li {
            margin: 10px 0;
        }
        .toc a {
            color: #667eea;
            text-decoration: none;
            font-size: 16px;
        }
        .toc a:hover {
            text-decoration: underline;
        }
        
        /* Executive Summary */
        .exec-summary {
            margin-bottom: 50px;
        }
        .risk-score-box {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            border-radius: 8px;
            text-align: center;
            margin: 30px 0;
        }
        .risk-score-box .score {
            font-size: 72px;
            font-weight: 700;
            margin: 20px 0;
        }
        .risk-score-box .label {
            font-size: 24px;
            opacity: 0.9;
        }
        
        .metrics-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }
        .metric-card {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 8px;
            border-left: 4px solid #667eea;
        }
        .metric-card h4 {
            color: #6c757d;
            font-size: 14px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .metric-card .value {
            font-size: 32px;
            font-weight: 700;
            color: #2c3e50;
        }
        .metric-card .subvalue {
            font-size: 14px;
            color: #6c757d;
            margin-top: 5px;
        }
        
        /* Findings */
        .findings-dashboard {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin: 30px 0;
        }
        .finding-count {
            text-align: center;
            padding: 30px;
            border-radius: 8px;
            background: #f8f9fa;
        }
        .finding-count.critical { border-top: 4px solid #dc3545; }
        .finding-count.high { border-top: 4px solid #fd7e14; }
        .finding-count.medium { border-top: 4px solid #ffc107; }
        .finding-count.low { border-top: 4px solid #28a745; }
        .finding-count .number {
            font-size: 48px;
            font-weight: 700;
            margin: 10px 0;
        }
        .finding-count .label {
            font-size: 14px;
            color: #6c757d;
            text-transform: uppercase;
        }
        
        /* Sections */
        h2 {
            font-size: 32px;
            color: #2c3e50;
            margin-top: 60px;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 3px solid #667eea;
        }
        h3 {
            font-size: 24px;
            color: #495057;
            margin-top: 30px;
            margin-bottom: 15px;
        }
        
        /* Tables */
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            font-size: 14px;
        }
        th {
            background: #2c3e50;
            color: white;
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }
        td {
            padding: 12px 15px;
            border-bottom: 1px solid #dee2e6;
        }
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Severity Badges */
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .badge-critical { background: #dc3545; color: white; }
        .badge-high { background: #fd7e14; color: white; }
        .badge-medium { background: #ffc107; color: #000; }
        .badge-low { background: #28a745; color: white; }
        
        /* Finding Cards */
        .finding-card {
            background: #fff;
            border: 1px solid #dee2e6;
            border-left: 4px solid #dc3545;
            padding: 25px;
            margin: 20px 0;
            border-radius: 4px;
        }
        .finding-card.high { border-left-color: #fd7e14; }
        .finding-card.medium { border-left-color: #ffc107; }
        .finding-card.low { border-left-color: #28a745; }
        .finding-card h4 {
            font-size: 18px;
            margin-bottom: 10px;
            color: #2c3e50;
        }
        .finding-card .evidence {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 4px;
            margin: 15px 0;
            font-family: 'Courier New', monospace;
            font-size: 13px;
        }
        .finding-card .why {
            color: #495057;
            font-size: 14px;
            font-style: italic;
            margin-top: 10px;
        }
        
        /* Collapsible */
        .collapsible {
            background: #f8f9fa;
            border: 1px solid #dee2e6;
            cursor: pointer;
            padding: 15px;
            width: 100%;
            text-align: left;
            font-size: 16px;
            font-weight: 600;
            margin-top: 10px;
        }
        .collapsible:hover {
            background: #e9ecef;
        }
        .collapsible:after {
            content: '\002B';
            float: right;
            font-weight: bold;
        }
        .collapsible.active:after {
            content: "\2212";
        }
        .collapsible-content {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.2s ease-out;
        }
        
        /* Action Plan */
        .action-item {
            background: #fff;
            border: 1px solid #dee2e6;
            padding: 20px;
            margin: 15px 0;
            border-radius: 4px;
        }
        .action-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        .action-title {
            font-size: 16px;
            font-weight: 600;
            color: #2c3e50;
        }
        .action-details {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #dee2e6;
        }
        .action-detail {
            font-size: 13px;
        }
        .action-detail strong {
            display: block;
            color: #6c757d;
            margin-bottom: 4px;
        }
        
        /* Footer */
        .footer {
            background: #2c3e50;
            color: white;
            padding: 40px 60px;
            text-align: center;
            font-size: 14px;
        }
        .footer a {
            color: #667eea;
        }
        
        /* Print Styles */
        @media print {
            .cover { page-break-after: always; }
            h2 { page-break-before: always; }
            .finding-card, .action-item { page-break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="container">
        
        <!-- Cover Page -->
        <div class="cover">
            <h1>WordPress Audit Report</h1>
            <div class="subtitle"><?php echo esc_html($summary['site_name']); ?></div>
            <div class="meta">
                <div><strong>Site URL:</strong> <?php echo esc_html($summary['site_url']); ?></div>
                <div><strong>Audit Date:</strong> <?php echo esc_html($summary['audit_timestamp']); ?></div>
                <div><strong>Run ID:</strong> <?php echo esc_html($summary['run_id']); ?></div>
                <div><strong>Environment:</strong> <?php echo esc_html($environment['wordpress_version']); ?> | PHP <?php echo esc_html($environment['php_version']); ?> | <?php echo esc_html($environment['hosting_provider']); ?></div>
            </div>
        </div>
        
        <div class="content">
            
            <!-- Table of Contents -->
            <div class="toc">
                <h2>📋 Table of Contents</h2>
                <ul>
                    <li><a href="#executive-summary">1. Executive Summary</a></li>
                    <li><a href="#findings">2. Findings Dashboard</a></li>
                    <li><a href="#database">3. Database Forensics</a></li>
                    <li><a href="#meta-keys">4. Meta Key Analysis</a></li>
                    <li><a href="#plugins">5. Plugin Impact Matrix</a></li>
                    <li><a href="#logs">6. Log Intelligence</a></li>
                    <li><a href="#cron">7. Cron & Background Jobs</a></li>
                    <li><a href="#filesystem">8. Filesystem Health</a></li>
                    <li><a href="#security">9. Security Configuration</a></li>
                    <li><a href="#action-plan">10. Prioritized Action Plan</a></li>
                    <li><a href="#appendix">11. Evidence Appendix</a></li>
                </ul>
            </div>
            
            <!-- Executive Summary -->
            <div id="executive-summary" class="exec-summary">
                <h2>1. Executive Overview</h2>
                
                <h3>Hosting Context</h3>
                <div class="metric-card" style="margin-bottom: 20px;">
                    <p><strong>Provider:</strong> <?php echo esc_html($environment['hosting_provider'] ?? 'Unknown'); ?> 
                    <?php if (isset($environment['detection_confidence'])): ?>
                        (confidence: <?php echo esc_html($environment['detection_confidence']); ?>)
                    <?php endif; ?>
                    </p>
                    <?php if (!empty($environment['hosting_constraints'])): ?>
                        <p><strong>Platform Constraints:</strong></p>
                        <ul style="margin: 10px 0 0 20px;">
                            <?php foreach ($environment['hosting_constraints'] as $constraint): ?>
                                <li><?php echo esc_html($constraint); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <p><strong>WordPress:</strong> <?php echo esc_html($environment['wordpress_version']); ?> | 
                    <strong>PHP:</strong> <?php echo esc_html($environment['php_version']); ?> | 
                    <strong>MySQL:</strong> <?php echo esc_html($environment['mysql_version'] ?? 'unknown'); ?></p>
                </div>
                
                <h3>Current Site Reality</h3>
                <div class="metrics-grid">
                    <div class="metric-card">
                        <h4>Database Scale</h4>
                        <div class="value"><?php echo esc_html($summary['database_size_gb']); ?> GB</div>
                        <div class="subvalue"><?php echo number_format($results['database']['overview']['post_count'] ?? 0); ?> posts, 
                        <?php echo number_format($results['database']['overview']['postmeta_count'] ?? 0); ?> meta entries</div>
                    </div>
                    <div class="metric-card">
                        <h4>Potential Savings</h4>
                        <?php if (isset($summary['reclaimable_size_range'])): ?>
                            <div class="value"><?php echo esc_html($summary['reclaimable_size_range']['label']); ?></div>
                            <div class="subvalue">Confidence: <?php echo esc_html($summary['reclaimable_size_range']['confidence']); ?></div>
                        <?php else: ?>
                            <div class="value">Unknown</div>
                            <div class="subvalue">Analysis incomplete</div>
                        <?php endif; ?>
                    </div>
                    <?php if ($summary['security_score']): ?>
                    <div class="metric-card">
                        <h4>Security Posture</h4>
                        <div class="value"><?php echo esc_html($summary['security_score']); ?>/100</div>
                        <div class="subvalue">Configuration assessment</div>
                    </div>
                    <?php endif; ?>
                    <div class="metric-card">
                        <h4>Active Complexity</h4>
                        <div class="value"><?php echo count($results['plugins']['active_plugins'] ?? []); ?></div>
                        <div class="subvalue"><?php echo count($results['plugins']['active_plugins'] ?? []); ?> plugins, 
                        <?php echo count($results['hooks']['registered_actions'] ?? []); ?> hooks</div>
                    </div>
                </div>
                
                <h3>Overall Risk Assessment</h3>
                <div class="risk-score-box">
                    <div class="label">Risk Score</div>
                    <div class="score"><?php echo esc_html($summary['overall_risk_score']); ?>/100</div>
                    <div class="label">Classification: <?php echo esc_html($summary['risk_level']); ?></div>
                    <p style="font-size: 14px; margin-top: 20px; opacity: 0.9;">
                        This score represents the aggregated assessment of performance, security, and maintenance factors. 
                        Higher scores indicate greater operational risk.
                    </p>
                </div>
                
                <h3>Key Findings (Evidence-Based)</h3>
                <?php foreach ($summary['top_5_findings'] as $finding): ?>
                <div class="finding-card <?php echo esc_attr(strtolower($finding['severity'])); ?>">
                    <div>
                        <span class="badge badge-<?php echo esc_attr(strtolower($finding['severity'])); ?>"><?php echo esc_html($finding['severity']); ?></span>
                        <?php if (isset($finding['confidence'])): ?>
                            <span style="margin-left: 10px; font-size: 12px; color: #6c757d;">Confidence: <?php echo esc_html($finding['confidence']); ?></span>
                        <?php endif; ?>
                    </div>
                    <h4><?php echo esc_html($finding['title']); ?></h4>
                    <div class="evidence"><strong>Evidence:</strong> <?php echo esc_html($finding['evidence']); ?></div>
                    <div class="why"><strong>Why It Matters:</strong> <?php echo esc_html($finding['why_it_matters']); ?></div>
                </div>
                <?php endforeach; ?>
                
                <?php if (!empty($summary['main_reclaimable_sources'])): ?>
                <h3>Identified Optimization Opportunities</h3>
                <div style="background: #f8f9fa; padding: 20px; border-left: 4px solid #667eea; margin: 20px 0;">
                    <p><em>The following sources represent probable opportunities for storage optimization. Actual results will vary.</em></p>
                    <ul style="margin: 15px 0 0 20px;">
                        <?php foreach ($summary['main_reclaimable_sources'] as $source): ?>
                            <?php if (is_array($source)): ?>
                                <li>
                                    <strong><?php echo esc_html($source['source']); ?>:</strong> 
                                    <?php echo esc_html($source['likely_range_mb']); ?> MB 
                                    (<?php echo esc_html($source['confidence']); ?> confidence)
                                </li>
                            <?php else: ?>
                                <li><?php echo esc_html($source); ?></li>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Findings Dashboard -->
            <div id="findings">
                <h2>2. Findings Dashboard</h2>
                
                <div class="findings-dashboard">
                    <div class="finding-count critical">
                        <div class="number"><?php echo count($findings['critical']); ?></div>
                        <div class="label">Critical</div>
                    </div>
                    <div class="finding-count high">
                        <div class="number"><?php echo count($findings['high']); ?></div>
                        <div class="label">High</div>
                    </div>
                    <div class="finding-count medium">
                        <div class="number"><?php echo count($findings['medium']); ?></div>
                        <div class="label">Medium</div>
                    </div>
                    <div class="finding-count low">
                        <div class="number"><?php echo count($findings['low']); ?></div>
                        <div class="label">Low</div>
                    </div>
                </div>
            </div>
            
            <!-- Database Forensics -->
            <div id="database">
                <h2>3. Database Forensics</h2>
                
                <p><strong>Total Database Size:</strong> <?php echo number_format($results['database']['overview']['total_size_mb'] ?? 0); ?> MB (<?php echo ($results['database']['overview']['total_size_gb'] ?? 0); ?> GB)</p>
                <p><strong>Table Count:</strong> <?php echo number_format($results['database']['overview']['table_count'] ?? 0); ?></p>
                <p><strong>Total Posts:</strong> <?php echo number_format($results['database']['overview']['post_count'] ?? 0); ?></p>
                <p><strong>Total Post Meta Entries:</strong> <?php echo number_format($results['database']['overview']['postmeta_count'] ?? 0); ?></p>
                
                <?php if (!empty($results['database']['tables'])): ?>
                <h3>Top Tables by Size</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Table Name</th>
                            <th>Size (MB)</th>
                            <th>Rows</th>
                            <th>Growth Pattern</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($results['database']['tables'], 0, 10) as $table): ?>
                        <tr>
                            <td><code><?php echo esc_html($table['name'] ?? ''); ?></code></td>
                            <td><?php echo number_format($table['size_mb'] ?? 0, 2); ?></td>
                            <td><?php echo number_format($table['rows'] ?? 0); ?></td>
                            <td><?php echo esc_html($table['growth_pattern'] ?? 'Normal'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
                
                <button class="collapsible">Show All Tables</button>
                <div class="collapsible-content">
                    <p><em>Full table listing available in <a href="appendix.html">appendix.html</a></em></p>
                </div>
            </div>
            
            <!-- Meta Key Analysis -->
            <div id="meta-keys">
                <h2>4. Meta Key Analysis</h2>
                
                <?php if (!empty($results['database']['meta_keys'])): ?>
                    <?php foreach ($results['database']['meta_keys'] as $type => $meta): ?>
                    <h3><?php echo esc_html(ucfirst($type)); ?></h3>
                    <p><strong>Total Rows:</strong> <?php echo number_format($meta['total_rows'] ?? 0); ?></p>
                    <p><strong>Unique Keys:</strong> <?php echo number_format($meta['unique_keys'] ?? 0); ?></p>
                    
                    <?php if (!empty($meta['worst_offenders'])): ?>
                    <h4>Worst Offenders (Largest Keys)</h4>
                    <table>
                        <thead>
                            <tr>
                                <th>Meta Key</th>
                                <th>Count</th>
                                <th>Est. Total Size</th>
                                <th>Avg Size</th>
                                <th>Pattern Type</th>
                                <th>Suspected Source</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($meta['worst_offenders'], 0, 10) as $key): ?>
                            <tr>
                                <td><code><?php echo esc_html($key['meta_key'] ?? ''); ?></code></td>
                                <td><?php echo number_format($key['count'] ?? 0); ?></td>
                                <td><?php echo number_format($key['estimated_total_size_mb'] ?? 0, 2); ?> MB</td>
                                <td><?php echo number_format($key['avg_size_bytes'] ?? 0); ?> bytes</td>
                                <td><?php echo esc_html($key['pattern_type'] ?? ''); ?></td>
                                <td><?php echo esc_html($key['estimated_plugin'] ?? 'unknown'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <!-- Action Plan -->
            <div id="action-plan">
                <h2>10. Prioritized Action Plan</h2>
                
                <p>The following actions are prioritized by impact and effort. Address high-priority items first for maximum benefit.</p>
                
                <?php foreach ($action_plan as $index => $action): ?>
                <div class="action-item">
                    <div class="action-header">
                        <div class="action-title"><?php echo ($index + 1); ?>. <?php echo esc_html($action['action']); ?></div>
                        <span class="badge badge-<?php echo esc_attr(strtolower($action['priority'])); ?>"><?php echo esc_html($action['priority']); ?></span>
                    </div>
                    <div class="action-details">
                        <div class="action-detail">
                            <strong>Effort</strong>
                            <?php echo esc_html($action['effort']); ?>
                        </div>
                        <div class="action-detail">
                            <strong>Impact</strong>
                            <?php echo esc_html($action['impact']); ?>
                        </div>
                        <div class="action-detail">
                            <strong>Expected Benefit</strong>
                            <?php echo esc_html($action['expected_benefit']); ?>
                        </div>
                        <div class="action-detail">
                            <strong>Owner</strong>
                            <?php echo esc_html($action['owner']); ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Appendix Link -->
            <div id="appendix">
                <h2>11. Evidence Appendix</h2>
                <p>Complete raw data tables and metrics are available in the appendix document:</p>
                <p><strong><a href="appendix.html">View Full Appendix</a></strong></p>
                <p><strong><a href="report.json" download>Download JSON Data</a></strong></p>
            </div>
            
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p><strong>Generated by Ultimate WP Audit Tool v<?php echo UWPAT_VERSION; ?></strong></p>
            <p>This is a read-only audit. No data was modified during analysis.</p>
            <p>Report ID: <?php echo esc_html($summary['run_id']); ?></p>
        </div>
        
    </div>
    
    <script>
        // Collapsible sections
        document.querySelectorAll('.collapsible').forEach(btn => {
            btn.addEventListener('click', function() {
                this.classList.toggle('active');
                const content = this.nextElementSibling;
                if (content.style.maxHeight) {
                    content.style.maxHeight = null;
                } else {
                    content.style.maxHeight = content.scrollHeight + "px";
                }
            });
        });
    </script>
</body>
</html>
