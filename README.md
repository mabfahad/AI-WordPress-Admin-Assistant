# AI Admin Assistant

An AI assistant for the WordPress admin. Ask questions about your site in plain language; the assistant calls read-only, permission-aware tools to fetch real site data before answering.

- **Providers:** OpenRouter (one-click connect), OpenAI (Responses API), Anthropic (Messages API), Google Gemini (Interactions API) and local models through Ollama, LM Studio or any OpenAI-compatible server, each with configurable model and a Test connection button.
- **AI Dashboard:** errors, updates, Site Health, orders and comments with a ranked "Needs attention" list, an Explain button and a daily brief; the figures need no AI provider.
- **Everywhere in the admin:** full-screen chat, plus a panel on every screen from the toolbar or the command palette (Ctrl/Cmd+K), with live "looking up…" progress and saved conversations.
- **Tools:** site info, posts/pages, plugins, themes, updates, users, comments, Site Health, errors from the PHP and WooCommerce logs grouped into problems, WP-Cron events, SEO overview (Yoast/Rank Math), and WooCommerce stats, orders and products.
- **Reports and automation:** weekly site report by e-mail, Download CSV on tables in answers, and `wp ai-assistant ask` / `wp ai-assistant report` WP-CLI commands.
- **Safe by design:** tools are read-only, each requires a capability, the assistant only gets the tools the current user may use, and personal data such as e-mail addresses is left out.
- **Privacy and control:** role access setting, activity log of every tool call, retention period for conversations and activity, personal data export/erase, suggested privacy policy text, and an hourly per-user question limit.

See [readme.txt](readme.txt) for the user documentation, external-services disclosure and developer hooks.

## Requirements

WordPress 6.5+, PHP 8.1+.

## Development

```bash
composer install
composer lint                # WordPress Coding Standards + PHPCompatibility
composer test                # unit tests, no WordPress needed
composer test:integration    # integration tests against a local site
```

Integration tests load `wp-load.php` four directories up (a plugin inside `wp-content/plugins`), or the path in `WP_LOAD_PATH`. They create and delete their own fixtures and never call a real AI provider.

### Adding a tool

```php
add_action( 'ai_admin_assistant_register_tools', function ( $registry ) {
	$registry->register( new My_Tool() ); // implements AIAdminAssistant\Tools\ToolInterface
} );
```

## Release

The plugin has no runtime Composer dependencies. Build a release without dev files using `.distignore`, e.g. `wp dist-archive .`.

## License

GPL-2.0-or-later
