# WP Audit Tool - Architecture & Design

## 📐 System Architecture

The WP Audit Tool follows a modular, service-oriented architecture designed for enterprise-grade WordPress database forensics.

```
┌─────────────────────────────────────────────────┐
│          WP_Audit_Tool (Main Class)            │
│          Entry Point & Orchestration            │
└───────────────────┬─────────────────────────────┘
                    │
                    ├─── Security Layer (Nonce, Caps)
                    ├─── CLI & Admin UI Handlers
                    └─── Configuration Management
                    │
        ┌───────────▼────────────┐
        │  WP_Audit_Orchestrator │
        │  Coordination Engine   │
        └───────────┬────────────┘
                    │
        ┌───────────┴──────────────────┬──────────────┬──────────────┐
        │                              │              │              │
┌───────▼──────────┐    ┌──────────▼──────────┐    │              │
│ Database Analyzer│    │ Plugin Impact       │    │              │
│ - Table Analysis │    │   Analyzer          │    │              │
│ - Meta Keys      │    │ - Table Mapping     │    │              │
│ - Orphaned Data  │    │ - Cron Analysis     │    │              │
│ - Revisions      │    │ - Footprint Calc    │    │              │
│ - Autoload       │    └─────────────────────┘    │              │
│ - Transients     │                               │              │
└──────────────────┘            ┌──────────────────▼────┐         │
                                │ WordPress Health      │         │
                                │    Checker            │         │
                                │ - Version Checks      │         │
                                │ - PHP Environment     │         │
                                │ - Caching Status      │         │
                                │ - Configuration       │         │
                                └───────────────────────┘         │
                                                      ┌───────────▼──────────┐
                                                      │ Report Generator     │
                                                      │ - Console Output     │
                                                      │ - HTML Reports       │
                                                      │ - JSON Export        │
                                                      └──────────────────────┘
```

---

## 🏗️ Class Structure

### 1. **WP_Audit_Tool** (Main Plugin Class)

**File:** `wp-audit-tool.php`

**Responsibilities:**

- Plugin initialization and bootstrapping
- Security enforcement (nonces, capabilities)
- Configuration management
- WP-CLI command registration
- Admin UI rendering
- Dependency loading

**Key Methods:**

- `run_audit()` - Main execution entry point
- `run_cli_audit()` - WP-CLI handler
- `handle_admin_audit()` - Browser request handler

**Design Patterns:** Singleton

---

### 2. **WP_Audit_Orchestrator**

**File:** `includes/class-audit-orchestrator.php`

**Responsibilities:**

- Coordinates execution of all audit modules
- Aggregates results from analyzers
- Calculates performance metrics
- Identifies cleanup opportunities
- Generates executive summaries

**Key Methods:**

- `run()` - Execute full audit pipeline
- `calculate_performance_metrics()` - Derive health scores
- `identify_cleanup_opportunities()` - Find optimization targets
- `generate_executive_summary()` - Compile top-level insights

**Design Patterns:** Coordinator/Orchestrator

---

### 3. **WP_Audit_Database_Analyzer**

**File:** `includes/class-database-analyzer.php`

**Responsibilities:**

- Deep database structure analysis
- Table size and row count inspection
- Meta key pattern detection
- Orphaned data identification
- Revision and transient analysis
- Autoload size calculation

**Key Methods:**

- `analyze()` - Main analysis entry point
- `analyze_all_tables()` - Table forensics
- `analyze_meta_keys()` - Meta pattern analysis
- `detect_orphaned_data()` - Find orphaned rows
- `analyze_revisions()` - Revision audit
- `analyze_autoload()` - Autoload inspection
- `analyze_transients()` - Transient bloat detection

**Queries:** Reads from `information_schema.TABLES`, WordPress core tables

**Safety:** 100% read-only, no modifications

---

### 4. **WP_Audit_Plugin_Impact_Analyzer**

**File:** `includes/class-plugin-impact-analyzer.php`

**Responsibilities:**

- Maps database tables to owning plugins
- Calculates per-plugin database footprint
- Analyzes cron job frequency by plugin
- Detects logging and security plugins
- Identifies high-impact plugins

**Key Methods:**

- `analyze()` - Main plugin impact analysis
- `map_tables_to_plugins()` - Heuristic table ownership
- `analyze_cron_jobs()` - Cron event analysis
- `detect_logging_plugins()` - Security plugin detection
- `identify_high_impact_plugins()` - Risk assessment

**Heuristics:**

- Table name pattern matching
- Meta key prefixes
- Option name patterns
- Hook name patterns

---

### 5. **WP_Audit_WordPress_Health_Checker**

**File:** `includes/class-wordpress-health-checker.php`

**Responsibilities:**

