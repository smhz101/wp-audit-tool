# WP Audit Tool - Visual Architecture Guide

## System Overview

```
┌─────────────────────────────────────────────────────────────────┐
│                      WordPress Admin UI                         │
│  ┌─────────────────────────────────────────────────────────┐   │
│  │  WP Audit Menu Page                                     │   │
│  │  • Progress Bar (0-100%)                                │   │
│  │  • Step Status List (12 steps)                         │   │
│  │  • Activity Log (real-time)                            │   │
│  │  • Executive Summary Cards                             │   │
│  │  • Download Links (HTML/JSON)                          │   │
│  └─────────────────────────────────────────────────────────┘   │
└─────────────────────────────────────────────────────────────────┘
                              ▲ │
                              │ │ AJAX/REST API
                              │ ▼
┌─────────────────────────────────────────────────────────────────┐
│                     REST API Layer                              │
│  ┌────────────┬──────────────┬────────────┬──────────────┐    │
│  │POST /start │POST /step    │GET /status │POST /cancel  │    │
│  │            │              │            │GET /results  │    │
│  └────────────┴──────────────┴────────────┴──────────────┘    │
│                    ▲ Security: Nonce + manage_options           │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                   Audit Controller                              │
│  ┌─────────────────────────────────────────────────────────┐   │
│  │  State Manager (wp_options: wp_audit_state)            │   │
│  │  • status: idle|running|completed|error                │   │
│  │  • current_step: step_N                                │   │
│  │  • completed_steps: []                                 │   │
│  │  • progress: 0-100                                     │   │
│  │  • data: {...accumulated results...}                   │   │
│  └─────────────────────────────────────────────────────────┘   │
│                                                                  │
│  ┌──────────────────────────────────────────────────────┐      │
│  │  Step Executor                                       │      │
│  │  • execute_next_step()                              │      │
│  │  • Calls individual step methods                    │      │
│  │  • Updates state after each step                    │      │
│  │  • Calculates progress                              │      │
│  └──────────────────────────────────────────────────────┘      │
└─────────────────────────────────────────────────────────────────┘
                              │
            ┌─────────────────┼─────────────────┐
            │                 │                 │
            ▼                 ▼                 ▼
┌──────────────────┐ ┌──────────────────┐ ┌──────────────────┐
│ Database         │ │ Plugin Impact    │ │ Health Checker   │
│ Analyzer         │ │ Analyzer         │ │                  │
│                  │ │                  │ │                  │
│ • Overview       │ │ • Plugin List    │ │ • WP Version     │
│ • Tables         │ │ • DB Footprint   │ │ • PHP Config     │
│ • Meta Keys      │ │ • Cron Jobs      │ │ • MySQL Config   │
│ • Orphaned Data  │ │ • Logging        │ │ • Caching        │
│ • Revisions      │ │ • High Impact    │ │ • File Perms     │
│ • Autoload       │ │ • Recommendations│ │ • Environment    │
│ • Transients     │ │                  │ │                  │
└──────────────────┘ └──────────────────┘ └──────────────────┘
            │                 │                 │
            └─────────────────┼─────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                  Audit Orchestrator                             │
│  • Aggregates data from all analyzers                          │
│  • Calculates performance metrics                              │
│  • Identifies cleanup opportunities                            │
│  • Generates executive summary                                 │
│  • Compiles recommendations                                    │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│                  Report Generator                               │
│  • HTML Report (styled, client-ready)                          │
│  • JSON Export (machine-readable)                              │
│  • Saves to: wp-content/uploads/wp-audit-reports/             │
│  • Protected by .htaccess                                      │
└─────────────────────────────────────────────────────────────────┘
```

## Execution Timeline

```
Time:  0s    10s   20s   30s   40s   50s   60s   70s   80s   90s
       │     │     │     │     │     │     │     │     │     │
Step 1 █████│                                                  (5%)
Step 2      █████████████████│                                (15%)
Step 3                       ████████████│                    (10%)
Step 4                                   ████████│            (8%)
Step 5                                           ███████│     (7%)
Step 6                                                  ████│ (5%)
Step 7                                                      ████│(5%)
Step 8                                                          ████│(5%)
Step 9                                                              ████████████│(10%)
Step 10                                                                         ████│(5%)
Step 11                                                                             ████████████│(10%)
Step 12                                                                                         █████████████████│(15%)
                                                                                                                 └─ COMPLETE! ✅

Total: ~60-90 seconds for typical WordPress site
```

## The 12 Steps

