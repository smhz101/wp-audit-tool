<?php
/**
 * Resilient Meta Key Analyzer
 *
 * Multi-phase, time-budgeted, resumable meta key analysis for large datasets.
 * Handles millions of meta rows without timeouts by using cursor-based batching.
 *
 * @package Ultimate_WP_Audit_Tool
 * @since 2.0.0
 */

class UWPAT_Meta_Analyzer_Resilient {
    
    /**
     * WordPress database object
     */
    private $wpdb;
    
    /**
     * Configuration
     */
    private $config;
    
    /**
     * Time budget per execution (seconds)
     */
    private $time_budget = 3.5;
    
    /**
     * Batch size for cursor queries
     */
    private $batch_size = 50000;
    
    /**
     * Sample size for size estimation
     */
    private $sample_size = 1000;
    
    /**
     * Constructor
     */
    public function __construct($config = []) {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->config = array_merge([
            'max_keys_to_analyze' => 100,
            'max_keys_deep_scan' => 20,
            'sample_size_per_key' => 1000,
            'batch_size' => 50000,
        ], $config);
        
        $this->batch_size = $this->config['batch_size'];
        $this->sample_size = $this->config['sample_size_per_key'];
    }
    
    /**
     * Analyze meta keys with resumable state
     *
     * @param array $state Current analysis state
     * @return array Analysis results with continue flag
     */
    public function analyze_with_state($state = []) {
        $start_time = microtime(true);
        
        // Initialize state if empty
        if (empty($state)) {
            $state = [
                'phase' => 'init',
                'meta_types' => ['postmeta', 'usermeta', 'commentmeta'],
                'current_type_index' => 0,
                'phase_a_complete' => false,
                'phase_b_complete' => false,
                'phase_c_complete' => false,
                'results' => [],
            ];
        }
        
        $continue = false;
        
        // Execute current phase
        switch ($state['phase']) {
            case 'init':
                $state = $this->phase_init($state);
                $continue = true;
                break;
                
            case 'phase_a':
                $result = $this->phase_a_top_keys_by_count($state, $start_time);
                $state = $result['state'];
                $continue = $result['continue'];
                break;
                
            case 'phase_b':
                $result = $this->phase_b_size_estimation($state, $start_time);
                $state = $result['state'];
                $continue = $result['continue'];
                break;
                
            case 'phase_c':
                $result = $this->phase_c_deep_scan($state, $start_time);
                $state = $result['state'];
                $continue = $result['continue'];
                break;
                
            case 'complete':
                $continue = false;
                break;
        }
        
        return [
            'state' => $state,
            'continue' => $continue,
            'results' => $state['results'] ?? [],
        ];
    }
    
    /**
     * Phase Init: Prepare state
     */
    private function phase_init($state) {
        foreach ($state['meta_types'] as $type) {
            $state['results'][$type] = [
                'total_rows' => 0,
                'unique_keys' => 0,
                'top_keys_by_count' => [],
                'top_keys_by_size' => [],
                'worst_offenders' => [],
                'suspected_sources' => [],
            ];
        }
        
        $state['phase'] = 'phase_a';
        $state['current_type_index'] = 0;
        
        return $state;
    }
    
