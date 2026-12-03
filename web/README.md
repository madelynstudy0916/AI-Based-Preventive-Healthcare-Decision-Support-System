<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## CarePulse email delivery

Email delivery is synchronous, so CarePulse does not require a queue worker. The development default remains `MAIL_MAILER=log`; change only your ignored local `web/.env` when you are ready to send real mail. The repository's `.gitignore` excludes that file. Do not put credentials in `.env.example`, tracked files, or chat.

To use Gmail SMTP:

1. Use a dedicated Gmail sender account for CarePulse. Turn on 2-Step Verification for that account and create an App Password in its Google Account security settings. Do not use the account's normal Gmail password.
2. In your local `web/.env`, set the following values. Replace the two placeholders locally; keep the App Password secret and remove any spaces Google displays in it.

   ```dotenv
   MAIL_MAILER=smtp
   MAIL_SCHEME=tls
   MAIL_HOST=smtp.gmail.com
   MAIL_PORT=587
   MAIL_USERNAME=your-dedicated-sender@gmail.com
   MAIL_PASSWORD=your-16-character-app-password
   MAIL_FROM_ADDRESS="your-dedicated-sender@gmail.com"
   MAIL_FROM_NAME="${APP_NAME}"
   ```

   `MAIL_USERNAME` and `MAIL_FROM_ADDRESS` must use the dedicated sender account. These are the exact environment names read by `config/mail.php`.
3. From the `web` directory, run `php artisan config:clear` so Laravel reads the local settings.
4. Register or use a CarePulse account whose email address you can access and verify it. Sign out, open **Forgot your password?**, and request a reset. The generic confirmation is shown whether or not an account exists; check your mailbox for the expiring reset link. For an assessment message, sign in and submit a new assessment while the prediction API is available.

For safe local development, leave `MAIL_MAILER=log` in place; messages are written to the configured Laravel log rather than sent externally.

## Health-update reminders

Users enable health-update reminders and separately choose a 7-, 14-, or 30-day interval in **Settings**. The daily scheduler checks the latest health-record submission time, not login, refresh, or prediction activity. It skips users without a record, users who have not enabled reminders, and users whose email is unverified. A reminder creates one in-app item and sends generic mail linking to the record-only update form; partial information is accepted without a prediction or new tests. A new record cancels the old overdue cycle. Health-reminder cycles retain their own per-user, Malaysia-local-day duplicate guard; this does not block distinct routine notification emails.

After you manually apply the pending migration, use these commands from the `web` directory:

```powershell
php artisan health-reminders:dry-run
php artisan health-reminders:dry-run --user=YOUR_USER_ID
php artisan schedule:run
php artisan schedule:work
```

The dry-run only lists due user/record IDs, interval, cycle, and due time; with `--user`, it lists only that account. `schedule:run` performs one scheduler tick; the health-reminder delivery is at 08:00 `Asia/Kuala_Lumpur`. `schedule:work` keeps checking the schedule. Scheduled delivery uses direct synchronous mail and does not need a queue worker. A manually invoked `php artisan health-reminders:send` sends real messages to due users; use the dry-run first. To limit a deliberate manual send to just your verified account, use `php artisan health-reminders:send --user=YOUR_USER_ID`.

The pending migration adds a per-user interval column defaulting to 30 (without changing the existing enabled/disabled setting), adds and backfills a health-information submission timestamp from existing record creation times, makes measurement fields and measurement time nullable so record-only partial updates can be stored, and creates per-cycle channel-attempt tracking. Existing measurements and prediction rows are not rewritten. Reversing the migration is blocked while any record has nullable/missing measurements or a missing measurement time.

To test delivery to your own account, first verify the account's email, opt into reminders, select an interval, and save at least one health record. After it becomes due (or use an already-due record), find your ID in the signed-in account/database, then run `php artisan health-reminders:dry-run --user=YOUR_USER_ID`. Confirm it lists only your account and record before deliberately running `php artisan health-reminders:send --user=YOUR_USER_ID`. The app uses the existing Laravel mail transport: no reminder-specific mail settings are needed. If configuring SMTP locally, use the standard `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, and `MAIL_FROM_ADDRESS` settings; never add credentials to tracked files.

## Routine notification email

Daily activity reminders, monthly monitoring summaries, assessment follow-ups, and relevant article updates use the routine delivery ledger. Users must be active, verified, and opted into the corresponding preference; schedule and source eligibility are rechecked before delivery. Article matching follows the education module's `food_pattern` and `movement_interest` rules; dietary restrictions do not independently create an article match. Distinct event keys have separate delivery opportunities, and routine messages use authenticated CarePulse links without prediction details.

Live routine delivery remains off by default. Configure these environment values only after reviewing and applying the additive migrations:

```text
NOTIFICATIONS_ROUTINE_DELIVERY_ENABLED=true
NOTIFICATIONS_ROUTINE_EMAIL_ENABLED=true
NOTIFICATIONS_EDUCATION_DELIVERY_NOT_BEFORE=2026-11-23T00:00:00+08:00
```

The first flag enables routine in-app generation; email delivery requires both flags. The education cutoff is mandatory for article updates and should be set to the activation time in ISO-8601 form. Articles published before the cutoff are not replayed. A routine event's email expires after 24 hours; any already-pending event that is still within that window can be sent after email activation if its user preference, consent, recipient, and source remain eligible. Monthly summaries may create the most recently completed month when its preference was already active for that month.

The scheduler must run every minute for routine generation, delivery, and safe article-reply retry processing. Existing health reminders remain scheduled daily at 08:00 Malaysia time. Article-feedback replies are sent synchronously when an administrator replies; their scheduled command only retries failures known to have occurred before transport, while ambiguous transport outcomes are never resent automatically. These paths send directly through Laravel Mail, so a database queue setting alone does not require a queue worker.

Apply and review these migrations before activating routine delivery:

```powershell
php artisan migrate --force --path=database/migrations/2026_11_23_000001_allow_multiple_notification_emails_per_user_per_day.php
php artisan migrate --force --path=database/migrations/2026_11_23_000002_create_article_feedback_reply_deliveries_table.php
```

After setting deployment environment values, rebuild Laravel's config cache using the normal deployment process. Do not run `schedule:run`, `schedule:work`, `notifications:generate`, `notifications:deliver`, or `article-feedback:deliver-replies` as an exploratory check in production: these commands can deliver real messages. Use the documented dry-run command only for legacy health reminders before any deliberate live send.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
