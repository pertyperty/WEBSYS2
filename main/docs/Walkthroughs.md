# CheckPoint: End-to-End Walkthrough

CheckPoint helps healthcare logistics hubs answer a practical question: **Who meets the safety requirements for their assigned work today?** In this walkthrough, Mila Demo joins the Manila hub. She requests a facility and job, an Admin approves them, a Compliance Officer records her training and reviews her evidence, the Facility Manager and Regional Director track readiness, and a regional Auditor verifies a credential through the API. The same hub later goes through an audit and closes a corrective finding.

Each scenario names the roles involved and what you should see. Use separate browser profiles for accounts you need open at the same time. Use the sample dataset and fictional documents throughout.

## 1. Set up the local demo

**Roles involved:** Local operator and Admin.

1. Install PHP 8.4 or later, Composer 2, Node.js 22.12 or later, MySQL 8.0 or later, and Laravel Herd. Start MySQL and create an empty `utf8mb4` database called `checkpoint` with a dedicated local database user. If you also plan to run automated tests, create a separate disposable `checkpoint_test` database and configure `.env.testing` from `.env.testing.example`.
2. From the repository root, install the application dependencies and create `.env` if it is missing:

   ```powershell
   Set-Location main
   composer install
   npm ci
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   ```

3. In `main/.env`, set `APP_ENV=local`, `APP_URL=http://websys2.test`, and the `DB_*` settings for `checkpoint`. Keep `MAIL_MAILER=log` if you want to demonstrate password reset without sending mail.
4. From `main/`, run the following. Run `key:generate` only if `APP_KEY` is empty.

   ```powershell
   php artisan key:generate --no-interaction
   php artisan migrate --no-interaction
   php artisan db:seed --no-interaction
   npm run build
   herd link websys2
   ```

5. Open `http://websys2.test` and sign in with the seeded Admin below. The seed already creates this Admin. If you're setting up an instance without synthetic accounts, `php artisan checkpoint:create-admin` creates an Admin interactively. On a fresh demo database, seed **before** running that command: the standard seeder skips synthetic accounts when any user already exists. For an existing installation, use its existing demo accounts or point a separate local instance at an empty demo database. See [Operations](Operations.md) for operating the application.

**Expected result:** The Admin opens **Overview** and can see seeded people, training, and readiness records across the sample hubs.

### Seeded accounts

The default password for all accounts created by the standard local seed is **`checkpoint123`**. Use it only for the local synthetic dataset. If the dataset was created with a custom password or someone has since changed an account password, use that account's current password.

| Role / fixture | Seeded email | Where to use it |
| --- | --- | --- |
| Admin — Alex Rivera | `admin@checkpoint.example` | All hubs: configure the organization, assign people, manage courses, and issue API tokens. |
| Compliance Officer — Morgan Reyes | `officer@checkpoint.example` | All hubs: maintain requirements, manage courses, record completions, review evidence, and conduct audits. |
| Regional Director — Jordan Cruz 01 | `director.01@checkpoint.example` | NCR: oversee regional readiness, training, audits, findings, and reports. |
| Facility Manager — Taylor Mendoza 01 | `manager.01@checkpoint.example` | Manila Gateway Distribution Hub: monitor staff and expiry alerts, update assigned corrective work, and run reports. |
| Staff — Avery Santos 01 | `staff.01.current@checkpoint.example` | Manila: inspect an existing record with both requirements met when freshly seeded. |
| Auditor — Casey Ramos 01 | `auditor.01@checkpoint.example` | NCR: identify the account when issuing a regional Bearer token. Browser sign-in is disabled. |
| Unassigned Staff — Jamie Flores | `unassigned@checkpoint.example` | Preview the waiting screen without registering a new account. |
| Inactive Staff — Robin Garcia | `inactive@checkpoint.example` | Demonstrate that an inactive account cannot sign in. |

