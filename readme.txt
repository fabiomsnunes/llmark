=== LLMark – Markdown for AI Agents & LLMs ===
Contributors: fabiomsnunes
Tags: markdown, llms-txt, ai, woocommerce, llm
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Converts your WordPress & WooCommerce content to clean Markdown on the fly for AI agents and LLMs. Humans still get your HTML.

== Description ==

LLMark gives AI agents a clean Markdown version of your WordPress content, so assistants like ChatGPT, Claude and Perplexity (and crawlers like GPTBot and ClaudeBot) read what you mean instead of your cluttered HTML. Humans keep seeing your normal site, and there's nothing to set up.

* **Automatic.** Install, activate, done. Markdown is generated on the fly when an agent asks; browsers always get your normal HTML.
* **Works with page builders.** Bricks, Elementor, Beaver Builder, Oxygen and the rest: LLMark converts the page your visitors actually see, not just the post content.
* **WooCommerce-aware.** Products come with the real price, stock, SKU and variations, read live from WooCommerce instead of scraped off the page.
* **Private stays private.** Nothing you've set to `noindex`, private or password-protected is ever exposed to agents.
* **Multilingual.** Works with WPML and Polylang, with one `llms.txt` per language.
* **Easy to discover.** An optional `llms.txt` index and link hints point agents straight at your Markdown.
* **Solid under the hood.** Markdown is produced by league/html-to-markdown, an open-source converter with over 30 million downloads, and comes with clean YAML frontmatter. No bloat, no phone-home, no lock-in.

Agents fetch the Markdown by adding `.md` to the URL of any post, page, product, category, tag, brand or shop page, with `?output_format=md`, or via an `Accept: text/markdown` header.

== Screenshots ==

1. The LLMark settings screen (Settings > LLMark): enabled post types, ignore selectors and feature toggles.
2. A post served as Markdown with YAML frontmatter.

== Frequently Asked Questions ==

= Does this change what my human visitors see? =

No. Browsers receive your normal HTML. Markdown is only served when an agent explicitly asks for it via a `.md` URL, `?output_format=md`, or an `Accept: text/markdown` header.

= Will my noindex or private content be exposed to AI agents? =

No. LLMark withholds Markdown for any content that is `noindex`, private, password-protected, or excluded per-post. The same gate also governs the discovery hints and the `llms.txt` listing.

= Does it work with Bricks, Elementor and other page builders? =

Yes. LLMark renders the page the way a visitor sees it and converts its main content area, leaving out the header, footer, menus and comments. Use the ignore selectors on the settings screen to drop anything else, such as a cookie banner or a newsletter box.

= Does it work with WooCommerce? =

Yes. Products are rendered from the WooCommerce data layer with accurate price, SKU, stock, attributes and a variations table.

= Does it work with WPML and Polylang? =

Yes. Every translation has its own Markdown URL (`/fr/about.md`), and each language has its own `llms.txt` (`/fr/llms.txt`) that links to the others.

= I get a 404 when I add .md to a URL. Why? =

Pretty permalinks must be enabled. Go to **Settings → Permalinks**, pick any structure other than "Plain", and save once to refresh the rewrite rules. The `?output_format=md` parameter works regardless of permalink settings.

= Is this AEO / GEO / AI SEO? =

It's the plumbing for it. Answer Engine Optimization (AEO) and Generative Engine Optimization (GEO) are about being legible to AI search and assistants. LLMark hands those crawlers a clean, token-light Markdown copy of your content, WooCommerce products included, so they ingest what you mean instead of wading through themed HTML.

= Do I have to configure anything? =

No. Once active, eligible content is served as Markdown on the fly. Visit **Settings → LLMark** only to change which post types are exposed or tune the behaviour.

= Can developers customise the output? =

Yes, with these filters:

* `llmark_is_eligible` decides whether a post is served as Markdown, and `llmark_is_archive_eligible` whether a category, tag, brand or the shop is.
* `llmark_content_sections` adds, removes or reorders the sections of a post, page or product (such as `title`, `content` or `variations`). `llmark_archive_sections` does the same for lists.
* `llmark_frontmatter_data`, `llmark_product_frontmatter_data` and `llmark_archive_frontmatter_data` change the YAML frontmatter fields.
* `llmark_cache_version` ties the cached Markdown to your own data: return a different value when it changes. `llmark_cache_enabled` turns the cache off.
* `llmark_response_headers` adjusts the headers sent with Markdown responses.

