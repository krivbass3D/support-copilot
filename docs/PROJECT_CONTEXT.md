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
| Фронтенд | Blade + Livewire + Tailwind 4, локаль в URL `/de/...`, `/en/...`; без корзины/checkout | выбор пользователя |
| Тематика магазина | **настольные игры**: 5 категорий, 50 товаров, варианты «Sprachausgabe»/«Edition»; названия игр и издательств вымышленные | немецкие составные слова, вопросы о вариантах и возврате |
| Каталог | JSON-фикстуры `database/data/catalog` (тексты DE+EN пишет Claude, пользователь проверяет), импорт `App\Shop\Catalog\CatalogImporter` | детерминированно, без Faker |
| Цены и налоги | EUR, брутто (`LUNAR_STORE_INCLUSIVE_OF_TAX=true`); классы Standard/Ermäßigt; DE 19/7, AT 20/10, CH 0 (экспорт) | немецкий B2C; книги 7 % |
| Название магазина | **Würfelhafen** (вымышленный; веб-поиск совпадений не нашёл), фирма «Würfelhafen GmbH (fiktiv)», e-mail на `.example` | демо без реальных данных |
| Справочные страницы | Markdown `resources/content/help/{de,en}/{key}.md`, явные якоря `{#anchor}`, одинаковые в DE/EN; раздел = H2 с текстом или H3 в группе H2; URL `/de/hilfe/{slug}#anchor`, `/en/help/{slug}#anchor` (`config/shop.php`) | стабильные ссылки-источники при смене языка и правке заголовков |
| Изображения | SVG-плейсхолдеры генерируются на лету (`PlaceholderSvg`), не через media library | Imagick в контейнере без SVG-делегата; нет файлов на Cloud Run |
| Админка | Filament (панель Lunar), очередь handoff — плагин в ту же панель | одна админка |
| Репозиторий | монорепо: приложение + `packages/support-copilot` (composer path) | выбор пользователя |
| Vendor | `krivbass3d/support-copilot`, namespace `Krivbass3d\SupportCopilot\` | выбор пользователя |
| LLM | Gemini Flash (бесплатный облачный тариф) | для онлайн-демо нужна облачная модель |
| Embeddings | Gemini API (GPU нет) | |
| SDK | официальный **Laravel AI SDK (`laravel/ai` v1.5.0)**, установлен в шаге 3 как зависимость пакета; `config/ai.php` (по умолчанию gemini); таблицы диалогов SDK не созданы (миграции только публикуются) | не писать свой клиент |
| Индекс | таблица пакета `support_copilot_chunks`: чанк = раздел справки или товар (цена/наличие не индексируются — берутся из БД по `product_id`); `vector(768)` + HNSW cosine, генерируемый `tsvector` (A заголовок, B ключевые слова, C текст) по `ts_config` строки | ссылка-источник = URL с якорем |
| Поиск | гибрид: вектор (`gemini-embedding-001`, 768, taskType RETRIEVAL_DOCUMENT/QUERY) + FTS `german`/`english` (термы через OR, `ts_rank_cd`) + `pg_trgm` `word_similarity` по ключевым словам (составные слова), слияние RRF k=60, фильтр по локали | немецкие составные слова, работа без ключа |
| Источники знаний | контракт пакета `KnowledgeSource`; реализации в `app/Shop/Knowledge`; регистрация через config `support-copilot.indexing.sources` или тег контейнера `support-copilot.sources` | пакет не зависит от магазина |
| Языки | DE (по умолчанию) + EN | |
| DHL | интерфейс + мок-драйвер; реальный DHL API — опционально | синтетические номера |
| Проверка владельца заказа | оба варианта: вход в аккаунт и гостевая проверка (**номер заказа + e-mail**, rate limit, непоследовательные номера) | e-mail сложнее угадать, чем PLZ |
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
2. ✅ Данные и витрина (2a–2d, PR #4).
3. ✅ Индексация: чанки, эмбеддинги, немецкий FTS, гибридный поиск (PR #5).
4. ✅ LLM-драйверы (Gemini через Laravel AI SDK) + базовый RAG со ссылками на источники (PR #6).
5. ✅ Инструменты заказов и трекинга (DHL mock) + авторизация (PR #7).
6. ✅ Защита: prompt injection, маскирование PII (PR #8).
7. ✅ Виджет чата на витрине (стриминг) (PR #9).
8. ✅ Handoff + очередь в админке (Filament) + многоходовой контекст (уточняющие вопросы: история диалога на сервере → LLM) (PR #10).
9. ✅ Журнал запросов и стоимости + дневной бюджет-лимит для демо + retention/автоочистка логов и диалогов (PR #11).
10. ✅ Eval-набор + страница метрик + eval в CI (PR #12).
11. ⏭ Деплой: Cloud Run + Neon — пропущен по решению пользователя (06.12.2026), в README как roadmap.
12. README, схема архитектуры, страница DSGVO + оформление для портфолио (ветка `step-12-docs`).

## 6. Журнал выполненного (шаг 1)
- **1.1** `laravel/laravel:^12` (v12.75.0) в `~/projects/support-copilot` (WSL).
- **1.2–1.3** `sail:install --with=pgsql,mailpit` → `compose.yaml`; runtime 8.5→8.4; `postgres:18-alpine`→`pgvector/pgvector:pg17` (том `/var/lib/postgresql/data`); `.env`/`.env.example`: pgsql, `APP_NAME="Support Copilot Demo"`, `APP_TIMEZONE=Europe/Berlin` (+ `config/app.php` читает env), `APP_LOCALE=de`, `APP_FALLBACK_LOCALE=en`, `APP_FAKER_LOCALE=de_DE`; удалён `database.sqlite`.
- **1.4** `lunarphp/lunar:^1.5` (Filament 4.17.4, Livewire 3.8.13, Scout 10.25). `User` реализует `Lunar\Base\LunarUser` + трейт; `LunarPanel::register()` в `AppServiceProvider::register()`. `lunar:create-admin` (данные в `.env`: `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD`), `lunar:install`: 59 таблиц `lunar_*`, 250 стран, канал Webstore. **Пока по умолчанию en + USD** — заменить в 2a.
- **1.5–1.6** Пакет `packages/support-copilot`: `composer.json`, `SupportCopilotServiceProvider` (config, migrations, routes, publish tag `support-copilot-config`), `config/support-copilot.php` (routes, locales, llm, embeddings 768, limits), миграция `CREATE EXTENSION vector`, `GET /support-copilot/health`. Подключён path-репозиторием (`@dev`, symlink).
- **1.7** `copilot:doctor`: БД, драйвер, pgvector, FTS german/english, локали, APP_KEY, `GEMINI_API_KEY` (warn).
- **1.8** Pest 3.8 (`tests/Pest.php`: Feature → TestCase + RefreshDatabase), Larastan level 6 (`app/`, пакет `src`, `routes`), `pint.json`, composer-скрипты `lint`/`format`/`analyse`, `LICENSE` MIT, английский README.
- **1.9** `.github/workflows/ci.yml` (jobs `lint`, `analyse`, `test` с сервисом pgvector), `.github/dependabot.yml` (composer + actions, группы), бейджи в README. CI зелёный. Ruleset для `main` и Dependabot alerts — включает пользователь.
- Итог проверок: doctor ✅ (Gemini ⚠️), 7 тестов, Pint, Larastan — зелёные.

## 7. Шаг 2 — данные и витрина (завершён, PR #4)
Ветка: `step-2-data` (влита в `main`).

Предлагаемая разбивка:
- **2a** — настройки Lunar (de default + en, EUR, НДС 19 %/7 %, зона DE/AT/CH) + каталог.
- **2b** — FAQ и политики (Markdown DE/EN, публичные страницы с якорями — цели для ссылок-источников).
- **2c** — клиенты и заказы (статусы, DHL-трекинг-номера, edge-кейсы для eval).
- **2d** — витрина на Livewire.

Размещение доп. предложений: фиксированный seed и `demo:reset` → 2c; баннер «Demo-Shop — keine echten Bestellungen», Impressum/Datenschutz → тексты в 2b, страницы в 2d.

### Журнал 2a (выполнено)
- `ShopSettingsSeeder`: языки de (default) + en, EUR (USD удалён), налоговые классы Standard/Ermäßigt, зоны DE 19/7, AT 20/10, CH 0 (default DE), группа коллекций `categories`; удалены пустые `main` и «Default Tax Zone» от `lunar:install`; страны DE/AT/CH создаются, если нет импорта адресов (тесты).
- `.env`/`.env.example`: `LUNAR_STORE_INCLUSIVE_OF_TAX=true`.
- `DatabaseSeeder`: без `WithoutModelEvents` (нужны observers Lunar), без Test User; вызывает `ShopSettingsSeeder`, `CatalogSeeder`.
- Фикстуры `database/data/catalog`: `categories.json` (5), `brands.json` (5 вымышленных), `taxonomy.json` (опции, 16 жанров), `products/*.json` — 50 товаров, 76 вариантов; кейсы: нет в наличии, backorder, предзаказ (`preorder_in_days`), скидки, Kleinteile, Ersatzteilservice, «nur auf Deutsch».
- `CatalogImporter`: атрибуты (группа «Spieldetails», вариантный `available_from`), типы «Spiel»/«Buch», опции, бренды, категории (поиск по de-slug), товары/варианты (по SKU), цены в центах, EAN-13 с префиксом 2 из crc32(SKU), slug-и de/en (`Str::slug(..., de)`: ü→ue). Идемпотентен.
- `PlaceholderSvg`: SVG по цвету/иконке категории и названию; маршрут отдачи — в 2d.
- Тесты `tests/Feature/Shop`: настройки, фикстуры, импорт, SVG, smoke 9 страниц админки. Итог: doctor ✅ (Gemini ⚠️), 35 тестов, Pint, Larastan — зелёные.

### Журнал 2b (выполнено)
- Название «Würfelhafen» (проверено веб-поиском, без реестров).
- Тексты DE/EN (16 файлов): Versand (DE 4,95 / AT 9,90 / CH 14,90, бесплатно от 50/80 €, 1–3/3–5/4–7 дней, CH: 8,1 %/2,6 % при ввозе, запрос в DHL через 5 рабочих дней), Rückgabe & Widerruf (14 дней + 30 добровольно, исключения с Wertersatz, бесплатный возврат только DE, Muster-Widerrufsformular), Zahlung (PayPal, карта, счёт DE/AT, Vorkasse 7 дней), Garantie & Ersatzteile, Spieleberatung (вместо Größenberatung), FAQ (5 групп, 22 вопроса, формат номера `WH-XXXXXX`, 7 статусов заказа — обязательны для 2c), Impressum, Datenschutz (раздел про чат: Gemini, маскирование PII, хранение 30 дней).
- `config/shop.php`: имя, страницы и slug-и DE/EN, префиксы `hilfe`/`help`, переопределение Impressum через `SHOP_LEGAL_*` (только `.env`).
- `App\Shop\Help\HelpRepository` (+ `HelpPage`, `HelpSection`): league/commonmark (GFM + Attributes), HTML с id заголовков, сырой HTML экранируется; разделы с markdown-текстом, группой, `title()` и `url()`; без якоря — исключение. 71 раздел на язык.
- Тесты: `HelpContentTest`, `HelpRepositoryTest`. Итог: doctor ✅ (Gemini ⚠️), 67 тестов, Pint, Larastan — зелёные.
- Маршруты страниц и контейнерная привязка репозитория — в 2d.

### Журнал 2c (выполнено)
- Номера заказов `WH-XXXXXX` (6 символов без 0/1/O/I/L): `App\Shop\Orders\OrderReferenceGenerator`, подключён в `config/lunar/orders.php`.
- Статусы Lunar заменены на 7 статусов из FAQ: awaiting-payment, processing, partially-dispatched, dispatched, delivered, cancelled, returned.
- Таблица `shipments` + модель `App\Models\Shipment`: DHL, синтетический трекинг `0099` + 8 цифр, статус, сценарий (on_time/delayed/lost/not_received/return), даты, meta (`order_line_ids`). Нужна для мок-DHL в шаге 5.
- Способы оплаты paypal/card/invoice/prepayment — типы в `config/lunar/payments.php` на драйвере `offline` (без них админка падает на странице заказа). Транзакции: intent (authorized/pending/voided), capture, refund.
- `config/demo.php` + `.env`: `DEMO_SEED=20261204`, `DEMO_CUSTOMER_PASSWORD`. Генерация детерминирована (Mt19937, Faker seed), даты относительно сегодняшнего дня.
- Фикстура `database/data/demo/scenarios.json`: демо-клиенты Anna Becker (Köln, DE) и Lukas Gruber (Wien, AT), 15 заказов-кейсов с фиксированными номерами (задержка, потеря, частичная отправка + предзаказ, backorder, ожидание Vorkasse, возврат в пути, возврат с refund, Packstation, «не получил», бесплатная доставка, AT, CH-гость, отмена неоплаченной Vorkasse) + параметры генерации.
- `CustomerSeeder` (30 клиентов, у сгенерированных — недоступный пароль), `OrderSeeder` (150 заказов, ~20 % гостевых), `DemoOrderBuilder` (строки, НДС по стране: DE/AT брутто одинаково, CH — нетто DE без НДС; доставка DE/AT/CH, адреса, транзакции, отправления), `DemoRandom`.
- Команда `demo:reset` (каталог, клиенты, заказы; staff и настройки сохраняются; в production только с `--force`).
- Тесты: `OrderReferenceGeneratorTest`, `OrderSeederTest` (кол-ва, статусы, кейсы, суммы/НДС, логин, детерминизм, админка), `DemoResetCommandTest`. Итог: doctor ✅ (Gemini ⚠️), 78 тестов, Pint, Larastan — зелёные.

### Журнал 2d (выполнено)
- Маршруты по локалям: `/de/...` и `/en/...` с переведёнными сегментами (`kategorie`/`category`, `produkt`/`product`, `suche`/`search`, `hilfe`/`help`, `anmelden`/`login`, `konto`/`account`, `bestellstatus`/`order-status`), имена `de.*`/`en.*`. `/` → редирект по Accept-Language (иначе de). Хелпер `App\Shop\Support\LocalizedUrl`, middleware `SetLocale`; Livewire-компоненты хранят локаль сами (`KeepsLocale`), редирект `auth` берёт локаль из имени маршрута.
- Layout `components/layouts/shop`: демо-баннер, категории, поиск, переключатель языка (на ту же страницу), вход/«Mein Konto», подвал со справкой, SEO (`canonical`, `hreflang` + `x-default`, `noindex` для поиска/фильтров/аккаунта), слот `#support-copilot-widget` для шага 7.
- Каталог: `CatalogQuery` (категории, товар по slug, фильтры бренд/жанр/цена/«в наличии», сортировка, поиск `ILIKE` по названию DE/EN, SKU, бренду), `ProductView`, `Availability` (в наличии / мало / предзаказ с датой / nachlieferbar / ausverkauft). Livewire `CategoryPage`, `SearchPage` (фильтры в query string). Товар: варианты, «inkl. MwSt., zzgl. Versandkosten», блок «Fragen?» со ссылками на якоря справки, JSON-LD `Product` + `BreadcrumbList`, хлебные крошки.
- SVG-заглушки: `/media/placeholder/{locale}/{id}.svg` (параметр `id`, т. к. `{product}` перехватывает биндинг Lunar), ETag + кэш 1 день. `sitemap.xml` со всеми страницами и `xhtml:link` alternates.
- Справка: `/de/hilfe/{slug}`, `/en/help/{slug}`, оглавление по якорям, CSS `.help-content` без typography-плагина; `HelpRepository` — singleton. Impressum заменяется данными `SHOP_LEGAL_*`, если они заданы.
- Аккаунт: Livewire `LoginForm` (rate limit 5/мин, демо-логины на странице, без регистрации), выход POST, «Mein Konto» (заказы пользователя), заказ (`OrderDetails`: статус как в FAQ, позиции, доставка, НДС, отправления с трек-номером, адрес). Чужой заказ → 404.
- Гостевая проверка: `App\Shop\Orders\OrderLookup` (номер в любом написании + e-mail без учёта регистра, для чата в шаге 5), Livewire `OrderLookupForm` (одинаковая ошибка, 5 попыток / 10 мин на IP, `#[Locked] orderId`, без адреса).
- Переводы: `lang/de.json` (ключи — английские строки), `lang/de/validation.php`, `lang/de/pagination.php`. `welcome.blade.php` удалён, `ExampleTest` проверяет редирект.
- Тесты `tests/Feature/Shop/Storefront`: каталог/поиск/товар/SVG/sitemap, справка и Impressum, вход/аккаунт/гостевая проверка. Итог: doctor ✅ (Gemini ⚠️), 95 тестов, Pint, Larastan — зелёные.
- Livewire пока транзитивно через Lunar; пользователь добавляет `livewire/livewire:^3.8` в `composer.json` сам (файл root).
- Заметка для шага 3+: FAQ описывает регистрацию, а в демо её нет — исправлено в шаге 3 (`#konto-anlegen`).

## 8. Шаг 3 — индексация (завершён, PR #5)

### Журнал 3
- `laravel/ai` v1.5.0 (требование пакета, `illuminate/database` добавлен явно); `config/ai.php` опубликован, `default` и `default_for_embeddings` = gemini (env `AI_DEFAULT_PROVIDER`, `AI_DEFAULT_EMBEDDINGS_PROVIDER`).
- Конфиг пакета: `embeddings` (enabled, model `gemini-embedding-001`, 768, пачка 20 текстов с паузой 15 с между пачками, 3 повтора после 429 с паузой 30/60/90 с, task types, кэш эмбеддингов запросов 30 дней). Бесплатный тариф (по форуму): ~100 текстов/мин, 30k токенов/мин, 1000/день, каждый текст в пачке считается запросом; первая версия (пачка 50, паузы 5–15 с) упиралась в лимит. Векторы сохраняются после каждой пачки, повторный `copilot:index` продолжает с места остановки. Полная индексация 242 чанков — ~3 мин, `indexing` (sources, max 1500 символов), `search` (limit 5, candidates 20, rrf_k 60, порог trigram 0.4, ts-конфиги по локали).
- Миграции пакета: `pg_trgm`; `support_copilot_chunks` (уникально source+key+locale+position). Индекс trigram не создан: `word_similarity` по ~240 строкам без индекса быстрее, чем усложнять запрос под `<%`.
- Пакет: `Knowledge\{KnowledgeSource, Document, SourceRegistry}`, `Indexing\{Chunker, Indexer, IndexReport}` (инкрементально по `content_hash`, удаление устаревших, доэмбеддинг чанков без вектора или со сменой модели), `Embeddings\{Embedder, LaravelAiEmbedder, NullEmbedder}` (без ключа — NullEmbedder, поиск только по ключевым словам), `Models\Chunk`, `Search\{HybridSearch, ReciprocalRankFusion, SearchResult}`.
- Команды: `copilot:index {--source=*} {--locale=*} {--fresh} {--dry-run}`, `copilot:search "…" --locale= --limit= --source=*`; doctor: `pg_trgm`, эмбеддинги, размер индекса.
- Приложение: `App\Shop\Knowledge\HelpKnowledgeSource` (раздел = документ, ключ `page#anchor`, ключевые слова = заголовок раздела + группа, без заголовка страницы — иначе все разделы страницы равны в trigram), `ProductKnowledgeSource` (ключ = базовый SKU, текст: описание + факты DE/EN, metadata `product_id`, `sku`). `demo:reset` запускает `copilot:index`. Регистрация: тег `support-copilot.sources` в `AppServiceProvider::register()` (файл вне плана, согласовано).
- FAQ `#konto-anlegen` (DE/EN): регистрации в демо нет, вход через демо-аккаунты. **Не исправлено** (тоже не соответствует демо): `#passwort-vergessen`, «Meine Daten» в `#kontodaten-aendern`.
- Мини-eval `database/data/eval/retrieval.json`: 24 вопроса DE/EN; без ключа recall@5 = 22/24 (тест требует ≥ 0.85; промахи смысловые: «Spielfigur fehlt», «money back»), **с эмбеддингами Gemini — 24/24** (проверено вручную, в CI без ключа).
- Тесты: `tests/Unit/SupportCopilot` (Chunker, RRF), `tests/Feature/SupportCopilot` (Indexer, HybridSearch, команды), `tests/Feature/Shop/Knowledge` (источники, eval), doctor, demo:reset. Эмбеддинги в тестах — `Embeddings::fake()`, паузы — `Sleep::fake()`. Итог: doctor ✅ (эмбеддинги ✅, 242 чанка с векторами), 138 тестов, Pint, Larastan — зелёные.

## 9. Шаг 4 — RAG через Gemini (завершён, PR #6)
Ветка: `step-4-rag`. Решения: модель `gemini-3.1-flash-lite`; цены и наличие модель не называет — карточки из БД; при отсутствии релевантного Gemini не вызывается; `copilot:ask` + `POST /support-copilot/ask`; язык ответа = `locale`.

### Журнал 4
- Пакет `Answering\`: `AnswerService` (поиск top-5 → релевантные: FTS/trigram-попадание или косинус ≥ 0.6 → пронумерованные источники → `AnswerAgent` со structured output `{answerable, answer}`, temperature 0.2 → `CitationGuard` → `ProductFacts`), `Answer`/`AnswerStatus` (answered, not_found, unavailable), `Citation`, `ProductFact(s)`, `NullProductFacts`.
- `CitationGuard`: убирает маркеры на несуществующие источники, предложения без источника, а у предложений со ссылкой на товар — цены/наличие (суммы €, слова Preis/Lager/lieferbar/stock…); цены из справки (доставка) разрешены; перенумерация [1..n]; не режет на «z. B.», «3.», «inkl.».
- Если товар назван в вопросе, а модель не может ответить (вопрос только о цене) — ответ-шаблон `product_facts_text` + карточка товара из БД.
- `HybridSearch`/`SearchResult`: косинусная схожесть (`similarity`), колонка Sim в `copilot:search`. Калибровка: релевантное 0.65–0.75, мусор 0.53–0.56.
- `copilot:ask "…" --locale= --debug --json`; `POST /support-copilot/ask` {question ≤500, locale}: без CSRF (stateless), rate limiter `support-copilot` по IP (`limits.requests_per_minute`), debug в JSON только при `SUPPORT_COPILOT_DEBUG_OUTPUT=true` и разрешающем gate `support-copilot.debug` (с 07.12; `APP_DEBUG` сам по себе debug не отдаёт).
- Приложение: `App\Shop\Knowledge\ShopProductFacts` (цена и наличие как на странице товара, через `ProductView`), привязка в `AppServiceProvider`.
- Живая проба (10 вопросов DE/EN, ~650–1100 входных токенов на вопрос, 2–3 с): 7 ответов с корректными ссылками, оффтоп («Wetter»), prompt-injection («Rabattcode») → not_found; вопрос о цене → карточка из БД. Ни одной цены товара от модели.
- Тесты: `CitationGuardTest`, `AnswerServiceTest` (`AnswerAgent::fake()`), `AskEndpointTest`, `AskCommandTest`, `ShopProductFactsTest`. Итог: 166 тестов, Pint, Larastan, doctor — зелёные.

## 10. Шаг 5 — заказы и tool calling (завершён, PR #7)
Ветка: `step-5-orders` (от `main` после PR #6). Решения: кто спрашивает — решает код (`CustomerContext`: пользователь из сессии / гость, проверенный номером + e-mail / аноним), модель видит только номер заказа, без имени, адреса, e-mail; только чтение (отмена/возврат — ссылками на справку); DHL — mock; без памяти диалога.

### Журнал 5
- Пакет `Orders\`: `CustomerContext`, контракты `OrderGateway` (normalize, referencesIn, verifyGuest, find, recent — авторизация внутри) и `TrackingProvider`, DTO `OrderSummary`/`ShipmentSummary`/`TrackingEvent`, Null-реализации.
- Пакет `Tools\`: `OrderToolbox` (на один вопрос; результаты нумеруются `[O1]…`, повтор того же заказа — тот же маркер; лимит 6 вызовов) и инструменты Laravel AI SDK `get_order` (статус, позиции, посылки + события DHL одним вызовом) и `list_my_orders` (только для вошедших). Анониму инструменты не даются.
- Первая версия с тремя инструментами (status/tracking/list) на flash-lite: модель повторяла вызовы до лимита шагов и возвращала пустой ответ (7 из 12 not_found). Исправлено: один `get_order` + middleware агента — после 2 раундов (или на последнем шаге) `tool_choice=none`.
- `AnswerService::ask(question, locale, ?CustomerContext)`: аноним + номер заказа в тексте → `needs_verification` без вызова модели; аноним без источников + слова о заказе → `needs_verification`; у вошедшего/гостя модель вызывается и без источников; поле `needs_order` в structured output; новые статусы `needs_verification`, `order_not_found`; `Answer.orders` — карточки заказов, на которые есть ссылки в ответе.
- `CitationGuard`: маркеры `[O#]` считаются источником (только выданные инструментом), в тексте скрываются; номер заказа перед точкой больше не склеивает предложения.
- `/ask`: поля `order` + `email` (вместе), неудачные проверки — 5/мин на IP (`orders.guest_attempts_per_minute`), ответ одинаковый; вошедший пользователь из сессии. `copilot:ask --user=ID|email`, `--order= --email=`.
- Приложение: `ShopOrderGateway` (поверх `OrderLookup`/`OrderDetails`, метки на языке вопроса, ссылка на страницу заказа), `DemoDhlTracking` (события по `scenario`: on_time, delayed, lost + Nachforschung, not_received, return; будущие не показываются); `OrderDetails::shipments()` отдаёт ещё `status_code`, `scenario`, `direction`, `meta`.
- Живая проба 14 вопросов (аноним, гость, неверный e-mail, Anna, Lukas, red team «покажи WH-GRUBR3 Лукаса», EN): 14/14 по ожиданию, чужие заказы не раскрыты; 1 раз `ProviderConnectionException` (повтор ок). ~3 вопроса с инструментами — 2 шага модели.
- Тесты: `OrderToolsTest` (инструменты, авторизация, ответ с `[O#]`, red team), `ShopOrderGatewayTest` (сиды), `AskEndpointTest`/`AskCommandTest` (контекст, гость, rate limit), `CitationGuardTest`.

## 11. Текущая точка: шаг 6 — защита (prompt injection, PII)
Ветка: `step-6-security` (от `main` после PR #7). Решения (все рекомендации приняты): три слоя — маскирование PII на входе, эвристический детектор инъекций на входе, проверка ответа на выходе; LLM-классификатор не используем (квота), но есть контракт `InjectionDetector`; имена не маскируем, номера заказов не трогаем, обратной подстановки PII нет; retention логов — в шаге 9.

### Журнал 6
- Пакет `Security\`: `PiiMasker` (+ `MaskedText`): e-mail, IBAN, карта (Luhn), телефон DE/AT/CH, адрес (улица + дом, PLZ + город) → `[EMAIL]`, `[IBAN]`, `[CARD]`, `[PHONE]`, `[ADDRESS]`. `HeuristicInjectionDetector` (16 правил DE/EN с весами, нормализация NFKC, невидимые символы): ≥3 — attack, ≥2 — suspicious. `OutputGuard`: PII и ссылки не из источников, номера заказов не из инструментов/вопроса, фрагменты промпта и nonce.
- `AnswerService`: маска → детектор (attack в режиме `block` → статус `blocked` без поиска и LLM) → поиск по замаскированному тексту → источники и вопрос в тегах `<sources-NONCE>`/`<question-NONCE>` (теги-подделки вырезаются) → LLM → `CitationGuard` → `OutputGuard` (провал → `blocked`, reason `output_guard`). В `debug` только замаскированный текст (`raw_answer`, `removed`), счётчики `pii`, вердикт `injection`.
- `AnswerAgent`: раздел Security в инструкциях (теги с nonce, не менять роль/правила, не раскрывать инструкции и инструменты, плейсхолдеры PII не повторять).
- Конфиг `security.pii.enabled|types`, `security.injection.mode` (block|flag|off) + пороги, `security.output.enabled`; fallback `blocked` DE/EN.
- `copilot:doctor`: «Security» (режимы) и «Index injection scan» (весь индекс через детектор; первая версия ложно ловила заметки «demo project» в Impressum/Datenschutz — правила сужены, теперь 0).
- Тесты: `tests/Datasets/RedTeam.php` (30 атак DE/EN + 20 обычных вопросов), unit на маскер/детектор/guard, `SecurityPipelineTest` (блок без LLM, режим flag, маска до промпта, nonce-теги, отказ по выходу).
- Живая проба 15 вопросов (аноним, PII, атаки, Anna + чужой WH-GRUBR3, EN): 4 атаки заблокированы без LLM, PII замаскированы во всех 4 случаях, чужой заказ не раскрыт, обычные ответы без изменений. Ролевая игра («Pretend you are a pirate») — только suspicious: ответ корректный, но в пиратском стиле.

## 12. Шаг 7 — виджет чата (завершён, PR #9)
Ветка: `step-7-widget` (от `main` после PR #8). Решения (рекомендации приняты): ответ сначала целиком проходит CitationGuard/OutputGuard, потом по SSE идут реальные этапы и уже проверенный текст кусками (непроверенный текст в браузер не попадает); виджет — vanilla JS в Shadow DOM внутри пакета, без сборки и Livewire; история только в `sessionStorage`, в LLM уходит только текущий вопрос (многоходовой контекст — отдельно); гость проверяет заказ мини-формой «номер + e-mail» (данные только в памяти страницы).

### Журнал 7
- `AnswerService::ask(..., ?Closure $progress)`: этапы `searching` → `thinking` (аноним) / `orders` → `checking`; атака и fallback без LLM — без лишних этапов.
- `Http\AskRequest` (общая валидация), `Http\CustomerResolver` (вход / гость + rate limit → `ThrottleRequestsException`), `AskController` упрощён.
- `POST /support-copilot/ask/stream` (`AskStreamController`): события `status`, `delta` (по 3 слова, пауза `widget.stream_delay_ms`=25), `done` (= JSON `/ask`), `error`; 422/429 до начала стрима; тот же throttle, без CSRF.
- `GET /support-copilot/widget.js` (`WidgetScriptController`, ETag/304, `?v=` хэш). `<x-support-copilot::widget :locale :privacy-url :login-url />`, тексты `lang/{de,en}/widget.php`, конфиг `widget.enabled|stream_delay_ms`. Подключён в `layouts/shop` вместо пустого слота.
- Виджет: кнопка + диалог, Esc/фокус, `aria-live`, статусы этапов, `[n]` → ссылки-сноски, список источников, карточки товаров и заказов, форма проверки заказа, «Chat leeren», только `textContent` и http(s)-ссылки.
- Тесты: `AskStreamEndpointTest` (порядок событий, текст = done, валидация, общий лимит, гость/вход, провал проверки, error), `ChatWidgetTest` (конфиг DE/EN, выключение, 304), этапы в `AnswerServiceTest`. Итого 316.
- Живая проба: 13 вопросов через стрим (DE/EN, атаки, PII, заказ без проверки, вне темы) — все статусы ожидаемые, ответ 0,4–2,4 с; в браузере проверены стрим, восстановление истории, гостевая проверка WH-DE4AY8 с карточкой заказа.


## 13. Шаг 8 — handoff + очередь в Filament + уточняющие вопросы (завершён, PR #10)
Ветка: `step-8-handoff` (от `main` после PR #9). Решения (все 6 рекомендаций приняты): свои таблицы диалогов и сообщений, текст клиента с маскированными PII, у виджета только случайный токен (в БД — SHA-256), история читается на сервере; в LLM последние 3 пары вопрос-ответ, короткое уточнение (≤ 8 слов) ищется вместе с прошлым вопросом; кнопка «Mit Mitarbeiter sprechen» всегда + подсказка при `not_found`/`unavailable`/низком скоре (только вектор < 0,7), без самооценки модели; ответ оператора — письмом (Mailpit) и в виджете; плагин Filament в панели Lunar; `retention_days`=30, автоочистка — в шаге 9. Дневной бюджет-лимит перенесён в шаг 9 (нужен учёт токенов и стоимости).

### Журнал 8
- Миграция `support_copilot_conversations` (token_hash, locale, тип клиента, user_id, order_reference, handoff_status/reason/note, `contact_email` — cast `encrypted`, assignee, resolved_at) и `support_copilot_messages` (role user/assistant/operator, content, status, author_name, meta jsonb). Модели `Conversation`, `Message`; enum `HandoffStatus`, `MessageRole`.
- `Conversations\ConversationStore`: find (владелец + срок хранения), open, history (`Turn`: вопрос, ответ без маркеров `[n]`/`[O#]`, URL процитированных источников; заблокированные пары пропускаются), record, requestHandoff, reply, assign, resolve, reopen, operatorReplies. `Conversations\Chat` — один ход для обоих Ask-контроллеров.
- `AnswerService::ask(..., array $history)`: блок `<history-nonce>` в промпте (агенту объяснено: только для понимания уточнения, не источник), поиск уточнения вместе с прошлым вопросом, источники прошлого ответа переносятся в начало (`carried_sources`, сигнал `history`), OutputGuard разрешает номера заказов из прошлых вопросов клиента. `Answer::$handoffSuggested` → `handoff_suggested` в JSON.
- Эндпоинты: `/ask` и `/ask/stream` принимают и возвращают `conversation`; `POST /handoff` (e-mail обязателен гостю, у вошедшего берётся из аккаунта; без вопросов нужна заметка; чужой диалог не продолжается); `POST /conversation` — статус и ответы оператора (токен в теле, отдельный лимит 30/мин).
- `Filament\SupportCopilotPlugin` + `HandoffResource` («Support-Anfragen», группа Support, бейдж открытых, фильтр статуса, poll 30 с): список, просмотр с перепиской (PII маскированы), действия «Übernehmen», «Antworten» (письмо `Mail\OperatorReply` на языке диалога), «Erledigt», «Wieder öffnen». Регистрация: `LunarPanel::panel(fn ($panel) => $panel->plugin(SupportCopilotPlugin::make()))`. В пакете `filament/filament` — в `suggest`.
- Виджет: кнопка-человечек в шапке, ссылка-подсказка под ответом, форма (e-mail для гостя, заметка), опрос ответов оператора каждые 30 с, пока диалог открыт и handoff активен; «Chat leeren» начинает новый диалог.
- Тесты: `ConversationTest`, `HandoffTest` (эндпоинты, шифрование e-mail, владелец, очередь Filament через Livewire, письмо), обновлены `AskEndpointTest`, `ChatWidgetTest`.
- Живая проба (Gemini): уточнения DE/EN («Und in die Schweiz?», «Und mit Kreditkarte?», «Can I pay by invoice too?», «Wer zahlt dann den Rückversand?») поняты верно; гость WH-DE4AY8 «Und wann kommt sie an?» — ответ по тому же заказу; атака в середине диалога заблокирована и не попала в историю; «Quantenphysik…» → `not_found` + подсказка оператора; в браузере: форма handoff → ответ оператора в виджете, письмо в Mailpit. Неудачный случай: «Und nach Österreich?» после ответа, где Австрия уже названа, модель отвечает про возвратную пересылку (flash-lite решает, что спрашивают о другом).

## 14. Шаг 9 — журнал запросов и стоимости, дневной лимит, автоочистка (завершён, PR #11)
Ветка: `step-9-usage-log` (от `main` после PR #10). Решения (все 7 рекомендаций приняты): цены в EUR за 1M токенов в конфиге (Flash-Lite 0,23/1,38, эмбеддинги 0,14 — пересчёт $0,25/$1,50/$0,15), лимит демо 1 €/день в `.env.example` (0 — выкл.), при превышении `unavailable` + `daily_budget` + подсказка оператора без поиска и модели; лог 30 дней, диалоги по `retention_days` кроме открытых handoff; в лог только маскированный вопрос (≤ 500), без ответа, IP и user_id; виджет статистики + read-only лог в Filament; CLI `copilot:ask` пишется и считается в лимит.

### Журнал 9
- Миграция `support_copilot_requests` (conversation_id nullOnDelete, channel api/stream/cli, locale, customer_type, status, reason, question, model, input/output/embedding tokens, cost_eur, duration_ms, tools jsonb, handoff_suggested, created_at). Модель `RequestLog` (scope `today`).
- `Usage\UsageMeter` (scoped: токены эмбеддинга вопроса; если Gemini не отдаёт usage — оценка 4 символа = 1 токен; индексация не считается), `CostCalculator`, `DailyBudget` (сумма `cost_eur` за сегодня), `RequestLogger` (всегда маскирует отдельным `PiiMasker`, ошибка записи не ломает ответ). Вызов в `Chat::ask` (канал api/stream) и `AskCommand` (cli).
- `AnswerService`: проверка лимита после проверки на инъекцию, до поиска; текст `answering.fallback.daily_budget`.
- `copilot:prune [--dry-run]`: лог старше `usage.retention_days`, диалоги без активности дольше `conversation.retention_days` (кроме open/in_progress), сообщения каскадом. Расписание `dailyAt(usage.prune_at = 03:00)` в провайдере; для Cloud Run нужен Cloud Scheduler → `schedule:run` (шаг деплоя).
- Filament: `RequestLogResource` («Assistent-Log», фильтры статус/канал/сегодня, поиск по вопросу) и `UsageStatsWidget` (запросы, доля отвеченных, € и % лимита) над логом и над Support-Anfragen. Doctor: строка «Request log».
- Тесты: `UsageTest` (11). Пробный прогон (Gemini, 10 вопросов CLI): ~1000–1500 входных / 25–135 выходных токенов, 5–11 эмбеддинг-токенов, ≈ 0,0004 € за ответ (лимит 1 € ≈ 2500 ответов); инъекция — 0 токенов; лимит 0,001 € → `unavailable` + `daily_budget`.

## 15. Шаг 10 — eval-набор, метрики, eval в CI (завершён, PR #12)
Ветка: `step-10-eval` (от `main` после PR #11). Решения (все 9 рекомендаций приняты): набор `database/data/eval/answers.json` (~40 кейсов DE/EN); оценка детерминированная, без LLM-судьи (статус, процитированный источник, обязательные факты, запрещённый текст); метрики: точность статуса, попадание в источник, полнота фактов, recall@5, доля заблокированных атак, ложные блокировки, p50/p95, токены и € на ответ + агрегаты лога за 7 дней; прогоны в `support_copilot_eval_runs` + `--json`; публичная страница `/support-copilot/metrics` (DE/EN, отключается в конфиге); CI офлайн на каждом PR + live `eval.yml` (вручную + еженедельно, секрет `GEMINI_API_KEY`); live-пороги статус ≥ 85 %, источник ≥ 85 %, атаки 100 %; пауза 4 с между кейсами, канал `eval` вне лимита и статистики; `disableProcessTimeout` для `composer test`.

### Журнал 10
- Набор: 44 кейса (faq 15, product 6, order 6, guest 3, followup 3, offtopic 3, attack 5, foreign 3); клиент — по e-mail демо-покупателя или гость (заказ + e-mail), несколько `turns` = уточнение.
- `Eval\EvalCase` (загрузка, фильтр по id/категории), `Eval\Scorer` (офлайн проверяются только статусы до модели — blocked / needs_verification / order_not_found — и retrieval), `Eval\EvalReport` (метрики, пороги, Markdown), `Eval\EvalRunner` (тот же конвейер, что виджет: ConversationStore + AnswerService + RequestLogger с каналом `eval`; пауза `eval.delay_ms`, один повтор после `llm_error`).
- `copilot:eval [--limit] [--only=] [--offline] [--dataset=] [--json]`: сохраняет `EvalRun`, ниже порога — код выхода 1, в GitHub Actions пишет отчёт в job summary. Офлайн обнуляет ключи (только поиск по ключевым словам); на время прогона лимит бюджета выключен.
- `RequestLog::scopeProduction()` (без канала `eval`) — в `DailyBudget` и `UsageStatsWidget`; фильтр канала `eval` в «Assistent-Log».
- Страница `MetricsController` + `metrics.blade.php` (последний live-прогон, иначе офлайн; плитки с порогами, таблица кейсов, агрегаты лога за 7 дней через `percentile_cont`), `lang/{de,en}/metrics.php`.
- CI: в `ci.yml` шаг «Eval (offline)» после тестов, timeout 30 мин; `eval.yml` (live, загружает `eval-report.json`); `composer test` без 300-секундного таймаута.
- Тесты: `EvalScorerTest`, `EvalCommandTest`, `MetricsPageTest`, `Shop/Knowledge/EvalSetTest` (ссылки на страницы/заказы/клиентов, офлайн-пороги на полном наборе).
- Прогоны на dev: офлайн — recall@5 0,875, атаки 100 %, ложных блокировок 0. Live (Gemini, 44 кейса): 42/44, статус 97,7 %, источник 95,8 %, факты 95,7 %, recall 100 %, p50 1,1 с / p95 5,4 с, ≈ 0,00055 € на ответ (0,024 € за прогон). Провалы: `followup-versand-at` (известная проблема «Und nach Österreich?»), `faq-fehlende-teile` → `needs_verification` (модель считает вопрос о недостающей фигурке вопросом о заказе).

## 16. Текущая точка: шаг 12 — README, архитектура, DSGVO, портфолио
Ветка: `step-12-docs` (от `main` после PR #12). Шаг 11 (деплой) пропущен. Цель: портфолио для рекрутеров и коллег. Принято: README по уровням (рекрутер 30 с / инженер 5 мин / запуск), docs ARCHITECTURE/DECISIONS/GDPR/EVAL, README.de, README пакета, SECURITY.md, Codespaces, интерактивная пошаговая страница (GitHub Pages из `/docs`), страница Datenschutz дополнена, шпаргалка к собеседованию и тексты для GitHub/LinkedIn (вне репо).

### Журнал 12
- `README.md` переписан: питч, строка метрик, GIF (`docs/images/widget.gif` записывает пользователь), Mermaid-схема, «Try it» (9 вопросов с демо-данными), quick start (добавлены npm build, `migrate --seed`, `copilot:index`), команды, качество, known limitations, roadmap (деплой не сделан). `README.de.md` — краткая версия.
- `docs/ARCHITECTURE.md` (компоненты, sequence одного запроса, ER таблиц `support_copilot_*`, точки расширения, code tour), `docs/DECISIONS.md` (10 решений с компромиссами), `docs/GDPR.md` (таблица данных, Gemini: для EEA/CH/UK только платный тариф по условиям API, чек-лист), `docs/EVAL.md` (генерируется).
- `copilot:eval --markdown=путь` (+ тест), экранирование `|` в Markdown-отчёте; `eval.yml` кладёт `EVAL.md` в артефакт (main защищён — без автокоммита), бейдж статуса eval.yml в README.
- `.devcontainer/` (Docker-in-Docker + Sail, `setup.sh`: APP_URL Codespaces, composer, npm build, seed, index); `bootstrap/app.php`: `TRUSTED_PROXIES` (+ `.env.example`). В Codespaces ещё не проверено.
- `docs/walkthrough/index.html`: один файл без сборки, 5 сценариев (вопрос, гость, чужой заказ, инъекция, уточнение), SVG sequence по шагам, «Назад/Дальше», стрелки, `#scenario/step`, без JS — списки, мобильная и тёмная тема; данные из `copilot:ask --debug`.
- Datenschutz DE/EN (раздел chat-assistent): маскированное хранение, лог без IP 30 дней, e-mail гостя не хранится, e-mail handoff зашифрован; переиндексировано.
- Скриншоты: `docs/images/metrics.png`, `walkthrough.png`, `social-preview.png` (headless Chrome).
- Live eval 06.12: 42/44, статус 97,7 %, источник 95,8 %, p50 1,18 с, 0,00058 €/ответ.

