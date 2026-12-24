# AI Dashboard (1.4.0): design

## Goal

An administrator opens one screen and sees what needs attention on the site, can ask about any of it, and gets errors as a short list of problems instead of raw log lines. Everything stays read-only.

## Decisions

- **Own screen, optional admin home.** The dashboard is the first screen under AI Assistant. A setting makes it the page administrators land on after login. The WordPress Dashboard is not replaced, so other plugins' widgets keep working; it gets a small widget instead.
- **Cards do not use AI.** They run the same tool classes as the chat through `ToolRegistry`, so numbers and permissions match. They work with no provider connected.
- **AI is used for the daily brief, Explain and the chat.** The brief is stored per user for the day and can be turned off. It gets the dashboard's data and no tools.
- **Explain and the ask box open the existing panel.** There is one chat implementation.

## Errors

- `LogReader` follows the PHP error log and the WooCommerce log files. It stores an offset per file and reads only what is new, within a time budget, hourly and when the dashboard is opened.
- A PHP log outside the WordPress folder may be shared by several sites: only entries that mention this site's paths are kept.
- Entries are grouped by severity, message (numbers and paths removed) and file. One row per problem and origin: count, first seen, last seen.
- WooCommerce repeats PHP fatal errors in its own log. Both rows share a fingerprint and are shown as one problem.
- E-mail and IP addresses, keys and server paths are removed before anything is stored.

## Not in this version

Error screen with resolve, capture without a log, change history, alerts, and logs WooCommerce keeps in the database.

## Data

- Table `{prefix}ai_admin_assistant_errors`, cleaned up with the existing retention setting.
- Option `ai_admin_assistant_log_state`; user meta `ai_admin_assistant_hidden_items`.
- `GET /ai-assistant/v1/dashboard`, `POST /dashboard/brief`, `POST|DELETE /dashboard/hidden`.
