# MCP v6: как сделано

Спецификация: `docs/plans/mcp_v6.md`
Ветка: `feature/mcp_v6`

## Что изменено

```
src/Mcp/Infrastructure/Tool/WriteTools.php   — изменён
src/Mcp/Infrastructure/Tool/ReadTools.php    — изменён
src/Mcp/Infrastructure/Tool/WikiTools.php    — новый
config/packages/mcp.php                      — изменён
```

- **`archive_card`** — `src/Mcp/Infrastructure/Tool/WriteTools.php`. Вызывает существующую
  `ArchiveCardCommand`, поэтому права те же, что на сайте: автор карточки или админ проекта
  (`CardGuard::requireCardEditable`). Отказ доходит до модели текстом ядра.
  `destructiveHint: true`; в описании — показать карточку и получить подтверждение.
- **Правила в `get_board`** — `src/Mcp/Infrastructure/Tool/ReadTools.php`: поле
  `project.rules` (`Project::info()`, пустая строка — правил нет). `get_board_rules` остался.
- **Wiki, только чтение** — новый `src/Mcp/Infrastructure/Tool/WikiTools.php`:
    - `list_wiki_articles(q?)` — `ListWikiArticlesQuery`: slug, название, дата, ссылка `url`;
    - `get_wiki_article(slug)` — `GetWikiArticleQuery`: название, markdown, даты, обратные
      ссылки, `url`. Несуществующая статья — ошибка «Wiki article not found».
      Доступ как на сайте — любой вошедший пользователь.
- **`config/packages/mcp.php`** — версия `6`; инструкция сервера: правила приходят в
  `get_board`, Wiki только для чтения, `archive_card` — только по просьбе и с подтверждением;
  в «недоступно» — удаление карточек, возврат из архива, запись в Wiki.

## Что не тронуто

- Модули Board, Project, Wiki — без изменений, новых правил доступа нет.
- Без миграций и новых зависимостей; `deptrac.yaml` не менялся (deptrac проверяет слои:
  Infrastructure → Application разрешено).

## Как проверено

- phpstan (уровень 8) — 0 ошибок; deptrac — 0 нарушений; php-cs-fixer — замечаний нет.
- Юнит-тесты `tests/Unit/Mcp` — 50/50.
- В живом MCP не проверялось: нужен деплой (или MCP-клиент, подключённый к локальному
  стенду). Проверить после деплоя: `mcp_version` = 6, `archive_card` на тестовой карточке,
  `project.rules` в `get_board`, `list_wiki_articles` / `get_wiki_article`.
