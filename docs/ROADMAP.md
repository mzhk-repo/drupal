# ROADMAP: впровадження вебпорталу університету на Drupal 11

*Версія 1.1 · 30.11.2026 · Джерело: `system_specification_drupal_11_v1_1.md` (v1.1) · Місце в репозиторії: `docs/ROADMAP.md`*

**Як користуватися.** Документ — єдине джерело істини для порядку робіт. Кожна фаза має скоуп, архітектурні рішення та edge cases (вхід для `/grill-with-docs` і `/to-spec`); кожна задача — атомарний тікет із залежностями та перевірюваними критеріями (вхід для `/to-tickets` і `/implement` по TDD). Статус задачі — чекбокс у заголовку (`[ ]` → `[x]`), оновлюється в тому ж коміті, що закриває задачу. Ідентифікатор тікета: `P<фаза>.<номер>` (наприклад, `P3.4`), так само називаються коміти й GitHub Issues. Код імплементації тут не наводиться; команди перевірки — це контракт, а не реалізація.

## 0. Рішення плану щодо розбіжностей

Під час декомпозиції виявлено місця, де специфікація, інфраструктурний стандарт і формат плану розходяться. Нижче — прийняті рішення; усе позначене `[ASSUMPTION]` варто підтвердити на першому `/grill-with-docs`.

| # | Розбіжність | Рішення плану |
| ----- | ----- | ----- |
| D1 | Специфікація має 8 фаз (0–7), стандарт плану — 6 | Фази специфікації розкладено так: spec-0 → P1 (локально + ручний staging P1.7) + P5 (автоматизація); spec-1 → P1.8 (PoC) + P4; spec-2 → P2 + P3.1; spec-3 → P3; spec-4 → P3.2 + P4.5; spec-5 → P3.3–3.4 + P6.7; spec-6 → P6; spec-7 → P6.10–6.11. Таблиця AC → задача — у додатку A |
| D2 | Специфікація згадує `shared-ci-cd.yml`, стандарт — `shared-ci-cd-swarm.yml@main` | Використовується `mzhk-repo/shared-workflows/.github/workflows/shared-ci-cd-swarm.yml@main` |
| D3 | Специфікація: Swarm Secrets `<name>_vN`; стандарт: `<project>_<logical_name>_v<hash16>` | Діє стандарт (SHA-256, 16 символів) — ротація атомарна й ідемпотентна |
| D4 | 10-кроковий деплой (spec §6.3) не збігається з порядком `deploy_swarm` оркестратора | Оркестратор зберігає суворий порядок стандарту; його крок 5 (`docker stack deploy`) виконує `scripts/release-drupal.sh`, який реалізує кроки 1–10 зі специфікації (maintenance → зупинка cron → дамп БД → деплой пари образів → `drush deploy` → smoke → cron → відкриття трафіку) |
| D5 | Staging зі специфікації vs середовища `development`/`production` shared workflow | Обидва середовища використовують однакові назви стеку `drupal`, мереж, змінних і секретів та однакові маніфести; різняться значення і дані. Потрібні окремі Swarm-кластери. Staging мігровано на `drupal` 04.12.2026. З P2.6 всі наступні задачі — Swarm-only; Compose лишається необов'язковим інструментом локальної розробки, не передумовою приймання. |
| D6 | Тулчейн §0.3 — закритий перелік, але AC-13 (навантаження) і AC-15 (Lighthouse/axe) потребують інструментів поза ним | Дозволяються лише як тестові інструменти поза збіркою образів: `k6`, `lighthouse` і `axe-core` (через `npx`, без Lighthouse CI) `[ASSUMPTION — потрібне затвердження]` |
| D7 | CI/CD — «остання фаза», але специфікація активує його на cut-over | Workflow створюється в кінці P5 (задача P5.10) і деплоїть `development`; прод-деплой вмикається наповненням секретів GitHub Environment `production` у P6.10 |
| D8 | `Borg passphrase` — «хост, поза стеком» | Зберігається в `env.<env>.enc`, але **не** є Docker Secret (виключений із каталогу reconcile); читається лише скриптами Категорії 2 через `/dev/shm` `[ASSUMPTION]` |
| D9 | Набір документів | Мінімум: `AGENTS.md` (правила), `docs/AI_CONTEXT.md` (стабільний контекст), `docs/AI_STATE.md` (поточний checkpoint), `docs/ROADMAP.md`, `docs/RUNBOOK.md`, `docs/MIGRATION.md`, `docs/scripts_runbook.md`, звіти PoC в `docs/poc/`. Локальний runtime snapshot `.local/ai-runtime-staging.json` генерується скриптом `scripts/ai-runtime-snapshot.sh` (категорія 1a), не комітиться і не замінює стан релізу D11. Інші документи не створюються без погодження. `docs/scripts_runbook.md` лишається окремим файлом (вимога стандарту) |
| D10 | Трафік іде через Cloudflare Tunnel → Traefik, а не напряму | TLS завершується на Cloudflare; на Traefik немає `tls`/`certresolver`/Let's Encrypt. Центральний Traefik має мати `forwardedHeaders.trustedIPs` для мережі `cloudflared` (вимога до його власника, перевіряється в 1.7/5.9; інакше `X-Forwarded-Proto: https` скидається і ламає Entra-колбек). `503` і smoke ходять напряму на Nginx/Traefik, не через домен Cloudflare. Налаштування Cloudflare (без Cache Everything, Rocket Loader і Always Online вимкнені, Bypass Cache для `SESS*`/`SSESS*`) — у 1.7, 5.9, 6.8 |
| D11 | Єдиний власник блокування і стану релізу | `flock` бере лише оркестратор (на весь прогін, включно з reconcile і rollback). Стан релізу — каталог `/srv/drupal/releases/<stack>/`: `<release>.stack.yml` (відрендерений стек, образи за digest, імена версійованих секретів, без значень) + `<release>.state` (шлях до передрелізного дампу, статус, хеш стеку). Один механізм відкату — скриптовий (`failure_action: pause`) |
| D12 | Тестування | PHPUnit `unit` / `kernel` / `functional` без Selenium/Cypress/Playwright. TDD — для кастомної бізнес-логіки; конфігурація, інфраструктура й інтеграції — acceptance-перевірки, drills і ручні сценарії (OIDC, Canvas, CKEditor) |
| D13 | Скрипти: 21 → 12 | Один `scripts/smoke.sh` з режимами; одноразові дії міграції — задокументовані команди в `docs/MIGRATION.md`; `render-configs.sh` замінено шаблонами nginx-образу (`/etc/nginx/templates`); `scripts/lib/common.sh` не створюється (стандарт вимагає самодостатніх скриптів), ідентичність блоку `env-contract` у `backup.sh`/`restore.sh` контролює pre-commit. Окремий build-only helper `build-images.sh` дозволено поза переліком 12 операційних скриптів. Перелік: `dev-init`, `smoke`, `verify-env`, `reconcile-sops-secrets`, `preflight-checks`, `verify-policies`, `init-volumes`, `rollback-drupal`, `release-drupal`, `deploy-orchestrator-swarm`, `backup`, `restore` |
| D14 | `legacy_paths.php` | Лежить у `/srv/drupal/data/private/legacy_paths.php` (поза образом); після генерації — `docker kill -s USR2` для `php` (OPcache з `validate_timestamps=0`); відсутній файл = порожній список. Потрапляє в Borg разом із `private/` |
| D15 | Відступи від spec v1.1 | Зібрані в Додатку C («Spec delta») |

## 1. Стратегія імплементації та Definition of Done (DoD)

**Контракт середовища:** значенню хоста `SERVER_ENV=dev` відповідає `DEPLOY_ENVIRONMENT=development`; `SERVER_ENV=production` відповідає `DEPLOY_ENVIRONMENT=production`. Майбутні перевірки рівності нижче мають порівнювати нормалізовані значення. Тимчасовий локальний парольний вхід дозволений лише на staging до завершення P4.5; перед Quality Gate фази 4 його необхідно вимкнути, заблокувати тестові акаунти та відкликати їхні сесії.

### 1.1 Стратегія

Спершу піднімається Drupal Core 11.4 через профіль `standard` із вибірковими компонентами Drupal CMS 2.2 та Canvas локально на двох образах (`drupal-php`, `drupal-nginx`) із healthchecks; далі — ручний bring-up `drupal` за Cloudflare Tunnel → Traefik і PoC OIDC та Canvas із багатомовністю. Starter, Blank і повний набір CMS recipes не встановлюються. Після цього додаються модель даних і функціонал MVP, SSO, hardening, секрети, автоматизація, бекапи та приймання.

**Політика staging-first (рішення власника 10.12.2026).** Наявний staging `drupal` — ефемерне середовище, призначене для тестування. Усі зміни за замовчуванням тестуються безпосередньо на staging; додатковий ізольований стек, копію сайту або окреме Compose-середовище для тестів розгортати лише за прямою вказівкою власника. Звичайний тестовий деплой у межах погодженої задачі не потребує окремого погодження вибору середовища. Автоматичні перевірки, службові тестові БД PHPUnit, синтетичні фікстури, перевірки деплою та rollback залишаються обов'язковими за відповідними критеріями. Не спрямовувати руйнівні тести на активну БД сайту й не видаляти наявні дані або секрети без явного дозволу. Production — лише за окремим дозволом. Якщо тест неможливо безпечно виконати на staging, повідомити блокер і отримати пряму вказівку замість самостійного розгортання іншого стеку.

**Уточнення політики тестування (рішення власника 18.12.2026).** Для TDD, Unit/Kernel/Functional і статичних перевірок за замовчуванням використовувати багаторазовий Test Harness на тому самому staging Swarm, без повторних збірок/деплоїв при змінах, доступних через цільові mounts. Staging залишається для інтеграційного приймання, smoke, UI/E2E та перевірки фінальних runtime-образів. Дозволений окремий службовий тестовий Swarm-сервіс, не копія staging stack; не змінювати staging runtime, мережу чи активну БД. Kernel/Functional дозволені лише після доказової ізоляції тестової БД, credentials, filesystem та внутрішнього HTTP endpoint. Повторно використовувати перевірений `test_php`; до його валідації повідомляти блокер. Не послаблювати AC/DoD або production approval.

**Swarm-only з P2.6 (рішення власника 16.12.2026).** Усі наступні задачі реалізуються й приймаються на наявному staging Swarm `drupal`; production — окремий кластер і окремий дозвіл. Compose, локальний Drupal та додаткові стеки не є передумовами. Збірка образів, статичні перевірки, одноразові image-only probes та PHPUnit у службовому тестовому контейнері/CI залишаються дозволеними без розгортання іншого сайту. Зберігати імутабельність runtime, наявні дані, Canvas-драфти та прийняті обмеження P2.5.3/P2.5.4.

**Контракт Validation P3–P6.** Перед кожним блоком перевірити Docker context, цільовий кластер, реліз і стан сервісів (`docker stack services drupal`, `docker stack ps drupal` на manager). Виконувати `docker exec` на ноді відповідної репліки. Визначити в Bash-сесії документаційні скорочення (не спільна бібліотека скриптів):

```bash
swarm_id() {
    local ids
    ids=$(docker ps --filter "label=com.docker.swarm.service.name=drupal_$1" --format '{{.ID}}') || return 1
    [[ "$ids" =~ ^[[:xdigit:]]+$ ]] || { echo "Expected one local drupal_$1 container" >&2; return 1; }
    printf '%s\n' "$ids"
}
swarm_exec() {
    local service=$1 id
    shift
    id=$(swarm_id "$service") || return 1
    docker exec "$id" "$@"
}
D() { swarm_exec php vendor/bin/drush "$@"; }
M() { swarm_exec mariadb sh -c "$@"; }
```

- `SWARM_BASE_URL` — погоджена пряма адреса ingress цільового Swarm, без Cloudflare, з коректним Host і схемою; не припускати опублікований localhost-порт і не відкривати нових портів. `STAGING_URL` — фактичний зовнішній HTTPS-домен staging; `NEWS_URL` і `CANVAS_URL` — погоджені опубліковані тестові URL на цьому домені. Для maintenance використовувати не-loopback ingress, щоб не потрапити під виняток прапорця; перевірку чужого Host виконувати напряму на Nginx, минаючи маршрутизацію Traefik.
- `test_php` — позначення погодженого запуску команди в `php-dev` з того самого коміту; точну команду запуску, image ID/digest, синтетичні налаштування, окрему службову БД PHPUnit та тестовий HTTP endpoint для Functional визначити й задокументувати перед тестом. Не запускати PHPUnit на активній БД, не підміняти runtime-сервіс `drupal_php` dev-образом. За відсутності безпечного способу — повідомити блокер.
- Мутації, міграції, drills та відновлення — лише в погодженому порядку, із захистом даних і rollback. Помилки Docker/Drush не є успішним негативним тестом. Збірка й CI не потребують Compose.

### 1.2 Глобальний Definition of Done

Задача вважається виконаною, лише коли виконано **всі** пункти, що її стосуються:

- Код типізований (`declare(strict_types=1)`, типи параметрів і повернення), проходить `phpcs` (`Drupal`, `DrupalPractice`), `phpstan` (рівень ≥ 6) і `phpunit`. TDD обов'язковий для кастомної бізнес-логіки; для конфігурації, інфраструктури та інтеграцій застосовуються відповідні автоматизовані або ручні acceptance-тести.
- Автоматичний Validation завершується ненульовим кодом при невиконанні критерію; перевірки, що лише виводять інформацію для людини, явно позначені як ручні. Скрізь, де у Validation стоїть `drush config:status`, мається на увазі `scripts/smoke.sh config` (після 2.6) або `test -z "$(drush config:status --format=list)"`.
- Усі bash-скрипти: `set -euo pipefail`, `shellcheck` без попереджень, ідемпотентність (2-й запуск поспіль → `exit 0`), негативні сценарії завершуються ненульовим кодом і зрозумілим повідомленням; для кожного скрипта оновлено `docs/scripts_runbook.md`.
- `hadolint`, `yamllint`, `gitleaks` — чисто; жодних захардкоджених секретів, паролів, токенів, tenant ID у Git поза SOPS-файлами.
- Конфігурація Drupal змінюється лише через `drush config:export` (не вручну в `config/sync`); `drush config:status` — чистий.
- Оновлено `.env.example` (лише імена змінних) при додаванні/зміні змінної; оновлено `docs/AI_CONTEXT.md`, якщо змінилась архітектура чи конвенція.
- Задача має відповідні AC з таблиці додатка A; чекбокс у `docs/ROADMAP.md` оновлено в тому ж коміті.
- Не додано модулів/пакетів поза переліком spec §3.2 і §0.3.

### Build and security validation profiles

- **DEV:** targeted lint/tests; no image build for documentation-only work; build only needed targets with BuildKit cache, without `--pull` or `--no-cache`. No routine push or Trivy.
- **ACCEPTANCE:** cached matching PHP/cron and Nginx images from one clean Git commit when deployment is required; applicable AC/DoD, regression and staging smoke. Scan both images if dependency manifests/locks, patches, base images, Dockerfile, package installation, build inputs affecting dependency inventory, or runtime contents affecting vulnerability inventory changed, or if prior evidence is missing/stale (over 7 days). If uncertain, scan. Record skipped checks and rationale; never claim PASS for a skip.
- **SECURITY:** at least weekly, at phase Quality Gates, on security advisories or the above triggers. Scan the latest accepted immutable image pair against a fresh Trivy DB even without a rebuild. For refreshed builds use `--pull` and invalidate package-install/upgrade stages (PHP build/base, Composer tool and Nginx); retain unaffected cache where possible. Run composer audit and npm audit when applicable. Block new HIGH/CRITICAL findings pending remediation or explicit, finding-specific owner decision; existing fixture deferrals remain limited to their approved CVE/path. Never suppress scanner output.
- **RELEASE:** clean `--pull --no-cache` build of both runtime images, fresh DB, full blocking Trivy and applicable AC/DoD; publish and deploy the exact verified registry digests, never rebuild after acceptance. Production remains separately authorized.
- Security checks required by an individual task or CI remain mandatory. Gitleaks and applicable source checks remain in force. Record Git SHA, image IDs/digests, profile, DB freshness, scan results and skip reasons. Do not repeat push/pull merely to obtain digests; verify remote manifests and retain rollback references. No staging mutation or production authorization is implied by a build profile.

### 1.3 Структура репозиторію (ціль)

```
AGENTS.md  README.md  composer.json  .env.example  .sops.yaml  env.dev.enc  env.prod.enc
docker-compose.yml (dev)   docker-stack.yml   docker/{php,nginx,mariadb}/
config/sync/   web/modules/custom/{university_site,university_migrate}/
scripts/       docs/{AI_CONTEXT,ROADMAP,RUNBOOK,MIGRATION,scripts_runbook}.md   docs/poc/
.claude/skills/{drupal-config-management,drupal-migrate,swarm-ops,security-baseline}/SKILL.md
.github/workflows/main.yml
```

Скрипти лежать плоским списком у `scripts/`; категорія (1а / 1б / 2) вказана в шапці кожного скрипта й у `docs/scripts_runbook.md`. Кожен скрипт самодостатній (без спільної бібліотеки) — KISS і простіший `shellcheck`; усього 12 скриптів (див. D13). Конфіг Nginx — шаблон `docker/nginx/templates/default.conf.template`, що рендериться штатним механізмом образу.

---

## 2. Покрокові фази розробки

## Фаза 1: Ініціалізація та локальне середовище (Walking Skeleton)

**Скоуп.** Drupal Core 11.4 зі стандартним профілем і вибірковими компонентами CMS 2.2 локально на двох образах, сервіси з healthchecks, лінтери, правила для агента, **ручний staging `drupal` за Cloudflare Tunnel → Traefik**, PoC вибору OIDC-модуля на реальному HTTPS-домені. *Поза скоупом:* SOPS, оркестратор, CI/CD, будь-яка кастомна логіка.

**Архітектурні рішення.**
- Версії (CMS 2.2 ↔ core 11.4 ↔ PHP 8.5 ↔ OIDC-модуль) фіксуються в `composer.lock` і записуються в `docs/AI_CONTEXT.md` до будь-якої подальшої роботи (spec §3.1).
- Dev використовує ті самі Dockerfile-таргети, що й production; відмінності — лише через override в `docker-compose.yml` (`validate_timestamps=1`, bind mount коду).
- Локальні «секрети» — файли в `.secrets/` (gitignored), змонтовані в `/run/secrets/*`, щоб `settings.php` з першого дня читав секрети з файлів.
- Конфіг Nginx — шаблон `/etc/nginx/templates/*.template` офіційного образу (`envsubst` при старті, значення з `environment:`, фільтр `NGINX_ENVSUBST_FILTER=^NGX_`): образ лишається імутабельним, окремих рендер-скриптів немає. Базовий образ — `nginxinc/nginx-unprivileged:stable-alpine` (порт 8080).
- Dev-залежності Composer (PHPUnit, PHPStan, PHPCS) ставляться лише в таргеті `php-dev`; production-таргети — `--no-dev`.
- Перший `docker-stack.yml` з'являється вже в 1.7 як чернетка контракту spec §6.3 і уточнюється в 5.2.

**Edge cases.** Несумісність версій CMS/core/PHP → зупинити фазу й повернутись до spec §3.1; `mariadb` довго ініціалізується на першому старті → healthcheck зі `start_period`; права на bind mounts для UID `www-data`; `cron` не може стартувати здоровим до інсталяції Drupal (старт `cron` відкладається — профіль у compose, `replicas: 0` у стеку); на staging має вистачити диска під повний дамп D7 (Q2).

### [x] Задача 1.1: Скелет репозиторію, AGENTS.md, AI_CONTEXT.md, скіли

- **Ціль:** Репозиторій має узгоджену структуру, правила для ШІ-агента та початковий контекст проєкту.
- **Залежності:** Немає
- **Кроки реалізації:**
    1. Створити дерево директорій з §1.3 (порожні каталоги з `.gitkeep`), `.gitignore` (`.secrets/`, `vendor/`, `web/sites/default/files/`, `*.sql`, `*.sql.gz`, plaintext env-файли, `*.tmp`).
    2. Написати `AGENTS.md`: структура репозиторію, команди lint/test/build, заборони зі spec §0.3 (не редагувати `config/sync` вручну, не чіпати `vendor/`, не комітити секрети, не додавати модулі поза §3.2, production-код імутабельний), короткий опис 3 категорій скриптів.
    3. Створити `docs/AI_CONTEXT.md`: стек і версії (заповнюється в 1.2), конвенції коду, мережі й томи, таблиця Q1–Q6 зі статусом `[ASSUMPTION]`/`підтверджено`, посилання на specification і ROADMAP.
    4. Створити 4 скіли (`drupal-config-management`, `drupal-migrate`, `swarm-ops`, `security-baseline`), по ≤ 40 рядків, із посиланнями на розділи spec.
    5. Створити `README.md` (мета, структура, заглушка «швидкий старт») і `.env.example` лише з іменами змінних, що вже відомі зі spec (`SITE_DOMAIN`, `OLD_SITE_DOMAIN`, `OPENCLOUD_HOST`, `ENTRA_TENANT_ID`, `ENTRA_ADMIN_GROUP_ID`, `INTERNAL_DRUPAL_CIDR`, `PROXY_NET_CIDR`).
