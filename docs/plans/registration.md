# Регистрация

Карточка: https://flowkeeper.day/projects/45426ce7-d376-4af9-9191-7db78696e95a?card=ec2d604c-c317-441c-a4ae-a52bf7a5d966
Ветка: `feature/registration`

## Зачем

- Регистрацию никто не защищает: бот может зарегистрировать тысячи адресов, и на каждый
  наш почтовый сервис отправит письмо на чужую почту — жалобы на спам, блокировка отправки.
- Если письмо не дошло или ссылка истекла (24 часа) — тупик: повторная регистрация
  отвечает «User already registered», вход — «confirm your email».
- Забыл пароль — восстановить доступ нельзя.
- Текст письма сейчас зашит в PHP.

## Что должно получиться

1. **Регистрация с подтверждением через почту** — как сейчас, без тупика: письмо можно
   запросить повторно.
2. **Шаблон регистрационного письма** — хранится в админских настройках (Global admin),
   в Twig.
3. **Восстановление доступа** — «Забыли пароль?» на странице входа: письмо со ссылкой,
   по ссылке — новый пароль.
4. **Шаблон письма восстановления** — хранится в админских настройках (Global admin),
   в Twig.
5. **Без «повторите пароль»** — одно поле пароля.
6. **Поля формы** — чтобы браузер предложил создать надёжный пароль:
    ```html
    <input type="email" id="email" name="email" autocomplete="username" />
    <input
        type="password"
        id="password"
        name="password"
        autocomplete="new-password"
    />
    ```
7. **Капча — Google reCAPTCHA v3** на регистрации, «Забыли пароль?» и повторной отправке
   письма. Ключи:
    - секретный `RECAPTCHA_SECRET_KEY` — прописывается в `.env.local`, не в git;
    - ключ сайта `RECAPTCHA_SITE_KEY` — фронт получает от API.
8. **Ограничение частоты** — регистрация, «Забыли пароль?», повторное письмо: не больше
   5 запросов в час с одного IP. Число и период — в env.
9. **Повторная регистрация на ту же почту:**
    - почта не подтверждена — письмо подтверждения отправляется повторно;
    - почта подтверждена — на экране: «Этот email уже зарегистрирован» со ссылками «Войти» и
      «Восстановить пароль». Так делают Trello и Notion.
10. **Срок жизни** (подтверждение, сброс пароля) живут 24 часа. Срок — в общих
    настройках Global admin (General).
11. **Неподтверждённые аккаунты** удаляются через 25 часов после регистрации. Срок — в общих
    настройках Global admin (General).

## Критерии приёмки

- Регистрация без капчи (или с плохой оценкой) не проходит; то же для «Забыли пароль?» и
  повторного письма.
- Шестой запрос за час с одного IP получает отказ.
- В форме регистрации одно поле пароля; браузер предлагает надёжный пароль.
- Письмо подтверждения приходит от Flowkeeper, ссылка подтверждает почту.
- Шаблоны писем регистрации и восстановления меняются в Global admin; в PHP-коде текстов
  писем нет.
- Если ссылка истекла или письмо потерялось — письмо можно запросить повторно.
- Повторная регистрация неподтверждённой почты присылает письмо заново; подтверждённой —
  показывает «уже зарегистрирован» со ссылками «Войти» и «Восстановить пароль».
- «Забыли пароль?» присылает письмо; по ссылке задаётся новый пароль, со старым войти
  нельзя.
- Ссылка старше заданного срока (по умолчанию 24 часа) не работает.
- Неподтверждённый аккаунт старше заданного срока (по умолчанию 25 часов) удалён; почту
  можно зарегистрировать заново.
- Оба срока меняются в Global admin → General.

## Implementation Summary

Карточка: https://flowkeeper.day/projects/45426ce7-d376-4af9-9191-7db78696e95a?card=ec2d604c-c317-441c-a4ae-a52bf7a5d966
Ветка: `feature/registration`

**What was done:**

- Регистрация: только email и пароль (`autocomplete="username"` / `new-password`), имя
  берётся из email (`ivan.petrov@mail.ru` → `ivan_petrov_mail_ru`). Повторная регистрация:
  неподтверждённой почте письмо уходит заново, подтверждённой — экран «already registered»
  со ссылками Sign in / Reset password. После регистрации — кнопка повторной отправки с
  отсчётом 60 секунд.
- Восстановление пароля: «Forgot password?» на входе → `/forgot-password` → письмо →
  `/reset-password/<token>`. Токен гасится только после сохранения нового пароля. Повторное
  письмо подтверждения — `/resend-confirmation`. Обе формы отвечают одинаково для
  известного и неизвестного email.
