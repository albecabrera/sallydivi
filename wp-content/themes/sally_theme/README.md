# sally_theme

A standalone WordPress theme using the native block editor, media library, menus and custom logo. This is an early foundation, not a replacement for the existing Divi site.

## Important migration warning

Existing pages contain Divi 5 blocks. This theme does not yet convert or render them faithfully; activating it would change or break the existing website. Do not activate it on the existing site until migration and isolated verification are complete. `inc/migration.php` contains an experimental, read-only converter for simple unstyled Divi text, images, buttons, and placeholders; it rejects unsupported modules and styling and is not a site migration tool.

## Structure

- `functions.php`: WordPress integration and registered features.
- `header.php`, `footer.php`, `index.php`: theme templates.
- `style.css`: theme metadata and frontend styles.
- `theme.json`: block-editor palette, typography, spacing and layout settings.
- `inc/migration.php`: experimental no-write conversion helpers.
- `tools/divi-inventory.php`: read-only JSON inventory of published pages and Divi blocks.
- `tests/theme-smoke.sh`: local WordPress smoke checks. The test bootstrap selects this theme only for the WP-CLI process; it does not activate the theme or change the database.
- `tools/preview.sh`: reproducible isolated preview setup and local server.
- `tests/preview-isolation.sh`: verifies symlink refusal, resource-collision safety, copied configuration, isolated credentials, writable editing, localhost HTTP, network/mail restrictions and SIGTERM cleanup.

## Safe local preview

This is a prerequisite for migration, not activation on the existing site. It copies the WordPress tree and uploads into a private temporary directory, refusing source symlinks and excluding only operational `.codegraph`/`.git` trees. It dumps the current database into a uniquely named temporary database, creates a unique database user granted only that database, rewrites only the copied `wp-config.php`, and serves the copy through a Docker PHP container published only on `127.0.0.1`. The private clone forces `sally_theme`, is read/write for admin-style editing and uploads, blocks WordPress HTTP/mail APIs, disables cron, and disables common PHP socket/cURL/process functions plus remote URL fopen. The container receives a bounded migration proof: `SALLY_THEME_SOURCE_DATABASE` names the source database, while `SALLY_THEME_PREVIEW_MARKER` is an HMAC of the clone database name, clone user and local preview URL using the clone password; the migration guard also verifies clone access and source-database denial. This is not a complete host/container firewall or general network sandbox. Temporary data, credentials, database user, and database are removed on exit; ownership is recorded only after successful creation, so collisions cannot remove existing resources. Credentials and cloned content are not printed.

From the repository root:

```sh
wp-content/themes/sally_theme/tests/preview-isolation.sh
wp-content/themes/sally_theme/tools/preview.sh serve
```

Open the printed `http://127.0.0.1:8787` address. Stop it with `Ctrl-C` or `SIGTERM`; cleanup is bounded and removes only resources owned by that run. The workflow requires the existing `xampp-php` and `xampp-mariadb` containers, host PHP with `mysqli` and `rsync`, and a free port; override the defaults with `SALLY_PHP_CONTAINER`, `SALLY_DB_CONTAINER`, or `SALLY_PREVIEW_PORT`. It never activates `sally_theme` on the source site and does not perform migration or content conversion.

To inspect published pages without changing their content, run:

```sh
docker exec xampp-php wp --allow-root --path=/var/www/html/sallydivi --skip-plugins --skip-themes eval-file /var/www/html/sallydivi/wp-content/themes/sally_theme/tools/divi-inventory.php
```

Append a published page ID to inspect one page. Conversion acceptance does not guarantee visual fidelity.

The Services migration tool is experimental and restricted to a verified isolated preview. Its `draft` mode is read-only and requires an original-content backup in that clone. `tools/divi-page-draft.php` provides read-only drafts for Home, Hormonclub, Wechseljahrecoaching and Über mich. In a verified isolated preview, an About or offer migration backup is used only after its recorded original hash is checked against the exact saved backup; incomplete or tampered metadata fails closed, while human-edited current content remains current. Without verified preview proof or migration metadata, drafts preserve the current-page behavior and never write. Unsupported code, forms and button behavior are reported as errors or warnings. Drafts report omitted Divi attributes; these warnings are not evidence of visual or functional parity. Do not use them to switch the source site.

`tools/preview-offer-migration.php` applies the two offer-page drafts only to a verified isolated preview. `tools/preview-about-migration.php` similarly applies the reviewed Über mich draft. Both keep original-content backups and reject changed pages; neither migrates the source site. Review the generated warnings before using the drafts.

`tools/migrate-contact-form.php` is a fail-closed planner, not a working form migration. It creates no forms and sends no mail. The existing Divi forms have conditional behavior that the installed WPForms Lite cannot safely reproduce; those forms remain unmigrated.

Content and media are maintained in WordPress. Menus, the logo, footer branding, verified social links, copyright text and newsletter CTA copy are configured through the WordPress admin Customizer. The footer menu preserves an assigned WordPress menu; when none is assigned, it safely derives links from published pages. The footer newsletter CTA is intentionally a non-submitting placeholder: no source form binding or verified destination was available, so it never collects or sends subscriber data until an administrator supplies a reviewed integration.
