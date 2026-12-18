# System Specification: вебпортал університету на Drupal 11

*Версія 1.1 (оновлена за результатами архітектурного та безпекового рев'ю) · 28.11.2026 · Джерело: PRD «Розгортання та міграція вебпорталу Drupal 11», ред. 2.1 (KISS)*

**Умовні позначення.** `[PRD §N]` — вимога з PRD без змін. `[ASSUMPTION]` — технічне припущення, якого немає в PRD; підлягає підтвердженню. Домени (`site.edu.ua`, `old.site.edu.ua`, `registry.example.edu.ua`) — плейсхолдери. Код імплементації тут не наводиться; значення конфігурації подано як контракт.

## 0. Експрес-аудит

### 0.1 Підтверджені питання

Питання щодо мов новин D7 закрито: увесь архів новин D7 ведеться виключно українською мовою. Відповіді Q1–Q6 підтверджено 01.12.2026; деталі реалізації, не визначені відповідями, залишаються предметом проєктування.

| \# | Питання | Підтверджена відповідь |
| ----- | ----- | ----- | 
| Q1 | Які мови підтримуються для нових сторінок порталу? | `uk` (основна) + `en` для статичних сторінок, меню та опційних перекладів новин (2026-12-11); архів D7 мігрується лише `uk` |
| Q2 | Обсяг архіву D7 (кількість новин, ГБ файлів) і як ETL отримує доступ до БД D7? PRD описує файли (`rsync`), але не джерело БД | ≤ 10 000 новин (майже 7 000), ≤ 20 ГБ файлів; дамп БД D7 імпортується в тимчасову схему `d7_source` тієї ж MariaDB на час міграції й видаляється після cut-over |
| Q3 | Чи є staging-середовище? PRD згадує dev/staging, але не описує їх | dev/stage і production використовують однакові назви `drupal`, мереж, змінних, секретів, маніфестів та конфігурацій; відрізняються значення змінних і дані. Однакові назви потребують окремих Swarm-кластерів. Staging мігровано до `drupal` 2026-12-04. |
| Q4 | Очікуване навантаження та SLA? | ≤ 50 000 переглядів/добу, ≤ 200 одночасних відвідувачів у пік, \~95% анонімного трафіку; доступність 99,5%/міс., RPO 24 год, RTO 4 год |
| Q5 | Чи потрібні SMTP і форми зворотного зв'язку на запуску? | ні: форми з email-розсилкою та системні листи Drupal поза MVP; контакти — статичні сторінки; аварійне відновлення `uid=1` — через `drush uli`; email-сповіщення Update Manager вимкнені (замінені `composer audit` у CI) |
| Q6 | Як саме реалізується парсинг ресурсів OpenCloud на сторінках сайту — клієнтським JS у браузері чи PHP-бекендом Drupal? | PHP-бекенд Drupal формує з багаторівневої структури публічного посилання OpenCloud без пароля збережений HTML; розробник визначає типи, поля, правила зіставлення та за потреби розклад, редактор обирає тип і джерело та запускає ручне оновлення; файли відкриваються безпосередньо з OpenCloud; при збої зберігається останній успішний результат і редактор бачить помилку |

**Політика staging-first (рішення власника 10.12.2026).** Наявний staging `drupal` — ефемерне середовище, призначене для тестування. Усі зміни за замовчуванням тестуються безпосередньо на staging; додатковий ізольований стек, копію сайту або окреме Compose-середовище для тестів розгортати лише за прямою вказівкою власника. Звичайний тестовий деплой у межах погодженої задачі не потребує окремого погодження вибору середовища. Автоматичні перевірки, службові тестові БД PHPUnit, синтетичні фікстури, перевірки деплою та rollback залишаються обов'язковими за відповідними критеріями. Не спрямовувати руйнівні тести на активну БД сайту й не видаляти наявні дані або секрети без явного дозволу. Production — лише за окремим дозволом. Якщо тест неможливо безпечно виконати на staging, повідомити блокер і отримати пряму вказівку замість самостійного розгортання іншого стеку.

**Уточнення політики тестування (рішення власника 18.12.2026).** Для TDD, Unit/Kernel/Functional і статичних перевірок за замовчуванням використовувати багаторазовий Test Harness на тому самому staging Swarm, без повторних збірок/деплоїв при змінах, доступних через цільові mounts. Staging залишається для інтеграційного приймання, smoke, UI/E2E та перевірки фінальних runtime-образів. Дозволений окремий службовий тестовий Swarm-сервіс, не копія staging stack; не змінювати staging runtime, мережу чи активну БД. Kernel/Functional дозволені лише після доказової ізоляції тестової БД, credentials, filesystem та внутрішнього HTTP endpoint. Повторно використовувати перевірений `test_php`; до його валідації повідомляти блокер. Не послаблювати AC/DoD або production approval.

### 0.2 Головні ризики та прості рішення

**OIDC PoC decision (2026-12-04):** Select `oidc 2.3.3` with the project Entra Realm. The owner accepted the staging evidence, including the documented limit on negative tenant testing. Production activation requires separate approval; see `docs/poc/oidc.md`.

| \# | Ризик | Що зламається | Рішення | 
| ----- | ----- | ----- | ----- | 
| R1 | Entra ID Free Tier не підтримує призначення груп застосунку (`Groups assigned to the application` вимагає P1/P2), а режим `SecurityGroup` має ліміт 200 груп у JWT (Group Overages) | Адміністратори, які входять у >200 security-груп, не отримають клейм `groups` у токені | Використовується режим `Security groups` (`groupMembershipClaims: "SecurityGroup"`), клейм читається з **ID token (`user_data`)**, а не з `/userinfo`. Fallback для облікових записів із >200 групами — ручне призначення ролі `administrator` у `/admin/people` (адмінів одиниці) | 
| R2 | Сумісність OIDC-модуля з обов’язковою перевіркою ID token і PKCE потребує PoC: стабільні кандидати `oidc 2.3.3` і `openid_connect 1.7` виправляють security advisories, але статична перевірка виявила відсутність nonce у їхніх generic-потоках; `openid_connect 1.7` також декодує ID token без перевірки підпису | Невиконання контракту PKCE S256 або вимушене використання `alpha`-версії без SA | У специфікації зафіксовано функціональний OIDC-контракт (§5.2); за PoC обрано `oidc 2.3.3` із проєктним Entra Realm. Відсутність PKCE може бути прийнята лише для confidential server-side client із `client_secret`, але не скасовує перевірок підпису, issuer, audience, tenant, expiration і nonce. Активація в production потребує окремого погодження; див. `docs/poc/oidc.md` |

| R3 | Деплой і відкат на single-node: `docker stack deploy` до бекапу й maintenance mode запускає новий PHP-код на старій схемі БД, а Swarm `rollback` не відкочує схему БД і не синхронізує пару `nginx` + `php` | Помилки `500` під час релізу, пошкодження дампу БД, неможливість чистого відкату після `updatedb` | Послідовний 10-кроковий deploy-скрипт із блокуванням паралельних запусків (`flock` / CI concurrency): блокування трафіку (`503`) → зупинка `cron` → дамп БД → деплой пари `nginx` + `php` → `drush deploy` → контрольований smoke → запуск `cron` → відкриття трафіку (§6.3). Відкат = попередня пара образів + restore дампу БД (+ постійних файлів за потреби) | 
| R4 | Бюджет пам'яті: верхні межі лімітів (3G + 3G + 1G + 256M ≈ 7,3 ГБ) залишають <1 ГБ під ОС на ноді 8 ГБ; `max_children = 12` × `memory_limit = 384M` теоретично перевищує ліміт `php` | OOM-killer на піку навантаження | Базовий профіль — нижні межі: `mariadb` 2,5G (`innodb_buffer_pool_size = 1.5G`), `php` 2,5G, `cron` 512M, `nginx` 256M (разом ≈ 5,75 ГБ). Виміряти середній RSS процесу FPM на навантажувальному тесті (AC-13): при >150 МБ знизити `max_children` до 8–10 | 
| R5 | Якість міграції: медіа-токени D7, файли поза `file_managed` (IMCE), невідоме джерело БД, ризик петель редиректів між `site.edu.ua` і `old.site.edu.ua` | Биті картинки й посилання в архіві; нескінченні редиректи для мігрованих новин | PoC на вибірці з 100 новин до повного запуску; збереження `public://` 1:1; аудит некерованих файлів і звіти в `/srv/drupal/migration/reports/`; автоматична перевірка відсутності redirect loops між новим і старим сайтом (AC-04, AC-05) | 
| R6 | Інтерактивний переклад компонентів Canvas і fallback звичайних сторінок ще не готові до застосування; `LegacyFallbackSubscriber` легко зламати пріоритетом або кешуванням | Некоректні мовні версії; нова сторінка перекрита старим сайтом | Ізольований PoC перевірив перекладені заголовки та API-задані компоненти Canvas, а також `hreflang` і canonical звичайної сторінки. Тимчасовий fallback — звичайні сторінки Drupal; їх тип, права та перемикач ще треба налаштувати. Межі перевірки та конфлікт alias `/canvas` — у `docs/poc/canvas-multilingual.md`. Для підписника — PHPUnit Kernel-тести на пріоритет вище HTML-підписників ядра та `Cache-Control: no-store, max-age=0` (AC-06) |
| R7 | Некоректна конфігурація `reverse_proxy` за ланцюжком Traefik → Nginx → PHP-FPM | Drupal бачить `http://` замість `https://`, що ламає OIDC (`redirect_uri_mismatch`) та генерацію `canonical` | У кожному середовищі довіряти лише CIDR окремих ingress і tunnel overlay у Nginx і Drupal; Nginx передає Drupal початкову адресу Traefik (AC-02) |

### 0.3 Затверджений тулчейн розробки та контролю якості

**Правила та скіли агента**

* `AGENTS.md` — єдине джерело правил. Зміст: структура репозиторію, команди lint/test/build, заборони (не редагувати `config/sync` вручну — лише `drush config:export`; не чіпати `vendor/`; не комітити секрети; не додавати модулі поза переліком §3.2; production-код імутабельний).

* Скіли (короткі окремі файли, підключаються за темою): `drupal-config-management` (export/import, `drush deploy`), `drupal-migrate` (ідемпотентність, `migration_lookup`, rollback), `swarm-ops` (стек-файл, healthchecks, secrets, ротація), `security-baseline` (CSP, SSRF-allowlist, deny-list Nginx, OIDC).

**Перелік затверджених інструментів (усе поза цим переліком виключено)**

| Інструмент | Категорія | Призначення в проєкті | 
| ----- | ----- | ----- | 
| **Context7 MCP** | Документація (AI) | Актуальна документація Drupal 11.4, OIDC-модулів, Migrate API, Symfony EventDispatcher (запобігання галюцинаціям на API D7/D9) | 
| **PHPStan** | Статичний аналіз | Перевірка кастомних модулів (`web/modules/custom/`) із `mglaman/phpstan-drupal` (рівень 6+) | 
| **PHPCS** | Код-стайл | Відповідність стандартам `Drupal` та `DrupalPractice` | 
| **PHPUnit** | Автотести | Kernel-тести критичних кастомних компонентів: `LegacyFallbackSubscriber` (включно з пріоритетом і `max-age=0`), `DocRedirectController` (права доступу, bundle, валідація URL, no-cache), `MediaTokenReplace` | 
| **Gitleaks** | Безпека коду | Контроль витоку секретів у pre-commit та CI | 
| **Trivy** | Безпека образів | Сканування зібраних Docker-образів `drupal-php` і `drupal-nginx` на high/critical вразливості | 
| **Hadolint** | Лінтер Docker | Перевірка multi-stage `Dockerfile` | 
| **ShellCheck** | Лінтер скриптів | Перевірка deploy-, backup- та smoke-скриптів у `scripts/` | 
| **Yamllint** | Лінтер YAML | Перевірка стек-файлів, CI workflow, міграційних YAML і конфігів | 
| **SOPS + age** | Секрети | Шифроване зберігання env-файлів у Git та інтеграція з `shared-ci-cd.yml` і версійними Swarm Secrets | 

**Build/security policy (owner-approved 2026-12-18):** ROADMAP §1.2 defines DEV, ACCEPTANCE, SECURITY and RELEASE. Cached builds and trigger-based vulnerability scans are permitted during development; weekly and phase-gate security checks and the final blocking production scan remain mandatory. Explicit task and CI checks are not waived. Scan accepted image digests with fresh vulnerability data even when code is unchanged.

**Швидкий фідбек-луп:** pre-commit запускає `Gitleaks`, `Hadolint`, `ShellCheck`, `Yamllint`, `PHPCS`; CI-пайплайн запускає цей же набір плюс `PHPStan`, `PHPUnit`, `composer validate/audit`, `nginx -t` та `Trivy`. Після деплою виконується smoke-скрипт перевірки AC (§2.3).

## 1. Огляд та межі проєкту

**Суть і бізнес-ціль.** Новий офіційний вебпортал університету на Drupal 11 замінює застарілий сайт на Drupal 7: редактори працюють у візуальному конструкторі Canvas, архів новин зберігається з повним набором підготовлених редиректів, документи лежать в OpenCloud, вхід співробітників — через корпоративний Microsoft Entra ID.

**Ролі користувачів**

| Роль | Автентифікація | Права | 
| ----- | ----- | ----- | 
| Відвідувач | — | Читання публічного контенту | 
| Редактор новин / Модератор / Автор | SSO (Entra ID), роль призначається вручну в `/admin/people` | Створення, редагування, публікація за правами ролі; матриця прав — у `config/sync` `[ASSUMPTION]` | 
| Адміністратор | SSO + група Entra `Drupal-Site-Admins` (`SecurityGroup`) | Повний доступ | 
| Аварійний адмін (`uid=1`) | Локальний пароль, поза SSO (відновлення через `drush uli`) | Break-glass доступ | 
| DevOps / CI | Реєстр образів, доступ до Swarm, `shared-ci-cd.yml` | Деплой, бекапи, міграція (поза Drupal) | 

**In Scope (MVP)**

 1. Drupal Core 11.4 із вибірковими компонентами CMS 2.2 у Docker Swarm (single node, ≥ 8 ГБ RAM / ≥ 4 vCPU / SSD-NVMe): сервіси `nginx`, `php`, `mariadb`, `cron` за зовнішнім Traefik v3.

 2. Імутабельна збірка двох образів (`drupal-php`, `drupal-nginx`) з одного Git-коміту; конфігурація — `config/sync` у Git + послідовний 10-кроковий деплой із `drush deploy`.

 3. ETL-міграція архіву новин D7 (виключно українською) і прив'язаних медіа (зображення, документи, інлайн-картинки зі збереженням `public://` 1:1, конвертація медіа-токенів через `MediaTokenReplace`).

 4. **Пасивна генерація редиректів старих новин:** під час ETL створюється повний набір 301-редиректів мігрованих новин (старі аліаси, `/node/{old_nid}`, історичні 301-редиректи D7 → нові канонічні URL новин), але **в рантаймі нового порталу таблиця `redirect` не активується**, щоб не виконувати запит до БД на кожен вхідний HTTP-запит. Натомість цей набір зберігається як готовий до активації артефакт (наприклад, для Фази 2) та використовується для налаштування 301-редиректів на `old.site.edu.ua`.

 5. SSO через Microsoft Entra ID (Free Tier, single-tenant, OIDC-контракт із перевіркою модуля на PoC, JIT-провізіонінг, роль адміністратора через `SecurityGroup` із ID token).

 6. Media-бандл `cloud_document` і стабільний маршрут `/doc/{mid}` (HTTP 302 з `Cache-Control: no-store, max-age=0`, обов'язкова перевірка статусу публікації, бандлу, entity access і дозволеного хоста/протоколу/порту/формату шляху).

 7. Контрольований allowlist для парсингу й вбудовування ресурсів OpenCloud на сторінках сайту (CSP, CORS; серверний парсинг із SSRF-захистом і санацією).

 8. SEO-стек: `pathauto`, `metatag` (`canonical`, `robots`, Open Graph, **Dublin Core `DC.*`** для Google Scholar), `schema_metatag` (**JSON-LD `CollegeOrUniversity`, `NewsArticle`**), `simple_sitemap` (`hreflang`).

 9. **Єдиний активний механізм редиректів застарілих адрес на новому порталі — 404-fallback на `old.site.edu.ua`:** `LegacyFallbackSubscriber` (працює лише при `NotFoundHttpException`, без навантаження на звичайні `200`-запити) + Nginx для відсутніх старих файлів поза `styles|css|js`.

10. Консервація D7 на `old.site.edu.ua` у режимі read-only (Фаза 1: лише `GET`/`HEAD`, блокування логіну/адмінки, `X-Robots-Tag: noindex, follow`, заборона `Disallow: /` у `robots.txt`, 301-редиректи мігрованих новин на новий портал).

11. Експлуатація: бекапи (`mariadb-dump` від окремого read-only користувача БД через `docker exec` + локальний BorgBackup + зовнішній pull), healthchecks (включно з `cron`), ротація логів Docker (`10m × 5`), ліміт `dblog`, SOPS + age + версійні Swarm Secrets через `shared-ci-cd.yml`.

**Out of Scope (свідомо відкладено)**

* Valkey/Redis (Фаза 2, лише за доведеного пікового навантаження на БД); FastCGI microcache Nginx.

* Активація перевірки таблиці `redirect` на кожен вхідний запит нового порталу (до переходу `old.site.edu.ua` у статику або окремого рішення).

* Міграція не-новинного контенту, таксономій, форм, блоків і облікових записів авторів D7.

* Загальний кастомний API-клієнт OpenCloud, фонова синхронізація метаданих поза оновленням структурованих списків (Q6), Graph API-виклики, Entra App Roles.

* Мультинодовий/HA-режим, blue-green deployment, Kubernetes, CDN, WAF, зовнішній пошуковий рушій `[ASSUMPTION]`.

* REST/JSON:API, SMTP та форми з email-розсилкою `[ASSUMPTION]`.

* Переведення D7 у статичний HTML-архів (Фаза 2 консервації, через 3–6 місяців після запуску).

**Відомі обмеження MVP:** один вузол (SPOF, RTO до 4 год); плановий простій 30–90 с під час деплою (HTTP 503); RPO 24 год; сесії й кеш у MariaDB; ручне призначення всіх ролей, крім адміністратора; відкликання публікації `cloud_document` у Drupal не відкликає вже отриманий користувачем токен `/s/<token>` в OpenCloud.

## 2. Функціональні вимоги та сценарії

### 2.1 Ключові сценарії (User Flows)

**F1. Читання новини (анонім).** 1) `GET /news/...` → Traefik (TLS) → Nginx → PHP. 2) Nginx не виконує microcache; Drupal не звертається до таблиці `redirect`. 3) При cache hit Internal Page Cache віддає HTML; при miss — рендер із записом у кеш (cache tags/contexts). 4) Статику й зображення віддає Nginx без PHP (`expires max`, `sendfile on`).