- WordPress version validation
- PHP environment inspection
- Server configuration review
- Caching status detection
- Hosting provider identification
- Security misconfiguration detection

**Key Methods:**

- `check()` - Full health check execution
- `check_wordpress_version()` - WP version audit
- `check_php_environment()` - PHP config review
- `check_caching_status()` - Cache detection
- `detect_hosting_environment()` - Hosting identification

**Checks:**

- Debug mode in production
- Object cache availability
- PHP version compatibility
- Memory limits
- Cron health

---

### 6. **WP_Audit_Report_Generator**

**File:** `includes/class-report-generator.php`

**Responsibilities:**

- Multi-format report generation
- HTML report with styled output
- JSON export for machine parsing
- Console output for CLI
- Report file management

**Key Methods:**

- `generate_reports()` - Generate all formats
- `output_console_report()` - CLI output
- `generate_html_report()` - Styled HTML
- `generate_json_report()` - JSON export

**Output Formats:**

1. **Console** - Terminal-friendly tables and summaries
2. **HTML** - Styled, printable, client-ready report
3. **JSON** - Machine-readable for automation

---

## 🔐 Security Architecture

### Defense Layers

1. **Direct Access Prevention**

   ```php
   if (!defined('ABSPATH')) exit;
   ```

2. **Capability Checks**

   ```php
   if (!current_user_can('manage_options')) wp_die();
   ```

3. **Nonce Verification**

   ```php
   wp_verify_nonce($nonce, 'wp_audit_tool_run');
   ```

4. **CLI-Only Mode Option**

   ```php
   define('WP_AUDIT_CLI_ONLY', true);
   ```

5. **Output Directory Protection**
   - `.htaccess` with `Deny from all`
   - Directory outside web root option

---

## 🔍 Data Flow

```
User Request (CLI or Admin)
    │
    ├──> Security Validation
    │
    ├──> Configuration Loading
    │
    ├──> Orchestrator Initialization
    │
    ├──> Module Execution (Parallel-capable)
    │    ├── Database Analysis
    │    ├── Plugin Analysis
    │    └── Health Check
    │
    ├──> Metrics Calculation
    │
    ├──> Opportunity Identification
    │
    ├──> Report Generation
    │    ├── Console Output (real-time)
    │    ├── HTML File (disk)
    │    └── JSON File (disk)
    │
    └──> Results Return
```

---

## 📊 Database Query Strategy

### Read-Only Principle

All queries use `SELECT`, `SHOW`, or `information_schema` reads. Zero `UPDATE`, `DELETE`, or `INSERT` operations.

### Performance Optimization

1. **LIMIT Clauses**

   ```sql
   SELECT * FROM large_table LIMIT 1000
   ```

2. **Indexed Columns**

   - Queries use indexed columns (IDs, meta_keys)
   - `EXPLAIN` tested for efficiency

3. **Batching**

   - Large datasets processed in configurable batches
   - Prevents memory exhaustion

4. **Prepared Statements**
   ```php
   $wpdb->prepare("SELECT * FROM table WHERE id = %d", $id)
   ```

### Query Categories

| Type             | Purpose           | Example                          |
| ---------------- | ----------------- | -------------------------------- |
| Schema           | Table structure   | `information_schema.TABLES`      |
| Counting         | Row counts        | `SELECT COUNT(*) FROM posts`     |
| Aggregation      | Size calculations | `SUM(LENGTH(meta_value))`        |
| Orphan Detection | JOIN with NULL    | `LEFT JOIN ... WHERE id IS NULL` |
| Top N            | Largest offenders | `ORDER BY size DESC LIMIT 50`    |

---

## ⚡ Performance Considerations

### Memory Management

- Configurable memory limit (default: 512M)
- Large result sets handled in chunks
- Unset variables after processing

### Execution Time

- Configurable max execution time (default: 300s)
- Progress reporting for long operations
- Estimated runtime displayed upfront

### WP Engine Specific

- No table locking operations
- Compatible with managed hosting constraints
- Respects query monitor limits

---

## 🧩 Plugin Detection Heuristics

### Table Name Patterns

```php
'wc_' => 'WooCommerce'
'yoast_' => 'Yoast SEO'
'actionscheduler' => 'Action Scheduler'
'wordfence' => 'Wordfence Security'
```

### Meta Key Patterns

```php
'_yoast_wpseo_' => 'Yoast SEO'
'_wc_' => 'WooCommerce'
'_elementor_' => 'Elementor'
```

### Hook Patterns

```php
'woocommerce_' => 'WooCommerce'
'action_scheduler_' => 'Action Scheduler'
```

### Limitations

- Best-effort heuristic matching
- Custom tables may show as "Unknown"
- Some plugins share prefixes

---

## 📈 Metrics & Scoring

