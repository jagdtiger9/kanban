# Удаление доски: как сделано

Спецификация: `docs/plans/project_delete.md`
Ветка: `feature/project_delete`

## Что изменено

```
src/Project/Application/MessageHandler/HardDeleteProjectCommandHandler.php   — изменён
src/Project/Domain/Exception/ProjectArchivedException.php                    — новый
src/Project/Domain/Exception/ProjectNotEmptyException.php                    — новый
src/Shared/Infrastructure/Subscriber/ApiExceptionResponseSubscriber.php      — изменён
frontend/src/components/ProjectSettingsDanger.vue                            — изменён
tests/Unit/Project/Application/HardDeleteProjectCommandHandlerTest.php       — изменён
tests/Integration/Security/AclMatrixTest.php                                 — изменён
```

- **`HardDeleteProjectCommandHandler`** — тот же `DELETE /api/projects/{id}`. Правила одни
  для всех, включая глобального админа (раньше он удалял любую доску со всем содержимым):
  - `MembershipGuard::requireAdmin` — админ проекта или глобальный админ (участник и
    посторонний — 403);
  - доска в архиве — `ProjectArchivedException` («An archived board cannot be deleted.
    Restore the board first.»);
  - есть карточки — `ProjectNotEmptyException` («The board has cards and cannot be deleted.
    Archive and delete all its cards first.»). Считаются все карточки во всех колонках доски,
    включая архивные (`CardRepository::countByColumn`).
- **`ApiExceptionResponseSubscriber`** — обе новые ошибки отвечают 409 с текстом.
- **`ProjectSettingsDanger.vue`** — кнопку «Delete project» видит админ проекта (раньше только
  глобальный админ); текст под кнопкой — про карточки. Ошибка сервера показывается над
  кнопками, как и раньше.

## Что не тронуто

- Маршрут, команда, архив и восстановление проекта, удаление карточек.
- Без миграций и новых зависимостей.

## Как проверено

- Юнит-тесты `tests/Unit/Project` — 102/102; на удаление 8 случаев: глобальный админ с пустой
  доской и с карточками, админ с пустой доской, архивная доска, доска с карточками, участник,
  посторонний, нет проекта.
- `AclMatrixTest`: ожидание для админа 403 → 409, для глобального админа 204 → 409 (в фикстуре
  есть карточки). Интеграционные
  тесты локально не запускались — нет тестовой базы.
- phpstan, php-cs-fixer — без замечаний; сборка фронта (`vue-tsc` + `vite build`) прошла.
- В браузере не проверялось.
