# Postman API Testing Guide

This step-by-step guide shows how to test CheckPoint's read-only `/api/v1` verification and compliance endpoints using **Postman** — no PowerShell or CLI required.

---

## 1. Issue an API Token in CheckPoint

1. Open CheckPoint in your browser (`http://websys2.test`) and sign in as an **Admin**.
2. Go to **Administration > External API access** (`/admin/auditor-tokens`).
3. Under **Issue API token**:
   - **Token type:** Choose **External service / integration** (works across all active regions or a single region), or **Regional auditor account** (bound to one active Auditor user and their region).
   - **Region scope:** Choose **All active regions** (easiest for testing any facility/employee) or pick one region to test regional isolation.
   - **Token name:** e.g. `Postman Verification Demo`
   - **Expires on:** Keep the default (30 days ahead) or pick any date up to 90 days ahead.
4. Click **Issue API token**.
5. **Copy the one-time Bearer token** immediately (it looks like `1|aBcDeFgH...` and is only shown once).

---

## 2. Set Up a Postman Collection

1. Open **Postman** and click **New > Collection**. Name it `CheckPoint API v1`.
2. Open the collection's **Variables** tab and add:
   - `base_url` → `http://websys2.test` (Current Value)
   - `token` → paste your copied Bearer token (set Type to **secret** so it stays masked on screen!)
   - `facility_id` → `1` (or any active facility ID from `/facilities`)
   - `credential_reference` → copy a UUID reference from **Documents** (`/credentials`)
   - `employee_reference` → you will get this directly from Request #1 or Request #4 below!
3. Open the collection's **Authorization** tab:
   - **Auth Type:** `Bearer Token`
   - **Token:** `{{token}}`
4. Click **Save** (`Ctrl+S`).

> Every request inside this collection automatically inherits the `Authorization: Bearer {{token}}` header. Just add `Accept: application/json` under **Headers** on each request.

---

## 3. Where to Find Real IDs & References in the Browser UI

You do **not** need the terminal to find test values:
- **`credential_reference`:** Open **Documents** (`/credentials`) in CheckPoint — every row displays its UUID reference right underneath the employee name (e.g. `14fe44c2-46a4-4b28-8a96-a2b73a32ae52`). Copy any one of them!
- **`facility_id`:** Open **Administration > Facilities** (`/facilities`) or hover over any facility edit link (`/facilities/1/edit` → `facility_id` is `1`), or start with `1`.
- **`employee_reference`:** Returned directly in the JSON response of **Request #1** (`Verify a Credential`) and **Request #4** (`List Facility Employees`), and also exported in the **Workforce readiness CSV** report!

---

## 4. Test the 4 API Endpoints

Add these 4 `GET` requests inside your `CheckPoint API v1` collection. On each request, set **Headers** → `Accept` = `application/json` (and keep **Authorization** = `Inherit auth from parent`).

### Request 1: Verify a Credential Submission
- **Method & URL:** `GET {{base_url}}/api/v1/verifications/{{credential_reference}}`
- **Click Send** → Expect **`200 OK`**:
```json
{
  "data": {
    "reference": "14fe44c2-46a4-4b28-8a96-a2b73a32ae52",
    "employee_reference": "8b7c9d10-1234-5678-9abc-def012345678",
    "qualification": "Cold Chain Handling",
    "review_status": "approved",
    "validity": "current",
    "issued_on": "2026-08-13",
    "expires_on": "2027-11-11",
    "reviewed_at": "2026-08-14T09:30:00+08:00",
    "evaluated_on": "2026-12-03"
  }
}
```
> Copy the returned `employee_reference` into your `{{employee_reference}}` collection variable for Request 2!

### Request 2: Check an Employee's Live Compliance Status
- **Method & URL:** `GET {{base_url}}/api/v1/employees/{{employee_reference}}/compliance`
- **Click Send** → Expect **`200 OK`**:
```json
{
  "data": {
    "employee_reference": "8b7c9d10-1234-5678-9abc-def012345678",
    "status": "eligible",
    "duty_status": "Requirements met",
    "required_count": 2,
    "satisfied_count": 2,
    "qualification_percentage": 100,
    "evaluated_on": "2026-12-03",
    "qualifications": [
      {
        "qualification": "Cold Chain Handling",
        "domain": "Healthcare Logistics Safety",
        "state": "satisfied",
        "training_completed": true,
        "expires_on": "2027-11-11",
        "expiring_soon": false
      }
    ]
  }
}
```

### Request 3: Check Aggregate Facility Readiness
- **Method & URL:** `GET {{base_url}}/api/v1/facilities/{{facility_id}}/compliance`
- **Click Send** → Expect **`200 OK`**:
```json
{
  "data": {
    "facility_id": 1,
    "active_staff_count": 9,
    "assessable_count": 8,
    "eligible_count": 2,
    "not_eligible_count": 6,
    "not_assessable_count": 1,
    "compliance_rate": 25,
    "evaluated_on": "2026-12-03"
  }
}
```

### Request 4: List Active Staff Compliance in a Facility (Paginated)
- **Method & URL:** `GET {{base_url}}/api/v1/facilities/{{facility_id}}/employees?per_page=10&page=1`
- **Click Send** → Expect **`200 OK`**:
```json
{
  "data": [
    {
      "employee_reference": "8b7c9d10-1234-5678-9abc-def012345678",
      "status": "eligible",
      "duty_status": "Requirements met",
      "required_count": 2,
      "satisfied_count": 2,
      "qualification_percentage": 100,
      "evaluated_on": "2026-12-03"
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "per_page": 10, "total": 9 }
}
```

---

## 5. Test Security & Error Responses in Postman

| What to Test | How in Postman | Expected Status |
|---|---|---|
| **Unauthenticated request** | Set **Auth Type** to `No Auth` on any request and click **Send** | `401 Unauthorized` |
| **Unknown reference** | Send `GET {{base_url}}/api/v1/verifications/00000000-0000-0000-0000-000000000000` | `404 Not Found` |
| **Cross-region isolation** | Issue a token scoped to **Region 1** and query a facility in **Region 2** | `404 Not Found` |
| **Invalid `per_page`** | Send `GET {{base_url}}/api/v1/facilities/{{facility_id}}/employees?per_page=500` | `422 Unprocessable Content` |
| **Immediate revocation** | In CheckPoint (`/admin/auditor-tokens`), click **Revoke** on your token, then re-send Request 1 in Postman | `401 Unauthorized` |
| **Rate limit** | Exceed `60 requests/min` per account or `120 requests/min` per IP | `429 Too Many Requests` |
