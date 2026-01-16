# WordPress Audit Tool - Admin UI Guide

## Overview

The WP Audit Tool now features a modern, real-time WordPress admin interface that eliminates the need for CLI access. The audit runs in discrete steps with live progress tracking, making it suitable for large databases and shared hosting environments.

---

## Installation & Setup

### Quick Start

1. **Upload** the plugin to `wp-content/plugins/wp-audit-tool/`
2. **Activate** via WordPress Admin → Plugins or run: `wp plugin activate wp-audit-tool`
3. **Access** via WordPress Admin → WP Audit (look for the analytics icon in sidebar)
4. **Click** "Start Audit" and watch the progress

### What Happens on Activation?

- Creates output directory: `wp-content/uploads/wp-audit-reports/`
- Adds `.htaccess` protection to prevent direct file access
- Registers REST API endpoints for step execution
- Adds admin menu item with analytics icon

---

## How It Works

### Architecture

The audit runs in **12 discrete steps**, each taking less than 5 seconds:

1. **Database Overview** - Size, table count, basic stats
2. **Table Analysis** - Detailed table-by-table breakdown
3. **Meta Keys Analysis** - postmeta, usermeta, commentmeta patterns
4. **Orphaned Data Detection** - Finds data without parent records
5. **Revisions Analysis** - Post revisions and autosaves
6. **Autoload Analysis** - Options table autoload optimization
7. **Transients Analysis** - Expired and valid transients
8. **Plugin List** - Installed and active plugins
9. **Plugin Database Footprint** - Maps tables to plugins
10. **Cron Jobs** - Scheduled tasks analysis
11. **Health Check** - WordPress environment assessment
12. **Final Report** - Consolidates results and generates files

### Execution Flow

```
User clicks "Start Audit"
     ↓
JavaScript calls REST: POST /wp-audit/v1/start
     ↓
Controller initializes audit state (stored in wp_options)
     ↓
JavaScript polls REST: POST /wp-audit/v1/step (every 1 second)
     ↓
Controller executes next step, updates state
     ↓
JavaScript updates progress bar and step status
     ↓
(Repeat until all 12 steps complete)
     ↓
Controller generates HTML + JSON reports
     ↓
JavaScript displays summary and download links
```

### State Management

**Option Key:** `wp_audit_state`  
**Storage:** WordPress `wp_options` table  
**Persistence:** Survives page reloads and connection interruptions

**State Structure:**

```php
[
    'status' => 'running',           // idle, running, completed, error
    'current_step' => 'step_3',      // Current step identifier
    'completed_steps' => [],         // Array of completed step IDs
    'progress' => 25,                // Percentage (0-100)
    'start_time' => 1234567890,      // Unix timestamp
    'data' => [],                    // Accumulated results
    'error' => null,                 // Error message if failed
    'report_files' => []             // Generated report paths
]
```

---

## REST API Endpoints

### 1. Start Audit

**Endpoint:** `POST /wp-json/wp-audit/v1/start`  
**Permission:** `manage_options` capability  
**Nonce:** Required (`X-WP-Nonce` header)

**Response:**

```json
{
	"success": true,
	"message": "Audit started",
	"state": {
		"status": "running",
		"progress": 0,
		"current_step": "step_1"
	}
}
```

### 2. Execute Next Step

**Endpoint:** `POST /wp-json/wp-audit/v1/step`  
**Permission:** `manage_options` capability  
**Nonce:** Required

**Response (Step Complete):**

```json
{
	"success": true,
	"completed": false,
	"step": "step_3",
	"progress": 25,
	"message": "Meta keys analysis complete"
}
```

**Response (All Complete):**

```json
{
	"success": true,
	"completed": true,
	"progress": 100,
	"message": "Audit completed successfully",
	"report_files": {
		"html": "/path/to/report.html",
		"json": "/path/to/report.json"
	}
}
```

### 3. Get Current Status

**Endpoint:** `GET /wp-json/wp-audit/v1/status`  
**Permission:** `manage_options` capability  
**Nonce:** Required

**Response:**

```json
{
	"status": "running",
	"progress": 42,
	"current_step": "step_5",
	"completed_steps": ["step_1", "step_2", "step_3", "step_4"]
}
```

### 4. Cancel Running Audit

**Endpoint:** `POST /wp-json/wp-audit/v1/cancel`  
**Permission:** `manage_options` capability  
**Nonce:** Required

