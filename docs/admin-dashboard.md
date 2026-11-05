# Administrator dashboard

The existing `/admin/dashboard` route now renders database-backed analytics using
`AdminDashboardController` and `AdminDashboardData`. Existing auth, verified-email,
and administrator middleware apply to both HTML and asynchronous JSON responses.
The shared navigation is unchanged.

## Files

Created:

- `web/app/Http/Controllers/AdminDashboardController.php`
- `web/app/Services/AdminDashboardData.php`
- `web/resources/views/admin/partials/registration-chart.blade.php`
- `web/resources/views/admin/partials/content-distribution.blade.php`
- `web/resources/js/admin-dashboard.js`
- `web/tests/Feature/AdminDashboardTest.php`
- `docs/admin-dashboard.md`

Modified:

- `web/resources/views/admin/dashboard.blade.php`
- `web/resources/views/components/icon.blade.php` (four additive outline icons)
- `web/resources/css/app.css` (scoped dashboard styles using shared tokens)
- `web/resources/js/app.js` (module import and respect prevented submissions)
- `web/app/Models/EducationalArticle.php` (shared existing category-to-preference mapping)
- `web/app/Http/Controllers/EducationalArticleController.php` (reuse that mapping in validation)
- `web/routes/web.php` (same protected route, controller and no-store headers)
- `web/tests/Feature/AdminAccessTest.php`
- `web/tests/Feature/HomeRoutingTest.php`

## Data and scope

- Users: `role = user`; administrators are excluded from every user metric.
- Today: Asia/Kuala_Lumpur midnight through the next midnight, converted to UTC
  for indexed database range queries. Reporting periods include today and the
  previous 6 or 29 Malaysia calendar dates. Missing registration dates are zero-filled.
- Lifetime user/article totals and today's overview cards stay fixed when filtering.
  The filter updates registrations, the registration chart and period assessments.
- Published articles: the existing `published_at IS NOT NULL` state. Category names
  come from `EducationalArticle::CATEGORIES`; existing uncategorised/unknown values
  are also represented, so published content is not silently dropped.
- Educational Content Distribution groups published counts by `category` and
  `target_preference` in one aggregate query. It also retains classifications found
  only on drafts, with zero published counts. All existing editor options remain
  visible in an empty database. General articles (`target_preference = null`) have
  their own "All users with any preference" row, distinct from "No preference";
  counts are not duplicated across matching user preferences. All selection bars
  share the maximum selection count across every category, with a denominator of
  one only to safely render all-zero bars.
- Assessments: successful saved prediction results with a valid outcome/probability,
  a regular user and a matching owner's health record. Count distinct health-record
  IDs because legacy submissions can have results from multiple models. Distinct
  engaged users are counted separately. Drafts, failures without saved results,
  standalone measurements and mismatched ownership are excluded. No health details
  or individual users are returned to the dashboard browser.
- Attention: draft counts, missing required text/category/source/review-date fields,
  and the six-month editorial reminder. The editor remains responsible for complete
  validation, including URL validity and conditional media requirements. These
  aggregate checks link to the existing article manager; no approval workflow or
  new management filters were added.
- Maintenance: most recent current publication, articles not updated for six months,
  and categories without published content. No articles are automatically modified.
- Recent articles: five rows ordered by `updated_at DESC, id DESC`, using existing
  edit links. Missing categories/timestamps and empty content have explicit states.

## Schema decisions and limitations

Read-only inspection of live Supabase confirmed that `educational_articles` stores
the category/selection relationship in `category` and `target_preference`. There
are no separate category/selection tables, and the article table was empty. The
existing editor's authoritative options are model constants, not database option
records:

- Diet education: `User::FOOD_PATTERNS` (No preference, Plant-forward, Vegetarian,
  Vegan, Pescatarian).
- Activity education: `User::MOVEMENT_INTERESTS` (No preference, Walking, Cycling,
  Swimming, Dancing, Gardening).
- Both also allow a null preference: "All users with any preference".

`EducationalArticle::preferenceOptionsForCategory()` centralises the editor's
existing mapping for both dashboard aggregation and article validation. No new
classification values are declared. Stored legacy category/selection values are
preserved in the display rather than silently discarded. This section shows
preference matching, not a new topic-subcategory taxonomy.

No migrations, dependencies, environment changes or seeded dashboard records are
needed. The existing publication timestamp is genuine and is used instead of
`updated_at`. Existing article save/unpublish actions clear `published_at`, and
republishing sets a new timestamp. Consequently publication metrics describe
currently published articles and their current publication cycle; the schema
cannot reconstruct an historical publication-event log. That behavior is preserved.

