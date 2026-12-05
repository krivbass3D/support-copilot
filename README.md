# Support-Copilot for Laravel shops

[![CI](https://github.com/krivbass3d/support-copilot/actions/workflows/ci.yml/badge.svg)](https://github.com/krivbass3d/support-copilot/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

> **Work in progress.** This README grows with every implementation step.

Support-Copilot is a Laravel package (`krivbass3d/support-copilot`) that adds an AI support assistant to an online shop, plus a demo shop built on [Lunar](https://lunarphp.com).

The assistant will:

- answer customer questions from the catalog, FAQ, shipping and return policies, **always with a link to the source**;
- show order status and DHL tracking, **only for the customer's own orders**;
- hand the conversation over to a human in the admin panel when it is not confident.

What sets it apart from a typical AI demo:

- quality measured on a fixed evaluation set, with a public metrics page;
- protection against prompt injection and cross-customer data leaks;
- request and cost logging;
- German-aware hybrid search (PostgreSQL full-text `german` + pgvector);
- a DSGVO/GDPR note on what data goes to the model, what is masked and where it is stored.

## Tech stack

| Layer | Choice |
|---|---|
| Framework | Laravel 12, PHP 8.4 |
| Shop | Lunar 1.5 (admin on Filament 4) |
| Frontend | Blade + Livewire 3 |
| Database | PostgreSQL 17 + pgvector |
| LLM / embeddings | Google Gemini (free tier) |
| Local dev | Laravel Sail (Docker, WSL2) |
| Hosting (planned) | Google Cloud Run + Neon |
| Quality | Pest, Larastan (level 6), Pint |

## Repository layout

```
packages/support-copilot/   the package (installed via a Composer path repository)
app/, resources/, routes/    the demo shop
```

## Quick start (local)

Requirements: Docker and WSL2 (on Windows) or Linux/macOS.

```bash
cp .env.example .env              # then fill DEMO_ADMIN_PASSWORD
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd)":/app -w /app composer:2 install --ignore-platform-reqs
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan lunar:create-admin
./vendor/bin/sail artisan copilot:doctor
```

| URL | What |
|---|---|
| http://localhost | Demo shop |
| http://localhost/lunar | Admin panel |
| http://localhost/support-copilot/health | Package health check |
| http://localhost:8025 | Mailpit |

## Knowledge index and search

Help pages (one chunk per section, cited with its anchor) and products (stable facts only; price and stock are read live) are indexed into `support_copilot_chunks`. Search is hybrid and limited to the question's language:

- **vector**: Gemini embeddings (`gemini-embedding-001`, 768 dimensions) via the [Laravel AI SDK](https://laravel.com/docs/ai-sdk), cosine distance with an HNSW index;
- **full-text**: PostgreSQL `german` / `english` configurations, terms OR-ed and ranked with `ts_rank_cd`;
- **trigram**: `pg_trgm` word similarity on titles and keywords, which catches German compounds (*Ersatzteil* → *Ersatzteilservice*) and typos;
- the three ranked lists are merged with Reciprocal Rank Fusion (k = 60).

Without `GEMINI_API_KEY` everything works on the keyword signals; chunks indexed without a key are embedded on the next run.

```bash
./vendor/bin/sail artisan copilot:index                 # incremental: only changed chunks are re-embedded
./vendor/bin/sail artisan copilot:index --fresh         # rebuild
./vendor/bin/sail artisan copilot:search "Wie lange dauert der Versand nach Österreich?" --locale=de
```

`demo:reset` updates the index as well. A retrieval mini-eval (`database/data/eval/retrieval.json`) runs in the test suite.

## Development

```bash
./vendor/bin/sail composer test      # Pest / PHPUnit
./vendor/bin/sail composer lint      # Pint (check only)
./vendor/bin/sail composer format    # Pint (fix)
./vendor/bin/sail composer analyse   # Larastan
```

## License

MIT, see [LICENSE](LICENSE).
