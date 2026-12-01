---
name: reset-db
description: >-
  Сброс и пересоздание SQLite-базы (рабочей или тестовой), обновление
  schema.sql / seed.sql / seed_test.sql. Использовать при смене схемы,
  сидов, повреждённой БД или просьбе пересоздать базу.
---

# Сброс БД / смена схемы

## Рабочая БД

1. Править `data/schema.sql` и при необходимости `data/seed.sql` — источник истины.
2. Не править только `data/app.sqlite` вручную как постоянное решение.
3. Пересоздать базу:

```bash
php bin/reset-db.php
```

4. Проверить затронутые страницы (`index`, `trip`, `invoices`, `load_report`, `export_1c`).

## Тестовая БД

1. Схема та же: `data/schema.sql`. Фикстуры тестов — `data/seed_test.sql`.
2. Пересоздать перед прогоном PHPUnit / Behat:

```bash
php bin/reset-test-db.php
composer test
composer behat
```

3. Тесты подключаются к `data/test.sqlite` через `APP_SQLITE` в `tests/app_bootstrap.php` (PHPUnit и Behat).

## Важно

- `bin/reset-db.php` → `data/app.sqlite` из schema + seed.
- `bin/reset-test-db.php` → `data/test.sqlite` из schema + seed_test.
- `data/app.sqlite` и `data/test.sqlite` в git не коммитить.
- После смены схемы обновить оба сида, чтобы данные оставались согласованными.
