# Чат доски

Карточка: https://flowkeeper.day/projects/45426ce7-d376-4af9-9191-7db78696e95a?card=ee01ad62-e9f9-46bb-b8e4-df1ebdf86429
Ветка: `feature/chat`

## Зачем

- Обсуждения сейчас пишутся карточками в Draft — там свалка, иногда хочется просто поболтать или поделиться смешной картинкой.
- Обсуждаем в мессенджерах — разговор оторван от доски, его не найти рядом с задачами.

## Что должно получиться

1. **Чат на доске** — один чат на доску.
2. **Участники чата** — участники доски: кто видит доску, тот читает и пишет в чат.
3. **Как в Telegram.** Иконка чата — последняя в шапке доски, с бейджем непрочитанных.
   Чат открывается в новом окне, только чат, без меню сайта. Свои сообщения справа,
   чужие слева, разделители по дням; при открытии — к первому непрочитанному, старые
   подгружаются при прокрутке вверх. Новые сообщения приходят сразу (Centrifugo).
4. **Сообщение** — markdown до 4096 символов и один файл. Картинку со скрепки по
   желанию сжимаем, из буфера (Ctrl+V) — всегда: WebP, качество 82, до 1280 px. GIF не
   сжимаем.
5. **Ответ на сообщение** — цитата в одну строку; исходное удалено — «сообщение удалено».
6. **Правка и удаление.** Автор правит и удаляет своё, админ доски удаляет любое.
   Правка помечается «изменено», удалённое исчезает из ленты.
7. **Доступ.** Архивная доска — в чат не попасть, даже по прямой ссылке. Удалённый из
   доски теряет доступ к чату; его сообщения остаются.
8. **MCP** — прочитать чат, написать (с ответом), править и удалять своё; новые
   сообщения видны в `whats_new`.

## Храним сообщения по времени

Напрмер за один месяц, настройки

- Срок хранения в днях задаёт админ доски (вкладка «Chat» в настройках доски).
- Глобальный админ (страница «Chat settings») задаёт максимальный срок — 60 дней — и
  размер файла — 100 МБ. У новой доски срок равен максимуму; уменьшили максимум —
  сроки досок урезаются.
- Сообщения старше срока удаляются раз в час (cron `app:chat:purge-expired`) вместе с
  файлами.

## Не делаем

Реакции и эмодзи, уведомления, треды, личные сообщения, поиск, несколько файлов в
сообщении, перетаскивание файлов. Комментарии к карточкам не меняются.

## Решения

- Отдельный модуль `src/Chat`; чат привязан к проекту (на проект одна доска). Свои
  таблицы: сообщения, отметки прочтения, настройки доски, общие настройки. Доску и
  проект не меняем — чат можно убрать целиком, не задев их.
- Без новых зависимостей.

## Критерии приёмки

- На каждой доске есть чат; участник доски открывает его, читает и пишет.
- Не участник доски чат не видит.
- Новое сообщение появляется у других без перезагрузки; у закрытого чата растёт бейдж.
- Автор правит и удаляет своё сообщение; админ доски удаляет чужое; участник чужое не
  правит и не удаляет.
- Файл прикрепляется; картинка из буфера сжимается в WebP; файл больше лимита не
  принимается.
- Чат архивной доски недоступен, в том числе по прямой ссылке.
- Сообщения старше срока удаляются вместе с файлами.
- Через MCP чат читается и пишется с теми же правами.
- Одна миграция, без новых зависимостей; тесты и проверки зелёные.

## Implementation Summary

- **What was done:**
  - Module `src/Chat`: messages with one file and a reply, edit/delete, read marks and unread count, board retention and site-wide limits, hourly purge of expired messages with their files; realtime through the board's Centrifugo channel.
  - MCP v7: `read_chat`, `post_chat_message`, `edit_chat_message`, `delete_chat_message`; chat messages in `whats_new`.
  - Frontend: chat icon with an unread badge in the board header opens `/projects/:id/chat` in its own window; feed, composer, reply/edit bar, image compression in the browser; «Chat» tab in project settings, «Chat settings» page for global admins.
  - One migration with four tables; chat files are included in `app:media:sweep`.
  - Video files the browser can play open in a player dialog (no poster, no server processing); the chat file endpoint answers HTTP `Range` requests with 206 so players can seek.
- **Key files:**
  - `src/Chat/**`, `src/Mcp/Infrastructure/Tool/ChatTools.php`, `src/Mcp/Infrastructure/Tool/ReadTools.php`
  - `config/routes.php`, `config/packages/{doctrine,messenger,mcp}.php`, `ApiExceptionResponseSubscriber`, `SweepMediaCommand`
  - `migrations/Version20261230075221.php`
  - `frontend/src/api/chat.ts`, `frontend/src/views/ChatView.vue`, `frontend/src/components/chat/*`, `ProjectSettingsChat.vue`, `AdminChatView.vue`, `ProjectView.vue`, `utils/attachments.ts` (`imageToWebp`), `components/chat/ChatVideoDialog.vue`
  - `src/Shared/Infrastructure/Http/RangeStreamedResponse.php`
  - `tests/Unit/Chat/**`, `AclMatrixTest`, `DomainEventSerializationTest`
- **Deployment:** cron, hourly: `php bin/console app:chat:purge-expired`.
- **Deviations from the plan:**
  - Editing changes only the text; the file of a message stays as it is.
  - Images are not processed on the server (no thumbnails or sizes): handlers make no external calls by the AGENTS.md rule, so the browser compresses them.
  - No separate `useChatRealtime`: the chat window reuses `useBoardRealtime`, chat events go to the board channel.
  - Added after approval: video playback in a dialog (owner decision).
- **Checks:** PHPStan: OK, Deptrac: 0 violations, PHP CS Fixer: OK, Doctrine mapping: OK, frontend build (vue-tsc): OK, PHPUnit: 2603 tests, 2601 passed before the fix below, then the 6 `api_project_delete` cases re-run: OK. `AclMatrixTest`: the `api_project_delete` row expected 403/204 from before board deletion by project admins; it now expects 409 for both admins (the seeded board has cards). Video playback: `RangeStreamedResponseTest` 7 passed, PHPStan, Deptrac, CS Fixer and frontend build OK.
