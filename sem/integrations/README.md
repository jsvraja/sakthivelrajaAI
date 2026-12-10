# Phase 2: ad platform integrations

Phase 1 exports CSV files that the owner uploads by hand. Phase 2 will push the **same plan object**
straight to the ad platforms. The adapters here already define that contract so the UI and planner
don't need to change.

| File | Platform | API | Needs |
| --- | --- | --- | --- |
| `Integrations::googleOperations` | Google Ads | Google Ads API (REST `googleads.googleapis.com`) | Developer token (Basic access), OAuth client, login customer ID |
| `Integrations::metaOperations` | Meta | Marketing API (Graph `act_<id>/campaigns`, `adsets`, `ads`) | Meta app, System User token with `ads_management`, ad account ID, Page ID |

## Safety rules (built into `Integrations.php`)

1. **AI suggests, the owner approves.** `Integrations::publish()` refuses to run without an explicit `approvedBy` and a plan hash that matches what the owner saw.
2. **Everything is created PAUSED.** Enabling spend is a separate, explicit action.
3. **Budget caps.** `MAX_DAILY_BUDGET` in config.php hard-limits any budget the AI proposes.
4. **Dry run first.** `$dryRun = true` (the default) returns the exact API operations without sending them.