**Response:**

```json
{
	"success": true,
	"message": "Audit cancelled"
}
```

### 5. Get Full Results

**Endpoint:** `GET /wp-json/wp-audit/v1/results`  
**Permission:** `manage_options` capability  
**Nonce:** Required

**Response:**

```json
{
  "executive_summary": {
    "site_name": "Example Site",
    "database_size": {"total_gb": "2.45", "total_mb": 2508},
    "health_score": 72,
    "risk_level": "MEDIUM",
    "potential_savings": {"mb": 412, "gb": "0.40"}
  },
  "database_overview": {...},
  "plugin_analysis": {...}
}
```

---

## User Interface Components

### 1. Progress Section

- **Overall Progress Bar** - Animated bar showing 0-100%
- **Status Badge** - Color-coded (gray=idle, blue=running, green=complete, red=error)
- **Current Step** - Live-updating step description
- **Elapsed Time** - Real-time counter (MM:SS format)

### 2. Steps List

Visual representation of all 12 steps with states:

- **Pending** - Gray icon, waiting to run
- **Running** - Blue spinning icon, currently executing
- **Complete** - Green checkmark, finished successfully
- **Error** - Red X, step failed

### 3. Activity Log

Real-time scrolling log showing:

- Audit started
- Each step completion
- Errors and warnings
- Final completion

### 4. Results Section

Displays after audit completes:

**Executive Summary Cards:**

- Database Size (GB)
- Health Score (/100)
- Risk Level (color-coded)
- Potential Savings (GB)

**Download Links:**

- HTML Report (styled, client-ready)
- JSON Report (machine-readable)

### 5. Previous Results

Shows timestamp and links to most recent audit report.

---

## Customization

### Add Custom Steps

Edit [`includes/class-audit-controller.php`](includes/class-audit-controller.php):

```php
// 1. Add to steps array
private $steps = [
    'step_13' => [
        'label' => 'Custom Analysis',
        'weight' => 8,
        'method' => 'step_custom_analysis'
    ],
];

// 2. Implement method
private function step_custom_analysis() {
    // Your analysis code here
    $result = ['custom' => 'data'];

    $this->state['data']['custom_analysis'] = $result;
    $this->log_step_complete('Custom analysis complete');
}
```

### Modify UI

Edit [`admin/class-admin-ui.php`](admin/class-admin-ui.php):

- Change `render_page()` for HTML structure
- Modify `enqueue_assets()` to add custom CSS/JS

Edit [`assets/css/admin-style.css`](assets/css/admin-style.css):

- Customize colors, fonts, layouts
- CSS variables at top for easy theming:
  ```css
  :root {
  	--wp-audit-primary: #0073aa;
  	--wp-audit-success: #46b450;
  	--wp-audit-warning: #f0ad4e;
  	--wp-audit-error: #dc3232;
  }
  ```

### Extend JavaScript

Edit [`assets/js/audit-progress.js`](assets/js/audit-progress.js):

- Add custom event handlers
- Modify polling interval (default: 1000ms)
- Customize result rendering

---

## Security

### Authentication & Authorization

- All endpoints require `manage_options` capability (admin only)
- WordPress nonce validation on every request
- REST API permission callbacks enforce user checks

### Report Protection

- Reports stored in `wp-content/uploads/wp-audit-reports/`
- `.htaccess` blocks direct file access
- Download links generated through WordPress (authenticated)
- Non-admin users cannot view or download reports

### Data Safety

- **100% READ-ONLY** - No database modifications
- No `UPDATE`, `DELETE`, or `INSERT` queries
- Only `SELECT` statements for analysis
- Original batch execution preserved in CLI mode

---

## Troubleshooting

### "Start Audit" Button Does Nothing

**Check:**

1. Browser console for JavaScript errors
2. REST API is enabled: `wp option get rest_api_enabled`
3. Permalink structure is set (required for REST API)

**Solution:**

```bash
# Enable REST API
wp rewrite flush

# Check if endpoints are registered
curl -X GET https://yoursite.com/wp-json/wp-audit/v1/status
```

### Steps Hang or Timeout

**Cause:** Step exceeds 5-second execution limit

**Solution:** Edit step method in `class-audit-controller.php`:

- Add pagination for large datasets
- Implement batching for expensive queries
- Increase PHP `max_execution_time` if needed

### Progress Stuck at 0%

