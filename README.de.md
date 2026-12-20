# Support-Copilot für Laravel-Shops (Kurzfassung)

*Full documentation in English: [README.md](README.md)*

Support-Copilot ist ein KI-Assistent für den Kundenservice deutscher Onlineshops, gebaut als wiederverwendbares Laravel-Paket, mit einem fiktiven Demo-Shop für Brettspiele (*Würfelhafen*).

![Chat-Widget](docs/images/widget.gif)

## Was ihn von typischen KI-Demos unterscheidet

- **Antworten nur mit Quelle.** Jeder Satz verweist auf eine Hilfeseite oder ein Produkt; Sätze ohne Beleg werden entfernt. Preise und Lagerbestand kommen live aus dem Shop; der `CitationGuard` prüft Preise gegen die Datenbank, hat aber bekannte Lücken (siehe [README.md](README.md#known-limitations)).
- **Bestellungen nur über geprüfte Tools.** Das Modell sieht keine Datenbank. Ob eine Bestellung zur anfragenden Person gehört, prüft PHP-Code, für angemeldete Kunden und für Gäste (Bestellnummer + E-Mail).
- **Schutz durch Architektur.** Das Modell sieht keine Datenbank, der Eigentümerfilter sitzt in der Abfrage, die Tools sind im Code begrenzt. Zusätzlich: Maskierung personenbezogener Daten und ein heuristischer Injection-Detektor (nur ein billiger erster Filter, keine Garantie) vor Suche und Modell; Prüfung der Antwort, bevor sie gestreamt wird.
- **Suche, die Deutsch versteht.** pgvector + PostgreSQL-Volltextsuche `german` + Trigramme für Komposita (*Ersatzteil* → *Ersatzteilservice*), zusammengeführt mit Reciprocal Rank Fusion.
- **Gemessene Qualität.** 44 feste Testfälle (DE/EN, inklusive Angriffe) laufen in der CI; öffentliche Metrikseite. Live-Lauf vom 06.12.2026 (Gemini 3.1 Flash-Lite): 97,7 % richtiger Status, 0 Datenlecks, 5 von 5 kuratierten Angriffen blockiert, ca. 0,0006 € pro Antwort. Die Quote des Detektors bei umformulierten und mehrsprachigen Angriffen steht getrennt in [README.md](README.md#quality) (offline 0 von 15).
- **Kosten und Datenschutz.** Jede Anfrage wird mit Tokens und Kosten protokolliert, ein Tageslimit schützt die Demo, Logs werden nach 30 Tagen automatisch gelöscht.
- **Übergabe an Menschen.** Unsichere Fälle landen in einer Warteschlange im Filament-Adminbereich; die Antwort kommt per E-Mail und im Widget.

## Datenschutz (DSGVO)

Welche Daten an Google Gemini gehen, was maskiert und was verschlüsselt wird und wie lange gespeichert wird, steht in [docs/GDPR.md](docs/GDPR.md). Wichtig für den Echtbetrieb: Für Nutzer in der EU ist laut Gemini-API-Bedingungen ein bezahlter Tarif nötig; die öffentliche Demo läuft im kostenlosen Gemini-Tarif und nur mit fiktiven Daten. Bitte keine echten personenbezogenen Daten eingeben.

## Ausprobieren

- Live-Demo: [support-copilot-9843100504.europe-west3.run.app](https://support-copilot-9843100504.europe-west3.run.app) (Cloud Run + Neon, Frankfurt; Daten werden jede Nacht zurückgesetzt; die erste Anfrage nach einer Pause kann ca. 20 s dauern: Kaltstart von Container und Neon)
- Im Browser ohne Installation: [GitHub Codespaces](https://codespaces.new/krivbass3d/support-copilot)
- Lokal mit Docker: [Quick start](README.md#quick-start-local)
- Beispielfragen: [Try it](README.md#try-it)

## Technik

Laravel 12 · PHP 8.4 · PostgreSQL 17 + pgvector · Google Gemini über das Laravel AI SDK · Lunar 1.5 + Filament 4 · Livewire 3 · Pest, Larastan, Pint, GitHub Actions.

Architektur: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · Entscheidungen: [docs/DECISIONS.md](docs/DECISIONS.md) · Lizenz: MIT.
