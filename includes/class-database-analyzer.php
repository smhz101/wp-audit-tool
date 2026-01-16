<?php
/**
 * Database Analyzer Class
 *
 * Performs deep forensic analysis of WordPress database tables,
 * identifies bloat, orphaned data, and growth patterns.
 *
 * @package WP_Audit_Tool
 * @since 1.0.0
 */

class WP_Audit_Database_Analyzer {
    
    /**
     * WordPress database object
     */
    private $wpdb;
    
    /**
     * Configuration array
     */
    private $config;
    
    /**
     * Analysis results
     */
    private $results = [];
    
    /**
     * Constructor
     *
     * @param array $config Configuration settings
     */
    public function __construct($config = []) {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->config = $config;
    }
    
    /**
     * Run complete database analysis
     *
     * @return array Analysis results
     */
    public function analyze() {
        $this->log_progress('Analyzing database structure...');
        
        $this->results = [
            'overview' => $this->get_database_overview(),
            'tables' => $this->analyze_all_tables(),
            'meta_keys' => $this->analyze_meta_keys(),
            'orphaned_data' => $this->detect_orphaned_data(),
            'revisions' => $this->analyze_revisions(),
            'autoload' => $this->analyze_autoload(),
            'transients' => $this->analyze_transients(),
            'growth_patterns' => $this->detect_growth_patterns(),
            'risk_assessment' => [],
        ];
        
        // Calculate risk levels
        $this->results['risk_assessment'] = $this->calculate_risk_levels();
        
        return $this->results;
    }
    
