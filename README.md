# CheckPoint

**Regional Safety Compliance Management System for Healthcare Logistics**

CheckPoint centralizes mandatory safety training, private credential verification, live multi-domain qualification tracking, regional compliance audits, corrective work, and read-only API verification for healthcare logistics hubs.

## Key Capabilities

- **Role-Based Access & Scoping:** Six roles (`Admin`, `Compliance Officer`, `Regional Director`, `Facility Manager`, `Staff`, and API-only `Auditor`) with strict facility, region, and personal boundaries.
- **Organization & Qualification Matrix:** Manage regions, facilities, job roles, safety domains, and mandatory qualifications per job, with live compliance calculations and append-only assessment history.
- **Training Catalog & Progress:** Draft, publish, and archive training courses; track Staff self-enrollment and Compliance Officer completion records.
- **Private Credential Lifecycle:** Secure PDF/JPEG/PNG uploads stored privately outside the web root, protected downloads, append-only review events, and effective-evidence selection that preserves valid approvals during renewals.
- **Expiry Alerts, Audits & Corrective Work:** Automated 30-day renewal warnings and expiry alerts (`Asia/Manila`), immutable facility/regional audit snapshots, assigned corrective findings, and scoped CSV exports.
- **External & Auditor Verification API:** Versioned, read-only Sanctum Bearer-token API for third-party insurers, regulators, and partner integrations (scoped across all active regions or pinned to a single region).

## Tech Stack

- **Backend:** PHP 8.4+, Laravel 13, Fortify, Sanctum, MySQL 8.0+
- **Frontend:** Blade, Tailwind CSS v4, Alpine.js, Vite 8
- **Testing & Quality:** PHPUnit 12, Node test runner (`tests/forms.test.js`), Laravel Pint, GitHub Actions CI

## Quick Start (Windows + Laravel Herd + MySQL)

The Laravel application lives in [`main/`](main/).

1. Ensure **PHP 8.4+**, **Composer 2**, **Node 22.12+**, **MySQL 8.0+**, and **Laravel Herd** are installed and MySQL (`MySQL80`) is running.
2. Create two `utf8mb4` databases in MySQL with dedicated least-privilege users:
   - `checkpoint` (development)
   - `checkpoint_test` (disposable automated test database)
3. Install dependencies and create local environment files (skip copying if they already exist):

```powershell
cd main
composer install
npm ci
Copy-Item .env.example .env
Copy-Item .env.testing.example .env.testing
```

4. Configure `DB_*` and `APP_URL` in `main/.env` and `main/.env.testing` (keep `DB_DATABASE=checkpoint_test` in `.env.testing`).
5. Generate keys, migrate, seed, create an admin account, and build frontend assets:

```powershell
php artisan key:generate
php artisan key:generate --env=testing
php artisan migrate
php artisan db:seed
php artisan checkpoint:create-admin
npm run build
```

6. Link the site in Herd from `main/`:

```powershell
herd link websys2
```

> **Note:** On a fresh local database, `php artisan db:seed` populates 18 Philippine regions/hubs and 1,690 synthetic records (`checkpoint123` password for sample accounts such as `admin@checkpoint.example` and `officer@checkpoint.example`). Synthetic seeding is automatically skipped in production or when accounts already exist.

## Read-Only Verification API (`/api/v1`)

Tokens are issued by an Admin under **Administration > External API access** (`/admin/auditor-tokens`) for either an **External service / integration** (all active regions or one region) or a **Regional auditor account** (pinned to the auditor's region).

| Method | Endpoint | Purpose | Required Ability |
|---|---|---|---|
| `GET` | `/api/v1/verifications/{reference}` | Verify one credential submission (9 safe fields) | `verification:read` |
| `GET` | `/api/v1/employees/{reference}/compliance` | Live employee compliance & qualification states | `compliance:read` |
| `GET` | `/api/v1/facilities/{facility}/compliance` | Aggregate facility readiness summary | `compliance:read` |
| `GET` | `/api/v1/facilities/{facility}/employees` | Paginated compliance summary of active facility staff | `compliance:read` |

All API routes require `Authorization: Bearer <token>` and `Accept: application/json`, enforce inclusive `Asia/Manila` expiry, and apply `120/min/IP` and `60/min/account` rate limits.

## Running Checks & Tests

Run from `main/`:

```powershell
composer validate --strict
php vendor/bin/pint --format agent
npm run build
node --test tests/forms.test.js
php artisan test --compact
```

> Automated tests run strictly against the isolated `checkpoint_test` MySQL database and refuse to run against any other database name.

## Documentation

| Document | Contents |
|---|---|
| [Postman API Testing Guide](main/docs/Postman-Guide.md) | Step-by-step Postman setup, token issuance, all 4 `/api/v1` requests, and security checks |
| [Feature Walkthroughs](main/docs/Walkthroughs.md) | Step-by-step walkthroughs for all workflows, search/filters, API access, and synthetic data |
| [Operations & Recovery](main/docs/Operations.md) | Scheduling, backup/restore rehearsal, monitoring commands, and operational acceptance checks |
| [API Learning Path](main/docs/API-Learning-Path.md) | Detailed API contract, token scoping, error cases, and testing guide |
| [System Specification](main/docs/System-Proposal.md) | Full domain scope, permissions, data model, and business rules |
| [Development Decisions](main/docs/Development-Decisions.md) | Architectural decisions, product experience requirements, and UI review records |
| [Implementation & Verification](main/docs/Implementation.md) | Milestone progress, traceability, and current verification summary |