Article Feedback is UI only and explicitly marked **Coming Soon**. There are no
feedback tables, submissions, ratings or inactive action buttons. Optional System
Status was omitted: the app has no existing bounded prediction-service health-check
facility, and the dashboard should not add remote probes to every request.

## Interaction and accessibility

No chart or animation library was added. Charts use shared CarePulse tokens.
The registration chart retains keyboard-readable tooltips and an expandable data
table. Content Distribution uses native `details`/`summary` disclosures and semantic
lists with visible labels and exact counts; its redundant category table is removed.
The first category starts expanded; every category can be independently toggled
using mouse, Enter or Space. JavaScript adds 250 ms height transitions, handles rapid
reversals and immediately settles active animation when reduced motion is requested.
Disclosures remain functional without JavaScript. Hover and chevron transitions
last 200–250 ms. Narrow chart/table content scrolls within its card.
Four/two/one-column statistic breakpoints and stacked panels
support desktop, tablet and mobile layouts. The filter progressively enhances a GET
form with asynchronous updates, a ten-second timeout, latest-request handling,
visible loading/error text, live announcements and unchanged data on failure.

Animations include a 300 ms heading/panel entrance, staggered statistic cards,
2 px card hover elevation, 300–320 ms bar growth and short metric/tooltip transitions.
`prefers-reduced-motion: reduce` disables dashboard CSS animation/transitions and the
JavaScript metric animation. Statistics are rendered accurately without count-up
effects.

## Verification

Commands are run from `web` using PHP 8.4 and existing installed dependencies:

```text
php vendor/phpunit/phpunit/phpunit --filter 'AdminDashboardTest|AdminAccessTest|AdminNavigationTest|HomeRoutingTest'
php vendor/phpunit/phpunit/phpunit
php vendor/bin/pint --test app/Services/AdminDashboardData.php app/Http/Controllers/AdminDashboardController.php routes/web.php tests/Feature/AdminDashboardTest.php tests/Feature/AdminAccessTest.php tests/Feature/HomeRoutingTest.php
npm.cmd run build
node --check resources/js/admin-dashboard.js
node --test tests/Frontend/assessment.test.mjs
```

The nine dashboard tests cover access, Malaysia boundaries, real aggregate
counts, periods and zero days, assessment deduplication, publication dates, content
maintenance, recent ordering, empty states and aggregate-only JSON. Related routing
and navigation tests are retained with assertions matching the current dashboard.
Distribution tests additionally check all 13 zero-count editor options, disclosure
markup, the absence of the duplicate table, exact published totals, one shared bar
scale, distinct null/no-preference handling and retained legacy classifications.

Initial dashboard redesign results:

- Focused dashboard/access/navigation/routing: **31 passed, 448 assertions**.
- Final complete Laravel suite: **177 tests; 171 passed, 5 failed, 1 skipped;
  2,046 assertions**. The five failures also appear in the repository's earlier
  `baseline-phpunit.xml` and `final-phpunit.xml`: two regular-user dashboard date
  expectations, two health-report content/timestamp expectations, and one profile
  preference wording expectation. Those unrelated implementations are unchanged.
- Existing frontend assessment tests: **6 passed**.
- Production Vite build: **passed**, with no added dependencies.
- Dashboard JavaScript syntax, PHP formatting and `git diff --check`: **passed**.

Content Distribution update results:

- Dashboard, admin access/navigation, article CRUD/publication and preference filter
  tests: **39 passed, 733 assertions**.
- Production Vite build, dashboard JavaScript syntax, targeted PHP formatting and
  whitespace checks: **passed**.
- Read-only live Supabase section render: **passed**; two categories, 13 selections,
  zero published articles and 13 zero-width bars. The full dashboard HTTP response
  is also exercised by the feature tests with in-memory fixtures.
- No records, routes, environment files or migrations changed. The temporary
  inspection script was removed. No new browser-level visual or animation check
  was performed; the earlier browser-access limitation still applies.

The final suite reports are retained locally under
`web/storage/logs/admin-redesign-final.{txt,xml}` (ignored by Git). Temporary visual
QA fixtures and their local preview server were removed after the browser blocker.

Automated feature tests use in-memory SQLite. The content classification aggregate
and section rendering were additionally verified against live PostgreSQL/Supabase
using read-only queries. The earlier registration date-grouping expression was not
part of this live section check. No live records were changed.

Manual browser verification remains needed. The browser connector was unavailable,
and Computer Use stopped because it could not verify Chrome's current URL. No
desktop/mobile screenshot or visual reduced-motion check is claimed. Check the
admin page at 320, 390, 768, 1024 and 1440 px, at 200% zoom, and with reduced motion;
exercise all reporting filters, tooltips, category disclosures, the registration
data table and article links.
