# CLAUDE.md — Support-Copilot

Подробный контекст, решения, журнал и дорожная карта: @docs/PROJECT_CONTEXT.md

## Правила работы (обязательно)
1. Общение на русском: кратко, структурированно, без воды, без потери технической сути.
2. Работаем **по шагам**. После каждого шага пользователь проверяет реализацию сам. К следующему шагу — только по его команде.
3. Перед реализацией шага: задать **все уточняющие вопросы** и предложить то, что уместно, но не упомянуто.
4. Перед любыми правками: краткий пошаговый план + список затрагиваемых файлов → **ждать подтверждения**. Без явного разрешения файлы не создавать, не менять, не удалять.
5. **Git ведёт пользователь**: не делать `git commit`, `git push`, не создавать PR. Можно давать готовые команды.
6. В конце шага: что сделано, результаты проверок, как проверить самой, предложение следующего шага.
7. Секреты (пароли, ключи, токены) не выводить в чат и не коммитить; только `.env`.

## Окружение
- Windows 10 + **WSL2 Ubuntu**, проект: `~/projects/support-copilot` (в Windows: `\\wsl.localhost\Ubuntu\home\<user>\projects\support-copilot`).
- Сессия Claude Code открыта в **Desktop** на UNC-пути, shell — Git Bash на Windows. Поэтому **все команды запускать через WSL**:
  ```bash
  wsl -e bash -lc 'cd ~/projects/support-copilot && ./vendor/bin/sail artisan copilot:doctor'
  ```
- Файлы читать/править инструментами Read/Edit/Write по UNC-пути `\\wsl.localhost\Ubuntu\home\...`.
- PHP на хосте Windows — 8.1 (не использовать). PHP/Composer — только в контейнере Sail (`./vendor/bin/sail php|composer|artisan`).
- `sail psql` требует TTY → вместо него: `docker compose exec -T pgsql psql -U sail -d laravel -c "..."`.
- Apache2 в WSL отключён (занимал порт 80).

## Сервисы (Sail, `compose.yaml`)
| Сервис | Образ | Адрес |
|---|---|---|
| laravel.test | sail-8.4/app (PHP 8.4) | http://localhost |
| pgsql | pgvector/pgvector:pg17 | localhost:5432, БД `laravel`, тесты — `testing` |
| mailpit | axllent/mailpit | http://localhost:8025 |

- Админка Lunar: http://localhost/lunar (логин `DEMO_ADMIN_EMAIL`/`DEMO_ADMIN_PASSWORD` из `.env`).
- Health пакета: http://localhost/support-copilot/health.

## Стек (зафиксированные версии)
Laravel 12.75 · PHP 8.4 · Lunar 1.5.0 (`lunarphp/lunar`, админка на Filament 4.17) · Livewire 3.8 · PostgreSQL 17 + pgvector 0.8.7 · Gemini (LLM + embeddings, бесплатный тариф) · Pest 3.8 · Larastan 3.16 (level 6) · Pint (preset laravel) · хостинг: Google Cloud Run + Neon.

## Структура
```
packages/support-copilot/     пакет krivbass3d/support-copilot (path-репозиторий, symlink)
  src/                        namespace Krivbass3d\SupportCopilot\
  config/support-copilot.php
  database/migrations/
  routes/web.php              префикс /support-copilot
app/, resources/, routes/      демо-магазин
tests/                         Pest + PHPUnit (тесты идут на Postgres `testing`)
.github/workflows/ci.yml       lint, analyse, test (pgvector service)
docs/PROJECT_CONTEXT.md        контекст проекта
```

## Команды
```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan copilot:doctor     # проверка окружения
./vendor/bin/sail composer test              # Pest
./vendor/bin/sail composer lint              # Pint --test
./vendor/bin/sail composer format            # Pint fix
./vendor/bin/sail composer analyse           # Larastan
```
Перед сдачей шага все четыре проверки (doctor, test, lint, analyse) должны быть зелёными.

## Соглашения
- Логика ассистента — в пакете (`packages/support-copilot`), магазин-специфичное — в `app/`.
- Код, комментарии, README, коммиты — на английском. Контент магазина — DE (по умолчанию) + EN.
- Зависимости ставить через `sail composer require`, фиксировать версии в отчёте.
- Новая функциональность — с тестами. Postgres-специфичный код допустим (pgvector, FTS `german`).
- `main` защищён: изменения через ветку + PR, CI должен быть зелёным.
- Ассеты Filament/Lunar в `public/` коммитятся.

## Скиллы (`.claude/skills`, из mattpocock/skills)
Скиллы не отменяют правила выше: план и «ок» перед правками, git (commit/push/PR) делает пользователь.
- `/grill-me` → `grilling`: факты о проекте Claude ищет сам (grep/чтение фрагментов), без субагентов; пользователю задаёт только вопросы-решения.
- `/tdd`: тесты на Pest, швы согласовать до первого теста. Скиллов `codebase-design` и `code-review` нет — ссылки пропускать; ревью через встроенный `/code-review`. `GLOSSARY.md` нет.
- `/pr`: только текст описания PR по шаблону, PR не создавать.
- `/handoff`: дополнительно к `STATE.md`, не вместо него.
