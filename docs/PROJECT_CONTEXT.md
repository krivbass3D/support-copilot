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
| SDK | планируется официальный **Laravel AI SDK (`laravel/ai`)** — Gemini, embeddings, agents, tool calling; проверить при шаге 4 | не писать свой клиент |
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
- Заметка для шага 3+: FAQ описывает регистрацию, а в демо её нет — при индексации или правке текстов учесть.

**Следующее действие:** пользователь проверяет 2d и коммитит → шаг 2 завершён (PR `step-2-data` → `main`) → вопросы и план шага 3 (индексация).