```
┌──────────┬──────────────────────┬──────────┬──────────────────────┐
│  Step    │  Name                │  Weight  │  Purpose             │
├──────────┼──────────────────────┼──────────┼──────────────────────┤
│  1       │  Database Overview   │  5%      │  Basic DB stats      │
│  2       │  Table Analysis      │  15%     │  Detailed table scan │
│  3       │  Meta Keys           │  10%     │  postmeta patterns   │
│  4       │  Orphaned Data       │  8%      │  Find disconnected   │
│  5       │  Revisions           │  7%      │  Post revisions      │
│  6       │  Autoload Options    │  5%      │  Options bloat       │
│  7       │  Transients          │  5%      │  Expired transients  │
│  8       │  Plugin List         │  5%      │  Installed plugins   │
│  9       │  Plugin Footprint    │  10%     │  DB usage by plugin  │
│  10      │  Cron Jobs           │  5%      │  Scheduled tasks     │
│  11      │  Health Check        │  10%     │  WP environment      │
│  12      │  Final Report        │  15%     │  Generate reports    │
└──────────┴──────────────────────┴──────────┴──────────────────────┘
                                              Total Weight: 100%
```

## State Machine

```
        ┌─────┐
        │IDLE │ ← No audit running, ready to start
        └─────┘
           │
           │ User clicks "Start Audit"
           │ POST /wp-audit/v1/start
           ▼
      ┌─────────┐
      │RUNNING  │ ← Executing steps 1-12
      └─────────┘    (POST /wp-audit/v1/step every 1s)
           │
           ├──────┐
           │      │ For each step:
           │      │ • Execute analyzer method
           │      │ • Store results in state
           │      │ • Update progress percentage
           │      └──┐ Continue to next step
           │         │
           │◄────────┘
           │
           ├─────────────────┐
           │                 │
           │ All 12          │ Step fails
           │ steps OK        │ with error
           │                 │
           ▼                 ▼
     ┌───────────┐      ┌───────┐
     │COMPLETED  │      │ERROR  │
     └───────────┘      └───────┘
         │                  │
         │ • Show           │ • Show error
         │   summary        │   message
         │ • Download       │ • Log details
         │   reports        │ • Allow retry
         ▼                  ▼
     ┌─────┐            ┌─────┐
     │IDLE │            │IDLE │
     └─────┘            └─────┘
         │                  │
         └──────────────────┘
                │
                ▼
         Ready for new audit
```

## Data Flow

```
STEP 1-11: Individual Analysis
    │
    ├─→ Database Analyzer executes query
    ├─→ Returns raw data array
    └─→ Controller stores in state['data'][step_name]

STEP 12: Finalization
    │
    ├─→ Orchestrator reads all state['data']
    │       ├─ Aggregate statistics
    │       ├─ Calculate metrics
    │       ├─ Identify opportunities
    │       └─ Generate summary
    │
    └─→ Report Generator
            ├─→ HTML Report (styled, charts, colors)
            └─→ JSON Report (raw data, machine-readable)

Download
    │
    ├─→ Admin UI displays links
    └─→ User clicks → WordPress serves file (authenticated)
```

## Security Layers

```
Request Flow through Security Checks:

┌────────────────────────────────────────────────────────┐
│ 1️⃣ WordPress Authentication                           │
│    • User must be logged in                           │
│    • Valid WordPress session                          │
│    • Cookie verification                              │
└────────────────────────────────────────────────────────┘
                    │ PASS ✓
                    ▼
┌────────────────────────────────────────────────────────┐
│ 2️⃣ Capability Check                                   │
│    • current_user_can('manage_options')               │
│    • Must be Administrator role                       │
│    • Editors/Authors/Contributors blocked             │
└────────────────────────────────────────────────────────┘
                    │ PASS ✓
                    ▼
┌────────────────────────────────────────────────────────┐
│ 3️⃣ Nonce Validation                                   │
│    • X-WP-Nonce header required                       │
│    • wp_verify_nonce() checks token                   │
│    • Expires after 24 hours                           │
│    • Unique per user + session                        │
└────────────────────────────────────────────────────────┘
                    │ PASS ✓
                    ▼
┌────────────────────────────────────────────────────────┐
│ 4️⃣ REST Permission Callback                           │
│    • Executed on every endpoint call                  │
│    • Returns true/false                               │
│    • WP_Error if unauthorized                         │
└────────────────────────────────────────────────────────┘
                    │ PASS ✓
                    ▼
┌────────────────────────────────────────────────────────┐
│ 5️⃣ Report File Protection                             │
│    • .htaccess in report directory                    │
│    • Denies direct HTTP access                        │
│    • Files served through WordPress only              │
│    • Download requires authentication                 │
└────────────────────────────────────────────────────────┘
                    │ PASS ✓
                    ▼
              EXECUTE REQUEST ✅
```