**F2. Вхід співробітника (SSO).** 1) Клік «Увійти» → редирект на single-tenant endpoint Microsoft Entra ID (Authorization Code Flow, `state`, `nonce`, PKCE S256 за результатами PoC R2; scopes `openid profile email`, без `offline_access`). 2) Drupal обмінює code на токени (через `drupal_internal` HTTPS, із `client_secret` зі Swarm Secret), валідує підпис, `iss`/`aud`/tenant, `nonce`. 3) Пошук у `authmap` за незмінним `sub`; якщо немає — JIT-створення користувача з роллю `authenticated user` без ризику email account takeover (заборона автоматичного прив'язування до локального `uid=1` чи чужого акаунта лише за непідтвердженим email). 4) Хук читає клейм `groups` (`SecurityGroup`) з **ID token (`user_data`)**: якщо є GUID адмін-групи — видається роль `administrator`; якщо користувача вилучено з групи — роль `administrator` автоматично відкликається. 5) `uid=1` входить виключно локально.

**F3. Публікація новини.** 1) Редактор створює новину (поля — §4.1). 2) Додає зображення/документи через Media Library (ліміт завантаження до 25 МБ). 3) Pathauto формує `/news/YYYY-MM-DD/slug`. 4) Публікація інвалідує cache tags; новина одразу видима анонімам.

