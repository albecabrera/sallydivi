# sally_theme

A standalone WordPress theme using the native block editor, media library, menus and custom logo. This is an early foundation, not a replacement for the existing Divi site.

## Important migration warning

Existing pages contain Divi 5 blocks. This theme does not yet convert or render them faithfully; activating it would change or break the existing website. Do not activate it on the existing site until migration and isolated verification are complete. `inc/migration.php` contains an experimental, read-only converter for unstyled Divi text only; it rejects other Divi modules and is not a site migration tool.

## Structure

- `functions.php`: WordPress integration and registered features.
- `header.php`, `footer.php`, `index.php`: theme templates.
- `style.css`: theme metadata and frontend styles.
- `theme.json`: block-editor palette, typography, spacing and layout settings.
- `inc/migration.php`: experimental no-write conversion helpers.
- `tests/theme-smoke.sh`: local WordPress smoke checks. The test bootstrap selects this theme only for the WP-CLI process; it does not activate the theme or change the database.

Content and media are maintained in WordPress. Menus, the logo and background color are configured through the WordPress admin. The new menu locations must be assigned after activation in an isolated test site.
