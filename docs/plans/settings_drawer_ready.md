# Правая шторка: как сделано

Спецификация: `docs/plans/settings_drawer.md`
Ветка: `feature/settings_drawer`

## Отличие от спецификации

Вместо шторки — окошко под аватаром. В ходе исследования разных интерфейсов, выяснил, что YouTube и Trello используют одно решение: по клику на аватар —
обычное окошко без затемнения фона, по размеру содержимого. Это решение и применено.
Содержимое — как в спецификации: Theme, Logout, More.

## Что изменено

```
frontend/src/components/SettingsDrawer.vue → SettingsPopover.vue   — переименован, переписан
frontend/src/components/AppHeader.vue                              — изменён
frontend/src/components/HeaderAvatar.vue                           — изменён
frontend/src/router/index.ts                                       — изменён
frontend/src/components/SettingsSidebar.vue                        — изменён
```

- **`SettingsPopover.vue`** (был `SettingsDrawer.vue`) — PrimeVue `Popover` вместо `Drawer`:
    - **Theme** — переключает тему сразу (`useTheme`), иконка солнце/луна;
    - **Logout** — закрывает окошко и спрашивает подтверждение, как раньше;
    - **More** — закрывает окошко и открывает страницу настроек `/settings`.
      Закрывается кликом мимо, Esc или повторным кликом по аватару.
- **`AppHeader.vue`, `HeaderAvatar.vue`** — клик по аватару открывает окошко под ним
  (событие клика передаётся в `toggle`).
- **`router/index.ts`, `SettingsSidebar.vue`** — снова есть страница **General**
  (`/settings`, `SettingsGeneral.vue`), первая в меню настроек. Имя и «Keep notifications
  open» были только в шторке; без этой страницы они пропали бы.

## Что не тронуто

- `SettingsGeneral.vue` и остальные страницы настроек; бэкенд.
- Без новых зависимостей: `Popover` уже есть в PrimeVue и используется на доске.

## Как проверено

- Сборка фронта (`vue-tsc` + `vite build`) прошла.
- В браузере (M): окошко открывается под аватаром, тема, выход и More работают.
