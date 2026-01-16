<?php
/**
 * Post Type Analyzer Class
 *
 * Analyzes registered post types and content structure
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Post_Type_Analyzer {
    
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
     * @return array Post type analysis results
     */
    public function analyze() {
        $results = [
            'post_types' => [],
            'core_post_types' => [],
            'custom_post_types' => [],
            'plugin_post_types' => [],
            'theme_post_types' => [],
            'statistics' => [],
            'issues' => [],
            'recommendations' => [],
        ];
        
        // Get all registered post types
        $registered_post_types = get_post_types(['public' => false], 'objects');
        $registered_post_types += get_post_types(['public' => true], 'objects');
        
        // Core post types for reference
        $core_types = ['post', 'page', 'attachment', 'revision', 'nav_menu_item', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation'];
        
        foreach ($registered_post_types as $post_type_name => $post_type_object) {
            $analysis = $this->analyze_post_type($post_type_name, $post_type_object);
            
            $results['post_types'][$post_type_name] = $analysis;
            
            // Categorize post type
            if (in_array($post_type_name, $core_types)) {
                $results['core_post_types'][$post_type_name] = $analysis;
            } else {
                $results['custom_post_types'][$post_type_name] = $analysis;
                
                // Try to determine if it's from plugin or theme
                $source = $this->identify_post_type_source($post_type_name, $post_type_object);
                if ($source === 'plugin') {
                    $results['plugin_post_types'][$post_type_name] = $analysis;
                } elseif ($source === 'theme') {
                    $results['theme_post_types'][$post_type_name] = $analysis;
                }
            }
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
     * Analyze a single post type
     *
     * @param string $post_type_name Post type name
     * @param WP_Post_Type $post_type_object Post type object
     * @return array Analysis results
     */
    private function analyze_post_type($post_type_name, $post_type_object) {
        $analysis = [
            'name' => $post_type_name,
            'label' => $post_type_object->label ?? $post_type_name,
            'public' => $post_type_object->public ?? false,
            'hierarchical' => $post_type_object->hierarchical ?? false,
            'has_archive' => $post_type_object->has_archive ?? false,
            'supports' => $post_type_object->supports ?? [],
            'taxonomies' => get_object_taxonomies($post_type_name) ?? [],
            'post_count' => 0,
            'published_count' => 0,
            'draft_count' => 0,
            'trash_count' => 0,
            'meta_count' => 0,
            'avg_meta_per_post' => 0,
            'table_size_mb' => 0,
            'meta_table_size_mb' => 0,
            'status' => 'active',
            'health_score' => 100,
            'issues' => [],
        ];
        
        // Count posts by status
        $status_counts = $this->get_post_counts_by_status($post_type_name);
        $analysis['post_count'] = $status_counts['total'];
        $analysis['published_count'] = $status_counts['publish'] ?? 0;
        $analysis['draft_count'] = $status_counts['draft'] ?? 0;
        $analysis['trash_count'] = $status_counts['trash'] ?? 0;
        
        // Get meta counts
        $meta_stats = $this->get_meta_statistics($post_type_name);
        $analysis['meta_count'] = $meta_stats['total_meta'];
        $analysis['avg_meta_per_post'] = $meta_stats['avg_per_post'];
        $analysis['top_meta_keys'] = $meta_stats['top_keys'];
        
        // Estimate table size
        $analysis['table_size_mb'] = $this->estimate_post_type_size($post_type_name);
        
        // Determine status
        if ($analysis['post_count'] === 0) {
            $analysis['status'] = 'unused';
            $analysis['health_score'] -= 20;
            $analysis['issues'][] = 'No posts of this type exist';
        } elseif ($analysis['post_count'] < 5) {
            $analysis['status'] = 'low_usage';
            $analysis['health_score'] -= 10;
            $analysis['issues'][] = 'Very few posts of this type';
        }
        
        // Check for excessive meta
        if ($analysis['avg_meta_per_post'] > 50) {
            $analysis['health_score'] -= 20;
            $analysis['issues'][] = "Excessive meta usage: {$analysis['avg_meta_per_post']} avg per post";
        } elseif ($analysis['avg_meta_per_post'] > 30) {
            $analysis['health_score'] -= 10;
            $analysis['issues'][] = "High meta usage: {$analysis['avg_meta_per_post']} avg per post";
        }
        
        // Check trash ratio
        if ($analysis['post_count'] > 0) {
            $trash_ratio = ($analysis['trash_count'] / $analysis['post_count']) * 100;
            if ($trash_ratio > 20) {
                $analysis['health_score'] -= 15;
                $analysis['issues'][] = sprintf('High trash ratio: %.1f%%', $trash_ratio);
            }
        }
        
        return $analysis;
    }
    
    /**
     * Get post counts by status for a post type
     *
     * @param string $post_type Post type name
     * @return array Counts by status
     */
    private function get_post_counts_by_status($post_type) {
        $counts = wp_count_posts($post_type);
        
        if (!$counts) {
            return ['total' => 0];
        }
        
        $result = ['total' => 0];
        
        foreach ($counts as $status => $count) {
            $result[$status] = $count;
            $result['total'] += $count;
        }
        
        return $result;
    }
    
    /**
     * Get meta statistics for a post type
     *
     * @param string $post_type Post type name
     * @return array Meta statistics
     */
    private function get_meta_statistics($post_type) {
        $stats = [
            'total_meta' => 0,
            'avg_per_post' => 0,
            'top_keys' => [],
        ];
        
        // Get total meta count for this post type
        $sql = $this->wpdb->prepare("
            SELECT COUNT(*) as total_meta,
                   COUNT(DISTINCT pm.post_id) as post_count
            FROM {$this->wpdb->postmeta} pm
            INNER JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = %s
        ", $post_type);
        
        $result = $this->wpdb->get_row($sql);
        
        if ($result) {
            $stats['total_meta'] = (int)$result->total_meta;
            if ($result->post_count > 0) {
                $stats['avg_per_post'] = round($stats['total_meta'] / $result->post_count, 1);
            }
        }
        
        // Get top meta keys
        $sql = $this->wpdb->prepare("
            SELECT pm.meta_key, COUNT(*) as count
            FROM {$this->wpdb->postmeta} pm
            INNER JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.post_type = %s
            GROUP BY pm.meta_key
            ORDER BY count DESC
            LIMIT 10
        ", $post_type);
        
        $top_keys = $this->wpdb->get_results($sql);
        
        if ($top_keys) {
            foreach ($top_keys as $key_data) {
                $stats['top_keys'][] = [
                    'key' => $key_data->meta_key,
                    'count' => (int)$key_data->count,
                ];
            }
        }
        
        return $stats;
    }
    
    /**
     * Estimate table size for a post type
     *
     * @param string $post_type Post type name
     * @return float Size in MB
     */
    private function estimate_post_type_size($post_type) {
        // Get total size of post content
        $sql = $this->wpdb->prepare("
            SELECT 
                SUM(LENGTH(post_title)) + 
                SUM(LENGTH(post_content)) + 
                SUM(LENGTH(post_excerpt)) as total_size
            FROM {$this->wpdb->posts}
            WHERE post_type = %s
        ", $post_type);
        
        $result = $this->wpdb->get_var($sql);
        
        $size_mb = $result ? round($result / 1024 / 1024, 2) : 0;
        
        return $size_mb;
    }
    
    /**
     * Identify the source of a post type (plugin/theme/unknown)
     *
     * @param string $post_type_name Post type name
     * @param WP_Post_Type $post_type_object Post type object
     * @return string 'plugin', 'theme', or 'unknown'
     */
    private function identify_post_type_source($post_type_name, $post_type_object) {
        // Try to trace back through registered hooks
        // This is best-effort as WordPress doesn't track post type registration source
        
        // Check if registered by known plugins (heuristic approach)
        $active_plugins = get_option('active_plugins', []);
        
        // Common patterns
        $patterns = [
            'woocommerce' => ['product', 'shop_order', 'shop_coupon', 'product_variation'],
            'elementor' => ['elementor_library'],
            'wpforms' => ['wpforms'],
            'contact-form-7' => ['wpcf7_contact_form'],
            'advanced-custom-fields' => ['acf-field-group', 'acf-field'],
            'yoast-seo' => ['yoast_indexable'],
        ];
        
        foreach ($patterns as $plugin => $types) {
            if (in_array($post_type_name, $types)) {
                return 'plugin';
            }
        }
        
        // Check if current theme defines it
        // (This is also heuristic - checking if theme files mention the post type)
        $theme = wp_get_theme();
        if ($theme && $post_type_object) {
            // If the post type name matches theme slug pattern, likely from theme
            if (strpos($post_type_name, get_template()) !== false) {
                return 'theme';
            }
        }
        
        // Default to plugin if custom (most custom post types are from plugins)
        return 'plugin';
    }
    
    /**
     * Calculate overall statistics
     *
     * @param array $results Results array
     * @return array Statistics
     */
    private function calculate_statistics($results) {
        $total_posts = 0;
        $total_meta = 0;
        $total_size_mb = 0;
        $avg_health_score = 0;
        
        foreach ($results['post_types'] as $analysis) {
            $total_posts += $analysis['post_count'];
            $total_meta += $analysis['meta_count'];
            $total_size_mb += $analysis['table_size_mb'];
            $avg_health_score += $analysis['health_score'];
        }
        
        $post_type_count = count($results['post_types']);
        
        return [
            'total_post_types' => $post_type_count,
            'core_post_types_count' => count($results['core_post_types']),
            'custom_post_types_count' => count($results['custom_post_types']),
            'plugin_post_types_count' => count($results['plugin_post_types']),
            'theme_post_types_count' => count($results['theme_post_types']),
            'total_posts' => $total_posts,
            'total_meta_rows' => $total_meta,
            'total_size_mb' => round($total_size_mb, 2),
            'avg_health_score' => $post_type_count > 0 ? round($avg_health_score / $post_type_count, 1) : 0,
        ];
    }
    
    /**
     * Identify issues across post types
     *
     * @param array $results Results array
     * @return array Issues found
     */
    private function identify_issues($results) {
        $issues = [];
        
        // Find unused post types
        $unused = [];
        foreach ($results['custom_post_types'] as $name => $data) {
            if ($data['status'] === 'unused') {
                $unused[] = $name;
            }
        }
        
        if (!empty($unused)) {
            $issues[] = [
                'severity' => 'medium',
                'category' => 'Unused Post Types',
                'description' => count($unused) . ' custom post types have no posts',
                'affected' => $unused,
            ];
        }
        
        // Find post types with excessive meta
        $excessive_meta = [];
        foreach ($results['post_types'] as $name => $data) {
            if ($data['avg_meta_per_post'] > 50) {
                $excessive_meta[] = [
                    'name' => $name,
                    'avg_meta' => $data['avg_meta_per_post'],
                ];
            }
        }
        
        if (!empty($excessive_meta)) {
            $issues[] = [
                'severity' => 'medium',
                'category' => 'Excessive Metadata',
                'description' => count($excessive_meta) . ' post types have excessive meta per post',
                'affected' => array_column($excessive_meta, 'name'),
            ];
        }
        
        // Find post types with high trash ratio
        $high_trash = [];
        foreach ($results['post_types'] as $name => $data) {
            if ($data['post_count'] > 0) {
                $trash_ratio = ($data['trash_count'] / $data['post_count']) * 100;
                if ($trash_ratio > 20) {
                    $high_trash[] = [
                        'name' => $name,
                        'trash_ratio' => round($trash_ratio, 1),
                    ];
                }
            }
        }
        
        if (!empty($high_trash)) {
            $issues[] = [
                'severity' => 'low',
                'category' => 'High Trash Content',
                'description' => count($high_trash) . ' post types have >20% trashed content',
                'affected' => array_column($high_trash, 'name'),
            ];
        }
        
        return $issues;
    }
    
    /**
     * Generate recommendations
     *
     * @param array $results Results array
     * @return array Recommendations
     */
    private function generate_recommendations($results) {
        $recommendations = [];
        
        // Unused post types
        $unused_count = 0;
        foreach ($results['custom_post_types'] as $data) {
            if ($data['status'] === 'unused') {
                $unused_count++;
            }
        }
        
        if ($unused_count > 0) {
            $recommendations[] = [
                'priority' => 'medium',
                'category' => 'Post Type Cleanup',
                'issue' => "{$unused_count} unused custom post types",
                'action' => 'Consider removing plugins/themes that register unused post types',
                'impact' => 'Improved database performance and reduced query overhead',
            ];
        }
        
        // Excessive meta
        foreach ($results['post_types'] as $name => $data) {
            if ($data['avg_meta_per_post'] > 50) {
                $recommendations[] = [
                    'priority' => 'medium',
                    'category' => 'Meta Optimization',
                    'issue' => "Post type '{$name}' has {$data['avg_meta_per_post']} avg meta per post",
                    'action' => 'Review meta usage, consolidate or remove unnecessary meta keys',
                    'impact' => 'Reduced database size and faster queries',
                ];
            }
        }
        
        // Trash cleanup
        foreach ($results['post_types'] as $name => $data) {
            if ($data['trash_count'] > 50) {
                $recommendations[] = [
                    'priority' => 'low',
                    'category' => 'Content Cleanup',
                    'issue' => "Post type '{$name}' has {$data['trash_count']} trashed items",
                    'action' => 'Permanently delete old trashed items',
                    'impact' => 'Reduced database bloat',
                ];
            }
        }
        
        // Too many custom post types
        if (count($results['custom_post_types']) > 20) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'Architecture',
                'issue' => count($results['custom_post_types']) . ' custom post types registered',
                'action' => 'Consider consolidating post types or reviewing plugin needs',
                'impact' => 'Simplified content structure',
            ];
        }
        
        return $recommendations;
    }
}
