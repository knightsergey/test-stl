# AGENTS.md

## Проект

Небольшая внутренняя система учёта сборных грузоперевозок и счетов клиентам.

Компания возит сборные грузы: в одном рейсе грузы разных клиентов. Стоимость рейса делится между клиентами пропорционально весу груза. Раз в месяц бухгалтер формирует черновики счетов, проверяет, отправляет клиентам и выгружает в 1С.

Стек: PHP 8.2+ без фреймворка, SQLite (`pdo_sqlite`), jQuery. UI и комментарии на русском.

## Запуск

```bash
php bin/reset-db.php
php -S localhost:8000 -t public
```

`bin/reset-db.php` полностью пересоздаёт `data/app.sqlite` из `data/schema.sql` и `data/seed.sql`.

Тесты: `composer install`, `php bin/reset-test-db.php`, `composer test`, `composer behat`. Тестовая БД — `data/test.sqlite` (`schema.sql` + `seed_test.sql`); `APP_SQLITE` задаётся в `tests/app_bootstrap.php` (PHPUnit и Behat). PHPUnit — unit/интеграция; Behat — BDD (`features/`, `FeatureContext`). В Gherkin ключевые слова только на английском (`Given`/`When`/`Then`); текст шагов — на русском (см. `.cursor/rules/behat.mdc`).

## Структура

| Путь | Назначение |
|---|---|
| `public/` | Страницы и API |
| `public/api/` | JSON API (`trips`, `trip_split`, `billing_preview`, `billing_apply`) |
| `lib/` | Bootstrap, PDO, хелперы, биллинг |
| `data/` | Схема, сиды, SQLite-файл |
| `bin/` | Служебные скрипты |
| `tests/` | PHPUnit |
| `features/` | Behat / Gherkin |

Страницы: `index.php` (журнал рейсов), `trip.php` (карточка рейса и доли), `billing.php` (счета за месяц по объёму с `2026-10`), `invoices.php` / `invoice.php` (счета по весу до `2026-10`), `load_report.php` (загрузка машин), `export_1c.php` (CSV в 1С). `billing_run.php` отключён (ошибка о новом механизме).

Таблицы: `clients`, `trips`, `cargo`, `invoices`, `invoice_lines`.

## Где детали для агента

- Стиль кода и соглашения: `.cursor/rules/php-style.mdc`
- Биллинг и статусы: `.cursor/rules/billing.mdc`
- Behat / Gherkin: `.cursor/rules/behat.mdc`
- Выгрузка в 1С: `.cursor/rules/export-1c.mdc`
- Новая страница: skill `.cursor/skills/new-page`
- Смена схемы / сброс БД: skill `.cursor/skills/reset-db`