    /**
     * Get database overview (public for step-based execution)
     *
     * @return array Database statistics
     */
    public function get_database_overview() {
        $overview = [];
        
        // Get database name and size
        $db_name = DB_NAME;
        $overview['database_name'] = $db_name;
        
        // Total database size
        $size_query = $this->wpdb->prepare(
            "SELECT 
                SUM(data_length + index_length) as total_size,
                SUM(data_length) as data_size,
                SUM(index_length) as index_size,
                COUNT(*) as table_count
            FROM information_schema.TABLES 
            WHERE table_schema = %s",
            $db_name
        );
        
        $size_data = $this->wpdb->get_row($size_query);
        
        $overview['total_size_bytes'] = (int) $size_data->total_size;
        $overview['total_size_mb'] = round($size_data->total_size / 1024 / 1024, 2);
        $overview['total_size_gb'] = round($size_data->total_size / 1024 / 1024 / 1024, 3);
        $overview['data_size_mb'] = round($size_data->data_size / 1024 / 1024, 2);
        $overview['index_size_mb'] = round($size_data->index_size / 1024 / 1024, 2);
        $overview['table_count'] = (int) $size_data->table_count;
        
        // Content statistics
        $overview['post_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->posts}");
        $overview['postmeta_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->postmeta}");
        $overview['user_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->users}");
        $overview['usermeta_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->usermeta}");
        $overview['comment_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->comments}");
        $overview['commentmeta_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->commentmeta}");
        $overview['option_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->options}");
        $overview['term_count'] = $this->wpdb->get_var("SELECT COUNT(*) FROM {$this->wpdb->terms}");
        
        // Calculate ratios
        if ($overview['post_count'] > 0) {
            $overview['postmeta_to_post_ratio'] = round($overview['postmeta_count'] / $overview['post_count'], 2);
            $overview['avg_meta_per_post'] = round($overview['postmeta_count'] / $overview['post_count'], 1);
        } else {
            $overview['postmeta_to_post_ratio'] = 0;
            $overview['avg_meta_per_post'] = 0;
        }
        
        return $overview;
    }
    
    /**
     * Analyze all database tables (public for step-based execution)
     *
     * @return array Table analysis data
     */
    public function analyze_all_tables() {
        $this->log_progress('Scanning all database tables...');
        
        $db_name = DB_NAME;
        
        $query = $this->wpdb->prepare(
            "SELECT 
                TABLE_NAME as table_name,
                TABLE_ROWS as row_count,
                DATA_LENGTH as data_size,
                INDEX_LENGTH as index_size,
                (DATA_LENGTH + INDEX_LENGTH) as total_size,
                ENGINE as engine,
                TABLE_COLLATION as collation
            FROM information_schema.TABLES
            WHERE table_schema = %s
            ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC
            LIMIT %d",
            $db_name,
            $this->config['analyze_top_tables']
        );
        
        $tables = $this->wpdb->get_results($query);
        
        $analyzed_tables = [];
        $wp_prefix = $this->wpdb->prefix;
        
        foreach ($tables as $table) {
            $table_data = [
                'name' => $table->table_name,
                'row_count' => (int) $table->row_count,
                'data_size_mb' => round($table->data_size / 1024 / 1024, 2),
                'index_size_mb' => round($table->index_size / 1024 / 1024, 2),
                'total_size_mb' => round($table->total_size / 1024 / 1024, 2),
                'total_size_bytes' => (int) $table->total_size,
                'engine' => $table->engine,
                'collation' => $table->collation,
                'is_wp_core' => $this->is_core_table($table->table_name),
                'estimated_plugin' => $this->estimate_plugin_owner($table->table_name),
                'warning_level' => $this->assess_table_warning_level($table->total_size),
            ];
            
            $analyzed_tables[] = $table_data;
        }
        
        return $analyzed_tables;
    }
    
    /**
     * Analyze meta keys (postmeta, usermeta, commentmeta) (public for step-based execution)
     *
     * @return array Meta key analysis
     */
    public function analyze_meta_keys() {
        $this->log_progress('Analyzing meta keys...');
        
        $meta_analysis = [
            'postmeta' => $this->analyze_specific_meta('postmeta'),
            'usermeta' => $this->analyze_specific_meta('usermeta'),
            'commentmeta' => $this->analyze_specific_meta('commentmeta'),
        ];
        
        return $meta_analysis;
    }
    
    /**
     * Analyze specific meta table
     *
     * @param string $meta_type Type of meta (postmeta, usermeta, commentmeta)
     * @return array Meta analysis
     */
    private function analyze_specific_meta($meta_type) {
        $table = $this->wpdb->{$meta_type};
        
        if (!$this->table_exists($table)) {
            return ['error' => 'Table does not exist'];
        }
        
        // Top meta keys by count
        $top_keys = $this->wpdb->get_results(
            "SELECT 
                meta_key,
                COUNT(*) as count,
                SUM(LENGTH(meta_value)) as total_size,
                AVG(LENGTH(meta_value)) as avg_size
            FROM {$table}
            GROUP BY meta_key
            ORDER BY count DESC
            LIMIT {$this->config['analyze_top_meta_keys']}",
            ARRAY_A
        );
        
        foreach ($top_keys as &$key) {
            $key['count'] = (int) $key['count'];
            $key['total_size_kb'] = round($key['total_size'] / 1024, 2);
            $key['avg_size_bytes'] = round($key['avg_size'], 0);
            $key['estimated_plugin'] = $this->estimate_plugin_from_meta_key($key['meta_key']);
        }
        
        return [
            'total_rows' => $this->wpdb->get_var("SELECT COUNT(*) FROM {$table}"),
            'unique_keys' => $this->wpdb->get_var("SELECT COUNT(DISTINCT meta_key) FROM {$table}"),
            'top_keys' => $top_keys,
        ];
    }
    
    /**
     * Detect orphaned data (public for step-based execution)
     *
     * @return array Orphaned data statistics
     */
    public function detect_orphaned_data() {
        $this->log_progress('Detecting orphaned data...');
        
        $orphaned = [];
        
        // Orphaned postmeta
        $orphaned['postmeta'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
            FROM {$this->wpdb->postmeta} pm
            LEFT JOIN {$this->wpdb->posts} p ON pm.post_id = p.ID
            WHERE p.ID IS NULL"
        );
        
        // Orphaned commentmeta
        $orphaned['commentmeta'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
            FROM {$this->wpdb->commentmeta} cm
            LEFT JOIN {$this->wpdb->comments} c ON cm.comment_id = c.comment_ID
            WHERE c.comment_ID IS NULL"
        );
        
        // Orphaned term relationships
        $orphaned['term_relationships'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
            FROM {$this->wpdb->term_relationships} tr
            LEFT JOIN {$this->wpdb->posts} p ON tr.object_id = p.ID
            WHERE p.ID IS NULL"
        );
        
        // Orphaned user meta (users deleted but meta remains)
        $orphaned['usermeta'] = $this->wpdb->get_var(
            "SELECT COUNT(*) 
            FROM {$this->wpdb->usermeta} um
            LEFT JOIN {$this->wpdb->users} u ON um.user_id = u.ID
            WHERE u.ID IS NULL"
        );
        
        // Calculate estimated space waste
        $orphaned['estimated_waste_mb'] = $this->calculate_orphaned_waste($orphaned);
        
        return $orphaned;
    }
    
    /**
     * Analyze post revisions and autosaves (public for step-based execution)
     *
     * @return array Revision statistics
     */
    public function analyze_revisions() {
        $this->log_progress('Analyzing revisions and autosaves...');
        
        $revisions = [];
        
        // Total revisions
        $revisions['total_revisions'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->wpdb->posts} WHERE post_type = 'revision'"
        );
        
        // Autosaves
        $revisions['total_autosaves'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->wpdb->posts} 
            WHERE post_status = 'auto-draft' OR post_name LIKE '%-autosave%'"
        );
        
        // Posts with excessive revisions
        $revisions['posts_with_excessive_revisions'] = $this->wpdb->get_results(
            "SELECT 
                post_parent as post_id,
                COUNT(*) as revision_count
            FROM {$this->wpdb->posts}
            WHERE post_type = 'revision' AND post_parent > 0
            GROUP BY post_parent
            HAVING revision_count > {$this->config['thresholds']['revisions_warning']}
            ORDER BY revision_count DESC
            LIMIT 50",
            ARRAY_A
        );
        
        // Estimate space used by revisions
        $revisions['estimated_size_mb'] = $this->wpdb->get_var(
            "SELECT ROUND(SUM(LENGTH(post_content) + LENGTH(post_title)) / 1024 / 1024, 2)
            FROM {$this->wpdb->posts}
            WHERE post_type = 'revision'"
        );
        
        // Get revision setting
        if (defined('WP_POST_REVISIONS')) {
            $revisions['wp_post_revisions_setting'] = WP_POST_REVISIONS;
        } else {
            $revisions['wp_post_revisions_setting'] = 'unlimited (default)';
        }
        
        return $revisions;
    }
    
    /**
     * Analyze autoloaded options (public for step-based execution)
     *
     * @return array Autoload analysis
     */
    public function analyze_autoload() {
        $this->log_progress('Analyzing autoloaded options...');
        
        $autoload = [];
        
        // Total autoloaded data
        $autoload_data = $this->wpdb->get_row(
            "SELECT 
                COUNT(*) as count,
                SUM(LENGTH(option_value)) as total_size
            FROM {$this->wpdb->options}
            WHERE autoload = 'yes'"
        );
        
        $autoload['total_count'] = (int) $autoload_data->count;
        $autoload['total_size_bytes'] = (int) $autoload_data->total_size;
        $autoload['total_size_kb'] = round($autoload_data->total_size / 1024, 2);
        $autoload['total_size_mb'] = round($autoload_data->total_size / 1024 / 1024, 2);
        
        // Top autoloaded options by size
        $autoload['top_offenders'] = $this->wpdb->get_results(
            "SELECT 
                option_name,
                LENGTH(option_value) as size_bytes,
                ROUND(LENGTH(option_value) / 1024, 2) as size_kb
            FROM {$this->wpdb->options}
            WHERE autoload = 'yes'
            ORDER BY size_bytes DESC
            LIMIT 50",
            ARRAY_A
        );
        
        foreach ($autoload['top_offenders'] as &$option) {
            $option['estimated_plugin'] = $this->estimate_plugin_from_option($option['option_name']);
        }
        
        // Warning level
        $autoload['warning_level'] = $this->assess_autoload_warning_level($autoload['total_size_kb']);
        
        return $autoload;
    }
    
    /**
     * Analyze transients (public for step-based execution)
     *
     * @return array Transient analysis
     */
    public function analyze_transients() {
        $this->log_progress('Analyzing transients...');
        
        $transients = [];
        
        // Count all transients (regular and site)
        $transients['total_transients'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->wpdb->options} 
            WHERE option_name LIKE '_transient_%' 
            OR option_name LIKE '_site_transient_%'"
        );
        
        // Expired transients
        $transients['expired_transients'] = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->wpdb->options} 
                WHERE (option_name LIKE '\_transient\_timeout\_%' 
                    OR option_name LIKE '\_site\_transient\_timeout\_%')
                AND option_value < %d",
                time()
            )
        );
        
        // Transient size
        $transients['total_size_mb'] = $this->wpdb->get_var(
            "SELECT ROUND(SUM(LENGTH(option_value)) / 1024 / 1024, 2)
            FROM {$this->wpdb->options}
            WHERE option_name LIKE '_transient_%' 
            OR option_name LIKE '_site_transient_%'"
        );
        
        // Top transients by size
        $transients['largest_transients'] = $this->wpdb->get_results(
            "SELECT 
                option_name,
                LENGTH(option_value) as size_bytes,
                ROUND(LENGTH(option_value) / 1024, 2) as size_kb
            FROM {$this->wpdb->options}
            WHERE option_name LIKE '_transient_%' 
                OR option_name LIKE '_site_transient_%'
            ORDER BY size_bytes DESC
            LIMIT 25",
            ARRAY_A
        );
        
        return $transients;
    }
    
    /**
     * Detect database growth patterns
     *
     * @return array Growth pattern analysis
     */
    private function detect_growth_patterns() {
        $this->log_progress('Detecting growth patterns...');
        
        $patterns = [];
        
        $overview = $this->results['overview'];
        $tables = $this->results['tables'];
        
        // Abnormal postmeta ratio
        if ($overview['postmeta_to_post_ratio'] > $this->config['thresholds']['postmeta_ratio_critical']) {
            $patterns[] = [
                'type' => 'CRITICAL',
                'issue' => 'Excessive postmeta ratio',
                'details' => "Postmeta to post ratio is {$overview['postmeta_to_post_ratio']}:1 (healthy is < 5:1)",
                'impact' => 'High query overhead on post operations',
            ];
        } elseif ($overview['postmeta_to_post_ratio'] > $this->config['thresholds']['postmeta_ratio_warning']) {
            $patterns[] = [
                'type' => 'WARNING',
                'issue' => 'High postmeta ratio',
                'details' => "Postmeta to post ratio is {$overview['postmeta_to_post_ratio']}:1",
                'impact' => 'Moderate query overhead',
            ];
        }
        
        // Large non-core tables
        foreach ($tables as $table) {
            if (!$table['is_wp_core'] && $table['total_size_mb'] > $this->config['thresholds']['table_size_critical_mb']) {
                $patterns[] = [
                    'type' => 'CRITICAL',
                    'issue' => 'Oversized plugin/custom table',
                    'details' => "Table {$table['name']} is {$table['total_size_mb']} MB",
                    'impact' => 'Potential plugin bloat or missing cleanup',
                    'plugin' => $table['estimated_plugin'],
                ];
            }
        }
        
        return $patterns;
    }
    
    /**
     * Calculate overall risk levels
     *
     * @return array Risk assessment
     */
    private function calculate_risk_levels() {
        $risks = [
            'overall_risk' => 'LOW',
            'factors' => [],
            'score' => 0,
        ];
        
        $score = 0;
        
        // Check autoload size
        if ($this->results['autoload']['total_size_kb'] > $this->config['thresholds']['autoload_critical_kb']) {
            $risks['factors'][] = 'Critical autoload size';
            $score += 30;
        } elseif ($this->results['autoload']['total_size_kb'] > $this->config['thresholds']['autoload_warning_kb']) {
            $risks['factors'][] = 'High autoload size';
            $score += 15;
        }
        
        // Check orphaned data
        $total_orphaned = array_sum(array_filter($this->results['orphaned_data'], 'is_numeric'));
        if ($total_orphaned > 10000) {
            $risks['factors'][] = 'Significant orphaned data';
            $score += 20;
        } elseif ($total_orphaned > 1000) {
            $risks['factors'][] = 'Moderate orphaned data';
            $score += 10;
        }
        
        // Check postmeta ratio
        if ($this->results['overview']['postmeta_to_post_ratio'] > $this->config['thresholds']['postmeta_ratio_critical']) {
            $risks['factors'][] = 'Critical postmeta ratio';
            $score += 25;
        } elseif ($this->results['overview']['postmeta_to_post_ratio'] > $this->config['thresholds']['postmeta_ratio_warning']) {
            $risks['factors'][] = 'High postmeta ratio';
            $score += 10;
        }
        
        // Check revisions
        if ($this->results['revisions']['total_revisions'] > 10000) {
            $risks['factors'][] = 'Excessive revisions';
            $score += 15;
        }
        
        // Check expired transients
        if ($this->results['transients']['expired_transients'] > $this->config['thresholds']['transients_critical']) {
            $risks['factors'][] = 'Critical transient bloat';
            $score += 20;
        }
        
        // Determine risk level
        $risks['score'] = $score;
        if ($score >= 50) {
            $risks['overall_risk'] = 'CRITICAL';
        } elseif ($score >= 30) {
            $risks['overall_risk'] = 'HIGH';
        } elseif ($score >= 15) {
            $risks['overall_risk'] = 'MEDIUM';
        }
        
        return $risks;
    }
    
    /**
     * Helper: Check if table is WordPress core table
     */
    private function is_core_table($table_name) {
        $prefix = $this->wpdb->prefix;
        $core_tables = [
            "{$prefix}posts",
            "{$prefix}postmeta",
            "{$prefix}users",
            "{$prefix}usermeta",
            "{$prefix}comments",
            "{$prefix}commentmeta",
            "{$prefix}options",
            "{$prefix}terms",
            "{$prefix}term_taxonomy",
            "{$prefix}term_relationships",
            "{$prefix}termmeta",
            "{$prefix}links",
        ];
        
        return in_array($table_name, $core_tables, true);
    }
    
    /**
     * Helper: Estimate plugin owner from table name
     */
    private function estimate_plugin_owner($table_name) {
        $prefix = $this->wpdb->prefix;
        
        // Remove prefix for analysis
        $short_name = str_replace($prefix, '', $table_name);
        
        // Common plugin patterns
        $patterns = [
            'actionscheduler' => 'Action Scheduler (WooCommerce)',
            'wc_' => 'WooCommerce',
            'woocommerce' => 'WooCommerce',
            'yoast' => 'Yoast SEO',
            'rank_math' => 'Rank Math SEO',
            'wordfence' => 'Wordfence Security',
            'wfls_' => 'Wordfence Login Security',
            'itsec_' => 'iThemes Security',
            'wpforms' => 'WPForms',
            'gf_' => 'Gravity Forms',
            'frm_' => 'Formidable Forms',
            'ninja_' => 'Ninja Forms',
            'redirection' => 'Redirection',
            'smush' => 'Smush',
            'ewww' => 'EWWW Image Optimizer',
            'mailchimp' => 'Mailchimp',
            'newsletter' => 'Newsletter Plugin',
            'wysija' => 'MailPoet 2',
            'mailpoet' => 'MailPoet',
            'statistics' => 'WP Statistics',
            'relevanssi' => 'Relevanssi',
            'duplicator' => 'Duplicator',
            'snapshot' => 'Snapshot',
            'wpml_' => 'WPML',
            'icl_' => 'WPML',
            'edd_' => 'Easy Digital Downloads',
            'amelia' => 'Amelia Booking',
            'booking' => 'Booking Plugin',
            'simple_history' => 'Simple History',
            'activity_log' => 'Activity Log',
            'audit' => 'Security Audit Plugin',
            'backup' => 'Backup Plugin',
        ];
        
        foreach ($patterns as $pattern => $plugin) {
            if (stripos($short_name, $pattern) !== false) {
                return $plugin;
            }
        }
        
        return 'Unknown / Custom';
    }
    
    /**
     * Helper: Estimate plugin from meta key
     */
    private function estimate_plugin_from_meta_key($meta_key) {
        $patterns = [
            '_yoast' => 'Yoast SEO',
            'rank_math' => 'Rank Math SEO',
            '_edit_' => 'WordPress Core',
            '_wp_' => 'WordPress Core',
            '_thumbnail' => 'WordPress Core',
            '_wc_' => 'WooCommerce',
            '_product_' => 'WooCommerce',
            '_order_' => 'WooCommerce',
            '_wpforms' => 'WPForms',
            '_gform' => 'Gravity Forms',
            '_elementor' => 'Elementor',
            '_et_' => 'Divi / Elegant Themes',
            'pum_' => 'Popup Maker',
        ];
        
        foreach ($patterns as $pattern => $plugin) {
            if (stripos($meta_key, $pattern) !== false) {
                return $plugin;
            }
        }
        
        return 'Unknown';
    }
    
    /**
     * Helper: Estimate plugin from option name
     */
    private function estimate_plugin_from_option($option_name) {
        return $this->estimate_plugin_from_meta_key($option_name);
    }
    
    /**
     * Helper: Check if table exists
     */
    private function table_exists($table_name) {
        $result = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SHOW TABLES LIKE %s",
                $table_name
            )
        );
        return $result === $table_name;
    }
    
    /**
     * Helper: Assess table warning level
     */
    private function assess_table_warning_level($size_bytes) {
        $size_mb = $size_bytes / 1024 / 1024;
        
        if ($size_mb > $this->config['thresholds']['table_size_critical_mb']) {
            return 'CRITICAL';
        } elseif ($size_mb > $this->config['thresholds']['table_size_warning_mb']) {
            return 'WARNING';
        }
        
        return 'OK';
    }
    
    /**
     * Helper: Assess autoload warning level
     */
    private function assess_autoload_warning_level($size_kb) {
        if ($size_kb > $this->config['thresholds']['autoload_critical_kb']) {
            return 'CRITICAL';
        } elseif ($size_kb > $this->config['thresholds']['autoload_warning_kb']) {
            return 'WARNING';
        }
        
        return 'OK';
    }
    
    /**
     * Helper: Calculate estimated waste from orphaned data
     */
    private function calculate_orphaned_waste($orphaned_data) {
        // Rough estimate: average 1KB per orphaned row
        $total_orphaned = array_sum(array_filter($orphaned_data, 'is_numeric'));
        return round($total_orphaned / 1024, 2);
    }
    
    /**
     * Helper: Log progress
     */
    private function log_progress($message) {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::line("  → {$message}");
        }
        
        // Update transient for AJAX progress
        set_transient('wp_audit_progress', [
            'stage' => 'database',
            'message' => $message,
            'timestamp' => time(),
        ], 300);
    }
}