**Check:**

1. Audit state in database: `wp option get wp_audit_state`
2. PHP errors in WordPress debug log
3. Server error logs

**Solution:**

```bash
# Reset stuck audit
wp option delete wp_audit_state

# Or via MySQL
DELETE FROM wp_options WHERE option_name = 'wp_audit_state';
```

### Reports Not Downloading

**Check:**

1. Directory permissions: `wp-content/uploads/wp-audit-reports/`
2. `.htaccess` file exists in report directory
3. Web server has write access

**Solution:**

```bash
# Set permissions
chmod 755 wp-content/uploads/wp-audit-reports
chmod 644 wp-content/uploads/wp-audit-reports/.htaccess

# Regenerate .htaccess
wp plugin deactivate wp-audit-tool
wp plugin activate wp-audit-tool
```

---

## Performance Considerations

### Large Databases (> 5GB)

- Each step limited to <5 seconds
- Total audit time: typically 30-90 seconds
- No memory exhaustion issues
- Safe for shared hosting

### Concurrent Audits

- Only one audit can run at a time
- Starting a new audit cancels previous one
- State stored per-site (multisite compatible)

### Caching

- No caching of audit results
- Every audit runs fresh analysis
- Previous results available for comparison

---

## Integration Examples

### Scheduled Audits (WP-Cron)

```php
// Add to theme functions.php or custom plugin
add_action('init', function() {
    if (!wp_next_scheduled('weekly_audit')) {
        wp_schedule_event(time(), 'weekly', 'weekly_audit');
    }
});

add_action('weekly_audit', function() {
    if (class_exists('WP_Audit_Controller')) {
        $controller = new WP_Audit_Controller();
        $controller->run_full_audit();
    }
});
```

### CI/CD Integration

```bash
#!/bin/bash
# Trigger audit via REST API

SITE_URL="https://example.com"
AUTH_TOKEN="your_application_password_here"

# Start audit
curl -X POST "$SITE_URL/wp-json/wp-audit/v1/start" \
  -u "admin:$AUTH_TOKEN"

# Wait for completion
while true; do
  STATUS=$(curl -s "$SITE_URL/wp-json/wp-audit/v1/status" -u "admin:$AUTH_TOKEN" | jq -r '.status')
  if [ "$STATUS" == "completed" ]; then
    break
  fi
  sleep 5
done

# Download results
curl -s "$SITE_URL/wp-json/wp-audit/v1/results" -u "admin:$AUTH_TOKEN" > audit-results.json
```

### Monitoring Integration

```javascript
// Node.js example - Monitor health score
const axios = require('axios');

async function checkSiteHealth() {
	const response = await axios.get(
		'https://example.com/wp-json/wp-audit/v1/results',
		{
			auth: { username: 'admin', password: 'app_password' },
		}
	);

	const healthScore = response.data.executive_summary.health_score;

	if (healthScore < 60) {
		// Send alert to monitoring system
		console.error(`⚠️ Health score critical: ${healthScore}/100`);
	}
}
```

---

## Comparison: CLI vs Admin UI

| Feature                   | WP-CLI Mode               | Admin UI Mode                |
| ------------------------- | ------------------------- | ---------------------------- |
| **Access**                | Terminal required         | Browser only                 |
| **Execution**             | Blocking (single process) | Non-blocking (step-based)    |
| **Timeout Risk**          | High on large DBs         | None (5s per step)           |
| **Progress Tracking**     | Console output            | Live UI updates              |
| **User-Friendly**         | Technical users           | All administrators           |
| **Hosting Compatibility** | Requires CLI access       | Works everywhere             |
| **Report Access**         | File system               | Download links               |
| **Cancellation**          | CTRL+C                    | Cancel button                |
| **Speed**                 | Faster (no API overhead)  | Slightly slower (REST calls) |

**Recommendation:** Use Admin UI for production sites, CLI for development/debugging.

---

## Credits

**Author:** Senior WordPress Performance Engineer  
**Version:** 1.0.0  
**License:** GPL-2.0+  
**Repository:** [Add your repo URL here]

---

## Support

For issues, feature requests, or questions:

1. Check [TROUBLESHOOTING.md](TROUBLESHOOTING.md)
2. Review [FAQ.md](FAQ.md)
3. Open an issue on GitHub
4. Contact: [your-email@example.com]

---

**Last Updated:** 2024-01-XX
