# AI-Based-Preventive-Healthcare-Decision-Support-System
Yap Ern Tong: Diabetes Risk Prediction and Monitoring System

Lee Wei Quan: Personalized Health Recommendation and Education System

## Current user assessment: CDC V2

The verified ordinary user's `/prediction` workflow now uses the saved
10-feature CDC Logistic Regression pipeline through a four-section questionnaire.
See the [implementation, setup, URLs, tests and report notes](docs/cdc-user-assessment-v2.md).
Generate the fitted artifact explicitly with
`.\.venv\Scripts\python.exe ML\cdc_model.py export` if needed, then restart the
local Flask service. The additive shared PostgreSQL migration remains pending:
review the linked backup and migration plan and obtain explicit owner approval
before applying it. Until then, saving assessments returns a friendly failure.
The original Pima inference, 21-feature artifacts, research evidence and
historical records remain available. Both administrator evaluations are preserved.

## Technical Stack and Rationale

The shared AI-Based Preventive Healthcare Decision Support System will use a single web application to integrate the Health Risk Prediction and Monitoring System with the Personalized Health Recommendation and Education System. The following technologies form the selected working direction for development.

| System part | Technology | Reason for selection |
|---|---|---|
| Main web application | Laravel (PHP) | Laravel provides the structure for the shared application, including routes, controllers, data validation, database access and business logic. Keeping both subsystems in one application will make integration easier to manage. |
| User interface | Blade, HTML, CSS and JavaScript | Blade is Laravel’s templating system. It allows the application to display dynamic data inside standard HTML pages. HTML, CSS and JavaScript will still be used to structure, style and add interactions to the interface. |
| Database | PostgreSQL via Supabase session pooler | Supabase stores shared user records and structured system data, including health assessments and prediction results. Both subsystems must use the same database design and agreed identifiers. |
| Machine-learning development | Python and scikit-learn | Python and scikit-learn will be used to preprocess the selected dataset, train and evaluate candidate supervised-learning models, and prepare the selected model for prediction. |
| Machine-learning connection | Flask API | A small Flask service will provide an interface for the Laravel application to request a prediction from the Python model. This keeps the model code separate from the main web application. |
| Data exchange | JSON over HTTP | Laravel will send the validated prediction inputs to the Flask service in JSON format. The service will return the estimated prediction result in JSON format. |
| Code editor and version control | Visual Studio Code and Git | Visual Studio Code will be used for development. Git will track changes and support collaboration through the project repository. |

### High-Level Data Flow

1. The user submits health information through the Laravel web application.
2. Laravel validates the information and presents an owner-scoped review draft.
3. On explicit confirmation, Laravel sends the 10 coded CDC inputs to the local Flask service.
4. Flask applies the saved preprocessing and fitted CDC Logistic Regression model and returns a classification, score, threshold, version and verified linear contributions.
5. Laravel stores the assessment and prediction together in PostgreSQL only after successful inference, then displays the owned result.
6. The result links to the existing recommendation and education functions without replacing their engines.

Laravel will manage access to the shared database. The Flask service will receive only the data needed to generate a prediction and will return the result to Laravel; it will not connect directly to PostgreSQL. Prediction records should be linked to the relevant user and assessment using unique identifiers rather than names alone.

### Module Responsibilities

The Health Risk Prediction and Monitoring System will manage health assessment data, prediction processing, prediction history, monitoring, visualisation, reports and follow-up functions.

The Personalized Health Recommendation and Education System will manage its assigned authentication, personalised recommendation and health-education functions. The two subsystems will use agreed shared user identifiers and exchange the minimum data needed for integration. Detailed diet and exercise plans and education-content management will remain within the recommendation and education subsystem.

Signed-in users can view, print and download a PDF health report for an assessment-date range. CDC and legacy Pima results retain explicit model/version labels and separate scores. Candidate comparisons remain administrator-only. CDC assessments reuse generic completion notices; the historical Pima alert rule is not applied to CDC scores. Opt-in health-update reminders retain their user-selected 7-, 14- or 30-day frequencies and support record-only partial updates. Existing historical prediction rows remain unchanged.