За рішенням власника Pathauto зберігає наявний аліас при зміні заголовка чи дати (`update_action: 0` для ввімкнених типів `node`). Ручне редагування аліасу або видалення новини може зробити ціль пасивного 301 неактуальною; перед cut-over мапу перевіряють за актуальними аліасами відповідно до задачі 3.10.

**F4. Документ з OpenCloud.** 1) Редактор завантажує файл в OpenCloud і створює публічне посилання `/s/<token>`. 2) У Drupal створює media `cloud_document` (`name`, `field_share_url`). 3) Вставляє в тіло через CKEditor 5 Media Library; на сторінці — стабільне посилання `/doc/{mid}`. 4) Відвідувач відкриває `/doc/{mid}` → `DocRedirectController` перевіряє: існування Media, бандл `cloud_document`, статус публікації, штатний `$media->access('view')`, валідність URL (протокол `https://`, дозволений хост, порт, формат шляху) → віддає `TrustedRedirectResponse` **302 Found** із `Cache-Control: no-store, max-age=0` (без кешування). 5) Якщо перевірка не пройдена — `404` або `403`. 6) Заміна посилання в OpenCloud діє миттєво без зміни `/doc/{mid}`.

**F5. Обробка запитів і старих адрес (порядок).**

1. Nginx: службові/заборонені шляхи (прямий `.php` поза `index.php`, `/vendor/`, `/sites/default/files/php/`, заборонені конфіг-файли) → миттєво `403`/`404` (ніколи не потрапляють у fallback на D7).

2. Nginx: файл існує на диску (включно з `/robots.txt`, `/.well-known/`, `/core/assets/`) → віддати напряму.

3. Nginx: файл у `/sites/default/files/` відсутній і шлях поза `styles|css|js` → `302` на `old.site.edu.ua` без PHP; у `styles|css|js` → передати в Drupal (`try_files $uri @rewrite;`) для генерації на льоту.

4. Drupal: штатний роутинг (без перевірки таблиці `redirect` на кожен запит). Якщо маршрут існує (нові сторінки, мігровані новини на нових URL) → `200 OK`.

5. Drupal (`NotFoundHttpException`, 404): `LegacyFallbackSubscriber` (пріоритет вищий за HTML-підписники виключень ядра) нормалізує шлях (без `query string` і кінцевого `/`) і ліниво перевіряє перевернутий PHP-масив дійсних адрес D7 (`legacy_paths.php`) → при збігу віддає `TrustedRedirectResponse` **302** на `old.site.edu.ua` із `Cache-Control: no-store, max-age=0` та `page_cache_kill_switch`. *(Для мігрованих новин `old.site.edu.ua` своєю чергою віддає постійний `301` на нову канонічну URL `/news/YYYY-MM-DD/slug` на `site.edu.ua` — без циклічних редиректів).*

6. Інакше → стандартна оформлена сторінка `404` Drupal без будь-яких звернень до старого сервера.

**F6. Реліз.** CI (`shared-ci-cd.yml`) перевіряє код і образи → push узгодженої пари `drupal-php` + `drupal-nginx` → послідовний 10-кроковий deploy-скрипт із блокуванням паралельних запусків (§6.3).

**F7. Міграція та cut-over (одноразово).**

1. `rsync` файлів D7 у `/srv/drupal/migration/source/` (read-only) та імпорт дампу БД D7 у тимчасову схему `d7_source`.

2. PoC-прогін на 100 новинах (включно з `MediaTokenReplace`, інлайн-картинками, звітом аудиту).

3. Повний запуск: `d7_news_files` (зі збереженням `public://` 1:1) → `d7_news_media_image` / `d7_news_media_document` → `d7_news` → генерація пасивного набору 301-редиректів новин (`d7_news_redirects` / експортний скрипт: старі аліаси, `/node/{old_nid}`, історичні 301-редиректи D7 → нові канонічні URL) у `/srv/drupal/migration/reports/` **без активації перевірки таблиці `redirect` у рантаймі Drupal 11**.

4. Експорт мапи 301-редиректів мігрованих новин для застосування на `old.site.edu.ua` та генерація `legacy_paths.php` (повний перелік валідних адрес D7).

5. Аудит некерованих файлів (IMCE) та перенесення знайдених файлів у `/srv/drupal/data/public/`.

6. Заморозка контенту D7 (15–30 хв) і дельта-запуск міграції (`high_water_property: changed`).

7. Перемикання трафіку; переведення D7 на `old.site.edu.ua` у read-only із 301-редиректами мігрованих новин.

8. Видалення `university_migrate`, пакетів `migrate_*` з коду та `composer.json`, а також видалення тимчасової схеми `d7_source` з MariaDB.

### 2.2 Бізнес-правила

| ID | Правило | 
| ----- | ----- | 
| BR-01 | Нові сторінки порталу завжди мають пріоритет над fallback на старий сайт `[PRD §7.2]` | 
| BR-02 | У рантаймі нового порталу активним є лише 404-fallback (`302`, `no-store, max-age=0`) на `old.site.edu.ua` та `/doc/{mid}` (`302`, `no-store, max-age=0`). Запити до таблиці `redirect` на кожен HTTP-запит не виконуються | 
| BR-03 | Мапа 301-редиректів мігрованих новин (старі аліаси, `/node/{old_nid}`, історичні 301-редиректи D7 → нові URL) генерується під час ETL як пасивний артефакт (не активується в рантаймі Drupal 11) і застосовується для 301-редиректів на `old.site.edu.ua`; немігровані URL D7 ніколи не імпортуються в модуль `redirect` | 
| BR-04 | Мігровані новини (лише українською) отримують нові `nid` і нові URL (Pathauto), зберігають `created`/`changed` та статус публікації, мають єдиного системного/редакційного автора `[PRD §4.2–4.3]` | 
| BR-05 | Файлова міграція зберігає шляхи `public://` 1:1 (без перейменувань і переміщень у нові каталоги) `[PRD §4.2]` | 
| BR-06 | Self-registration вимкнено; локальний пароль має лише `uid=1`; решта користувачів входять виключно через single-tenant SSO (Entra ID) | 
| BR-07 | Роль `administrator` синхронізується (видача та відкликання) за групою Entra (`SecurityGroup` з ID token); решта ролей призначаються вручну | 
| BR-08 | Бінарні файли OpenCloud не проксуються через PHP/MariaDB. Публічні посилання `/s/<token>` OpenCloud не є механізмом захисту конфіденційних документів: зняття з публікації в Drupal закриває `/doc/{mid}`, але не відкликає токен, який користувач уже отримав | 
| BR-09 | Контролер `/doc/{mid}` обов'язково перевіряє існування Media, бандл `cloud_document`, статус публікації, entity `view` access та строгий allowlist URL (схема `https://`, хост, порт, формат шляху); не кешується | 
| BR-10 | Для серверного парсингу OpenCloud у PHP дозволені лише `https://` запити на точний хост OpenCloud, таймаут 3–5 с, ліміт розміру відповіді та обов'язкова санація (`Xss::filter()` / Twig auto-escaping) `[PRD §6.2]` |
| BR-11 | Заборонені службові шляхи в Nginx віддають `403`/`404` і ніколи не перенаправляються на `old.site.edu.ua` | 
| BR-12 | Конфігурація змінюється лише через Git (`config/sync`); код у production імутабельний; відповідність перевіряється `drush config:status` у smoke-тесті | 

### 2.3 Критерії прийняття (Acceptance Criteria)