- **Файли / Директорії:** `AGENTS.md`, `README.md`, `.gitignore`, `.env.example`, `docs/AI_CONTEXT.md`, `docs/ROADMAP.md`, `.claude/skills/*/SKILL.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `AGENTS.md` містить усі заборони зі spec §0.3 і перелік затверджених інструментів.
    - `docs/AI_CONTEXT.md` ≤ 150 рядків і містить таблицю Q1–Q6.
    - `.env.example` не містить значень, лише імена.
- **Перевірка (Validation):**

    ```bash
    test -f AGENTS.md && test -f docs/AI_CONTEXT.md && test -f docs/ROADMAP.md
    wc -l .claude/skills/*/SKILL.md docs/AI_CONTEXT.md
    git check-ignore -v .secrets/x vendor/x
    ! grep -E '=.+' .env.example   # жодних значень
    ```

### [x] Задача 1.2: Composer-проєкт Drupal CMS 2.2 і матриця сумісності

- **Ціль:** Є відтворюваний `composer.lock` на Drupal CMS 2.2 (core 11.4, PHP 8.5) без жодних кастомних модулів.
- **Залежності:** 1.1
- **Кроки реалізації:**
    1. Ініціалізувати проєкт із шаблону Drupal CMS 2.2 (`core-recommended ~11.4.0`), `composer 2.11.x`, `platform.php = 8.5`.
    2. Додати contrib з spec §3.2: `pathauto`, `metatag`, `schema_metatag`, `simple_sitemap`; OIDC-модуль **поки не додавати** (рішення — після 1.8). Тимчасові `migrate_*` — окремою задачею 3.5.
    3. Зафіксувати в `docs/AI_CONTEXT.md` точні версії core, CMS, PHP, кожного contrib і наявність Security Advisory для кожного.
    4. Налаштувати `composer.json` scripts: `lint`, `stan`, `test` (заглушки до 1.3).
- **Файли / Директорії:** `composer.json`, `composer.lock`, `web/`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `composer validate --strict` і `composer audit` без помилок.
    - Версії зафіксовані в `docs/AI_CONTEXT.md` з посиланням на джерело перевірки сумісності.
- **Перевірка (Validation):**

    ```bash
    composer validate --strict
    composer audit
    composer show drupal/core --format=json | jq -e '.versions[0] | startswith("11.")' >/dev/null
    test "$(composer config extra.drupal-cms-template)" = "2.2.10"
    composer show drupal/drupal_cms_installer --format=json | jq -e '.versions[0] | startswith("2.2.")' >/dev/null
    composer check-platform-reqs
    ```

### [x] Задача 1.3: Інструменти контролю якості, testsuite-и та pre-commit

- **Ціль:** Єдиний швидкий фідбек-луп: pre-commit і ті самі перевірки доступні як команди для CI; визначена піраміда тестів.
- **Залежності:** 1.2
- **Кроки реалізації:**
    1. Налаштувати `phpcs.xml.dist` (`Drupal`, `DrupalPractice`, лише `web/modules/custom`), `phpstan.neon` (рівень 6, `mglaman/phpstan-drupal`), `phpunit.xml.dist` із трьома testsuite: `unit`, `kernel`, `functional` (змінні `SIMPLETEST_DB`, `SIMPLETEST_BASE_URL=http://nginx:8080` для dev-контейнера: Functional-тести ходять на Nginx).
    2. Налаштувати `.pre-commit-config.yaml`: `gitleaks`, `hadolint`, `shellcheck`, `yamllint`, `phpcs` (spec §0.3, без інших хуків).
    3. Додати `.yamllint.yml`, `.gitleaks.toml` (allowlist лише для `.env.example` і `*.enc`).
    4. Прив'язати команди до `composer lint`, `composer stan`, `composer test:unit`, `composer test:kernel`, `composer test:functional`, `composer test` (усі три; до появи тестів — з `--do-not-fail-on-empty-test-suite`).
    5. Піраміда: Unit — чиста логіка (нормалізація URL, валідація OpenCloud URL, парсинг медіа-токенів, рішення «група → ролі»); Kernel — Entity API, constraints, права Media, Pathauto, сервіси; Functional — маршрути (`/doc/{mid}`, 404-fallback), заголовки, поведінка Page Cache; OIDC, Canvas, CKEditor, Swarm deploy/rollback — ручні сценарії й staging-drills.
- **Файли / Директорії:** `phpcs.xml.dist`, `phpstan.neon`, `phpunit.xml.dist`, `.pre-commit-config.yaml`, `.yamllint.yml`, `.gitleaks.toml`, `composer.json`
- **Критерії прийняття (Acceptance Criteria):**
    - `pre-commit run --all-files` проходить на чистому репозиторії; `composer lint`, `composer stan` — чисто.
    - Навмисно доданий фейковий секрет блокується `gitleaks`.
    - Три testsuite запускаються окремо (на порожніх наборах — успіх).
- **Перевірка (Validation):**

    ```bash
    pre-commit run --all-files
    composer lint && composer stan
    composer test:unit && composer test:kernel && composer test:functional   # у dev-контейнері після 1.5; поки порожні — успіх
    FAKE_AWS_PREFIX_A='AKIAIOSFO'
    FAKE_AWS_PREFIX_B='DNN7EXAMPLE'
    FAKE_AWS_SUFFIX='1234567890abcdefgh'
    printf '%s=%s%s%s\n' 'AWS_SECRET_ACCESS_KEY' "$FAKE_AWS_PREFIX_A" "$FAKE_AWS_PREFIX_B" "$FAKE_AWS_SUFFIX" > /tmp/leak.txt && ! gitleaks detect --no-git --source /tmp/leak.txt
    ```

### [x] Задача 1.4: Multi-stage Dockerfile, шаблон Nginx і базові конфіги PHP-FPM

- **Ціль:** Збірка двох образів `drupal-php` і `drupal-nginx` з одного коміту через multi-stage `Dockerfile`; конфіг Nginx — шаблон, що рендериться самим образом.
- **Залежності:** 1.2
- **Кроки реалізації:**
    1. Таргети: `composer-deps` (`--no-dev`), `composer-deps-dev` (з dev-залежностями, лише для `php-dev`), `php` (PHP-FPM 8.5, розширення `pdo_mysql, gd, apcu, intl, mbstring, zip, xml`, OPcache за контрактом spec §6.3, `pm` параметри, `/ping`), `php-dev` (поверх `php` + `composer-deps-dev`, `validate_timestamps=1`), `nginx` (на `nginxinc/nginx-unprivileged:stable-alpine`, порт 8080, статика `web/` з `composer-deps`).
    2. Конфіг Nginx — `docker/nginx/templates/default.conf.template` (штатний механізм образу: `envsubst` при старті; значення — змінні `NGX_*` з `environment:`, `NGINX_ENVSUBST_FILTER=^NGX_`, щоб не зачепити `$uri` тощо). Скелет: `fastcgi_pass php:9000`, `/healthz` (`200`, `text/plain`, без PHP), `client_max_body_size 32m`, `fastcgi_buffers 16 16k`, `fastcgi_buffer_size 32k`. Власного `entrypoint`/рендер-скрипта немає.
    3. Написати `docker/php/php.ini`, `docker/php/www.conf`, `.dockerignore`.
    4. Жорсткі правила безпеки Nginx (deny-list) тут **не** додавати — це 4.4.
- **Файли / Директорії:** `Dockerfile`, `.dockerignore`, `docker/php/*`, `docker/nginx/nginx.conf`, `docker/nginx/templates/default.conf.template`
- **Критерії прийняття (Acceptance Criteria):**
    - Обидва образи збираються; `hadolint` без попереджень; `php-dev` містить `phpunit`/`phpstan`, `php` — ні.
    - Відрендерений конфіг проходить `nginx -t` (з заглушкою для upstream `php`); кожне з обов'язкових розширень завантажене.
- **Перевірка (Validation):**

    ```bash
    hadolint Dockerfile
    docker build --target php -t drupal-php:local . && docker build --target php-dev -t drupal-php-dev:local . && docker build --target nginx -t drupal-nginx:local .
    docker run --rm --add-host php:127.0.0.1 -e NGINX_ENVSUBST_FILTER='^NGX_' -e NGX_OLD_SITE_DOMAIN=old.example.org -e NGX_PROXY_CIDR=10.0.0.0/8 -e NGX_OPENCLOUD_HOST=cloud.example.org drupal-nginx:local nginx -t
    for e in pdo_mysql gd apcu intl mbstring zip xml 'Zend OPcache'; do docker run --rm drupal-php:local php -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$e" || { echo "відсутнє розширення: $e"; exit 1; }; done
    ! docker run --rm drupal-php:local test -x vendor/bin/phpunit
    docker run --rm drupal-php-dev:local test -x vendor/bin/phpunit
    ```

### [x] Задача 1.5: Локальний docker-compose, healthchecks, dev-секрети та користувач `backup`

- **Ціль:** `docker compose up` піднімає `nginx`, `php`, `mariadb` (усі `healthy`); `cron` готовий стартувати окремим профілем після інсталяції; секрети читаються з `/run/secrets`; у MariaDB є read-only користувач `backup`.
- **Залежності:** 1.4, 1.3
- **Кроки реалізації:**
    1. `docker-compose.yml`: сервіси `nginx` (з `NGX_*` у `environment:`), `php` (таргет `php-dev`), `mariadb`; `cron` — у compose-профілі `cron` (запускається після 1.6, бо до інсталяції `drush core:cron` падає і `/tmp/cron_ok` не створюється). Мережа `internal`, bind mounts `./data/{mariadb,public,private,run}`, healthchecks за spec §6.3 (`mariadb`: `healthcheck.sh --connect --innodb_initialized`; `php`: FastCGI `/ping`; `nginx`: `GET /healthz`; `cron`: свіжість `/tmp/cron_ok`, ≤ 40 хв), `cron` — цикл `drush core:cron` кожні 900 с під тим самим UID.
    2. `docker/mariadb/my.cnf`: InnoDB, `utf8mb4_unicode_ci`, параметри spec §4.2 (для dev — менший `innodb_buffer_pool_size`).
    3. `docker/mariadb/initdb.d/10-backup-user.sh` (dev): створює `backup` із паролем з `/run/secrets/drupal_db_backup_password` і правами `SELECT, LOCK TABLES, SHOW VIEW, TRIGGER` **лише** на БД Drupal; працює тільки на порожньому datadir — у Swarm те саме робить ідемпотентний крок релізу (5.6).
    4. `scripts/dev-init.sh` (**Категорія 2, виняток: dev-only, SOPS не використовує**): генерує випадкові значення секретів у `.secrets/` (`600`, каталог `700`), ідемпотентно.
    5. Оновити `README.md` (швидкий старт) і створити `docs/scripts_runbook.md` (розділ `dev-init.sh`).
- **Файли / Директорії:** `docker-compose.yml`, `docker/mariadb/{my.cnf,initdb.d/}`, `scripts/dev-init.sh`, `docs/scripts_runbook.md`, `README.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `nginx`, `php`, `mariadb` — `healthy` ≤ 3 хв; `mariadb` не публікує порти на хост.
    - `scripts/dev-init.sh` двічі поспіль → `exit 0`, значення не змінюються.
    - `SHOW GRANTS FOR backup` містить лише дозволені привілеї на БД Drupal.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/dev-init.sh && scripts/dev-init.sh && scripts/dev-init.sh
    docker compose config -q && docker compose up -d --build
    timeout 180 sh -c 'until [ "$(docker compose ps --format json | grep -c "\"Health\":\"healthy\"")" -ge 3 ]; do sleep 5; done'
    curl -sf http://localhost:8080/healthz
    set -o pipefail
    grants=$(docker compose exec -T mariadb sh -c 'MYSQL_PWD="$(cat /run/secrets/mariadb_root_password)" mariadb -uroot -N -e "SHOW GRANTS FOR backup@\"%\""' | sed -E 's/ IDENTIFIED BY PASSWORD .*//')
    expected=$(printf '%s\n' 'GRANT USAGE ON *.* TO `backup`@`%`' 'GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER ON `drupal`.* TO `backup`@`%`')
    test "$grants" = "$expected"
    ```

### [x] Задача 1.6: Інсталяція Drupal Core standard, settings.php із секретами, config export і перевірка `--existing-config`

- **Ціль:** Drupal Core 11.4 з профілем `standard`, Canvas і погодженими компонентами CMS відтворюється з чистої БД та `config/sync`; `settings.php` читає секрети з файлів.
- **Залежності:** 1.5
- **Кроки реалізації:**
    1. Встановити сайт через `drush site:install standard`, мова `uk`, і ввімкнути погоджені компоненти та Canvas. Starter/Blank і повний набір CMS recipes не встановлювати.
    2. Створити `web/sites/default/settings.php`: БД, `hash_salt` і майбутні секрети — із `/run/secrets/<name>` через функцію читання файлу; `config_sync_directory = ../config/sync`; `trusted_host_patterns`/`reverse_proxy` — у 4.3.
    3. `drush config:export`; перевірити, що в `config/sync` немає паролів, солі, токенів.
    4. **Перевірка відтворюваності:** на окремій порожній БД виконати `drush site:install --existing-config`; сайт відповідає `200`, `config:status` чистий. Не видаляти наявні БД користувача.
    5. Запустити `cron` (`docker compose --profile cron up -d cron`) — `healthy` ≤ 3 хв після інсталяції; перевірити повтор після тимчасової помилки. Вимкнути `automated_cron` і email-сповіщення Update Manager.
    6. Задокументувати команду відтворення інсталяції в `README.md` і `docs/AI_CONTEXT.md`.
- **Файли / Директорії:** `web/sites/default/settings.php`, `config/sync/`, `README.md`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `http://localhost:8080/` → `200`; `/user/login` доступний.
    - Інсталяція з чистої БД з `config/sync` проходить; `config:status` порожній; `grep` секретів у `config/sync` порожній.
    - `cron` стає `healthy` ≤ 180 с та відновлюється після тимчасової помилки; `automated_cron` і системні email-сповіщення користувачів вимкнені; Update Status увімкнений без email-сповіщень; `settings.php` не містить значень секретів.
    - Canvas увімкнений; інтерактивне редагування й багатомовність перевіряються в 2.5.
- **Перевірка (Validation):**

    ```bash
    D="docker compose exec -T php vendor/bin/drush"
    test "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080/)" = 200
    # Execute only against a separately provisioned empty database.
    $D site:install --existing-config -y
    test "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080/)" = 200
    test -z "$($D config:status --format=list)"
    gitleaks detect --no-git --source config/sync --redact
    docker compose --profile cron up -d cron && timeout 180 sh -c 'until docker compose ps cron --format json | grep -q "\"Health\":\"healthy\""; do sleep 5; done'
    gitleaks detect --source .
    ```

### [x] Задача 1.7: Ручний staging bring-up `drupal` за Cloudflare Tunnel → Traefik (Walking Skeleton)

**Історичний стан:** фактично запущений стек має назву `drupal-stg`; наведені нижче команди з назвою `drupal` застосовні лише після погодженої міграції.

- **Ціль:** Drupal Core зі стандартним профілем і вибірковими компонентами CMS доступний за реальним HTTPS-доменом staging через повний ланцюжок Cloudflare Tunnel → Traefik → Swarm → Nginx → PHP; це майданчик для PoC (1.8), міграційної репетиції (3.11) і всіх наступних перевірок.
- **Залежності:** 1.6
- **Кроки реалізації:**
    1. Підготувати ноду: Docker Swarm, мітка `drupal=primary`, окремі overlay для cloudflared → Traefik і Traefik → staging Nginx, каталоги `/srv/drupal/{data/{mariadb,public,private,run},migration/{source,reports},backups/{db,borg},releases}`, вільний диск ≥ 2× розміру дампу D7 (Q2) + запас.
    2. Зібрати й запушити пару образів `drupal-php:<sha>` і `drupal-nginx:<sha>` у реєстр `[ASSUMPTION: реєстр shared workflow]` вручну.
    3. Створити перший `docker-stack.yml` — чернетку контракту spec §6.3: 4 сервіси, мережі, bind mounts, healthchecks, ліміти пам'яті, `update_config.failure_action: pause`, `cron` з `replicas: 0` на старті. Traefik-мітки **без** `tls` і `certresolver` (entrypoint `web`; TLS — на Cloudflare). Секрети тимчасово створюються вручну `docker secret create` зі згенерованих значень (замінюються версійованими в 5.9).
    4. Вимоги до зовнішніх систем (власник центрального Traefik / Cloudflare): `forwardedHeaders.trustedIPs` для мережі `cloudflared`; для staging-хоста в Cloudflare — без «Cache Everything», Rocket Loader вимкнено, Always Online вимкнено, Bypass Cache для cookie `SESS*`/`SSESS*`.
    5. `docker stack deploy`, потім `drush site:install --existing-config` (спосіб із 1.6) і `drush deploy`; після цього `cron` scale=1.
    6. Перевірити зовні: HTTPS `200`, абсолютні URL у відповіді — `https://`, у логах Nginx клієнтський IP береться з `X-Forwarded-For`, а не адреса Traefik/cloudflared.
    7. Створити `docs/RUNBOOK.md` із чернеткою розділу «Staging bring-up» і зафіксувати вимоги з кроку 4.
- **Файли / Директорії:** `docker-stack.yml`, `docs/RUNBOOK.md`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі 4 сервіси `healthy` ≤ 3 хв від `docker stack deploy` (чорновий AC-01; `cron` — після кроку 5).
    - `https://${SITE_DOMAIN}/` → `200`; `mariadb` і `php` не публікують портів.
    - Згенеровані Drupal абсолютні URL — `https://`; вимога `trustedIPs` задокументована.
- **Рішення власника:** задачу закрито з перенесенням підтвердження часу готовності до 5.9: час першого запуску всіх сервісів не зафіксовано. За достатність дискового простору для дампу і запасу відповідає адміністратор; розмір початкової вибірки ще не виміряно.
- **Перевірка (Validation):**

    ```bash
    docker stack ps drupal --no-trunc --filter desired-state=running
    test "$(curl -s -o /dev/null -w '%{http_code}' "https://${SITE_DOMAIN}/")" = 200
    curl -s "https://${SITE_DOMAIN}/" | grep -qF "https://${SITE_DOMAIN}"
    docker service inspect drupal_mariadb --format '{{json .Endpoint.Ports}}' | jq -e '. == null or . == []'
    docker service inspect drupal_php --format '{{json .Endpoint.Ports}}' | jq -e '. == null or . == []'
    ```

### [x] Задача 1.8: PoC вибору OIDC-модуля (R2) — звіт

**Рішення власника:** обрано `oidc 2.3.3` із проєктним Entra Realm; staging PoC прийнято. Негативний вхід особистим акаунтом відхилив Entra; тест з акаунтом іншого організаційного tenant не проводився і власник прийняв це обмеження. Увімкнення в production потребує окремого погодження. Докази та обмеження — у `docs/poc/oidc.md`.

- **Ціль:** Затверджене рішення, який OIDC-модуль іде в production, з перевіреним контрактом Entra ID на реальному HTTPS-домені.
- **Залежності:** 1.7
- **Кроки реалізації:**
    1. Підготувати тестовий single-tenant застосунок Entra ID (Free Tier, `groupMembershipClaims: "SecurityGroup"`, scopes `openid profile email`, без `offline_access`, redirect URI на `https://stg.site.edu.ua/...`) і тестову адмін-групу.
    2. Порівняти `oidc 2.3.3` і `openid_connect 1.7` за чекліст: Authorization Code Flow, `state`, `nonce`, валідація підпису/`iss`/`aud`/tenant, PKCE S256, доступ до клейму `groups` з ID token (`user_data`), прив'язка за `sub` в `authmap`, наявність Security Advisory, сумісність із D11.
    3. Ухвалити рішення за правилом R2: можливий виняток для PKCE не скасовує обов’язкової перевірки підпису, issuer, audience, tenant, expiration і nonce. За невідповідності обох кандидатів зафіксувати блокер і погодити мінімальне виправлення.
    4. Зафіксувати рішення, версію й відомі обмеження в `docs/poc/oidc.md` та `docs/AI_CONTEXT.md`; додати обраний модуль у `composer.json`.
- **Файли / Директорії:** `docs/poc/oidc.md`, `composer.json`, `composer.lock`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Звіт містить таблицю «вимога → модуль A / модуль B» і явне рішення.
    - Підтверджено на staging, що клейм `groups` доступний у ID token (повний цикл входу через Cloudflare Tunnel); задокументований fallback для >200 груп.
    - `composer audit` чистий після додавання модуля.
- **Перевірка (Validation):**

    ```bash
    test -s docs/poc/oidc.md && grep -qE 'Рішення|Decision' docs/poc/oidc.md
    composer audit
    docker compose exec -T php vendor/bin/drush pm:list --status=enabled --format=list | grep -Ei 'openid|oidc'
    ```

**Quality Gate Фази 1.**
1. `docker compose up` → сервіси `healthy` ≤ 3 хв, `curl /` → `200`, `pre-commit run --all-files` чистий; `drupal` доступний за HTTPS через Cloudflare Tunnel → Traefik.
2. Версії зафіксовані в `docs/AI_CONTEXT.md`; перевірено `site:install --existing-config` із чистої БД; OIDC-модуль обрано на staging і задокументовано в `docs/poc/oidc.md`.
3. Жодних секретів у Git (`gitleaks detect` чистий); `config:status` чистий.

**Аудит 2026-12-04: Quality Gate пройдено.** Усі п’ять hooks `pre-commit run --all-files` пройшли, включно з експортованим Canvas YAML; Hadolint і PHPCS працюють у контейнерах. Gitleaks не виявив збігів у sync та історії Git (із наявним винятком синтетичної фікстури). Експортовані операторські зміни включено до образів із commit `569cf758a97f043055c2cede0d67527f530c4e3a`; staging `drush config:status` чистий, чотири сервіси 1/1 healthy, HTTPS головної та login — 200. Попередні ізольовані докази чистої інсталяції, часу старту Compose й прийнятого власником OIDC PoC використано без повторення; повний час staging readiness відкладено до 5.9.

**Передача ризиків:** Canvas і багатомовність — 2.5; інтеграція Entra, прийняте власником обмеження негативного tenant-тесту та усунення deprecation `sop/jwx` — 4.1; синхронізація ролей і fallback груп — 4.2; Nginx і наявні журнали — 4.4; ротація розкритого client secret — 4.6–4.7; узгодження Traefik, версійованих configs та повторюваного деплою — 5.2; незаміряний повний час staging readiness — 5.9. Це майбутні перевірки, а не свідчення їх виконання або дозвіл на production.

---

## Фаза 2: Модель даних і базова конфігурація

**Скоуп.** Мови, ролі, Text Formats, тип `news`, таксономія категорій, Media-бандли (`image`, `document`, `cloud_document`), Pathauto-шаблон, фікстури, PoC Canvas + багатомовність. *Поза скоупом:* поведінка маршрутів `/doc/{mid}`, fallback, міграція.

**Архітектурні рішення.**
- Усе — конфігурація в `config/sync` + код у `university_site`; жодних власних таблиць БД (spec §3.2).
- Мова оригіналів новин — `uk`; архів D7 мігрується лише українською. Рішення власника 2026-12-11: P2.5.3 включає опційний переклад новин `uk` → `en` за явною дією редактора.
- Self-registration вимкнено (`admin_only`); права `administer *` редакторам не видаються (BR-06, spec §6.1).

**Edge cases.** Власник об'єднав однакові ролі редактора й модератора в `news_editor`; окрема роль автора — `news_author`. Pathauto не повинен використовувати кириличні символи без транслітерації; `field_share_url` без валідатора не може потрапити в production.

### [x] Задача 2.1: Модуль `university_site`, мови, ролі, Text Formats

**Результат:** налаштовано `uk`/`en`, переклад Canvas-сторінок і пунктів меню та безпечний `Basic HTML`; з наявної `content_editor` також вилучено `administer url aliases`. У доопрацюванні 2.2 власник об'єднав однакові ролі `news_editor` і `news_moderator` у `news_editor`. Власник погодив відхилення від HTTP-критерію: `/user/register` повертає `302` на `/user/login` через наявну OIDC-політику, а не `403`/`404`; самореєстрація залишається вимкненою. Зміни перевірено локально, staging потребує окремого деплою.

- **Ціль:** Постійний кастомний модуль існує; налаштовані мови, ролі, права та безпечні Text Formats.
- **Залежності:** 1.6
- **Кроки реалізації:**
    1. Створити `web/modules/custom/university_site` (`.info.yml`, `.services.yml`, каталоги `src/`, `tests/src/Kernel/`), підключити до `phpunit.xml.dist` і `phpstan.neon`.
    2. Налаштувати мови `uk` (основна) і `en`; увімкнути `content_translation` лише для потрібних сутностей (Q1).
    3. Створити ролі `news_editor`, `news_author` і матрицю прав у `config/sync`; `news_editor` об'єднує функції редактора й модератора за рішенням власника. `administrator` — повний доступ; без `administer *` для редакторів.
    4. Text Formats: безпечний формат для редакторів (без `Full HTML`), `Full HTML` — лише `administrator`.
    5. `user.settings:register = admin_only`; `uid=1` — без змін.
- **Файли / Директорії:** `web/modules/custom/university_site/`, `config/sync/{user.role.*,filter.format.*,language.*,user.settings}.yml`
- **Критерії прийняття (Acceptance Criteria):**
    - Анонім не бачить `/user/register` (`403`/`404`); редакторські ролі не мають жодного `administer *`.
    - Kernel-тест перевіряє відсутність `administer*` прав у редакторських ролях, включно з наявною `content_editor`.
- **Перевірка (Validation):**

    ```bash
    docker compose exec php vendor/bin/drush en university_site -y && docker compose exec php vendor/bin/drush cex -y
    curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8080/user/register
    docker compose exec php vendor/bin/phpunit -c phpunit.xml.dist --testsuite kernel --filter RolePermissions
    composer lint && composer stan
    ```

### [x] Задача 2.2: Тип `news`, категорії, Pathauto

**Результат:** конфігурацію новин, категорій, Media Library і Pathauto експортовано з ізольованого Drupal. `image` і `document` використовують наявні бандли з лімітом 25 МБ; ролям надано права на створення новин і потрібних медіа без `administer *`. Kernel-тест, анонімний HTTP-доступ і повторний імпорт конфігурації перевірено локально. Інтерактивне завантаження медіафайлів і staging-деплой не перевірялися.

**Рішення власника:** `news_editor` також виконує функції модератора і може видаляти будь-які новини; перед імпортом видалення `news_moderator` потрібно перенести її призначення за `docs/RUNBOOK.md`. Pathauto зберігає створений аліас при зміні заголовка або дати (`update_action: 0`, для всіх увімкнених типів `node`). Ручні зміни аліасу і видалення новини не захищені цією політикою.

- **Ціль:** Редактор може створити новину з усіма полями; URL формується як `/news/YYYY-MM-DD/slug`.
- **Залежності:** 2.1
- **Кроки реалізації:**
    1. Тип `news`: `title`, `body` (`text_long` + безпечний формат), `field_news_image` (→ `media:image`), `field_news_files` (→ `media:document`, multi), `field_news_category` (→ таксономія `news_category`, `[ASSUMPTION]`), мова за замовчуванням `uk`. Спершу перевірити, що бандли `media:image` і `media:document` існують (CMS 2.2/core); якщо ні — створити їх конфігом.
    2. Налаштувати form/view displays і Media Library (ліміт завантаження 25 МБ, узгоджений з `upload_max_filesize`).
    3. Pathauto-шаблон `/news/[node:created:custom:Y-m-d]/[node:title]` із транслітерацією; сторінка списку `/news`.
    4. Експортувати конфігурацію.
- **Файли / Директорії:** `config/sync/{node.type.news,field.*,core.entity_*_display.node.news.*,pathauto.pattern.*,views.view.news}.yml`
- **Критерії прийняття (Acceptance Criteria):**
    - Нова новина отримує аліас `/news/YYYY-MM-DD/<slug>`, доступна анонімам після публікації (F3).
    - `status`, `created`, `changed` зберігаються; `drush config:status` чистий.
- **Перевірка (Validation):**

    ```bash
    docker compose exec php vendor/bin/drush cex -y && docker compose exec php vendor/bin/drush config:status
    docker compose exec php vendor/bin/phpunit -c phpunit.xml.dist --testsuite kernel --filter NewsAlias
    test "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080/news)" = 200
    docker compose exec -T php vendor/bin/drush config:get media.type.image id && docker compose exec -T php vendor/bin/drush config:get media.type.document id
    ```

### [x] Задача 2.3: Бандл `cloud_document` і валідатор `field_share_url`

**Рішення власника 2026-12-08:** усі ручні перевірки задачі 2.3 на staging пройдено; задачу закрито. Маршрут `/doc/{mid}` залишається в 3.2.