    /**
     * Phase A: Top keys by count using batched scanning
     *
     * Avoids giant GROUP BY by scanning in chunks and aggregating
     */
    private function phase_a_top_keys_by_count($state, $start_time) {
        $type_index = $state['current_type_index'];
        $meta_type = $state['meta_types'][$type_index];
        $table = $this->wpdb->{$meta_type};
        
        // Initialize phase A state for this type if needed
        if (!isset($state['phase_a_cursor'])) {
            $state['phase_a_cursor'] = 0;
            $state['phase_a_aggregates'] = [];
            
            // Get total rows
            $total = $this->wpdb->get_var("SELECT COUNT(*) FROM {$table}");
            $state['results'][$meta_type]['total_rows'] = (int) $total;
        }
        
        $cursor = $state['phase_a_cursor'];
        $aggregates = $state['phase_a_aggregates'];
        
        // Scan a batch by meta_id cursor (cheap, deterministic, resumable)
        // We intentionally avoid a giant GROUP BY on huge tables, which can time out.
        $query = $this->wpdb->prepare(
            "SELECT meta_id, meta_key
             FROM {$table}
             WHERE meta_id > %d
             ORDER BY meta_id ASC
             LIMIT %d",
            $cursor,
            $this->batch_size
        );

        $rows = $this->wpdb->get_results($query, ARRAY_A);

        if (!empty($rows)) {
            $last_id = $cursor;
            foreach ($rows as $row) {
                $key = (string) $row['meta_key'];
                if ($key === '') {
                    $key = '(empty)';
                }
                if (!isset($aggregates[$key])) {
                    $aggregates[$key] = 0;
                }
                $aggregates[$key] += 1;
                $last_id = (int) $row['meta_id'];
            }

            $state['phase_a_cursor'] = $last_id;
            $state['phase_a_aggregates'] = $aggregates;

            // Check time budget
            if ((microtime(true) - $start_time) > $this->time_budget) {
                return ['state' => $state, 'continue' => true];
            }

            // Continue scanning within this request if we still have budget
            return ['state' => $state, 'continue' => true];
        }
        
        // Batch complete, finalize top keys
        arsort($aggregates);
        $top_keys = array_slice($aggregates, 0, $this->config['max_keys_to_analyze'], true);
        
        $formatted_keys = [];
        foreach ($top_keys as $key => $count) {
            $formatted_keys[] = [
                'meta_key' => $key,
                'count' => $count,
                'estimated_plugin' => $this->estimate_plugin_from_meta_key($key),
            ];
        }
        
        $state['results'][$meta_type]['top_keys_by_count'] = $formatted_keys;
        $state['results'][$meta_type]['unique_keys'] = count($aggregates);
        
        // Move to next type or phase B
        unset($state['phase_a_cursor']);
        unset($state['phase_a_aggregates']);
        
        $state['current_type_index']++;
        if ($state['current_type_index'] >= count($state['meta_types'])) {
            $state['phase'] = 'phase_b';
            $state['current_type_index'] = 0;
        }
        
        return ['state' => $state, 'continue' => true];
    }
    
    /**
     * Phase B: Size estimation by sampling
     */
    private function phase_b_size_estimation($state, $start_time) {
        $type_index = $state['current_type_index'];
        $meta_type = $state['meta_types'][$type_index];
        $table = $this->wpdb->{$meta_type};
        
        $top_keys = $state['results'][$meta_type]['top_keys_by_count'];
        
        if (!isset($state['phase_b_key_index'])) {
            $state['phase_b_key_index'] = 0;
        }
        
        $key_index = $state['phase_b_key_index'];
        
        // Process keys one at a time
        while ($key_index < count($top_keys)) {
            $key_data = $top_keys[$key_index];
            $meta_key = $key_data['meta_key'];
            
            // Sample rows for this key (avoid ORDER BY RAND(), which is extremely expensive at scale)
            // We take a deterministic sample from the newest rows for the key.
            $sample_query = $this->wpdb->prepare(
                "SELECT LENGTH(meta_value) as size
                 FROM {$table}
                 WHERE meta_key = %s
                 ORDER BY meta_id DESC
                 LIMIT %d",
                $meta_key,
                $this->sample_size
            );
            
            $samples = $this->wpdb->get_col($sample_query);
            
            if (!empty($samples)) {
                $avg_size = array_sum($samples) / count($samples);
                $total_estimated_size = $avg_size * $key_data['count'];
                
                $top_keys[$key_index]['avg_size_bytes'] = round($avg_size, 0);
                $top_keys[$key_index]['estimated_total_size_mb'] = round($total_estimated_size / 1024 / 1024, 2);
            }
            
            $key_index++;
            
            // Check time budget
            if ((microtime(true) - $start_time) > $this->time_budget) {
                $state['phase_b_key_index'] = $key_index;
                $state['results'][$meta_type]['top_keys_by_count'] = $top_keys;
                return ['state' => $state, 'continue' => true];
            }
        }
        
        // Sort by estimated size
        $by_size = $top_keys;
        usort($by_size, function($a, $b) {
            return ($b['estimated_total_size_mb'] ?? 0) <=> ($a['estimated_total_size_mb'] ?? 0);
        });
        
        $state['results'][$meta_type]['top_keys_by_count'] = $top_keys;
        $state['results'][$meta_type]['top_keys_by_size'] = array_slice($by_size, 0, 20);
        
        // Move to next type or phase C
        unset($state['phase_b_key_index']);
        
        $state['current_type_index']++;
        if ($state['current_type_index'] >= count($state['meta_types'])) {
            $state['phase'] = 'phase_c';
            $state['current_type_index'] = 0;
        }
        
        return ['state' => $state, 'continue' => true];
    }
    
