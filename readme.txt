=== AI Admin Assistant ===
Contributors: mabfahad
Tags: ai, assistant, chatgpt, claude, openrouter
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ask an AI assistant questions about your WordPress site. It looks up real site data with read-only, permission-aware tools.

== Description ==

AI Admin Assistant adds a chat to the WordPress admin. Ask in plain language and the assistant fetches the facts it needs from your site before answering, instead of guessing.

**AI Dashboard**

The menu opens on a dashboard with the state of your site: errors, updates, Site Health, orders and comments, and a list of what needs attention, most serious first. **Explain** has the assistant tell you what a problem means and how to fix it. The figures work without an AI provider; with one, the dashboard also starts with a short daily brief. A smaller list is shown on the WordPress Dashboard, and a setting opens the AI Dashboard after login.

Open the chat from its own screen, or from any admin screen with the **AI Assistant** toolbar item or the command palette (Ctrl/Cmd+K). While it works you see what it is looking up, and your conversations are saved so you can come back to them.

Examples:

* "Which plugins have updates available?"
* "How many draft posts do I have, and what are the five newest?"
* "Are there comments waiting for moderation?"
* "What PHP and WordPress versions is this site running?"
* "Are there Site Health issues I should fix?"
* "Were there any PHP errors recently?"
* "Which posts are missing a meta description?" (Yoast SEO or Rank Math)
* "How much revenue did the store make in the last 7 days?" (WooCommerce)

**Providers**

Click **Use Claude**, **Use ChatGPT** or **Use Gemini via OpenRouter** (or **Connect with OpenRouter**) to connect in one step: you sign in at OpenRouter, click Authorize and come back connected, with no key to copy. Usage is paid from OpenRouter credits; a Claude, ChatGPT or Gemini subscription is not used. OpenRouter gives access to models from OpenAI, Anthropic, Google, Meta, Mistral, DeepSeek and others.

You can also use OpenAI, Anthropic (Claude) or Google Gemini directly with your own API key. The model is configurable for each provider.

To keep site data on your own infrastructure, run an open model with Ollama, LM Studio or another OpenAI-compatible server and enter its address. No account or API key is needed; pick a model that supports tool calling.

**Read-only and permission-aware**

The assistant cannot change your site. Every tool requires a WordPress capability, and the assistant can only use the tools the signed-in user is allowed to use, so it never sees more than that user could see in the admin.

Built-in tools:

* Site information (versions, environment, theme, settings)
* Posts, pages and other content types (counts, lists, search)
* Plugins and themes (installed, active, updates)
* Pending core, plugin, theme and translation updates
* Users (counts per role, lists; e-mail addresses are never sent)
* Comments (moderation counts, recent comments; commenter e-mail and IP are never sent)
* Site Health issues
* Errors from the PHP error log and the WooCommerce logs, grouped into problems with the plugin or theme they come from; server paths, e-mail and IP addresses and keys are hidden (administrators)
* Scheduled events (WP-Cron), with overdue ones flagged (administrators)
* SEO overview for Yoast SEO or Rank Math: missing meta descriptions and focus keywords, noindex
* WooCommerce, when active: store stats and revenue, orders (no customer personal details), products and stock

**Who can use it**

Administrators always can. On the settings page you can also allow other roles, such as Editor or Shop Manager. The assistant still only uses the tools each user is allowed to use.

**Activity log**

AI Assistant → Activity lists every tool the assistant ran, who asked, and the arguments the model chose.

**Weekly report**

Enter one or more e-mail addresses under "Weekly report" and every Monday at 8:00 the assistant e-mails a short report: pending updates, comments to moderate, Site Health issues, recent PHP errors, overdue scheduled events and, with WooCommerce, the week's orders and revenue against the week before, failed orders and low stock. It runs with the permissions of the administrator who saved the setting. **Send now** sends one straight away.

**Tables and exports**

Tables in answers have a **Download CSV** link.

**WP-CLI**

* `wp ai-assistant ask "Which plugins have updates?" --user=admin` prints the answer. Add `--format=json` for the tools used as well.
* `wp ai-assistant report` sends the weekly report now.

**For developers**

* `ai_admin_assistant_register_tools` action: register your own tools (implement `AIAdminAssistant\Tools\ToolInterface`).
* `ai_admin_assistant_capability` filter: the capability needed to use the assistant (default `use_ai_admin_assistant`, granted to administrators and the roles chosen in the settings).
* `ai_admin_assistant_system_prompt` filter: change the system prompt.
* `ai_admin_assistant_provider` filter: supply a custom provider.
* `ai_admin_assistant_max_tool_iterations` filter: limit tool rounds per reply (default 5).
* `ai_admin_assistant_http_timeout` filter: provider request timeout in seconds (default 120).
* `ai_admin_assistant_tool_started`, `ai_admin_assistant_tool_executed` and `ai_admin_assistant_tool_failed` actions: fire around each tool call.
* `ai_admin_assistant_suggestions` filter: the example questions on the chat screen.
* `ai_admin_assistant_rate_limit` filter: questions per user per hour (default 60, 0 for no limit).
* `ai_admin_assistant_save_conversations` filter: return false to stop saving conversations.
* `ai_admin_assistant_retention_days` filter: days to keep conversations, the activity log and recorded errors (default: the setting, 90).
* `ai_admin_assistant_show_panel` filter: return false to hide the assistant panel on a screen.
* `ai_admin_assistant_report_prompt` filter: the question the weekly report answers.
* `ai_admin_assistant_brief_prompt` filter: the instructions for the daily brief.
* `ai_admin_assistant_attention_items` filter: add, change or remove items in the dashboard's "Needs attention" list.
* `ai_admin_assistant_error_log_path` filter: the PHP error log to read (default: the one PHP writes to).