| ID | Критерій | Перевірка | 
| ----- | ----- | ----- | 
| AC-01 | Розгортання стеку з чистого середовища та початкова інсталяція однією процедурою; `nginx`, `php`, `mariadb`, `cron` переходять у стан `healthy` за ≤ 3 хв (включно з healthcheck `cron`) | `docker stack ps`, healthchecks | 
| AC-02 | `https://site.edu.ua/` → 200 через Traefik із валідним TLS; налаштовані `trusted_host_patterns`; Drupal коректно визначає `HTTPS` та клієнтський IP за ланцюжком Traefik → Nginx (`reverse_proxy_addresses` охоплює лише довірені проксі); `mariadb` і `php` недоступні ззовні | `curl`, `drush`, сканування портів |
| AC-03 | SSO: single-tenant Entra (спроба входу із забороненого tenant відхиляється); користувач із адмін-групою (`SecurityGroup` у ID token) отримує `administrator`, при вилученні з групи права `administrator` відкликаються; користувач без групи отримує `authenticated user`; повторний вхід не створює дубль (`authmap` за `sub`); відсутній email account takeover (`uid=1` ізольований і входить лише локально) | сценарій на staging + PoC звіт | 
| AC-04 | Міграція: ідемпотентність (`--update` без дублів); кількість опублікованих і неопублікованих новин у D11 = D7; `created`/`changed` збігаються; 0 битих `<img>`/`<drupal-media>` та внутрішніх посилань у вибірці з 200 новин; цілісність файлів `public://` 1:1; звіт аудиту некерованих файлів (IMCE) без незакритих позицій | `drush migrate:status`, звіт у `migration/reports/` | 
| AC-05 | Пасивний набір 301-редиректів мігрованих новин (`/node/{old_nid}`, старі аліаси, історичні 301-редиректи D7 → нові URL) сформований повністю без активації запитів до таблиці `redirect` на кожен вхідний запит D11; відсутні колізії `nid` та redirect loops між `site.edu.ua` і `old.site.edu.ua`; `200 OK` віддається лише для опублікованих новин | валідація артефакту + `curl` перевірка ланцюжка | 
| AC-06 | Fallback: коректна обробка `GET`/`HEAD`, мовних URL, службових маршрутів і кешованих 404; шлях зі списку → `302` на `old.site.edu.ua` із `Cache-Control: no-store, max-age=0`; після створення нової сторінки з тим самим шляхом → `200` миттєво без очищення кешу; невідомий шлях → `404` без вихідних запитів до D7; `?query` і кінцевий `/` нормалізуються | PHPUnit Kernel-тести + `curl` | 
| AC-07 | Відсутній файл у `/sites/default/files/` поза `styles/`, `css/`, `js/` → `302` від Nginx без PHP; Image Styles та агреговані CSS/JS генеруються на льоту; виконання `.php` у каталогах завантажень (`/sites/default/files/`) заблоковано, `/sites/default/files/php/` недоступний | `curl` | 
| AC-08 | `/doc/{mid}` → `302` (`Cache-Control: no-store, max-age=0`, без кешування) на `field_share_url`; зміна URL діє миттєво; неопублікована Media, неправильний bundle (не `cloud_document`), неіснуючий `mid` → `404`/`403`; заборонений URL/протокол/хост/порт → відмова | PHPUnit Kernel-тести + `curl` | 
| AC-09 | Послідовний 10-кроковий деплой працює з блокуванням паралельних запусків (`flock`/concurrency); `drush deploy` ідемпотентний; `drush config:status` чистий; узгоджений rollback (`nginx` + `php` + БД + постійні файли) успішно відпрацьований на staging | smoke-скрипт + staging drill | 
| AC-10 | Щоденний бекап (`mariadb-dump` від read-only користувача `backup`, без `d7_source` + BorgBackup) створюється та реплікується на віддалене сховище; повне відновлення на чистій ноді з віддаленого бекапу успішно пройдено **до** запуску в production | pre-launch restore test + квартальний регламент | 
| AC-11 | Негативні security-тести: Nginx блокує прямий `.php` (включно з `update.php`), `/vendor/`, `/sites/default/files/php/`, `composer.*`, `*.yml`, `*.twig`, `*.md`, кореневі `CHANGELOG/INSTALL/README.txt`, без блокування `/robots.txt`, `/.well-known/`, `/core/assets/`; заборонені шляхи не йдуть у fallback на D7; безпечні Text Formats (XSS-перевірка); `composer audit` і `Trivy` без high/critical | `curl` + CI (`Trivy`, `Gitleaks`, `composer audit`) | 
| AC-12 | `cron` працює під непривілейованим UID (`www-data`) кожні \~15 хв; час останнього успішного виконання контролюється (`/tmp/cron_ok` ≤ 40 хв); `dblog` не перевищує `row_limit` | `docker exec ... id`, healthcheck, `drush` | 
| AC-13 | Навантажувальний тест за погодженим профілем (Q4: 200 паралельних віртуальних користувачів із паузами між діями, \~95% анонімного трафіку) проходить без OOM-killer, без `5xx`, у межах TTFB SLA (§2.4), із фіксацією фактичного RSS процесів PHP-FPM | звіт навантажувального тесту на staging |
| AC-14 | Багатомовність (`uk`/`en`), коректні `canonical`, `hreflang`, XML `sitemap.xml`, метадані Dublin Core (`DC.*`), JSON-LD (`CollegeOrUniversity`, `NewsArticle`); режим консервації `old.site.edu.ua` підтверджено (`GET`/`HEAD`, логін/адмінка заблоковані, `X-Robots-Tag: noindex, follow`, у `robots.txt` немає `Disallow: /`) | автоматична перевірка HTML/заголовків + `curl` | 
| AC-15 | Мобільна адаптивність і доступність WCAG 2.1 AA (Lighthouse/axe на 3 базових шаблонах: головна, новина, сторінка Canvas) + проходження ручного редакційного чекліста (публікація новини, сторінки Canvas, вставка `cloud_document`) | звіт Lighthouse/axe + чекліст приймання | 

### 2.4 Нефункціональні вимоги

| Показник | Вимога | 
| ----- | ----- | 
| Продуктивність | Анонімні сторінки з кешу: TTFB p95 < 500 мс; без кешу < 1,5 с; адмінка < 3 с `[ASSUMPTION]` | 
| Навантаження | Профіль із Q4; `pm.max_children = 12` (діапазон 10–12) — стартово, коригується за результатами AC-13 `[PRD §3.1]` | 
| Доступність | 99,5%/міс.; планові зупинки — у вікно поза робочими годинами (30–90 с HTTP 503 на деплой); RPO 24 год; RTO 4 год |
| Масштабування | Лише вертикальне; горизонтальне — поза MVP | 
| Доступність інтерфейсу | WCAG 2.1 AA для публічних сторінок; перевірка Lighthouse/axe на 3 ключових шаблонах `[ASSUMPTION]` | 
| Спостережуваність | Healthchecks усіх 4 сервісів (включно з `cron`), stdout-логи з ротацією `10m × 5`, `dblog` із `row_limit: 10000` | 

## 3. Архітектура та технологічний стек

### 3.1 Вибір стеку

Стек базується на PRD з погодженим профілем `standard`; точні патч-версії фіксуються перевіркою сумісності компонентів CMS 2.2 ↔ core 11.4 ↔ PHP 8.5 ↔ обраного OIDC-модуля.

