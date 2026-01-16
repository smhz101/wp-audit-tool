# Ultimate WP Audit Tool v2.0

**Enterprise-grade forensic audit system for WordPress installations**

Production-safe, step-based execution with comprehensive analysis across database, filesystem, security, performance, logs, hooks, cron, and more.

[![Version](https://img.shields.io/badge/version-2.0.0-blue.svg)](https://github.com/muzammil/ultimate-wp-audit-tool)
[![License](https://img.shields.io/badge/license-GPL--2.0%2B-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/php-%3E%3D7.4-8892BF.svg)](https://php.net/)
[![WordPress](https://img.shields.io/badge/wordpress-%3E%3D5.0-21759B.svg)](https://wordpress.org/)

---

## 🎯 What This Does

**Ultimate WP Audit Tool** performs a comprehensive, read-only forensic analysis of your WordPress installation, providing:

- **Database Forensics**: Growth patterns, orphaned data, autoload bloat, transients, revisions
- **Filesystem Health**: wp-content size breakdown, cache accumulation, backup files, log files, large files
- **Security Audit**: 10+ configuration checks, user analysis, vulnerability identification
- **Performance Scoring**: Weighted risk assessment across all factors, bottleneck identification
- **Plugin Impact**: Database footprint attribution per plugin
- **Log Intelligence**: Error clustering, issue prioritization, plugin error attribution
- **Hook Profiling**: Runtime callback density, heavy hook identification
- **Cron Analysis**: WP-Cron and Action Scheduler deep dive
- **Content Structure**: Post type health, meta bloat detection

**Output**: Enterprise-grade HTML reports + machine-readable JSON

---

## ✨ Key Features

### 🛡️ **Production-Safe**

- **READ-ONLY**: Zero data modification
- **Step-based execution**: Survives timeouts and refreshes
- **<5 second steps**: Won't block production traffic
- **WP Engine compatible**: No resource limits exceeded

### 📊 **Comprehensive Coverage**

- ✅ Database (tables, meta keys, orphaned data, growth patterns)
- ✅ Filesystem (size breakdown, cache, backups, logs, large files)
- ✅ Security (configuration audit, vulnerability scoring)
- ✅ Performance (weighted risk scoring, bottleneck identification)
- ✅ Plugins (database footprint, error attribution)
- ✅ Logs (error clustering, operational risk assessment)
- ✅ Hooks (runtime profiling, callback density)
- ✅ Cron (WP-Cron + Action Scheduler analysis)
- ✅ Content (post types, health scoring)

### 🎨 **Enterprise Reporting**

- **HTML Report**: Client-ready, visually rich forensic document
- **JSON Export**: Machine-readable data for custom processing
- **Live Progress**: Real-time execution updates in wp-admin
- **Risk Scoring**: Overall performance score (0-100) with risk level (LOW/MEDIUM/HIGH/CRITICAL)
- **Quick Wins**: Prioritized actions with effort/impact estimates
- **Executive Summary**: High-level overview with top issues

### ⚡ **Smart Execution**

- **Non-blocking**: REST API-based step execution
- **Resumable**: State persists across page refreshes
- **Progressive**: Live log console with step-by-step progress
- **Efficient**: Batched queries, depth-limited scans, result limits

---

## 📦 Installation

### Method 1: WordPress Admin (Recommended)

1. Download the plugin zip file
2. Go to **WordPress Admin → Plugins → Add New → Upload Plugin**
3. Upload and activate
4. Navigate to **WP Admin → Ultimate WP Audit**

### Method 2: Manual Upload

```bash
# Upload to your WordPress site
cd /path/to/wordpress/wp-content/plugins/
git clone https://github.com/muzammil/ultimate-wp-audit-tool.git
# Or upload the folder via FTP/SFTP

# Activate via WordPress admin or WP-CLI
wp plugin activate ultimate-wp-audit-tool
```

### Method 3: WP-CLI

```bash
wp plugin install https://github.com/muzammil/ultimate-wp-audit-tool/archive/main.zip --activate
```

---

## 🚀 Usage

### Via Admin UI (Primary Method)

1. Go to **WP Admin → Ultimate WP Audit**
2. Click **Start Audit**
3. Watch live progress as 18 steps execute
4. Review results in browser
5. Download HTML or JSON report

**Execution Time**: 30-120 seconds depending on site size

### Via WP-CLI

```bash
# Run full audit
wp audit run

# Output formats
wp audit run --format=json
wp audit run --format=html
```

---

## 📊 Sample Output

### Executive Summary

```
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
ULTIMATE WP AUDIT - EXECUTIVE SUMMARY
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

Site: My WordPress Site
Audit Date: 2024-01-15 14:30:00

📊 Overall Performance Score: 73/100 (MEDIUM RISK)
🔒 Security Score: 85/100 (5 vulnerabilities)
💾 Database Size: 1.2 GB
📁 Filesystem Size: 3.4 GB (2.1 GB cache)

🚨 TOP ISSUES:
1. [CRITICAL] Large cache accumulation (2.1 GB reclaimable)
2. [HIGH] Debug mode enabled in production
3. [HIGH] Excessive autoload data (1,200 KB)
4. [MEDIUM] 50+ active plugins
5. [MEDIUM] 15,000+ orphaned postmeta rows

🎯 QUICK WINS:
1. Enable object caching → 30-50% performance gain
2. Delete expired transients → Reduced DB queries
3. Optimize autoload options → Faster page loads
```

### Performance Factor Breakdown

| Factor     | Score  | Issues                                |
| ---------- | ------ | ------------------------------------- |
| Database   | 65/100 | Large autoload, excessive revisions   |
| Plugins    | 70/100 | High plugin count (52 active)         |
| Security   | 85/100 | Debug mode, no SSL enforcement        |
| Filesystem | 45/100 | Large cache (2.1 GB), 10 backup files |
| Caching    | 40/100 | No object cache, no page cache        |

---

## 🏗️ Architecture

### Step-Based Execution Model

```
┌─────────────────────────────────────┐
│   WP Admin UI / WP-CLI Entry Point  │
└─────────────┬───────────────────────┘
              │
              ▼
┌─────────────────────────────────────┐
│      WP_Audit_Controller             │
│  • Manages audit state               │
│  • Executes steps sequentially       │
│  • Persists state in wp_options      │
└─────────────┬───────────────────────┘
              │
              ▼
┌─────────────────────────────────────┐
│     18 Audit Steps (5s budget each) │
│  1. Database Overview                │
│  2. Table Analysis                   │
│  3. Meta Analysis                    │
│  4. Orphaned Data                    │
│  5. Revisions                        │
│  6. Autoload                         │
│  7. Transients                       │
│  8. Plugin Analysis                  │
│  9. Health Check                     │
│  10. Log Analysis                    │
│  11. Post Type Analysis              │
│  12. Hooks Analysis                  │
│  13. Cron Analysis                   │
│  14. Filesystem Analysis ⭐ NEW      │
│  15. Security Check ⭐ NEW           │
│  16. Performance Scoring ⭐ NEW      │
│  17. Cleanup Opportunities           │
│  18. Report Generation               │
└─────────────┬───────────────────────┘
              │
              ▼
┌─────────────────────────────────────┐
│   WP_Audit_Report_Generator          │
│  • Generates HTML report             │
│  • Generates JSON export             │
│  • Saves to wp-content/uploads/      │
└─────────────────────────────────────┘
```

### Analyzer Classes (v2.0)

| Class                               | Purpose               | Key Methods                                   |
| ----------------------------------- | --------------------- | --------------------------------------------- |
| `WP_Audit_Database_Analyzer`        | Database forensics    | `analyze()`, `detect_orphaned_data()`         |
| `WP_Audit_Plugin_Impact_Analyzer`   | Plugin DB attribution | `analyze()`, `attribute_tables_to_plugins()`  |
| `WP_Audit_WordPress_Health_Checker` | Core health checks    | `check()`, `check_constants()`                |
| `WP_Audit_Log_Analyzer`             | Log intelligence      | `analyze()`, `cluster_errors()`               |
| `WP_Audit_Post_Type_Analyzer`       | Content structure     | `analyze()`, `calculate_health_scores()`      |
| `WP_Audit_Hooks_Analyzer`           | Hook profiling        | `analyze()`, `profile_runtime_hooks()`        |
| `WP_Audit_Cron_Analyzer`            | Cron analysis         | `analyze()`, `analyze_action_scheduler()`     |
| `UWPAT_Filesystem_Analyzer` ⭐      | Filesystem health     | `analyze()`, `detect_cache_folders()`         |
| `UWPAT_Security_Checker` ⭐         | Security audit        | `analyze()`, `run_security_checks()`          |
| `UWPAT_Performance_Scorer` ⭐       | Performance scoring   | `calculate_score()`, `identify_bottlenecks()` |

---

## 🔧 Configuration

### Default Thresholds

Edit in `wp-audit-tool.php`:

```php
$config = [
    'batch_size' => 1000,
    'max_execution_time' => 300,
    'thresholds' => [
        'table_size_warning_mb' => 100,
        'table_size_critical_mb' => 500,
        'autoload_warning_kb' => 500,
        'autoload_critical_kb' => 1000,
        'revisions_warning' => 10,
        'revisions_critical' => 50,
        'transients_warning' => 1000,
        'transients_critical' => 5000,
        'cron_events_warning' => 50,
        'cron_events_critical' => 200,
    ],
];
```

### Output Location

```
wp-content/uploads/wp-audit-reports/
├── audit-report_2024-01-15_14-30-00.html
└── audit-report_2024-01-15_14-30-00.json
```

---

## 🔒 Security & Safety

### Safety Guarantees

✅ **No Data Modification**: Strictly read-only operations  
✅ **No Schema Changes**: No ALTER TABLE statements  
✅ **No Deletions**: No DELETE queries executed  
✅ **Capability Checks**: Requires `manage_options` capability  
✅ **Nonce Validation**: CSRF protection on all REST endpoints  
✅ **Time Limits**: Each step <5 seconds  
✅ **Memory Safe**: Batched queries, limited result sets  
✅ **Depth Limited**: Filesystem scans limited to 3 levels

### Production Compatibility

- ✅ **WP Engine**: Fully compatible
- ✅ **Kinsta**: Fully compatible
- ✅ **Cloudways**: Fully compatible
- ✅ **SiteGround**: Fully compatible
- ✅ **High-traffic sites**: Non-blocking execution

---

## 📋 Requirements

- **PHP**: 7.4 or higher
- **WordPress**: 5.0 or higher
- **MySQL/MariaDB**: Any version supported by WordPress
- **Permissions**: `manage_options` capability (Administrator role)

---

## 🆕 What's New in v2.0

### New Features

- ✨ **Filesystem Health Analysis**: Size breakdown, cache detection, backup files, log files, large files
- ✨ **Security Configuration Audit**: 10+ security checks, vulnerability scoring, remediation recommendations
- ✨ **Enhanced Performance Scoring**: Weighted 0-100 score across 8 factors, bottleneck identification, quick wins
- ✨ **Risk Level Assessment**: LOW/MEDIUM/HIGH/CRITICAL classification
- ✨ **Enhanced Executive Summary**: Includes filesystem, security scores, performance bottlenecks
- ✨ **Enhanced HTML Reports**: New sections for filesystem, security, performance

### Improvements

- 🎯 Better issue prioritization (top 10 vs. top 5)
- 🎯 Quick wins with effort/impact estimates
- 🎯 Performance factor breakdown with weights
- 🎯 Security scoring with severity levels
- 🎯 Filesystem growth risk identification

---

## 📖 Documentation

- **[Quick Start Guide](QUICKSTART.md)**: 5-minute setup
- **[Configuration Examples](CONFIGURATION-EXAMPLES.php)**: Custom thresholds
- **[Project Summary](PROJECT-SUMMARY.md)**: Technical overview
- **[File Index](FILE-INDEX.md)**: Codebase structure

---

## 🤝 Contributing

Contributions welcome! Please:

1. Fork the repository
2. Create a feature branch (`git checkout -b feature/amazing-feature`)
3. Commit changes (`git commit -m 'Add amazing feature'`)
4. Push to branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

---

## 📄 License

GPL-2.0+. See [LICENSE](LICENSE) for details.

---

## 👨‍💻 Author

**Muzammil**  
[Website](https://muzammil.dev) | [GitHub](https://github.com/muzammil)

---

## 🙏 Credits

Built with:

- WordPress Core APIs
- PHP 7.4+ features
- Modern ES6+ JavaScript
- REST API architecture

---

## ⚠️ Disclaimer

This tool is provided "as-is" without warranty. Always test on staging before running on production sites. While designed to be read-only and safe, always maintain backups.

---

**Last Updated**: January 2024  
**Version**: 2.0.0
