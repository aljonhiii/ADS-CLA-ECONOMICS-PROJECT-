# IS-0001 and IS-0002 integration verification

- Team base: aa3ac4448c755591df889e421a868abc069a0494
- Original feature: cc9d78e7bdd2cff65418faf72b1bd14a63d95cb2
- Local branch: rhaiza/api-sql-integration

## Integrated behavior

Team Main removed the OCR service, document uploads, and parsing actions. The active roster workflow accepts single and bulk manual entries. The integration tests cover ownership, idempotent retries, rollback, and roster exports. The original OCR fixtures and results remain historical evidence for the original feature commit. Any requirement to reintroduce document upload needs a separate product decision.

Finalization uses the rounded weighted percentage and class-specific passing threshold. The shared college scale displays saved Pass, Fail, and Pending outcomes, including classes where the threshold differs from 75%. The reporting views aggregate stored outcomes and distinguish pending from missing grades. Grade exports label incomplete or invalid-weight grades pending. Finalization and grade writes serialize on the class row. The team unlock flow preserves component scores, and grade notifications remain scoped to their recipients.

All six SQL SECURITY INVOKER views were retained. Fixture checks cover JOINs, UNION and UNION ALL, subqueries, DQL, DDL, DML, DCL, TCL, and views. The collection covers roster, grade, and attendance CSV exports. The team layout, faculty account management, read-only recorded attendance, and grade notifications are retained.

## Main validation and defense evidence

**Official defense baseline approved for Main at `36eaaaa`.** All nine RBAC permissions covered. Administrator deletion is unimplemented, so a dedicated deletion safeguard cannot be claimed. Concurrent administrator modifications remain untested.

On 17 December 2026, Main at `36eaaaa` ran on the isolated PHP fixture at `127.0.0.1:8091`. The runner built a synthetic MariaDB schema, applied reporting migration 001 and RBAC migration 002, and used a restricted application account. The operational database was untouched.

| Metric | Previous | Latest |
|---|---:|---:|
| Requests | 122 | 138 |
| Passing assertions | 227 | 270 |
| Failures | 0 | 0 |
| Newman duration | 14.931 s | 19.142 s |
| SQL and migration checks | 35 | 36 |
| State and audit checks | 27 | 34 |

All prior requests retained their HTTP statuses and assertion counts. The [Newman results](../postman/ADS.newman-results.json) contain request names, status codes, counts and timings. The [defense report](defense-evidence.html) includes the SQL and audit checks.

The full administrator updated a scoped profile and replaced student access with faculty access. The suite verified the saved name, email, title, exact grants and audit actor, then checked access after login. All nine permissions remain covered.

| Attempt against the sole full administrator | Observed result |
|---|---|
| Scoped user without administrator management permission | HTTP 403 for update, status change and delete submission |
| Delegated manager downgrades the dean | HTTP 200 with the required full-access warning |
| Delegated manager deactivates the dean | HTTP 302 followed by the protection warning |
| Delegated manager submits an unsupported delete action | HTTP 200 with the account still listed |

The fixture verified one active full administrator before and after the run. The original dean remained active with full access. Only the five successful administrator mutations appeared in the audit log. Main has no administrator deletion handler, so the delete submission tests an ignored action. Concurrent administrator changes were outside this sequential run.

Reproduce from the repository root with `tests/run_validation.ps1 -NewmanModule <local-newman-module-path>`. Use a fresh fixture for each run. Keep the private scratch directory local.

## Historical integration run

| Verification | Result |
|---|---|
| PHP syntax | 40 files passed |
| JavaScript syntax | 2 files passed |
| SQL fixtures on latest schema | 33 checks passed |
| Newman | 83 requests, 161 assertions passed |
| Post-request database state | 18 checks passed |
| Upgrade from the original schema | Team notification migration and reporting migration passed. The seeded notification was preserved, both user reference columns were present, and all six views reported INVOKER. |
| Git whitespace | git diff --check passed |

The final HTTP suite used PHP on 127.0.0.1:18191 and MariaDB 10.4.32 with synthetic schema ads_qa_863f763cbe and a restricted application account. The legacy migration check used synthetic schema ads_qa_1310a0657a. The operational database was outside both runs.

Private machine-local run artifacts are in %TEMP%\ads-fixture-81c65c3ad4d1473c8d664b996fee0ece. The directory includes fixture credentials. Keep it private. The [manual browser checklist](manual-verification.md) remains available for visual verification. Historical Newman and Postman results are in [the original evidence](api-validation.md).