    /**
     * Phase C: Deep scan of worst offenders
     */
    private function phase_c_deep_scan($state, $start_time) {
        $type_index = $state['current_type_index'];
        $meta_type = $state['meta_types'][$type_index];
        $table = $this->wpdb->{$meta_type};
        
        $top_by_size = $state['results'][$meta_type]['top_keys_by_size'];
        $worst_keys = array_slice($top_by_size, 0, $this->config['max_keys_deep_scan']);
        
        if (!isset($state['phase_c_key_index'])) {
            $state['phase_c_key_index'] = 0;
            $state['phase_c_results'] = [];
        }
        
        $key_index = $state['phase_c_key_index'];
        $deep_scan_results = $state['phase_c_results'];
        
        // Deep scan each worst key
        while ($key_index < count($worst_keys)) {
            $key_data = $worst_keys[$key_index];
            $meta_key = $key_data['meta_key'];
            
            // Get largest values
            $largest = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT meta_id, LENGTH(meta_value) as size, 
                SUBSTRING(meta_value, 1, 100) as preview
                FROM {$table}
                WHERE meta_key = %s
                ORDER BY size DESC
                LIMIT 5",
                $meta_key
            ), ARRAY_A);
            
            // Detect serialized/JSON patterns
            $sample_value = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT meta_value FROM {$table} WHERE meta_key = %s LIMIT 1",
                $meta_key
            ));
            
            $pattern_type = 'text';
            if (@unserialize($sample_value) !== false) {
                $pattern_type = 'serialized';
            } elseif (@json_decode($sample_value) !== null) {
                $pattern_type = 'json';
            }
            
            $deep_scan_results[] = [
                'meta_key' => $meta_key,
                'count' => $key_data['count'],
                'estimated_total_size_mb' => $key_data['estimated_total_size_mb'],
                'avg_size_bytes' => $key_data['avg_size_bytes'],
                'pattern_type' => $pattern_type,
                'largest_examples' => $largest,
                'estimated_plugin' => $key_data['estimated_plugin'],
            ];
            
            $key_index++;
            
            // Check time budget
            if ((microtime(true) - $start_time) > $this->time_budget) {
                $state['phase_c_key_index'] = $key_index;
                $state['phase_c_results'] = $deep_scan_results;
                return ['state' => $state, 'continue' => true];
            }
        }
        
        $state['results'][$meta_type]['worst_offenders'] = $deep_scan_results;
        
        // Move to next type or complete
        unset($state['phase_c_key_index']);
        unset($state['phase_c_results']);
        
        $state['current_type_index']++;
        if ($state['current_type_index'] >= count($state['meta_types'])) {
            $state['phase'] = 'complete';
        }
        
        return ['state' => $state, 'continue' => ($state['phase'] !== 'complete')];
    }
    
    /**
     * Estimate plugin from meta key pattern
     */
    private function estimate_plugin_from_meta_key($meta_key) {
        $patterns = [
            'yoast' => ['_yoast', 'wpseo_'],
            'acf' => ['_acf', 'acf_'],
            'elementor' => ['_elementor', 'elementor_'],
            'rank-math' => ['rank_math', '_rank_math'],
            'wp-rocket' => ['wp_rocket', '_wp_rocket'],
            'woocommerce' => ['_wc', '_product', '_sku', '_price', '_stock'],
            'gravityforms' => ['gform_', '_gform'],
            'wpml' => ['_wpml', 'wpml_'],
            'polylang' => ['_pll', 'pll_'],
            'jetpack' => ['_jetpack'],
            'wordfence' => ['wordfence'],
            'updraft' => ['updraft'],
            'w3tc' => ['w3tc_'],
        ];
        
        foreach ($patterns as $plugin => $needles) {
            foreach ($needles as $needle) {
                if (stripos($meta_key, $needle) !== false) {
                    return $plugin;
                }
            }
        }
        
        return 'unknown';
    }
}
