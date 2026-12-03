# Feature Walkthroughs

This guide collects the end-to-end walkthroughs for CheckPoint's core workflows, automatic search and filtering, and the synthetic local dataset.

## 1. Onboarding and Account Assignment

1. Sign in as an Administrator (created with `php artisan checkpoint:create-admin` or seeded locally).
2. In another browser session, register a Staff account. It lands on **Awaiting your assignment**, with profile access only and no employee features.
3. As Admin, open **Administration > Accounts**, expand the new account, keep the **Staff** role, and assign a **Facility** and a **Job** together.
4. Refresh the Staff dashboard. It shows the assignment and live compliance totals. With required evidence missing, the employee is marked **Requirements not met**; a job with no requirements shows **Assessment incomplete**.
5. Test password reset (reset links are written to `main/storage/logs/laravel.log` when `MAIL_MAILER=log`) and profile/password updates. Staff cannot open `/admin/users` or assign their own role.

> Auditor accounts are blocked from browser login; their access is strictly through the read-only Bearer-token API.

## 2. Organization and Job Requirements

1. As Admin, create or manage **Regions**, **Facilities**, **Safety domains**, **Qualifications**, and **Jobs & requirements** under **Administration**. Qualifications specify whether expiry dates and training completion are required.
2. Open **Jobs & requirements**, select a job, and assign mandatory qualifications grouped by safety domain. Compliance Officers can also maintain job requirements, but cannot manage organization records or user accounts.
3. Open **People** (`/employees`) as a Facility Manager or Regional Director to confirm scoping: managers see only their facility, directors see only their region, and out-of-scope employee URLs return `404`.
4. Attempt to deactivate a facility, job, or qualification still in use: validation explains the dependency to resolve. Records are deactivated rather than deleted so history is preserved.

## 3. Training Catalog and Progress

1. As Admin or Compliance Officer, open **Course catalog** (`/training-courses`) and create a draft course mapped to a training-required qualification. Publish it when ready.
2. As assigned Staff, browse published courses and enroll. Re-submitting retains the single employee/course enrollment. Staff cannot enroll others or mark completions.
3. As Compliance Officer, open **Training records** (`/training-enrollments`) and record a completion date (between enrollment date and today in `Asia/Manila`) plus optional feedback.
4. Completing training does **not** automatically award a qualification; approved, unexpired credential evidence is also required.
5. Archiving a course keeps historical enrollments and completions visible. Once an enrollment exists, the course's qualification mapping is locked and recorded completions cannot be overwritten.

## 4. Credential Documents and Review Lifecycle

1. As assigned Staff, open **Documents** (`/credentials`) and submit a PDF, JPEG, or PNG (`CREDENTIAL_MAX_UPLOAD_KIB`, default `10240` KiB / 10 MiB). Expiring qualifications require an expiry date; issue dates cannot be in the future and expiry cannot precede issue.
2. For training-required qualifications, attach the matching enrollment. Evidence can be submitted while training is still in progress, but approval is blocked until training is marked completed.
3. As Compliance Officer, filter **Documents** to **Awaiting review**, inspect or download the private attachment, and approve or reject (rejection requires feedback). Admin can inspect/download documents but cannot review; managers/directors cannot access raw files or private review notes. Self-review and duplicate decisions are blocked.
4. Submit a renewal as Staff: each upload receives a new private filename, opaque reference, and append-only event log. A pending, rejected, or expired renewal never hides an older still-valid approval.
5. Missing files on disk return `404` on download and cannot receive new approval.

> Private files live under `main/storage/app/private`. Never expose that directory with a public symlink. Downloads are served via authorized routes with `no-store`, `nosniff`, and sandbox headers.

## 5. Live Compliance, Matrix, and Assessment History

