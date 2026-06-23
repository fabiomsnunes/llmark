=== Tokenwise – Markdown for AI Agents & LLMs ===
Contributors: fabiomsnunes
Tags: markdown, ai, llms-txt, ai-agents, llm
Requires at least: 6.6
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Serve clean, token-light Markdown to AI agents via .md URLs, Accept headers and llms.txt. Humans keep your normal HTML. Respects noindex.

== Description ==

Tokenwise serves AI agents and LLMs a clean, token-efficient Markdown version of your WordPress content, while human visitors keep seeing your normal HTML pages — no theme or layout changes. It uses standard HTTP content negotiation (`Accept: text/markdown`), optional `.md` URLs, and `llms.txt` discovery, so crawlers like GPTBot, ClaudeBot and PerplexityBot get structured, machine-readable content out of the box. It respects your `noindex` and private content, works with WooCommerce, and is free and lightweight.

HTML is a poor format for machines: navigation, scripts and styling inflate the token cost of every page. Tokenwise converts the *content* of a page — not the themed chrome — into Markdown, so agents get a much smaller, cleaner document.

= Three discovery surfaces, one pipeline =

* **`/page.md`** — append `.md` to any eligible URL (the primary, CDN-safe surface).
* **`?output_format=md`** — a query parameter, matching the convention WordPress.org itself uses.
* **`Accept: text/markdown`** — standards-correct content negotiation parsed per RFC 7231 (media ranges and q-values, honouring `q=0` refusals). Browsers and unknown clients always get HTML.

= What makes it different =

* **Respects what you deliberately hid.** A non-bypassable gate withholds Markdown for `noindex`, private, password-protected and per-post-excluded content — across Yoast, Rank Math, SEOPress and All in One SEO. Agents never see what search engines can't.
* **Converts content, not the whole page.** A battle-tested converter (vendor-scoped `league/html-to-markdown`) runs on the rendered post content, with GFM tables and language-aware fenced code.
* **Safe YAML frontmatter.** Title, description, canonical URL, dates, language, taxonomies and token counts — emitted through a serializer that quotes and escapes every value, so the frontmatter always parses.
* **Discovery hints.** A `<link rel="alternate" type="text/markdown">` tag and an RFC 8288 `Link:` header point agents at the Markdown twin.
* **WooCommerce-aware.** Products are read from the WooCommerce data layer (`wc_get_product()`), not scraped from HTML — accurate price, SKU, stock, attributes and a variations table. Free, and staying free.
* **Caching that actually invalidates.** Markdown is rendered once and cached, then purged when you edit the post, change terms or update settings.
* **Optional `llms.txt`.** A single index file of your Markdown URLs (off by default; honest framing — a low-cost hedge, not a ranking promise).

== Installation ==

1. Upload the plugin to `/wp-content/plugins/tokenwise`, or install it through the **Plugins** screen in WordPress.
2. Activate it through the **Plugins** screen.
3. Visit **Settings → Markdown** to choose which post types are served and tune the options.

== Frequently Asked Questions ==

= Does this change what my human visitors see? =

No. Browsers receive your normal HTML. Markdown is only served when an agent explicitly asks for it through a `.md` URL, the `?output_format=md` query parameter, or an `Accept: text/markdown` header.

= Will my noindex or private content be exposed to AI agents? =

No. Tokenwise withholds Markdown for any content that is `noindex`, private, password-protected, or excluded per-post — the same gate also governs the discovery hint and the `llms.txt` listing.

= Does it work with WooCommerce? =

Yes. Products are rendered from the WooCommerce data layer with accurate price, SKU, stock, attributes and a variations table. This is free and will stay free.

= Does it work behind a full-page cache or CDN? =

The `.md` URLs use distinct cache keys and are the most robust surface behind caches. `Vary: Accept` is sent on both HTML and Markdown responses; for some CDNs you may need an extra cache-key rule for the `Accept` header.

= Does the plugin phone home? =

No. Tokenwise sends no data to any external service. The only outbound request it can make is the optional, admin-initiated "Edge conversion check", which fetches *your own* site URL to detect whether a CDN is already converting Markdown.

== Screenshots ==

1. The Settings → Markdown screen: enabled post types, ignore selectors and feature toggles.
2. A post served as Markdown with YAML frontmatter.

== Changelog ==

= 1.0.0 =
* Initial release: three request surfaces (`.md`, `?output_format=md`, `Accept`), eligibility gate, content conversion with safe frontmatter, discovery hints, lazy cache with invalidation, archive link-lists, optional `llms.txt`, WooCommerce-aware Markdown, settings screen and edge-conversion diagnostic.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