The regional accounts repeat for `01` through `18`: `manager.NN@checkpoint.example`, `director.NN@checkpoint.example`, and `auditor.NN@checkpoint.example`. On a fresh database, `01` is NCR/Manila and `02` is CAR/Baguio. Staff addresses follow `staff.NN.<case>@checkpoint.example`; every numbered hub has the cases below. Expiry dates are relative to when the dataset was seeded, so date-sensitive outcomes can change over time.

| Case | Full example for hub `01` | What to show |
| --- | --- | --- |
| `current` | `staff.01.current@checkpoint.example` | Both required qualifications have current approvals on a fresh seed. |
| `expiring` | `staff.01.expiring@checkpoint.example` | Cold Chain Handling expires 15 days after seeding. |
| `expired` | `staff.01.expired@checkpoint.example` | Cold Chain Handling expired the day before seeding. |
| `pending` | `staff.01.pending@checkpoint.example` | Submitted evidence awaits review. |
| `rejected` | `staff.01.rejected@checkpoint.example` | Evidence was rejected and needs resubmission. |
| `missing` | `staff.01.missing@checkpoint.example` | Training is complete, but evidence is missing. |
| `incomplete` | `staff.01.incomplete@checkpoint.example` | Cold Chain Handling evidence awaits review; training is still incomplete. |
| `renewal` | `staff.01.renewal@checkpoint.example` | Approved Cold Chain Handling evidence remains effective while a renewal awaits review, as long as the approval is current. |
| `observer` | `staff.01.observer@checkpoint.example` | Operations Observer has no job requirements and shows **Assessment incomplete**. |

## 2. Mila registers and gets her first assignment

**Roles involved:** New Staff and Admin. **Accounts:** Mila's new account and `admin@checkpoint.example`.

1. As a signed-out visitor, select **Create account**. Enter `Mila Demo`, a unique demo email such as `mila.demo@example.test`, and a new password with at least 12 characters, including letters and numbers, and confirm it. On repeat runs use a different email. Registration creates a Staff account; there is no public role picker.
2. On **Awaiting your assignment**, select **Manila Gateway Distribution Hub** under **National Capital Region (NCR)** and **Healthcare Logistics Associate**, then click **Request assignment**. Show **Request pending**. Mila can use her profile during review; training and document submission open after placement. Use `unassigned@checkpoint.example` for a quick replay of the waiting screen.
3. As Alex, open **Administration → Accounts → Staff assignment requests**. Check Mila's registration email and placement against your approved roster and click **Approve assignment**.
4. Refresh Mila's **Overview** and open **My readiness**. It now shows her job and the requirements she needs to satisfy. She can open **My documents**, **Course catalog**, and **Training records**; she cannot change her role or assignment.
5. To demonstrate provisioning other roles, register another disposable account and change its role from **Accounts**. A Facility Manager needs a facility; a Regional Director or Auditor needs a region. Admin and Compliance Officer have system-wide access and use neither assignment. An Auditor uses a token issued by Admin, even if the account began through registration. To show deactivation without changing your working demo accounts, use the already inactive fixture.
6. To demonstrate account recovery, use **Forgot password?** from the sign-in screen. With `MAIL_MAILER=log`, find the local reset link in `main/storage/logs/laravel.log` and complete the reset in the demo browser. Use **My profile** for signed-in name, email, and password changes.

**Expected result:** Mila moves from waiting to **Requirements not met** because she now has two required qualifications and neither is satisfied. Compare the seeded Operations Observer if you want to show why **Assessment incomplete** is a different state.

### 2A. A request is withdrawn, declined, or corrected

**Roles involved:** Staff and Admin. **Accounts:** `admin@checkpoint.example` and a newly registered test account such as `kai.demo@example.test`.

1. As Kai, request Baguio Highland Distribution Hub, then notice the offer letter says Manila. Click **Withdraw request**. Check Alex's request queue: the withdrawn item is gone. Kai can submit again without opening another account.
2. Have Kai send a new request with the wrong job. As Alex, choose **Decline with a reason** and write “Your roster lists Healthcare Logistics Associate; please select it and submit again.” Return to Kai to read the reason and try again. Until approval or direct assignment, Kai remains in onboarding.
3. If Alex already has a verified placement, choose **Open account to correct** and save the correct facility and job from **Accounts**. The mismatched request closes, and Kai can open **My readiness**. Staff can also skip the request entirely and wait for this direct assignment.