### Scope and Safety

The system is an undergraduate preventive-health decision-support prototype. It will present outputs as estimated risk information, not as a medical diagnosis or a replacement for professional healthcare advice. Prediction results will depend on the selected dataset, its features, input accuracy and model evaluation.

The current user assessment classifies reported diabetes status using the prepared 2015 US CDC BRFSS survey: class 1 = reported diabetes; class 0 = other included statuses (no diabetes, prediabetes/borderline and pregnancy-only diabetes). It does not predict future onset in a defined period. Scores are not clinically validated or individually calibrated for Malaysian users. Users unable to provide accurate essential inputs cannot be scored. The preserved Pima baseline represents Pima Indian women aged 21 and older; its applicability to other populations has not been established. Neither model output is a diagnosis.

### Separate CDC dataset research evaluation

The CDC BRFSS experiment is isolated from the Pima prediction system. Its setup, audit, reproducible training command, outputs, and interpretation notes are documented in [the CDC experiment README](ml_experiments/cdc/README.md). Place the manually downloaded `diabetes_binary_health_indicators_BRFSS2015.csv` in the documented raw-data directory, then run `audit` or `train` explicitly from the repository root. The verified-administrator research page is `/research/model-evaluation`; it only reads saved results and never triggers training or production predictions.

The active assessment uses the ten-feature CDC model and the `Diabetes_binary` target defined above. The original four-model research comparison evaluates 21 versus 10 features. The separate [BRFSS lifestyle experiment](ml_experiments/cdc_lifestyle_comparison/README.md) evaluates binary versus detailed lifestyle representations on a matched cohort; all four new models remain research-only. Both saved comparisons appear on the administrator page. Update the FYP report's earlier broad disease wording, screenshots and architecture to this cross-sectional classification task, retaining the original Pima comparison evidence and population limitations.

### Development Approach

Development will proceed incrementally:

1. Establish the shared application foundation and user identifiers.
2. Implement health-data entry, validation, storage and retrieval.
3. Develop and evaluate the prediction pipeline, then connect it to the application.
4. Add prediction history, monitoring and follow-up functions.
5. Add dashboards and reports, then test the end-to-end shared workflow.

The exact framework, database configuration and integration fields should be recorded in the repository and shared by both developers before related features are implemented.

## Shared Supabase development setup

The Laravel application is in `web`. Each developer runs their own Laravel and Flask processes, while both Laravel instances connect to the same Supabase PostgreSQL database through the session pooler. Laravel uses the dedicated `carepulse` schema, so its tables do not go into Supabase's exposed Data API schemas. Laravel's existing users table and session-based authentication remain in use; Supabase Auth is not introduced.

### First-time setup for a second developer

From a PowerShell terminal:

```powershell
git pull
cd web
composer install
copy .env.example .env
php artisan key:generate
```

Open `web/.env` and enter the Supabase database password in the empty `DB_PASSWORD=` line. Do not paste the password into chat, Git, `.env.example`, or any tracked file. The other shared values are already documented in `.env.example`. Leave `DB_URL` unset because Laravel would let it override the individual connection settings.

The terminal must use the Herd PHP installation selected by `php`. Check it with:

```powershell
php -v
php --ini
php -m | Select-String pdo_pgsql
```

The active `php.ini` must have `pdo_pgsql` enabled. If it is commented out, remove the leading semicolon, save the file, and restart the terminal. Do not assume a PHP path; use the path reported by `php --ini`.

Clear cached configuration and test the connection with a read-only command:

```powershell
php artisan config:clear
php artisan db:show --database=pgsql
```

The first setup must create the `carepulse` schema if it is absent. Run this non-destructive statement once in the Supabase SQL Editor (or another trusted PostgreSQL client) when the connection is available:

```sql
CREATE SCHEMA IF NOT EXISTS carepulse;
```

This project does not copy the old SQLite records automatically. After the schema check succeeds, review migration status before applying migrations:

```powershell
php artisan migrate:status --database=pgsql
php artisan migrate --pretend --database=pgsql
```

