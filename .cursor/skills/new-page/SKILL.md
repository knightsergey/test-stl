---
name: new-page
description: >-
  Добавляет новую PHP-страницу в стиле проекта (bootstrap, page_header,
  таблицы, footer). Использовать при создании страницы в public/, нового
  экрана UI или по образцу index/trip/invoices.
---

# Новая страница

## Шаги

1. Создать файл в `public/` (или `public/api/` для JSON).
2. Подключить bootstrap: `require __DIR__ . '/../lib/bootstrap.php';` (для API — путь на уровень выше).
3. Для HTML-страницы:
   - `page_header('Заголовок');`
   - разметка таблиц/форм в стиле соседних страниц (`class="grid"`, `filter`, `info`);
   - вывод через `h()`, `money()`, `num()`, `format_dt()`;
   - `page_footer();`
4. При фильтрах с пользовательским вводом — prepared statements.
5. Общую логику вынести в `lib/`, не копировать биллинг в страницу.
6. Если страница в меню — добавить пункт в `page_header()` в `lib/functions.php`.
7. Для AJAX-списков: JSON через `json_out()` + jQuery в `public/js/`.

## Не делать

- Не подключать фреймворк, шаблонизатор, Composer.
- Не дублировать расчёт долей — использовать `calc_share()` / `billing_run_period()`.
