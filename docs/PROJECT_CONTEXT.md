# Support-Copilot — контекст проекта

> Память проекта для Claude Code. Обновлять в конце каждого шага: журнал, текущая точка, новые решения.

## 1. Идея
Готовый пакет для Laravel (+ демо-магазин), добавляющий AI-ассистента поддержки:
- отвечает по каталогу, FAQ, условиям доставки и возврата; **каждый ответ — со ссылкой на источник**;
- показывает статус заказа и трекинг DHL (**клиент видит только свои заказы**);
- при неуверенности передаёт диалог человеку в очередь в админке.

Отличие от типичных AI-демо:
- измерение качества на наборе тестовых вопросов (eval) + страница метрик;
- защита от prompt injection и утечек чужих заказов;
- журнал запросов и стоимости;
- поиск с учётом немецкого языка;
- заметка о DSGVO: какие данные уходят в модель, что маскируется, где хранится.

Ограничение: **нулевой бюджет** — синтетические данные, Gemini free tier, бесплатный хостинг.

Результат для портфолио: публичный репозиторий `krivbass3d/support-copilot` с английским README, демо по ссылке, схема архитектуры, страница метрик качества, одностраничник по потокам данных DSGVO.

## 2. Принятые решения
| Тема | Решение | Почему |
|---|---|---|
| Фреймворк | Laravel 12 | выбор пользователя |
| Магазин | **Lunar 1.5** (ядро + админка Filament 4), витрина — своя на Livewire | `lunarphp/livewire-starter-kit` не имеет stable и требует Laravel ^10/^11; Aimeos — свой стек; Bagisto — Vue + PHP 8.4; Liberu — малоизвестен |
| Фронтенд | Blade + Livewire (+ Tailwind, к подтверждению в шаге 2) | выбор пользователя |
| Админка | Filament (панель Lunar), очередь handoff — плагин в ту же панель | одна админка |
| Репозиторий | монорепо: приложение + `packages/support-copilot` (composer path) | выбор пользователя |
| Vendor | `krivbass3d/support-copilot`, namespace `Krivbass3d\SupportCopilot\` | выбор пользователя |
| LLM | Gemini Flash (бесплатный облачный тариф) | для онлайн-демо нужна облачная модель |
| Embeddings | Gemini API (GPU нет) | |
| SDK | планируется официальный **Laravel AI SDK (`laravel/ai`)** — Gemini, embeddings, agents, tool calling; проверить при шаге 4 | не писать свой клиент |
| Языки | DE (по умолчанию) + EN | |
| DHL | интерфейс + мок-драйвер; реальный DHL API — опционально | синтетические номера |
| Проверка владельца заказа | оба варианта: вход в аккаунт и гостевая проверка (номер заказа + PLZ/e-mail — уточнить) | |
| Handoff | только очередь в админке (без real-time чата) | |
| Хостинг | Google Cloud Run + Neon (Postgres + pgvector) | бесплатно |
| Локально | Laravel Sail в WSL2, PHP **8.4** (Sail по умолчанию ставил 8.5 — понижено ради совместимости Lunar/Filament), Postgres **17** (как Neon), pgvector | |
| Кэш/очередь/сессии | драйвер `database` (без Redis) | как будет на Cloud Run |
| Тесты | Pest 3 + PHPUnit 11, на Postgres `testing` (не SQLite) | pgvector/FTS в тестах |
| Git | пользователь коммитит сам; `main` защищён ruleset (PR + checks lint/analyse/test) | |

## 3. Аналоги (исследование)
- **Agentic AI Chatbot Builder** (Filament-плагин, платный): RAG, заказы для своего клиента, handoff. Нет eval, немецкого поиска, DSGVO-доков; закрытый.
- **Bagisto AI Chatbot** (Webkul, платный): поиск товаров на Elasticsearch, без заказов/pgvector.
- `laravelartist/rag-chat`, `sentix/ai-chatbot`, `larai-kit`: общий RAG/чат, не e-commerce, мало загрузок.
- Вывод: полного open-source аналога на Laravel нет. Ниша: eval + red-team, немецкий гибридный поиск, DSGVO.

## 4. Дополнительно согласовано (внедрять по ходу)
- Rate limiting и дневной бюджет-лимит для публичного демо.
- Стриминг ответов (SSE).
- Гибридный поиск: Postgres FTS `german`/`english` + pgvector, слияние RRF.
- Порог уверенности для handoff (скор retrieval + самооценка модели).
- Заказы — только через tool calling (`getOrderStatus` и т. п.), авторизация в коде; модель не видит БД.
- Red-team вопросы (prompt injection, чужие заказы) в eval-наборе; eval в CI.
- Маскирование PII до отправки в LLM (e-mail, телефон, адрес, IBAN); retention логов + автоочистка.
- Кэш ответов и эмбеддингов (лимиты free tier).
- Детерминированный seed (Faker `de_DE`, фиксированный seed), разворачивание демо одной командой, `demo:reset` для ночного сброса.
- MIT-лицензия, Pest, Larastan, Pint, GitHub Actions CI, Dependabot.

## 5. Дорожная карта
1. ✅ Каркас: Docker/Sail, Laravel 12, Postgres + pgvector, Lunar, пакет, инструменты, CI.
2. ⏳ Данные и витрина (разбито на 2a–2d, см. ниже).
3. Индексация: чанки, эмбеддинги, немецкий FTS, гибридный поиск.
4. LLM-драйверы (Gemini через Laravel AI SDK) + базовый RAG со ссылками на источники.
5. Инструменты заказов и трекинга (DHL mock) + авторизация.
6. Защита: prompt injection, маскирование PII.
7. Виджет чата на витрине (стриминг).
8. Handoff + очередь в админке (Filament).
9. Журнал запросов и стоимости.
10. Eval-набор + страница метрик + eval в CI.
11. Деплой: Cloud Run + Neon.
12. README, схема архитектуры, страница DSGVO.

## 6. Журнал выполненного (шаг 1)
- **1.1** `laravel/laravel:^12` (v12.75.0) в `~/projects/support-copilot` (WSL).
- **1.2–1.3** `sail:install --with=pgsql,mailpit` → `compose.yaml`; runtime 8.5→8.4; `postgres:18-alpine`→`pgvector/pgvector:pg17` (том `/var/lib/postgresql/data`); `.env`/`.env.example`: pgsql, `APP_NAME="Support Copilot Demo"`, `APP_TIMEZONE=Europe/Berlin` (+ `config/app.php` читает env), `APP_LOCALE=de`, `APP_FALLBACK_LOCALE=en`, `APP_FAKER_LOCALE=de_DE`; удалён `database.sqlite`.
- **1.4** `lunarphp/lunar:^1.5` (Filament 4.17.4, Livewire 3.8.13, Scout 10.25). `User` реализует `Lunar\Base\LunarUser` + трейт; `LunarPanel::register()` в `AppServiceProvider::register()`. `lunar:create-admin` (данные в `.env`: `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD`), `lunar:install`: 59 таблиц `lunar_*`, 250 стран, канал Webstore. **Пока по умолчанию en + USD** — заменить в 2a.
- **1.5–1.6** Пакет `packages/support-copilot`: `composer.json`, `SupportCopilotServiceProvider` (config, migrations, routes, publish tag `support-copilot-config`), `config/support-copilot.php` (routes, locales, llm, embeddings 768, limits), миграция `CREATE EXTENSION vector`, `GET /support-copilot/health`. Подключён path-репозиторием (`@dev`, symlink).
- **1.7** `copilot:doctor`: БД, драйвер, pgvector, FTS german/english, локали, APP_KEY, `GEMINI_API_KEY` (warn).
- **1.8** Pest 3.8 (`tests/Pest.php`: Feature → TestCase + RefreshDatabase), Larastan level 6 (`app/`, пакет `src`, `routes`), `pint.json`, composer-скрипты `lint`/`format`/`analyse`, `LICENSE` MIT, английский README.
- **1.9** `.github/workflows/ci.yml` (jobs `lint`, `analyse`, `test` с сервисом pgvector), `.github/dependabot.yml` (composer + actions, группы), бейджи в README. CI зелёный. Ruleset для `main` и Dependabot alerts — включает пользователь.
- Итог проверок: doctor ✅ (Gemini ⚠️), 7 тестов, Pint, Larastan — зелёные.

## 7. Текущая точка: шаг 2 — данные и витрина
Ветка: `step-2-data` (изменения в `main` через PR).

Предлагаемая разбивка:
- **2a** — настройки Lunar (de default + en, EUR, НДС 19 %/7 %, зона DE/AT/CH) + каталог.
- **2b** — FAQ и политики (Markdown DE/EN, публичные страницы с якорями — цели для ссылок-источников).
- **2c** — клиенты и заказы (статусы, DHL-трекинг-номера, edge-кейсы для eval).
- **2d** — витрина на Livewire.

**Вопросы, ожидающие ответа пользователя** (с рекомендациями):
1. Тематика магазина → рекомендовано **outdoor/туризм** (немецкие составные слова, варианты размер/цвет, вопросы о возврате).
2. Объём → ~**200 товаров**, 8–10 категорий, с вариантами.
3. Тексты товаров → **генерирует Claude**, JSON-фикстуры в репозитории (DE+EN), пользователь просматривает; не Faker.
4. Изображения → сгенерированные **SVG-плейсхолдеры** по категориям.
5. FAQ/политики → Markdown DE/EN: Versand (DHL, сроки, стоимость, DE/AT/CH), Rückgabe & Widerruf (14 дней законно + напр. 30 дней добровольно), Zahlung, Garantie, Größenberatung; публичные страницы с якорями.
6. Локаль в URL → префикс `/de/...`, `/en/...`.
7. Клиенты/заказы → ~30 клиентов, ~150 заказов всех статусов, даты относительно «сегодня», edge-кейсы (задержка, частичная отправка, потеря, возврат).
8. 2 демо-клиента с публичными логинами на демо-странице.
9. Гостевая проверка → номер заказа + **PLZ** или + **e-mail**?
10. Страницы витрины: главная, категория, товар, простой поиск, вход/регистрация, «Мои заказы» + детали, гостевая проверка, справочные страницы. **Без корзины/checkout** (заказы из сидера).
11. Стили → Tailwind 4 (дефолт Laravel 12) + простые компоненты.

Также предложено: баннер «Demo-Shop — keine echten Bestellungen», заглушки Impressum/Datenschutz, `demo:reset`, фиксированный seed.

**Следующее действие:** получить ответы 1–11 → прислать детальный план части 2a (план + файлы) → ждать подтверждения.
