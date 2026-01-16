<?php
/**
 * Log File Analyzer Class
 *
 * Scans and analyzes WordPress log files for errors, warnings, and patterns
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Log_Analyzer {
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * Maximum log file size to analyze (in bytes)
     * Default: 10MB
     */
    private $max_log_size = 10485760;
    
    /**
     * Maximum lines to read from tail of log
     */
    private $max_tail_lines = 5000;
    
    /**
     * Constructor
     *
     * @param array $config Configuration settings
     */
    public function __construct($config = []) {
        $this->config = $config;
    }
    
    /**
     * Main analysis method
     *
     * @return array Log analysis results
     */
    public function analyze() {
        $results = [
            'log_files' => [],
            'total_errors' => 0,
            'total_warnings' => 0,
            'unique_issues' => [],
            'top_recurring_errors' => [],
            'responsible_plugins' => [],
            'responsible_themes' => [],
            'operational_risk' => 'low',
            'recommendations' => [],
            'log_summary' => [],
        ];
        
        // Find all log files
        $log_files = $this->discover_log_files();
        
        if (empty($log_files)) {
            $results['log_summary'] = [
                'status' => 'No log files found',
                'note' => 'This could mean logging is disabled or logs are stored elsewhere'
            ];
            return $results;
        }
        
        // Analyze each log file
        foreach ($log_files as $log_file) {
            $file_analysis = $this->analyze_log_file($log_file);
            if ($file_analysis) {
                $results['log_files'][] = $file_analysis;
                $results['total_errors'] += $file_analysis['error_count'];
                $results['total_warnings'] += $file_analysis['warning_count'];
                
                // Merge unique issues
                foreach ($file_analysis['unique_issues'] as $issue) {
                    $signature = $this->create_issue_signature($issue);
                    
                    if (!isset($results['unique_issues'][$signature])) {
                        $results['unique_issues'][$signature] = $issue;
                    } else {
                        // Increment occurrence count
                        $results['unique_issues'][$signature]['occurrences'] += $issue['occurrences'];
                    }
                }
            }
        }
        
        // Sort unique issues by occurrence count
        uasort($results['unique_issues'], function($a, $b) {
            return $b['occurrences'] - $a['occurrences'];
        });
        
        // TASK 4: Add recency assessment and severity to each unique issue
        foreach ($results['unique_issues'] as $signature => &$issue) {
            $issue['recency'] = $this->assess_issue_recency($issue['last_seen']);
            $issue['severity'] = $this->calculate_issue_severity($issue);
        }
        unset($issue);
        
        // Get top recurring errors
        $results['top_recurring_errors'] = array_slice($results['unique_issues'], 0, 20, true);
        
        // Identify responsible plugins and themes
        $results['responsible_plugins'] = $this->identify_responsible_components($results['unique_issues'], 'plugin');
        $results['responsible_themes'] = $this->identify_responsible_components($results['unique_issues'], 'theme');
        
        // Calculate operational risk
        $results['operational_risk'] = $this->calculate_operational_risk($results);
        
        // Generate recommendations
        $results['recommendations'] = $this->generate_recommendations($results);
        
        // Create summary
        $results['log_summary'] = $this->create_summary($results);
        
        return $results;
    }
    
    /**
     * Discover all log files in WordPress installation
     *
     * @return array Array of log file paths
     */
    private function discover_log_files() {
        $log_files = [];
        $search_paths = [
            WP_CONTENT_DIR,
            WP_CONTENT_DIR . '/uploads',
            WP_CONTENT_DIR . '/plugins',
        ];
        
        foreach ($search_paths as $path) {
            if (!is_dir($path)) {
                continue;
            }
            
            // Find .log files
            $found_logs = $this->find_log_files_in_directory($path);
            $log_files = array_merge($log_files, $found_logs);
        }
        
        return array_unique($log_files);
    }
    
    /**
     * Find log files in a directory (non-recursive for safety)
     *
     * @param string $directory Directory to search
     * @return array Array of log file paths
     */
    private function find_log_files_in_directory($directory) {
        $log_files = [];
        
        // Common log filenames
        $common_logs = [
            'debug.log',
            'error.log',
            'php_errors.log',
            'wordpress.log',
            'wp-errors.log',
            'mail.log',
            'cron.log',
        ];
        
        foreach ($common_logs as $log_name) {
            $log_path = $directory . '/' . $log_name;
            if (file_exists($log_path) && is_readable($log_path)) {
                $log_files[] = $log_path;
            }
        }
        
        // Also scan for any .log files in the directory
        if (is_readable($directory)) {
            $files = @scandir($directory);
            if ($files) {
                foreach ($files as $file) {
                    if (substr($file, -4) === '.log') {
                        $log_path = $directory . '/' . $file;
                        if (is_file($log_path) && is_readable($log_path)) {
                            $log_files[] = $log_path;
                        }
                    }
                }
            }
        }
        
        return $log_files;
    }
    
    /**
     * Analyze a single log file
     *
     * @param string $log_file Path to log file
     * @return array|null Analysis results or null if unreadable
     */
    private function analyze_log_file($log_file) {
        if (!is_readable($log_file)) {
            return null;
        }
        
        $file_size = @filesize($log_file);
        $file_name = basename($log_file);
        
        $analysis = [
            'file_name' => $file_name,
            'file_path' => $log_file,
            'file_size' => $file_size,
            'file_size_mb' => round($file_size / 1024 / 1024, 2),
            'readable' => true,
            'error_count' => 0,
            'warning_count' => 0,
            'notice_count' => 0,
            'deprecated_count' => 0,
            'fatal_count' => 0,
            'unique_issues' => [],
            'growth_risk' => 'unknown',
            'last_modified' => date('Y-m-d H:i:s', filemtime($log_file)),
        ];
        
        // Check if file is too large
        if ($file_size > $this->max_log_size) {
            $analysis['note'] = 'File too large, analyzing tail only';
            $lines = $this->read_log_tail($log_file, $this->max_tail_lines);
        } else {
            $lines = @file($log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        }
        
        if (!$lines) {
            $analysis['readable'] = false;
            return $analysis;
        }
        
        // Assess growth risk based on file size
        if ($file_size > 50 * 1024 * 1024) { // 50MB
            $analysis['growth_risk'] = 'critical';
        } elseif ($file_size > 10 * 1024 * 1024) { // 10MB
            $analysis['growth_risk'] = 'high';
        } elseif ($file_size > 1 * 1024 * 1024) { // 1MB
            $analysis['growth_risk'] = 'medium';
        } else {
            $analysis['growth_risk'] = 'low';
        }
        
        // Parse log entries
        $issues_map = [];
        
        foreach ($lines as $line) {
            if (empty(trim($line))) {
                continue;
            }
            
            // Detect error type
            $error_type = $this->detect_error_type($line);
            
            if ($error_type) {
                // Count by type
                switch ($error_type) {
                    case 'FATAL':
                    case 'Fatal error':
                        $analysis['fatal_count']++;
                        $analysis['error_count']++;
                        break;
                    case 'ERROR':
                    case 'Error':
                        $analysis['error_count']++;
                        break;
                    case 'WARNING':
                    case 'Warning':
                        $analysis['warning_count']++;
                        break;
                    case 'NOTICE':
                    case 'Notice':
                        $analysis['notice_count']++;
                        break;
                    case 'DEPRECATED':
                    case 'Deprecated':
                        $analysis['deprecated_count']++;
                        break;
                }
                
                // Extract issue details
                $issue = $this->parse_log_entry($line, $error_type);
                
                if ($issue) {
                    $signature = $this->create_issue_signature($issue);
                    
                    if (!isset($issues_map[$signature])) {
                        $issues_map[$signature] = $issue;
                    } else {
                        $issues_map[$signature]['occurrences']++;
                        // Update last seen
                        $issues_map[$signature]['last_seen'] = $issue['first_seen'];
                    }
                }
            }
        }
        
        $analysis['unique_issues'] = array_values($issues_map);
        
        return $analysis;
    }
    
    /**
     * Read the tail of a log file
     *
     * @param string $file_path Path to log file
     * @param int $lines Number of lines to read
     * @return array Array of lines
     */
    private function read_log_tail($file_path, $lines = 1000) {
        $handle = @fopen($file_path, 'r');
        if (!$handle) {
            return [];
        }
        
        $line_array = [];
        $pos = -1;
        $eof = false;
        
        while (count($line_array) < $lines) {
            $char = '';
            while ($char !== "\n") {
                if (fseek($handle, $pos, SEEK_END) == -1) {
                    $eof = true;
                    break;
                }
                $char = fgetc($handle);
                $pos--;
            }
            
            if ($eof) {
                rewind($handle);
            }
            
            $line = fgets($handle);
            if (!empty(trim($line))) {
                $line_array[] = trim($line);
            }
            
            if ($eof) {
                break;
            }
        }
        
        fclose($handle);
        
        return array_reverse($line_array);
    }
    
    /**
     * Detect error type from log line
     *
     * @param string $line Log line
     * @return string|null Error type or null
     */
    private function detect_error_type($line) {
        // PHP error patterns
        if (preg_match('/\b(Fatal error|PHP Fatal error)\b/i', $line)) {
            return 'FATAL';
        }
        if (preg_match('/\b(PHP Warning|Warning)\b/i', $line)) {
            return 'WARNING';
        }
        if (preg_match('/\b(PHP Notice|Notice)\b/i', $line)) {
            return 'NOTICE';
        }
        if (preg_match('/\b(Deprecated|PHP Deprecated)\b/i', $line)) {
            return 'DEPRECATED';
        }
        if (preg_match('/\b(Error|PHP Error|WordPress Error)\b/i', $line)) {
            return 'ERROR';
        }
        
        // WordPress database errors
        if (preg_match('/\b(WordPress database error)\b/i', $line)) {
            return 'ERROR';
        }
        
        return null;
    }
    
    /**
     * Parse a log entry into structured data
     *
     * @param string $line Log line
     * @param string $error_type Error type
     * @return array|null Parsed issue or null
     */
    private function parse_log_entry($line, $error_type) {
        $issue = [
            'type' => $error_type,
            'message' => '',
            'file' => null,
            'line_number' => null,
            'component' => null,
            'component_type' => null, // 'plugin', 'theme', 'core', 'unknown'
            'first_seen' => date('Y-m-d H:i:s'),
            'last_seen' => date('Y-m-d H:i:s'),
            'occurrences' => 1,
            'raw_line' => substr($line, 0, 500), // Limit for storage
        ];
        
        // Extract timestamp if present
        if (preg_match('/^\[(\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2})\]/', $line, $matches)) {
            $issue['first_seen'] = $matches[1];
        }
        
        // Extract file path and line number
        if (preg_match('/in (.+?\.php)(?: on line |\()(\d+)\)?/', $line, $matches)) {
            $issue['file'] = $matches[1];
            $issue['line_number'] = (int)$matches[2];
            
            // Determine component
            $component_info = $this->identify_component_from_path($matches[1]);
            $issue['component'] = $component_info['name'];
            $issue['component_type'] = $component_info['type'];
        }
        
        // Extract error message
        if (preg_match('/(PHP (?:Fatal error|Warning|Notice|Deprecated|Error)|WordPress database error)[:\s]+(.+?)(?:\s+in\s+|\s+on line|\s*$)/i', $line, $matches)) {
            $issue['message'] = trim($matches[2]);
        } else {
            // Fallback: take the whole line minus timestamp
            $message = preg_replace('/^\[.*?\]\s*/', '', $line);
            $issue['message'] = substr($message, 0, 500);
        }
        
        return $issue;
    }
    
    /**
     * Identify component (plugin/theme) from file path
     *
     * @param string $file_path File path from error
     * @return array Component info
     */
    private function identify_component_from_path($file_path) {
        $component = [
            'name' => 'unknown',
            'type' => 'unknown',
        ];
        
        // Check for plugin
        if (preg_match('#/wp-content/plugins/([^/]+)#', $file_path, $matches)) {
            $component['name'] = $matches[1];
            $component['type'] = 'plugin';
            return $component;
        }
        
        // Check for theme
        if (preg_match('#/wp-content/themes/([^/]+)#', $file_path, $matches)) {
            $component['name'] = $matches[1];
            $component['type'] = 'theme';
            return $component;
        }
        
        // Check for WordPress core
        if (preg_match('#/wp-(?:admin|includes)/#', $file_path)) {
            $component['name'] = 'WordPress Core';
            $component['type'] = 'core';
            return $component;
        }
        
        return $component;
    }
    
    /**
     * Create unique signature for an issue
     *
     * @param array $issue Issue data
     * @return string Signature hash
     */
    private function create_issue_signature($issue) {
        // Create signature from type + message + file (without line number)
        $signature_parts = [
            $issue['type'],
            $issue['message'],
            $issue['file'] ?? 'unknown',
        ];
        
        return md5(implode('|', $signature_parts));
    }
    
    /**
     * Identify responsible components (plugins/themes)
     *
     * @param array $unique_issues Unique issues array
     * @param string $type 'plugin' or 'theme'
     * @return array Array of components with error counts
     */
    private function identify_responsible_components($unique_issues, $type) {
        $components = [];
        
        foreach ($unique_issues as $issue) {
            if ($issue['component_type'] === $type && $issue['component'] !== 'unknown') {
                $component_name = $issue['component'];
                
                if (!isset($components[$component_name])) {
                    $components[$component_name] = [
                        'name' => $component_name,
                        'type' => $type,
                        'error_count' => 0,
                        'fatal_count' => 0,
                        'warning_count' => 0,
                        'total_occurrences' => 0,
                    ];
                }
                
                $components[$component_name]['error_count']++;
                $components[$component_name]['total_occurrences'] += $issue['occurrences'];
                
                if ($issue['type'] === 'FATAL') {
                    $components[$component_name]['fatal_count']++;
                } elseif ($issue['type'] === 'WARNING') {
                    $components[$component_name]['warning_count']++;
                }
            }
        }
        
        // Sort by total occurrences
        uasort($components, function($a, $b) {
            return $b['total_occurrences'] - $a['total_occurrences'];
        });
        
        return array_values($components);
    }
    
    /**
     * Calculate operational risk level
     *
     * @param array $results Analysis results
     * @return string Risk level: low, medium, high, critical
     */
    private function calculate_operational_risk($results) {
        $risk_score = 0;
        
        // Fatal errors are critical
        foreach ($results['log_files'] as $log_file) {
            if ($log_file['fatal_count'] > 0) {
                $risk_score += $log_file['fatal_count'] * 10;
            }
            
            // Many errors indicate problems
            if ($log_file['error_count'] > 100) {
                $risk_score += 20;
            } elseif ($log_file['error_count'] > 20) {
                $risk_score += 10;
            }
            
            // Large log files indicate ongoing issues
            if ($log_file['growth_risk'] === 'critical') {
                $risk_score += 15;
            } elseif ($log_file['growth_risk'] === 'high') {
                $risk_score += 10;
            }
        }
        
        // Determine risk level
        if ($risk_score >= 50) {
            return 'critical';
        } elseif ($risk_score >= 30) {
            return 'high';
        } elseif ($risk_score >= 10) {
            return 'medium';
        } else {
            return 'low';
        }
    }
    
    /**
     * TASK 4: Determine if issue appears to still be happening (recency check)
     * 
     * @param string $last_seen Last seen timestamp
     * @return array Recency status
     */
    private function assess_issue_recency($last_seen) {
        $now = time();
        $last_seen_ts = strtotime($last_seen);
        
        if (!$last_seen_ts) {
            return ['status' => 'unknown', 'label' => 'Unknown timeframe'];
        }
        
        $age_hours = ($now - $last_seen_ts) / 3600;
        
        if ($age_hours < 1) {
            return ['status' => 'active', 'label' => 'Last seen: < 1 hour ago', 'confidence' => 'high'];
        } elseif ($age_hours < 24) {
            return ['status' => 'recent', 'label' => 'Last seen: < 24 hours ago', 'confidence' => 'high'];
        } elseif ($age_hours < 168) { // 7 days
            return ['status' => 'recent', 'label' => 'Last seen: within 7 days', 'confidence' => 'medium'];
        } elseif ($age_hours < 720) { // 30 days
            return ['status' => 'historical', 'label' => 'Last seen: within 30 days', 'confidence' => 'medium'];
        } else {
            return ['status' => 'historical', 'label' => 'Last seen: > 30 days ago', 'confidence' => 'low'];
        }
    }
    
    /**
     * TASK 4: Calculate severity score for an issue based on type and frequency
     * 
     * @param array $issue Issue data
     * @return string Severity level: critical, high, medium, low
     */
    private function calculate_issue_severity($issue) {
        $type = $issue['type'] ?? 'UNKNOWN';
        $occurrences = $issue['occurrences'] ?? 0;
        
        // Fatal errors are always critical
        if ($type === 'FATAL') {
            return 'critical';
        }
        
        // High occurrence errors
        if ($type === 'ERROR' && $occurrences > 100) {
            return 'high';
        }
        
        if ($type === 'ERROR' && $occurrences > 20) {
            return 'medium';
        }
        
        if ($type === 'ERROR') {
            return 'medium';
        }
        
        // Warnings
        if ($type === 'WARNING' && $occurrences > 500) {
            return 'medium';
        }
        
        if ($type === 'WARNING') {
            return 'low';
        }
        
        // Everything else
        return 'low';
    }
    
    /**
     * Generate recommendations based on analysis
     *
     * @param array $results Analysis results
     * @return array Array of recommendations
     */
    private function generate_recommendations($results) {
        $recommendations = [];
        
        // Large log files
        foreach ($results['log_files'] as $log_file) {
            if ($log_file['file_size_mb'] > 50) {
                $recommendations[] = [
                    'priority' => 'high',
                    'category' => 'Log Management',
                    'issue' => "Large log file: {$log_file['file_name']} ({$log_file['file_size_mb']} MB)",
                    'action' => 'Archive or rotate log files, consider log rotation plugin',
                ];
            }
        }
        
        // Fatal errors
        $fatal_components = [];
        foreach ($results['responsible_plugins'] as $plugin) {
            if ($plugin['fatal_count'] > 0) {
                $fatal_components[] = $plugin['name'];
            }
        }
        foreach ($results['responsible_themes'] as $theme) {
            if ($theme['fatal_count'] > 0) {
                $fatal_components[] = $theme['name'];
            }
        }
        
        if (!empty($fatal_components)) {
            $recommendations[] = [
                'priority' => 'critical',
                'category' => 'Fatal Errors',
                'issue' => 'Fatal PHP errors detected',
                'action' => 'Review and fix fatal errors in: ' . implode(', ', $fatal_components),
            ];
        }
        
        // High error rate plugins
        foreach ($results['responsible_plugins'] as $plugin) {
            if ($plugin['total_occurrences'] > 50) {
                $recommendations[] = [
                    'priority' => 'medium',
                    'category' => 'Plugin Issues',
                    'issue' => "Plugin '{$plugin['name']}' has {$plugin['total_occurrences']} logged errors",
                    'action' => 'Update plugin, contact developer, or consider alternative',
                ];
            }
        }
        
        // Deprecated warnings (PHP version compatibility)
        $total_deprecated = array_sum(array_column($results['log_files'], 'deprecated_count'));
        if ($total_deprecated > 20) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'PHP Compatibility',
                'issue' => "{$total_deprecated} deprecated function warnings",
                'action' => 'Update plugins/themes for current PHP version compatibility',
            ];
        }
        
        // Log retention
        if (count($results['log_files']) > 0) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'Log Management',
                'issue' => 'Log retention policy',
                'action' => 'Implement log rotation and archival strategy',
            ];
        }
        
        return $recommendations;
    }
    
    /**
     * Create summary of log analysis
     *
     * @param array $results Analysis results
     * @return array Summary data
     */
    private function create_summary($results) {
        return [
            'total_log_files' => count($results['log_files']),
            'total_log_size_mb' => round(array_sum(array_column($results['log_files'], 'file_size_mb')), 2),
            'total_errors' => $results['total_errors'],
            'total_warnings' => $results['total_warnings'],
            'unique_issues_count' => count($results['unique_issues']),
            'plugins_with_errors' => count($results['responsible_plugins']),
            'themes_with_errors' => count($results['responsible_themes']),
            'operational_risk' => $results['operational_risk'],
            'critical_issues' => count(array_filter($results['top_recurring_errors'], function($issue) {
                return $issue['type'] === 'FATAL';
            })),
        ];
    }
}