Only the project owner/developer who has reviewed the pending migration list should run ordinary pending migrations against the shared database. Never use `migrate:fresh`, `migrate:reset`, `migrate:refresh`, `db:wipe`, or an unreviewed seeder against Supabase.

For local automated tests, run:

```powershell
php artisan test
```

`phpunit.xml` forces tests to use an in-memory SQLite database, so tests cannot clear or modify the shared Supabase database. The existing SQLite database and records remain available locally; changing `.env` to PostgreSQL does not transfer them.

The Flask prediction service still runs separately from the repository root. In another terminal:

```powershell
cd ML
python -m venv .venv
.\.venv\Scripts\Activate.ps1
pip install -r requirements.txt
python app.py
```

Keep `ML_API_URL=http://127.0.0.1:5001` in the Laravel `.env` unless the Flask service uses another local port. The database is shared, but local files are not: images stored under Laravel's local `storage/app/public` (and any existing `public/images` files) do not appear on the other developer's computer. New public educational article images use the shared Cloudinary environment described below; existing local files are not migrated automatically.

### Accounts and data transfer

Registration and login continue to use Laravel's `users` table. The local admin provisioning mechanism is `Database\Seeders\AdminUserSeeder`; it reads `CAREPULSE_DEMO_ADMIN_EMAIL` and `CAREPULSE_DEMO_ADMIN_PASSWORD` from the ignored local `.env`, and only runs in the local environment. `DemoUserSeeder` provisions the documented demo admin and demo user from local environment passwords. Do not run either seeder against Supabase unless the team explicitly intends to create or update those accounts there.

Existing SQLite accounts and health records are not copied automatically. If they are needed in Supabase, use a separately reviewed export/import or a purpose-built data migration that maps IDs, handles duplicate emails and validates foreign keys. Back up both databases first; do not use a blanket reset or ad-hoc production seeder.

### Shared Cloudinary image setup

Educational article cover images and supporting images are uploaded by Laravel's backend using the official `cloudinary/cloudinary_php` SDK. The browser never receives the Cloudinary API secret. Only public article images use this integration; do not upload medical documents, health records or other private files here.

Each developer must add the same Cloudinary environment values privately to their own ignored `web/.env`:

```dotenv
CLOUDINARY_CLOUD_NAME=your_cloud_name
CLOUDINARY_API_KEY=your_api_key
CLOUDINARY_API_SECRET=your_api_secret
CLOUDINARY_FOLDER=carepulse/educational-articles
```

Do not put real values in `.env.example`, commit `.env`, or print credentials in a terminal or issue. After editing `.env`, clear cached configuration:

```powershell
cd web
php artisan config:clear
```

The upload limit is 5 MB per JPEG, PNG or WebP image, with up to 10 supporting images. Laravel stores Cloudinary's HTTPS delivery URL and public ID in Supabase. Older local image paths remain supported and are not deleted or migrated automatically. If a replacement upload fails, the previous database reference is retained. An old Cloudinary asset is considered for deletion only after the database update succeeds and only when no article still references its public ID.

After the additive image-reference migration has been reviewed, apply ordinary pending migrations once to the shared database:

```powershell
php artisan migrate:status --database=pgsql
php artisan migrate --pretend --database=pgsql
php artisan migrate --database=pgsql
```

The migration is `2026_10_17_000001_add_cover_image_public_id_to_educational_articles_table`. Do not use `migrate:fresh`, `migrate:reset`, `migrate:refresh`, `db:wipe`, or an unreviewed seeder against Supabase.

### Manual shared-image check

1. Developer A sets the Cloudinary values in `web/.env`, starts Laravel, signs in as an admin, and creates an educational article with a cover image and at least one supporting image.
2. Developer A publishes the article and confirms the images display.
3. Developer B pulls the code, sets the same Cloudinary cloud/key/secret in their own `web/.env`, connects to the same Supabase database, signs in as a user, and opens Health Education.
4. Developer B should see the same article images without copying files into a local `storage` directory. The database is shared, but local files and unuploaded local images are not.

The SDK reference is the [official Cloudinary PHP integration documentation](https://cloudinary.com/documentation/php_integration).
