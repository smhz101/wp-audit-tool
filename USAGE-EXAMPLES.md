# WP Audit Tool - Usage Examples & Best Practices

## 📚 Table of Contents

1. [Basic Usage](#basic-usage)
2. [Advanced CLI Examples](#advanced-cli-examples)
3. [Browser Usage](#browser-usage)
4. [Configuration Examples](#configuration-examples)
5. [Interpreting Results](#interpreting-results)
6. [Common Scenarios](#common-scenarios)
7. [Cleanup Examples](#cleanup-examples)
8. [Automation & Scheduling](#automation--scheduling)
9. [WP Engine Specific](#wp-engine-specific)
10. [Troubleshooting](#troubleshooting)

---

## Basic Usage

### Quick Audit (Simplest Command)

```bash
# Run audit with default settings
wp audit
```

**Output:**

- Console summary
- HTML report in `/wp-content/audit-reports/`
- JSON export in `/wp-content/audit-reports/`

**Expected Runtime:** 30 seconds - 5 minutes (depends on database size)

---

### Check Tool Version

```bash
wp plugin list | grep audit
```

**Output:**

```
wp-audit-tool  active  1.0.0  WordPress Performance Engineer
```

---

## Advanced CLI Examples

### 1. Custom Output Directory

```bash
# Save reports to custom location
wp audit --output-dir=/home/user/reports
```

**Use Case:** When default directory lacks write permissions

---

### 2. Generate Only Specific Formats

```bash
# Only HTML report
wp audit --format=html

# Only JSON export
wp audit --format=json

# Multiple formats
wp audit --format=html,json
```

**Use Case:** Reduce output clutter or specific tool integration

---

### 3. Include SQL Cleanup Queries

```bash
# Include commented SQL cleanup queries in report
wp audit --include-sql
```

**Output:** Reports will include optional SQL queries for:

- Cleaning orphaned data
- Removing old revisions
- Deleting expired transients
- Action Scheduler cleanup

**⚠️ Warning:** Always backup before running any SQL!

---

### 4. Silent Mode (Automated Scripts)

```bash
# Suppress console output, only generate files
wp audit --format=html,json --quiet
```

**Use Case:** Cron jobs, automated monitoring scripts

---

### 5. Verbose Mode (Debugging)

```bash
# Enable detailed progress output
wp audit --verbose
```

**Output:**

```
→ Analyzing database structure...
→ Scanning wp_posts: 5,230 rows
→ Scanning wp_postmeta: 42,180 rows
→ Detecting orphaned postmeta...
→ Found 1,245 orphaned rows
...
```

**Use Case:** Troubleshooting slow audits, understanding process

---

## Browser Usage

### Access Admin Interface

1. Log in to WordPress admin
2. Navigate to **Tools → Database Audit**
3. Select output formats
4. Click **Run Audit**

**Requirements:**

- User must have `manage_options` capability
- Browser access must be enabled (not CLI-only mode)

---

### Viewing Generated Reports

#### Option 1: Direct Download via SFTP

```bash
# Download latest HTML report
scp user@server:~/public/wp-content/audit-reports/audit-report_*.html ./
```

#### Option 2: View via File Manager

**WP Engine:** Use SFTP or Git to retrieve files from:

```
/wp-content/audit-reports/
```

#### Option 3: Serve via Web (Not Recommended)

**⚠️ Security Risk:** Reports contain sensitive database information.

If necessary, temporarily move report to web-accessible location:

```bash
cp wp-content/audit-reports/latest.html wp-content/uploads/temp-report.html
```

**Access:** `https://yoursite.com/wp-content/uploads/temp-report.html`

**Delete immediately after viewing!**

---

## Configuration Examples

### 1. CLI-Only Mode (Disable Browser Access)

Add to `wp-config.php`:

```php
// Force CLI-only execution
define('WP_AUDIT_CLI_ONLY', true);
```

**Effect:** Admin menu hidden, browser requests rejected

---

### 2. Custom Memory Limit

```php
// Increase memory for very large databases
define('WP_AUDIT_MEMORY_LIMIT', '1024M');
```

**Use Case:** Sites with 5GB+ databases

---

### 3. Custom Execution Time

```php
// Allow 10 minutes for audit
define('WP_AUDIT_MAX_TIME', 600);
```

**Use Case:** Slow database servers, complex queries

---

### 4. Custom Thresholds

```php
add_filter('wp_audit_thresholds', function($thresholds) {
    return array_merge($thresholds, [
        // Table size alerts
        'table_size_warning_mb' => 200,      // Default: 100
        'table_size_critical_mb' => 1000,    // Default: 500

        // Autoload alerts
        'autoload_warning_kb' => 800,        // Default: 500
        'autoload_critical_kb' => 1500,      // Default: 1000

        // Revision alerts
        'revisions_warning' => 20,           // Default: 10
        'revisions_critical' => 100,         // Default: 50

        // Postmeta ratio alerts
        'postmeta_ratio_warning' => 8.0,     // Default: 5.0
        'postmeta_ratio_critical' => 15.0,   // Default: 10.0
    ]);
});
```

---

### 5. Email Notifications on Critical Issues

```php
add_action('wp_audit_complete', function($results) {
    $summary = $results['executive_summary'];

    // Only email if risk is HIGH or CRITICAL
    if (in_array($summary['risk_level'], ['HIGH', 'CRITICAL'])) {
        $message = sprintf(
            "WordPress Audit Alert!\n\n" .
            "Site: %s\n" .
            "Risk Level: %s\n" .
            "Health Score: %d/100\n" .
            "Database Size: %s GB\n" .
            "Potential Savings: %s GB\n\n" .
            "View full report: %s",
            $summary['site_name'],
            $summary['risk_level'],
            $summary['health_score'],
            $summary['database_size']['total_gb'],
            $summary['potential_savings']['gb'],
            WP_CONTENT_URL . '/audit-reports/'
        );

        wp_mail(
            'admin@example.com',
            'WordPress Database Audit: ' . $summary['risk_level'] . ' Risk',
            $message
        );
    }
});
```

---

### 6. Restrict to Specific Users

```php
add_filter('wp_audit_can_access', function($can_access) {
    $current_user = wp_get_current_user();
    $allowed_users = ['admin', 'devops', 'superadmin'];
    return in_array($current_user->user_login, $allowed_users);
});
```

---

## Interpreting Results

### Executive Summary

```
Database Size: 2.45 GB
Health Score: 72/100
Risk Level: MEDIUM
Potential Savings: 450 MB (18.4%)
```

**What This Means:**

- **Database Size:** Total space used by all tables
- **Health Score:** 0-100 rating (higher is better)
- **Risk Level:** Overall urgency (LOW, MEDIUM, HIGH, CRITICAL)
- **Potential Savings:** Space reclaimable through cleanup

**Risk Level Guide:**

- **LOW (90-100):** 🟢 Healthy, maintain current practices
- **MEDIUM (70-89):** 🟡 Some optimization opportunities
- **HIGH (50-69):** 🟠 Cleanup recommended soon
- **CRITICAL (0-49):** 🔴 Immediate action required

---

### Top Issues Section

```
[CRITICAL] Excessive postmeta ratio
  → Postmeta to post ratio is 12.5:1 (healthy is < 5:1)

[WARNING] Table wp_actionscheduler_actions is 850 MB
  → Consider Action Scheduler retention settings
```

**Action Items:**

1. Identify plugins creating excessive meta
2. Configure retention/cleanup for large tables

---

### Cleanup Opportunities

```
Priority | Category        | Action                           | Savings
HIGH     | Post Revisions  | Remove old/excessive revisions   | 285 MB
HIGH     | Orphaned Data   | Clean orphaned postmeta entries  | 42 MB
MEDIUM   | Transients      | Delete expired transients        | 15 MB
```

**How to Act:**

1. **HIGH Priority:** Review and execute within 1-2 weeks
2. **MEDIUM Priority:** Schedule for next maintenance window
3. **LOW Priority:** Monitor and clean during regular maintenance

---

### Plugin Footprint Analysis

```
Plugin                          | Size    | Tables | Rows
WooCommerce                     | 850 MB  | 12     | 2,450,000
Action Scheduler (WooCommerce)  | 650 MB  | 3      | 1,800,000
Wordfence Security              | 120 MB  | 6      | 450,000
```

**Insights:**

- **WooCommerce:** Large footprint is normal for active stores
- **Action Scheduler:** Check retention settings
- **Wordfence:** Review log retention period

---

## Common Scenarios

### Scenario 1: "My Database is Huge"

**Symptom:** 5GB+ database with only 2,000 posts

**Diagnosis Steps:**

1. Run audit: `wp audit`
2. Check "Top 20 Largest Tables"
3. Review "Plugin Database Footprint"
4. Examine postmeta ratio

**Common Causes:**

- Security plugin logs without retention
- Form entries never cleaned
- Action Scheduler bloat
- Excessive postmeta from page builders

**Solution Path:**

```bash
# 1. Run audit
wp audit

# 2. Review HTML report section "Plugin Impact Analysis"

# 3. For Action Scheduler bloat:
wp action-scheduler clean --batch-size=1000

# 4. For Wordfence logs (if using):
# Admin → Wordfence → Tools → Log Retention → Set to 30 days

# 5. Re-run audit to confirm improvement
wp audit
```

---

### Scenario 2: "Site is Slow on Admin"

**Symptom:** WordPress admin loads slowly

**Potential Database Causes:**

- Oversized autoload (>1MB)
- Excessive cron events
- Large meta queries on every page load

**Audit Investigation:**

```bash
wp audit

# Check report sections:
# 1. "Autoload Options Analysis" → Look for large options
# 2. "Cron Analysis" → Check for excessive scheduled events
# 3. "Health Score" → Look for autoload warnings
```

**Common Findings:**

```
Autoload Size: 1,450 KB
Warning Level: CRITICAL

Top Autoload Offenders:
- some_plugin_cache: 850 KB
- theme_options: 200 KB
```

**Fix:**

```php
// For options that don't need autoload:
update_option('some_plugin_cache', $value, 'no'); // Last param = 'no'
```

---

### Scenario 3: "Database Growing Rapidly"

**Symptom:** Database size increases 100MB+ per week

**Investigation:**

```bash
# Run initial audit
wp audit --format=html,json > initial-report.txt

# Wait 1 week, run again
wp audit --format=html,json > week-later-report.txt

# Compare JSON exports programmatically
```

**Common Causes:**

- Security plugin logging (traffic, logins, 404s)
- Form plugin entries without cleanup
- Email logging
- Analytics/statistics tables

**Solution:**

1. Identify growing tables from audit
2. Configure retention for logging plugins
3. Set up automated cleanup scripts

---

### Scenario 4: "WP Engine Resource Limits Hit"

**Symptom:** Site hits CPU/execution time limits

**Database Contribution Check:**

```bash
wp audit

# Focus on:
# 1. Database Efficiency Score
# 2. Postmeta Ratio
# 3. Unindexed Large Tables
```

**Optimization Steps:**

1. Enable object cache (Redis) via WP Engine portal
2. Clean up excessive postmeta
3. Limit post revisions
4. Optimize autoloaded options

---

## Cleanup Examples

### ⚠️ ALWAYS BACKUP FIRST! ⚠️

```bash
# WP Engine automatic backup
# via myWPengine portal → Backups → Create Backup

# Or manual backup
wp db export backup-$(date +%Y%m%d-%H%M%S).sql
```

---

### 1. Clean Orphaned Postmeta

**Safe Command (Preview):**

```bash
# See what would be deleted
wp db query "
SELECT COUNT(*) as orphaned_count
FROM wp_postmeta pm
LEFT JOIN wp_posts p ON pm.post_id = p.ID
WHERE p.ID IS NULL;
"
```

**Execute Cleanup:**

```bash
# Delete in batches (safer)
wp db query "
DELETE pm FROM wp_postmeta pm
LEFT JOIN wp_posts p ON pm.post_id = p.ID
WHERE p.ID IS NULL
LIMIT 1000;
"

# Run multiple times until COUNT = 0
```

**Or use plugin:**

```bash
wp plugin install advanced-database-cleaner --activate
wp db clean orphan-postmeta
```

---

### 2. Clean Old Revisions

**Option A: WP-CLI Command**

```bash
# Delete revisions older than 60 days
wp post delete $(wp post list --post_type=revision --format=ids --post_date_before='60 days ago') --force
```

**Option B: Limit Going Forward**

Add to `wp-config.php`:

```php
// Keep only 5 revisions per post
define('WP_POST_REVISIONS', 5);
```

---

### 3. Clean Expired Transients

**Safe Method:**

```bash
# Using WP-CLI
wp transient delete --all --expired
```

**Or SQL (for massive counts):**

```bash
wp db query "
DELETE FROM wp_options
WHERE option_name LIKE '_transient_timeout_%'
AND option_value < UNIX_TIMESTAMP()
LIMIT 5000;
"
```

---

### 4. Clean Action Scheduler (WooCommerce)

```bash
# Clean completed actions older than 30 days
wp action-scheduler clean --status=complete --before='30 days ago' --batch-size=1000
```

**Or set retention via WooCommerce:**

Add to functions.php or custom plugin:

```php
add_filter('action_scheduler_retention_period', function() {
    return 30 * DAY_IN_SECONDS; // 30 days
});
```

---

### 5. Optimize Autoloaded Options

**Identify large autoloaded options:**

```bash
wp audit # Check "Autoload Options Analysis" section
```

**Disable autoload for non-critical options:**

```bash
# Example: Disable autoload for cache option
wp option update some_plugin_cache 'no'

# Or via SQL
wp db query "
UPDATE wp_options
SET autoload = 'no'
WHERE option_name = 'some_large_option';
"
```

**⚠️ Warning:** Only disable autoload for options that aren't needed on every page load.

---

## Automation & Scheduling

### Monthly Audit via Cron

**Step 1: Create Wrapper Script**

File: `/home/user/scripts/wordpress-audit.sh`

```bash
#!/bin/bash

# Set paths
WP_PATH="/home/wpengine/sites/mysite/public"
REPORT_DIR="/home/wpengine/sites/mysite/audit-reports"
DATE=$(date +%Y-%m)

# Run audit
cd $WP_PATH
wp audit --output-dir=$REPORT_DIR

# Email report link
echo "Monthly WordPress audit complete. View report at: $REPORT_DIR/audit-report_*.html" | \
mail -s "WordPress Audit Report - $DATE" admin@example.com
```

**Step 2: Schedule Cron Job**

```bash
crontab -e

# Add: Run on 1st of each month at 2 AM
0 2 1 * * /home/user/scripts/wordpress-audit.sh
```

---

### Automated Cleanup Script

**⚠️ Use with extreme caution!**

File: `/home/user/scripts/wordpress-cleanup.sh`

```bash
#!/bin/bash

WP_PATH="/path/to/wordpress"
cd $WP_PATH

# Backup first
wp db export backup-$(date +%Y%m%d-%H%M%S).sql

# Clean expired transients
wp transient delete --all --expired

# Clean old revisions (keep 30 days)
wp post delete $(wp post list --post_type=revision --format=ids --post_date_before='30 days ago') --force

# Clean Action Scheduler
wp action-scheduler clean --status=complete --before='30 days ago'

# Run audit after cleanup
wp audit

echo "Cleanup complete. Review audit report."
```

---

## WP Engine Specific

### 1. Running via WP Engine SSH

```bash
# SSH into WP Engine
ssh environment@environment.ssh.wpengine.net

# Navigate to site
cd sites/mysite/public

# Run audit
wp audit
```

---

### 2. Understanding WP Engine Caching

**Note:** WP Engine has built-in EverCache. The audit will detect:

```
Object Cache: Enabled (Custom)
Page Cache: WP Engine EverCache
```

**Recommendation:** Don't install additional caching plugins (W3TC, WP Super Cache, etc.)

---

### 3. Respecting WP Engine Resource Limits

```php
// In wp-config.php or mu-plugin
define('WP_AUDIT_MEMORY_LIMIT', '512M');  // Don't exceed 1GB
define('WP_AUDIT_MAX_TIME', 300);         // 5 minutes max
```

---

### 4. Automated Backups Before Cleanup

```bash
# Always use WP Engine's backup system
# Available via: myWPengine portal → Backups
```

---

## Troubleshooting

### Issue: "Permission Denied" on Report Directory

**Cause:** Output directory not writable

**Solution:**

```bash
# Check permissions
ls -la wp-content/audit-reports

# Fix permissions
chmod 755 wp-content/audit-reports

# Or use custom directory
wp audit --output-dir=/tmp/wp-audit-reports
```

---

### Issue: "Maximum Execution Time Exceeded"

**Cause:** Database too large for default time limit

**Solution:**

```php
// In wp-config.php
define('WP_AUDIT_MAX_TIME', 600); // 10 minutes

// Or via CLI
wp audit --timeout=600
```

---

### Issue: "Allowed Memory Size Exhausted"

**Cause:** Insufficient PHP memory

**Solution:**

```php
// In wp-config.php
define('WP_AUDIT_MEMORY_LIMIT', '1024M');

// Or temporarily via CLI
php -d memory_limit=1024M $(which wp) audit
```

---

### Issue: No HTML Report Generated

**Cause:** Output format not specified or file permission issue

**Solution:**

```bash
# Explicitly request HTML
wp audit --format=html

# Check output directory
ls -la wp-content/audit-reports/

# Use alternative directory
wp audit --format=html --output-dir=/tmp
```

---

### Issue: Audit Takes Too Long

**Symptoms:** Audit runs for 20+ minutes

**Diagnostics:**

```bash
# Enable verbose mode
wp audit --verbose

# Check which step is slow
```

**Common Slow Operations:**

- Orphaned data detection (large postmeta tables)
- Meta key analysis (millions of meta rows)

**Optimization:**

```php
// Reduce analysis depth
add_filter('wp_audit_config', function($config) {
    $config['analyze_top_meta_keys'] = 25; // Default: 50
    $config['analyze_top_tables'] = 50;    // Default: 100
    return $config;
});
```

---

### Issue: WP-CLI Command Not Found

**Cause:** Tool not installed or incorrect path

**Solution:**

```bash
# Verify plugin is active
wp plugin list

# Manual activation
wp plugin activate wp-audit-tool

# Check for class loading
wp eval 'echo class_exists("WP_Audit_Tool") ? "Loaded" : "Not Loaded";'
```

---

## Best Practices Summary

### ✅ Do's

1. **Always backup** before any cleanup operations
2. **Run regularly** (monthly or quarterly)
3. **Review trends** by comparing reports over time
4. **Start with high-priority** cleanup opportunities
5. **Test on staging** before production cleanup
6. **Monitor improvements** by re-auditing after cleanup

### ❌ Don'ts

1. **Don't run SQL blindly** - review queries first
2. **Don't clean without backup** - one mistake can break site
3. **Don't ignore warnings** - they indicate real issues
4. **Don't disable autoload** for frequently-used options
5. **Don't delete** revisions for posts still being edited
6. **Don't cleanup during peak traffic** - use off-hours

---

## Quick Reference Card

```bash
# Basic audit
wp audit

# Custom output directory
wp audit --output-dir=/custom/path

# Specific formats
wp audit --format=html,json

# Include SQL queries
wp audit --include-sql

# Verbose output
wp audit --verbose

# Check version
wp plugin list | grep audit

# View latest report
cat wp-content/audit-reports/audit-report_*.html

# Clean transients
wp transient delete --all --expired

# Clean revisions
wp post delete $(wp post list --post_type=revision --format=ids) --force

# Backup database
wp db export backup-$(date +%Y%m%d).sql
```

---

**Need More Help?**

- Check README.md for detailed documentation
- Review ARCHITECTURE.md for technical details
- Examine generated HTML reports for plugin-specific recommendations
