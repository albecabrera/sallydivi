# sally_theme

A standalone, configurable WordPress theme for maintainable terminal-driven development and non-technical content administration.

## Specs

1. **S1 — Theme identity and independence**: "Ich möchte nun ein eigenes Theme erstellen, welches sehr konfigurierbar ist."
2. **S2 — Developer workflow**: "Damit möchte ich erreichen, dass ich die Website über das Terminal mit Hilfe von Codex oder Claude Code schnell verbessern, implementieren kann."
3. **S3 — Admin editing**: "Die Menschen, die Zugang zu den Adminbereich dieser Website haben, können Bilder, Inhalte, Texte, Content usw schnell und langsam einfügen, editieren, verändern, löschen ohne Programmierkenntnisse."
4. **S4 — Theme name**: "Implementiere dies und nenne es sally_theme"
5. **S5 — Existing site**: "Bestehende Website nachbauen"

## Tasks

- T1 — Create a standalone block-editor-ready theme foundation — S1-S4 — implementation — commit 607b83a6
- T2 — Recreate and migrate Divi page content, header, footer, forms, and integrations without altering the existing site — S1-S5 — implementation — in progress
- T3 — Verify isolated migration, editorial workflows, functionality and responsive appearance — S1-S5 — verification — pending

## Log

- L1: Ich möchte nun ein eigenes Theme erstellen, welches sehr konfigurierbar ist. Damit möchte ich erreichen, dass ich die Website über das Terminal mit Hilfe von Codex oder Claude Code schnell verbessern, implementieren kann. Die Menschen, die Zugang zu den Adminbereich dieser Website haben, können Bilder, Inhalte, Texte, Content usw schnell und langsam einfügen, editieren, verändern, löschen ohne Programmierkenntnisse. Implementiere dies und nenne es sally_theme
- L2: Bestehende Website nachbauen
- L3: Existing public pages contain Divi 5 blocks, including Divi contact forms. A standalone theme cannot render them faithfully without migration. The existing active theme must remain untouched until isolated verification.
- L4: Local WP-CLI theme smoke test initially failed because the theme was absent; the first theme setup test also exposed that title-tag cannot be registered after wp_loaded. The smoke check now covers features that can be inspected at that lifecycle point; PHP syntax checks pass. No title-tag runtime check has yet been performed.
- L5: Forecast exceeds 400 authored lines; delivery strategy ask-on-risk, slice boundaries to be recorded. Engram mirror unavailable (runtime contract HTTP 404).
- L6: Theme foundation commit 607b83a6; editor configuration commit 3dfbfa51; isolated WP-CLI startup test commit 50858702. The startup test confirms title-tag and thumbnail support and menu registration without changing the active theme; active stylesheet remains child-theme-divi.
- L7: Nine published pages identified. Six contain Divi 5 blocks, including Divi contact forms; full conversion and replacement are not yet implemented. WP-CLI plugin list failed with a version_compare TypeError, so active plugin paths were read directly from the active_plugins option instead.
- L8: Initial read-only conversion helper handles only unstyled Divi text and rejects unsupported modules or styling. It is not connected to page updates and does not migrate the existing site. Risk: item 1 (content-format conversion); independent verification required at feature end.