## Memory Usage Pattern

```
Memory Usage During Audit:

Memory
(MB)
  │
150│                                              ╱──╲
   │                                            ╱    ╲      Peak during
120│                                          ╱        ╲    report generation
   │                                        ╱            ╲
 90│                           ╱──────────╱              ╲
   │                         ╱                            ╲
 60│        ╱───────────────╱                              ╲
   │      ╱              Steady processing                  ╲
 30│────╱                                                    ╲────
   │  Initial                                             Release
  0└───────────────────────────────────────────────────────────▶
     1  2  3  4  5  6  7  8  9  10 11 12                    Time

     Phase 1 (Steps 1-2):   Load analyzers, connect DB (↑)
     Phase 2 (Steps 3-9):   Process data, stable memory
     Phase 3 (Steps 10-11): Health checks, slight increase
     Phase 4 (Step 12):     Generate reports, peak memory (↑↑)
     Complete:              Memory released, cleanup (↓)
```

## File Organization

```
wp-audit-tool/
│
├── 📦 CORE FILES
│   ├── wp-audit-tool.php              ⭐ Plugin bootstrap + REST routes
│   ├── install.sh                     Installation helper script
│   └── LICENSE                        GPL-2.0+ license
│
├── 🔍 ANALYZER CLASSES (Data Collection)
│   ├── class-database-analyzer.php    📊 Tables, meta, orphans, revisions
│   ├── class-plugin-impact-analyzer.php 🔌 Plugins, cron, DB footprint
│   └── class-wordpress-health-checker.php 💊 Environment, config, health
│
├── ⚙️ ORCHESTRATION (Processing & Control)
│   ├── class-audit-controller.php     ⭐ NEW: Step-based execution engine
│   ├── class-audit-orchestrator.php   🎯 Data aggregation, metrics
│   └── class-report-generator.php     📄 HTML/JSON report generation
│
├── 🎨 ADMIN INTERFACE (User Interaction)
│   ├── admin/
│   │   └── class-admin-ui.php         ⭐ NEW: WordPress admin page
│   └── assets/
│       ├── js/
│       │   └── audit-progress.js      ⭐ NEW: Real-time progress tracking
│       └── css/
│           └── admin-style.css        ⭐ NEW: UI styling (800+ lines)
│
└── 📚 DOCUMENTATION
    ├── README.md                       Main documentation (UPDATED)
    ├── ADMIN-UI-GUIDE.md              ⭐ NEW: Complete admin UI guide
    ├── REFACTORING-SUMMARY.md         ⭐ NEW: Technical refactoring details
    ├── COMPLETE.md                     ⭐ NEW: Quick reference guide
    ├── ARCHITECTURE-VISUAL.md          ⭐ THIS FILE
    ├── QUICKSTART.md                   Quick start guide
    ├── PROJECT-SUMMARY.md              Project overview
    └── CONFIGURATION-EXAMPLES.php      Configuration examples

⭐ = NEW or UPDATED in v1.0.0
```

## Component Dependencies

```
┌─────────────────────────────────────────────────────────┐
│ wp-audit-tool.php (Main Plugin Entry Point)            │
│ • Loads all classes                                     │
│ • Registers WordPress hooks                             │
│ • Defines REST API routes                               │
│ • Handles activation/deactivation                       │
└─────────────────────────────────────────────────────────┘
            │
            │ Initializes & Coordinates:
            │
            ├─────────────────────────┬──────────────────┬────────────────┐
            ▼                         ▼                  ▼                ▼
┌────────────────────┐  ┌────────────────────┐  ┌────────────────┐  ┌──────────────┐
│ Audit Controller   │  │ Admin UI           │  │ Report Gen     │  │ WP-CLI       │
│ ✨ ORCHESTRATES    │  │ 🎨 RENDERS UI      │  │ 📄 OUTPUTS     │  │ 💻 CLI MODE  │
│                    │  │                    │  │                │  │              │
│ DEPENDS ON:        │  │ DEPENDS ON:        │  │ DEPENDS ON:    │  │ USES:        │
│ • DB Analyzer      │  │ • Controller       │  │ • (None)       │  │ • Controller │
│ • Plugin Analyzer  │  │   (for state)      │  │   (Independent)│  │ • Orch.      │
│ • Health Checker   │  │                    │  │                │  │              │
│ • Orchestrator     │  │                    │  │                │  │              │
│ • Report Generator │  │                    │  │                │  │              │
└────────────────────┘  └────────────────────┘  └────────────────┘  └──────────────┘
            │                      │
            │                      ▼
            │           ┌──────────────────────┐
            │           │ audit-progress.js    │
            │           │ 🎮 FRONTEND CONTROL  │
            │           │                      │
            │           │ • Polls REST API     │
            │           │ • Updates progress   │
            │           │ • Handles buttons    │
            │           │ • Shows results      │
            │           └──────────────────────┘
            │                      │
            └──────────────────────┘
                      │
                      ▼ REST API Calls
            ┌──────────────────────┐
            │ POST /start          │
            │ POST /step           │
            │ GET  /status         │
            │ POST /cancel         │
            │ GET  /results        │
            └──────────────────────┘
```