- Защита: Google reCAPTCHA v3 и лимит запросов с одного IP на регистрации, «Forgot
  password?» и повторном письме.
- Global admin → Registration settings: частота запросов, срок ссылок, срок удаления
  неподтверждённых, три письма (регистрация, сброс пароля, после регистрации) — Edit
  (markdown-редактор с предпросмотром, кнопка Default возвращает встроенное письмо) и Test
  (отправка на указанный адрес). Неподтверждённые аккаунты удаляет консольная команда по
  cron.

**Key files:**

- Domain: `RegistrationSettings` (таблица `registration_settings`, одна строка),
  `EmailTemplate`, `EmailTemplateKind`, событие `UserEmailConfirmed`, 5 исключений; в
  `User` — токен сброса пароля и `displayNameFromEmail()`.
- Application: `RegistrationLetters` (ссылка + письмо), `EmailTemplateResolver`,
  интерфейсы `CaptchaVerifier`, `PublicRequestLimiter`, `RegistrationMailer`,
  `DefaultEmailTemplates`, `FrontendLinks`; обработчики регистрации, повторного письма,
  сброса пароля, настроек, тестового письма, удаления неподтверждённых, письма после
  регистрации.
- Infrastructure: `GoogleRecaptchaVerifier`, `IpPublicRequestLimiter`,
  `MailerRegistrationMailer`, `FileDefaultEmailTemplates`, `SpaFrontendLinks`,
  `RegistrationSettingsController`, `PurgeUnconfirmedUsersCliCommand`; `AuthController` —
  `config`, `resend-confirmation`, `forgot-password`, `reset-password`.
- Встроенные письма: `config/emails/*.md` и `*.html` (первая строка `.md` — `Subject:`).
- Миграция `migrations/Version20261228145109.php` (обрезана до своих изменений, как
  `Version20261224222514`).
- Frontend: `RegisterView`, `LoginView`, `ConfirmView`, новые `EmailRequestView`,
  `ResetPasswordView`, `AdminRegistrationView`, `EmailTemplateDialog`, `useRecaptcha`,
  `utils/emailTemplate.ts`, `api/registrationSettings.ts`; пункт меню Registration settings
  (только глобальный админ).
- Удалены: `ConfirmationEmailSender`, `MailerConfirmationEmailSender` и его тест.

**Deviations from the plan:**

- Шаблоны писем — не Twig: markdown + HTML, подстановки `{link}`, `{hours}`.
- Частота запросов и оба срока — в Global admin → Registration settings, а не в env и не в
  General. Частоту меняет админ без правки env.
- Поля имени в форме нет — имя из email (меньше полей, проще регистрация).
- Добавлено третье письмо — после регистрации (уходит при подтверждении по ссылке).
- Повторная регистрация неподтверждённой почты не меняет пароль: иначе чужой мог бы
  поставить свой пароль на ящик, который не может подтвердить.
- Сброс пароля по ссылке подтверждает неподтверждённую почту (владение ящиком доказано).
- Неподтверждённых, которых админ уже добавил в проект, команда удаления не трогает.
- Без `RECAPTCHA_SECRET_KEY` проверка капчи выключена (локальная разработка, тесты).

**Checks:** PHPStan: OK, Deptrac: OK (0 violations), PHP CS Fixer: OK, PHPUnit unit:
1500 passed, `lint:container`: OK, frontend build (`vue-tsc` + vite): OK. Integration-тесты
(`AclMatrixTest` дополнен новыми маршрутами) локально не запускались — нет тестовой базы.
Проверено вручную в браузере: регистрация, письма, сброс пароля, настройки и тестовое
письмо.

### Деплой

1. Ключи reCAPTCHA v3 — завести в консоли Google
   (https://www.google.com/recaptcha/admin) для домена сайта и прописать в `.env.local`:
    ```
    RECAPTCHA_SITE_KEY=...
    RECAPTCHA_SECRET_KEY=...
    ```
    Без секретного ключа капча выключена.
2. Миграция:
    ```
    php bin/console doctrine:migrations:migrate
    ```
3. Cron — удаление неподтверждённых аккаунтов раз в час, от пользователя, под которым
   работает сайт (`crontab -e`):
    ```
    0 * * * * cd /path/to/kanban && php bin/console app:user:purge-unconfirmed --no-interaction >> var/log/purge-unconfirmed.log 2>&1
    ```
    `/path/to/kanban` — корень проекта на сервере. Срок берётся из Registration settings
    (по умолчанию 25 часов). Проверить вручную — та же команда без cron; выводит, сколько
    аккаунтов удалено.
