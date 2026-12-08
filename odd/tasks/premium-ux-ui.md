# Premium UX/UI refinement for Sally theme

Implementation feature document for preserving the existing Sally branding while improving typography, responsive UX, accessibility, and visual polish.

## Specs

1. S1: "Das bestehende Branding bleibt erhalten. Logo, Farbwelt, Tonalität und Markenidentität werden nicht verändert. Das Premium-Gefühl entsteht durch Verfeinerung, nicht durch ein neues Erscheinungsbild. Übernimm die vorhandenen Markenfarben exakt und leite Abstufungen (z. B. Hover-, Hintergrund- und Kontrastvarianten) nur daraus ab."
2. S2: "Ersetze die aktuellen Fonts durch hochwertigere, die zur Marke passen (z. B. eine markante Headline-Schrift kombiniert mit einer gut lesbaren Textschrift). Begründe die Wahl kurz und lade die Fonts performant (z. B. font-display: swap, nur benötigte Schnitte). Passe die Schriftgrößen an: eine stimmige Größenskala, ein angenehmer Zeilenabstand, passende Zeilenlänge für Fließtext und eine klare Hierarchie zwischen Überschriften, Text und Zusatzinformationen. Nutze fluide Größen (z. B. clamp()), damit die Typografie auf allen Geräten gut skaliert."
3. S3: "Wende bewährte Prinzipien an, soweit sie zur Website passen, etwa großzügiger Weißraum, konsistentes Spacing-System, klare visuelle Hierarchie, ruhiges und aufgeräumtes Layout, eindeutige Call-to-Actions, konsistente Komponenten (Buttons, Karten, Formulare, Navigation), dezente und sinnvolle Mikrointeraktionen und Übergänge, saubere Bildbehandlung sowie ausreichende Kontraste und Barrierefreiheit (WCAG AA, sichtbare Fokuszustände, ausreichend große Klickflächen)."
4. S4: "Die Website muss auf Smartphone, Tablet und Desktop einwandfrei funktionieren. Gehe Mobile-First vor, prüfe die gängigen Breakpoints und stelle sicher, dass Navigation, Layouts, Bilder und Schriftgrößen überall sauber skalieren, ohne horizontales Scrollen oder abgeschnittene Inhalte."
5. S5: "Ändere Inhalte, Seitenstruktur und Funktionalität nur dort, wo es für das Design nötig ist, und weise dann darauf hin."

## Tasks

- T1 [S1-S2] route: inline — inspect existing tokens and implement typography system; commit: f1c0ce3f
- T2 [S1-S4] route: inline — refine global/header/footer/components and responsive layouts; commit: f1c0ce3f
- T3 [S3-S4] route: inline — run responsive, accessibility, and browser-facing checks; commit: f1c0ce3f
- T4 [S5] route: inline — document changes and final delivery evidence; commit: f1c0ce3f

## Log

- L1: "Du bist ein Senior UX/UI-Designer und Frontend-Entwickler mit Schwerpunkt auf hochwertigen, responsiven Websites. Deine Aufgabe: Überarbeite die UX/UI meiner bestehenden Website so, dass sie durchgängig Premium wirkt, und setze die Änderungen direkt im Code um.

**Wichtigste Vorgabe: Das bestehende Branding bleibt erhalten.** Logo, Farbwelt, Tonalität und Markenidentität werden nicht verändert. Das Premium-Gefühl entsteht durch Verfeinerung, nicht durch ein neues Erscheinungsbild. Übernimm die vorhandenen Markenfarben exakt und leite Abstufungen (z. B. Hover-, Hintergrund- und Kontrastvarianten) nur daraus ab.

**Schwerpunkte der Überarbeitung:**

1. **Typografie:** Ersetze die aktuellen Fonts durch hochwertigere, die zur Marke passen (z. B. eine markante Headline-Schrift kombiniert mit einer gut lesbaren Textschrift). Begründe die Wahl kurz und lade die Fonts performant (z. B. `font-display: swap`, nur benötigte Schnitte). Passe die Schriftgrößen an: eine stimmige Größenskala, ein angenehmer Zeilenabstand, passende Zeilenlänge für Fließtext und eine klare Hierarchie zwischen Überschriften, Text und Zusatzinformationen. Nutze fluide Größen (z. B. `clamp()`), damit die Typografie auf allen Geräten gut skaliert.

2. **Premium-UX/UI nach Best Practices:** Wende bewährte Prinzipien an, soweit sie zur Website passen, etwa großzügiger Weißraum, konsistentes Spacing-System, klare visuelle Hierarchie, ruhiges und aufgeräumtes Layout, eindeutige Call-to-Actions, konsistente Komponenten (Buttons, Karten, Formulare, Navigation), dezente und sinnvolle Mikrointeraktionen und Übergänge, saubere Bildbehandlung sowie ausreichende Kontraste und Barrierefreiheit (WCAG AA, sichtbare Fokuszustände, ausreichend große Klickflächen).

3. **Responsivität (zwingend):** Die Website muss auf Smartphone, Tablet und Desktop einwandfrei funktionieren. Gehe Mobile-First vor, prüfe die gängigen Breakpoints und stelle sicher, dass Navigation, Layouts, Bilder und Schriftgrößen überall sauber skalieren, ohne horizontales Scrollen oder abgeschnittene Inhalte.

**Vorgehen und Rahmen:**
- Ändere Inhalte, Seitenstruktur und Funktionalität nur dort, wo es für das Design nötig ist, und weise dann darauf hin.
- Liefere den vollständigen, lauffähigen Code für alle geänderten Dateien (HTML/CSS/ggf. JS bzw. die im Projekt genutzten Frameworks) und halte dich an die vorhandene Technologie und Code-Struktur.
- Fasse am Ende kurz zusammen, was du verändert hast und warum, insbesondere bei Fonts, Größenskala und Spacing."