### Health Score (0-100)

```
Health Score = 100 - Bloat Score

Bloat Score Components:
- Orphaned data: 15 points
- Excessive revisions: 20 points
- Expired transients: 15 points
- Oversized autoload: 25 points
- High postmeta ratio: 25 points
```

### Risk Levels

| Score  | Level    | Color     | Action           |
| ------ | -------- | --------- | ---------------- |
| 0-30   | CRITICAL | 🔴 Red    | Immediate action |
| 31-50  | HIGH     | 🟠 Orange | Plan cleanup     |
| 51-70  | MEDIUM   | 🟡 Yellow | Monitor          |
| 71-100 | LOW      | 🟢 Green  | Maintain         |

---

## 🔧 Extensibility

### Filter Hooks

```php
// Modify thresholds
add_filter('wp_audit_thresholds', function($thresholds) {
    $thresholds['table_size_critical_mb'] = 1000;
    return $thresholds;
});

// Customize output formats
add_filter('wp_audit_default_formats', function($formats) {
    return ['html', 'json', 'csv'];
});

// Add custom analysis
add_filter('wp_audit_results', function($results) {
    $results['custom_metric'] = custom_calculation();
    return $results;
});
```

### Action Hooks

```php
// Run after audit completes
add_action('wp_audit_complete', function($results) {
    // Send notification, log to service, etc.
});

// Before audit starts
add_action('wp_audit_start', function() {
    // Pre-audit tasks
});
```

---

## 🐛 Error Handling

### Strategy

1. **Graceful Degradation** - Missing tables skip analysis, don't halt
2. **Try-Catch Blocks** - Database errors caught and logged
3. **Validation** - Input sanitization and type checking
4. **Logging** - Errors logged to WP debug.log if enabled

### Error Types Handled

- Missing database tables
- Timeout on large queries
- Insufficient permissions
- Invalid configuration
- Missing WordPress functions (for early loading)

---

## 📦 Dependencies

### Required

- WordPress 5.0+
- PHP 7.4+
- MySQL 5.6+ or MariaDB 10.0+
- `mysqli` extension

### Optional

- WP-CLI (for command-line execution)
- Redis/Memcached (for object cache detection)
- Hosting-specific plugins (for environment detection)

### No External Libraries

- Pure PHP implementation
- No Composer dependencies
- No npm/node requirements
- Zero external API calls

---

## 🚀 Deployment Strategies

### 1. MU-Plugin (Recommended)

- Always loaded
- Not shown in plugin list
- Cannot be deactivated accidentally

### 2. Regular Plugin

- Standard plugin directory
- Can be activated/deactivated
- Visible in admin

### 3. Standalone Script

- Place in wp-content or root
- Run via `wp-load.php` inclusion
- Not integrated with WP

### 4. Docker Container

- Containerized execution
- Isolated from production
- Database dump analysis

---

## 📝 Code Quality Standards

### PSR Compliance

- PSR-1: Basic Coding Standard
- PSR-2: Coding Style Guide (with WordPress modifications)
- PSR-4: Autoloading (manual requires)

### WordPress Standards

- WordPress Coding Standards (WPCS)
- Escaped output (`esc_html`, `esc_attr`)
- Prepared SQL statements
- Nonce verification
- Capability checks

### Documentation

- PHPDoc blocks for all classes and methods
- Inline comments for complex logic
- README with usage examples
- Architecture documentation (this file)

---

## 🔄 Future Enhancement Roadmap

### Planned Features

1. CSV export format
2. Email notification system
3. Scheduled automatic audits
4. Historical trend tracking
5. Comparison reports (before/after)
6. Multi-site network support
7. API endpoint for remote auditing
8. Custom threshold profiles
9. Automated cleanup (opt-in, cautious)
10. Integration with monitoring services

### Non-Goals

- Real-time monitoring (use dedicated tools)
- Automatic destructive operations
- Frontend performance testing
- Code quality analysis
- Security vulnerability scanning

---

## 📞 Support & Contributing

### Getting Help

1. Check README.md for common questions
2. Review QUICKSTART.md for usage
3. Examine CONFIGURATION-EXAMPLES.php
4. Check error_log for runtime issues

### Reporting Issues

- Database size and version
- PHP version
- Hosting environment
- Error messages from debug.log
- Steps to reproduce

### Contributing

- Follow WordPress Coding Standards
- Add PHPDoc blocks
- Test on fresh WordPress install
- Ensure backward compatibility
- No breaking changes without major version bump

---

## 📜 License & Credits

**License:** GPL-2.0+

**Author:** Senior WordPress Performance Engineer

**Built for:** WP Engine environments (compatible with all hosts)

**Inspired by:** Database forensics tools, performance profilers, and years of optimizing WordPress at scale.
