<?php
/**
 * Hooks Analyzer Class
 *
 * Analyzes registered WordPress actions and filters for performance insights
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Hooks_Analyzer {
    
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
     * Main analysis method
     *
     * @return array Hooks analysis results
     */
    public function analyze() {
        global $wp_filter;
        
        $results = [
            'total_hooks' => 0,
            'total_actions' => 0,
            'total_filters' => 0,
            'total_callbacks' => 0,
            'core_hooks' => [],
            'custom_hooks' => [],
            'plugin_hooks' => [],
            'theme_hooks' => [],
            'hook_density' => [],
            'heavy_hooks' => [],
            'performance_risks' => [],
            'statistics' => [],
            'recommendations' => [],
        ];
        
        // Analyze all registered hooks
        if (empty($wp_filter)) {
            $results['statistics']['note'] = 'No hooks registered yet (analysis ran too early)';
            return $results;
        }
        
        $results['total_hooks'] = count($wp_filter);
        
        // Analyze each hook
        foreach ($wp_filter as $hook_name => $hook) {
            $hook_analysis = $this->analyze_hook($hook_name, $hook);
            
            $results['total_callbacks'] += $hook_analysis['callback_count'];
            
            // Categorize hook
            if ($this->is_core_hook($hook_name)) {
                $results['core_hooks'][] = $hook_analysis;
            } else {
                $results['custom_hooks'][] = $hook_analysis;
                
                // Identify source
                $source = $this->identify_hook_source($hook_analysis);
                if ($source === 'plugin') {
                    $results['plugin_hooks'][] = $hook_analysis;
                } elseif ($source === 'theme') {
                    $results['theme_hooks'][] = $hook_analysis;
                }
            }
            
            // Identify heavy hooks (many callbacks)
            if ($hook_analysis['callback_count'] > 10) {
                $results['heavy_hooks'][] = $hook_analysis;
            }
        }
        
        // Sort heavy hooks by callback count
        usort($results['heavy_hooks'], function($a, $b) {
            return $b['callback_count'] - $a['callback_count'];
        });
        
        // Keep top 20 heavy hooks
        $results['heavy_hooks'] = array_slice($results['heavy_hooks'], 0, 20);
        
        // Analyze hook density on key WordPress actions
        $results['hook_density'] = $this->analyze_key_hook_density();
        
        // Identify performance risks
        $results['performance_risks'] = $this->identify_performance_risks($results);
        
        // Calculate statistics
        $results['statistics'] = $this->calculate_statistics($results);
        
        // Generate recommendations
        $results['recommendations'] = $this->generate_recommendations($results);
        
        return $results;
    }
    
    /**
     * Analyze a single hook
     *
     * @param string $hook_name Hook name
     * @param WP_Hook $hook Hook object
     * @return array Hook analysis
     */
    private function analyze_hook($hook_name, $hook) {
        $analysis = [
            'name' => $hook_name,
            'callback_count' => 0,
            'callbacks' => [],
            'priorities' => [],
            'type' => $this->determine_hook_type($hook_name),
        ];
        
        // Get callbacks
        if (method_exists($hook, 'callbacks') || isset($hook->callbacks)) {
            $callbacks = $hook->callbacks ?? [];
            
            foreach ($callbacks as $priority => $callbacks_at_priority) {
                $analysis['priorities'][] = $priority;
                
                foreach ($callbacks_at_priority as $callback_data) {
                    $analysis['callback_count']++;
                    
                    $callback_info = $this->extract_callback_info($callback_data);
                    if ($callback_info) {
                        $analysis['callbacks'][] = $callback_info;
                    }
                }
            }
        }
        
        return $analysis;
    }
    
    /**
     * Extract information about a callback
     *
     * @param array $callback_data Callback data from WP_Hook
     * @return array|null Callback information
     */
    private function extract_callback_info($callback_data) {
        $function = $callback_data['function'] ?? null;
        
        if (!$function) {
            return null;
        }
        
        $info = [
            'name' => 'unknown',
            'type' => 'function',
            'source' => 'unknown',
            'source_type' => 'unknown', // 'plugin', 'theme', 'core', 'unknown'
            'file' => null,
            'line' => null,
        ];
        
        // Determine callback type and extract details
        if (is_string($function)) {
            // Simple function callback
            $info['name'] = $function;
            $info['type'] = 'function';
            
            // Try to get function location
            if (function_exists($function)) {
                $reflection = new ReflectionFunction($function);
                $info['file'] = $reflection->getFileName();
                $info['line'] = $reflection->getStartLine();
            }
        } elseif (is_array($function) && count($function) === 2) {
            // Class method callback
            list($class, $method) = $function;
            
            if (is_object($class)) {
                $info['name'] = get_class($class) . '::' . $method;
                $info['type'] = 'method';
                
                try {
                    $reflection = new ReflectionMethod($class, $method);
                    $info['file'] = $reflection->getFileName();
                    $info['line'] = $reflection->getStartLine();
                } catch (ReflectionException $e) {
                    // Method not found
                }
            } else {
                $info['name'] = $class . '::' . $method;
                $info['type'] = 'static_method';
                
                try {
                    $reflection = new ReflectionMethod($class, $method);
                    $info['file'] = $reflection->getFileName();
                    $info['line'] = $reflection->getStartLine();
                } catch (ReflectionException $e) {
                    // Method not found
                }
            }
        } elseif (is_object($function) && ($function instanceof Closure)) {
            $info['name'] = 'Closure';
            $info['type'] = 'closure';
            
            try {
                $reflection = new ReflectionFunction($function);
                $info['file'] = $reflection->getFileName();
                $info['line'] = $reflection->getStartLine();
            } catch (ReflectionException $e) {
                // Unable to reflect
            }
        }
        
        // Determine source from file path
        if ($info['file']) {
            $source_info = $this->identify_source_from_file($info['file']);
            $info['source'] = $source_info['name'];
            $info['source_type'] = $source_info['type'];
        }
        
        return $info;
    }
    
    /**
     * Identify source component from file path
     *
     * @param string $file File path
     * @return array Source information
     */
    private function identify_source_from_file($file) {
        $source = [
            'name' => 'unknown',
            'type' => 'unknown',
        ];
        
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
        
        // Check for WordPress core
        if (preg_match('#/wp-(?:admin|includes)/#', $file)) {
            $source['name'] = 'WordPress Core';
            $source['type'] = 'core';
            return $source;
        }
        
        return $source;
    }
    
    /**
     * Determine if a hook is a core WordPress hook
     *
     * @param string $hook_name Hook name
     * @return bool True if core hook
     */
    private function is_core_hook($hook_name) {
        // Common core hooks
        $core_hooks = [
            'init', 'admin_init', 'wp_loaded', 'wp_head', 'wp_footer',
            'admin_head', 'admin_footer', 'the_content', 'the_title',
            'template_redirect', 'wp_enqueue_scripts', 'admin_enqueue_scripts',
            'save_post', 'publish_post', 'transition_post_status',
            'wp_insert_post', 'delete_post', 'pre_get_posts',
            'loop_start', 'loop_end', 'wp_ajax_', 'admin_menu',
            'widgets_init', 'after_setup_theme', 'wp_print_styles',
            'wp_print_scripts', 'sanitize_', 'pre_', 'post_',
        ];
        
        foreach ($core_hooks as $core_hook) {
            if ($hook_name === $core_hook || strpos($hook_name, $core_hook) === 0) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Determine hook type (action or filter)
     *
     * @param string $hook_name Hook name
     * @return string 'action' or 'filter'
     */
    private function determine_hook_type($hook_name) {
        // Common filter patterns
        $filter_patterns = ['the_', 'get_', 'pre_', 'post_', '_content', '_title', '_meta', 'sanitize_', 'wp_mail_'];
        
        foreach ($filter_patterns as $pattern) {
            if (strpos($hook_name, $pattern) !== false) {
                return 'filter';
            }
        }
        
        // Default to action
        return 'action';
    }
    
    /**
     * Identify the source of a hook (plugin/theme/core)
     *
     * @param array $hook_analysis Hook analysis data
     * @return string 'plugin', 'theme', 'core', or 'unknown'
     */
    private function identify_hook_source($hook_analysis) {
        $sources = array_column($hook_analysis['callbacks'], 'source_type');
        $source_counts = array_count_values($sources);
        
        // Return the most common source type
        if (!empty($source_counts)) {
            arsort($source_counts);
            return key($source_counts);
        }
        
        return 'unknown';
    }
    
    /**
     * Analyze hook density on key WordPress actions
     *
     * @return array Hook density analysis
     */
    private function analyze_key_hook_density() {
        global $wp_filter;
        
        $key_hooks = [
            'init' => 'WordPress initialization',
            'admin_init' => 'Admin initialization',
            'wp_loaded' => 'WordPress fully loaded',
            'wp_head' => 'Header output',
            'wp_footer' => 'Footer output',
            'admin_enqueue_scripts' => 'Admin scripts loading',
            'wp_enqueue_scripts' => 'Frontend scripts loading',
            'pre_get_posts' => 'Query modification',
            'the_content' => 'Content filtering',
        ];
        
        $density = [];
        
        foreach ($key_hooks as $hook_name => $description) {
            if (isset($wp_filter[$hook_name])) {
                $hook = $wp_filter[$hook_name];
                $callback_count = 0;
                
                if (isset($hook->callbacks)) {
                    foreach ($hook->callbacks as $priority => $callbacks) {
                        $callback_count += count($callbacks);
                    }
                }
                
                $density[] = [
                    'hook' => $hook_name,
                    'description' => $description,
                    'callbacks' => $callback_count,
                    'risk_level' => $this->assess_density_risk($callback_count),
                ];
            }
        }
        
        return $density;
    }
    
    /**
     * Assess risk level based on callback count
     *
     * @param int $count Callback count
     * @return string Risk level
     */
    private function assess_density_risk($count) {
        if ($count > 50) {
            return 'high';
        } elseif ($count > 25) {
            return 'medium';
        } elseif ($count > 10) {
            return 'low';
        }
        
        return 'normal';
    }
    
    /**
     * Identify performance risks
     *
     * @param array $results Analysis results
     * @return array Performance risks
     */
    private function identify_performance_risks($results) {
        $risks = [];
        
        // Check for hooks with excessive callbacks
        foreach ($results['heavy_hooks'] as $hook) {
            if ($hook['callback_count'] > 30) {
                $risks[] = [
                    'severity' => 'high',
                    'category' => 'Hook Overload',
                    'description' => "Hook '{$hook['name']}' has {$hook['callback_count']} callbacks",
                    'impact' => 'Potential performance degradation on hook execution',
                ];
            }
        }
        
        // Check hook density on critical actions
        foreach ($results['hook_density'] as $density) {
            if ($density['risk_level'] === 'high') {
                $risks[] = [
                    'severity' => 'medium',
                    'category' => 'Critical Hook Density',
                    'description' => "Critical hook '{$density['hook']}' has {$density['callbacks']} callbacks",
                    'impact' => 'May slow down page loads or admin performance',
                ];
            }
        }
        
        // Check for too many custom hooks
        if (count($results['custom_hooks']) > 200) {
            $risks[] = [
                'severity' => 'medium',
                'category' => 'Hook Proliferation',
                'description' => count($results['custom_hooks']) . ' custom hooks registered',
                'impact' => 'Increased memory usage and potential conflicts',
            ];
        }
        
        return $risks;
    }
    
    /**
     * Calculate statistics
     *
     * @param array $results Analysis results
     * @return array Statistics
     */
    private function calculate_statistics($results) {
        $plugin_callbacks = 0;
        $theme_callbacks = 0;
        $core_callbacks = 0;
        
        foreach (array_merge($results['core_hooks'], $results['custom_hooks']) as $hook) {
            foreach ($hook['callbacks'] as $callback) {
                switch ($callback['source_type']) {
                    case 'plugin':
                        $plugin_callbacks++;
                        break;
                    case 'theme':
                        $theme_callbacks++;
                        break;
                    case 'core':
                        $core_callbacks++;
                        break;
                }
            }
        }
        
        return [
            'total_hooks' => $results['total_hooks'],
            'core_hooks_count' => count($results['core_hooks']),
            'custom_hooks_count' => count($results['custom_hooks']),
            'plugin_hooks_count' => count($results['plugin_hooks']),
            'theme_hooks_count' => count($results['theme_hooks']),
            'total_callbacks' => $results['total_callbacks'],
            'plugin_callbacks' => $plugin_callbacks,
            'theme_callbacks' => $theme_callbacks,
            'core_callbacks' => $core_callbacks,
            'avg_callbacks_per_hook' => $results['total_hooks'] > 0 
                ? round($results['total_callbacks'] / $results['total_hooks'], 1) 
                : 0,
            'hooks_with_10plus_callbacks' => count($results['heavy_hooks']),
        ];
    }
    
    /**
     * Generate recommendations
     *
     * @param array $results Analysis results
     * @return array Recommendations
     */
    private function generate_recommendations($results) {
        $recommendations = [];
        
        // Heavy hooks
        if (count($results['heavy_hooks']) > 10) {
            $top_heavy = $results['heavy_hooks'][0];
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'Hook Optimization',
                'issue' => count($results['heavy_hooks']) . ' hooks have 10+ callbacks',
                'action' => "Review heavy hooks like '{$top_heavy['name']}' ({$top_heavy['callback_count']} callbacks)",
                'impact' => 'Reduced execution time and better performance',
            ];
        }
        
        // High density on critical hooks
        foreach ($results['hook_density'] as $density) {
            if ($density['risk_level'] === 'high') {
                $recommendations[] = [
                    'priority' => 'high',
                    'category' => 'Critical Hook Optimization',
                    'issue' => "Hook '{$density['hook']}' has {$density['callbacks']} callbacks",
                    'action' => 'Review and optimize callbacks on this critical hook',
                    'impact' => 'Improved page load time',
                ];
            }
        }
        
        // Too many plugin hooks
        $plugin_hook_count = count($results['plugin_hooks']);
        if ($plugin_hook_count > 150) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'Plugin Audit',
                'issue' => "{$plugin_hook_count} custom plugin hooks registered",
                'action' => 'Review installed plugins for hook efficiency',
                'impact' => 'Reduced memory footprint',
            ];
        }
        
        // Performance risks
        if (count($results['performance_risks']) > 5) {
            $recommendations[] = [
                'priority' => 'high',
                'category' => 'Performance Review',
                'issue' => count($results['performance_risks']) . ' performance risks identified',
                'action' => 'Review and address identified hook-related performance risks',
                'impact' => 'Significant performance improvement',
            ];
        }
        
        return $recommendations;
    }
}
