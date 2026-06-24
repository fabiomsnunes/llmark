# Listing asset sources

Editable sources for the WordPress.org listing assets in `../.wordpress-org/`.
This folder is excluded from the distributed plugin zip (see `.distignore`).

## Files

- `icon.svg` — the plugin icon (256×256 viewBox), transparent rounded corners.
- `banner.svg` — the banner (772×250 viewBox), no icon (wp.org overlays the icon).
- `build-assets.html` — self-contained renderer that exports all four PNGs at
  exact pixel sizes. The SVG markup is inlined here, so it is the source of truth
  for rendering; `icon.svg` / `banner.svg` are standalone copies for quick editing.

## Re-rendering the PNGs

`build-assets.html` lays out four exactly-sized `<svg>` elements
(`#icon256`, `#icon128`, `#b772`, `#b1544`). Open it in a headless browser and
screenshot each element to `../.wordpress-org/`:

- `#icon256` → `icon-256x256.png` (omit background → transparent corners)
- `#icon128` → `icon-128x128.png` (omit background)
- `#b772`    → `banner-772x250.png`
- `#b1544`   → `banner-1544x500.png`

Screenshots (`screenshot-1.png`, `screenshot-2.png`) are captured from the live
plugin (Settings screen and a `.md` response), not from these sources.

## Palette

- Indigo (human side / brand): `#4F46E5`
- Dark (machine side): `#171A22`
- Emerald accent (price, CTA, tokens): `#10B981` / `#34D399`
