=== Tokenwise – Markdown for AI Agents & LLMs ===
Contributors: fabiomsnunes
Tags: markdown, ai, llms-txt, ai-agents, llm
Requires at least: 6.6
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serve clean, token-light Markdown to AI agents via .md URLs, Accept headers and llms.txt. Humans keep your normal HTML. Respects noindex.

== Description ==

Tokenwise serves AI agents and LLMs a clean, token-efficient Markdown version of your WordPress content, while human visitors keep seeing your normal HTML pages — no theme or layout changes. It uses standard HTTP content negotiation (`Accept: text/markdown`), optional `.md` URLs, and `llms.txt` discovery, so crawlers like GPTBot, ClaudeBot and PerplexityBot get structured, machine-readable content out of the box. It respects your `noindex` and private content, works with WooCommerce, and is free and lightweight.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/tokenwise`, or install it through the Plugins screen.
2. Activate it through the **Plugins** screen in WordPress.
3. Visit **Settings → Markdown** to choose which post types are served.

== Frequently Asked Questions ==

= Does this change what my human visitors see? =

No. Browsers receive your normal HTML. Markdown is only served when an agent explicitly asks for it.

== Changelog ==

= 1.0.0 =
* Initial release.
