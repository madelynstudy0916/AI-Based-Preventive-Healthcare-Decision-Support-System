# CarePulse authenticated header integration

The approved `web/design-reference/carepulse_header_redesign.html` was absent from the workspace. The attached `Pasted text.txt` supplied the full prototype and was used as the visual reference. Its demonstration dashboard, medical data, preview navigation and example notifications were excluded from the application.

## Implementation

The shared Blade navigation now provides the compact fixed header, green and blue branding, desktop mega dropdowns, illustration area, notifications, account dropdown and mobile accordion. The heart artwork comes from the existing `public/images/carepulse-logo.png`, cropped in CSS without modifying the source image. Header styles are scoped to authenticated navigation. The mobile breakpoint is 900px to keep the desktop navigation from crowding smaller tablets; the action buttons use `margin-left: auto`.

Menus support click toggling, category switching, outside-click dismissal, Escape with focus restoration, visible focus, native link navigation, Tab access to each panel and arrow-key access from header controls. Hidden panels and collapsed mobile groups are removed from keyboard navigation. Page content and anchor destinations are offset below the fixed header, and navigation is excluded from printing.

All 10 applicable page types use the component: home, dashboard, new assessment, health update, records, reports, education list, education detail, preferences and notifications. The visitor header, authentication and verification views, administration and PDF template retain their existing navigation/design.

## Navigation destinations

| Item | Existing named route / section |
| --- | --- |
| CarePulse logo | `home` |
| Dashboard | `dashboard` |
| Add health update | `health-records.create` |
| Health records | `health-records.index` |
| Health indicator trends | `dashboard#health-indicator-trends` |
| New assessment | `prediction.create` |
| Latest assessment result | `dashboard#latest-assessment-result` |
| Assessment history | `dashboard#assessment-history` |
| Risk trends | `dashboard#risk-trends` |
| Health education | `education.index` |
| Personalised recommendations | `education.index#recommendations-heading` |
| Health reports | `health-reports.index` |
| Generate report | `health-reports.index#date-range-heading` |
| Download report | `health-reports.pdf` with the selected report date range; otherwise the existing report date chooser |
| Notification bell | Latest four notifications belonging to the signed-in user; count from that user's unread notifications |
| Notification preview / view all | `notifications.index`, with a record anchor for each preview |
| Settings | `profile.preferences.edit` |
| Reminder preferences | `profile.preferences.edit#health-reminders-heading` |
| Sign out | Existing CSRF-protected `POST logout` |

No routes or pages were added. There is no standalone My profile page, so that item is omitted. Recommendations are the existing preference-matched education, not a separate medical recommendation service. Dashboard shortcuts retain the existing dashboard behavior: its latest record can be a health update with no prediction result, and trends require sufficient saved measurements. Report download requires a date range. Notification previews do not mark messages read; the existing notification page and read action remain responsible for that.

## Files changed for this task

- `web/resources/views/components/app-navigation.blade.php`
- `web/resources/views/layouts/experience.blade.php`
- `web/resources/views/home.blade.php`
- `web/resources/views/dashboard.blade.php`
- `web/resources/views/prediction.blade.php`
- `web/resources/views/health-records/create.blade.php`
- `web/resources/views/health-records/index.blade.php`
- `web/resources/views/health-reports/index.blade.php`
- `web/resources/views/education/index.blade.php`
- `web/resources/views/education/show.blade.php`
- `web/resources/views/notifications/index.blade.php`
- `web/resources/views/profile/preferences.blade.php`
- `web/resources/css/app.css`
- `web/resources/js/app.js`
- `web/resources/js/navigation.js` (new)
- `web/tests/Feature/AuthenticatedNavigationTest.php` (new)
- `web/tests/Feature/RoutineNotificationPreferenceTest.php` (supplies notification fixtures for its existing database-free tests)
- `docs/carepulse-header-integration.md` (this report)

Existing unrelated notification-test and documentation changes were preserved. No schema, migrations, controllers, authentication rules, notification/email business logic, health data, ML/Flask code, environment configuration, credentials or package dependencies were changed.

## Verification

- `npm.cmd run build`: passed using the existing Vite pipeline.
- `node --check resources/js/navigation.js`: passed.
- `git diff --check`: passed.
- Laravel Pint on the new navigation test and adapted preference test: passed.
- Header and related regression selection: **120 tests passed, 1,398 assertions**. Includes all 10 user page types, guest/admin exclusion, owned notification previews and unread counts, escaping, dashboard anchors and date-specific PDF links.
- Full Laravel suite: **432 tests; 426 passed and 6 failed**. Tests used the repository's process-only bootstrap and SQLite `:memory:` guards, with no environment file or application database access.

The six failures also reproduce using copies of the original Blade views:

| Test | Existing failure |
| --- | --- |
| `DashboardTest::test_dashboard_shows_latest_measurements_results_and_single_record_trend_message` | Expected ISO date absent from formatted single-record output |
| `DashboardTest::test_two_different_measurement_times_on_the_same_date_show_a_trend` | Expected timestamp text differs from displayed local time |
| `HealthReportTest::test_user_can_view_and_print_their_own_report_for_an_inclusive_assessment_date_range` | Expected record count differs under the local date-range behavior |
| `HealthReportTest::test_report_generated_timestamp_uses_malaysia_time` | Expected generated timestamp wording differs |
| `NewPasswordRequirementsTest::test_signup_page_renders_the_five_unmet_requirements_and_zero_progress` | Expected special-character checklist copy differs |
| `PredictionTest::test_prediction_saves_only_the_selected_versioned_result_and_creates_assessment_alerts` | Expected stored time is 14:30; application stores 06:30 UTC |

PHP and Composer were located in the existing Herd installation. Commands bypassed Herd's stalling CLI debug loader with `-d auto_prepend_file=` for the individual processes; no PHP configuration was edited. PHPUnit command (from `web`):

```powershell
& 'C:\Users\user\.config\herd\bin\php84\php.exe' -d 'auto_prepend_file=' vendor/phpunit/phpunit/phpunit --bootstrap tests/bootstrap-notifications.php
```

Browser visual and interaction verification remains incomplete: the browser automation host was unavailable, and computer use stopped because it could not determine Chrome's current URL confidently. Blade rendering, build and integration checks passed, but screenshots, viewport layout and real keyboard/pointer behavior still need a browser check. No commit, push, merge or deployment was performed.