== External services ==

This plugin sends data to one third-party AI service: the provider you select on the settings page. No site data is sent until an administrator connects a provider and a user then sends a message, opens the AI Dashboard with the daily brief on, or turns on the weekly report. Testing a connection, which also happens when an API key is pasted in the settings, sends that provider one short request without site data. With a local model server, requests go only to the address you enter and no third-party service is used.

When a user sends a message, the plugin sends that message, the earlier messages of the same conversation, a short system prompt (site name, home URL, date, the user's admin language and, when asked from the panel, the title and address of the current admin screen) and the definitions of the tools the user may use. When the model asks for site data, the plugin runs the matching read-only tool and sends its output (for example plugin names and versions, post titles, user and commenter names, order totals) back to the same provider. Requests are sent only when a user asks the assistant something in the admin or with WP-CLI, once a day per user when they open the AI Dashboard and the daily brief is on (the dashboard's figures and problem titles are sent; turn it off in the settings), once a week when the weekly report is turned on (the report then goes by e-mail through WordPress to the addresses entered), and from the settings screen when an administrator clicks Test connection, which sends one short fixed prompt and no site data, or opens a Model field, which loads the provider's list of models and sends no site data.

* **OpenAI** (when OpenAI is selected): requests go to `https://api.openai.com/v1/responses`. [Terms of use](https://openai.com/policies/terms-of-use/), [Privacy policy](https://openai.com/policies/privacy-policy/).
* **Anthropic** (when Anthropic is selected): requests go to `https://api.anthropic.com/v1/messages`. [Commercial terms](https://www.anthropic.com/legal/commercial-terms), [Privacy policy](https://www.anthropic.com/legal/privacy).
* **OpenRouter** (when an administrator clicks Connect with OpenRouter, or OpenRouter is selected): Connect sends the administrator's browser to `https://openrouter.ai/auth`, and the plugin exchanges the returned one-time code for an API key at `https://openrouter.ai/api/v1/auth/keys`. Chat requests go to `https://openrouter.ai/api/v1/chat/completions` with the site's home URL and the plugin name as app attribution, and OpenRouter forwards them to the model's provider. The settings page reads the key's usage and limit from `https://openrouter.ai/api/v1/key`. [Terms of service](https://openrouter.ai/terms), [Privacy policy](https://openrouter.ai/privacy).
* **Google Gemini** (when Google Gemini is selected): requests go to `https://generativelanguage.googleapis.com/v1beta/interactions`. Interactions are stored by Google so tool results can continue them. [Gemini API terms](https://ai.google.dev/gemini-api/terms), [Privacy policy](https://policies.google.com/privacy).

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
2. Open **AI Assistant → Assistant** and click **Use Claude**, **Use ChatGPT** or **Use Gemini via OpenRouter**, or go to **AI Assistant → Settings** to use another provider with its API key. A pasted key is tested right away; click **Save Changes** to keep it.
3. Open **AI Assistant** for the dashboard and start asking.

To keep API keys out of the database, define them in `wp-config.php` instead:

`define( 'AI_ADMIN_ASSISTANT_OPENAI_API_KEY', '...' );`
`define( 'AI_ADMIN_ASSISTANT_ANTHROPIC_API_KEY', '...' );`
`define( 'AI_ADMIN_ASSISTANT_GEMINI_API_KEY', '...' );`
`define( 'AI_ADMIN_ASSISTANT_OPENROUTER_API_KEY', '...' );`
`define( 'AI_ADMIN_ASSISTANT_LOCAL_API_KEY', '...' );` (only if your local server checks one)

== Frequently Asked Questions ==

= Can the assistant change my site? =

No. All tools are read-only. If you ask for a change, it explains how to make it yourself.

= Who can use it? =

Administrators, plus any roles you tick under "Who can use the assistant" in the settings. Each tool still checks its own capability, so an editor never sees plugin or user data.

= Where are conversations stored? =

In your WordPress database, per user. Each user only sees their own. They are deleted after the number of days set under "Keep history for" (90 by default), when the user deletes them, or when the user account is deleted. The `ai_admin_assistant_save_conversations` filter turns saving off. Your AI provider's own data retention applies to what is sent to it.

= Is it GDPR-friendly? =

The plugin stores each staff user's conversations and a log of the tools that ran for them, and deletes both after the retention period you set. Both are included in Tools > Export Personal Data and Erase Personal Data, and are deleted with the user account. E-mail addresses, IP addresses and customer contact details are never sent to the AI provider. The plugin adds suggested text to Settings > Privacy > Policy Guide describing what is sent and stored, so you can add it to your privacy policy. You remain responsible for having an agreement with the AI provider you choose.

= Can I use a local model? =

Yes. Select "Local model (Ollama, LM Studio)", enter the server's OpenAI-compatible address as seen from your web server, for example `http://localhost:11434/v1` for Ollama, and a model that supports tool calling, such as `qwen3`. Click Test connection to check it. Small models answer slowly on modest hardware and may choose tools less reliably than hosted models.

= The weekly report did not arrive. =

It relies on WP-Cron and on WordPress being able to send e-mail. Click **Send now** on the settings page: it reports the reason if it fails. On low-traffic sites, set up a real cron job so scheduled events run on time.

= Some errors are missing from the dashboard. =

It reads the log PHP writes to and WooCommerce's log files, once an hour and when you open the dashboard. If PHP logging is off, turn on `WP_DEBUG` and `WP_DEBUG_LOG` in `wp-config.php`. When the PHP log is outside the WordPress folder, other sites may write to it too, so only entries that mention this site's files are used. Logs that WooCommerce is set to keep in the database are not read.

= Is there a usage limit? =

Each user can send 60 questions an hour by default, to protect your AI provider bill. Change it with the `ai_admin_assistant_rate_limit` filter.

= Which model should I use? =

The defaults are current general-purpose models. You can enter any model ID your provider account supports. If a model rejects a custom temperature, leave the Temperature setting empty.

== Changelog ==

= 1.4.0 =
* AI Dashboard: errors, updates, Site Health, orders and comments at a glance, with a list of what needs attention and an Explain button. Works without an AI provider.
* Daily brief written by the AI provider, which can be turned off in the settings.
* Errors are grouped into problems, with a count and the plugin or theme they come from. Very large logs and logs shared with other sites are handled, and WooCommerce's logs are included.
* "Needs attention" widget on the WordPress Dashboard.
* Setting to open the AI Dashboard after login.
* The chat has moved to AI Assistant > Assistant.
* Buttons to use Claude, ChatGPT or Gemini through OpenRouter, which also switch the model once connected.
* API keys are tested as soon as they are pasted, before they are saved.

= 1.3.0 =
* Local models: use Ollama, LM Studio or any OpenAI-compatible server on your own infrastructure.
* Weekly report by e-mail, with Send now.
* Download CSV under tables in answers.
* WP-CLI: `wp ai-assistant ask` and `wp ai-assistant report`.
* Scheduled events are cleared when the plugin is deactivated.

= 1.2.0 =
* Open the assistant from any admin screen: toolbar item, command palette (Ctrl/Cmd+K) and a panel beside the screen. It knows which screen you asked from.
* Conversations are saved and listed beside the chat, to reopen or delete.
* Shows what the assistant is looking up while it works.
* New tools: Site Health, PHP error log, scheduled events and SEO overview (Yoast SEO, Rank Math).
* Activity screen listing every tool the assistant ran.
* Choose which roles can use the assistant.
* Model fields suggest the models your provider offers.
* "Keep history for" setting; conversations and activity are included in personal data export and erasure.
* Long conversations no longer fail after 25 questions.

= 1.1.0 =
* New installs start with OpenRouter, and the chat screen shows one clear way to connect. Connecting from the chat returns to the chat.
* Example questions are clickable and follow the tools the user may use.
* Copy a reply, try a failed question again, or stop waiting for an answer.
* Each reply lists the tools that ran, with their arguments, and marks failed ones.
* Test connection button for each connected provider.
* Replies in the language of the question, falling back to the admin language.
* Hourly per-user question limit (filterable).
* Suggested privacy policy text; conversations are cleared on logout.
* Uninstall also removes the plugin's transients.

= 1.0.0 =
* Connect with OpenRouter: one-click OAuth (PKCE) connection, usage on the settings page, Disconnect.
* Settings page with a card for each provider and a list of more AI tools.
* Tool calling for OpenRouter, OpenAI (Responses API), Anthropic and Google Gemini.
* Conversation history and Markdown replies.
* Permission-aware tools for site info, content, plugins, themes, updates, users, comments and WooCommerce.
* API keys are no longer printed in the settings page and can be set in wp-config.php.
* Uninstall removes the plugin's settings.

== Upgrade Notice ==

= 1.4.0 =
New AI Dashboard. With a provider connected, opening it sends the dashboard's figures and problem titles to the provider once a day per user for the daily brief; turn that off in the settings if you prefer. Review the updated privacy policy text.

= 1.3.0 =
Local models, a weekly e-mail report, CSV downloads and WP-CLI commands. If you turn on the report, add its sentence from the updated privacy policy text.

= 1.2.0 =
The assistant on every admin screen, saved conversations, live progress, four new tools, an activity log and role access. Conversations are now stored on your site; review the updated privacy policy text.

= 1.1.0 =
Clickable example questions, Test connection, copy and retry in the chat, an hourly question limit and privacy policy text.