## Success Indicators

```
✅ SUCCESSFUL AUDIT
   ├─ All 12 steps completed
   ├─ Progress bar = 100%
   ├─ Status = 'completed'
   ├─ Executive summary displayed
   │  ├─ Database size shown
   │  ├─ Health score (0-100)
   │  ├─ Risk level (LOW/MEDIUM/HIGH)
   │  └─ Potential savings calculated
   ├─ Reports generated
   │  ├─ HTML report (client-ready)
   │  └─ JSON export (machine-readable)
   ├─ Download links active
   └─ Activity log shows all steps ✓

⚠️ PARTIAL SUCCESS / WARNINGS
   ├─ Some steps completed
   ├─ Progress < 100%
   ├─ Warning messages in log
   ├─ Partial data available
   └─ Recommended action:
       ├─ Review activity log
       ├─ Check for specific errors
       └─ Retry if needed

❌ FAILURE / ERROR
   ├─ Status = 'error'
   ├─ Error message displayed
   ├─ Activity log shows failure point
   ├─ No reports generated
   ├─ State preserved for debugging
   └─ Required action:
       ├─ Read error message carefully
       ├─ Check PHP error log
       ├─ Verify database connectivity
       ├─ Clear state: wp option delete wp_audit_state
       └─ Retry audit
```

## REST API Request/Response Examples

### Start Audit

**Request:**

```javascript
POST /wp-json/wp-audit/v1/start
Headers:
  X-WP-Nonce: abc123xyz...
  Content-Type: application/json
```

**Response:**

```json
{
	"success": true,
	"message": "Audit started successfully",
	"state": {
		"status": "running",
		"progress": 0,
		"current_step": "step_1",
		"start_time": 1704067200
	}
}
```

### Execute Step

**Request:**

```javascript
POST /wp-json/wp-audit/v1/step
Headers:
  X-WP-Nonce: abc123xyz...
```

**Response (Step Complete):**

```json
{
	"success": true,
	"completed": false,
	"step": "step_3",
	"progress": 30,
	"message": "Meta keys analysis complete",
	"current_step": "step_4"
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

### Get Status

**Request:**

```javascript
GET /wp-json/wp-audit/v1/status
Headers:
  X-WP-Nonce: abc123xyz...
```

**Response:**

```json
{
	"status": "running",
	"progress": 42,
	"current_step": "step_5",
	"completed_steps": ["step_1", "step_2", "step_3", "step_4"],
	"start_time": 1704067200,
	"elapsed": 45
}
```

---

## Quick Reference

### Key Concepts

- **Non-Blocking Execution**: Each step runs independently in < 5 seconds
- **State Persistence**: Audit state stored in `wp_options`, survives page reloads
- **Progress Tracking**: Visual progress bar updated after each step
- **Real-Time Updates**: JavaScript polls every 1 second for status
- **Security First**: Admin-only, nonce-protected, report files secured

### File Locations

- **Plugin**: `wp-content/plugins/wp-audit-tool/`
- **Reports**: `wp-content/uploads/wp-audit-reports/`
- **State**: `wp_options` table, key `wp_audit_state`
- **Admin Page**: WordPress Admin → WP Audit

### Time Estimates

- **Small Site** (< 100MB): ~30 seconds
- **Medium Site** (1-5GB): ~60 seconds
- **Large Site** (> 5GB): ~90 seconds
- **Per Step**: < 5 seconds

### Browser Requirements

- Modern browser (Chrome, Firefox, Safari, Edge)
- JavaScript enabled
- Cookies enabled (WordPress session)
- Administrator account

---

**Version:** 1.0.0  
**Last Updated:** January 2024  
**Author:** Senior WordPress Performance Engineer