### 2B. Assign a cohort that spans facilities and jobs

**Roles involved:** Admin and Staff. **Accounts:** `admin@checkpoint.example` and two new accounts, `nora.roster@example.test` and `leo.roster@example.test`.

1. Register Nora and Leo. Have Nora request Manila / Healthcare Logistics Associate. Leave Leo waiting without a request. Alex's approved roster puts Nora in Baguio / Healthcare Logistics Associate and Leo in Manila / Operations Observer.
2. As Alex, open **Administration → Accounts → Import staff assignments**. Download the template, look up the facility and job IDs, and enter one row for each registration email under `email,facility_id,job_role_id`. Use the IDs shown on this instance; IDs may differ between databases.
3. Click **Preview assignments**. Verify the two placement groups and the flag showing Nora's request differs. Read the requested placement next to Nora's name. If the roster is authoritative, click **Assign 2 staff**. If it needs investigation, leave the preview and check with the staffing team first.
4. Open both staff dashboards. Nora sees the Baguio job and Leo sees the observer job. Nora's mismatched request is closed. The job drives readiness; assignment alone does not qualify anyone to work.

**What about 1,000 staff?** Start with an approved roster and have staff register using those email addresses. Upload up to 1,000 rows (512 KB), review the group totals and flagged requests, then confirm once. CheckPoint saves the rows together and records normal compliance history when the assessment changes. Split larger rosters into batches. Keep the individual queue for late hires and exceptions. The roster does not create accounts, transfer existing staff, or grant other roles.

### 2C. Recover from an invalid or stale roster

**Roles involved:** Admin and Staff. **Accounts:** `admin@checkpoint.example`, a second authorized test Admin for the concurrent change, and new disposable Staff accounts.

1. Upload a file containing a correct row and a second row whose email is not registered. The upload identifies the failing row and saves neither assignment. Replace it with a duplicate of the first email and try again; CheckPoint identifies both row numbers and still saves nothing.
2. Preview a corrected two-row roster. In another Admin session, use **Accounts** to assign one of those people. Return and confirm the original preview. It rejects the batch, preserving the newer assignment and leaving the other person unassigned. Remove the assigned row and upload again.
3. Repeat with a new staff request that conflicts with a placement after preview. Confirmation asks for a fresh upload so Alex can review that conflict. Previews belong to the Admin who uploaded them and expire after 15 minutes.

Registration creates a Staff account; an approved assignment determines where that person works and which requirements apply. Compliance Officers review evidence after placement. Facility Managers and Regional Directors track readiness within their scope; they do not approve assignments. If a trusted HR feed or invitation workflow is added later, it can supply the approved roster without merging staffing approval with evidence review.