- **Ціль:** Media-бандл `cloud_document` не дозволяє зберегти URL поза allowlist OpenCloud.
- **Залежності:** 2.1
- **Кроки реалізації:**
    1. Створити бандл `cloud_document` (`name`, `field_share_url` — Link, обов'язкове, `status`); Media Source — `media_entity_link` лише за наявності стабільного релізу під D11 із SA, інакше власний Media Source plugin в `university_site` (spec §3.2).
    2. Реалізувати constraint-валідатор (в `university_site`): схема `https://`, точний хост із змінної `OPENCLOUD_HOST`, стандартний або явно дозволений порт, шлях `/s/<token>`; єдиний сервіс валідації URL, який перевикористає контролер у 3.2.
    3. Тести (TDD): сервіс валідації — чиста логіка без залежностей від Drupal, тож **Unit**-тести (валідний URL; `http://`; чужий хост; чужий порт; шлях поза `/s/`; хост-обман `https://host.evil/..@host`); **Kernel**-тест лише для constraint на збереженні сутності.
    4. Дозволити CKEditor 5 Media Library вставку `cloud_document`.
- **Файли / Директорії:** `web/modules/custom/university_site/src/{Plugin,Validator}/`, `.../tests/src/Kernel/`, `config/sync/media.type.cloud_document.yml`, `field.*`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі негативні URL відхиляються на збереженні сутності; позитивний проходить.
    - `OPENCLOUD_HOST` береться зі змінної середовища, а не з коду.
- **Перевірка (Validation):**

    ```bash
    docker compose exec php vendor/bin/phpunit -c phpunit.xml.dist --testsuite unit --filter ShareUrl
    docker compose exec php vendor/bin/phpunit -c phpunit.xml.dist --testsuite kernel --filter ShareUrl
    composer lint && composer stan
    docker compose exec php vendor/bin/drush config:status
    ```

### [x] Задача 2.4: Фікстури для локальної розробки

**Результат:** dev-only фікстури перевірено в ізольованому Compose і порожній БД; повторний запуск не створив дублів. Обидва production-таргети не містять скрипта. Запуск основного локального Compose-проєкту окремо не проводився.

- **Ціль:** Одна команда наповнює локальний сайт тестовим контентом без додаткових contrib-модулів.
- **Залежності:** 2.2, 2.3
- **Кроки реалізації:**
    1. Написати dev-only `drush php:script` у `scripts/dev/seed.php` (не потрапляє в production-образ: production-таргети копіюють лише явний перелік каталогів, у dev скрипт монтується з хоста): 10 новин (опубліковані/неопубліковані), 2 `media:image`, 1 `media:document`, 2 `cloud_document` (один опублікований, один ні), користувачі за ролями.
    2. Ідемпотентність: повторний запуск не створює дублів (пошук за `uuid`/назвою).
    3. Описати використання в `README.md`.
- **Файли / Директорії:** `scripts/dev/seed.php`, `Dockerfile`, `README.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Повторний запуск → кількість сутностей не змінюється.
    - Файл фікстур відсутній у зібраних production-таргетах.
- **Перевірка (Validation):**

    ```bash
    docker compose exec php vendor/bin/drush php:script scripts/dev/seed.php
    docker compose exec php vendor/bin/drush php:script scripts/dev/seed.php
    docker compose exec php vendor/bin/drush sql:query "SELECT COUNT(*) FROM node_field_data WHERE type='news'"
    docker build --target php -t drupal-php:local . && ! docker run --rm drupal-php:local test -e /var/www/html/scripts/dev/seed.php
    ```

### [x] Задача 2.5: PoC Canvas + багатомовність (R6) — звіт

**Результат:** для багатомовних сторінок обрано звичайні Drupal-сторінки як тимчасовий fallback. Обидві мови, `hreflang`, canonical і перемикач перевірено на ізольованій конфігурації; сам тип сторінки, перемикач та права ще треба налаштувати й експортувати перед використанням. Canvas зберігає та рендерить тестовий переклад компонентів через API, але інтерактивне редагування перекладу компонентів без додаткового модуля не підтверджено. Окрема тестова роль без `administer *` створила й відредагувала Canvas-сторінку; поточна роль `content_editor` не має потрібних Canvas-прав. Зафіксовано конфлікт із тестовим alias `/canvas`; деталі й обмеження — у `docs/poc/canvas-multilingual.md`.

- **Ціль:** Підтверджено або спростовано, що Canvas коректно працює з перекладом сторінки та `hreflang`.
- **Залежності:** 2.1
- **Кроки реалізації:**
    1. Створити сторінку в Canvas, додати переклад `en`, перевірити рендер, `hreflang`, `canonical`, перемикач мови.
    2. Перевірити, що редактор без `administer *` може створити й редагувати Canvas-сторінку.
    3. Зафіксувати результат у `docs/poc/canvas-multilingual.md`; якщо не працює — рішення «звичайні сторінки Drupal» для багатомовних сторінок і відповідне оновлення `docs/AI_CONTEXT.md`.
- **Файли / Директорії:** `docs/poc/canvas-multilingual.md`, `config/sync/`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Звіт містить чітке рішення (Canvas / звичайні сторінки) і перелік відомих обмежень.
    - Для обраного варіанта `hreflang` присутні в HTML обох мов.
- **Перевірка (Validation):**

    ```bash
    test -s docs/poc/canvas-multilingual.md
    curl -s http://localhost:8080/uk/ | grep -o 'hreflang="[a-z-]*"' | sort -u
    curl -s http://localhost:8080/en/ | grep -o 'rel="canonical"'
    `
### [x] Задача 2.5.1: Canvas Translate, багатомовні статичні сторінки та ручне приймання (R6)

**Ціль:** Підготувати постійну багатомовну конфігурацію порталу, перевірити редакційний сценарій Canvas із Canvas Translate та забезпечити працездатний fallback звичайних Drupal-сторінок.

**Залежності:** 2.5.

**Приймання власника 2026-12-09:** увесь ручний сценарій пройдено за повідомленням власника. Затверджено Canvas із Canvas Translate для багатомовних сторінок; звичайні Drupal-сторінки залишаються fallback. Окремі докази перевірок агенту не надано.

**Рішення власника від 2026-12-09:**

- Увімкнути `canvas_translate 1.0.0-beta1`, який уже присутній у `composer.lock`.
- Використання beta-релізу погоджено як виняток.
- Усі функціональні перевірки PoC виконує оператор вручну в UI.
- Агент відповідає за підготовку конфігурації, технічні перевірки та документування результатів.
- Production-активація потребує окремого погодження.

**Кроки реалізації:**

1. Перевірити сумісність Canvas Translate, відомі security advisories та увімкнути модуль.
2. Налаштувати переклад Canvas-сторінок і компонентів для `uk` та `en`.
3. Створити або перевикористати звичайний тип контенту `page` як багатомовний fallback.
4. Налаштувати мінімально необхідні права `content_editor` на створення, редагування, переклад і публікацію сторінок без `administer *`.
5. Налаштувати видимий перемикач мов та переклад пунктів меню.
6. Захистити службові маршрути `/canvas` та їх підшляхи від конфліктів аліасів.
7. Експортувати конфігурацію через Drush, перевірити відтворюваність і чистий `config:status`.
8. Підготувати staging до ручного приймання оператором після погодження деплою.
9. Передати оператору план ручного приймання з `docs/poc/canvas-multilingual.md`.
10. Зафіксувати фактичні результати оператора та остаточне рішення щодо Canvas.

**Критерії прийняття (Acceptance Criteria):**

- Canvas Translate увімкнено, конфігурація відтворюється з Git.
- Оператор вручну підтвердив або спростував можливість перекладу компонентів Canvas через UI.
- Звичайні Drupal-сторінки забезпечують працездатний багатомовний fallback.
- Редактор може працювати зі сторінками без адміністративних прав.
- Перемикач мов і перекладені пункти меню працюють.
- Обидві мовні версії мають коректні hreflang та canonical.
- Службові маршрути Canvas захищені від колізій.
- Результати ручного PoC задокументовано.
- Власник затвердив остаточний редакційний варіант.

**Validation:**

- Ручний UI-чекліст оператора.
- Чистий `drush config:status`.
- Відповідні перевірки глобального DoD.
- Не використовувати Playwright, браузерну автоматизацію або API-ін'єкцію перекладених компонентів як заміну ручному прийманню.

**Файли / директорії:**

`config/sync/`, `docs/poc/canvas-multilingual.md`, `docs/AI_CONTEXT.md`, `docs/SPEC.md`, `docs/ROADMAP.md`, активний CHANGELOG.

Залежності задач 3.1 та 6.6 актуалізувати з 2.5 на 2.5.1. Додати приймання 2.5.1 до Quality Gate Фази 2 та мапінгу AC-14.    

### [x] Задача 2.5.2: Автоматичний AI-переклад Canvas (PoC)

**Ціль:** Забезпечити автоматизований переклад Canvas-сторінок та їхніх компонентів за допомогою безкоштовного AI-сервісу, підключеного через інституційний акаунт університету.

**Залежності:** 2.5.1.

**Вибір власника від 2026-12-09:** Google AI Studio / Gemini API — основний і наразі єдиний кандидат для перевірки. Вибір кандидата не підтверджує відповідність вимогам безкоштовності, конфіденційності та інституційного володіння.

**Приймання власника від 2026-12-10:** власник повідомив, що всі сценарії пройдено і витрат немає, та доручив позначити всю задачу виконаною. Окремі результати, підтвердження витрат і докази агент не отримав. Перевірений агентом PoC працював в ізольованому середовищі; AI-пакети та конфігурацію до Git не внесено і на staging чи production не розгорнуто.

**Архітектурні обмеження:**

- Витрати на використання API — $0.
- Акаунт або API-проєкт перебуває під контролем університету.
- Відсутня залежність від особистих акаунтів працівників.
- Заборонений автоматичний перехід на платний тариф.
- Переклад зберігається в Drupal.
- Публікація перекладу виконується після перевірки редактором.
- Встановлення дизайн-пакетів поза скоупом.

**Кроки реалізації:**

1. Дослідити сумісність `canvas_translate_ai`, Drupal AI та доступних AI-провайдерів із поточним стеком проєкту.
2. Порівняти безкоштовні AI-сервіси за такими критеріями:
   - підтримка української та англійської мов;
   - регулярна безкоштовна квота, а не тимчасові пробні кредити;
   - можливість використання інституційного акаунта або службової ідентичності;
   - доступність в Україні;
   - конфіденційність переданих даних;
   - можливість технічно виключити платне перевищення квоти;
   - стабільність Drupal-модулів та Security Advisory coverage.
3. Надати результати порівняння власнику та погодити провайдера перед встановленням.
4. Налаштувати інституційний API-проєкт, керування доступом і ротацію ключів.
5. Інтегрувати API-ключ із чинним механізмом SOPS / Docker Secrets. Не зберігати секрети в `config/sync`, Git або логах.
6. Налаштувати автоматичний переклад окремого Canvas-компонента та всієї сторінки за явною дією редактора.
7. Забезпечити можливість ручного коригування перекладу перед публікацією.
8. Перевірити негативні сценарії: вичерпання квоти, невалідний ключ, таймаут, недоступність AI-сервісу.
9. Експортувати конфігурацію через Drush та перевірити її відтворюваність.
10. Підготувати staging до ручного UI-приймання оператором.
11. Задокументувати результати, обмеження та остаточне рішення.

**Критерії прийняття (Acceptance Criteria):**

- AI-сервіс не потребує особистого акаунта працівника.
- Вартість API-запитів становить $0.
- Платне перевищення квоти технічно виключено.
- Редактор може згенерувати переклад окремого компонента та всієї Canvas-сторінки.
- Згенерований переклад можна відредагувати вручну.
- Публікація відбувається лише після підтвердження редактором.
- Вихідний контент та наявні ручні переклади не пошкоджуються.
- При недоступності API ручний переклад продовжує працювати.
- Публічний сайт не залежить від доступності AI-сервісу.
- Конфігурація відтворюється з Git, секрети захищено.
- Оператор успішно пройшов ручне UI-приймання.

**Validation:**

- Ручне UI-приймання оператором.
- Перевірка квот та фактичних витрат у кабінеті провайдера.
- Перевірка негативних сценаріїв.
- Чистий `drush config:status`.
- Відповідні перевірки глобального DoD.

Якщо жоден провайдер не відповідає вимогам безкоштовності та інституційного володіння, задача залишається заблокованою до окремого рішення власника. Не переходити самостійно на платний сервіс або особистий акаунт.

**Документація:** `docs/ROADMAP.md`, `docs/AI_CONTEXT.md`, `docs/SPEC.md`, `docs/poc/canvas-multilingual.md`, активний CHANGELOG.

### [x] Задача 2.5.3: Автоматичний AI-переклад звичайних Drupal-сторінок і новин (PoC)

**Staging update 2026-12-11:** AI integration is deployed on PHP/cron `sha256:6f58ca93a9abb0c0a6b9c3909a11c1c383dd4b3691e24a27d1cc92f891ea0a05` and Nginx `sha256:b8ecbef6799f53b03e60fa70830784504442751b9722b2eb580b1ccfb0993ff0`; all four services are healthy and `config:status` is clean. Canvas bulk saves are serialized, publish preserves nullable component inputs, and URL protection now runs for every `ai_translate` provider request in a bulk batch. A forced-cache-miss seven-field Canvas page passed bulk AI, 7/7 reload and publish with an exact percent-encoded Meta description URL and unchanged source. Page/news acceptance remains accepted; only one final Canvas UI URL check remains. The unrelated `Complete 0%` display mismatch is a non-blocker. Do not start P2.6.

**Staging update 2026-12-12:** backend completeness/readback fixes are deployed on PHP/cron `sha256:7696fd2e726003b0eabbc23ea9f841e1bbb1a75f3c30e12f3a3466740fb3d981`; Nginx remains unchanged. The Canvas workspace reports 7/7 and Review queue percent 100, with clean config and healthy services. Final operator UI confirmation passed on 2026-12-13; owner accepted and closed P2.5.3.

**Ціль:** Забезпечити автоматизований переклад звичайних Drupal-сторінок (`Basic page`, bundle `page`) та новин (`news`), включно із заголовком та HTML-вмістом, із використанням AI-провайдера, обраного в задачі 2.5.2.

**Залежності:** 2.5.1, 2.5.2.

**Рішення власника від 2026-12-10:** для ізольованого PoC прийнято обмеження `ai_translate`: повторна генерація наявного перекладу недоступна; за змодельованої помилки полів може зберігатися неповна чернетка з повідомленням про успіх; зовнішні посилання залежать від глобального allowlist AI. Це не є прийманням безпеки HTML, дозволом на production або підтвердженням неперевірених критеріїв.

**Рішення власника від 2026-12-11:** на staging також прийнято штатне збереження потенційно неповної чернетки при помилці без кастомного патчу. Повідомлення про успіх не підтверджує повноту; редактор перевіряє чернетку. Це виняток із вимоги відсутності нової чернетки при помилці, а не приймання інших перевірок цілісності, доступу чи production.

**Рішення власника від 2026-12-11 щодо зовнішніх URL:** коректні внутрішні та зовнішні HTTP/HTTPS посилання мають зберігатися без per-domain allowlist, включно з query, fragment і encoding. Попереднє прийняття глобального AI allowlist стосувалося лише ізольованого PoC й не поширюється на фінальну реалізацію. AI не може додавати або підміняти URL; global Full Trust заборонено. Реалізація використовує request-scoped placeholder tokens у спільному `chat_translation` path і відновлює лише вихідні URL після штатного HostnameFilter/XSS filtering.

**Архітектурні рішення та обмеження:**

- Кандидат для реалізації — contrib-модуль `ai_translate`
- Перевикористовувати наявний AI-стек: Drupal AI, Gemini Provider, Key та Google Gemini API.
- Використовувати спільний API-ключ, модель та квоту для Canvas і звичайних Drupal-сторінок.
- Переклад інтегрується зі стандартним механізмом Drupal Content Translation.
- Переклад запускається лише за явною дією редактора.
- Згенерований переклад зберігається в Drupal та публікується після перевірки редактором.
- HTML-структура, атрибути, посилання та медіаелементи мають зберігатися. Усі коректні HTTP/HTTPS URL зберігаються точно незалежно від домену; AI-додані або перепідставлені URL відхиляються.
- Не створювати окремий кастомний механізм AI-перекладу, якщо наявний contrib-модуль задовольняє вимоги.

**Кроки реалізації:**

1. Перевірити актуальну стабільну версію `ai_translate`, сумісність із Drupal 11.4, наявним AI-стеком, Security Advisory coverage та транзитивні залежності.
3. Встановити та налаштувати `ai_translate` безпосередньо на staging з перевикористанням Gemini Provider із задачі 2.5.2; окремий PoC-стек — лише за прямою вказівкою власника.
4. Налаштувати AI-переклад для `page` та `news` з `uk` на `en` за явною дією; без масового перекладу архіву D7.
5. Забезпечити переклад заголовка, поля `body` та його текстового резюме, якщо воно використовується.
6. Налаштувати інструкції AI-перекладу для збереження HTML-структури, таблиць, списків, заголовків, CSS-класів, ID, URL, атрибутів та вбудованих медіаелементів Drupal.
7. Налаштувати мінімальні права `content_editor` для page, `news_editor` для новин, `news_author` лише для власних новин; Full HTML тільки administrator. Перевірити bundle та ownership access на сервері, без `administer *`. Не розширювати права публікації без погодження.
8. Забезпечити збереження згенерованого перекладу в неопублікованому стані до підтвердження редактором.
9. Перевірити створення нового перекладу та повторну генерацію наявного перекладу без неконтрольованого перезапису ручних змін.
10. Перевірити коректність перекладу сторінок із різними HTML-структурами:
    - звичайний текст і заголовки;
    - вкладені списки;
    - таблиці;
    - внутрішні та зовнішні посилання;
    - зображення та вбудовані Media-сутності;
    - документи OpenCloud;
    - HTML-атрибути, CSS-класи та ID;
    - спеціальні символи та HTML entities.
11. Перевірити негативні сценарії: таймаут, некоректна або пошкоджена HTML-відповідь.
12. Перевірити відсутність регресій у Canvas AI-перекладі та стандартному ручному перекладі Drupal.
13. Перевірити коректність `hreflang`, `canonical`, мовного перемикача та доступність опублікованих мовних версій.
14. Експортувати конфігурацію через Drush та перевірити її відтворюваність із Git. Забезпечити інтеграцію API-ключа з чинним механізмом керування секретами.
15. Підготувати staging до ручного UI-приймання після погодження деплою.
16. Задокументувати результати PoC, обмеження, відомі ризики та остаточне рішення власника.

**Критерії прийняття (Acceptance Criteria):**

- AI-переклад звичайних Drupal-сторінок і новин доступний через редакційний інтерфейс.
- Для news перекладаються заголовок і body; зберігаються медіа, категорії, автор, дати, український alias та статус оригіналу. Перевірити незалежність статусу перекладу, мовні URL, списки новин, відсутність дублікатів та витоку чернеток. Не змінювати workflow публікації оригіналів без рішення власника.
- Перевикористовується AI-провайдер із задачі 2.5.2 без окремого API-акаунта або ключа.
- Заголовок та HTML-вміст сторінки коректно перекладаються з `uk` на `en`.
- HTML-структура, таблиці, списки, URL, атрибути та вбудовані медіаелементи не пошкоджуються.
- Зовнішні `href` зберігаються разом із query parameters, fragments і URL encoding у Basic HTML, Full HTML, news і Canvas rich text; текст посилання може перекладатися без зміни адреси.
- AI-відповідь не обходить обмеження Drupal Text Formats та не створює XSS-вразливостей.
- Редактор може вручну скоригувати згенерований переклад.
- Згенерований переклад не публікується автоматично.
- Вихідний контент та наявні ручні переклади не пошкоджуються і не перезаписуються без підтвердження редактора.
- Роль `content_editor` може використовувати AI-переклад без адміністративних прав.
- AI-переклад недоступний користувачам без відповідних прав.
- Canvas AI-переклад продовжує працювати.
- При недоступності AI-сервісу ручний переклад продовжує працювати.
- Публічний сайт не залежить від доступності AI-сервісу.
- Обидві мовні версії мають коректні `hreflang` та `canonical`.
- Конфігурація відтворюється з Git, секрети захищено.
- `drush config:status` — чистий.
- Оператор успішно пройшов ручне UI-приймання.
- Власник затвердив остаточний варіант реалізації.

**Validation:**

- `composer validate --strict`.
- `composer audit`.
- Перевірка Security Advisory coverage встановлених модулів.
- Ручне UI-приймання оператором під роллю `content_editor`.
- Порівняння HTML-структури оригіналу та згенерованого перекладу.
- Перевірка збереження Media-сутностей та посилань OpenCloud.
- Перевірка прав доступу до AI-перекладу.
- Перевірка негативних сценаріїв та безпечної обробки AI-відповідей.
- Регресійна перевірка Canvas AI-перекладу.
- Перевірка квот та фактичних витрат у кабінеті провайдера.
- Перевірка відтворюваності конфігурації за політикою staging-first; окремий ізольований стек — лише за прямою вказівкою власника. Не перевстановлювати активну БД сайту без явного дозволу.
- Чистий `drush config:status`.
- Відповідні перевірки глобального DoD.

**Файли / директорії:**

`composer.json`, `composer.lock`, `config/sync/`, `docs/poc/page-ai-translation.md`, `docs/AI_CONTEXT.md`, `docs/SPEC.md`, `docs/ROADMAP.md`, активний CHANGELOG.

Якщо `ai_translate` не забезпечує безпечний переклад HTML, збереження медіаелементів, контроль публікації або сумісність із наявним AI-стеком, задокументувати обмеження та погодити подальше рішення з власником. Не додавати альтернативні модулі або кастомні механізми без погодження.

Додати приймання задачі 2.5.3 до Quality Gate Фази 2 та актуалізувати мапінг AC-14 у додатку A.

**Приймання 2026-12-13:** власник остаточно прийняв P2.5.3 та підтвердив відсутність витрат Gemini. Canvas UI_RESULT 8/8 на `2736bf6`; обидва дефекти completeness/readback усунено. Часткова чернетка 1/7 = 14% покрита Kernel-тестом, не окремим UI-тестом. Basic/Full HTML і news прийнято в перевіреному обсязі. Деталі та залишкові обмеження — `docs/poc/page-ai-translation.md`, `docs/poc/canvas-multilingual.md` і активний CHANGELOG. Production не погоджено. Quality Gate фази 2 залишається відкритим до P2.6.

### [x] Задача 2.5.4: Canvas Component Library & Theme Foundation

**Ціль:** редактори отримують широкий набір готових Canvas SDC і відтворювану основу власної теми, без фінального дизайну порталу.

**Залежності:** 2.5.3 (закрито). P2.5.4 прийнято власником 2026-12-16; P2.6 наступна, Phase 2 Quality Gate ще відкритий.

**Приймання 2026-12-16:** Stage A/B завершено, повторний Stage C UI_RESULT від 2026-12-15 — PASS C1–C5 під content_editor, manual → AI empty → reload 19/19 → EN-only publish; UK decoded inputs, HTML, URL, Media та нетекстові props збережено. UK/EN 1440/390, keyboard/ARIA, Q11 — PASS у перевіреній вибірці. Stage B final dependency diff +13/1/0 (Mercury вилучено, CVA залишено, погоджене composer/installers 2.4.0), staging config clean за звітом. Початковий TypeError усунено canonicalization лише fixture 11, без патча. CKEditor cold-start strict INCONCLUSIVE, помилка не повторилась; raw UK hash змінився, семантика збігається; News menu entry відсутній; fixture створено програмно, не перевірено повне створення з нуля в UI. Решта SDC — registration only; повний WCAG/SEO не прийнято. Виняток власника щодо backup/rollback лише для цієї staging-задачі. Деталі, AC mapping і обмеження: [реєстр та Stage C evidence](poc/canvas-component-library.md#stage-c-acceptance-and-owner-closure-2026-12-16). Production не погоджено.

**Рішення власника 2026-12-13:** Q1–Q10 погоджено: Mercury StarterKit → `university_theme`, Gin для admin, Palette для додаткових SDC, локальна свобода оформлення редактора при обмеженні глобального дизайну, окремий frontend build stage, Webform поза скоупом без додаткового погодження, репрезентативне UI-приймання п'яти компонентів.

**Рішення Q11 (2026-12-13):** Webform 6.3.2 погоджено рішенням Q11 від 2026-12-13 виключно як обов'язкову технічну залежність Canvas Palette 1.0.6. Автоматично створену стандартну форму Contact зберегти закритою з вимкненими email handlers і без доступу неадміністративних користувачів; не створювати інших форм, не налаштовувати SMTP та не вмикати email handlers, не надавати редакторам прав керування Webform, не активувати необов'язкові Webform submodules; приховати Webform і Webform Popup у бібліотеці Canvas підтримуваним способом, перевірити маршрути та права анонімних користувачів, включити Webform до регулярного security-аудиту. Якщо підтримуваного способу приховування немає або потрібні додаткові залежності/права, зупинитися для рішення власника. Q11 не змінює функціональний scope; Stage B дозволено окремим рішенням 2026-12-15.

**Stage A (2026-12-15): завершено в погодженому scope; власник дозволив Stage B.** Mercury 1.0.6 (тимчасовий StarterKit), Canvas Palette 1.0.6, CVA 1.0.2, Webform 6.3.2 (Q11) та десять JS-бібліотек за [реєстром залежностей](poc/canvas-component-library.md). Початковий lock diff +14/0/0; при непогоджених відхиленнях зупинитися. Після генерації незалежної теми перевірити можливість видалення Mercury та CVA, зафіксувати окремий фінальний lock diff. Node 26.15.0 LTS — кандидат для build stage з фіксованим digest після перевірки npm ci/build. Фактичні audit, plugin loading, npm ci/build, native binaries та Canvas disable regression — Stage B; security clearance не абсолютний.

**Кроки реалізації:**

1. Read-only dependency review: фактичний branch/SHA, `composer.lock`, офіційні метадані релізів [Mercury](https://www.drupal.org/project/mercury) і [Canvas Palette](https://www.drupal.org/project/canvas_palette), точні Composer constraints, `.info.yml` dependencies, npm package/lock, build scripts, licenses та SA coverage; dry-run без зміни tracked files. Завершено за звітами агента та GitHub-аудитом; рішення власника 2026-12-15 дозволяє Stage B. Перед зміною lock перевірити фактичний diff, plugin policy та джерела; зупинитися при непогоджених відхиленнях. Зберегти Drupal 11.4.14 / PHP 8.5 / Canvas 1.13.0 / Canvas Translate beta1 та checksum-pinned patches.
2. Після погодження згенерувати `university_theme` із Mercury StarterKit, задокументувати походження, ліцензію та команду генерації. Не створювати subtheme; видалити тимчасовий Mercury із Composer лише після підтвердження незалежності та збереження необхідних залежностей. Gin лишити admin theme. Інвентаризувати наявні Canvas entities, component IDs/versions, blocks, regions, settings; не видаляти використовувані компоненти. Підготувати безпечне перемикання frontend-теми через Drupal.
3. Додати ізольований Docker frontend build stage з фіксованим Node.js, `npm ci` та затвердженим build script. Готові CSS/JS і потрібні статичні ресурси копіювати з єдиного джерела до PHP/cron та Nginx, не переносити Node/npm/node_modules або секрети в runtime. Перевірити Docker context, build cache та read-only runtime; не змінювати vendor.
4. Підключити погоджений Palette, сформувати інвентар дозволених SDC і дублікатів; приховати зайві варіанти лише підтримуваним механізмом, не ламати існуючі component dependencies. Перевірити JS/CSS, URL та Media policy, локальні ресурси, Views access (без витоку unpublished/restricted data) і права редакторів без `administer *`. Не розширювати глобальні права та не додавати довільний код/форми. Експорт конфігурації тільки Drush.
5. Перевірити збірку та регресії P2.5.3: Canvas save queue, nullable inputs, URL guard, completeness/readback, Basic/Full HTML, news, ручний переклад при недоступності AI. Перевірити існуючі сторінки/новини, меню, мовний перемикач, ресурси CSS/JS, безпечний rollback (пара образів + config/DB). Тривалі build/push/deploy/scans виконує оператор за командами агента, якщо прямо не дозволено інше.
6. Staging-first: після погодження підготувати одну синтетичну UK/EN демонстраційну Canvas-сторінку, без зміни наявного контенту. Оператор перевіряє Section/Container (вкладеність/фон/відступи), Columns (desktop/mobile), Hero (текст/Media/button/exact URL), Rich Text (HTML/Media/manual + AI), Accordion (JS/keyboard та вкладений текст). Перевірити reload, explicit EN publish, незмінність UK, локальні стилі/нетекстові props, права редактора і анонімний frontend. Для решти — лише реєстрація/доступність, не повне UI-приймання.
7. Задокументувати фактичні результати, версії та обмеження, оновити SPEC, AI_CONTEXT, ROADMAP, активний CHANGELOG і документацію теми. Закрити задачу тільки після власницького приймання.

**Критерії прийняття (Acceptance Criteria):**

- Погоджений dependency diff без непогоджених змін; `university_theme` незалежна від Mercury, Gin admin theme; Palette та корисні SDC доступні, непотрібні дублікати не заважають редактору, існуючі компоненти збережені.
- Редактор компонує сторінки та локально оформлює їх без адміністративних прав; глобальний дизайн і код недоступні для неавторизованих змін.
- Чиста відтворювана frontend-збірка; PHP/cron та Nginx мають однакові готові ресурси; немає Node/npm у runtime, непогоджених CDN та нових непогоджених security exceptions.
- Наявні Canvas-сторінки, news і звичайні сторінки працюють; P2.5.3 regressions пройдені. Ручний та AI-переклад зберігають HTML, URL, Media, нетекстові props, UK та publication isolation.
- П'ять погоджених компонентів пройшли репрезентативне UI-приймання на staging; решта перевірені на доступність/реєстрацію. Desktop/mobile і базова keyboard accessibility перевірені в межах вибірки, не замінюють AC-15 у P6.6.
- Чистий `drush config:status`, глобальний DoD, документація, відтворюваний rollback, явне приймання власника; production не погоджено.

**Validation:** `composer validate --strict`, `composer audit --locked`, SA/ліцензії нових залежностей та npm audit (класифікувати результати), чистий `npm ci` + build, PHPCS/PHPStan/PHPUnit за застосовністю, існуючі Canvas/URL regression suites, Hadolint/Yamllint/Gitleaks/Trivy, порівняння хешів ресурсів у парі образів, відсутність Node/npm у runtime, HTTP/status/assets smoke та clean config, ручний UI-чекліст. Не спрямовувати руйнівні тести на активну БД.

**Файли / Директорії:** `composer.json`, `composer.lock`, `web/themes/custom/university_theme/`, `Dockerfile`, `.dockerignore`, `config/sync/` (Drush), документація теми, `docs/SPEC.md`, `docs/ROADMAP.md`, `docs/AI_CONTEXT.md`, активний CHANGELOG.

**Поза скоупом:** фінальний дизайн/брендинг, повний CMS Starter/Blank, функціональність Webform/SMTP (виняток Q11 лише для технічної залежності), масове оновлення залежностей, переписування Canvas/AI, міграція існуючих компонентів без окремого рішення, повне ручне тестування кожного SDC, production.

### [x] Задача 2.6: `scripts/smoke.sh` — режим `config` (чистота конфігурації)

- **Ціль:** Єдиний скрипт перевірок `scripts/smoke.sh` з диспетчером режимів; перший режим `config` перевіряє відповідність усіх YAML у `config/sync` репозиторію, експорту в розгорнутому PHP-контейнері та активній конфігурації Drupal, а також відсутність заповнених заборонених credential fields.
- **Залежності:** 2.2, 2.5.4
- **Кроки реалізації:**
    1. Створити `scripts/smoke.sh` (**Категорія 1а**: без доступу до значень runtime-секретів, без SOPS) із підкомандами; далі режими додаються: `seo` (3.1), `security` (4.4), `maintenance` і `public` (5.8), `old-site` (6.7). Невідомий режим → `exit 2` з довідкою.
    2. Режим `config` запускається з репозиторію на Swarm-ноді, де працює рівно один локальний контейнер сервісу `drupal_php`; Compose не використовується. Рекурсивно порівняти SHA-256 усіх YAML-файлів (включно з мовними колекціями), виконати `drush config:status --format=list` у контейнері та перевірити ключі `client_secret`, `password`, `hash_salt` на всіх рівнях вкладеності через наявний у PHP-образі Symfony YAML. Дозволені штатні YAML null placeholders і точний не-секретний ідентифікатор елемента Webform: `webform.settings.yml` → `element.excluded_elements.password: password` (лише цей файл, шлях і значення); інші заповнені значення, помилки читання, парсингу, Docker/Drush або розбіжності → ненульовий код без виведення значень конфігурації.
    3. Негативні сценарії: «брудна» конфігурація, невідповідність вкладених YAML, заповнений заборонений ключ (також у лапках або вкладеній структурі), помилка сканування; штатний ідентифікатор Webform проходить, інше значення/шлях/файл не отримують винятку. Credential fixtures перевіряти поза реальним `config/sync`; скрипт не змінює середовище.
    4. Додати розділ у `docs/scripts_runbook.md`. Перед відновленням конфігурації staging перевірити розбіжності, визначити зміни для збереження, забезпечити погоджений rollback і підтвердити збереження Canvas-драфтів та прийнятого функціоналу P2.5.3/P2.5.4. Не виконувати повний імпорт неперевіреного diff.
- **Файли / Директорії:** `scripts/smoke.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Чиста конфігурація → `exit 0` (двічі поспіль); зміна в UI без export → `exit != 0`; після погодженого `drush cim` знову `exit 0`.
    - Заборонені заповнені ключі, невідповідність експорту та помилки перевірок → ненульовий код; значення credential fields не виводяться.
    - `shellcheck` без попереджень; невідомий режим → `exit 2`.
    - Після відновлення підтверджено збереження Canvas-драфтів і критичних обмежень P2.5.3/P2.5.4, включно з Q11.
- **Перевірка (Validation):** на Swarm-ноді staging із локальним контейнером `drupal_php`, з репозиторію, на погодженому релізі:

    ```bash
    shellcheck scripts/smoke.sh
    bash -n scripts/smoke.sh
    # Початковий чистий стан (або після погодженого відновлення).
    scripts/smoke.sh config && scripts/smoke.sh config
    # Невідомий режим.
    rc=0; scripts/smoke.sh nonexistent || rc=$?
    test "$rc" -eq 2
    # Вибір єдиного локального PHP-контейнера.
    php_id=$(docker ps --filter label=com.docker.swarm.service.name=drupal_php --format '{{.ID}}')
    [[ "$php_id" =~ ^[[:xdigit:]]+$ ]] || exit 1
    docker exec "$php_id" vendor/bin/drush config:status --format=list
    # Після погодженої тестової UI-зміни без export.
    rc=0; scripts/smoke.sh config || rc=$?
    test "$rc" -eq 1
    # Лише після аудиту diff, перевірки захисту даних і дозволу власника.
    docker exec "$php_id" vendor/bin/drush cim -y && scripts/smoke.sh config && scripts/smoke.sh config
    ```

    Якщо розбіжності вже зафіксовано після зміни через UI, не створювати додатковий drift: використати наявний негативний доказ та повторити чисті перевірки після погодженого відновлення. Окремо перевірити негативні синтетичні фікстури й регресії; не редагувати вручну реальний `config/sync`.

**Фінальний технічний аудит P2.6 (16.12.2026).** На `7edda735` / evidence `abab61ce`: два clean smoke exit 0, негативні Symfony/Docker checks, ShellCheck, Bash syntax та Gitleaks задокументовані; 64 PHP tests/864 assertions, PHPCS/PHPStan у заявленому обсязі, Swarm 4/4 та private stack render. Bodya UI_RESULT 4/4: Canvas 11 16/19 → 19/19 з першого запиту, page/news 16/17, точні URL/HTML, reload та publication isolation. Q11 пройдено у перевіреному обсязі. Драфт 12 і autosave збережено, 13 persisted state незмінний, історичного autosave baseline немає. Власник 16.12.2026 прийняв P2.6 та явно погодив обмеження: історичний autosave №13 не встановлено, окремий фінальний доказ Hadolint/Yamllint відсутній. Задачу закрито з цими винятками, не заявляючи проходження непідтверджених перевірок. Повний повторний deploy/UI не потрібен. Докази: [активний changelog](changelogs/CHANGELOG_2026_VOL_02.md), [AI translation PoC](poc/page-ai-translation.md#p26-final-regression-2026-12-16). P2.6 підтримує AC-11/AC-14; глобальні AC не закривати до відповідних етапів.

**Quality Gate Фази 2.**
1. Новина створюється, публікується й отримує аліас `/news/YYYY-MM-DD/slug`; `cloud_document` відхиляє всі небезпечні URL (Kernel-тести зелені).
2. `drush config:status` чистий, у `config/sync` немає секретів; ролі редакторів без `administer *`.
3. Є два звіти PoC (`docs/poc/oidc.md`, `docs/poc/canvas-multilingual.md`) із явними рішеннями.
4. Ручне приймання задачі 2.5.1 завершене, результати задокументовані, остаточний редакційний варіант затверджений власником.
5. Ручне приймання задачі 2.5.3 завершене, результати задокументовані, остаточний варіант затверджений власником.
6. P2.5.4 прийнято в погодженому обсязі, frontend-збірка відтворюється, регресії P2.5.3 пройдені; P2.6 завершено.

**Аудит 2026-12-16: Quality Gate Фази 2 пройдено в погодженому staging-обсязі (6/6), з прийнятими власником обмеженнями P2.6.** Перевірено Git на `1377424`, використано фінальний release evidence `abab61ce` та UI_RESULT на `7edda735`; runtime повторно не запускався.

| Критерій | Висновок та доказ |
| --- | --- |
| 1 | PASS за попередніми тестами й UI: Pathauto news pattern підтверджено в Git, опубліковані synthetic news 15/17 мають датовані аліаси; ShareUrlTest і Unit validator наявні, попередні Kernel pass та приймання 2.3 власником 08.12 використано без повторного запуску. |
| 2 | PASS за фінальним smoke 2/2, попередніми Gitleaks/credential fixtures та незалежним статичним аудитом ролей; Q11 runtime access matrix задокументовано. Не є повним security-аудитом. |
| 3 | PASS за Git: [OIDC PoC](poc/oidc.md) — обрано oidc 2.3.3 + Entra Realm; [Canvas PoC](poc/canvas-multilingual.md) — Canvas Translate, ordinary page fallback, beta exception. |
| 4 | PASS за прийманням власника 09.12.2026 (2.5.1); окремі первинні UI докази не надано. |
| 5 | PASS за прийманням власника 13.12.2026 (2.5.3) та фінальним P2.6 UI_RESULT. |
| 6 | PASS за прийманням P2.5.4 16.12, попередніми frontend build/asset parity та Stage C evidence, фінальними 64 PHP tests/864 assertions і UI 4/4; P2.6 закрито власником із двома явно прийнятими обмеженнями. |

**Передача ризиків:** 3.1 — SEO, 3.2 — стабільний /doc/{mid}, 3.10 — alias stability/redirect audit; 4.1–4.2 — Entra security/role lifecycle, тимчасовий local login прибрати до gate фази 4; 4.4–4.5 — security scans, п'ять відомих Drupal fake-site findings, Webform/AI provider/beta modules, URL/HTML edge cases; 5.1–5.2/5.9 — повторні lint/build checks, patch compatibility, повний stack/network parity, provenance і deploy drill; 6.6 — повний WCAG/SEO. Збережено обмеження P2.5.3/P2.5.4 та P2.6, включно з невідомим історичним autosave 13; синтетичні чернетки залишено без cleanup. AC-08/AC-11/AC-14/AC-15 не закрито глобально до відповідних етапів додатка A. Production не погоджено. Наступна задача — 3.1 (Swarm-only).

---

## Фаза 3: Ядро бізнес-логіки (Core MVP)

**Скоуп.** SEO-стек, `/doc/{mid}`, функціональний Nginx-роутинг (F5 кроки 1–3), `LegacyFallbackSubscriber`, повний ETL новин D7 (файли, медіа, новини, токени, пасивний артефакт редиректів, `legacy_paths.php`) і його репетиція на повному дампі. *Поза скоупом:* SSO, hardening Nginx, CSP, автоматизація Swarm-деплою (P5), `old.site.edu.ua` (P6.7).

**Архітектурні рішення.**
- BR-02: у рантаймі активні лише два `302` — `/doc/{mid}` і 404-fallback; модуль `redirect` не вмикається, таблиця `redirect` не опитується.
- Усі відповіді `302` мають `Cache-Control: no-store, max-age=0` + `page_cache_kill_switch`; `LegacyFallbackSubscriber` спрацьовує лише на `NotFoundHttpException` з пріоритетом вищим за HTML-підписники виключень ядра.
- Міграція ідемпотентна (`migration_lookup`, `high_water_property: changed`); `public://` зберігається 1:1 (BR-05); `d7_source` — тимчасова схема тієї самої MariaDB (Q2), доступна користувачу `drupal` із привілеєм `SELECT` на `d7_source.*` (окремого секрету немає).
- Артефакт 301-редиректів — пасивний (CSV/JSON і готовий nginx `map`-include у `migration/reports/`), у D11 не імпортується (BR-03). Ні в ньому, ні в `legacy_paths.php` немає неопублікованих новин (`status = 1` лише); експорт повторюється в кожному дельта-запуску.
- `legacy_paths.php` лежить у приватному томі `/srv/drupal/data/private/` (поза образом, D14): оновлення під час cut-over триває секунди й не потребує релізу, але потребує `docker kill -s USR2` для перевіреного контейнера `drupal_php` (ID через `swarm_id php`), бо OPcache працює з `validate_timestamps=0`.
- Політика кешування статики (3.3): довгий TTL лише для версійованих CSS/JS і `/core`, `/modules`, `/themes`; завантажені зображення — помірний TTL; документи — revalidation; `/doc/{mid}` і fallback — `no-store`.

**Edge cases.** Нормалізація шляху (регістр, URL-декодування, `?query`, кінцевий `/`, мовні префікси); `HEAD` так само, як `GET`; службові маршрути не потрапляють у fallback; файли поза `file_managed` (IMCE); медіа-токени D7 `[[{...}]]` із нестандартними атрибутами; новини зі статусом «неопубліковано»; redirect loops між `site.edu.ua` і `old.site.edu.ua`; дублікати `nid`; відсутній `legacy_paths.php` (= порожній список, без помилки); новина, знята з публікації між прогонами (рядок має зникнути з артефакту); оновлений файл не підхоплюється OPcache без reload.

### [x] Задача 3.1: SEO-стек (Metatag, Schema Metatag, simple_sitemap)

- **Ціль:** Сторінки віддають `canonical`, `robots`, Open Graph, `DC.*`, JSON-LD (`CollegeOrUniversity`, `NewsArticle`) і багатомовну `sitemap.xml` з `hreflang`.
- **Залежності:** 2.2, 2.5.1
- **Кроки реалізації:**
    1. Налаштувати `metatag` (глобальні дефолти + `node:news`): `canonical`, `robots`, OG, Dublin Core `DC.*` для Google Scholar.
    2. Налаштувати `schema_metatag`: `CollegeOrUniversity` (головна), `NewsArticle` (`node:news`).
    3. Налаштувати `simple_sitemap` (`uk` + `en`, `hreflang`), регенерація по cron.
    4. Додати режим `seo` у `scripts/smoke.sh` (**Категорія 1а**): `curl`-перевірки наявності тегів і валідності JSON-LD (`jq`), ненульовий код при відсутності будь-якого з них.
- **Файли / Директорії:** `config/sync/{metatag.*,schema_metatag.*,simple_sitemap.*}.yml`, `scripts/smoke.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Сторінка новини містить `link[rel=canonical]`, `meta[name^="DC."]` і валідний JSON-LD `NewsArticle`; головна — `CollegeOrUniversity`.
    - `/sitemap.xml` містить `xhtml:link hreflang`.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/smoke.sh && scripts/smoke.sh seo "${SWARM_BASE_URL:?}"
    curl -s "${SWARM_BASE_URL:?}/sitemap.xml" | grep -q 'hreflang'
    scripts/smoke.sh config
    ```

**Статус 2026-12-18: ПРИЙНЯТО.** Фінальний staging release `bbb813f` має чисту Drupal config, коректні canonical/OG/DC/JSON-LD, UK/EN sitemap hreflang, автоматичну HTTPS cron-регенерацію та language-aware виключення неопублікованого контенту. EN homepage canonical/`og:url` і description/`og:image` опублікованої image-news перевірені. PHPUnit 4/79, PHPCS, PHPStan, ShellCheck, 19/19 synthetic smoke cases, фінальний SEO smoke, config smoke, Trivy gate та незалежний аудит пройшли. Власник окремо відтермінував `CVE-2026-136716` до P4.4 лише для погодженого Drupal 9.8.0 fixture path; scanner exclusion немає. Залишок — homepage HTML cache HIT, без зміни Cloudflare policy.

### [x] Задача 3.2: `DocRedirectController` — маршрут `/doc/{mid}`

**Статус 2026-12-19: ПРИЙНЯТО для staging.** Candidate `aec2ec3a80e4d3fb2daa242d0079f654efebb674`; Functional evidence після security remediation, live redirect/cache checks і операторський UI_RESULT прийнято. Live-повторення access denied та invalid URL і перевірку backup/restore/rollback для цього релізу власник відтермінував. Відоме обмеження Canvas Doctor відстежується в P3.2.1; production не погоджено. Докази — в активному changelog.

- **Ціль:** `/doc/{mid}` віддає `302` на `field_share_url` лише для дозволених сутностей, без кешування.
- **Залежності:** 2.3
- **Кроки реалізації:**
    1. Спершу Functional-тести (TDD; маршрут, коди, заголовки, Page Cache): неіснуючий `mid` → `404`; інший бандл → `404`; неопублікована → `404`/`403`; немає `view` access → `403`; заборонений URL/протокол/хост/порт → відмова; успіх → `302` + `TrustedRedirectResponse` + `Cache-Control: no-store, max-age=0`; зміна `field_share_url` діє одразу.
    2. Реалізувати маршрут і контролер: перевірка існування, `bundle() === 'cloud_document'`, `status`, `$media->access('view')`, повторна валідація URL сервісом із 2.3, `page_cache_kill_switch`.
    3. Помилки — `text/plain` без технічних деталей (spec §5.3).
- **Файли / Директорії:** `web/modules/custom/university_site/{university_site.routing.yml,src/Controller/DocRedirectController.php,tests/src/Functional/DocRedirectControllerTest.php}`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі сценарії AC-08 покриті Functional-тестами (валідація URL — Unit-тестами з 2.3).
    - `curl` показує `HTTP 302` і `Cache-Control: no-store, max-age=0`; відповідь не потрапляє в Internal Page Cache.
- **Перевірка (Validation):**

    ```bash
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite functional --filter DocRedirect
    curl -sI "${SWARM_BASE_URL:?}/doc/1" | grep -Ei '^(HTTP|location|cache-control)'
    curl -s -o /dev/null -w '%{http_code}\n' "${SWARM_BASE_URL:?}/doc/999999"
    test_php composer lint && test_php composer stan
    ```

### [ ] Задача 3.2.1: Canvas cron translation exception

- **Ціль:** усунути повторюваний `InvalidArgumentException` у Canvas Doctor під час перевірки перекладів конфігурації та перевірити повне проходження Canvas health checks.
- **Докази:** watchdog 19591/19617; аналогічні помилки існували до P3.2 deployment. Drupal перехоплює виняток `canvas_cron`, інші cron handlers виконуються, записується `Cron run completed`. Виняток перериває поточне вікно Canvas Doctor до оновлення cursor; coverage та свіжість health records можуть бути неповними. Збереження owner drafts 12/13 обов'язкове.
- **Приймання:** встановити причину й безпечне виправлення; підтвердити успішне проходження Canvas Doctor та відсутність цієї помилки у наступних циклах cron, без зміни owner drafts.

- **Статус 2026-12-19:** RCA завершено за звітом агента; відомий некритичний upstream-дефект Canvas 1.13.0 ([#3591850](https://git.drupalcode.org/project/canvas/-/work_items/3591850)). Власник погодив відкладення виправлення та перехід до 3.2.2. AC не виконано; повернутися після підтвердження офіційного fix або появи редакторського/публічного впливу. Див. активний changelog.

### [ ] Задача 3.2.2: Дострокова автоматизація staging preflight, deployment і smoke (частина фази 5)

- **Ціль:** зменшити ручні команди та повторну діагностику при прийманні наступних задач; повторно використовувати перевірені immutable digests без rebuild.
- **Порядок:** після RCA 3.2.1 (власник погодив відкладення виправлення); спочатку read-only preflight і smoke, потім лише безпечна частина release workflow за наявності залежностей. Реалізовувати у вже запланованих `scripts/preflight-checks.sh` (5.3), `scripts/smoke.sh` (5.8), `scripts/release-drupal.sh` (5.6) та за потреби 5.5; не створювати паралельний staging deploy script. Нереалізовані залежності 5.2–5.7 не обходити: якщо повний безпечний release неможливий, залишити мутації ручному RUNBOOK до фази 5.
- **Приймання:** перевірка середовища/context, lock, digest/provenance, health, config status, HTTP/SEO та фактичного виконання cron (не лише container health); редаговані докази без secrets/share URLs; відхилення неправильного середовища, digest і невдалого smoke; повторний запуск без зайвого деплою. Не послаблювати backup/rollback, approvals або AC/DoD; винятки P3.2 не переносити. Порівняти кількість ручних кроків і wall time на наступному погодженому staging release без додаткового деплою лише для benchmark. Повний orchestration, SOPS, production і drills залишаються у фазі 5.

### [ ] Задача 3.2.3: Build-time перевірка Composer PHAR

- **Ціль:** усунути повторну ручну перевірку provenance, включно з no-op `self-update`.
- **Реалізація:** у наявному Dockerfile stage composer-bin перевіряти SHA-256 фактичного PHAR за зафіксованим trusted version-specific checksum з офіційного Composer release; версію і checksum оновлювати разом. Не використовувати лише embedded digest, не вимикати перевірку при no-op, не додавати мережевий lookup на кожну cached build.
- **Приймання:** коректний checksum проходить, невідповідний або відсутній блокує збірку; перевірити статично та негативним ізольованим сценарієм, фактичну збірку сумістити з наступною необхідною SECURITY/RELEASE. Не перебудовувати прийняті P3.2 образи лише заради цієї задачі.

### [ ] Задача 3.2.4: Відтворюване provisioning/recovery Test Harness

- **Ціль:** усунути залежність від ручного host setup; відновити тестове середовище після втрати хоста без копії staging.
- **Реалізація:** інвентаризувати існуючий `test_php` і службовий Swarm service; мінімальний ідемпотентний provisioning/recovery entry point та runbook із dry-run, перевіркою середовища, окремими DB/user/secret, UID/GID з фактичного php-dev, test-only mounts і loopback endpoint. Не переносити staging credentials/data; не видаляти активну БД; не встановлювати нові інструменти без погодження.
- **Приймання:** повторний запуск без зайвих мутацій; негативна перевірка доступу до активної БД, відсутність published ports/staging mounts, Kernel/Functional smoke, stop/restart і cleanup. Перевірити provisioning на погодженому чистому хості або ізольованому еквіваленті; до цього portability UNVERIFIED. Виміряти setup/recovery time і кількість ручних кроків; не створювати новий сервер лише заради benchmark. Виконувати після 3.2.2 або при першій потребі перенесення/відновлення; не блокувати незалежний MVP.

### [ ] Задача 3.3: Функціональний роутинг, політика кешування та maintenance-прапорець Nginx (F5 кроки 1–3)

- **Ціль:** Nginx коректно розрізняє існуючі файли, відсутні старі файли (`302` без PHP) і `styles|css|js` (генерація на льоту), віддає кеш-заголовки за політикою й вміє повністю закривати сайт прапорцем.
- **Залежності:** 1.4
- **Кроки реалізації:**
    1. У `docker/nginx/templates/default.conf.template` описати `location`-и: `try_files $uri @rewrite;` для `/sites/default/files/{styles,css,js}/`; для відсутнього файлу в `/sites/default/files/` поза `styles|css|js` — `302` на `https://${NGX_OLD_SITE_DOMAIN}$request_uri` без PHP; явно дозволені `/robots.txt`, `/.well-known/`, `/core/assets/`.
    2. Кешування статики (замість безумовного `expires max`): `/core/`, `/modules/`, `/themes/` та агреговані `css|js` (версійовані) — `public, max-age=31536000, immutable`; завантажені зображення — `public, max-age=86400, must-revalidate`; PDF та офісні документи — `public, no-cache` (revalidation за `ETag`/`Last-Modified`) `[ASSUMPTION]`; HTML — заголовки Drupal без втручання Nginx; `/doc/{mid}` і fallback — `no-store` (відповідальність Drupal). `sendfile on`, `tcp_nopush on`, `tcp_nodelay on`.
    3. Maintenance-прапорець: якщо існує файл `/etc/nginx/flags/maintenance` (read-only bind mount `/srv/drupal/run`, 5.2), усі запити повертають `503` з `Retry-After`, окрім `/healthz` і запитів із loopback (для контрольного smoke); перевірка на кожен запит, без reload. Drupal maintenance mode лишається другим шаром (5.6).
    4. Змінні `NGX_OLD_SITE_DOMAIN`, `NGX_PROXY_CIDR`, `NGX_OPENCLOUD_HOST` задаються в `environment:` `docker-stack.yml`; окремого рендер-скрипта чи `entrypoint` немає.
- **Файли / Директорії:** `docker/nginx/templates/default.conf.template`, `docker-stack.yml`
- **Критерії прийняття (Acceptance Criteria):**
    - Відсутній `/sites/default/files/old/doc.pdf` → `302` на старий домен; відсутній `/sites/default/files/styles/x/y.jpg` → передається в Drupal; існуючий файл віддається Nginx без PHP.
    - `Cache-Control` статики відповідає політиці (версійована — `immutable`, PDF — `no-cache`).
    - Прапорець `maintenance` дає `503` для `/`, але `200` для `/healthz`; після видалення прапорця сайт відповідає `200`.
- **Перевірка (Validation):**

    ```bash
    C='curl -s -o /dev/null -w %{http_code}'
    swarm_exec nginx nginx -t
    test "$($C "${SWARM_BASE_URL:?}/sites/default/files/old/missing.pdf")" = 302
    curl -sI "${SWARM_BASE_URL:?}/sites/default/files/old/missing.pdf" | grep -qi '^location: https://'
    test "$($C "${SWARM_BASE_URL:?}/robots.txt")" = 200
    curl -sI "${SWARM_BASE_URL:?}/core/misc/drupal.js" | grep -qi 'cache-control:.*immutable'
    # Погоджений drill; прапорець не повинен існувати до тесту.
    test ! -e /srv/drupal/run/maintenance || exit 1
    touch /srv/drupal/run/maintenance || exit 1
    rc=0; { test "$($C "${SWARM_BASE_URL:?}/")" = 503 && test "$($C "${SWARM_BASE_URL:?}/healthz")" = 200; } || rc=$?
    rm -f /srv/drupal/run/maintenance || exit 1
    test "$rc" -eq 0 && test "$($C "${SWARM_BASE_URL:?}/")" = 200
    ```

### [ ] Задача 3.4: `LegacyFallbackSubscriber` і `legacy_paths.php` у приватному томі

- **Ціль:** На 404 шлях із переліку D7 дає `302` на `old.site.edu.ua`; невідомий шлях — стандартну 404 без вихідних запитів; мапа живе поза образом.
- **Залежності:** 2.1
- **Кроки реалізації:**
    1. Спершу тести (TDD). **Unit:** нормалізація шляху (`?query`, кінцевий `/`, регістр, URL-декодування, мовний префікс). **Functional (AC-06):** `GET`/`HEAD` шляху зі списку → `302` + `no-store, max-age=0`; невідомий → `404`; нова сторінка з тим самим шляхом → `200` без очищення кешу (BR-01); службові маршрути (`/admin`, `/user`, `/doc`, `/core`) не йдуть у fallback; **відсутній файл мапи → стандартна `404` без помилки**; пріоритет підписника вищий за HTML-підписники виключень ядра.
    2. Реалізувати підписник на `NotFoundHttpException` і нормалізатор (окремий клас без залежностей від Drupal — для Unit); мапа — перевернутий PHP-масив з `include` файлу `legacy_paths.php`, шлях до якого задається в `settings.php` (приватний том `/var/www/private/legacy_paths.php`); `page_cache_kill_switch`.
    3. Створити фікстурний `tests/fixtures/legacy_paths.php`; реальний файл генерується в 3.10 і кладеться в приватний том, **не** в образ.
    4. Описати в `docs/MIGRATION.md`: після оновлення файлу потрібен `docker kill -s USR2` для перевіреного контейнера `drupal_php` (ID через `swarm_id php`) (graceful reload скидає OPcache при `validate_timestamps=0`).
- **Файли / Директорії:** `web/modules/custom/university_site/src/EventSubscriber/LegacyFallbackSubscriber.php`, `src/Service/LegacyPathNormalizer.php`, `university_site.services.yml`, `tests/src/{Unit,Functional}/`, `tests/fixtures/legacy_paths.php`, `docs/MIGRATION.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі пункти AC-06 покриті тестами; запит до таблиці `redirect` відсутній.
    - Невідомий шлях не породжує жодного вихідного HTTP-запиту; відсутній файл мапи не ламає 404.
- **Перевірка (Validation):**

    ```bash
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite unit --filter LegacyPath
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite functional --filter LegacyFallback
    test "$(curl -s -o /dev/null -w '%{http_code}' "${SWARM_BASE_URL:?}/old-page-from-fixture")" = 302
    test "$(curl -s -o /dev/null -w '%{http_code}' "${SWARM_BASE_URL:?}/definitely-unknown-path")" = 404
    test_php composer lint && test_php composer stan
    ```

### [ ] Задача 3.5: Інфраструктура міграції та джерела D7 (без окремих скриптів)

- **Ціль:** Є тимчасовий модуль `university_migrate`, схема `d7_source` з доступом для користувача `drupal` і файли D7 в read-only каталозі; усі одноразові дії — задокументовані команди.
- **Залежності:** 2.2, 1.7
- **Кроки реалізації:**
    1. Додати тимчасові contrib-пакети `migrate_plus`, `migrate_tools`, `migrate_upgrade` окремим блоком у `composer.json` і створити `university_migrate`; модулі ядра `migrate`, `migrate_drupal` лише вмикаються. Усе тимчасове видаляється в 6.11.
    2. Описати в `docs/MIGRATION.md` одноразові команди (**без** bash-скриптів і без SOPS): імпорт дампа в `d7_source` (`docker exec -i … mariadb … d7_source < dump.sql`, пароль не в аргументах — через `MYSQL_PWD` усередині контейнера або `--defaults-extra-file`), `GRANT SELECT ON d7_source.* TO 'drupal'`, `rsync` файлів D7 у `/srv/drupal/migration/source/` (read-only), `DROP DATABASE IF EXISTS d7_source` (6.11).
    3. У `settings.php` додати підключення `d7_source` тим самим користувачем `drupal` (пароль зі секрету `drupal_db_password`); окремого секрету `d7_source_db_password` немає.
    4. Виконати імпорт на staging (диск і швидкість SSD — реальні); `drush migrate:status` бачить джерело.
- **Файли / Директорії:** `composer.json`, `web/modules/custom/university_migrate/`, `web/sites/default/settings.php`, `docs/MIGRATION.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `drush migrate:status` бачить `d7_source`; `drupal` має `SELECT` на `d7_source.*` і не має прав запису.
    - Команди з `MIGRATION.md` відтворювані (повторний імпорт у порожню схему проходить); пароль ніде не передається аргументом.
- **Перевірка (Validation):**

    ```bash
    D migrate:status
    M 'MYSQL_PWD="$(cat /run/secrets/mariadb_root_password)" mariadb -uroot -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=\"d7_source\""' | awk '$1>0{ok=1} END{exit !ok}'
    M 'MYSQL_PWD="$(cat /run/secrets/mariadb_root_password)" mariadb -uroot -N -e "SHOW GRANTS FOR drupal@\"%\""' | grep -q 'SELECT.*d7_source'
    ! M 'MYSQL_PWD="$(cat /run/secrets/mariadb_root_password)" mariadb -uroot -N -e "SHOW GRANTS FOR drupal@\"%\""' | grep -E 'd7_source.*(INSERT|UPDATE|DELETE)'
    ```

### [ ] Задача 3.6: Міграція файлів і медіа (`d7_news_files`, `d7_news_media_*`)

- **Ціль:** Файли D7 потрапляють у `public://` 1:1, для них створюються `media:image` і `media:document`.
- **Залежності:** 3.5
- **Кроки реалізації:**
    1. YAML-міграція `d7_news_files` (`public://` без перейменувань), перевірка існування джерельного файлу, пропуск і запис у `migrate_message` для відсутніх.
    2. `d7_news_media_image` (з `alt`/`title`) та `d7_news_media_document`; залежність від `d7_news_files`.
    3. Ідемпотентність: повторний `--update` із тим самим `--limit` без дублів.
- **Файли / Директорії:** `web/modules/custom/university_migrate/migrations/*.yml`, `docs/MIGRATION.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Кількість мігрованих файлів у вибірці = кількості в джерелі за незалежним SQL (мінус зафіксовані відсутні); `uri` збігається з D7 1:1.
    - Повторний запуск із тим самим `--limit` не змінює лічильники (порівнюється з фіксованою вибіркою, а не з повною кількістю в джерелі).
- **Перевірка (Validation):**

    ```bash
    D migrate:import d7_news_files,d7_news_media_image,d7_news_media_document --limit=100
    A=$(D sql:query "SELECT COUNT(*) FROM migrate_map_d7_news_files")
    D migrate:import d7_news_files --update --limit=100
    B=$(D sql:query "SELECT COUNT(*) FROM migrate_map_d7_news_files"); test "$A" = "$B"
    yamllint web/modules/custom/university_migrate/migrations/
    ```

### [ ] Задача 3.7: Process-плагін `MediaTokenReplace`

- **Ціль:** Медіа-токени D7 у тілі новин конвертуються в `<drupal-media>` без битих посилань.
- **Залежності:** 3.6
- **Кроки реалізації:**
    1. Unit-тести (парсинг токенів) і Kernel-тест плагіна з `migration_lookup` (TDD): стандартний токен; токен із додатковими атрибутами; відсутній `fid` у мапі → зберегти текст і записати попередження в `migrate_message`; кілька токенів в одному полі; HTML без токенів лишається незмінним.
    2. Реалізувати плагін через `migration_lookup` по `d7_news_files` / медіа.
    3. Конвертувати інлайн `<img src="/sites/default/files/...">` у тіло так, щоб шлях лишився валідним (збереження `public://` 1:1).
- **Файли / Директорії:** `web/modules/custom/university_migrate/src/Plugin/migrate/process/MediaTokenReplace.php`, `tests/src/Kernel/MediaTokenReplaceTest.php`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі сценарії Unit/Kernel-тестів зелені; невідомий токен не ламає міграцію.
    - `phpstan` рівня 6 без помилок.
- **Перевірка (Validation):**

    ```bash
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite unit --filter MediaToken
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite kernel --filter MediaTokenReplace
    test_php composer lint && test_php composer stan
    ```

### [ ] Задача 3.8: Міграція новин `d7_news`

- **Ціль:** Новини D7 (лише `uk`) мігровані з новими `nid`, збереженими `created`/`changed`/`status` і єдиним автором.
- **Залежності:** 3.6, 3.7, 2.2
- **Кроки реалізації:**
    1. YAML `d7_news`: поля згідно BR-04, `uid` — один системний/редакційний користувач, мова `uk`, `high_water_property: changed`.
    2. Прив'язка зображення й файлів до `field_news_image` / `field_news_files`; конвертація `body` через `MediaTokenReplace`.
    3. Pathauto-аліаси для мігрованих новин; `old_nid` зберігається в `migrate_map`, а не в полі нового типу.
- **Файли / Директорії:** `web/modules/custom/university_migrate/migrations/d7_news.yml`
- **Критерії прийняття (Acceptance Criteria):**
    - `created`/`changed`/`status` збігаються з D7 у вибірці; усі нові `nid` унікальні.
    - Повторний `--update` не створює дублів.
- **Перевірка (Validation):**

    ```bash
    D migrate:import d7_news --limit=100
    D migrate:import d7_news --update --limit=100
    D sql:query "SELECT status, COUNT(*) FROM node_field_data WHERE type='news' GROUP BY status"
    ```

### [ ] Задача 3.9: PoC-прогін на 100 новинах і аудит IMCE

- **Ціль:** Є підтверджена на вибірці якість ETL і звіт про файли поза `file_managed`.
- **Залежності:** 3.8
- **Кроки реалізації:**
    1. Прогнати міграцію на 100 новинах (включно з інлайн-картинками й токенами) на наявному staging Swarm.
    2. Написати dev-скрипт аудиту `scripts/dev/audit-unmanaged-files.php` (`drush php:script` через погоджену тимчасову копію поза webroot на staging, не включати у runtime-образ; видалити після виконання): знаходить файли в `sites/default/files`, відсутні в `file_managed`, і посилання на них у тілах; виводить звіт CSV у `migration/reports/`.
    3. Перенести знайдені файли в `public://` 1:1, оновити звіт, повторити аудит до нуля незакритих позицій.
    4. Зафіксувати зауваження в `docs/MIGRATION.md`.
- **Файли / Директорії:** `scripts/dev/audit-unmanaged-files.php`, `migration/reports/`, `docs/MIGRATION.md`
- **Критерії прийняття (Acceptance Criteria):**
    - 0 битих `<img>`/`<drupal-media>` у вибірці 100 новин; звіт аудиту без незакритих позицій.
    - Повторний запуск аудиту дає той самий результат.
- **Перевірка (Validation):**

    ```bash
    # Погоджений одноразовий аудит: передати перевірений скрипт у тимчасовий
    # каталог контейнера поза webroot, виконати Drush та прибрати копію.
    php_id=$(swarm_id php) || exit 1
    audit_file=$(docker exec "$php_id" mktemp /tmp/audit-unmanaged.XXXXXX.php) || exit 1
    rc=0
    docker exec -i "$php_id" sh -c 'cat > "$1"' sh "$audit_file" < scripts/dev/audit-unmanaged-files.php &&
        docker exec "$php_id" vendor/bin/drush php:script "$audit_file" || rc=$?
    docker exec "$php_id" rm -f "$audit_file" || exit 1
    test "$rc" -eq 0 || exit 1
    ls /srv/drupal/migration/reports/
    D sql:query "SELECT COUNT(*) FROM migrate_message_d7_news"
    ```

### [ ] Задача 3.10: Пасивний артефакт 301-редиректів, nginx-мапа та `legacy_paths.php` (лише опубліковані)

- **Ціль:** Після ETL генеруються мапа 301-редиректів для `old.site.edu.ua` (включно з готовим nginx `map`-include) і повний `legacy_paths.php` — лише для опублікованих новин, без жодного запису в таблицю `redirect`.
- **Контракт URL:** Pathauto не змінює наявний аліас при зміні заголовка чи дати. Перед cut-over перевірити цілі артефакту проти актуальних аліасів і повторно згенерувати мапу після ручних змін аліасів або видалення новин; це не замінює перевірку редиректів і циклів.
- **Залежності:** 3.8, 3.4
- **Кроки реалізації:**
    1. Drush-команда `university-migrate:export-redirects`: джерела `old_source` (`/node/{old_nid}`, старі аліаси, історичні 301 D7) → `target_url` (`/news/YYYY-MM-DD/slug`), `status_code=301`; **лише новини зі `status = 1`**; виходи у `migration/reports/`: CSV, JSON і nginx `map`-include для старого сайту (окремого генератора-скрипта немає, 6.7).
    2. Генератор `legacy_paths.php` (нормалізовані адреси D7 за форматом 3.4; лише `status = 1`): запис атомарно (`.tmp` + `rename`) у `/srv/drupal/data/private/legacy_paths.php`; після запису — `docker kill -s USR2` для перевіреного контейнера `drupal_php` (ID через `swarm_id php`) (graceful reload, OPcache).
    3. Команда `university-migrate:validate-redirects`: унікальність `old_source`, відсутність колізій `nid`, відсутні цілі, redirect loops. **Інваріант:** кількість рядків артефакту = незалежний SQL-підрахунок `DISTINCT` джерельних URL опублікованих новин із `d7_source`; жодного рядка для `status = 0`.
    4. Експорт і генерація повторюються в кожному дельта-запуску (новина, опублікована чи знята пізніше).
    5. Описати формат і порядок у `docs/MIGRATION.md`.
- **Файли / Директорії:** `web/modules/custom/university_migrate/src/Commands/`, `migration/reports/`, `docs/MIGRATION.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `validate-redirects` повертає ненульовий код при будь-якому порушенні інваріантів; на коректних даних — 0 колізій і 0 loops (AC-05).
    - Жодного запису для неопублікованих новин; таблиця `redirect` порожня/модуль вимкнений; Functional-тест fallback із реальним файлом проходить.
- **Перевірка (Validation):**

    ```bash
    D university-migrate:export-redirects
    D university-migrate:validate-redirects
    ! D pm:list --status=enabled --format=list | grep -qx redirect
    test -s /srv/drupal/data/private/legacy_paths.php
    ! grep -q 'status=0' /srv/drupal/migration/reports/redirects.csv
    ```

### [ ] Задача 3.11: Репетиція повної міграції на staging та перевірка AC-04/AC-05

- **Ціль:** Повний прогін на повному дампі D7 на staging-ноді підтверджує AC-04 і AC-05 і дає реальні метрики часу й диска для cut-over.
- **Залежності:** 3.9, 3.10, 1.7
- **Кроки реалізації:**
    1. Імпортувати повний дамп у `d7_source` та синхронізувати файли на staging (команди з `docs/MIGRATION.md`, 3.5).
    2. Повний запуск у порядку spec F7: `d7_news_files` → `d7_news_media_*` → `d7_news` → експорт редиректів → генерація `legacy_paths.php` (3.10).
    3. Звірити: кількість опублікованих/неопублікованих, `created`/`changed`, вибірка 200 новин без битих `<img>`/`<drupal-media>` і внутрішніх посилань; цілісність файлів.
    4. Виміряти час повного прогону й дельта-прогону (`high_water_property`), обсяг диска; занести в `docs/MIGRATION.md`.
- **Файли / Директорії:** `docs/MIGRATION.md`, `migration/reports/`
- **Критерії прийняття (Acceptance Criteria):**
    - Лічильники D11 = D7 (за незалежним SQL); 0 битих посилань у вибірці 200; звіт аудиту без позицій.
    - Дельта-запуск не створює дублів і підхоплює змінені новини; `legacy_paths.php` оновлюється без релізу образу.
- **Перевірка (Validation):**

    ```bash
    D migrate:import --all --update
    D migrate:status
    D sql:query "SELECT status, COUNT(*) FROM node_field_data WHERE type='news' GROUP BY status"
    D university-migrate:validate-redirects
    df -h /srv/drupal | tail -n 1
    ```

### [ ] Задача 3.12: Серверний парсер ресурсів OpenCloud (Q6)

- **Ціль:** PHP-сервіс формує збережений HTML структурованих списків із публічних ресурсів OpenCloud без пароля, включно з багаторівневими каталогами; файли відкриваються безпосередньо з OpenCloud.
- **Залежності:** 3.2
- **Кроки реалізації:**
    1. Розробник налаштовує типи списків, кастомні поля та правила зіставлення шляху з полями; редактор обирає готовий тип і джерело та запускає ручне оновлення. Планове оновлення за потреби налаштовує розробник.
    2. Формувати новий HTML під час оновлення; замінювати попередній результат лише після успішного завершення. При збої зберігати попередній результат і повідомляти редактора про помилку.
    3. Для запитів застосувати HTTPS і точний дозволений хост, таймаут 3–5 с, ліміт розміру відповіді, захист від SSRF і перевірку редиректів; санувати вміст через `Xss::filter()` / Twig auto-escaping.
    4. Перевірити підтримку різних типів і вкладених каталогів, ручне та планове оновлення, помилки, збереження попереднього результату, права редактора, XSS і SSRF.
- **Файли / Директорії:** `web/modules/custom/university_site/`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Для налаштованих типів поля списку відповідають багаторівневій структурі; посилання відкривають файли в OpenCloud.
    - Редактор обирає тип і джерело та оновлює список вручну; планове оновлення налаштовує розробник.
    - Помилка або частковий обхід не замінює останній успішний результат; редактор отримує повідомлення про помилку, сторінка залишається доступною.
    - Тести підтверджують валідацію URL, редиректів, розміру й таймаутів, санацію та права доступу.
- **Перевірка (Validation):**

    ```bash
    test_php vendor/bin/phpunit -c phpunit.xml.dist --filter OpenCloudParser
    ```

**Quality Gate Фази 3.**
1. Усі Unit/Kernel/Functional-тести `DocRedirectController`, `LegacyFallbackSubscriber`, `MediaTokenReplace` зелені; AC-06/AC-08 підтверджені `curl`.
2. Репетиція міграції на staging: AC-04 і AC-05 виконані на повному дампі, звіт IMCE закритий, у редиректах і `legacy_paths.php` лише опубліковані новини.
3. `drush config:status` чистий; модуль `redirect` не активний.

---

## Фаза 4: Автентифікація, безпека та секрети

**Скоуп.** SSO Entra ID, синхронізація ролі `administrator`, hardening `settings.php` і Nginx, CSP, каталог секретів, SOPS-файли, перший скрипт Категорії 1б — `reconcile-sops-secrets.sh`. *Поза скоупом:* фіналізація Swarm-стеку, оркестратор, CI/CD (Фаза 5); поточний staging Swarm використовується.

**Архітектурні рішення.**
- SSO: single-tenant, Authorization Code, `state` + `nonce` (+ PKCE S256, якщо дозволяє модуль із PoC 1.8); клейм `groups` — з ID token (`user_data`); прив'язка за `sub` у `authmap`; `uid=1` — лише локально.
- Секрети: єдине джерело — SOPS (`age`) файли `env.dev.enc` і `env.prod.enc`; у контейнери — лише через `/run/secrets/` із версійованими іменами `<project>_<logical_name>_v<hash16>`.
- Каталог секретів: `drupal_db_password`, `mariadb_root_password`, `drupal_db_backup_password`, `drupal_hash_salt`, `entra_client_secret` (п'ять Docker Secrets; окремого секрету для `d7_source` немає, див. 3.5); `BORG_PASSPHRASE` — поза Docker Secrets (D8).
- Скрипти Категорії 1б не використовують `source`/`.` на зовнішніх env-файлах; читання — `grep`/`cut`/`sed`/`awk` або `sops --extract`.

**Edge cases.** Користувач >200 груп (немає клейму `groups`) → ручна роль; email збігається з `uid=1` або з існуючим локальним акаунтом → заборонено авто-прив'язку; видалення користувача з адмін-групи відкликає роль при наступному вході; порожнє значення секрету / плейсхолдер `REPLACE_WITH_*` → відмова; plaintext env із правами ширшими за `owner-only` → відмова; `DEPLOY_ENVIRONMENT` ≠ `-environment` або нормалізованому `SERVER_ENV`.

### [ ] Задача 4.1: Інтеграція OIDC-модуля з Entra ID

- **Відомий дефект із P2.5.3 (2026-12-11):** попередня Entra-сесія спричинила загальну помилку Drupal; `JsonWebTokens::getRefreshToken()` повернув `null` (TypeError, рядок 173). У чистому браузері локальний вхід працював. Дослідити lifecycle сесії без refresh token, перевірити повторний вхід/вихід і застарілу сесію; не додавати `offline_access` без погодження. На час P4.1/P4.2 вимкнути тимчасовий локальний вхід. Деталі в `docs/poc/oidc.md`.

- **Ціль:** Співробітник входить через single-tenant Entra ID, а локальний вхід лишається лише для `uid=1`, самореєстрація вимкнена.
- **Залежності:** 1.8, 2.1
- **Кроки реалізації:**
    1. Налаштувати обраний у 1.8 модуль: single-tenant endpoint `https://login.microsoftonline.com/<tenant-id>/v2.0` (не `/common`), scopes `openid profile email`, без `offline_access`, `client_secret` — із `/run/secrets/entra_client_secret`; tenant ID — зі змінної `ENTRA_TENANT_ID` (через `settings.php` overrides).
    2. Прибрати локальний вхід для всіх, окрім `uid=1` (форма `/user/login` лишається для break-glass).
    3. Експортувати конфігурацію без секретів і tenant-специфічних значень.
    4. Задокументувати кроки створення застосунку в Entra (без значень) у `docs/AI_CONTEXT.md`; redirect URI — реальний домен staging.
- **Файли / Директорії:** `config/sync/openid_connect.*.yml`, `web/sites/default/settings.php`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Вхід із дозволеного tenant працює; спроба з іншого tenant відхиляється (AC-03; ручний інтеграційний тест на staging).
    - Початок OIDC-флоу веде на `login.microsoftonline.com/<ваш tenant>/` із `state`, `nonce` і PKCE-параметрами (якщо підтримує модуль).
    - У `config/sync` немає значення клієнтського секрету та значення `ENTRA_TENANT_ID` (штатні Drupal UUID дозволені). Ключ `client_secret` із `null` або порожнім рядком допустимий.
- **Перевірка (Validation):**

    ```bash
    scripts/smoke.sh config
    php -r 'require "vendor/autoload.php"; $check = function ($data) use (&$check) { foreach ($data as $key => $value) { if ($key === "client_secret" && $value !== null && $value !== "") return false; if (is_array($value) && !$check($value)) return false; } return true; }; foreach (glob("config/sync/*.yml") as $file) { if (!$check(\Symfony\Component\Yaml\Yaml::parseFile($file))) exit(1); }'
    ! grep -rqF "$ENTRA_TENANT_ID" config/sync
    R=$(curl -s -o /dev/null -w '%{redirect_url}' "${STAGING_URL:?}/openid-connect/<client_id>")
    echo "$R" | grep -q "login.microsoftonline.com/$ENTRA_TENANT_ID/" && echo "$R" | grep -q 'state=' && echo "$R" | grep -q 'nonce='
    gitleaks detect --source .
    # ручна перевірка (AC-03): повний цикл входу/виходу з тестовими обліковками на staging
    ```

### [ ] Задача 4.2: `EntraGroupSync` — роль `administrator` з ID token

- **Ціль:** Роль `administrator` видається й відкликається за членством у групі Entra; повторні входи не створюють дублів.
- **Залежності:** 4.1
- **Кроки реалізації:**
    1. Unit-тести рішення «група → ролі» і Kernel-тести (TDD): група є → роль видана; групи немає (відкликання) → роль знята; немає клейму `groups` → роль не змінюється, лише `authenticated user`; повторний вхід за тим самим `sub` не створює другого користувача; email = email `uid=1` → відмова прив'язки.
    2. Реалізувати підписник/хук: читає `groups` лише з ID token (`user_data`), порівнює з `ENTRA_ADMIN_GROUP_ID`; не звертається до `/userinfo`.
    3. Логувати зміни ролей у `dblog` без PII-деталей токена.
    4. Залишити задокументований fallback: ручне призначення в `/admin/people` при >200 груп.
- **Файли / Директорії:** `web/modules/custom/university_site/src/EventSubscriber/EntraGroupSync.php`, `tests/src/Kernel/EntraGroupSyncTest.php`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі сценарії AC-03 покриті тестами й пройдені на staging (ручний сценарій — у 5.9).
    - `uid=1` не змінюється синхронізацією.
- **Перевірка (Validation):**

    ```bash
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite unit --filter EntraGroup
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite kernel --filter EntraGroupSync
    test_php composer lint && test_php composer stan
    ```

### [ ] Задача 4.3: Hardening `settings.php` і Drupal-конфігурації

- **Ціль:** Drupal коректно працює за Traefik → Nginx, має безпечні cookies, обмежений `dblog` і прихований вивід помилок.
- **Залежності:** 1.6
- **Кроки реалізації:**
    1. `trusted_host_patterns` (з `SITE_DOMAIN`), `reverse_proxy = TRUE`, `reverse_proxy_addresses` = CIDR `INTERNAL_DRUPAL_CIDR`, `reverse_proxy_trusted_headers`.
    2. Cookies `Secure`, `HttpOnly`, `SameSite=Lax`; `error_level = hide`; `update_free_access = FALSE`; вимкнено email-сповіщення Update Manager (Q5).
    3. `dblog.settings:row_limit = 10000`; Update Manager — лише відображення.
    4. Усі значення — зі змінних середовища та `/run/secrets`, ніяких IP/доменів у коді.
    5. Ланцюжок довіри Cloudflare Tunnel → Traefik → Nginx → Drupal: у Nginx `set_real_ip_from` і в Drupal `reverse_proxy_addresses` використовують CIDR ingress і tunnel overlay; Nginx застосовує `real_ip_header X-Forwarded-For`. У `docs/RUNBOOK.md` зафіксувати вимогу до власника центрального Traefik: `forwardedHeaders.trustedIPs` для мережі `cloudflared` (без цього `X-Forwarded-Proto: https` скидається на `http` і ламає колбек Entra ID).
- **Файли / Директорії:** `web/sites/default/settings.php`, `config/sync/{dblog.settings,update.settings,system.logging}.yml`
- **Критерії прийняття (Acceptance Criteria):**
    - Запит із чужим `Host` → `400`; із `X-Forwarded-Proto: https` від довіреної адреси Drupal генерує `https://` URL.
    - `row_limit = 10000`; на production-профілі стек-трейси не показуються.
    - На staging через Cloudflare Tunnel абсолютні URL Drupal — `https://`, а клієнтський IP в логах — не адреса Traefik/cloudflared.
- **Перевірка (Validation):**

    ```bash
    # Прямий запит до Nginx, минаючи Traefik; підтвердити Drupal HTTP 400.
    test "$(swarm_exec nginx curl -s -o /dev/null -w '%{http_code}' -H 'Host: evil.example' http://127.0.0.1:8080/)" = 400
    D cget dblog.settings row_limit
    scripts/smoke.sh config
    ```

### [ ] Задача 4.4: Security-налаштування Nginx (збалансований deny-list)

- **Відкладено за рішенням власника 2026-12-10:** дослідити виключення тестових каталогів Drupal Core і contrib із production PHP та Nginx образів, зберігаючи їх у dev-образі. Перед впровадженням підтвердити відсутність runtime-регресій; до того зберігати HTTP-блокування `tests` і документувати п'ять Trivy-знахідок fixture Drupal 9.8.0 без винятків.
- **Ціль:** Nginx блокує небезпечні шляхи й не пропускає їх у fallback на D7.
- **Залежності:** 3.3
- **Кроки реалізації:**
    1. Явно дозволити `location = /robots.txt`, `/.well-known/`, `/core/assets/`, `/core/misc/`, `/core/themes/`.
    2. Заборонити (`403`/`404`): виконання `.php` скрізь, крім `index.php` (`update.php` — закритий); виконання PHP у `/sites/default/files/`; `/sites/default/files/php/`, `/vendor/`; приховані файли `/\.(?!well-known)`; `composer.json`, `composer.lock`, `web.config`, `*.yml`, `*.twig`, `*.md`, кореневі `CHANGELOG/INSTALL/README/COPYRIGHT.txt` — без блокування решти `*.txt`.
    3. Порядок `location` гарантує, що заборонені шляхи **ніколи** не доходять до fallback з 3.3 (BR-11).
    4. Заголовки: `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `frame-ancestors 'self'`; `set_real_ip_from` для CIDR `drupal-net` (значення — зі змінної).
    5. Режим `security` у `scripts/smoke.sh` (**Категорія 1а**) — негативні `curl`-тести (AC-07, AC-11); ненульовий код при першому порушенні.
- **Файли / Директорії:** `docker/nginx/templates/default.conf.template`, `scripts/smoke.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі шляхи AC-11 повертають `403`/`404`, `/robots.txt`, `/.well-known/`, `/core/assets/` — `200`/`404` без блокування; жоден заборонений шлях не дає `302` на старий домен.
    - `nginx -t` успішний.
- **Перевірка (Validation):**

    ```bash
    swarm_exec nginx nginx -t
    shellcheck scripts/smoke.sh && scripts/smoke.sh security "${SWARM_BASE_URL:?}"
    for p in /update.php /vendor/autoload.php /composer.json /core/CHANGELOG.txt /sites/default/files/php/x /sites/default/files/x.php; do c=$(curl -s -o /dev/null -w '%{http_code}' "${SWARM_BASE_URL:?}$p"); case "$c" in 403|404) ;; *) echo "FAIL $p -> $c"; exit 1;; esac; done
    ```

### [ ] Задача 4.5: CSP/CORS allowlist, Text Formats і аудит прав

- **Ціль:** CSP дозволяє лише точний домен OpenCloud; Text Formats і права ролей пройшли XSS/privilege-перевірку.
- **Залежності:** 2.1, 3.2, 4.4
- **Кроки реалізації:**
    1. CSP-заголовок (модуль CSP або Nginx): allowlist точного домену OpenCloud для `connect-src`, `frame-src`, `img-src`, `object-src` без wildcard; значення — з `OPENCLOUD_HOST`.
    2. Задокументувати вимоги до OpenCloud (`Access-Control-Allow-Origin`, `frame-ancestors` лише для домену порталу) у `docs/AI_CONTEXT.md` як зовнішню залежність.
    3. XSS-перевірка Text Formats: payload-тести в тілі новини для ролей `news_author`/`news_editor`.
    4. Аудит: жодна редакторська роль не має `administer *`; `Full HTML` — тільки `administrator`.
- **Файли / Директорії:** `docker/nginx/templates/default.conf.template` або `config/sync/csp.settings.yml`, `docs/AI_CONTEXT.md`, `tests/src/Kernel/TextFormatXssTest.php`
- **Критерії прийняття (Acceptance Criteria):**
    - `curl -I` містить CSP без `*` і з точним доменом OpenCloud; XSS-payload очищується.
    - Аудит прав підтверджений Kernel-тестом.
- **Перевірка (Validation):**

    ```bash
    curl -sI "${SWARM_BASE_URL:?}/" | grep -i 'content-security-policy'
    ! curl -sI "${SWARM_BASE_URL:?}/" | grep -i 'content-security-policy' | grep -F '*'
    test_php vendor/bin/phpunit -c phpunit.xml.dist --testsuite kernel --filter TextFormatXss
    ```

### [ ] Задача 4.6: Каталог секретів, `.sops.yaml`, `env.*.enc`, `verify-env.sh`

- **Ціль:** Конфігурація й секрети зберігаються в Git лише як SOPS-файли з валідованим набором ключів.
- **Залежності:** 1.1
- **Кроки реалізації:**
    1. Описати каталог у `docs/AI_CONTEXT.md` і `.env.example`: нечутливі змінні (`DEPLOY_ENVIRONMENT`, `STACK_NAME`, `SITE_DOMAIN`, `OLD_SITE_DOMAIN`, `OPENCLOUD_HOST`, `ENTRA_TENANT_ID`, `ENTRA_ADMIN_GROUP_ID`, `INTERNAL_DRUPAL_CIDR`, `PROXY_NET_CIDR`, `IMAGE_PHP`, `IMAGE_NGINX`) і секретні (п'ять Docker Secrets зі spec §6.2 без `d7_source_db_password` + `BORG_PASSPHRASE`).
    2. `.sops.yaml` (`age`-одержувачі: ключ розробників і ключ CI `SOPS_AGE_KEY`); створити `env.dev.enc`, `env.prod.enc` із плейсхолдерами `REPLACE_WITH_*`.
    3. Скрипт `scripts/verify-env.sh` (**Категорія 1а, виняток — спеціалізований**): перевіряє наявність усіх обов'язкових ключів, відсутність порожніх значень і `REPLACE_WITH_*`, збіг `DEPLOY_ENVIRONMENT` з аргументом; значення секретів не друкує.
    4. Ключ `age` у Git не потрапляє (`.gitignore`, `gitleaks`).
- **Файли / Директорії:** `.sops.yaml`, `env.dev.enc`, `env.prod.enc`, `.env.example`, `scripts/verify-env.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `sops -d env.dev.enc` працює з ключем розробника; `verify-env.sh` падає на плейсхолдері й на відсутньому ключі з зрозумілим повідомленням.
    - Повторний запуск → той самий результат (ідемпотентність).
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/verify-env.sh
    sops -d env.dev.enc >/dev/null && echo decrypt-ok
    scripts/verify-env.sh --env-file env.dev.enc --environment development; echo "exit=$? (очікується != 0 доки є REPLACE_WITH_*)"
    gitleaks detect --source .
    ```

### [ ] Задача 4.7: `reconcile-sops-secrets.sh` — іммутабельні версійовані Docker Secrets

- **Ціль:** Скрипт Категорії 1б матеріалізує секрети в Swarm і записує файл мапінгу виключно з іменами секретів.
- **Залежності:** 4.6
- **Кроки реалізації:**
    1. Параметри: `--env-file` (SOPS-файл **або** підготовлений plaintext із правами `mode & 077 == 0`), `--environment`, `--mapping-file`, `--apply`, `--approval-context` (обов'язковий для `production` + `--apply`). Без `--apply` — dry-run: показує, що було б створено.
    2. Валідація: `DEPLOY_ENVIRONMENT` = `--environment` = нормалізованому `SERVER_ENV` хоста; відхилення порожніх значень і `REPLACE_WITH_*`; обробляються лише ключі з каталогу (4.6) — `BORG_PASSPHRASE` ігнорується.
    3. Витяг секретів поштучно (`sops --extract` або безпечний `awk`; **без** `source`/`.`) у тимчасовий каталог у `/dev/shm/...` (`chmod 700`, файли `chmod 400`), гарантоване очищення через `trap … EXIT`.
    4. Ім'я `<project>_<logical_name>_v<hash16>` (SHA-256, 16 символів); `docker secret inspect` → створити, лише якщо немає; мапінг (`DRUPAL_DB_PASSWORD_SECRET_NAME=…` тощо) пишеться через `mktemp` + `cmp -s` + атомарний `mv`, без жодних значень.
    5. Переконатись (тестом), що значення не потрапляють у stdout/stderr, `ps` і мапінг.
- **Файли / Директорії:** `scripts/reconcile-sops-secrets.sh`, `docs/scripts_runbook.md` (dry-run, ручний запуск, тест у `/dev/shm`)
- **Критерії прийняття (Acceptance Criteria):**
    - Два запуски `--apply` поспіль → `exit 0`, новий секрет не створюється, мапінг не змінюється.
    - Негативні сценарії → ненульовий код і повідомлення: відсутній env-файл; `REPLACE_WITH_*`; `DEPLOY_ENVIRONMENT` ≠ `SERVER_ENV`; plaintext із правами ширшими за owner-only; `production --apply` без `--approval-context`.
    - Зміна значення одного секрету створює новий `_v<hash16>`; старий лишається до ручного прибирання.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/reconcile-sops-secrets.sh
    scripts/reconcile-sops-secrets.sh --env-file env.dev.enc --environment development --mapping-file /tmp/map.env          # dry-run
    scripts/reconcile-sops-secrets.sh --env-file env.dev.enc --environment development --mapping-file /tmp/map.env --apply
    scripts/reconcile-sops-secrets.sh --env-file env.dev.enc --environment development --mapping-file /tmp/map.env --apply  # 2-й раз -> exit 0
    # sentinel-тест: у тестовий plaintext-env (/dev/shm, chmod 600) вписано унікальне значення; воно не має з'явитись ніде, крім самого секрету
    SENTINEL="SENTINEL_$(openssl rand -hex 8)"   # підставляється в /dev/shm/sentinel.env
    ! { scripts/reconcile-sops-secrets.sh --env-file /dev/shm/sentinel.env --environment development --mapping-file /tmp/map.env --apply 2>&1; cat /tmp/map.env; ps -eo args; docker secret inspect $(docker secret ls -q); } | grep -qF "$SENTINEL"
    docker secret ls --format '{{.Name}}' | grep -qE '_v[0-9a-f]{16}$'
    chmod 644 /dev/shm/plain.env; scripts/reconcile-sops-secrets.sh --env-file /dev/shm/plain.env --environment development --mapping-file /tmp/m.env; test $? -ne 0
    ```

**Quality Gate Фази 4.**
1. AC-03 підтверджено автотестами (`EntraGroupSync`) і ручним сценарієм на локальному Entra-застосунку; `uid=1` ізольований.
2. `scripts/smoke.sh security` проходить: заборонені шляхи → `403`/`404` і не йдуть у fallback; CSP без wildcard.
3. `reconcile-sops-secrets.sh` ідемпотентний, негативні сценарії відпрацьовані, `gitleaks` чистий, значень секретів немає в Git, мапінгу й логах.

---

## Фаза 5: Пакування, Swarm-стек, deploy-скрипти та CI/CD

**Скоуп.** Staging уже працює вручну (1.7) — ця фаза перетворює ручний деплой на відтворювану автоматизацію: production-образи за digest, фінальний стек-файл, скрипти Категорій 1а/1б, оркестратор `deploy_swarm`, 10-кроковий реліз зі станом і відкатом, staging-drill і підключення до спільного CI/CD (останнє в цій фазі). *Поза скоупом:* бекапи, навантажувальний тест, cut-over.

**Архітектурні рішення.**
- Образи імутабельні: код — в образі, `validate_timestamps=0`; пара `drupal-php:<release>` + `drupal-nginx:<release>` збирається з одного коміту. Конфіг Nginx — шаблон образу з `environment:` (без хостового рендера); `legacy_paths.php` — у томі (D14), не в образі.
- Порядок `deploy_swarm` (суворий): **flock** (єдиний власник — оркестратор, на весь прогін) → Категорія 1а (`preflight-checks.sh`) → Категорія 1б (`init-volumes.sh`) → Secrets Reconciliation (`reconcile-sops-secrets.sh … --apply` → `--mapping-file`) → `docker stack config --compose-file docker-stack.yml` (allowlisted env-змінні) → фінальна верифікація політик (`verify-policies.sh`) → `scripts/release-drupal.sh` (усередині — `docker stack deploy`, D4).
- Мережі, потрібні стеку, готуються автоматично під час деплою: Swarm створює внутрішню мережу стеку, а bootstrap ідемпотентно створює відсутню виділену ingress overlay (`drupal-net` в обох середовищах), перевіряє параметри наявної мережі та завершується з помилкою при несумісності. Спільні мережі Traefik і Cloudflare мають власника; не змінювати їх і не підключати Traefik автоматично без узгодженого механізму. Перехід на нову ingress-мережу потребує узгодженого підключення Traefik і перевірки маршруту.
- `release-drupal.sh` і `rollback-drupal.sh` самі не беруть блокування, якщо його вже тримає оркестратор (`DEPLOY_LOCK_HELD=1`); при ручному запуску беруть той самий lock — конкуренції двох незалежних блокувань немає.
- Стан релізу (D11): `/srv/drupal/releases/<stack>/<release>.stack.yml` (образи за digest, імена версійованих секретів, без значень) + `<release>.state` (`STATUS=started|deployed|failed|rolled_back`, `PREV_RELEASE`, `DB_DUMP`, `UPDATEDB_RAN`, `STACK_SHA256`) + файл `CURRENT`; усе пишеться через `.tmp` + `mv`. Окремої БД для керування релізами немає.
- Єдиний механізм відкату — скриптовий: у стеку `update_config.failure_action: pause` (Swarm не відкочує сервіси сам), відкат пари `nginx` + `php` + БД веде лише `rollback-drupal.sh`.
- Заморозка запису на час міграції схеми — прапорець Nginx `/srv/drupal/run/maintenance` (повертає `503` усім, крім `/healthz` і loopback), Drupal maintenance mode — другий шар: він не зупиняє привілейованих користувачів.
- Cloudflare Tunnel (D10): на Traefik немає TLS-міток; `503`-перевірка ходить напряму на Nginx/Traefik; вимоги до Cloudflare й `trustedIPs` перевіряються в 5.9.

**Edge cases.** Перший деплой на порожню ноду (немає стеку, немає схеми БД → гілка «first install» без maintenance/дампу, `cron` стартує з 0 реплік і масштабується після `drush deploy`, інакше `unhealthy` до 15 хв); паралельний запуск; відсутній тег одного з двох образів; мало місця на диску; збій на будь-якому кроці 2–10 (повний відкат); повторний запуск того самого релізу (пропуск лише при `STATUS=deployed` і тому ж `STACK_SHA256`, інакше — перевірка стану або `--force`); зміна секрету чи стек-файлу без зміни тегу; `docker stack config` змінює/нормалізує стек-файл (контролює `verify-policies.sh`); `SERVER_ENV` ≠ `ENVIRONMENT_NAME`; користувач `backup` відсутній у вже ініціалізованій БД.

### [ ] Задача 5.1: Production-таргети Dockerfile (non-root, імутабельність, digest)

- **Ціль:** Production-образи працюють під непривілейованим користувачем, містять лише потрібне, проходять скан Trivy і розгортаються за digest.
- **Залежності:** 4.4
- **Кроки реалізації:**
    1. Production-таргети `php` і `nginx`: `composer install --no-dev --optimize-autoloader`; без `scripts/dev/`, `loadtest/`, тестів і `.git` (копіюються лише явні каталоги); **без** `legacy_paths.php` (він у приватному томі).
    2. `php` і `cron` працюють під UID/GID `www-data`; `nginx` — `nginxinc/nginx-unprivileged` (порт 8080, UID не 0).
    3. OPcache: `validate_timestamps=0`, `jit=disable`, `jit_buffer_size=0`; `memory_limit=384M` (CLI `-1`).
    4. Збірка пари з одного коміту з однаковим тегом `<release>`; для релізу теги резолвляться в digest (`image@sha256:…`) і саме digest іде в `<release>.stack.yml` (5.6).
- **Файли / Директорії:** `Dockerfile`, `docker/php/php.ini`, `docker/nginx/*`
- **Критерії прийняття (Acceptance Criteria):**
    - UID процесів `php` і `nginx` не дорівнює 0; Trivy без high/critical.
    - `opcache.validate_timestamps=0` у production-образі; у production-образі немає dev-залежностей, `scripts/dev/` і `legacy_paths.php`.
- **Перевірка (Validation):**

    ```bash
    hadolint Dockerfile
    docker build --target php -t drupal-php:test . && docker build --target nginx -t drupal-nginx:test .
    test "$(docker run --rm drupal-php:test id -u)" != 0 && test "$(docker run --rm drupal-nginx:test id -u)" != 0
    test "$(docker run --rm drupal-php:test php -r 'echo ini_get("opcache.validate_timestamps");')" = 0
    ! docker run --rm drupal-php:test sh -c 'test -e scripts/dev || test -x vendor/bin/phpunit || test -e /var/www/private/legacy_paths.php'
    docker run --rm --add-host php:127.0.0.1 -e NGINX_ENVSUBST_FILTER='^NGX_' -e NGX_OLD_SITE_DOMAIN=old.example.org -e NGX_PROXY_CIDR=10.0.0.0/8 -e NGX_OPENCLOUD_HOST=cloud.example.org drupal-nginx:test nginx -t
    trivy image --severity HIGH,CRITICAL --exit-code 1 drupal-php:test drupal-nginx:test
    ```

### [ ] Задача 5.2: `docker-stack.yml` за контрактом spec §6.3 (Cloudflare-aware, `pause`)

- **Ціль:** Один стек-файл описує 4 сервіси з усіма обмеженнями, мережами, томами, секретами й Traefik-мітками без TLS.
- **Залежності:** 5.1, 1.7
- **Кроки реалізації:**
    1. Уточнити чернетку з 1.7: `nginx`, `php`, `mariadb`, `cron` по 1 репліці; placement `node.labels.drupal == primary`; ліміти пам'яті (`mariadb` 2,5G, `php` 2,5G, `cron` 512M, `nginx` 256M); логи `json-file` `10m × 5`; `restart_policy: condition any, delay 5s`; `update_config: parallelism 1, order stop-first, failure_action: pause, delay 10s, monitor 30s` (**не** `rollback`, D11).
    2. Healthchecks за spec; виділена ingress overlay (`drupal-net` в обох середовищах, `external: true`, лише `nginx` і Traefik) та внутрішня мережа застосунку (без `internal: true`); `mariadb`, `php` і `cron` поза ingress і без опублікованих портів MariaDB/PHP.
    3. Bind mounts: `/srv/drupal/data/{mariadb,public,private}`, `/srv/drupal/run` → `/etc/nginx/flags` (**read-only**, лише для `nginx`), `/srv/drupal/migration/{source,reports}`, `/srv/drupal/backups/{db,borg}`.
    4. Secrets `external: true` з іменами зі змінних `DRUPAL_DB_PASSWORD_SECRET_NAME`, `MARIADB_ROOT_PASSWORD_SECRET_NAME`, `DRUPAL_DB_BACKUP_PASSWORD_SECRET_NAME`, `DRUPAL_HASH_SALT_SECRET_NAME`, `ENTRA_CLIENT_SECRET_SECRET_NAME` і `target` = логічне ім'я (`/run/secrets/<logical_name>`).
    5. Traefik-мітки на `nginx`: `Host` із `SITE_DOMAIN`, entrypoint `web`, **без** `tls` і `certresolver` (TLS завершується на Cloudflare, D10); `NGX_*` — у `environment:` (`nginx`).
    6. Образи — `${IMAGE_PHP}`, `${IMAGE_NGINX}` (`image@sha256` із 5.6); MariaDB 11.4 LTS — обов'язковий `${MARIADB_IMAGE}` за погодженим digest, без mutable default; звичайний Drupal deploy не оновлює БД; кількість реплік `cron` — `${CRON_REPLICAS:-1}` (first install ставить 0).
- **Файли / Директорії:** `docker-stack.yml`, `.env.example`
- **Критерії прийняття (Acceptance Criteria):**
    - `docker stack config --compose-file docker-stack.yml` проходить; `yamllint` чистий.
    - У відрендереному файлі: `failure_action: pause`, немає `tls`/`certresolver`, немає опублікованих портів `mariadb`/`php`, немає значень секретів.
- **Перевірка (Validation):**

    ```bash
    yamllint docker-stack.yml
    # Попередньо завантажити лише дозволені змінні маніфесту без source.
    R=$(docker stack config --compose-file docker-stack.yml) || exit 1
    echo "$R" | grep -q 'failure_action: pause'
    ! echo "$R" | grep -Eqi 'certresolver|\.tls'
    ! echo "$R" | grep -E 'published' | grep -Ev '^\s*#'
    ```

### [ ] Задача 5.3: Скрипти Категорії 1а — preflight і верифікація політик

- **Ціль:** Перевірки до роботи із секретами та після reconcile блокують небезпечний деплой.
- **Залежності:** 5.2
- **Кроки реалізації:**
    1. `scripts/preflight-checks.sh` (**1а**): лише **передумови** — мітка ноди `drupal=primary`; існування й можливість запису в `/srv/drupal` (самі підкаталоги створює `init-volumes.sh`); вільне місце на диску (поріг у змінній); доступність Swarm і перевірка сумісності наявної ingress overlay; відсутність цієї мережі допускається до bootstrap; нормалізований `SERVER_ENV` = `ENVIRONMENT_NAME`; наявність обох тегів образів у реєстрі. **Не** читає секрети, **без** блоку SOPS.
    2. `scripts/verify-policies.sh` (**1а**, post-reconcile): на відрендереному стеку — `mariadb`/`php` без `ports`, секрети лише `external` і лише імена з мапінгу, `drupal_internal` не `internal`, `failure_action: pause`, немає TLS-міток, ліміти пам'яті задані, PHP/Nginx мають узгоджену пару тегів/digest, MariaDB — окремий погоджений 11.4 digest (на звичайному релізі збігається з чинним); а також існування й права каталогів, створених `init-volumes.sh`. Значення секретів не читає.
    3. Негативні сценарії для обох; розділи в `docs/scripts_runbook.md`.
- **Файли / Директорії:** `scripts/preflight-checks.sh`, `scripts/verify-policies.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Обидва скрипти: `set -euo pipefail`, `shellcheck` чисто, повторний запуск → `exit 0`.
    - Порушення (опублікований порт `mariadb`, різні теги, немає мітки ноди, відсутній каталог після `init-volumes`) → `exit != 0` із зрозумілим повідомленням; у коді немає `sops`/читання секретів.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/preflight-checks.sh scripts/verify-policies.sh
    ! grep -nE 'sops|/dev/shm|\.enc' scripts/preflight-checks.sh scripts/verify-policies.sh
    scripts/preflight-checks.sh --environment development && scripts/preflight-checks.sh --environment development
    SERVER_ENV=production scripts/preflight-checks.sh --environment development; test $? -ne 0
    ```

### [ ] Задача 5.4: `init-volumes.sh` (Категорія 1б)

- **Ціль:** Каталоги даних, прапорців і релізів готуються ідемпотентно перед деплоєм; рендера конфігів немає (Nginx-конфіг рендерить сам образ).
- **Залежності:** 5.2
- **Кроки реалізації:**
    1. `scripts/init-volumes.sh` (**1б**): `mkdir -p` для `/srv/drupal/{data/{mariadb,public,private},run,migration/{source,reports},backups/{db,borg},releases}`, власник/права (`www-data`, `mariadb`-UID, `private/` поза webroot), `migration/source` — read-only; ідемпотентно створює відсутню виділену ingress overlay, перевіряє її driver/scope і не змінює несумісну наявну мережу; параметри читає з `$ORCHESTRATOR_ENV_FILE` через `grep`/`cut`, без `source`.
    2. Негативні сценарії: відсутній env-файл, відсутня змінна → `exit != 0`.
    3. Розділ у `docs/scripts_runbook.md`.
- **Файли / Директорії:** `scripts/init-volumes.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Два запуски поспіль → `exit 0`, права й вміст не змінюються.
    - У коді немає `source`/`.` на env-файлах.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/init-volumes.sh
    ! grep -nE '^\s*(source|\.)\s+.*(env|ENV)' scripts/init-volumes.sh
    ORCHESTRATOR_ENV_FILE=/dev/shm/drupal.env scripts/init-volumes.sh && ORCHESTRATOR_ENV_FILE=/dev/shm/drupal.env scripts/init-volumes.sh
    ORCHESTRATOR_ENV_FILE=/nonexistent scripts/init-volumes.sh; test $? -ne 0
    ```

### [ ] Задача 5.5: `rollback-drupal.sh` — узгоджений відкат за станом релізу

- **Ціль:** Одна команда повертає попередній зафіксований реліз: пару образів за digest, стек, імена секретів і (за потреби) БД; знімає заморозку.
- **Залежності:** 5.2, 5.4
- **Кроки реалізації:**
    1. `scripts/rollback-drupal.sh` (**1б**, значень секретів не читає): параметри `--stack`, `--environment`, `--dry-run`; lock бере, лише якщо `DEPLOY_LOCK_HELD` не заданий.
    2. Читає `CURRENT` і `<release>.state`; бере `PREV_RELEASE` і його `<release>.stack.yml` (образи за digest, імена версійованих секретів — старі версії лишаються в Swarm, бо reconcile їх не видаляє) і виконує `docker stack deploy` цього файлу.
    3. Відновлює `DB_DUMP` (точний шлях зі state) у `mariadb` лише якщо `UPDATEDB_RAN=1`.
    4. Очікує `healthy`, масштабує `cron`, знімає maintenance-прапорець і Drupal maintenance mode, виконує `smoke.sh public`; пише `STATUS=rolled_back`.
    5. **Файли тут не відновлюються** (реліз їх не змінює; змішувати передрелізний дамп із довільним Borg-архівом небезпечно) — це окрема контрольована операція `restore.sh` (6.4).
    6. Відмова з `exit != 0` і повідомленням, якщо немає state/`PREV_RELEASE` (напр. збій першого деплою — залишити заморозку й вивести інструкцію).
- **Файли / Директорії:** `scripts/rollback-drupal.sh`, `docs/scripts_runbook.md`, `docs/RUNBOOK.md` (розділ «Відкат»)
- **Критерії прийняття (Acceptance Criteria):**
    - Відкат повертає обидва образи одночасно (digest попереднього релізу) і ті самі імена секретів.
    - Без state-файлу → `exit != 0`; повторний запуск після успіху → `exit 0` без змін.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/rollback-drupal.sh
    scripts/rollback-drupal.sh --stack drupal --environment development --dry-run
    mv /srv/drupal/releases/drupal/CURRENT /tmp/CURRENT.bak; scripts/rollback-drupal.sh --stack drupal --environment development; rc=$?; mv /tmp/CURRENT.bak /srv/drupal/releases/drupal/CURRENT; test $rc -ne 0
    ```

### [ ] Задача 5.6: `release-drupal.sh` — 10-кроковий деплой зі станом релізу (R3)

- **Ціль:** Послідовний деплой пари образів із повною заморозкою, дампом БД, `drush deploy`, smoke і автоматичним відкатом при збої на будь-якому кроці.
- **Залежності:** 5.3, 5.5
- **Кроки реалізації:**
    1. `scripts/release-drupal.sh` (**1б**, значень секретів не читає; паролі БД — лише всередині контейнера `mariadb` через `--defaults-extra-file` у tmpfs, не в аргументах): lock — як у 5.5. Крок 0: перевірка тегів/digest, місця на диску, відсутності іншого деплою; обчислення `STACK_SHA256` відрендереного стеку; **якщо** для цього `<release>` є `STATUS=deployed` і той самий хеш (і немає `--force`) → `exit 0`; інакше деплой (зміна секрету чи стеку без зміни тегу не пропускається).
    2. Кроки spec §6.3: (1) запис `STATUS=started`; (2) maintenance-прапорець Nginx **і** Drupal maintenance mode; (3) `cron` scale=0; (4) ідемпотентне створення користувача `backup` (`CREATE USER IF NOT EXISTS` + `GRANT` лише на БД Drupal) і `mariadb-dump --single-transaction --quick` у `/srv/drupal/backups/db/pre_release_<ts>.sql.gz` (`.tmp` → `gzip -t` → `mv`; шлях у `DB_DUMP`); (5) збереження `<release>.stack.yml` (digest + імена секретів) і `docker stack deploy`; перед `drush` — `UPDATEDB_RAN=1`; (6) очікування `healthy` `nginx` і `php`; `UpdateStatus.State=paused` у Swarm = збій; (7) `drush deploy`; (8) `smoke.sh maintenance` напряму на Nginx; (9) `cron` scale=1 і очікування `healthy`; (10) зняття прапорця/maintenance mode і `smoke.sh public`.
    3. Гілка «first install» (стеку немає): пропускає кроки 2–4 (нічого заморожувати/дампити), деплоїть із `CRON_REPLICAS=0`, виконує `drush site:install --existing-config` (або альтернативу з 1.6) + `drush deploy`, лише потім `cron` scale=1 і відкриття трафіку.
    4. `trap` на помилку **будь-якого** кроку 2–10 (включно з незапуском `cron` і невдалим public smoke) повертає заморозку й викликає `rollback-drupal.sh` (під тим самим lock); успіх → `STATUS=deployed`, оновлення `CURRENT`.
    5. Відомий ліміт MVP: правки редакторів у вікні після відкриття трафіку при відкаті втрачаються (відкат повертає передрелізний дамп).
- **Файли / Директорії:** `scripts/release-drupal.sh`, `docs/scripts_runbook.md`, `docs/RUNBOOK.md` (розділ «Деплой»)
- **Критерії прийняття (Acceptance Criteria):**
    - Паралельний запуск → другий відхиляється; відсутній тег одного образу → `exit != 0` до будь-яких змін.
    - Штучний збій на кроці 7, 9 або 10 → автоматичний повний відкат; сайт знову `200`; `STATUS=rolled_back`.
    - Повторний запуск того самого релізу з `STATUS=deployed` і тим самим хешем → `exit 0` без простою; зміна секрету/стеку без зміни тегу → деплой виконується.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/release-drupal.sh
    ! grep -nE 'sops|source |-p"' scripts/release-drupal.sh
    scripts/release-drupal.sh --stack drupal --release "$REL" --environment development --dry-run
    (scripts/release-drupal.sh --stack drupal --release "$REL" --environment development &) ; sleep 1; scripts/release-drupal.sh --stack drupal --release "$REL" --environment development; test $? -ne 0
    grep -q '^STATUS=deployed' "/srv/drupal/releases/drupal/$REL.state"
    ```

### [ ] Задача 5.7: Оркестратор `deploy-orchestrator-swarm.sh` (єдиний власник блокування)

- **Ціль:** Єдина точка входу для shared workflow виконує `deploy_swarm` у суворому порядку під одним lock.
- **Залежності:** 4.7, 5.3, 5.4, 5.6
- **Кроки реалізації:**
    1. Отримує `ORCHESTRATOR_ENV_FILE`, `ENVIRONMENT_NAME` (`development` | `production`), `ORCHESTRATOR_MODE=swarm`, `STACK_NAME`; відмовляється працювати за іншого `ORCHESTRATOR_MODE`.
    2. Бере `flock` на `/var/lock/drupal-deploy-<stack>.lock` на весь прогін (охоплює reconcile секретів, `init-volumes`, release і rollback), виставляє `DEPLOY_LOCK_HELD=1` для дочірніх скриптів.
    3. Порядок `deploy_swarm`: 1а (`preflight-checks.sh`) → 1б (`init-volumes.sh`, з bootstrap ingress-мережі) → `reconcile-sops-secrets.sh … --apply --mapping-file …` → `docker stack config --compose-file docker-stack.yml` (allowlisted env-змінні) → `verify-policies.sh` → `release-drupal.sh`; до релізу перевірити доступність Traefik у цій мережі.
    4. Для рендерингу передавати лише дозволені змінні маніфесту та імена секретів із перевірених даних/мапінгу, без `source` і без значень секретів; перевірити й передати в release той самий відрендерений файл, уникнути повторної інтерполяції (перевірити екранування долара та digest на 5.2). Зупинка на першому ненульовому коді; для `production` передає `--approval-context` у reconcile. Сам не читає значень секретів і не використовує `source` на env-файлі.
- **Файли / Директорії:** `scripts/deploy-orchestrator-swarm.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Порядок кроків підтверджений логом; збій 1а не запускає `init-volumes`/reconcile; другий паралельний прогін відхиляється одразу.
    - Невідповідність `ENVIRONMENT_NAME`/`SERVER_ENV` або відсутня змінна → `exit != 0` із повідомленням.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/deploy-orchestrator-swarm.sh
    rc=0; ORCHESTRATOR_MODE=compose scripts/deploy-orchestrator-swarm.sh || rc=$?
    test "$rc" -ne 0
    ORCHESTRATOR_ENV_FILE=/dev/shm/drupal.env ENVIRONMENT_NAME=development ORCHESTRATOR_MODE=swarm STACK_NAME=drupal scripts/deploy-orchestrator-swarm.sh --dry-run
    ```

### [ ] Задача 5.8: `smoke.sh` — режими `maintenance` і `public` (Категорія 1а)

- **Ціль:** Єдина post-deploy перевірка стану релізу у двох режимах без залежності від edge-кешу Cloudflare.
- **Залежності:** 3.1, 4.4, 2.6
- **Кроки реалізації:**
    1. Режим `maintenance`: **напряму на Nginx** (через погоджений не-loopback ingress із коректним `Host`, не через зовнішній домен Cloudflare; loopback лише для контрольних запитів, які мають обходити прапорець): `/` → `503` для анонімів, `/healthz` → `200`, `drush status`, режим `config`.
    2. Режим `public`: ті самі локальні шляхи після відкриття трафіку — AC-06, AC-07, AC-08 (`/doc/{mid}` → `302` + `no-store`), AC-11 (режими `security`, `seo`); опційний `--external-url` додатково перевіряє AC-02 (HTTPS `200` через Cloudflare).
    3. Ненульовий код і зрозумілий текст за першої невдалої перевірки; режими `config`, `seo`, `security` (2.6, 3.1, 4.4) викликаються як функції того ж скрипта.
- **Файли / Директорії:** `scripts/smoke.sh`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Обидва режими проходять на справному стеку; зламаний Nginx-фільтр (відкритий `/vendor/`) → `exit != 0`.
    - `maintenance` не залежить від зовнішнього домену (працює при вимкненому Cloudflare); повторний запуск → той самий результат.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/smoke.sh
    scripts/smoke.sh public --base-url "${SWARM_BASE_URL:?}" --external-url "${STAGING_URL:?}"
    test ! -e /srv/drupal/run/maintenance || exit 1
    test ! -e /srv/drupal/run/maintenance || exit 1
    touch /srv/drupal/run/maintenance || exit 1
    rc=0; scripts/smoke.sh maintenance --base-url "${SWARM_BASE_URL:?}" || rc=$?
    rm -f /srv/drupal/run/maintenance || exit 1
    test "$rc" -eq 0
    ```

### [ ] Задача 5.9: Staging: перехід на автоматизацію та drill (AC-01, AC-02, AC-09)

- **Ціль:** Ручний staging із 1.7 переведено на оркестратор і версійовані секрети; деплой, відкат, блокування й Cloudflare-налаштування відпрацьовані на реальному Swarm.
- **Залежності:** 5.7, 5.8
- **Кроки реалізації:**
    1. Підготувати host: `SERVER_ENV=dev` у `/etc/environment`, age-ключ хоста; запустити оркестратор вручну (без CI) із plaintext-env у `/dev/shm` (права `600`); тимчасові ручні секрети з 1.7 замінити версійованими `_v<hash16>` і видалити; зафіксувати час початку деплою, час переходу кожного з 4 сервісів у `healthy` і тривалість до готовності всіх сервісів; для `cron` окремо зафіксувати час його ввімкнення після `drush deploy`. Зіставити виміри з AC-01 і зберегти докази: це відкладена перевірка з 1.7, а не доказ часу первинного запуску.
    2. Drill: другий реліз зі зміною схеми (`updatedb`); паралельний запуск (відхилення lock); штучні збої на кроках 7, 9, 10 → автовідкат; ручний `rollback-drupal.sh`; ротація секрету (новий `_v<hash16>` → реліз виконується навіть за тим самим тегом образу); повторний реліз без змін → `exit 0`.
    3. Перевірити зовнішні вимоги: `forwardedHeaders.trustedIPs` для `cloudflared` (Entra-колбек працює, `https` в абсолютних URL), у Cloudflare для хоста — без «Cache Everything», Rocket Loader і Always Online вимкнені, Bypass Cache для `SESS*`/`SSESS*`; `503` у режимі `maintenance` перевіряється напряму на Nginx.
    4. Ручний сценарій SSO (AC-03): адмін-група → `administrator`, вилучення → відкликання; чужий tenant → відмова.
    5. Скан портів ззовні: `mariadb` і `php` недоступні.
    6. Зафіксувати результати й виміри в `docs/RUNBOOK.md` і Додатку A.
- **Файли / Директорії:** `docs/RUNBOOK.md`, `docs/ROADMAP.md` (Додаток A)
- **Критерії прийняття (Acceptance Criteria):**
    - AC-01: усі 4 сервіси `healthy` ≤ 3 хв (з урахуванням `cron` після `drush deploy`); AC-02: HTTPS `200`, `trusted_host_patterns` і `reverse_proxy_addresses` працюють; AC-09: деплой/відкат/блокування пройдені, включно зі збоєм на кроках 9–10.
    - AC-03 пройдено вручну; порти `3306`/`9000` недоступні ззовні; налаштування Cloudflare зафіксовані.
- **Перевірка (Validation):**

    ```bash
    docker stack ps drupal --no-trunc --filter desired-state=running
    test "$(curl -s -o /dev/null -w '%{http_code}' "${STAGING_URL:?}/")" = 200
    ! nc -zv -w3 <staging-host> 3306 && ! nc -zv -w3 <staging-host> 9000
    scripts/smoke.sh public --base-url "${SWARM_BASE_URL:?}" --external-url "${STAGING_URL:?}"
    grep -q '^STATUS=deployed' "/srv/drupal/releases/drupal/$(cat /srv/drupal/releases/drupal/CURRENT).state"
    ```

### [ ] Задача 5.10: Підключення до `shared-ci-cd-swarm.yml` (`.github/workflows/main.yml`)

- **Ціль:** Репозиторій підключається до централізованого reusable workflow; `development` деплоїться з гілки `dev`, `production` готовий, але активується в 6.10.
- **Залежності:** 5.9
- **Кроки реалізації:**
    1. Тригери: `push` і `pull_request` у `dev` та `main`, `release` (published); `paths-ignore`: `**.md`, `.env.example`, `.gitignore`, `docs/**`.
    2. Джоба `deploy-change-check`: `git diff` → `deploy_allowed=true`, якщо змінено файли, що впливають на рантайм/інфраструктуру (`Dockerfile`, `docker/**`, `docker-stack.yml`, `composer.*`, `config/sync/**`, `web/**`, `env.*.enc`, `scripts/deploy-*`, `scripts/*reconcile*`, `scripts/release-*`, `scripts/rollback-*`, `scripts/preflight-*`, `scripts/verify-*`, `scripts/init-volumes.sh`, `scripts/smoke.sh`); ігнорує автономні скрипти й словники (`backup.sh`, `restore.sh`, `dev-init.sh`, `scripts/dev/**`, `loadtest/**`).
    3. `deploy-dev` (`environment_name: development`): `push` у `dev` або зворотний PR `main → dev`, за `deploy_allowed == 'true'`.
    4. `deploy-prod` (`environment_name: production`): на PR/`push` у `main` — лише перевірки й збірка (`deploy: false`); фактичний деплой — тільки на `release` з тегом `v*` та `deploy_allowed == 'true'`.
    5. `with`: `orchestration_script_path: 'scripts/deploy-orchestrator-swarm.sh'`, `docker_image_name`, `build_and_push_docker: true`. `secrets`: `TS_OAUTH_CLIENT_ID`, `TS_OAUTH_SECRET`, `SERVER_HOST`, `SERVER_USER`, `SERVER_SSH_KEY`, `SERVER_SSH_PORT`, `SSH_HOST_KEY_PUB`, `DEPLOY_PROJECT_DIR`, `SOPS_AGE_KEY`.
    6. CI-етап перевірок: `composer validate/audit`, `phpcs`, `phpstan`, `phpunit` (`unit`+`kernel`; `functional` — за можливості в runner), `hadolint`, `yamllint`, `shellcheck`, `gitleaks`, `nginx -t` (з `--add-host`), `trivy`.
    7. `concurrency` на середовище; секрети environment `development` наповнити, `production` — залишити порожніми до 6.10. Окремий `workflow_dispatch` не додається.
- **Файли / Директорії:** `.github/workflows/main.yml`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Push у `dev` зі змінами `Dockerfile` → деплой на `drupal`; зміна лише `README.md` → деплой не запускається.
    - PR/push у `main` → перевірки й збірка без деплою; без релізу `v*` прод-деплою немає.
    - `yamllint` чистий; у workflow немає значень секретів.
- **Перевірка (Validation):**

    ```bash
    yamllint .github/workflows/main.yml
    grep -q 'shared-ci-cd-swarm.yml@main' .github/workflows/main.yml && grep -q 'orchestration_script_path' .github/workflows/main.yml && grep -q 'deploy_allowed' .github/workflows/main.yml
    ! grep -q 'workflow_dispatch' .github/workflows/main.yml
    git push origin HEAD:dev && gh run watch "$(gh run list --workflow main.yml --branch dev --limit 1 --json databaseId -q '.[0].databaseId')" --exit-status
    ```

**Quality Gate Фази 5.**
1. Оркестратор розгортає стек на staging: усі 4 сервіси `healthy` ≤ 3 хв, `https://…/` → `200` через Cloudflare Tunnel (AC-01, AC-02); `trustedIPs` і налаштування Cloudflare перевірені.
2. Деплой, паралельне блокування (єдиний lock) і узгоджений відкат за станом релізу — включно зі збоєм на кроках 9–10 — пройдені на staging (AC-09); скрипти 1а/1б відповідають правилам (немає SOPS у 1а, немає `source` у 1б).
3. Workflow на `dev` деплоїть `development` через shared workflow; прод-деплой без релізу `v*` неможливий.

---

## Фаза 6: Надійність та експлуатація (Ops Baseline), приймання, cut-over

**Скоуп.** Структуроване логування, перевірка healthchecks і `cron`, бекапи й відновлення (Категорія 2), навантажувальний тест, доступність і SEO-приймання, консервація `old.site.edu.ua`, production bring-up, фінальні Runbook-и, cut-over і прибирання міграційного коду. *Поза скоупом:* Valkey/Redis, HA, CDN, WAF, REST/JSON:API (spec Out of Scope).

**Архітектурні рішення.**
- Скрипти Категорії 2 запускаються поза CI (host cron / вручну); середовище — `resolve_environment()`: аргумент `$1` → нормалізований `$SERVER_ENV` → `exit 1`; `development` ↔ `env.dev.enc`, `production` ↔ `env.prod.enc`.
- SOPS розшифровується лише в RAM: `mktemp /dev/shm/env-XXXXXX`, `chmod 600`, далі дозволено `set -a; source "${ENV_TMP}"; set +a`; знищення — `trap '_cleanup_env_tmp' EXIT` (`shred -u`, fallback `rm -f`).
- Бекап: `mariadb-dump` лише БД Drupal (без `d7_source`) від read-only користувача `backup` через `docker exec`, потім Borg (`7/4/6`), зовнішній pull робить університет.
- Cut-over — одноразовий; після нього міграційні модулі прибираються двома релізами (спершу деінсталяція при наявному коді, потім видалення коду й Composer-залежностей), а `d7_source` видаляється ручною командою після періоду стабілізації. Окремих скриптів міграції немає — лише команди в `docs/MIGRATION.md`.

**Edge cases.** `d7_source` не має потрапляти в бекап; Borg-репозиторій заблокований або passphrase невірний; диск ≥ 80%; `/tmp/cron_ok` застарів; відновлення на ноді з іншим UID томів; заморозка D7 довша за 30 хв; DNS-кеш при перемиканні; редирект-петлі між новим і старим доменом; зміни в D7 після freeze.

### [ ] Задача 6.1: Структуроване логування

- **Ціль:** Логи всіх сервісів читаються з `docker service logs`, мають ротацію `10m × 5`, а помилки не розкривають стек-трейсів.
- **Залежності:** 5.9
- **Кроки реалізації:**
    1. Nginx: JSON access-лог (час, `request_id`, метод, шлях без query-токенів, статус, час відповіді, upstream-статус) у stdout; error-лог у stderr.
    2. PHP-FPM: access/slow-лог у stderr (`catch_workers_output = yes`); на production `error_level = hide`.
    3. Перевірити ротацію (`max-size 10m`, `max-file 5`) для всіх 4 сервісів і ліміт `dblog` (`row_limit 10000`).
    4. Описати, де й як читати логи, у `docs/RUNBOOK.md`.
- **Файли / Директорії:** `docker/nginx/nginx.conf`, `docker/php/www.conf`, `docker-stack.yml`, `docs/RUNBOOK.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Кожен запит дає один валідний JSON-рядок; `jq` парсить усі рядки.
    - Усі 4 сервіси мають `json-file`, `10m × 5`; у відповідях 5xx немає стек-трейсів.
- **Перевірка (Validation):**

    ```bash
    docker service logs drupal_nginx --tail 20 --raw | jq -e . >/dev/null
    for s in nginx php mariadb cron; do docker service inspect drupal_$s --format '{{.Spec.TaskTemplate.LogDriver.Options}}'; done
    D cget dblog.settings row_limit
    ```

### [ ] Задача 6.2: Перевірка healthchecks і `cron` (AC-12)

- **Ціль:** Підтверджено, що кожен healthcheck реально виявляє несправність, а `cron` працює під `www-data` кожні ~15 хв.
- **Залежності:** 6.1
- **Кроки реалізації:**
    1. `docker exec … id` для `php` і `cron` → UID `www-data`.
    2. Drills: зупинити цикл `cron` (застарілий `/tmp/cron_ok` > 40 хв — прискорено зменшенням порога в тестовому прогоні) → `unhealthy`; зламати `php-fpm` → перезапуск Swarm; `nginx` → `/healthz` недоступний → `unhealthy`.
    3. Підготувати чекліст зовнішнього моніторингу для університету (`/healthz`, `/`, диск ≥ 80%, повторні рестарти, застарілий `cron`) і додати в `docs/RUNBOOK.md` `[ASSUMPTION]`.
- **Файли / Директорії:** `docs/RUNBOOK.md`
- **Критерії прийняття (Acceptance Criteria):**
    - `cron` виконується від `www-data` кожні ~15 хв; `/tmp/cron_ok` ≤ 40 хв; `dblog` ≤ `row_limit`.
    - Усі три drills дають очікувану реакцію, результати зафіксовані.
- **Перевірка (Validation):**

    ```bash
    swarm_exec cron id
    swarm_exec cron sh -c 'find /tmp/cron_ok -mmin -40 | grep -q .'
    docker stack ps drupal --format '{{.Name}} {{.CurrentState}}'
    D sql:query "SELECT COUNT(*) FROM watchdog"
    ```

### [ ] Задача 6.3: `backup.sh` (Категорія 2): дамп БД + BorgBackup

- **Ціль:** Щоденний бекап створює консистентний дамп БД Drupal і шифрований дедуплікований архів із політикою ротації.
- **Залежності:** 5.9
- **Кроки реалізації:**
    1. `scripts/backup.sh [development|production]`: `resolve_environment()`; розшифровка `env.<env>.enc` у `/dev/shm` (`mktemp`, `chmod 600`) → `set -a; source; set +a`; `trap '_cleanup_env_tmp' EXIT` (`shred -u`/`rm -f`).
    2. `docker exec` у `mariadb`: `mariadb-dump --single-transaction --quick <drupal_db_name>` від користувача `backup` (пароль читається всередині контейнера з `/run/secrets/drupal_db_backup_password`, не в аргументах, а через `--defaults-extra-file` у tmpfs контейнера); лише БД Drupal, `d7_source` виключена; вихід — через `.tmp` → `gzip -t` → `mv` у `/srv/drupal/backups/db/daily_<ts>.sql.gz`.
    3. `borg create` (дамп, `/srv/drupal/data/public/`, `/srv/drupal/data/private/`) у `/srv/drupal/backups/borg/` з `BORG_PASSPHRASE` із розшифрованого env; `borg prune` `7 daily / 4 weekly / 6 monthly`; `flock` проти паралельного запуску.
    4. Локальні дампи старші за 3 доби прибираються `[ASSUMPTION]`; повідомлення про помилки — зрозумілі; ненульовий код на будь-якій помилці.
    5. Інструкція про host cron (щодня в нічне вікно) і зовнішній pull — у `docs/scripts_runbook.md` і `docs/RUNBOOK.md`.
    6. Блок `env-contract` (`resolve_environment()`, розшифровка в `/dev/shm`, `trap`) оформити рядками `# BEGIN env-contract … # END env-contract`; pre-commit-хук порівнює блок у `backup.sh` і `restore.sh` на ідентичність (замість спільної бібліотеки, D13).
- **Файли / Директорії:** `scripts/backup.sh`, `.pre-commit-config.yaml`, `docs/scripts_runbook.md`, `docs/RUNBOOK.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Дамп не містить `d7_source`; архів у Borg містить дамп + `public/` + `private/` (разом із `legacy_paths.php`).
    - Користувач `backup` має лише `SELECT, LOCK TABLES, SHOW VIEW, TRIGGER` на БД Drupal.
    - Повторний запуск → `exit 0`, нові архіви, ретенція дотримується; без аргументу й без `SERVER_ENV` → `exit 1`; тимчасовий файл у `/dev/shm` знищено після виходу.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/backup.sh
    scripts/backup.sh development && scripts/backup.sh development
    env -u SERVER_ENV scripts/backup.sh; test $? -eq 1
    ! zcat /srv/drupal/backups/db/daily_*.sql.gz | grep -q 'd7_source'
    ! ls /dev/shm/env-* 2>/dev/null | grep -q .
    borg list /srv/drupal/backups/borg/ && borg info /srv/drupal/backups/borg/
    ! M 'MYSQL_PWD="$(cat /run/secrets/mariadb_root_password)" mariadb -uroot -N -e "SHOW GRANTS FOR backup@\"%\""' | grep -qE 'INSERT|UPDATE|DELETE|DROP|ALTER\'
    ```

### [ ] Задача 6.4: `restore.sh` і повне відновлення на чистій ноді (AC-10)

- **Ціль:** Із віддаленого бекапу сайт відновлюється на чистій ноді в межах RTO ≤ 4 год.
- **Залежності:** 6.3
- **Кроки реалізації:**
    1. `scripts/restore.sh [env] --archive <name> [--apply]` (**Категорія 2**, ті самі правила `resolve_environment()` і `/dev/shm`): за замовчуванням dry-run (що буде відновлено); `--apply` — `borg extract` → відновлення БД у `mariadb` та файлів у `data/{public,private}`; захист від перезапису без явного підтвердження. БД і файли відновлюються окремою контрольованою операцією (`--db-only`, `--files-only`); якщо вибрано різні архіви або їхні часові мітки розходяться, скрипт відмовляє без `--force` (дамп БД і Borg-архів файлів мають бути з одного моменту часу).
    2. Описати процедуру «чиста нода»: Swarm init, мітка, `drupal-net`, отримання Borg-репозиторію з віддаленого сховища (pull), запуск оркестратора з релізом, `restore.sh --apply`, `drush cache:rebuild`, smoke.
    3. Провести drill на реально чистій ноді/VM із віддаленої копії; зафіксувати час (RTO) і кроки.
    4. Квартальний регламент повторення — у `docs/RUNBOOK.md`.
- **Файли / Директорії:** `scripts/restore.sh`, `docs/RUNBOOK.md`, `docs/scripts_runbook.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Повне відновлення з віддаленого бекапу на чистій ноді успішне; `scripts/smoke.sh public` проходить; виміряний час ≤ 4 год.
    - Dry-run нічого не змінює; повторний `--apply` → `exit 0`.
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/restore.sh
    scripts/restore.sh development --archive <name>             # dry-run
    scripts/restore.sh development --archive <name> --apply
    diff <(sed -n '/BEGIN env-contract/,/END env-contract/p' scripts/backup.sh) <(sed -n '/BEGIN env-contract/,/END env-contract/p' scripts/restore.sh)
    scripts/smoke.sh public --base-url "${SWARM_BASE_URL:?}" --external-url "${STAGING_URL:?}"
    D sql:query "SELECT COUNT(*) FROM node_field_data"
    ```

### [ ] Задача 6.5: Навантажувальний тест і тюнінг пам'яті (AC-13, R4)

- **Ціль:** Підтверджено, що стек витримує профіль Q4 без OOM та `5xx`; параметри PHP-FPM відкориговано за виміряним RSS.
- **Залежності:** 5.9, 3.11
- **Кроки реалізації:**
    1. Імпортувати повний обсяг контенту на staging (міграція із 3.11) для реалістичності.
    2. Сценарій (`k6`, лише test-tool, див. D6): 200 паралельних віртуальних користувачів із паузами між діями, ~95% анонімного трафіку, мікс `/`, `/news`, сторінки новин, `/doc/{mid}`, `sitemap.xml`; тривалість піку й паузи визначити під час підготовки тесту; перед вимірюванням прогріти кеш.
    3. Під час тесту знімати `docker stats` і RSS процесів PHP-FPM; перевірити `dmesg` на OOM-killer.
    4. За середнього RSS > 150 МБ знизити `pm.max_children` до 8–10; оновити `docker/php/www.conf` і `docs/AI_CONTEXT.md`.
    5. Критерії TTFB: кеш p95 < 500 мс, без кешу < 1,5 с, адмінка < 3 с.
- **Файли / Директорії:** `loadtest/profile.js` (test-only, поза образами), `docker/php/www.conf`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - 0 `5xx`, 0 OOM; TTFB у межах SLA; RSS і підібране `max_children` задокументовані.
    - `loadtest/` не потрапляє в production-образи.
- **Перевірка (Validation):**

    ```bash
    k6 run loadtest/profile.js --summary-export=/tmp/k6.json && jq '.metrics.http_req_failed, .metrics.http_req_waiting' /tmp/k6.json
    php_id=$(swarm_id php) && nginx_id=$(swarm_id nginx) && mariadb_id=$(swarm_id mariadb) && cron_id=$(swarm_id cron) || exit 1
    docker stats --no-stream "$php_id" "$nginx_id" "$mariadb_id" "$cron_id"
    dmesg | grep -i 'out of memory' | wc -l
    swarm_exec php sh -c 'ps -o rss= -C php-fpm | awk "{s+=\$1;n++} END{print s/n/1024\" MB avg\"}"'
    ```

### [ ] Задача 6.6: Доступність, мобільність і SEO-приймання (AC-14 SEO, AC-15)

- **Ціль:** Три базові шаблони проходять WCAG 2.1 AA, а редакційний чекліст підтверджує сценарії редактора.
- **Залежності:** 3.1, 2.5.1, 5.9
- **Кроки реалізації:**
    1. Одноразовий запуск `npx lighthouse` і `npx @axe-core/cli` (test-tools, D6; без Lighthouse CI і конфігів) на 3 URL: головна, новина, сторінка Canvas; мобільний профіль.
    2. Усунути критичні й серйозні порушення (теми/шаблони — через Git і `config:export`).
    3. Ручний редакційний чекліст: публікація новини, створення сторінки Canvas, вставка `cloud_document`; виконує редактор.
    4. SEO-перевірка на staging: `scripts/smoke.sh seo` + `hreflang`, `canonical`, `sitemap.xml`, `DC.*`, JSON-LD.
- **Файли / Директорії:** `config/sync/`, `web/themes/custom/` (за потреби), `docs/ROADMAP.md` (Додаток A)
- **Критерії прийняття (Acceptance Criteria):**
    - 0 критичних/серйозних порушень `axe` на 3 шаблонах; Lighthouse accessibility ≥ 90.
    - Чекліст редактора пройдено без допомоги розробника.
- **Перевірка (Validation):**

    ```bash
    for u in "${STAGING_URL:?}/" "${NEWS_URL:?}" "${CANVAS_URL:?}"; do npx lighthouse "$u" --only-categories=accessibility --output=json --quiet --chrome-flags="--headless" | jq -e '.categories.accessibility.score >= 0.9' >/dev/null || exit 1; done
    npx @axe-core/cli "${STAGING_URL:?}/" "${NEWS_URL:?}" "${CANVAS_URL:?}" --exit
    scripts/smoke.sh seo "${STAGING_URL:?}"
    ```

### [ ] Задача 6.7: Консервація `old.site.edu.ua` (read-only + 301)

- **Ціль:** Старий сайт D7 працює лише на читання, не індексується й віддає `301` для мігрованих опублікованих новин без циклів.
- **Залежності:** 3.10, 2.6
- **Кроки реалізації:**
    1. Nginx `map`-include із 301-мапою генерує команда `university-migrate:export-redirects` (3.10); окремого скрипта-генератора немає, файл копіюється на сервер старого сайту.
    2. Конфіг старого сайту (шаблон у `docs/RUNBOOK.md`, веб-сервер — nginx `[ASSUMPTION]`): лише `GET`/`HEAD`, блокування логіну й адмінки, `X-Robots-Tag: noindex, follow`, `robots.txt` без `Disallow: /`, 301 за мапою (лише `status = 1`).
    3. Режим `old-site` у `scripts/smoke.sh` (**1а**): `POST` → `405`/`403`; `/user/login`, `/admin` заблоковані; заголовок `X-Robots-Tag`; `robots.txt`; вибірка редиректів `old → new` завершується `200` за ≤ 2 переходи без петель.
    4. Застосувати на погодженому pre-production середовищі старого сайту (окремий від нового Drupal D7 endpoint; не створювати нову копію без дозволу); активація на реальному домені — у 6.10.
- **Файли / Директорії:** `scripts/smoke.sh`, `docs/RUNBOOK.md`, `docs/scripts_runbook.md`, `migration/reports/`
- **Критерії прийняття (Acceptance Criteria):**
    - AC-14 (консервація) і AC-05 (відсутність loops) підтверджені режимом `old-site`; у мапі немає знятих із публікації новин.
    - Повторне застосування мапи не змінює файл (порівняння перед заміною).
- **Перевірка (Validation):**

    ```bash
    shellcheck scripts/smoke.sh
    scripts/smoke.sh old-site https://old-stg.site.edu.ua
    curl -sIL --max-redirs 3 https://old-stg.site.edu.ua/node/123 | grep -q '^HTTP/.* 200'
    ! grep -q 'status=0' /srv/drupal/migration/reports/redirects.csv
    ```

### [ ] Задача 6.8: Production bring-up

- **Ціль:** Production-стек `drupal` розгорнуто на порожньому контенті тим самим оркестратором; публічного трафіку ще немає.
- **Залежності:** 6.4, 6.5
- **Кроки реалізації:**
    1. Підготувати prod-ноду (як 5.9, `SERVER_ENV=production`), заповнити `env.prod.enc` реальними значеннями (жодних `REPLACE_WITH_*`), `verify-env.sh` чистий.
    2. Тег релізу `v0.x` → ручний запуск оркестратора з `--approval-context` (CI-деплой `production` ще не активований).
    3. Перевірки AC-01, AC-02, AC-09 на production; break-glass `drush uli` для `uid=1` перевірений.
    4. Налаштувати host cron для `backup.sh`; перший бекап і перевірка Borg.
    5. Cloudflare для production-хоста: без «Cache Everything», Rocket Loader і Always Online вимкнені, Bypass Cache для `SESS*`/`SSESS*`; центральний Traefik має `forwardedHeaders.trustedIPs` для `cloudflared`; у Cloudflare Tunnel production-маршрут ще не перемкнено на публічний домен (це 6.10).
- **Файли / Директорії:** `env.prod.enc`, `docs/RUNBOOK.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Усі 4 сервіси `healthy` ≤ 3 хв, HTTPS `200`, `mariadb`/`php` недоступні ззовні.
    - Перший бекап створено; `uid=1` може відновити доступ через `drush uli`.
    - Налаштування Cloudflare/Traefik задокументовані в `RUNBOOK.md`; Entra-колбек на production-хості працює через `https`.
- **Перевірка (Validation):**

    ```bash
    scripts/verify-env.sh --env-file env.prod.enc --environment production
    docker stack ps drupal
    scripts/smoke.sh public --base-url https://prod-preview.site.edu.ua
    scripts/backup.sh production && borg list /srv/drupal/backups/borg/
    ```

### [ ] Задача 6.9: Фінальні Runbook-и та матриця приймання «до cut-over»

- **Ціль:** Документація експлуатації завершена, усі AC із етапом «до cut-over» підтверджені й зафіксовані в Додатку A; AC із етапом «після cut-over» чекають на 6.10.
- **Залежності:** 6.1–6.8
- **Кроки реалізації:**
    1. Завершити `docs/RUNBOOK.md`: 10-кроковий деплой зі станом релізу, узгоджений відкат, restore на чистій ноді, ротація секретів SOPS/Swarm, cut-over, break-glass `drush uli`, моніторинг, Cloudflare/Traefik-вимоги, квартальний restore-drill.
    2. Завершити `docs/scripts_runbook.md`: для кожного скрипта 1а/1б/2 — бізнес-логіка та точні команди ручного запуску, зокрема dry-run `reconcile-sops-secrets.sh` без `--apply` і тест у `/dev/shm`.
    3. Пройти AC із етапом «до cut-over» на staging/production, заповнити колонку «Статус» у Додатку A (дата, виконавець, посилання на доказ). AC-04, AC-05, AC-06, AC-14 мають попередню перевірку на staging, але остаточно закриваються на production у 6.10.
    4. Оновити `docs/AI_CONTEXT.md` (стан перед cut-over).
- **Файли / Директорії:** `docs/RUNBOOK.md`, `docs/scripts_runbook.md`, `docs/ROADMAP.md`, `docs/AI_CONTEXT.md`
- **Критерії прийняття (Acceptance Criteria):**
    - Кожен скрипт у `scripts/` має розділ у `docs/scripts_runbook.md`; жоден AC із етапом «до cut-over» не має статусу «не перевірено».
    - Нова людина відтворює деплой і відкат лише за `RUNBOOK.md`.
- **Перевірка (Validation):**

    ```bash
    rc=0; for f in scripts/*.sh; do grep -q "$(basename "$f")" docs/scripts_runbook.md || { echo "MISSING: $f"; rc=1; }; done; test $rc -eq 0
    ! grep -E '^\| AC-.*\| до cut-over \| не перевірено \|' docs/ROADMAP.md
    shellcheck scripts/*.sh && yamllint . && gitleaks detect --source .
    ```

### [ ] Задача 6.10: Cut-over і активація production CI/CD

- **Ціль:** Трафік перемкнуто на новий портал із дельта-міграцією, `old.site.edu.ua` переведено в read-only, прод-деплой через CI активовано.
- **Залежності:** 6.7, 6.8, 6.9
- **Кроки реалізації:**
    1. Повний запуск міграції на production (за `docs/MIGRATION.md`); перевірка AC-04/AC-05; генерація `legacy_paths.php` у приватний том (без релізу образу) і `docker kill -s USR2` для перевіреного контейнера `drupal_php` (ID через `swarm_id php`).
    2. Заморозка контенту D7 (15–30 хв), дельта-запуск (`high_water_property: changed`), перевірка лічильників, повторний експорт редиректів і `legacy_paths.php` (лише `status = 1`) + `USR2` — без перезбірки образів.
    3. Застосувати конфіг `old.site.edu.ua` (6.7) із 301-мапою; `smoke.sh old-site` на реальному домені.
    4. Перемкнути DNS/Traefik на новий портал; публічний smoke; план відкату cut-over (повернення DNS) підготований заздалегідь.
    5. Наповнити секрети GitHub Environment `production` (`TS_OAUTH_*`, `SERVER_*`, `SSH_HOST_KEY_PUB`, `DEPLOY_PROJECT_DIR`, `SOPS_AGE_KEY`); перший релізний тег `v1.0.0` → деплой через `deploy-prod`.
- **Файли / Директорії:** `docs/MIGRATION.md`, `docs/RUNBOOK.md`, `.github/workflows/main.yml`
- **Критерії прийняття (Acceptance Criteria):**
    - AC-04, AC-05, AC-06, AC-14 підтверджені на production, рядки «після cut-over» у Додатку A закрито; зміни в D7 після freeze відсутні.
    - Реліз `v1.0.0` розгорнуто через CI з `production`; без тегу `v*` прод-деплою немає.
- **Перевірка (Validation):**

    ```bash
    D migrate:status
    scripts/smoke.sh old-site https://old.site.edu.ua
    scripts/smoke.sh public --base-url https://site.edu.ua
    gh run list --workflow main.yml --limit 3
    ```

### [ ] Задача 6.11: Прибирання міграційного коду та `d7_source` (два релізи)

- **Ціль:** Після cut-over міграційні компоненти прибрані у правильному порядку: деінсталяція при наявному коді → видалення коду → видалення схеми.
- **Залежності:** 6.10 (+ узгоджений період стабілізації)
- **Кроки реалізації:**
    1. Перед змінами: `scripts/backup.sh production`; архівувати `migration/reports/` і потрібні звіти/мапи в бекап.
    2. **Реліз A:** `drush pmu` тимчасових модулів (`university_migrate`, `migrate_plus`, `migrate_tools`, `migrate_upgrade`, `migrate_drupal`, `migrate`), поки їхній код ще в образі; `drush config:export` без них; `config:status` чистий; деплой через CI; перевірити, що таблиці `migrate_*` прибрані.
    3. **Реліз B:** видалити `web/modules/custom/university_migrate/` і Composer-залежності (`migrate_plus`, `migrate_tools`, `migrate_upgrade`; модулі ядра лишаються в ядрі, лише деінстальовані), прибрати підключення `d7_source` із `settings.php`; деплой.
    4. Після періоду стабілізації — ручна команда з `docs/MIGRATION.md`: `DROP DATABASE IF EXISTS d7_source` і відкликання `GRANT` (пароль не в аргументах); прибрати файли D7 з `/srv/drupal/migration/source` за узгодженням.
    5. Оновити `docs/AI_CONTEXT.md` і `docs/ROADMAP.md`.
- **Файли / Директорії:** `composer.json`, `web/modules/custom/university_migrate/` (видалення), `web/sites/default/settings.php`, `docs/*`
- **Критерії прийняття (Acceptance Criteria):**
    - Реліз A проходить без помилок config import/bootstrap; реліз B не містить міграційного коду.
    - `composer.json` не містить `migrate_*`; `d7_source` відсутня в MariaDB; бекап після прибирання проходить.
- **Перевірка (Validation):**

    ```bash
    ! D pm:list --status=enabled --format=list | grep -Eq '^(migrate|migrate_plus|migrate_tools|migrate_upgrade|migrate_drupal|university_migrate)$'
    ! grep -Eq 'migrate_(plus|tools|upgrade)|university_migrate' composer.json
    test ! -d web/modules/custom/university_migrate
    ! M 'MYSQL_PWD="$(cat /run/secrets/mariadb_root_password)" mariadb -uroot -N -e "SHOW DATABASES"' | grep -qx d7_source
    scripts/backup.sh production
    ```

**Quality Gate Фази 6.**
1. Бекап (БД + Borg) і повне відновлення на чистій ноді з віддаленої копії пройдені **до** cut-over (AC-10); навантажувальний тест без OOM/5xx (AC-13).
2. Усі AC із етапом «до cut-over» мають статус «пройдено» в Додатку A, решту закрито в 6.10; `RUNBOOK.md` і `scripts_runbook.md` повні.
3. Cut-over виконано, `old.site.edu.ua` у read-only з 301-мапою, міграційні модулі деінстальовані й видалені (два релізи), `d7_source` видалена, прод-деплой працює через тег `v*`.

---

## Додаток A. Трасування AC → задачі

Колонка «Етап» показує, коли AC закривається остаточно: «до cut-over» — у задачі 6.9, «після cut-over» — на production у 6.10 (для них у 6.9 фіксується лише попередня перевірка на staging). Колонку «Статус» заповнює відповідна задача (формат: `пройдено · дата · виконавець · посилання на доказ`).

| AC | Що перевіряється | Задачі | Етап | Статус |
| ----- | ----- | ----- | ----- | ----- |
| AC-01 | Розгортання з нуля, 4 сервіси `healthy` ≤ 3 хв | 1.5 (локально), 1.7, 5.9, 6.8 | до cut-over | не перевірено |
| AC-02 | HTTPS `200` через Cloudflare Tunnel, `trusted_host_patterns`, `reverse_proxy_addresses`, `trustedIPs`, `mariadb`/`php` закриті | 4.3, 5.9, 6.8 | до cut-over | не перевірено |
| AC-03 | SSO: tenant, група → `administrator`, відкликання, `authmap`, `uid=1` | 1.8, 4.1, 4.2, 5.9 | до cut-over | не перевірено |
| AC-04 | Міграція: ідемпотентність, лічильники, `created`/`changed`, 0 битих посилань, IMCE | 3.6–3.9, 3.11, 6.10 | після cut-over | не перевірено |
| AC-05 | Пасивний артефакт 301 (лише `status = 1`), відсутність колізій і loops | 3.10, 3.11, 6.7, 6.10 | після cut-over | не перевірено |
| AC-06 | 404-fallback, нормалізація, `no-store`, пріоритет підписника, `legacy_paths.php` у томі | 3.4, 5.8, 6.10 | після cut-over | не перевірено |
| AC-07 | `302` для відсутніх старих файлів, `styles/css/js` на льоту, PHP у `files/` заблоковано | 3.3, 4.4, 5.8 | до cut-over | не перевірено |
| AC-08 | `/doc/{mid}`: `302`, `no-store`, `404`/`403`, валідація URL | 2.3, 3.2, 5.8 | до cut-over | не перевірено |
| AC-09 | 10-кроковий деплой зі станом релізу, єдиний lock, `drush deploy`, відкат (включно з кроками 9–10) | 5.5, 5.6, 5.7, 5.9, 6.8 | до cut-over | не перевірено |
| AC-10 | Бекап + Borg + pull, повне відновлення на чистій ноді до production | 6.3, 6.4 | до cut-over | не перевірено |
| AC-11 | Негативні security-тести, XSS, `composer audit`, Trivy, Gitleaks | 4.4, 4.5, 5.1, 5.8 | до cut-over | не перевірено |
| AC-12 | `cron` під `www-data`, `/tmp/cron_ok`, `dblog` ліміт | 4.3, 6.2 | до cut-over | не перевірено |
| AC-13 | Навантажувальний тест без OOM/5xx, RSS PHP-FPM | 6.5 | до cut-over | не перевірено |
| AC-14 | `uk`/`en`, `canonical`, `hreflang`, `sitemap.xml`, `DC.*`, JSON-LD; консервація `old.site.edu.ua` | 2.5.1, 2.5.3, 2.5.4, 3.1, 6.6, 6.7, 6.10 | після cut-over | не перевірено |
| AC-15 | Адаптивність і WCAG 2.1 AA (Lighthouse/axe), редакційний чекліст | 2.5.4, 6.6 | до cut-over | не перевірено |

## Додаток B. Що варто закрити на першому `/grill-with-docs`

1. **Q1–Q6** зі spec §0.1 — підтверджено 01.12.2026; конкретні структури списків OpenCloud і параметри навантажувального тесту уточнюються під час реалізації.
2. **D6** — затвердити `k6`, Lighthouse CI і `axe-core` як тестові інструменти поза збіркою.
3. **D4/D8** — підтвердити розподіл між оркестратором і `release-drupal.sh` та зберігання `BORG_PASSPHRASE` у SOPS-файлі; мапінг `development` = `drupal` підтверджено в Q3.
4. Імена ролей редактора/модератора/автора, назва certresolver Traefik, веб-сервер `old.site.edu.ua`, формат флагів скриптів (`--long-option`).
5. Порядок видачі ключа `age` (розробники, CI, хост) і власник процесу ротації.
6. **Cloudflare/Traefik (D10):** хто налаштовує `forwardedHeaders.trustedIPs` для `cloudflared`, правила зони Cloudflare (кеш, Rocket Loader, Always Online, Bypass для `SESS*`/`SSESS*`) і хто відповідає за HSTS.
7. **Реєстр образів** і назва `docker_image_name` для shared workflow `[ASSUMPTION]`; політика зберігання старих `_v<hash16>` секретів і старих `<release>.stack.yml`.
8. **Спільний helper для скриптів (D13):** чи дозволяє централізований стандарт `scripts/lib/common.sh`; якщо так — виносити після третього повторення однакової security-логіки.

---

## Додаток C. Spec delta (для оновлення специфікації до v1.2)

Рішення цього плану, що відрізняються від `system_specification_drupal_11_v1_1.md`. Поки специфікацію не оновлено, діє цей список.

| # | Розділ spec | Зміна |
| ----- | ----- | ----- |
| 1 | §6.3 (Traefik/TLS) | Трафік іде через Cloudflare Tunnel; на Traefik немає `tls`/`certresolver`/Let's Encrypt; HSTS і TLS — на Cloudflare; вимога `forwardedHeaders.trustedIPs` для `cloudflared`; налаштування зони Cloudflare (D10) |
| 2 | §6.3 (`update_config`) | `failure_action: pause` замість `rollback`; єдиний відкат — скриптовий на рівні релізу |
| 3 | §6.3 (10-кроковий деплой) | Стан релізу в `/srv/drupal/releases/<stack>/` (digest образів, імена секретів, шлях до дампу, статус, хеш стеку); заморозка Nginx-прапорцем + Drupal maintenance mode; автовідкат кроків 2–10; ідемпотентність за станом і хешем; файловий restore окремо від відкату |
| 4 | F5 / Nginx | Політика кешування статики замість безумовного `expires max`; конфіг — шаблон образу `nginx-unprivileged` (порт 8080), без хостового рендера |
| 5 | F4 / BR-03 | `legacy_paths.php` у `/srv/drupal/data/private/`, а не в образі; `USR2` після оновлення; артефакти редиректів — лише `status = 1` |
| 6 | §6.2 (секрети) | П'ять Docker Secrets (без `d7_source_db_password`); `d7_source` читає користувач `drupal` через `SELECT`; імена `<project>_<logical_name>_v<hash16>` |
| 7 | §4.2 / §6.3 (MariaDB) | Явне створення користувача `backup` (init-скрипт для порожнього datadir + ідемпотентний крок релізу) |
| 8 | Phase 0 / Phase 7 | Staging bring-up — наприкінці Фази 1 (ручний), автоматизація — Фаза 5; видалення міграційних модулів — два релізи (деінсталяція → видалення коду) |
| 9 | §0.3 (інструменти) | Тестові `k6`, `lighthouse`, `axe-core` (через `npx`, поза збіркою образів) `[потребує затвердження]` |
| 10 | Тестування | Піраміда `unit`/`kernel`/`functional`; TDD — для кастомної бізнес-логіки; решта — acceptance-перевірки й drills |
| 11 | Скрипти | 12 скриптів замість 21; один `scripts/smoke.sh`; одноразові міграційні дії — команди в `docs/MIGRATION.md` |

---

## Додаток D. Журнал змін v1.0 → v1.1

Точковий перелік змін (без повного переписування). Задачі, не згадані тут, не змінювалися, окрім перенумерації посилань.

**Раунд 1 (Cloudflare, KISS, технічні пастки, Walking Skeleton)**
- **Новий D10, задачі 1.7 (нова), 4.3, 5.2, 5.8, 5.9, 6.8:** Cloudflare Tunnel — без TLS-міток Traefik, перевірка `trustedIPs`, `503` напряму на Nginx, налаштування Cloudflare.
- **1.4, 3.3, 5.1, 5.4:** шаблони `/etc/nginx/templates` замість `render-configs.sh` і `entrypoint.sh`; `nginx-unprivileged`; `nginx -t` з `--add-host php:127.0.0.1` (виправлено помилку v1.0).
- **5.2, 5.5, 5.6:** `failure_action: pause`, єдиний механізм відкату.
- **3.4, 3.10, 5.1, 6.10:** `legacy_paths.php` у приватному томі; `USR2` через `validate_timestamps=0` (уточнення до пропозиції).
- **1.5, 5.6, 6.3:** створення користувача `backup`.
- **1.5, 1.6, 5.6:** `cron` не стартує до інсталяції Drupal (профіль / `replicas: 0`).
- **1.6:** перевірка `site:install --existing-config` із чистої БД.
- **5.6, 3.10:** ідемпотентність за станом і хешем стеку; редиректи лише зі `status = 1`.
- **D13, 2.6, 3.1, 4.4, 5.8, 6.7:** єдиний `smoke.sh`; **3.5, 6.11:** одноразові міграційні дії — команди в `MIGRATION.md`, секрет `d7_source_db_password` прибрано; **6.6:** `npx lighthouse` без Lighthouse CI; 21 → 12 скриптів.
- **D9:** `docs/scripts_runbook.md` лишається окремим файлом (вимога стандарту).
- **D1, 1.7/1.8, 3.11, 4.1:** справжній Walking Skeleton; PoC OIDC і міграційна репетиція на staging.

**Раунд 2 (відкат, стан релізу, тести, кеш, Validation)**
- **D11, 5.5, 5.6, 5.7:** єдиний власник `flock` — оркестратор (`DEPLOY_LOCK_HELD`); каталог релізів зі state і `stack.yml` за digest; автовідкат кроків 2–10; повторний запуск лише за підтвердженим `deployed`; файли з rollback прибрано (окремий `restore.sh`, 6.4).
- **3.3, 5.6:** maintenance-прапорець Nginx як повна заморозка (Drupal maintenance mode — другий шар).
- **6.11:** два релізи: `pmu` → видалення коду → ручний `DROP DATABASE`.
- **DoD, 1.3, 2.3, 3.2, 3.4, 3.7, 4.2, D12:** піраміда тестів `unit`/`kernel`/`functional`; нове формулювання про TDD.
- **3.3:** політика кешування статики (замість `expires max`).
- **Виправлення Validation:** 1.2, 1.3, 1.4 (цикл розширень, dev-залежності `php-dev`), 1.5 (`cron` окремо), 2.2 (бандли Media), 2.4 (без `.dockerignore`), 2.6 (`drush cim`), 3.6, 3.10 (інваріант замість формули, без `|| true`), 3.12 (без `|| echo`), 4.1 (tenant ID замість «усіх UUID», перевірка OIDC-редиректу), 4.7 (sentinel-тест), 5.1 (`id -u != 0`), 5.3 (preflight лише передумови), 5.10 (без `workflow_dispatch`), 6.3/6.11 (паролі БД не в аргументах), 6.9 (`exit` при відсутній документації; AC «до»/«після» cut-over), а також заміна `echo "exit=$?"` на явні перевірки коду.
- **D13, 6.3, 6.4:** `scripts/lib/common.sh` не створюється (стандарт вимагає самодостатніх скриптів); ідентичність блоку `env-contract` контролює pre-commit.
- **Додатки A–D:** оновлено трасування AC (колонка «Етап»), питання для `/grill-with-docs`, додано Spec delta і цей журнал.

