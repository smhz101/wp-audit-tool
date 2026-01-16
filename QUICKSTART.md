# WP Audit Tool - Quick Start Guide

## ⚡ Installation (5 minutes)

### Step 1: Upload Files

```bash
# Via SFTP/SSH - Upload to:
/wp-content/mu-plugins/wp-audit-tool/

# Or via WP Engine Git:
git add wp-audit-tool/
git commit -m "Add audit tool"
git push wpengine master
```

### Step 2: Verify Installation

```bash
# Check if tool is loaded
wp plugin list | grep audit

# Or via SSH:
ls -la wp-content/mu-plugins/wp-audit-tool/
```

---

## 🚀 Run Your First Audit (2 minutes)

### Quick Command

```bash
wp audit
```

That's it! The tool will:

- Analyze your entire database
- Generate HTML and JSON reports
- Display summary in console

### Expected Output

```
===========================================
WordPress Database & Performance Audit
===========================================

DATABASE ANALYSIS
  → Analyzing database structure...
  → Scanning all database tables...
  ✓ Database analysis complete

[... more progress ...]

✓ Audit completed in 45.3 seconds

Reports generated:
  - html: /wp-content/audit-reports/audit-report_2026-01-15_14-30-22.html
  - json: /wp-content/audit-reports/audit-report_2026-01-15_14-30-22.json
```

---

## 📊 View Results

### Option 1: Download HTML Report

```bash
# Via WP Engine SFTP
# Download: wp-content/audit-reports/audit-report_*.html

# Via command line
scp user@server:~/wp-content/audit-reports/*.html ./
```

### Option 2: View JSON Directly

```bash
cat wp-content/audit-reports/audit-report_*.json | jq '.executive_summary'
```

### Option 3: Via Browser (if enabled)

Navigate to: **WordPress Admin → Tools → Database Audit**

---

## 🎯 Understanding Your Results

### Health Score

- **90+**: 🟢 Excellent - Keep it up!
- **70-89**: 🟡 Good - Minor optimizations available
- **50-69**: 🟠 Fair - Cleanup recommended
- **<50**: 🔴 Poor - Action needed

### Risk Level

| Risk     | Action Required         |
| -------- | ----------------------- |
| LOW      | Monitor monthly         |
| MEDIUM   | Optimize within 30 days |
| HIGH     | Address within 7 days   |
| CRITICAL | Immediate action        |

### Top Metrics to Check

1. **Database Size** - How large is your database?
2. **Potential Savings** - How much can be reclaimed?
3. **Postmeta Ratio** - Should be < 5:1
4. **Autoload Size** - Should be < 500 KB
5. **Orphaned Data** - Should be minimal

---

## 🧹 Next Steps

### If Health Score > 70

✅ You're good! Schedule monthly audits for monitoring.

### If Health Score 50-70

1. Review "Quick Wins" in the report
2. Clean expired transients (safe)
3. Review autoload options
4. Consider enabling object cache

### If Health Score < 50

1. **BACKUP DATABASE** immediately
2. Review all "CRITICAL" items in report
3. Test cleanup on staging first
4. Consider professional optimization

---

## 🔧 Common Issues

### "No reports generated"

```bash
# Check output directory exists and is writable
ls -la wp-content/audit-reports/
chmod 755 wp-content/audit-reports/
```

### "Timeout errors"

```bash
# Increase execution time
php -d max_execution_time=600 /usr/local/bin/wp audit
```

### "Memory errors"

```bash
# Increase memory
php -d memory_limit=1024M /usr/local/bin/wp audit
```

---

## 📞 Need Help?

### Check the logs

```bash
tail -f wp-content/debug.log
```

### Verbose mode

```bash
wp audit --debug
```

### Read full documentation

See `README.md` for complete details

---

## ⚠️ Safety Reminder

**This tool is READ-ONLY**

- No data is modified
- No tables are altered
- Completely safe to run on production

Any cleanup requires manual action on your part.

---

## 🎓 Pro Tips

### Tip 1: Schedule Regular Audits

```bash
# Add to cron (1st of each month at 2 AM)
0 2 1 * * /usr/local/bin/wp audit --path=/var/www/html
```

### Tip 2: Compare Over Time

```bash
# Keep historical reports
mkdir ~/audit-history
cp wp-content/audit-reports/*.json ~/audit-history/
```

### Tip 3: Share with Team

```bash
# Generate client-ready report
wp audit --format=html
# Email the HTML file to stakeholders
```

### Tip 4: Monitor Specific Plugins

After installing new plugins, run an audit to see their database impact:

```bash
wp plugin install some-plugin --activate
wp audit --format=json | jq '.plugins.plugin_database_footprint'
```

---

**You're all set! Run `wp audit` and get insights into your WordPress database.**

_Questions? See README.md for full documentation._