| Шар | Рішення | Чому найпростіше | 
| ----- | ----- | ----- | 
| CMS | Drupal Core 11.4 (`core-recommended ~11.4.0`, Composer 2.11.x) із вибірковими компонентами Drupal CMS 2.2 та Canvas | Інсталяція профілем `standard` із подальшим імпортом конфігурації; Starter, Blank і повний набір CMS recipes не встановлюються |
| Runtime | PHP-FPM 8.5, OPcache увімкнено, JIT вимкнено, `validate_timestamps=0` | Підтримується Drupal 11.4 і відповідає мінімуму Drupal 12; атомарне скидання кешу коду разом з образом |
| Веб-сервер | Nginx `stable-alpine` | Статика, FastCGI, 302-fallback для відсутніх старих медіафайлів, `/healthz` | 
| БД | MariaDB 11.4 LTS, InnoDB, `utf8mb4_unicode_ci`, `innodb_flush_log_at_trx_commit = 1` | Один stateful-сервіс із суворою ACID-надійністю; кеш і сесії теж у ній | 
| Кеш | Drupal Cache API, без Valkey/Redis | Мінус один сервіс і ризик витіснення сесій; Valkey — лише Фаза 2 | 
| Оркестрація | Docker Swarm, single node, мітка `node.labels.drupal == primary` | Вимога інфраструктури; без Kubernetes | 
| Ingress | Центральний Traefik v3 (TLS, Let's Encrypt) | Поза локальним стеком | 
| IdP | Microsoft Entra ID (Free Tier, single-tenant, `SecurityGroup`); обрано `oidc 2.3.3` із проєктним Entra Realm | Стабільний реліз із Security Advisory, без P1/P2 та Graph API |
| Файли документів | OpenCloud (PosixFS), лише публічні посилання `/s/<token>` | Без загального API-клієнта і фонової синхронізації метаданих поза Q6 |
| Бекап | `mariadb-dump` (read-only користувач `backup`) + локальний BorgBackup + зовнішній pull | Дедуплікація, ізоляція прав БД, винесення за межі ноди | 
| Секрети та CI/CD | SOPS + age у Git → версійні Swarm Secrets через наявний `shared-ci-cd.yml` | Уніфікований підхід університету; нуль секретів у відкритому вигляді | 

### 3.2 Структура системи

| Компонент | Відповідальність | Примітки | 
| ----- | ----- | ----- | 
| `nginx` | Прийом HTTP від Traefik, `set_real_ip_from`, статика, FastCGI, 302 для відсутніх старих файлів поза `styles|css|js`, `/healthz`, security-фільтрація та заголовки | 1 репліка, ліміт 256M | 
| `php` | Drupal, PHP-FPM 8.5, SSO, виконання `drush` під час деплою і міграції | 1 репліка, ліміт 2,5G |
| `cron` | Цикл `drush core:cron` кожні 900 с із оновленням `/tmp/cron_ok` для healthcheck | Той самий образ і UID (`www-data`), ліміт 512M | 
| `mariadb` | БД Drupal (+ тимчасова схема `d7_source` лише до cut-over) | 1 репліка, ліміт 2,5G, bind mount | 
| `university_site` (постійний кастомний модуль) | `DocRedirectController` (перевірка доступу + no-cache 302); `LegacyFallbackSubscriber` (404-fallback); `EntraGroupSync` (синхронізація `administrator` за `SecurityGroup` із ID token); власний Media Source plugin, якщо `media_entity_link` не підходить; сервіс серверного парсингу OpenCloud зі збереженням HTML та ручним або плановим оновленням (Q6) | Без власних таблиць БД (або одна індексована таблиця для fallback як запасний варіант) |
| `university_migrate` (тимчасовий кастомний модуль) | YAML-міграції D7, `MediaTokenReplace` process-плагін, експорт пасивного набору редиректів новин | Повністю видаляється після cut-over | 

**Contrib-модулі (постійні):** `oidc 2.3.3` із проєктним Entra Realm, `pathauto`, `metatag`, `schema_metatag`, `simple_sitemap`, модуль CSP (або заголовок на рівні Nginx), `media_entity_link` (лише за наявності стабільного релізу під D11 із SA).

**Додатково затверджені пакети:** `gin`, `autosave_form`, `field_group`, `focal_point`, `media_library_bulk_upload`, `scheduler`, `trash`, `easy_breadcrumb`, `coffee`, `dashboard`, `tagify`, `linkit`, `sam`, `menu_link_attributes`, `navigation_extra_tools`, `scheduler_content_moderation_integration`, `media_file_delete` та їхні залежності `crop` і `gin_toolbar`. Функціональне налаштування й перевірка застосовності виконуються під час реалізації відповідних можливостей порталу.

`automated_cron`, `announcements_feed` і системні email-сповіщення користувачів вимкнені: cron запускає окремий сервіс, аудит залежностей заплановано в CI, а email поза MVP; для аварійного входу використовується `drush uli`. Update Status (`update`) увімкнений із порожнім списком адрес сповіщень і входить до експортованої конфігурації. `layout_builder` зберігається як залежність Dashboard і Navigation.
**Canvas Component Library & Theme Foundation (P2.5.4; рішення власника 2026-12-13).** Підготувати інструментарій редактора, не остаточний дизайн університетського порталу. Власна frontend-тема `university_theme` генерується з Mercury StarterKit (не subtheme); джерело та версія StarterKit задокументовані, код теми й frontend lock-файл у Git. Gin лишається адміністративною темою. Рішення власника 2026-12-15: Stage A прийнято, Stage B дозволено. Mercury 1.0.6 (тимчасовий StarterKit), Canvas Palette 1.0.6, CVA 1.0.2, Webform 6.3.2 (Q11) та десять JS-бібліотек за [реєстром залежностей](poc/canvas-component-library.md). Початковий lock diff +14/0/0; при непогоджених відхиленнях зупинитися. Після генерації незалежної теми перевірити можливість видалення Mercury та CVA, зафіксувати окремий фінальний lock diff. Node 26.15.0 LTS — кандидат для build stage з фіксованим digest після перевірки npm ci/build. Webform 6.3.2 погоджено рішенням Q11 від 2026-12-13 виключно як обов'язкову технічну залежність Canvas Palette 1.0.6. Автоматично створену стандартну форму Contact зберегти закритою з вимкненими email handlers і без доступу неадміністративних користувачів; не створювати інших форм, не налаштовувати SMTP та не вмикати email handlers, не надавати редакторам прав керування Webform, не активувати необов'язкові Webform submodules; приховати Webform і Webform Popup у бібліотеці Canvas підтримуваним способом, перевірити маршрути та права анонімних користувачів, включити Webform до регулярного security-аудиту. Якщо підтримуваного способу приховування немає або потрібні додаткові залежності/права, зупинитися для рішення власника. Q11 не змінює функціональний scope; Stage B дозволено окремим рішенням 2026-12-15. Не встановлювати Starter/Blank/full CMS recipes, не оновлювати Canvas/Canvas Translate або інші наявні пакети без окремого рішення.

**Фактичне приймання P2.5.4 (2026-12-16):** власник прийняв інструментальну основу на staging. Mercury вилучено після генерації, CVA 1.0.2 збережено, Canvas Palette 1.0.6 та Webform 6.3.2 активні за Q11; Node 26.15.0 digest-pinned build, без Node/npm у runtime. C1–C5 та двомовний цикл 19/19 пройдено в погодженій вибірці. Повний дизайн, WCAG/SEO та production не прийнято. Докази й обмеження — [Stage C acceptance](poc/canvas-component-library.md#stage-c-acceptance-and-owner-closure-2026-12-16).

- Широка бібліотека корисних SDC із Mercury та Palette; усувати дублювання для нових сторінок без видалення чи зміни компонентів, які вже використовуються. Недоступні/небезпечні компоненти документувати. Редактори без адміністративних прав компонують сторінки, змінюють локальні фон, відступи, рамки, вирівнювання; глобальні стилі, типографіка, шапка, підвал і шаблони контролюються адміністратором/розробником. Не видавати права глобального дизайну або виконання довільного коду для цього завдання.
- Відтворювана збірка теми в окремому Docker build stage з фіксованою версією Node.js, npm lock-файлом і `npm ci`; однакові готові ресурси в PHP/cron і Nginx, без Node.js/npm/node_modules у runtime та без непогоджених CDN. Не будувати frontend на активному сервері. Перевіряти ліцензії, advisories та локальне постачання CSS/JS залежностей.
- Зберегти опублікований контент, існуючі component IDs/версії, редакційні права, ручний та AI-переклад, безпечні Text Formats, точність URL та незмінність UK-джерела. Нетекстові параметри, Media references та URL не перекладати. Перевірити frontend після перемикання теми, включно з новинами, меню, мовним перемикачем та звичайними сторінками.
- Ручне staging-приймання на одній синтетичній UK/EN Canvas-сторінці: Section/Container, Columns, Hero, Rich Text, Accordion. Для решти компонентів — інвентаризація, доступність у дозволеній бібліотеці та відсутність помилок реєстрації, без заяв про повну функціональну перевірку. Остаточні SEO/WCAG та дизайн залишаються наступним задачам. Production лише за окремим дозволом.

**Модуль `drupal/redirect`:** у рантаймі нового порталу **не активується** на обробку вхідних запитів, щоб уникнути перевірки таблиці `redirect` на кожному HTTP-запиті; може залишатися неактивним/вилученим до Фази 2 або окремого рішення.
**Тимчасові модулі (лише на етап міграції):** `migrate_drupal*`, `migrate_plus`, `migrate_tools`, `migrate_upgrade`.

### 3.3 Схеми взаємодії

**Компоненти та зовнішні інтеграції**

```
flowchart LR
  U["Браузер"] -->|"HTTPS"| T["Traefik v3, окрема нода"]
  subgraph NODE["Swarm node (>= 8GB RAM, 4 vCPU), мітка drupal=primary"]
    N["nginx"] -->|"FastCGI :9000"| P["php-fpm 8.5, Drupal Core 11.4"]
    P -->|"3306"| D[("MariaDB 11.4")]
    C["cron: drush core:cron"] -->|"3306"| D
  end
  T -->|"drupal-net"| N
  P -->|"OIDC, HTTPS (drupal_internal)"| E["Microsoft Entra ID (single-tenant)"]
  U -->|"302 з /doc/mid (no-store)"| O["OpenCloud PosixFS"]
  N -.->|"302 старі файли"| OLD["old.site.edu.ua, D7 read-only + 301 новин"]
  P -.->|"302 старі сторінки (404-fallback)"| OLD

```

**Критичний потік: обробка запиту та 404-fallback (без перевірки таблиці `redirect` на кожен запит)**

```
flowchart TD
  A["Вхідний запит"] --> SEC{"nginx: заборонений шлях?\n(.php, /vendor/, files/php, конфіги)"}
  SEC -->|"так"| E403["403 / 404\n(без fallback на D7)"]
  SEC -->|"ні"| B{"nginx: файл існує на диску?\n(incl. /robots.txt, /.well-known/, /core/assets/)"}
  B -->|"так"| S["Віддати статичний файл"]
  B -->|"ні, /sites/default/files поза styles, css, js"| L1["302 на old.site.edu.ua\n(без PHP)"]
  B -->|"ні, інший шлях або styles/css/js"| K{"Drupal: маршрут існує?\n(без запиту в таблицю redirect)"}
  K -->|"так"| OK["200 OK\n(або генерація styles/css/js)"]
  K -->|"ні, NotFoundHttpException (404)"| F{"LegacyFallbackSubscriber:\nнормалізований шлях у legacy_paths.php?"}
  F -->|"так"| L2["TrustedRedirectResponse 302 на old.site.edu.ua\nCache-Control: no-store, max-age=0\n(для мігрованих новин D7 віддає 301 на нову URL)"]
  F -->|"ні"| E404["Стандартна 404 Drupal\n(без звернень до D7)"]

```

## 4. Модель даних

### 4.1 Сутності

| Сутність | Ключові поля | Примітки | 
| ----- | ----- | ----- | 
| `node:news` | `nid`, `uuid`, `title`, `body` (`text_long` + безпечний Text Format), `field_news_image` (→ `media:image`), `field_news_files` (→ `media:document`, multi), `field_news_category` (→ `taxonomy_term`) `[ASSUMPTION]`, `uid`, `status`, `created`, `changed` | Нові `nid` та URL (Pathauto); `created`/`changed` і `status` із D7; `uid` — єдиний системний/редакційний автор; мова — `uk` | 
| `file_managed` | `fid`, `uri` (`public://...`), `filemime`, `filesize` | `uri` 1:1 зі шляхами D7 (без перейменувань) | 
| `media:image` | `mid`, `field_media_image` (→ `file`), `alt`/`title` | Бандл ядра | 
| `media:document` | `mid`, `field_media_document` (→ `file`) | Бандл ядра | 
| `media:cloud_document` | `mid`, `name`, `field_share_url` (Link, обов'язкове), `status` | `/doc/{mid}` — стабільний URL `[PRD §6.1]`; доступ контролюється через `status` + entity access | 
| Пасивний артефакт редиректів новин | `old_source` (`/node/{old_nid}`, старі аліаси, історичні 301-редиректи D7), `target_url` (`/news/YYYY-MM-DD/slug`), `status_code = 301` | Генерується під час ETL у `/srv/drupal/migration/reports/` (CSV/SQL/JSON); **не активується** в таблиці `redirect` нового порталу; застосовується для 301-редиректів на `old.site.edu.ua` і зберігається для можливої активації у Фазі 2 | 
| `users_field_data` / `authmap` | `uid`, `name`, `mail`; `authmap`: `uid`, `provider`, `authname` (= `sub`) | Постійне зв'язування за незмінним `sub` | 
| Індекс старих URL | `legacy_paths.php`: `['normalized/path' => true]` | У релізному образі; генерується скриптом із D7 (містить усі валідні адреси D7, зокрема старі URL новин для проходження через 302 → 301 на `old.site.edu.ua`); підвантажується ліниво лише на 404 (кешується в OPcache); запасний варіант — індексована таблиця БД | 
| `migrate_map_*`, `migrate_message_*` | Службові таблиці міграції | Зникають із видаленням `university_migrate` і `migrate_*` після cut-over | 
| `watchdog` (`dblog`) | Системні логи | `row_limit: 10000` (необмежене зберігання заборонено) | 

```
erDiagram
  NODE_NEWS }o--|| USERS : uid
  NODE_NEWS }o--o| MEDIA_IMAGE : field_news_image
  NODE_NEWS }o--o{ MEDIA_DOCUMENT : field_news_files
  NODE_NEWS }o--o| TAXONOMY_TERM : field_news_category
  MEDIA_IMAGE }o--|| FILE_MANAGED : file
  MEDIA_DOCUMENT }o--|| FILE_MANAGED : file
  USERS ||--o{ AUTHMAP : sub
  MEDIA_CLOUD_DOCUMENT {
    int mid
    string name
    string field_share_url
    bool status
  }
  LEGACY_NEWS_REDIRECT_ARTIFACT {
    string old_source
    string new_canonical_url
    int status_code
  }

```

### 4.2 Індекси, обмеження та зберігання

* **Унікальність:** `authmap (provider, authname)` і `path_alias` (шлях + мова) — штатні індекси ядра.

* **`cloud_document` та `field_share_url`:**

  * Обов'язкове поле, валідатор поля приймає лише `https://`, точний дозволений хост OpenCloud, стандартний порт (або явно дозволений порт) і коректний формат шляху (`/s/<token>` або дозволений префікс).

  * `DocRedirectController` повторно перевіряє: існування сутності, `$media->bundle() === 'cloud_document'`, статус публікації, штатний `$media->access('view')` і повну валідацію URL перед поверненням `TrustedRedirectResponse` (захист від IDOR та open redirect).

  * **Без кешування `/doc/{mid}`:** контролер завжди віддає `HTTP/1.1 302 Found` із `Cache-Control: no-store, max-age=0` та вимкненням Internal Page Cache (`page_cache_kill_switch`), що гарантує миттєву актуальність при зміні посилання або знятті документа з публікації.

* **Нормалізація шляху для 404-fallback:** із запитуваного шляху видаляються `query string` та кінцевий `/`, узгоджується регістр і URL-декодування за форматом генерації `legacy_paths.php`.

* **БД:** MariaDB 11.4 LTS, виключно InnoDB, `utf8mb4_unicode_ci`, `innodb_flush_log_at_trx_commit = 1`, `innodb_buffer_pool_size = 1.5G`, `innodb_log_file_size = 256M`, `max_connections = 100`, `innodb_lock_wait_timeout = 50`.

* **Файли:** bind mounts `/srv/drupal/data/{mariadb,public,private}`; `private/` лежить поза webroot; `migration/source` — read-only.

* **Кеш:** Drupal Cache API у MariaDB (Internal Page Cache, Dynamic Page Cache, Render Cache). Результат парсингу OpenCloud зберігається до наступного успішного ручного або планового оновлення; невдале оновлення не замінює попередній результат і повідомляє редактора про помилку.

## 5. API та контракти взаємодії

У MVP Drupal не надає власного API: JSON:API і REST **не вмикаються**. Контракти — це публічні маршрути та зовнішні інтеграції.

### 5.1 Маршрути

| Method | URI | Призначення / відповідь | 
| ----- | ----- | ----- | 
| GET | `/`, сторінки Canvas | Публічні сторінки, `200 OK` | 
| GET | `/news`, `/news/{YYYY-MM-DD}/{slug}` | Список і сторінка опублікованої новини; `200` / `404` | 
| GET | `/doc/{mid}` | Перевірка доступу (`cloud_document` + published + `view`) → `302` (`Cache-Control: no-store, max-age=0`) на `field_share_url`; `404`/`403` для неіснуючих, неопублікованих або іншого бандлу | 
| GET | `/sitemap.xml` | Багатомовна XML-карта сайту з `hreflang` | 
| GET | `/robots.txt` | Службовий файл порталу (явно дозволений у Nginx) | 
| GET | `/.well-known/*` | Службові файли підтвердження домену / інтеграцій (явно дозволені у Nginx) | 
| GET | OIDC-маршрути (старт входу та callback) | SSO; `/oidc/login/university_entra` і `/oidc/login-redirect` |
| GET/POST | `/user/login` | Локальний вхід лише для `uid=1`; решта — через SSO | 
| GET | `/healthz` | Nginx, `200 OK` без PHP, `text/plain` | 
| — | `/ping` (PHP-FPM, порт 9000) | Лише внутрішній healthcheck, через Nginx не публікується | 
| \* | `/admin/*` | Тільки за ролями Drupal | 

### 5.2 Зовнішні контракти

| Інтеграція | Контракт | 
| ----- | ----- | 
| **Microsoft Entra ID (OIDC)** | **Single-tenant** endpoint (`https://login.microsoftonline.com/<tenant-id>/v2.0`, не `/common`). Функціональний контракт перевіряється в PoC (Фаза 1, R2): Authorization Code Flow, `state`, `nonce`, валідація підпису/issuer/audience/tenant, PKCE S256 (якщо підтримується стабільним модулем із SA), JIT-провізіонінг за `sub`, `client_secret` із `/run/secrets/entra_client_secret`, аварійний локальний `uid=1`. Scopes: `openid profile email` (без `offline_access`). Token Configuration: **`Security groups`** (`groupMembershipClaims: "SecurityGroup"`). Клейм `groups` читається з **ID token (`user_data`)**, а не з `/userinfo` | 
| **OpenCloud** | Публічне посилання `https://<opencloud-host>/s/<token>`; Drupal зберігає лише URL. На порталі — CSP allowlist (`connect-src`, `frame-src`, `img-src`, `object-src`) для точного домену OpenCloud без wildcard; на OpenCloud — `Access-Control-Allow-Origin` і `frame-ancestors` лише для домену порталу `[PRD §6.2]`. Застереження: публічне посилання OpenCloud не захищає конфіденційні документи після поширення токена | 
| **Traefik → Nginx → PHP** | В обох середовищах Traefik маршрутизує за `Host` на порт 8080 Nginx через окрему ingress overlay; TLS завершується на Cloudflare. Nginx довіряє CIDR ingress і tunnel overlay, відновлює IP для логів і передає Drupal початкову адресу Traefik через FastCGI. `settings.php` довіряє тим самим CIDR для `X-Forwarded-For`, `X-Forwarded-Proto` і `X-Forwarded-Port`; CIDR визначаються з фактичних мереж кожного середовища при деплої. |
| **`old.site.edu.ua`** | Лише HTTP-методи `GET` і `HEAD`; маршрути логіну й адміністрування заблоковані; **заборонено ставити `Disallow: /` у `robots.txt`**; примусовий заголовок `X-Robots-Tag: noindex, follow`; налаштовані `301`-редиректи для мігрованих новин на нові канонічні URL `/news/YYYY-MM-DD/slug` на `site.edu.ua` `[PRD §7.3]` | 
| **Зовнішній бекап** | Зовнішні скрипти університету виконують pull `/srv/drupal/backups/borg/`; запису в стек не мають | 

### 5.3 Семантика редиректів та єдиний формат помилок

| Код | Де і коли застосовується | Кешування | 
| ----- | ----- | ----- | 
| `301` | На `old.site.edu.ua` — для мігрованих новин на нові канонічні URL `site.edu.ua` (на основі артефакту ETL). У рантаймі нового порталу таблиця `redirect` не активується | Постійне (на стороні `old.site.edu.ua`) | 
| `302` | На `site.edu.ua`: `/doc/{mid}` (на OpenCloud) та 404-fallback на `old.site.edu.ua` (сторінки через `LegacyFallbackSubscriber`, відсутні старі файли через Nginx) | Для `/doc/{mid}` та 404-fallback сторінок обов'язково `Cache-Control: no-store, max-age=0` + `page_cache_kill_switch` | 

* **HTML-маршрути:** стандартні сторінки Drupal `403`/`404`/`500` у темі порталу; на production `error_level = hide`, без стек-трейсів.

* **Службові ендпоінти** (`/doc/{mid}` при помилці, `/healthz`): HTTP-статус і `text/plain` без технічних деталей.

* **5xx / Maintenance:** під час деплою (крок 2) віддається `HTTP 503 Service Unavailable`; деталі помилок — лише в stdout-логах контейнерів і `dblog`.

## 6. Безпека та експлуатація

### 6.1 AuthN / AuthZ та базові практики

**Temporary staging exception:** With `DEPLOY_ENVIRONMENT=development` and `DRUPAL_STAGING_LOCAL_LOGIN=1`, standard Drupal password authentication is available to local accounts on the dedicated staging site. This includes all accounts with a usable local password. The default remains the uid-1-only policy. The exception is disabled during P4.1/P4.2 Entra checks and after P4.5, before the phase 4 Quality Gate; block test accounts and revoke their sessions at that gate. Production is not authorized to use this exception. The host environment mapping is `SERVER_ENV=dev` to `DEPLOY_ENVIRONMENT=development`, and `SERVER_ENV=production` to `DEPLOY_ENVIRONMENT=production`.

* **Автентифікація:** Single-tenant SSO через Microsoft Entra ID (контракт — §5.2), JIT-створення користувачів із прив'язкою за `sub` у `authmap`. Захист від email account takeover (не прив'язувати автоматично до локального `uid=1` чи існуючого непідтвердженого акаунта). `uid=1` — локальний пароль у менеджері паролів, відновлення через `drush uli`, поза SSO.

* **Реєстрація:** лише адміністративна (`admin_only`); самореєстрація вимкнена.

* **Авторизація:** RBAC Drupal. `administrator` ← група Entra (`SecurityGroup` з ID token, двостороння синхронізація: видача і відкликання); ролі `news_editor` (також виконує функції модератора) та `news_author` призначаються вручну. Редактор може видаляти будь-які новини; матриця прав — у `config/sync`, без прав `administer *` для редакторів. Перед видаленням раніше призначеної ролі `news_moderator` її користувачам потрібно призначити `news_editor`.

* **Сесії й cookies:** сесії в MariaDB, cookies `Secure`, `HttpOnly`, `SameSite=Lax`; обов'язково налаштовані `trusted_host_patterns` і `reverse_proxy_addresses` (CIDR ingress і tunnel overlay).

* **Мережа:** `mariadb` без опублікованих портів і поза `drupal-net`; `php` і `cron` не підключені до `drupal-net`; `drupal_internal` без `internal: true` (вихідний HTTPS для Entra ID та OpenCloud) `[PRD §2.5]`.

* **Nginx (збалансований deny-list на базі перевіреного шаблону Drupal):**

  * Явно **дозволити**: `location = /robots.txt`, `/.well-known/`, `/core/assets/`, `/core/misc/`, `/core/themes/`.

  * **Заборонити** виконання `.php` скрізь, крім `index.php` (**`update.php` на production закривається**, оскільки всі оновлення йдуть через `drush deploy`; виконання PHP у `/sites/default/files/` суворо заборонено).

  * **Заборонити** (`403`/`404`) доступ до `/sites/default/files/php/`, `/vendor/`, прихованих файлів (`/\.(?!well-known)`), `composer.json`, `composer.lock`, `web.config`, `*.yml`, `*.twig`, `*.md` та кореневих системних текстових файлів (`CHANGELOG.txt`, `INSTALL.txt`, `README.txt`, `COPYRIGHT.txt`) — **без** сліпого блокування всіх `*.txt` по всьому сайту.

  * Заборонені шляхи повертають `403`/`404` напряму в Nginx і **ніколи** не перенаправляються на `old.site.edu.ua`.

* **Заголовки:** CSP із явним allowlist OpenCloud (без `*`); `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `frame-ancestors 'self'`; HSTS — на Traefik `[ASSUMPTION]`.

* **Безпека контенту та SSRF:** безпечні Text Formats Drupal (без `Full HTML` для неперевірених ролей); для серверного парсингу OpenCloud — перевірка `https://` + точного хоста, таймаут 3–5 с, ліміт розміру відповіді, `Xss::filter()` / Twig auto-escaping `[PRD §6.2]`.

* **AI-переклад і URL:** глобальний Drupal AI `HostnameFilter` лишається активним; перекладні запити не отримують глобальний Full Trust. Для Basic HTML, Full HTML, news і Canvas rich text HTTP/HTTPS URL із джерела захищаються request-scoped tokens, після штатної фільтрації відновлюються точно в початковому порядку, а додані або перепідставлені AI URL відхиляються. Для Canvas Translate 1.0.0-beta1 патч `patches/drupal/canvas-translate-ai-link.patch` копіює без AI лише валідний HTTP(S) URI, що точно збігається зі збереженим джерелом реального `link` prop зі схемою `uri-reference` та відповідною версією компонента; Rich Text і довільний текст не обходять захист. Dockerfile перевіряє SHA-256 патча й застосовує його без fuzz; при оновленні залежності повторно перевірити сумісність і потребу в патчі. Link text може перекладатися; `href`, query parameters, fragments, encoding, Media UUID та небезпечні URL-схеми не обходять Drupal-фільтрацію. Окремий allowlist кожного зовнішнього домену не потрібен.

* **Залежності та образи:** `composer audit` і `Trivy` у CI; патч-оновлення ядра й contrib за Security Advisories — не рідше разу на місяць `[ASSUMPTION]`.

### 6.2 Керування конфігурацією та секретами

| Секрет | Призначення | Споживач | 
| ----- | ----- | ----- | 
| `drupal_db_password` | Пароль робочого користувача БД Drupal | `php`, `cron`, `mariadb` | 
| `mariadb_root_password` | Адміністратор MariaDB (ініціалізація та аварійне адміністрування) | `mariadb` | 
| `drupal_db_backup_password` | Пароль виділеного read-only користувача `backup` (`SELECT, LOCK TABLES, SHOW VIEW, TRIGGER`) | `mariadb` (викликається через `docker exec` скриптом бекапу) | 
| `drupal_hash_salt` | Сіль хешування Drupal | `php`, `cron` (`settings.php`) | 
| `entra_client_secret` | Клієнтський секрет Microsoft Entra ID | `php` (`settings.php`) | 
| `d7_source_db_password` | Доступ до тимчасової схеми `d7_source` | Лише на час міграції `[ASSUMPTION]` | 
| Borg passphrase | Шифрування репозиторію BorgBackup | Хост, поза стеком | 

* Секрети монтуються в `/run/secrets/<name>` (tmpfs, `0400`) `[PRD §2.4]`; `settings.php` зчитує їх із файлів і не містить значень у Git.

* Зашифровані env-файли зберігаються в Git через **SOPS + age** (ключ `age` у Git не потрапляє); під час деплою через `shared-ci-cd.yml` виконується розшифрування та авторотація версійних Swarm Secrets (`<secret_name>_vN`).

* Нечутливі параметри (домени, хост OpenCloud, Tenant ID, GUID адмін-групи, CIDR `drupal_internal`) — змінні середовища стеку.

* Секрети не експортуються в `config/sync`.

### 6.3 Деплой, інфраструктура та runtime-контракти

**Контракт параметрів runtime та ноди (`[PRD §1.1, §1.2, §3.1–3.3]`)**

**P3.1 indexing decision (owner approved):** Drupal SEO configuration is shared between environments. Staging responses carry `X-Robots-Tag: noindex, nofollow`; only the exact `DEPLOY_ENVIRONMENT=production` removes this infrastructure-wide restriction. Missing, unknown, or incorrectly cased values remain restricted. This header does not replace access control. The sitemap and public metadata remain available on staging; Search Console is deferred until production launch. The university's localized names are `Львівський державний університет безпеки життєдіяльності` and `Lviv State University of Life Safety`; approved alternate names are `ЛДУБЖД` and `LDUBGD`. News publication and modification dates must be omitted when their actual published-version provenance cannot be established. Implementation and runtime verification remain pending P3.1 acceptance.

| Компонент | Параметри контракту | 
| ----- | ----- | 
| **Нода (мінімум)** | ≥ 8 ГБ RAM, ≥ 4 vCPU, SSD/NVMe-сховище | 
| **PHP-FPM 8.5** | `pm = dynamic`; `pm.max_children = 12` (стартово 10–12, тюнінг за AC-13); `pm.start_servers = 3`; `pm.min_spare_servers = 2`; `pm.max_spare_servers = 6`; `pm.max_requests = 1000`. Ліміти: `memory_limit = 384M` (`-1` для CLI/Drush); `max_execution_time = 60` (без ліміту для CLI); `upload_max_filesize = 25M`; `post_max_size = 32M`. OPcache: `enable = 1`, `memory_consumption = 256`, `interned_strings_buffer = 32`, `max_accelerated_files = 30000`, `validate_timestamps = 0`, `jit = disable`, `jit_buffer_size = 0`. Обов'язкові розширення: `pdo_mysql`, `gd`, `apcu`, `intl`, `mbstring`, `zip`, `xml` |
| **Nginx `stable-alpine`** | `client_max_body_size 32m` (узгоджено з PHP `post_max_size = 32M`); `fastcgi_pass php:9000`; `fastcgi_buffers 16 16k`; `fastcgi_buffer_size 32k`; FastCGI microcache вимкнено; статика (`expires max`, `Cache-Control "public, no-transform"`, `sendfile on`, `tcp_nopush on`, `tcp_nodelay on`); `try_files $uri @rewrite;` для `/sites/default/files/{styles,css,js}/` | 
| **MariaDB 11.4 LTS** | У Swarm обов'язковий `MARIADB_IMAGE` за погодженим digest; звичайний Drupal deploy зберігає поточний образ БД, оновлення БД — окрема погоджена операція. Рушій InnoDB; `character-set-server = utf8mb4`; `collation-server = utf8mb4_unicode_ci`; `innodb_flush_log_at_trx_commit = 1` (ACID); `innodb_buffer_pool_size = 1.5G` (50–60% ліміту контейнера); `innodb_log_file_size = 256M`; `max_connections = 100`; `innodb_lock_wait_timeout = 50` | 

**Параметри стек-файлу Docker Swarm (`[PRD §2.2–2.5]`)**

| Параметр | Значення | 
| ----- | ----- | 
| Репліки | По 1 для `nginx`, `php`, `mariadb`, `cron` | 
| Розміщення | `node.labels.drupal == primary` | 
| Ліміти пам'яті (`deploy.resources.limits`) | Базовий профіль (R4): `mariadb` 2,5G, `php` 2,5G, `cron` 512M, `nginx` 256M (разом ≈ 5,75 ГБ, буфер ОС ≥ 2 ГБ) | 
| Логи | `driver: json-file`, `max-size: "10m"`, `max-file: "5"` для всіх сервісів | 
| Перезапуск | `condition: any`, `delay: 5s` (без `max_attempts`) | 
| Оновлення | `parallelism: 1`, `order: stop-first`, `failure_action: rollback`, `delay: 10s` | 
| Healthchecks | `mariadb`: `healthcheck.sh --connect --innodb_initialized`; `php`: FastCGI `/ping` на порту 9000; `nginx`: `GET /healthz` (`200 OK` без PHP); `cron`: перевірка, що `/tmp/cron_ok` оновлено не пізніше 40 хв тому | 
| Мережі | В обох середовищах однакові назви: зовнішня `drupal-net` для Nginx і Traefik, внутрішня мережа стеку `drupal_internal` без `internal: true`, `tunnel-net` між cloudflared і Traefik; кластери та значення CIDR окремі. Staging використовує `drupal-net`. |
| Томи (bind mounts) | `/srv/drupal/data/{mariadb,public,private}`, `/srv/drupal/migration/{source,reports}`, `/srv/drupal/backups/{db,borg}`; `php` і `cron` працюють під одним непривілейованим UID/GID (`www-data`) | 

**Пайплайн CI/CD (`shared-ci-cd.yml`) та послідовна 10-крокова процедура деплою (R3)**

1. **Етап CI (перевірка та збірка):**

   * Статичні перевірки та тести: `composer validate/audit`, `PHPCS`, `PHPStan`, `PHPUnit` (Kernel-тести), `Hadolint`, `Yamllint`, `ShellCheck`, `Gitleaks`.

   * Збірка узгодженої пари образів `drupal-php:<release>` і `drupal-nginx:<release>` з одного Git-коміту через multi-stage `Dockerfile`, перевірка `nginx -t`, сканування `Trivy`, push у реєстр.

   * Розшифрування env через `SOPS + age` та підготовка версійних Swarm Secrets.

2. **Етап Deploy (один послідовний скрипт із `flock` / CI concurrency для захисту від паралельних деплоїв):**

    1. Перевірка готовності нового релізу (наявність узгоджених тегів `drupal-php:<release>` і `drupal-nginx:<release>`, вільне місце на диску, відсутність іншого активного деплою).

    2. Блокування публічного трафіку: переведення порталу в maintenance mode (`HTTP 503`) через `drush state:set system.maintenance_mode 1` на поточному контейнері `php`.

    3. Зупинка `cron` (`docker service scale <stack>_cron=0`) та очікування завершення активних процесів запису.

    4. Створення передрелізної резервної копії БД (`mariadb-dump --single-transaction --quick` від користувача `backup` через `docker exec` у `/srv/drupal/backups/db/pre_release_<ts>.sql.gz`).

    5. Деплой узгодженої пари образів `nginx` + `php` (`docker stack deploy`).

    6. Очікування переходу контейнерів `nginx` та `php` у стан `healthy`.

    7. Виконання `drush deploy` (`updatedb`, `config:import`, `cache:rebuild`, `deploy:hook`) у новому контейнері `php`.

    8. Smoke-тести через контрольований доступ (`/healthz`, `drush status`, `drush config:status`, перевірка 503 для анонімів).

    9. Відновлення `cron` (`docker service scale <stack>_cron=1`).

   10. Відкриття публічного трафіку (`drush state:set system.maintenance_mode 0`) і фінальний публічний smoke-тест (AC-02, AC-06, AC-07, AC-08, AC-11).

3. **Узгоджений відкат (Rollback):** при збої на кроках 5–8 скрипт (або оператор за `RUNBOOK.md`) повертає попередню пару образів `nginx` + `php`, відновлює передрелізний дамп БД (якщо встигли запуститися міграції схеми `updatedb`) і постійні файли (якщо реліз їх модифікував), після чого відновлює `cron` і знімає `503`.

**Середовища:** dev/stage (`development`) → production: спільний маніфест і назва стеку `drupal` у різних Swarm-кластерах, з різними значеннями змінних, секретів і даними. Staging використовує стек `drupal`. Локальний `docker compose` — інструмент розробки. Конфігурація рухається через `drush config:export → Git → production`.

### 6.4 Надійність

* **Логування:** stdout/stderr контейнерів із ротацією `10m × 5`; `dblog` із `row_limit: 10000`; на production стек-трейси приховані (`error_level = hide`).

* **Моніторинг:** Swarm healthchecks (включно з `cron` через `/tmp/cron_ok`); зовнішня перевірка `/healthz` і `/`, алерти на заповнення диска (≥ 80%), повторні перезапуски контейнерів і застарілий час виконання `cron` — засобами моніторингу університету `[ASSUMPTION]`.

* **Cron:** окремий контейнер, цикл `sh -c "while true; do drush core:cron && touch /tmp/cron_ok; sleep 900; done"`; вебовий cron вимкнено.

* **Бекапи (`[PRD §3.5]`):**

  * Щоденний консистентний дамп (`mariadb-dump --single-transaction --quick <drupal_db_name>`) виконується через `docker exec` у контейнері `mariadb` від виділеного read-only користувача `backup` (явно вказується лише БД Drupal, щоб виключити тимчасову `d7_source`).

  * Локальний **BorgBackup** архівує дамп БД, `/srv/drupal/data/public/` та `/srv/drupal/data/private/` у `/srv/drupal/backups/borg/` із політикою `borg prune` (7 щоденних / 4 щотижневі / 6 щомісячних точок).

  * Зовнішні скрипти університету виконують pull Borg-репозиторію на віддалені сховища.

  * **Обов'язкове повне відновлення на чистій ноді** з віддаленого бекапу виконується **до запуску в production** (AC-10), надалі — щокварталу.

* **Відомі обмеження:** диск ноди — єдине сховище до моменту pull; відновлення після повної втрати ноди — вручну за `RUNBOOK.md` (RTO ≤ 4 год).

## 7. План подальшої документації та старт

### 7.1 Артефакти для переходу до коду

| Артефакт | Зміст | 
| ----- | ----- | 
| `README.md` | Мета, структура репозиторію, швидкий старт dev/staging | 
| `AGENTS.md`  | Правила й заборони для ШІ-агента, затверджений тулчейн (§0.3) | 
| `.env.example` | Імена змінних і секретів без значень | 
| `ROADMAP.md` | Покрокова імплементація за фазами нижче, зі статусами | 
| `RUNBOOK.md` | 10-кроковий деплой, узгоджений відкат, restore на чистій ноді, ротація секретів SOPS/Swarm, cut-over, break-glass `drush uli` | 
| `MIGRATION.md` | Джерела D7 (`d7_source` + `rsync`), порядок міграцій, пасивний артефакт редиректів, метрики AC-04/05, звіти | 
| `docker/` + стек-файл | Multi-stage `Dockerfile` (2 образи), конфіги Nginx (збалансований deny-list) і PHP-FPM 8.5, `docker-stack.yml` |
| `scripts/` | 10-кроковий deploy-скрипт із `flock`, backup-скрипт (`docker exec` + Borg), smoke-тести на `curl` | 

### 7.2 Дорожня карта (Walking Skeleton першим)

| Фаза | Результат | Критерій завершення | 
| ----- | ----- | ----- | 
| 0\. Walking Skeleton | Drupal Core 11.4 зі стандартним профілем і вибірковими компонентами CMS 2.2 за Traefik на staging; 2 образи; `reverse_proxy_addresses` (CIDR); healthchecks (`mariadb`, `php`, `nginx`, `cron`); SOPS + версійні секрети; 10-кроковий deploy-скрипт | AC-01, AC-02, базовий AC-09 |
| 1\. SSO (PoC → Імплементація) | PoC порівняння `openid_connect 1.7` vs `oidc 2.3.3` (PKCE S256, single-tenant, SA); налаштування Entra ID `SecurityGroup` (читання `groups` з ID token); JIT і відкликання адмін-ролі | AC-03 + звіт PoC |
| 2\. Контент, SEO та доступність | Тип `news`, ролі, Pathauto, Metatag (`DC.*`), Schema Metatag (`CollegeOrUniversity`, `NewsArticle`), `simple_sitemap` (`hreflang`); PoC Canvas + багатомовність (R6) | AC-14 (частина SEO), AC-15, звіт PoC | 
| 3\. Міграція | Джерело D7 (`d7_source` + `rsync`), PoC на 100 новинах, `MediaTokenReplace`, збереження `public://` 1:1, аудит IMCE, повна міграція, генерація пасивного артефакту 301-редиректів новин (без активації таблиці `redirect` у D11) | AC-04, AC-05 | 
| 4\. OpenCloud | `cloud_document`, `DocRedirectController` (перевірка доступу + bundle + URL + `no-store, max-age=0`), CSP/CORS allowlist + серверний парсер структурованих списків за Q6 | AC-08 |
| 5\. Fallback і консервація | `LegacyFallbackSubscriber` (Kernel-тести пріоритету й `max-age=0`), `legacy_paths.php`, правила Nginx, підготовка `old.site.edu.ua` у read-only із 301-редиректами мігрованих новин | AC-06, AC-07, AC-14 (консервація) | 
| 6\. Експлуатація та приймання | Бекапи (read-only `backup` DB user + Borg + pull), повний restore на чистій ноді, навантажувальний тест (R4), security hardening та перевірка `Trivy`/Nginx/XSS | AC-10, AC-11, AC-12, AC-13 | 
| 7\. Cut-over | Дельта-міграція, перемикання трафіку, видалення `university_migrate`, `migrate_*` і `d7_source`, фінальна активація `shared-ci-cd.yml` | AC-09, запуск у production | 

### 7.3 Рекомендований перший крок

Створити репозиторій зі структурою з PRD §2.1, додати `AGENTS.md` (із затвердженим тулчейном §0.3), multi-stage `Dockerfile` на два образи та базовий 10-кроковий deploy-скрипт; підняти на staging Drupal Core зі стандартним профілем і вибірковими компонентами CMS за Traefik із `reverse_proxy_addresses` і healthchecks та пройти AC-01 і AC-02. Паралельно провести PoC OIDC-модуля (`openid_connect 1.7` vs `oidc 2.3.3`) із Entra ID `SecurityGroup` (R1, R2), використовуючи підтверджені відповіді Q1–Q6.