The roster screen follows [Microsoft Entra's desktop template-and-upload sequence](https://learn.microsoft.com/en-us/entra/identity/users/users-bulk-add) and adds a grouped review for differing requests. The comparison used the published desktop screenshot; mobile behavior was not observed.

## 3. Set the rules for work at the hub

**Roles involved:** Admin and Compliance Officer. **Accounts:** `admin@checkpoint.example` and `officer@checkpoint.example`.

1. As Admin, use **Administration → Regions** and **Facilities** to show how the Manila hub belongs to NCR. Then open **Safety domains** and **Qualifications**. Find **Healthcare Logistics Safety**, **Cold Chain Handling**, and **Workplace Safety Orientation**.
2. Open **Jobs & requirements**, select **Healthcare Logistics Associate**, and show its two mandatory qualifications. Cold Chain Handling requires both training and an expiry date; Workplace Safety Orientation is non-expiring and does not require training. To demonstrate editing without changing the rules for every seeded employee, create a separate demo job and assign its requirements there.
3. Switch to the Compliance Officer and open **Administration → Jobs & requirements**. The Officer can maintain job requirements but cannot manage accounts or organization records. As a dependency check, Admin can inspect deactivation controls; a facility, job, or qualification still in use cannot be deactivated until its dependencies are resolved.

**Expected result:** Mila's job determines her requirements. Changing a job's mandatory qualifications affects the people assigned to that job.

## 4. Mila enrolls; Morgan records completion

**Roles involved:** Staff, Compliance Officer, and Admin. **Accounts:** Mila, `officer@checkpoint.example`, and optionally `admin@checkpoint.example`.

1. As Mila, open **Course catalog → Cold Chain Handling Essentials** and click **Enroll in course**. Open **Training records** and find the enrollment awaiting completion. Staff enroll themselves, and repeating enrollment does not create a second record for the same course.
2. As Morgan, open **Training records**, search for Mila, and expand her enrollment. Enter today's date in `Asia/Manila` and optional feedback such as “Completed the classroom handling exercise.” Click **Save completion**. The date must be on or after enrollment and cannot be in the future; a recorded completion cannot be overwritten.
3. Return to Mila's **Training records**. Show **Completed** and the **Submit evidence** action. Open **My readiness** to show that completed training alone does not satisfy Cold Chain Handling.
4. To demonstrate catalog management, switch to Morgan or Alex and open **Course catalog**. Inspect the seeded draft **Cold Chain Refresher**, published **Cold Chain Handling Essentials**, and archived **Cold Chain Handling Previous Offering**. To demonstrate changes, create a separate draft mapped to Cold Chain Handling, publish it, then archive it. Archiving preserves enrollment history; a course's qualification mapping is locked once someone enrolls.

**Expected result:** Morgan can record completion; Mila can see it and submit evidence. Alex can maintain the catalog but does not record training completion.

## 5. Mila submits evidence; Morgan reviews it

**Roles involved:** Staff, Compliance Officer, and Admin. **Accounts:** Mila, `officer@checkpoint.example`, and optionally `admin@checkpoint.example`.

1. As Mila, open **My documents** or follow **Submit evidence** from her completed training record. Choose **Cold Chain Handling**, select the completed **Cold Chain Handling Essentials** enrollment, enter today's issue date and an expiry date about a year ahead, and attach `main/database/fixtures/synthetic-evidence.png`. Click **Submit for review**.
2. Submit a separate **Workplace Safety Orientation** document. Use the same harmless fixture, leave expiry blank, and omit the training enrollment. The default upload limit is 10 MiB; accepted types are PDF, JPEG, and PNG. Issue dates cannot be in the future and expiry cannot precede issue.
3. As Morgan, open **Documents**, filter to **Awaiting review**, and find Mila's submissions. Open the Cold Chain document, inspect the private attachment and enrollment, select **Approve evidence**, and click **Record review**. To demonstrate rejection and recovery, select **Reject evidence** on the first Orientation submission, give feedback such as “Please upload the full orientation record,” and click **Record review**. Have Mila resubmit and then approve that second submission as Morgan.
4. Show the submission and decision history on the document page. For a quick contrast, open the seeded `incomplete` case as Morgan: Staff can submit while training is in progress, but the Officer cannot approve it until the matching training is complete. Admin can inspect and download evidence, but cannot approve or reject it. Facility Managers and Regional Directors can see readiness and training in scope; they cannot open raw evidence or private review notes.
5. To show renewal without changing Mila's result, use `staff.01.renewal@checkpoint.example`. Open **My documents** and compare the pending renewal with the earlier approved Cold Chain submission. While the earlier approval is still current, a pending or rejected renewal does not displace it. Each new upload has its own reference and review history.

**Expected result:** Mila reaches **Requirements met** when both approvals are effective. Copy the Cold Chain document's reference for the Auditor scenario. The system keeps each review on its own submission and rejects duplicate decisions. Attachments are private and downloads go through authorized application routes.

## 6. Read the same readiness picture at three levels

**Roles involved:** Staff, Facility Manager, Regional Director, Admin, and Compliance Officer. **Accounts:** Mila, `manager.01@checkpoint.example`, `director.01@checkpoint.example`, and either `admin@checkpoint.example` or `officer@checkpoint.example`.

1. As Mila, open **My readiness → History**. Compare the current result with the earlier assessment. History records material changes and preserves the assignment and qualification states as they stood at the time. Staff see their own readiness.
2. As Taylor, the Facility Manager, open **Overview**, then **People** and **Qualification matrix**. Find Mila and compare her with the `expired`, `missing`, and `observer` fixtures. In the matrix, `N/A` means a qualification is not required for that employee's job. Open **Training records** to see the Manila hub's progress.
3. As Jordan, the Regional Director, repeat the comparison for NCR. The seed has one hub per region, so the NCR Director and Manila Manager start with the same hub in scope. With additional NCR hubs, the Director can see them; the Manager remains limited to Manila.
4. As Admin or Compliance Officer, open an employee at Baguio Highland Distribution Hub and copy the employee page URL. Open it as Taylor or Jordan; the application returns `404`. This shows that access is restricted even when someone knows the URL.

**Expected result:** Mila sees her own result, Taylor sees the Manila hub, Jordan sees NCR, and Admin and the Officer can compare across regions. On supported list pages, dropdown filters apply automatically, search follows a short pause, and the URL preserves the applied filters.

## 7. Follow up on an expiring qualification

**Roles involved:** Staff, Facility Manager, Compliance Officer, and local operator. **Accounts:** `staff.01.expiring@checkpoint.example`, `manager.01@checkpoint.example`, and `officer@checkpoint.example`.

1. As Drew (`staff.01.expiring@checkpoint.example`), open **Alerts**. On a fresh seed, Cold Chain Handling is due to expire in 15 days. Compare the notice with the date in **My readiness**. Mark the alert read if you want to demonstrate the control.
2. As Taylor, open **Alerts** and find the warning for Drew. Compare it with `staff.01.expired@checkpoint.example`, whose Cold Chain Handling evidence was already expired when seeded.
3. If you are using an older demo dataset, use the dates shown in the app. To evaluate the current date transitions on demand, run `php artisan checkpoint:reconcile-compliance --no-interaction` from `main/` against the local demo database. Repeating reconciliation does not create another alert for the same recipient, document, and alert type.
4. To finish the renewal story, have Drew submit a new Cold Chain document linked to the completed training record, then have Morgan approve it as in Scenario 5. Reopen the earlier alert to show **No longer current** if the new approval supersedes the old document.

**Expected result:** A warning appears within the 30-day renewal window, followed by an expiry alert once the evidence expires if it is still the relevant document. Evidence remains valid through the end of its expiry date in `Asia/Manila`. Staff and their Facility Manager can act before readiness changes.

## 8. Capture an audit and close a corrective finding

**Roles involved:** Compliance Officer, Facility Manager, Regional Director, and Admin. **Accounts:** `officer@checkpoint.example`, `manager.01@checkpoint.example`, `director.01@checkpoint.example`, and optionally `admin@checkpoint.example`.

1. As Morgan, open **Audits → Capture audit**. Enter a unique title such as `Manila receiving readiness check`, choose **National Capital Region (NCR)** and **Manila Gateway Distribution Hub**, then click **Capture readiness**. To capture the whole region, leave the facility selection at **All facilities in this region**. An empty scope cannot be captured.
2. On the saved audit, use **Assign a finding**. Enter `Confirm receiving log checks`, describe the follow-up, select Manila and **Taylor Mendoza 01**, choose a due date about one week ahead, and click **Assign finding**. For a quick replay without creating an audit, open the seeded Manila audit or the `Review handling records - open` finding.
3. As Taylor, open **Corrective work** and find the assigned item. Add a note such as “Reviewing the last shift's receiving logs,” choose **In progress**, and click **Save update**. After the fictional check, add “Receiving logs checked and the shift checklist updated,” choose **Submit for verification**, and save again.
4. As Morgan, open the **Awaiting verification** finding. Inspect the manager's update, add a verification note, choose **Verify and resolve**, and click **Save update**. If follow-up is needed, use **Reopen**. Officers can reassign within the same facility when another eligible manager is available. Managers cannot verify and resolve their own corrective work.
5. As Jordan, open **Audits** and **Corrective work** to review the NCR snapshot and the finding's outcome. Admin can also inspect the audit and its follow-up. Compare the saved audit with **Overview**: the audit preserves readiness at capture time while the overview continues to change.

**Expected result:** The finding moves from **Open** to **In progress**, **Awaiting verification**, and finally **Resolved**. The audit remains a fixed record, and the finding retains its dated updates.

## 9. Export a scoped report

**Roles involved:** Facility Manager, Regional Director, Admin, and Compliance Officer. **Accounts:** `manager.01@checkpoint.example`, `director.01@checkpoint.example`, and either `admin@checkpoint.example` or `officer@checkpoint.example`.

1. As Taylor, open **Reports**. Choose **Workforce readiness**, select the Manila hub, search for `Mila Demo`, and compare the preview to her **My readiness** result. Click **Download CSV**.
2. Switch report types to **Qualification expiry**, **Training progress**, and **Corrective findings**. Use the findings report to locate `Confirm receiving log checks` and confirm its resolved status. The preview shows up to 25 rows; the CSV exports the matching results in scope.
3. As Jordan, repeat the report for NCR. As Alex or Morgan, compare Manila with Baguio. Open the CSV to check that the active filters were applied and that private attachments, reviewer feedback, and corrective notes are absent.

**Expected result:** Each report answers a different operational question, and both the preview and the download respect the account's scope.

## 10. Verify a credential as the regional Auditor

**Roles involved:** Admin and API-only Auditor. **Accounts:** `admin@checkpoint.example` and `auditor.01@checkpoint.example`.

1. As Alex, open **Administration → External API access**. Choose **Regional auditor account**, select **Casey Ramos 01**, name the token `NCR credential walkthrough`, and choose an expiry date. The default is 30 days and the maximum is 90 days. Click **Issue token** and copy the Bearer token when it is shown; it is displayed only once. The token is pinned to Casey's NCR assignment. The **External service / integration** option is a separate use case and can cover one region or all active regions.
2. In your API client, send `Authorization: Bearer <token>` and `Accept: application/json` to the local instance. Start with `GET /api/v1/facilities` to discover the active facility IDs in Casey's assigned NCR scope (such as the Manila hub). For document verification, use Mila's approved Cold Chain document reference from Scenario 5, or copy a Manila credential reference from **Documents** for a quick replay, then pass the returned `employee_reference` to the employee compliance endpoint.

   | Request | What Casey can verify |
   | --- | --- |
   | `GET /api/v1/facilities` | Paginated active facilities (ID, name, region) within Casey's assigned region scope. |
   | `GET /api/v1/verifications/{reference}` | The submission's review status and date validity, without its attachment. |
   | `GET /api/v1/employees/{reference}/compliance` | The employee's current readiness and required qualification states. Use the `employee_reference` from the verification or facility-employees response. |
   | `GET /api/v1/facilities/{facility}/compliance` | Aggregate readiness for the selected facility. |
   | `GET /api/v1/facilities/{facility}/employees` | A paginated readiness list for active Staff in that facility. |

3. Try the same token with a Baguio facility ID and expect `404`. Back in the Admin session, revoke only the walkthrough token you just issued and retry a previously successful NCR request; expect `401`. Auditor credentials do not open the web workspace, and the API does not expose private documents.

**Expected result:** Casey can independently verify in-scope readiness and credentials using read-only requests. For concrete request examples and response fields, see the [Postman Guide](Postman-Guide.md) or the [API Learning Path](API-Learning-Path.md).
