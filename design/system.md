# Sally theme design system

Synced from the existing theme before the premium UX/UI refinement. Brand colors remain unchanged; new values are derived only from existing colors.

## Colors

| Token | Value | Usage | Source |
|---|---|---|---|
| `--sally-accent` | `#b48e95` | Primary brand accent and focus color | `wp-content/themes/sally_theme/style.css` |
| `--sally-text` | `#2b2b2b` | Global text color | `wp-content/themes/sally_theme/style.css` |
| `--sally-bg` | `#ffffff` | Global page background | `wp-content/themes/sally_theme/style.css` |
| `--sally-home-rose` | `#c4a2a7` | Home editorial accent | `wp-content/themes/sally_theme/assets/home.css` |
| `--sally-home-paper` | `#faf9f9` | Home soft surface | `wp-content/themes/sally_theme/assets/home.css` |
| `--sally-about-surface` | `#f7f4f4` | About soft surface | `wp-content/themes/sally_theme/assets/about.css` |
| `--sally-dark` | `#000000` | Footer surface | `wp-content/themes/sally_theme/assets/footer.css` |
| `--sally-footer-muted` | `#d3cbcd` | Footer secondary text | `wp-content/themes/sally_theme/assets/footer.css` |

## Typography

| Token | Value | Usage | Source |
|---|---|---|---|
| `--sally-font-body` | `system-ui, sans-serif` | Existing global body font | `wp-content/themes/sally_theme/style.css` |
| `--sally-font-editorial` | `Roboto, Helvetica, Arial, sans-serif` | Existing migrated page content font | `wp-content/themes/sally_theme/assets/home.css` |
| `--sally-font-copy` | `Open Sans, Helvetica, Arial, sans-serif` | Existing services copy font | `wp-content/themes/sally_theme/assets/services.css` |

## Spacing and layout

| Token | Value | Usage | Source |
|---|---|---|---|
| `--sally-content-width` | `1200px` | Global content maximum | `wp-content/themes/sally_theme/style.css` |
| `--sally-header-width` | `1080px` | Header inner maximum | `wp-content/themes/sally_theme/assets/header.css` |
| `--sally-mobile-gutter` | `1.25rem` | Existing mobile header/content gutter | `wp-content/themes/sally_theme/assets/header.css` |
| `--sally-focus-ring` | `3px solid #b48e95` | Existing keyboard focus indicator | `wp-content/themes/sally_theme/style.css` |

## Component rules

- Preserve the existing logo, accent rose, black footer, German copy, and page structure.
- Use one consistent rounded CTA treatment derived from `#b48e95`.
- Keep visible focus states and minimum 44px interactive targets.
- Prefer fluid `clamp()` sizing and content-driven heights over fixed heights.
- Use system-local font stacks for zero external font requests and stable rendering; the refinement introduces an editorial display stack and a neutral reading stack without downloading new assets.