`llmark_get_markdown_url( $post )` returns the Markdown URL of a post or term, or an empty string when LLMark does not serve it. It also converts a permalink, without checking whether that page is served.

For example, to add a section to every product:

`add_filter( 'llmark_content_sections', function ( $sections, $post ) {
	if ( 'product' === $post->post_type ) {
		$sections['delivery'] = '## Delivery' . "\n\n" . 'Ships in 2 days.';
	}
	return $sections;
}, 10, 2 );`

Which post types are exposed is set on the Settings screen, so the common case needs no code.

= Does the plugin phone home? =

No. LLMark sends no data to any external service.

== Changelog ==

= 1.1.1 =
* Fix: cached Markdown could show one visitor's data to another when a page prints something from a cookie or the URL. The cache is now only used for requests without cookies, form data or extra URL parameters.
* Fix: the shop page has a `.md` URL and a discovery link again on current versions of WooCommerce.
* Fix: product descriptions keep their paragraphs, and shortcodes are expanded.
* Fix: the variations table shows attribute labels and term names instead of slugs, and its headings are translatable.
* Fix: prices in the variations table and in product lists say whether they include tax.
* Fix: `noindex` added by code with the `wp_robots` filter is respected.
* Fix: opening a later page of a post split with page breaks no longer replaces the Markdown of the whole post.
* Thanks to [Marco Almeida (@webdados)](https://profiles.wordpress.org/webdados/) for reporting these issues and testing the fixes.

= 1.1.0 =
* New: categories, tags, brands, other public taxonomies and the shop have `.md` URLs, with pagination and discovery links.
* New: WPML and Polylang support, with one `llms.txt` per language.
* New: filters to change the sections of the Markdown and to control the cache, and `llmark_get_markdown_url()` to get the Markdown URL of any post or term.
* Improvement: lists of products link to the Markdown of each product.
* Improvement: a stock change clears the cached Markdown of the product's translations.
* Fix: WooCommerce products are served as Markdown by default. Settings you already saved are kept.
* Fix: content types, categories and tags set to noindex in Yoast SEO, Rank Math, SEOPress or All in One SEO are no longer served, linked or listed in llms.txt.
* Fix: the shop, cart, checkout and My account pages no longer appear in llms.txt or the discovery links with a Markdown URL that did not work.
* Fix: plugins that restrict access to a page now also block its Markdown, including cached copies.
* Fix: product frontmatter says whether prices include tax (`prices_include_tax`), and product lists show every price on that same basis.
* Fix: `/page.md/` redirects to `/page.md`.
* Fix: uninstalling removes all the cached data.
* Thanks to [Marco Almeida (@webdados)](https://profiles.wordpress.org/webdados/) for testing LLMark on a WooCommerce store and reporting the issues fixed in this release.

= 1.0.1 =
* Fix: Markdown was plain text without headings, links or tables, because the bundled converter was not loading.
* Fix: pages built with Bricks, Oxygen and other page builders came out empty. LLMark now converts the rendered page, so any builder works.
* Fix: headings after images, tables and layout blocks ran into the previous block.
* Fix: YouTube and other embeds, audio and video become links instead of raw HTML.
* Fix: ignore selectors now accept classes and IDs (`.cookie-banner`, `#promo`), not only tag names.
* Fix: a static front page requested with `?output_format=md` returned the blog archive, and its discovery link pointed at a broken URL.
* Fix: cookie banners and popups no longer end up in the Markdown.
* Fix: once a visitor had entered the password of a protected post, its Markdown could be cached and served to everyone. Password-protected content is never served as Markdown.
* Improvement: strikethrough text uses Markdown `~~strikethrough~~`.
* Improvement: the cache clears itself when a page builder, a site template or the theme changes.

= 1.0.0 =
* Initial release.
* Three ways for agents to request Markdown: `.md` URLs, `?output_format=md`, and `Accept: text/markdown` content negotiation.
* Eligibility gate that respects `noindex`, private, password-protected and per-post-excluded content (Yoast, Rank Math, SEOPress, All in One SEO).
* WooCommerce-aware product rendering from the data layer: price, SKU, stock, attributes and a variations table.
* Safe YAML frontmatter, archive link-lists, optional `llms.txt`, discovery hints, and a cache that purges itself on edits.
