# LLMark — Claude instructions

WordPress plugin that serves clean Markdown to AI agents/LLMs while humans get HTML.

- **Slug / text domain:** `llmark`
- **Runtime dependency:** `league/html-to-markdown`, prefixed by **Strauss** into `vendor-prefixed/` (`LLMark\Vendor\`). `composer scope` (= `vendor/bin/strauss`) regenerates it. The plain `vendor/` is dev-only and never shipped.

## Releasing to WordPress.org (SVN)

Published at https://wordpress.org/plugins/llmark — SVN repo https://plugins.svn.wordpress.org/llmark, contributor/username `fabiomsnunes`.

The wp.org distribution is **not** this git repo. Releases go out over **SVN**, built from a clean archive:

1. **Build** a clean dist that respects `.distignore`:
   ```
   wp dist-archive . <out>/llmark.zip --plugin-dirname=llmark
   ```
   Ships `includes/`, `llmark.php`, `readme.txt`, `uninstall.php`, `LICENSE`, **`vendor-prefixed/`**. Excludes `vendor/`, `tests/`, `composer.*`, dotfiles.
   On a Local site run it as `localwp cli wp dist-archive ...`: the global `wp` fails with "Required file 'localship.php' doesn't exist".
   **Smoke-test the zip before SVN:** install it on a clean site, check `class_exists( 'LLMark\\Vendor\\League\\HTMLToMarkdown\\HtmlConverter' )` and convert one page. A broken Strauss autoload fails silently into the plain-text fallback (1.0.0 shipped that way).
2. **Checkout** `svn checkout https://plugins.svn.wordpress.org/llmark` and lay out:
   - clean build → `trunk/`
   - copy of trunk → `tags/<version>/` (must equal `Stable tag` in readme.txt)
   - `.wordpress-org/*.png|*.jpg` → `assets/` (banners, icons, screenshots)
   - `.wordpress-org/blueprint.json` → `assets/blueprints/blueprint.json`
3. **Commit:** `svn commit --username fabiomsnunes --non-interactive`. The SVN password is cached in the **macOS Keychain** (passtype=keychain), so commits run with no prompt. If macOS pops a Keychain dialog, the user clicks "Always Allow".

### Release gotchas

- The live plugin page renders from the readme.txt of the **stable tag** dir — a readme/metadata fix must be committed to **both** `trunk/` and `tags/<stable>/`.
- The Live Preview blueprint must install via `"resource": "wordpress.org/plugins"` + `"slug": "llmark"`. A `github-proxy.com` URL points at the **private** GitHub repo and triggers a GitHub login wall.
- Keep screenshot captions in readme.txt **ASCII-only**. wp.org wraps glyphs like `→` in a `<span>` that gets reused inside the img `alt` attribute, breaking the markup. Use plain separators (`>`, words) instead.

> SVN commits are outward-facing and public. Confirm with Fábio before committing, same as the Cloudflare write rule.
