# IS-0001 and IS-0002 integration verification

- Team base: aa3ac4448c755591df889e421a868abc069a0494
- Original feature: cc9d78e7bdd2cff65418faf72b1bd14a63d95cb2
- Local branch: rhaiza/api-sql-integration

## Integrated behavior

Team Main removed the OCR service, document uploads, and parsing actions. The active roster workflow accepts single and bulk manual entries. The integration tests cover ownership, idempotent retries, rollback, and roster exports. The original OCR fixtures and results remain historical evidence for the original feature commit. Any requirement to reintroduce document upload needs a separate product decision.

Finalization uses the rounded weighted percentage and class-specific passing threshold. The shared college scale displays saved Pass, Fail, and Pending outcomes, including classes where the threshold differs from 75%. The reporting views aggregate stored outcomes and distinguish pending from missing grades. Grade exports label incomplete or invalid-weight grades pending. Finalization and grade writes serialize on the class row. The team unlock flow preserves component scores, and grade notifications remain scoped to their recipients.

All six SQL SECURITY INVOKER views were retained. Fixture checks cover JOINs, UNION and UNION ALL, subqueries, DQL, DDL, DML, DCL, TCL, and views. The collection covers roster, grade, and attendance CSV exports. The team layout, faculty account management, read-only recorded attendance, and grade notifications are retained.

## New isolated run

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
