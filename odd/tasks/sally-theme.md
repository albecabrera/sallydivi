# sally_theme

A standalone, configurable WordPress theme for maintainable terminal-driven development and non-technical content administration.

## Specs

1. **S1 — Theme identity and independence**: "Ich möchte nun ein eigenes Theme erstellen, welches sehr konfigurierbar ist."
2. **S2 — Developer workflow**: "Damit möchte ich erreichen, dass ich die Website über das Terminal mit Hilfe von Codex oder Claude Code schnell verbessern, implementieren kann."
3. **S3 — Admin editing**: "Die Menschen, die Zugang zu den Adminbereich dieser Website haben, können Bilder, Inhalte, Texte, Content usw schnell und langsam einfügen, editieren, verändern, löschen ohne Programmierkenntnisse."
4. **S4 — Theme name**: "Implementiere dies und nenne es sally_theme"
5. **S5 — Existing site**: "Bestehende Website nachbauen"

## Tasks

- T1 — Create a standalone block-editor-ready theme foundation — S1-S4 — implementation — in progress
- T2 — Recreate and migrate Divi page content, header, footer, forms, and integrations without altering the existing site — S1-S5 — implementation — pending
- T3 — Verify isolated migration, editorial workflows, functionality and responsive appearance — S1-S5 — verification — pending

## Log

- L1: Ich möchte nun ein eigenes Theme erstellen, welches sehr konfigurierbar ist. Damit möchte ich erreichen, dass ich die Website über das Terminal mit Hilfe von Codex oder Claude Code schnell verbessern, implementieren kann. Die Menschen, die Zugang zu den Adminbereich dieser Website haben, können Bilder, Inhalte, Texte, Content usw schnell und langsam einfügen, editieren, verändern, löschen ohne Programmierkenntnisse. Implementiere dies und nenne es sally_theme
- L2: Bestehende Website nachbauen
- L3: Existing public pages contain Divi 5 blocks, including Divi contact forms. A standalone theme cannot render them faithfully without migration. The existing active theme must remain untouched until isolated verification.
- L4: Local WP-CLI theme smoke test initially failed because the theme was absent; the first theme setup test also exposed that title-tag cannot be registered after wp_loaded. The smoke check now covers features that can be inspected at that lifecycle point; PHP syntax checks pass. No title-tag runtime check has yet been performed.
- L5: Forecast exceeds 400 authored lines; delivery strategy ask-on-risk, slice boundaries to be recorded. Engram mirror unavailable (runtime contract HTTP 404).
