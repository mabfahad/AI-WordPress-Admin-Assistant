=== AI Admin Assistant ===
Contributors: mabfahad
Tags: ai, assistant, chatgpt, claude, openrouter
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Ask an AI assistant questions about your WordPress site. It looks up real site data with read-only, permission-aware tools.

== Description ==

AI Admin Assistant adds a chat screen to the WordPress admin. Ask in plain language and the assistant fetches the facts it needs from your site before answering, instead of guessing.

Examples:

* "Which plugins have updates available?"
* "How many draft posts do I have, and what are the five newest?"
* "Are there comments waiting for moderation?"
* "What PHP and WordPress versions is this site running?"
* "How much revenue did the store make in the last 7 days?" (WooCommerce)

**Providers**

Click **Connect with OpenRouter** to connect in one step: you sign in at OpenRouter, click Authorize and come back connected, with no key to copy. OpenRouter gives access to models from OpenAI, Anthropic, Google, Meta, Mistral, DeepSeek and others.

You can also use OpenAI, Anthropic (Claude) or Google Gemini directly with your own API key. The model is configurable for each provider.

**Read-only and permission-aware**

The assistant cannot change your site. Every tool requires a WordPress capability, and the assistant can only use the tools the signed-in user is allowed to use, so it never sees more than that user could see in the admin.

Built-in tools:

* Site information (versions, environment, theme, settings)
* Posts, pages and other content types (counts, lists, search)
* Plugins and themes (installed, active, updates)
* Pending core, plugin, theme and translation updates
* Users (counts per role, lists; e-mail addresses are never sent)
* Comments (moderation counts, recent comments; commenter e-mail and IP are never sent)
* WooCommerce, when active: store stats and revenue, orders (no customer personal details), products and stock

**For developers**

* `ai_admin_assistant_register_tools` action: register your own tools (implement `AIAdminAssistant\Tools\ToolInterface`).
* `ai_admin_assistant_capability` filter: who may use the assistant (default `manage_options`).
* `ai_admin_assistant_system_prompt` filter: change the system prompt.
* `ai_admin_assistant_provider` filter: supply a custom provider.
* `ai_admin_assistant_max_tool_iterations` filter: limit tool rounds per reply (default 5).
* `ai_admin_assistant_http_timeout` filter: provider request timeout in seconds (default 120).
* `ai_admin_assistant_tool_executed` action: fires after each tool runs, for logging.

== External services ==

This plugin sends data to one third-party AI service: the provider you select on the settings page. Nothing is sent until an administrator adds an API key and a user sends a message.

When a user sends a message, the plugin sends that message, the earlier messages of the same conversation, a short system prompt (site name, home URL and date) and the definitions of the tools the user may use. When the model asks for site data, the plugin runs the matching read-only tool and sends its output (for example plugin names and versions, post titles, order totals) back to the same provider. Requests are sent only from the admin chat screen.

* **OpenAI** (when OpenAI is selected): requests go to `https://api.openai.com/v1/responses`. [Terms of use](https://openai.com/policies/terms-of-use/), [Privacy policy](https://openai.com/policies/privacy-policy/).
* **Anthropic** (when Anthropic is selected): requests go to `https://api.anthropic.com/v1/messages`. [Commercial terms](https://www.anthropic.com/legal/commercial-terms), [Privacy policy](https://www.anthropic.com/legal/privacy).
* **OpenRouter** (when an administrator clicks Connect with OpenRouter, or OpenRouter is selected): Connect sends the administrator's browser to `https://openrouter.ai/auth`, and the plugin exchanges the returned one-time code for an API key at `https://openrouter.ai/api/v1/auth/keys`. Chat requests go to `https://openrouter.ai/api/v1/chat/completions` with the site's home URL and the plugin name as app attribution, and OpenRouter forwards them to the model's provider. The settings page reads the key's usage and limit from `https://openrouter.ai/api/v1/key`. [Terms of service](https://openrouter.ai/terms), [Privacy policy](https://openrouter.ai/privacy).
* **Google Gemini** (when Google Gemini is selected): requests go to `https://generativelanguage.googleapis.com/v1beta/interactions`. Interactions are stored by Google so tool results can continue them. [Gemini API terms](https://ai.google.dev/gemini-api/terms), [Privacy policy](https://policies.google.com/privacy).

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
2. Go to **AI Assistant → Settings** and click **Connect with OpenRouter**, or choose another provider and enter its API key.
3. Open **AI Assistant** and start asking.

To keep API keys out of the database, define them in `wp-config.php` instead:

`define( 'AI_ADMIN_ASSISTANT_OPENAI_API_KEY', '...' );`
`define( 'AI_ADMIN_ASSISTANT_ANTHROPIC_API_KEY', '...' );`
`define( 'AI_ADMIN_ASSISTANT_GEMINI_API_KEY', '...' );`
`define( 'AI_ADMIN_ASSISTANT_OPENROUTER_API_KEY', '...' );`

== Frequently Asked Questions ==

= Can the assistant change my site? =

No. All tools are read-only. If you ask for a change, it explains how to make it yourself.

= Who can use it? =

Administrators (users with `manage_options`) by default. Use the `ai_admin_assistant_capability` filter to allow other roles; each tool still checks its own capability.

= Where is the conversation stored? =

In the browser's session storage for the current tab, per user. It is not saved in the WordPress database. Your AI provider's own data retention applies to what is sent to it.

= Which model should I use? =

The defaults are current general-purpose models. You can enter any model ID your provider account supports. If a model rejects a custom temperature, leave the Temperature setting empty.

== Changelog ==

= 1.0.0 =
* Connect with OpenRouter: one-click OAuth (PKCE) connection, usage on the settings page, Disconnect.
* Settings page with a card for each provider and a list of more AI tools.
* Tool calling for OpenRouter, OpenAI (Responses API), Anthropic and Google Gemini.
* Conversation history and Markdown replies.
* Permission-aware tools for site info, content, plugins, themes, updates, users, comments and WooCommerce.
* API keys are no longer printed in the settings page and can be set in wp-config.php.
* Uninstall removes the plugin's settings.