1. Open **Overview** (`/dashboard`) to view live scoped totals (**Requirements met**, **Requirements not met**, **Assessment incomplete**, **People in scope**), action queue links, and the compliance rate bar.
2. Open **Qualification matrix** (`/qualification-matrix`) to scan required qualifications across people on the current page. `N/A` means not required by that employee's job (never awarded).
3. Open any employee's readiness page (`/employees/{id}`) and click **History** to inspect append-only material compliance snapshots (retaining assignment names, qualification states, counts, actor/source, and date).
4. Run `php artisan checkpoint:reconcile-compliance` from `main/` to evaluate date transitions and deliver deduplicated expiry alerts. Evidence is valid through its full expiry date in `Asia/Manila`; renewal warnings start 30 days ahead.

## 6. Alerts, Audits, Corrective Work, and Reports

1. **Alerts (`/notifications`):** Assigned Staff and Facility Managers receive one 30-day warning and one expiry alert per qualifying document. Approved renewals mark older alerts as **No longer current** while preserving history.
2. **Audits (`/audits`):** Compliance Officers capture immutable facility or regional snapshots (`Capture audit`). Facility selection follows the chosen region; scopes with no employees cannot be captured.
3. **Corrective work (`/findings`):** Officers assign findings from an audit to an active manager of that facility with a due date. Managers submit dated updates for verification; only an independent Compliance Officer can verify and resolve (or reopen/reassign within the facility).
4. **Reports (`/reports`):** Admin, Compliance Officer, Regional Director, and Facility Manager can preview up to 25 rows and download scoped CSVs (protected against spreadsheet formula injection) for readiness, expiry, training, and findings. Private attachments, reviewer feedback, and corrective notes are excluded.

## 7. External and Auditor API Access

1. As Admin, open **Administration > External API access** (`/admin/auditor-tokens`).
2. Choose **Token type**:
   - **External service / integration:** Read-only access for partner systems (insurers, BI, ERP, compliance integrators), scoped either to **All active regions** or a single active region.
   - **Regional auditor account:** Bound to an active **Auditor** user account and pinned to that auditor's assigned region.
3. Enter a descriptive token name and inclusive `Asia/Manila` expiry date (default 30 days, max 90 days), then copy the one-time Bearer token privately.
4. Query the versioned read-only endpoints with `Authorization: Bearer <token>` and `Accept: application/json`:
   - `GET /api/v1/verifications/{reference}`
   - `GET /api/v1/employees/{reference}/compliance`
   - `GET /api/v1/facilities/{facility}/compliance`
   - `GET /api/v1/facilities/{facility}/employees`
5. Revoking a token (or deactivating/changing an auditor's role or region) immediately returns `401`. Out-of-scope or unknown references return `404`. Rate limits are `120/min/IP` and `60/min/account`.

See [API-Learning-Path.md](API-Learning-Path.md) for detailed request/response walkthroughs.

## 8. Search and Automatic Filtering

People, Accounts, Documents, Corrective work, Course catalog, Training records, Qualification matrix, Audits, and Reports share automatic filtering:
- Dropdown selections apply immediately; text inputs debounce for 400 ms.
- Press `/` on list pages to focus search.
- Applied filters sync to the browser URL so Back/Forward and pagination preserve the query.
- When JavaScript is disabled, standard labeled `GET` forms remain usable.

## 9. Synthetic Local Dataset

On a fresh local/testing database, `php artisan db:seed` runs `CatalogSeeder` (18 Philippine regions/hubs and base catalogs) followed by `SyntheticDatasetSeeder` (1,690 related records across all six roles, eight evidence scenarios, audits, findings, and expiry alerts).

- Default local password for newly seeded sample accounts: `checkpoint123`.
- Sample accounts include `admin@checkpoint.example`, `officer@checkpoint.example`, `director.01@checkpoint.example`, `manager.01@checkpoint.example`, and `staff.01.current@checkpoint.example`.
- Synthetic seeding is blocked in production and skipped whenever accounts already exist.
- To choose a private password interactively on a fresh database, seed catalogs first (`php artisan db:seed --class=CatalogSeeder`) and run `php artisan checkpoint:seed-synthetic --private-password`.
- To update legacy starter locations in an existing database without resetting it, run `php artisan db:seed --class=PhilippineOrganizationSeeder`.
