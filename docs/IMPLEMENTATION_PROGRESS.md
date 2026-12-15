# Implementation Progress — Sentanu Jaya ERP

Branch: `feat/sidebar-collapse-navigation-new`
Latest committed code under current work: `422dea1bb94c5b9d5de96c8a22cb56c2236f1d9f`
No new branch was created.

Latest local changes awaiting commit: PostgreSQL audit archive LOB test compatibility and Price List Line audit E2E regression coverage. Focused backend and target browser tests pass locally; remote CI must rerun after push.

## Recent completed work

- Customer Acceptance E2E validates HTTP 200 and response states `SUBMITTED` / `POSTED`.
- English category descriptions and the master ERP user guide have been updated; category seeder namespace syntax was corrected.
- Responsive collapsible sidebar, NumericInput Price List regression coverage, warehouse dropdowns, invoice logo/A4 print checks, and earlier workflow improvements remain implemented; do not rework without a reproducible defect.
- `docs/API_PERMISSION_MATRIX.md` was corrected to match the centralized `User::hasPermission()` grants and controller-specific authorization behavior.
- Added automated regression tests to `UserManagementSecurityTest` to verify every centralized permission grant/denial for STAFF, ADMIN, and OWNER; developer-role bypass; and deny-by-default behavior for unknown roles.

## CI verification

For commit `b8c4bd5`, all three workflows passed:
- Sentanu Jaya CI: PASS — https://github.com/galiiih/SentanuJaya/actions/runs/45941398076
- PHP & PostgreSQL Tests: PASS — https://github.com/galiiih/SentanuJaya/actions/runs/45941398114
- Browser E2E: PASS — https://github.com/galiiih/SentanuJaya/actions/runs/45941398043

The permission regression test commit `3283a3a` was pushed after those checks. Its CI must finish successfully before this new test suite is considered verified.

## Permission review findings

- STAFF has delivery view/create but not submit/deliver/cancel; PO view/create/edit; acceptance view; return view; master view; and documentation view.
- ADMIN has operational submit/deliver, acceptance and return posting, invoice create/view, master management, reports, and documentation management/publishing.
- OWNER additionally has posted-delivery cancellation and invoice approval. Current code grants `documentation.publish` to ADMIN but not OWNER; this distinction is documented rather than silently changed.
- Existing API tests cover STAFF mutation denial across 17 master resources and user-management restrictions. The new tests lock down the full centralized role-permission matrix. Browser-level role navigation and endpoint-specific negative-path tests remain open.

## Documentation translation findings

- `ErpDocumentationCategorySeeder` updates categories only.
- The repository contains the `erp_documentation` table migration, but no dedicated article seeder/content source was found in the checked repository tree.
- Database-resident articles cannot safely be translated without their actual content. This task is blocked pending an export/source from the target database.
- Full UI language consistency remains open.

## Open issues / UAT

1. Master Data blank screen after save: unresolved. Existing CRUD tests cover selected entities and sequences only. Reproduce the affected entity and exact action sequence before root-cause changes.
2. Verify NumericInput behavior across remaining modules; retain the Price List fix unless a concrete regression is reproduced.
3. Translate database articles after receiving/exporting their actual content.
4. Complete English UI consistency review.
5. Run realistic end-to-end business UAT: Customer PO → customer-owned goods → production → QC (accepted/rejected quantities) → Surat Jalan → Invoice → Payment.
6. Expand role/permission tests to browser navigation and endpoint-specific business actions.
7. Verify actual business document templates and browser print output with business data and Owner review.
8. Complete production readiness: VPS/environment/secrets, storage, queues, logs, monitoring, backup/restore, opening data, training, and Owner sign-off.

## Business and production safeguards

- Revenue should reflect delivered and customer-accepted `qty_ok`; rejected quantity is excluded.
- One Surat Jalan per Invoice.
- Do not merge to `main` or deploy to production before UAT and Owner sign-off.
- Keep work on `feat/sidebar-collapse-navigation-new`; no duplicate branch.

## Additional backlog — Master Data Bulk Import / Export

- [ ] Provide **Import** and **Export** actions independently on each Master Data table/page, not one shared import/export action for the whole Master Data module.
- [ ] Separate import/export flows for Customers, Items/Services, Price Lists, Materials, Warehouses, Branches, Units, Item Categories, Material Categories, Customer Contacts, and every other table actually exposed in Master Data.
- [ ] Each table's import must use its own downloadable Excel template/schema and accept that table's supported Excel format; validate required fields, data types, unique codes, references, and duplicates before committing rows.
- [ ] Import UX: select file → validate → show preview and row-level errors → user confirms → import; avoid silently skipping invalid rows. Use transactional behavior or clearly report rows accepted/rejected.
- [ ] Export action must export the current table's data with stable column headers and suitable Excel formatting; honor active search/filter where applicable, and distinguish exporting filtered results from all records.
- [ ] Include only safe, editable business fields in exports; omit internal IDs, secrets, audit fields, and computed/system-only fields unless specifically required for a reliable relationship import.
- [ ] Provide a per-table template download and an export of existing records. Keep import and export independent so users can use either action.
- [ ] Confirm final column mappings and relationships against current backend schemas and API contracts before implementation; do not assume the earlier workbook is a production-ready import schema.
- [ ] Add automated tests for each table's import/export endpoint and UI actions, including permissions, invalid rows, duplicate codes, empty data, filtered exports, and regression coverage for existing CRUD.
- [ ] Complete role permission checks and UAT before enabling bulk import/export for business users.

Template file prepared in the conversation: `SentanuJaya_MasterData_Import_Template.xlsx`. It is a preparation template only; it does not directly import data into the ERP. Column mapping must be confirmed against the live schema before implementing the importer.

## Progress update — Master Data Import / Export (2026-11-28)

Initial per-table CSV controls have been added to `frontend/src/components/MasterDataPage.tsx` on the existing branch:

- Import, Export, and CSV Template actions follow the selected Master Data table (Company, Branch, Customer, Customer Contact, Customer Item, Price List, Price List Line, UOM, Material, Warehouse, Supplier).
- Import checks that the expected table-specific headers are present and previews up to five rows before confirmation.
- Import uses each existing table's create API, reports successful and failed rows, and refreshes the table after processing. It does not overwrite existing records.
- Export requests data page-by-page and exports the configured business fields, including relation keys needed to re-import linked rows.
- Import/Export controls are shown to ADMIN/OWNER only, consistent with existing master-management permissions.

Important limitations; do not mark this feature production-ready yet:

- Current import/export format is **CSV UTF-8**, not native XLSX. CSV can be opened/saved in Excel; native XLSX parsing/writing is still required if the user expects direct .xlsx upload/download.
- Import currently commits row-by-row through existing create endpoints, not as one atomic transaction. The UI reports partial success/failure; it must not claim all-or-nothing behavior.
- The preview is not a full backend validation phase; validation occurs as each create request is submitted. A true preflight validation endpoint with row-level errors is still desirable.
- Export follows API pagination, but current page has no filter-aware export option. Add this if table search/filter controls are introduced.
- Frontend build/typecheck, UI tests, API tests, and actual browser UAT have not been run for these commits. Verify these before enabling the feature for business users.
- The earlier workbook `SentanuJaya_MasterData_Import_Template.xlsx` is a separate preparation artifact and is not directly accepted by this CSV-only implementation. Keep its column mapping aligned with the backend API before native Excel support is added.

Implementation follow-up: CSV import state is cleared when switching Master Data tabs, preventing a pending file from being applied to the wrong resource. Latest UI change commit: `0294b490c8af0dd20763d4519d09ad896fbe3308`. The branch has no CI status attached to these direct commits yet; frontend build and browser tests remain unverified.


## Progress update — Master Data schema alignment and CSV preflight (2026-11-28)

Status: IN_PROGRESS — the CSV workflow has stronger schema alignment and client-side preflight, but native XLSX and server-side atomic import are still outstanding.

- Reviewed the actual Laravel store() validation rules for Company, Branch, Customer, Customer Contact, Customer Item, Price List, Price List Line, UOM, Material, Warehouse, and Supplier.
- Corrected per-table import/export columns to match accepted API fields. This fixes mismatches such as Customer company_name (not legal_name), Contact position (not title), and includes previously omitted business fields such as Customer billing/shipping addresses, item UOM/value, Price List expiry, Price List Line pricing details, and Material stock/UOM settings.
- Excluded company_id from Price List, Material, and Supplier import templates because their current API controllers assign the single-tenant company automatically.
- Added preflight checks for exact/duplicate/unknown headers, malformed CSV quoting, required fields, booleans, numeric/integer ranges, UUID syntax, dates, email, duplicate codes within the file, warehouse branch+code duplicates, and Price List expiry before effective date.
- Import confirmation is disabled when preflight detects errors. Server validation remains authoritative; API failures can still cause partial success because records are currently created one-by-one.
- Warehouse duplicate detection follows the backend scoped uniqueness rule (branch_id + code), not global code uniqueness.

Commits:
- 07ea707679d2e6e4ed762871db6631bbd0a045e4 — align table fields and add CSV row validation.
- 044a70a7d08cb292a7218395098cb04fbcc0a32d — respect warehouse scoped code uniqueness.

Not yet verified:
- Frontend TypeScript/build and lint.
- Automated tests and browser UAT.
- Existing database duplicate/reference checks during preflight.
- Native .xlsx import/export. No XLSX library currently exists in frontend/package-lock.json, and backend Composer dependencies do not include PhpSpreadsheet. Do not disguise CSV/XML as XLSX; add a maintained XLSX implementation with its lockfile and tests before advertising native Excel support.
- Atomic/batch import with server-side validation remains outstanding.

Next actions:
1. Add a maintained XLSX reader/writer and generate actual .xlsx template/export files; keep CSV compatibility if useful.
2. Add server-side preflight/batch validation and transactional import or explicitly retain and communicate partial-import semantics.
3. Add automated coverage for all 11 resources, including required fields, relations, duplicate constraints, invalid data, permissions, empty exports, and pagination.
4. Run frontend build/lint, backend tests, and browser UAT; record actual results before marking this feature DONE.


## Progress update — Master Data validation and payment concurrency regression (2026-11-28)

Status: IN_PROGRESS — schema-aligned CSV import and client-side preflight are implemented; native XLSX, server-side atomic import, and complete Master Data UAT remain open.

Master Data changes:
- Corrected import/export field mappings against all 11 Laravel master-data store() controllers.
- Added CSV preflight for header correctness, malformed quoting, required values, booleans, numeric/integer ranges, UUIDs, dates, email, in-file duplicates, warehouse branch+code uniqueness, and Price List date order.
- Invalid rows now block the import confirmation action.
- Added Playwright E2E coverage for invalid Customer CSV preflight in frontend/e2e/master-crud.spec.ts.
- The importer still creates records sequentially through existing APIs. Server-side validation can still reject individual rows after earlier rows were created; it is not atomic.

Payment concurrency regression found by CI:
- PostgreSQL test exposed a race: two concurrent requests with the same idempotency key could both pass the initial lookup; the second request then failed the duplicate reference check after waiting for the customer lock.
- PaymentService now rechecks the idempotency key after acquiring the customer row lock and before duplicate-reference validation. Matching retries return the original payment; mismatched payloads still return an idempotency validation error.

Latest commits:
- 07ea707679d2e6e4ed762871db6631bbd0a045e4 — Master Data schema mapping and CSV validation.
- 044a70a7d08cb292a7218395098cb04fbcc0a32d — warehouse scoped duplicate check.
- 10951047e65148673e7ed6ffaf4225eb165d2100 — Master Data preflight E2E test.
- 04327f6acc159dba4f8869e74b4ca5214e197fcf — CSV fixture line-ending correction.
- 6985eed807d050eb3799cf5f81bb6326fba0b126 — Payment idempotency concurrency fix.

Verification for commit 6985eed807d050eb3799cf5f81bb6326fba0b126:
- Sentanu Jaya CI: PASS (frontend TypeScript/production build, lint, backend PHPUnit).
- PHP & PostgreSQL Tests: PASS — 181 tests, 1,250 assertions. The previously failing PostgresPaymentConcurrencyTest now passes.
- Browser E2E: print-document tests PASS; login-intro and full browser suite were still running when this progress note was prepared. The new Master Data preflight E2E test has not yet been confirmed by a completed full-suite run.

Remaining work:
1. Add a maintained XLSX reader/writer and update package.json plus package-lock.json. Current frontend has no XLSX dependency; backend Composer has no PhpSpreadsheet. Keep CSV support and do not fake an XLSX file extension.
2. Add server-side preflight/batch validation and transactional import, or explicitly preserve and communicate partial-import behavior.
3. Add coverage across all 11 Master Data resources, including permissions, reference integrity, database duplicates, invalid rows, empty exports, and pagination.
4. Complete browser E2E/UAT for Master Data Import/Export and record final CI results.
5. Mark this feature DONE only after native Excel, tests, and business UAT are verified.


## Progress update — Native XLSX Master Data import/export (2026-11-28)

Status: IN_PROGRESS — native XLSX files are now generated and accepted by the Master Data workflow. Full Excel interoperability, atomic server-side import, and business UAT remain open.

Implemented:
- Added frontend/src/utils/xlsx.ts: dependency-free Office Open XML workbook writer and XLSX reader. Writer creates a valid ZIP-based .xlsx workbook with inline strings; reader handles ZIP Store and Deflate entries, workbook relationships, first worksheet, shared strings, inline strings, booleans, and numeric values.
- Master Data Export and Template now download actual .xlsx files for the selected one of 11 tables. Import accepts .xlsx and retains CSV UTF-8 compatibility.
- Excel date serials in known date columns are converted to YYYY-MM-DD before the existing preflight validation and API payload mapping.
- XLSX safety limits: 25 MB input file, 200 archive entries, and 60 MB total uncompressed content; archive paths are checked before reading.
- Added Playwright coverage that downloads the Customer XLSX template, checks the ZIP signature/workbook parts and header content, then re-imports the template to verify the reader can parse it.
- No package.json/package-lock.json changes were needed because the XLSX implementation uses browser APIs and a small in-repository ZIP/OpenXML implementation. No fake .xlsx extension is used.

Latest commits:
- 0bd0ce31169fc5eb8e6c298ee29041d822b9bda5 — XLSX reader/writer utility.
- 06b1a16e4ea24c132c154c19a0389d73c712742f — connect XLSX import/export to Master Data.
- accca6c7d59dfbbbdc6d4e3be47ec140cf614854 — fix typed Blob buffer for TypeScript 6.
- 81ac689cb522c28f4b853bda6b0b918b60b119a2 — add XLSX template/import E2E coverage.
- 9884d6916e7845d0806c0e8798cebfd5954a770d — correct XLSX E2E test flow.
- a6abdb81749bdc04a5021ae5f785609c2b6b5579 — remove stray E2E assertions.
- 53f380764a144e5c1a4f59ce9652dcb820a140e8 — clean sheet-name sanitization lint warning.

Verification for 53f380764a144e5c1a4f59ce9652dcb820a140e8:
- Sentanu Jaya CI: PASS — TypeScript and production build; oxlint.
- Backend PHPUnit: PASS.
- PHP & PostgreSQL tests: PHPUnit step PASS.
- Browser E2E: Surat Jalan and Invoice print browser tests PASS. Login intro browser tests were still running when this progress note was written; the full browser E2E suite had not started yet. The new Master Data XLSX E2E test therefore is not yet confirmed by a completed run.
- The previous lint failure on commit 9884d691 was caused by leftover assertions after the new E2E test block. The stray lines were removed and the latest CI build/lint passed.

Known limitations / remaining work:
1. The XLSX reader currently reads the first worksheet only. Multi-sheet workbooks are not imported.
2. The E2E test verifies generated XLSX ZIP structure and self-read of the exported template. Real Microsoft Excel/LibreOffice round-trip and a compressed third-party workbook still need explicit coverage/UAT.
3. Client-side preflight checks file structure and basic values but does not query existing database references or duplicate records.
4. Import still creates records sequentially through existing endpoints. Failures can leave earlier rows committed; atomic batch import is not implemented.
5. Add server-side preflight/batch validation and transactional import, plus coverage for all 11 tables, permissions, reference integrity, existing database duplicates, invalid rows, empty exports, and pagination.
6. Complete the currently running browser workflow and perform business UAT before marking this feature DONE.


## Progress update — Atomic Master Data batch import (2026-11-28)

Status: IN_PROGRESS — server-side transactional import and frontend batch integration are implemented; CI verification and full Master Data interoperability/UAT remain open.

Implemented:
- Added `POST /api/v1/master-data/import/{resource}` for the 11 supported import resources: companies, branches, customers, customer_contacts, customer_items, price_lists, price_list_lines, uoms, materials, warehouses, and suppliers.
- The endpoint enforces `master.manage`, rejects unsupported resources, validates a non-empty batch of at most 500 rows, and runs the complete batch in one database transaction.
- Each row is delegated to its existing resource controller `store()`, preserving existing Laravel validation, permission checks, default-company behavior, and model creation rules rather than maintaining a second copy of business validation.
- A validation or database constraint failure identifies the spreadsheet row (header is row 1), returns a structured 422 response, and throws out of the transaction so all earlier rows are rolled back. Successful imports return the resource, created count, and IDs.
- Updated Master Data frontend import to submit one batch request. Success clears the preview and reloads data; failure keeps the preview available and displays the failing row and validation detail.
- Added backend feature tests for successful multi-row import, rollback when a later row is invalid, STAFF permission denial, unsupported resource, and the 500-row limit.

Files changed:
- `backend/app/Http/Controllers/Api/V1/MasterDataImportController.php`
- `backend/routes/api.php`
- `backend/tests/Feature/Api/V1/MasterDataImportApiTest.php`
- `frontend/src/components/MasterDataPage.tsx`

Relevant commits:
- `f93e63a4ded8e5c4b63ef019a74a1ba5c901ea6e` — initial atomic import controller.
- `d544522c8ca79ecbe721b8c3c0224bfdbed70286` — backend batch import tests.
- `8efa91fc3013b02ed25693d2996e9130d666b20a` — register batch import route.
- `0d3461739bd2b626e3416f6f7a34bb4701523744` — connect frontend to batch endpoint.
- `e9fba2b860b7da2cd86ccffacf242567f8535c7f`, `8491bba0fce3ab6eeb37f509591f47221963956d`, `4fcffd13d47b11ddbeb98c862373c096f20da7c2`, `6955f040df43986ac30739abea8afb48b51cb769` — correct PHP namespace escaping, route syntax, and frontend error formatting.

Verification:
- GitHub Actions runs for HEAD `6955f040df43986ac30739abea8afb48b51cb769`:
  - Sentanu Jaya CI: queued/pending at the time of this update.
  - PHP & PostgreSQL Tests: in progress; PHPUnit result not yet available.
  - Browser E2E: in progress; full browser result not yet available.
- The earlier browser workflow run `46112614853` was cancelled before the full browser suite completed. Print tests and login intro passed before cancellation, but this does not verify the new import workflow.
- Do not mark this feature DONE until the new backend tests and all relevant CI checks pass.

Remaining work:
1. Confirm CI for the atomic batch endpoint, including PostgreSQL rollback and permission tests; fix any failures before continuing.
2. Add or extend E2E coverage for successful multi-row import and rollback/error feedback in the UI.
3. Verify XLSX interoperability with a real Excel/LibreOffice-produced workbook, including compressed third-party XLSX input.
4. Expand backend and UI coverage for all 11 resources, especially foreign-key references, database-level duplicates, warehouse branch-scoped uniqueness, empty exports, and pagination.
5. Perform Master Data UAT and record the outcome before marking Import/Export DONE.


## Progress update — Master Data XLSX + atomic batch verification (2026-11-29)

Status: IN_PROGRESS — implementation and CI/browser verification are green; external workbook interoperability and business UAT remain open.

Latest branch state:
- Branch: `feat/sidebar-collapse-navigation-new` (no branch change).
- HEAD: `a9d5c9b63733f0e4fe63473aee5ef513b04dfdfb` — `fix(e2e): preserve XLSX filename during template re-import`.

Root cause and correction:
- The first full Browser E2E attempt failed in the XLSX template re-import assertion. The test was not reliably preserving the downloaded template's filename/extension through the file-input re-upload, so the import path did not exercise the intended XLSX parser behavior and the expected empty-template validation message was not observed.
- Updated the E2E re-import setup to preserve the exact downloaded filename. This keeps the .xlsx extension intact and tests the correct parser branch; no production import validation was weakened to satisfy the test.
- The rerun on HEAD `a9d5c9b` passed the complete Browser E2E workflow.

Verification on HEAD `a9d5c9b63733f0e4fe63473aee5ef513b04dfdfb`:
- Sentanu Jaya CI: PASS — backend PHPUnit, frontend TypeScript/production build, and lint.
- PHP & PostgreSQL Tests: PASS.
- Browser E2E: PASS — print Surat Jalan/Invoice, login intro, and full browser suite, including Master Data XLSX template/import and atomic batch success/rejection feedback.
- The earlier run `46116578767` failed at the XLSX re-import test; the follow-up run `46122395411` passed. CI run `46122395381` and PHP/PostgreSQL run `46122395414` also passed.

Current feature state:
- Native XLSX generation/import and atomic batch import are implemented for all 11 supported Master Data resources.
- Server-side batch is transactional, limited to 500 rows, enforces `master.manage`, and reuses each resource controller's validation/store behavior.
- E2E covers customer batch submission as one request and UI retention/row-specific feedback on a rejected batch.
- Do not mark feature DONE yet: the automated XLSX test currently verifies the generated workbook structure and parser self-read. A genuine Excel/LibreOffice-produced compressed workbook round-trip and Owner/business UAT are still required.
- Existing known constraints remain: only the first worksheet is imported; client preflight cannot detect existing DB references/duplicates before submission (server validation/constraints remain authoritative); broader test matrix for all 11 resource foreign keys/database duplicates, empty exports, and pagination remains incomplete.

Next:
1. Add a realistic compressed XLSX fixture produced by an independent OpenXML writer (or verify an Excel/LibreOffice-generated workbook) and test import compatibility.
2. Expand targeted coverage for all 11 resource schemas and DB-level duplicate/reference failures, ensuring failed batches fully roll back.
3. Perform Master Data Import/Export UAT with actual business data and confirm template columns with Owner.
4. Update this file again with actual outcomes; only then mark this feature DONE.


## Progress update — Independent compressed XLSX fixture verification (2026-11-29)

Status: IN_PROGRESS — the independent compressed workbook parser test is now verified in CI; broader resource constraint coverage and business UAT remain open.

Branch verification:
- Branch remains `feat/sidebar-collapse-navigation-new`.
- HEAD: `ee4e0cf875ecb559ee62dbc923e0c13ef16ecde2` — `test: cover compressed shared-string XLSX imports`.
- No branch was created or switched.

New interoperability regression test:
- Added a minimal third-party-style XLSX fixture generated independently with Python's standard ZIP/OpenXML support, using ZIP Deflate compression and a sharedStrings table rather than the app's own workbook writer.
- Added Browser E2E coverage in `frontend/e2e/master-crud.spec.ts` that verifies the fixture uses Deflate, uploads it through the Customer import flow, and checks that the parser preview displays the expected customer code and name.
- Fixture: `frontend/e2e/fixtures/external-compressed-customer.xlsx.base64`.
- This is stronger than the prior export-and-self-read test because the fixture was not produced by the app's XLSX writer. It still does not replace an actual Microsoft Excel/LibreOffice workbook UAT.

Verification for HEAD `ee4e0cf875ecb559ee62dbc923e0c13ef16ecde2`:
- Browser E2E run `46230357406`, job `141244575085`: PASS.
- Browser steps passed, including Surat Jalan/Invoice print tests, login intro tests, and the full browser E2E suite containing the compressed shared-string XLSX import test.
- Sentanu Jaya CI run `46230357448`: PASS (frontend build/lint and backend PHPUnit).
- PHP & PostgreSQL run `46230357436`: PASS.
- Therefore the new compressed shared-string XLSX fixture test is confirmed executed and passed; it is no longer pending.

Remaining work:
1. Test an actual Excel or LibreOffice-produced workbook with business-shaped Customer data; record application/version and round-trip outcome.
2. Expand targeted backend tests across all 11 resources for valid references and database-level duplicate/foreign-key failures; specifically prove a later DB constraint failure rolls back earlier batch rows.
3. Cover empty export and pagination/filter behavior where supported, and verify resource-specific import/export UI actions.
4. Complete Owner/business UAT against actual Master Data records and confirm final template columns.
5. Keep feature IN_PROGRESS until these remaining checks are complete; do not merge or deploy without authorization.


## Progress update — Batch import resource validation coverage (2026-11-29)

Status: IN_PROGRESS — all 11 resource validation paths now have backend regression coverage; full Browser E2E is running for the latest test change.

Latest implementation/test commits:
- `8a1ea08b` — add DB duplicate-code rollback regression for Company batch import.
- `28412d41` — initial test iterating all 11 supported resource validators.
- `cc772647` — improve assertion diagnostics to identify the resource and response.
- `2c364b29` — correct test fixture row shape so each resource reaches its own store validation.

Root cause of the new test's initial failure:
- The first iteration sent an empty row `[]`.
- Laravel's outer payload rule `rows.* => required|array` rejected the empty array before the controller's row loop; response was `Invalid import payload` with `rows.0` required, so no per-row error number could be produced.
- This was a test setup issue, not a failure in the resource-specific import behavior.
- Corrected the fixture to send a non-empty sentinel field `__invalid=test`. This passes the outer array presence rule and then triggers each resource's existing required-field validation. No production validation or business behavior was changed.

Coverage added:
- A single targeted feature test exercises all 11 supported resource routes: companies, branches, customers, customer_contacts, customer_items, price_lists, price_list_lines, uoms, materials, warehouses, and suppliers.
- Each invalid row must return HTTP 422, `success=false`, and row number 2, verifying mapping and row-error wrapping.
- The duplicate Company code test verifies that a later duplicate-validation failure rolls back the earlier successful row while preserving the pre-existing Company. This is validation-layer rollback coverage, not a simulated database unique-constraint race; genuine DB constraint-failure coverage remains open.

Verification for commit `2c364b2904db4852942b9826866b8cab44d4dc6f`:
- PHP & PostgreSQL run `46237135904`: PASS.
- Sentanu Jaya CI run `46237135937`: PASS (backend PHPUnit, frontend TypeScript/production build, lint).
- Browser E2E run `46237135935`: still IN_PROGRESS at the last check; integration tests and seed restore completed, frontend dependency install in progress. Do not treat Browser E2E as passed until the run finishes.

Remaining:
1. Finish and record Browser E2E for the all-resource test commit.
2. Add foreign-key/reference failure rollback and branch-scoped Warehouse duplicate behavior coverage; distinguish controller validation failures from genuine database constraint failures.
3. Validate Excel/LibreOffice workbook and perform Master Data Owner UAT.
4. Keep Import/Export IN_PROGRESS; no merge/deploy without authorization.


## Progress update — Latest Master Data batch validation CI (2026-11-29)

Status: IN_PROGRESS — all current automated checks passed for the latest validation-coverage changes; remaining work is targeted reference/database constraint coverage and business UAT.

Branch/HEAD verification:
- Branch: `feat/sidebar-collapse-navigation-new` (unchanged; no branch created or switched).
- HEAD at verification: `e131cc21699568e0f8d669aed71f7dafc4140dc9` — `docs: clarify import rollback test coverage`.

Latest workflow results for the current HEAD:
- Sentanu Jaya CI run `46237272413`: PASS.
- PHP & PostgreSQL run `46237272511`: PASS; the PostgreSQL PHPUnit job completed successfully.
- Browser E2E run `46237272449`: PASS; complete browser workflow finished successfully, including Master Data import/export coverage.

This confirms the all-11-resource validation test and corrected sentinel-row fixture are green on the current branch. The duplicate Company rollback test remains accurately classified as validation-layer rollback, not a genuine database unique-constraint failure.

Next task:
1. Add a meaningful rollback regression where a valid earlier row is followed by a row that fails a reference/foreign-key or database constraint, and verify the earlier row is absent after rollback. First inspect actual schema/controller validation to select a constraint that is not preempted by application validation; do not label validation rejection as DB constraint coverage.
2. Add Warehouse branch+code scoped duplicate cases (same branch rejects; different branch permits) only if current tenant/company and branch setup supports this scenario.
3. Keep actual Excel/LibreOffice business workbook and Owner UAT as external acceptance items; do not mark Import/Export DONE until those are completed.

## Progress update — Master Data export pagination and empty dataset regression (2026-11-29)

Status: IN_PROGRESS — new export regression tests are committed; frontend CI and PHP/PostgreSQL tests passed, while Browser E2E is still running.

Completed before this update:
- Warehouse batch rollback test and branch-scoped duplicate behavior were added in commit `1a6733b19696a342bad426fc8e93ea8db729cb0b`.
- All three workflows passed for that commit: Sentanu Jaya CI, PHP & PostgreSQL Tests, and Browser E2E.
- Added E2E tests in commit `e5c09461ccd0391d433476f041e0065a268bd0f0`:
  - Export follows API pagination and includes data from both page 1 and page 2.
  - Export with an empty table still downloads an XLSX with column headers.
- CI for `e5c0946`: Sentanu Jaya CI PASS; PHP & PostgreSQL Tests PASS. Browser E2E had passed backend integration and frontend TypeScript/production build and was still at Playwright Chromium installation when last checked; the new export tests have not yet been confirmed by a completed Browser E2E run.

Next:
1. Confirm Browser E2E on `e5c0946`; investigate/fix if either new export test fails.
2. Review whether export should honor active filters if/when Master Data filtering is implemented; current export requests all pages for the selected resource.
3. Perform actual Excel/LibreOffice workbook round-trip and Owner/business UAT for Master Data Import/Export. This requires an actual workbook and business acceptance; automated OpenXML fixture coverage does not replace it.
4. Keep Import/Export IN_PROGRESS until UAT and final template-column approval are recorded.

## Progress update — Export regression CI confirmation and review (2026-11-29)

Status: IN_PROGRESS — the export pagination and empty-dataset regression tests are now confirmed passing in CI on `40b162ba71d67f63cf777674a6f93e5ceff90f4e`. Excel/LibreOffice interoperability and business UAT remain open, so Master Data Import/Export is not DONE.

CI evidence for `40b162b` (all three workflows completed on the same commit SHA):
- Browser E2E: PASS — https://github.com/galiiih/SentanuJaya/actions/runs/46253669784. Backend invoice/payment integration 25 passed (118 assertions); print tests 2 passed; login intro 11 passed; full browser suite 62 passed, 1 skipped (`numeric-input.spec.ts` legacy PO case, skipped by the test itself). The three export tests (XLSX template, every API page, header-only empty export) and the compressed shared-string import test all executed and passed.
- Sentanu Jaya CI: PASS — run `46253669787`.
- PHP & PostgreSQL Tests: PASS — run `46253669775`.

Root cause of the earlier "cancelled" Browser E2E runs (`e5c0946`, `b8f611e`):
- Not a Playwright Chromium installation failure and not an application defect. `.github/workflows/browser-e2e.yml` sets `concurrency: cancel-in-progress: true` per branch, so every newer push cancels the older Browser E2E run. The runs were superseded by the following documentation commits.
- Practical rule: after pushing a code change, do not push again until its Browser E2E run finishes (about 30 minutes), otherwise the run is cancelled again and the new tests stay unconfirmed. Documentation-only pushes also cancel an in-flight run.

Code review of export (`MasterDataPage.tsx` `handleBulkExport`, `utils/xlsx.ts`) — no defect requiring a change was found:
- Export loops over every API page until `last_page`, using `per_page=200`; the loop is bounded by `last_page`, so it cannot paginate forever, and it only reads data (GET). API errors are shown through the existing error alert.
- An empty table still yields a valid header-only workbook.

Observations recorded for follow-up (found by code inspection; not reproduced, not changed):
1. The export is complete, but the Master Data list screens load a single request with `per_page: 200` and then paginate client-side. A resource with more than 200 records would show only the first 200 rows on screen while export contains all rows.
2. The XLSX writer writes every cell as an inline string, including numbers (prices, quantities). Excel shows them as text; this matters for the number-format part of the UAT checklist and should be decided with the Owner before changing the format.
3. `xmlEscape` does not strip characters that are invalid in XML 1.0 (control characters such as `\x00-\x08`). A record containing such a character would produce a workbook that Excel offers to repair.
4. The Export button has no busy/disabled state, so a double click starts two exports, and `saveXlsx` revokes the object URL immediately after `click()`.

Master Data blank screen after save — status BLOCKED (not reproduced):
- Reviewed `handleSave`, `loadData`, the column definitions for all 11 tabs, `DataTable`, and `AppErrorBoundary` (`main.tsx`, which already shows an error message instead of a blank page when a render error occurs). No render path that throws after a save was found by inspection.
- A root-cause fix needs the exact entity and action sequence (or a browser console error / screenshot) from the affected environment. No speculative change was made.

Verification limits of this session:
- Frontend/backend dependencies could not be installed locally (package installs were refused), so TypeScript, build, lint, PHPUnit, and Playwright were not run locally; the CI results above are the evidence.

Next:
1. Owner/business UAT with a real Excel/LibreOffice workbook (BLOCKED until a workbook and Owner review are available).
2. Decide with the Owner on observations 1–4 above; implement with regression tests once confirmed.
3. Reproduce the Master Data blank screen with the exact entity/steps, then fix the root cause.


## Progress update — Master Data pagination regression and export hardening (2026-11-30)

Status: IN_PROGRESS — automated regression coverage passed on the latest branch commit; real workbook interoperability and Owner UAT remain open.

Branch/commit:
- Branch: `feat/sidebar-collapse-navigation-new` (no branch change).
- Latest verified code commit: `0cdc708332506347600218b8ca5031d010bf7315` — `test: allow repeated pagination requests in master list E2E`.

Root cause and implementation:
- Master Data list and export previously did not share a complete paginated fetch. The list requested only the first 200 records while the export independently paged through the API. This could make records beyond page 1 absent from the list.
- `fetchAllMasterData(endpoint)` is now shared by list loading and export for all 11 Master Data resources, retrieving every API page.
- Added E2E regression asserting that Customer records from pages 1 and 2 both render. The initial assertion incorrectly required each page request exactly once; the UI can issue repeated requests during loading/refresh. Replaced strict sorted-array equality with set membership while preserving the requirement that both pages are requested.
- Export double-submit guard, XML-invalid character sanitization, and delayed object URL revoke are implemented.

CI evidence for `0cdc708` (same SHA):
- Sentanu Jaya CI run `46286725314`: PASS.
- PHP & PostgreSQL Tests run `46286725298`: PASS.
- Browser E2E run `46286725316`: PASS.
- Local tests were not run in this remote-only session; results above are GitHub Actions verification.

Remaining:
1. TODO — Owner decision on whether XLSX numeric fields must be stored as numeric cells or remain inline text; do not change formatting/business calculations without approval.
2. BLOCKED — Actual Excel/LibreOffice workbook round-trip and Owner acceptance are pending an actual business workbook/reviewer.
3. BLOCKED — Master Data blank-after-save issue still needs exact entity, steps, or browser console error to reproduce; no speculative change.
4. Continue targeted regression/permission/workflow backlog after external UAT dependency; keep Import/Export IN_PROGRESS, not DONE.


## Progress update — Documentation commit CI confirmation (2026-11-30)

Status: DONE — the progress note for Master Data pagination was committed and all CI workflows completed successfully.

- Documentation commit: `f341af57f6d175b952bcafc78e9bd16f72842b7e`.
- Sentanu Jaya CI run `46372099491`: PASS.
- PHP & PostgreSQL Tests run `46372099451`: PASS.
- Browser E2E run `46372099566`: PASS.
- Branch remains `feat/sidebar-collapse-navigation-new`; no branch was created or switched.

Next actionable backlog:
1. TODO — Continue targeted browser-level role navigation and endpoint-specific permission negative-path coverage; use actual seeded roles and existing authorization contracts, and do not alter role grants without approval.
2. BLOCKED — Master Data numeric-cell formatting requires Owner decision.
3. BLOCKED — Real Excel/LibreOffice business workbook and Owner UAT.
4. BLOCKED — Blank screen after Master Data save requires exact entity/action sequence or console error to reproduce.

Master Data Import/Export remains IN_PROGRESS until the external workbook and Owner acceptance are complete.


## Progress update — Role-based browser navigation regression (2026-11-30)

Status: DONE for browser navigation coverage; endpoint-specific business-action negative-path coverage remains TODO.

Branch/HEAD verification:
- Branch: `feat/sidebar-collapse-navigation-new`.
- Code commit: `74d1d24129d5bcd62d8352cab92354d68bab5bb9` — `fix(e2e): align OWNER access test with role grants`.
- The branch HEAD was verified at this commit before this documentation update.

Root cause and correction:
- Browser E2E initially expected OWNER not to see or access User Management.
- This expectation contradicted the centralized role grants in `frontend/src/auth.tsx`: OWNER includes `userManage`.
- Corrected `frontend/e2e/login-intro.spec.ts` to assert that OWNER can see and open User Management, matching the existing authorization contract.
- No role grant, backend authorization, or business rule was changed. STAFF restrictions remain asserted for hidden navigation and direct-route denial.

Verification for code commit `74d1d24129d5bcd62d8352cab92354d68bab5bb9`:
- Browser E2E run `46390510703`: PASS.
- PHP & PostgreSQL Tests run `46390510497`: PASS.
- Sentanu Jaya CI run `46390510727`: PASS.
- These are GitHub Actions results; no local test execution is claimed.

Next:
1. TODO — Add endpoint-specific negative-path tests for role-restricted business actions using existing permission contracts and realistic seeded roles. Do not change role grants without approval.
2. BLOCKED — Master Data numeric-cell formatting requires Owner decision.
3. BLOCKED — Real Excel/LibreOffice business workbook round-trip and Owner UAT.
4. BLOCKED — Master Data blank-after-save requires exact entity/action sequence or browser console error to reproduce.
5. Keep Master Data Import/Export IN_PROGRESS until workbook interoperability and Owner acceptance are complete.


## Progress update — Delivery Order permission negative-path coverage (2026-11-30)

Status: IN_PROGRESS — added targeted API regression coverage; GitHub Actions verification is pending.

- Reviewed the existing centralized role matrix and `DeliveryOrderController::cancel()`.
- ADMIN has `delivery.cancel_draft` but does not have `delivery.cancel_posted`; OWNER has both. A submitted (not yet physically delivered) Surat Jalan may only be cancelled by OWNER.
- Added a negative-path test that creates and submits an SJ as ADMIN, then verifies the cancel endpoint returns HTTP 403 and the SJ remains `SUBMITTED`. The test also verifies no custody ledger movement is created and the custody balance remains unchanged.
- No controller authorization, role grant, stock/custody behavior, or business rule was changed.
- Document Template permission review: STAFF is currently allowed to create/update/restore draft templates by controller checks; ADMIN/OWNER are required for activate/delete. There is no dedicated template permission key or explicit contrary business policy in the current permission matrix. This is recorded as a policy clarification item, not treated as a confirmed vulnerability; no speculative restriction was applied.

Next:
1. Confirm PHP & PostgreSQL and Browser E2E workflows for this test commit.
2. Continue endpoint-specific negative-path coverage for other explicitly role-restricted business actions.
3. Clarify intended STAFF draft-template management policy before changing it.
4. Keep Master Data Excel/LibreOffice interoperability and Owner UAT, numeric-cell format decision, and blank-after-save reproduction in their existing BLOCKED states.

## Progress update — Correct ADMIN authorization response for submitted Surat Jalan (2026-11-30)

Status: IN_PROGRESS — controller authorization response corrected; GitHub Actions verification for this fix is pending.

Root cause:
- The prior regression test on commit `7cbd8fdaf26f0a66a1b1535b32e1a481d96c85ee` failed in PHPUnit: expected HTTP 403 but received HTTP 422.
- `DeliveryOrderController::cancel()` first allowed the request through the general draft-cancel permission gate because ADMIN has `delivery.cancel_draft`. For a `SUBMITTED` SJ, the later status branch treated missing `delivery.cancel_posted` as a generic invalid state and threw a validation exception (422).
- This was an authorization/response classification defect, not a database, PostgreSQL, frontend, or custody defect. The prior note attributing the failure to generic status validation is now made precise here.

Fix:
- In the locked transaction, a `SUBMITTED` SJ now explicitly requires `delivery.cancel_posted`; users without it receive HTTP 403.
- The permission check remains inside the row-locked transaction to avoid relying on a stale status read.
- Draft cancellation remains available to users with `delivery.cancel_draft`; OWNER retains submitted-SJ cancellation. Delivered/closed SJ remains non-cancellable under the existing business rule.
- The existing regression test continues to verify ADMIN receives 403, the SJ remains `SUBMITTED`, no custody ledger movement is created, and custody balance is unchanged.
- No role grants, financial rules, custody calculations, or business workflow were changed.

Verification of prior test commit `7cbd8fd`:
- Browser E2E run `46400973970`: PASS.
- PHP & PostgreSQL run `46400974151`: FAIL only at `test_admin_cannot_cancel_submitted_sj_and_state_remains_unchanged` (expected 403, actual 422); remaining 189 tests passed.
- Sentanu Jaya CI run `46400973896`: FAIL due to the same backend regression test.
- Frontend build and lint completed successfully in the CI workflow.
- No local test execution is claimed.

Next:
1. Run PHP & PostgreSQL, Sentanu Jaya CI, and Browser E2E against the authorization fix; wait for Browser E2E completion before another push.
2. If all workflows pass, mark this targeted fix DONE and continue with the next endpoint-specific negative-path permission test.
3. Keep unrelated BLOCKED UAT items unchanged: real Excel/LibreOffice workbook and Owner acceptance, numeric-cell format decision, and Master Data blank-after-save reproduction.


## Verification update — Submitted Surat Jalan authorization fix (2026-11-30)

Status: DONE — fix verified by all required GitHub Actions workflows.

Verified code commit: `5fe50345af590ff2d3858df122761a4cd93b967e`
- PHP & PostgreSQL Tests run `46409165404`: PASS.
- Browser E2E run `46409165447`: PASS.
- Sentanu Jaya CI run `46409165452`: PASS.

The regression introduced by the ADMIN submitted-SJ cancellation test is resolved. ADMIN cancellation of a submitted SJ now returns 403; the regression test confirms the SJ status and custody balance remain unchanged. Draft cancellation behavior and OWNER permission are preserved.

Next:
1. TODO — Continue targeted endpoint-specific authorization negative-path coverage without changing the approved role matrix.
2. BLOCKED — Numeric-cell format decision requires Owner.
3. BLOCKED — Real Excel/LibreOffice workbook round-trip and Owner UAT.
4. BLOCKED — Master Data blank-after-save needs reproducible entity/action sequence or browser console error.

## Progress update — Branch tab regression coverage and scope correction (2026-12-01)

Status: IN_PROGRESS — regression test added; awaiting CI.

Confirmed from `frontend/src/components/MasterDataPage.tsx`:
- `branches` is a declared `masterApi` resource with the `Cabang` label and CRUD endpoints.
- Master Data navigation renders the keys of `masterApi`, so the Branch tab should be present in the application source.
- The Warehouse form consumes the Branch reference list.

Change:
- Added a Browser E2E test in `frontend/e2e/master-crud.spec.ts` asserting the Cabang tab is visible, can be selected, and opens the Branch list with its add action.
- This protects the repository UI from a future regression where Branch is accidentally omitted from master navigation.

Scope correction:
- This project chat is for Sentanu Jaya Web App source code only. No Ubuntu/server update, pull, build, deployment, or server access is part of this task.
- Removed the out-of-scope Ubuntu update procedure from `docs/DEPLOYMENT_GUIDE_VPS.md`.
- Removed the earlier server-update instructions and speculative server diagnosis from this progress section. The server's live frontend cannot be verified from repository CI.

Next:
1. Run CI for the new Branch-tab E2E regression test.
2. Continue with the next targeted application-code task after CI result.


## Verification update — Branch tab regression and invoice permission coverage (2026-12-01)

Branch tab regression test status: DONE.
- Commit `b03452814ef1a7c268e03218a065fc5319603517`.
- PHP & PostgreSQL run `46611937716`: PASS.
- Browser E2E run `46611937748`: PASS.
- Sentanu Jaya CI run `46611937791`: PASS.
- The E2E asserts the Cabang tab appears and opens its list. This verifies source UI behavior; it does not inspect the live server.

Next endpoint authorization test: IN_PROGRESS.
- Expanded `InvoicePaymentApiTest::test_staff_admin_owner_invoice_payment_permissions` to cover STAFF denial for eligible-delivery-order lookup, invoice creation, posting an existing draft invoice, and cancelling an existing draft invoice.
- Added assertions that denied post/cancel actions preserve DRAFT status, create no payment, and do not change the invoice-reserved quantity.
- ADMIN and OWNER invoice listing remain allowed per the documented role matrix.
- No permission grants, controller behavior, invoice/tax rules, or payment logic changed.
- Verification is pending GitHub Actions for the new test commit. Do not mark DONE until all required workflows pass.

Next:
1. Verify PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI for this commit.
2. Continue targeted endpoint permission coverage only after this test passes.
3. Keep Owner UAT/Excel interoperability, numeric-cell format decision, and blank-after-save reproduction in their existing BLOCKED states.


## Verification update — Invoice permission negative-path coverage (2026-12-01)

Status: DONE — commit `8574c5dfcf8414b6765b278a422c2b1a51d6b52d` passed all required workflows.
- PHP & PostgreSQL Tests run `46617296833`: PASS.
- Browser E2E run `46617297149`: PASS.
- Sentanu Jaya CI run `46617297078`: PASS.
- STAFF denial is now covered for invoice eligible-delivery-order lookup, invoice creation, posting a draft invoice, and cancelling a draft invoice. The test asserts denied state-changing actions preserve the draft and invoice-reserved quantity and create no payment.
- No permission grants, controller behavior, invoice/tax rules, or payment calculations were changed.

## Progress update — Customer Return permission negative-path coverage (2026-12-01)

Status: IN_PROGRESS — API regression test added; GitHub Actions verification pending.

Root cause / gap:
- `CustomerReturnController` enforces `return.view` for list/detail, `return.create` for create/cancel, and `return.post` for posting.
- The existing `CustomerReturnApiTest` only verified ADMIN draft cancellation and invalid repeat cancellation. It did not protect the STAFF view-only role boundary.

Change:
- Added a feature test confirming STAFF can list and view a return, but receives HTTP 403 for create, post, and cancel.
- The test verifies denied post/cancel requests leave the return in DRAFT and do not create custody ledger movements.
- No controller, permission matrix, stock/custody calculation, return eligibility, or invoice/payment behavior was changed.

Verification: pending PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI for this commit. Do not mark DONE until all workflows pass.

Next:
1. Verify all three GitHub Actions workflows for this test commit.
2. Continue targeted endpoint authorization coverage using the documented permission matrix.
3. Keep Owner UAT/Excel interoperability, numeric-cell format decision, and Master Data blank-after-save reproduction in their existing BLOCKED states.


## Verification update — Customer Return STAFF permission test correction (2026-12-02)

Status: IN_PROGRESS — correcting the failed test assertion; verification is pending.

Root cause:
- CI for commit `ed5d9052f3ab7dec9cb4d5e6ec4b243cc05d312f` failed because the new STAFF authorization test queried `custody_ledgers`, but the actual migration creates the singular table `custody_ledger`.
- The failure occurred in the test's side-effect assertion, not in the Customer Return endpoint authorization.

Correction:
- Updated the assertion to count rows in the actual `custody_ledger` table.
- No controller, permission matrix, role grant, or business behavior was changed.

CI for the previous commit:
- Sentanu Jaya CI run `46634470615`: FAIL (backend PHPUnit; frontend build/lint passed).
- PHP & PostgreSQL run `46634470555`: FAIL (same missing-table assertion).
- Browser E2E run `46634470653`: PASS.

Next: wait for PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI on this correction; mark DONE only after all pass.


## Verification update — Customer Return STAFF permission test (2026-12-02)

Status: DONE — commit `f2be2352a5cbda849d85cc46de4a1bed45572ba0` passed all required GitHub Actions workflows.
- Sentanu Jaya CI run `46807357072`: PASS.
- PHP & PostgreSQL Tests run `46807354913`: PASS.
- Browser E2E run `46807354970`: PASS.
- Corrected the test assertion to use the actual singular `custody_ledger` table. STAFF return view access and mutation denial are verified; no application permission or business behavior changed.

## Progress update — Goods Receipt STAFF mutation permission coverage (2026-12-02)

Status: IN_PROGRESS — API regression test added; CI verification pending.
- Existing coverage already verified STAFF cannot submit or post a Goods Receipt.
- Added a focused test for STAFF denial of create, update, delete, cancel, submit, and post operations on a draft Goods Receipt.
- The test verifies the receipt remains DRAFT and no custody ledger or balance is created after denied requests.
- No controller, role grant, custody calculation, or workflow rule was changed.

Next:
1. Verify PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI for this test commit; wait for Browser E2E to finish before another push.
2. Continue endpoint-specific permission tests only after the CI result.
3. Keep Master Data Excel/LibreOffice UAT, numeric-cell format decision, and blank-after-save reproduction in their existing BLOCKED states.


## Verification update — Goods Receipt STAFF authorization test correction (2026-12-02)

Status: IN_PROGRESS — correcting a test expectation that conflicted with the existing role contract.

CI for commit `a5d28cec8c297f875cad2256cec25f31bdc7f286`:
- Sentanu Jaya CI run `46811151944`: FAIL in backend PHPUnit; frontend build and lint PASS.
- PHP & PostgreSQL run `46811151934`: FAIL in backend PHPUnit.
- Browser E2E run `46811151967`: PASS.

Root cause:
- The newly added test incorrectly expected STAFF to be denied Goods Receipt draft creation. The existing `User::PERMISSIONS` contract allows STAFF to create draft delivery/custody records; Goods Receipt `StoreGoodsReceiptRequest::authorize()` also permits the request, and the controller deliberately creates a DRAFT.
- CI returned HTTP 201 for STAFF create, so this was an incorrect test assumption—not a regression in the application.
- No permission grant should be changed based on this test.

Correction:
- Replaced the incorrect test with one that confirms STAFF can create a draft Goods Receipt, but cannot submit or post it (403).
- The test verifies the Goods Receipt remains DRAFT and no custody ledger/balance is created after denied submit/post attempts.
- No controller, permission matrix, role grant, or custody business rule changed.

Next: verify all three workflows for the corrected test commit. Wait for Browser E2E to finish before another push.


## Verification update — Goods Receipt STAFF lifecycle permission test (2026-12-02)

Status: DONE — corrected test commit `c2d80902b00bbf552c1c8b1bc1ec8a476fc103f2` passed all three GitHub Actions workflows.
- Sentanu Jaya CI run `46814191965`: PASS.
- PHP & PostgreSQL Tests run `46814191973`: PASS.
- Browser E2E run `46814192002`: PASS.
- STAFF is verified to create a draft Goods Receipt but is denied submit/post; denied actions preserve DRAFT and create no custody ledger/balance movement.
- The earlier failing test was an incorrect expectation: STAFF draft creation is permitted by the existing contract. No role grants, controller authorization, or custody rules were changed.

## Progress update — Customer PO cancel/close STAFF negative-path coverage (2026-12-02)

Status: IN_PROGRESS — targeted API regression test added; CI verification pending.
- Existing Customer PO tests already verify STAFF can create/edit draft POs and cannot activate; ADMIN/OWNER activation is covered.
- Identified a remaining endpoint-specific coverage gap: STAFF denial for cancelling a DRAFT/OPEN PO and closing an OPEN PO was not explicitly asserted.
- Added a test that expects HTTP 403 for all three restricted actions and confirms both PO records retain their original statuses.
- No controller, permission matrix, role grants, Customer PO lifecycle behavior, or business rules were changed.
- Next: verify PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI for this commit before marking the test DONE.


## Verification update — Customer PO STAFF cancel/close permission test (2026-12-02)

Status: DONE — commit `ae7a509c41914b14fea41e2a11bf6383898ea5da` passed all three workflows.
- PHP & PostgreSQL Tests run `46827964092`: PASS.
- Browser E2E run `46827964031`: PASS.
- Sentanu Jaya CI run `46827964120`: PASS.
- STAFF is denied cancel on DRAFT/OPEN and close on OPEN Customer PO; PO states remain unchanged.
- No controller, permission matrix, grants, or lifecycle rules changed.

## Progress update — Delivery Order STAFF draft cancellation denial (2026-12-02)

Status: IN_PROGRESS — regression test extended; CI pending.
- Existing test already verifies STAFF can create a draft Surat Jalan and cannot submit it.
- Extended the same test to verify STAFF cannot cancel the draft (403) and that the record remains DRAFT after denied submit/cancel.
- Controller requires `delivery.cancel_draft`; STAFF role does not receive this permission. This test locks the existing role contract without changing permissions.
- No controller, role grants, delivery/custody behavior, or business rules changed.
- Next: wait for PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI; do not push another commit until Browser E2E completes.


## Verification update — Delivery Order STAFF draft cancellation permission test (2026-12-03)

Status: DONE — commit `f15bfe29ac9a5b4ba0fce286e1c1d96ab95002d5` passed all required GitHub Actions workflows.
- PHP & PostgreSQL Tests run `46873015746`: PASS.
- Browser E2E run `46873015800`: PASS.
- Sentanu Jaya CI run `46873015755`: PASS.
- STAFF can create a draft Surat Jalan but is denied submit and cancel; the record remains DRAFT after denied actions.
- No controller, permission grant, custody/delivery behavior, or business rule changed.

## Progress update — Delivery Order STAFF deliver authorization (2026-12-03)

Status: IN_PROGRESS — adding a focused negative-path regression assertion.
- The existing STAFF test covered denial for submit and cancel, but did not explicitly cover the `deliver` endpoint after a Surat Jalan has reached `SUBMITTED` through an authorized ADMIN action.
- Extend the test to have ADMIN submit the draft, then verify STAFF receives HTTP 403 when attempting delivery.
- Assert the SJ remains SUBMITTED, no `OUT_TO_CUSTOMER` custody ledger entry is created, and the custody balance remains unchanged.
- No controller, permission matrix, role grant, delivery/custody calculation, or business rule is changed.
- Next: verify PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI for this test commit before proceeding to another endpoint.


## Verification update — Delivery Order STAFF deliver authorization (2026-12-03)

Status: DONE — commit `40e4143de6fda0572b74be00bbcdf134760f6ec0` passed all three required workflows.
- PHP & PostgreSQL Tests run `47033627395`: PASS.
- Browser E2E run `47033627400`: PASS.
- Sentanu Jaya CI run `47033627426`: PASS.
- STAFF is denied the deliver action after ADMIN submits the draft SJ; status remains SUBMITTED and custody ledger/balance remain unchanged.
- No controller, permission grants, delivery/custody behavior, or business rule changed.

## Verification update — Customer Acceptance STAFF draft cancellation denial (2026-12-03)

Status: DONE — commit `7e4a52f4d1fb5ae8c21354eca342b3770b8e1ce4` passed all three required workflows.
- Sentanu Jaya CI run `47039270690`: PASS.
- PHP & PostgreSQL Tests run `47039270709`: PASS.
- Browser E2E run `47039270749`: PASS.
- STAFF receives HTTP 403 when cancelling a draft Acceptance; its DRAFT state and accepted/rejected quantities remain unchanged.
- No controller, role matrix, permission grant, acceptance lifecycle, QC quantity, or invoicing rule changed.

## Progress update — Work Order STAFF mutation authorization coverage (2026-12-03)

Status: IN_PROGRESS — targeted API regression test added; CI verification pending.

Root cause / coverage gap:
- Work Order endpoints use `master.view` for list/detail and `master.manage` for create, update/delete (through apiResource), posting, production stage movement, and internal QC inspection.
- The existing WorkOrderApiTest covered ADMIN work-order posting/availability and QC quantity recording, but did not explicitly lock down the STAFF view-only boundary.

Change:
- Added a focused STAFF regression test: list/detail remain readable; create, post, update, delete, production stage movement, and internal QC inspection must return HTTP 403.
- The test verifies the Work Order remains DRAFT, no extra Work Order is created, and no stage movement or QC inspection is recorded after denied requests.
- No controller, permission grant, role matrix, production workflow, QC quantity, inventory, or customer revenue rule was changed.

Next:
1. Verify PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI for this test commit; wait for Browser E2E completion before another push.
2. If all workflows pass, mark this coverage DONE and continue targeted permission regression coverage.
3. Keep Master Data Excel/LibreOffice interoperability and Owner UAT, numeric-cell format decision, and blank-after-save reproduction BLOCKED pending the required external evidence/UAT.


## Progress correction — Work Order STAFF authorization test (2026-12-03)

Status: IN_PROGRESS — test source corrected; CI verification pending.

CI findings on commit `8b281bcfa78f5f0dd451540161062fe8da58a043`:
- Browser E2E: PASS.
- PHP & PostgreSQL Tests: FAIL — PHP parse error at WorkOrderApiTest.php line 148 because the generated test used a double-escaped namespace separator.
- Sentanu Jaya CI: FAIL at PHPUnit for the same parse error; frontend build/lint passed.

Correction:
- Use the existing `App\\Models\\Uom` import and `Uom::create()` in the test.
- Removed update/delete assertions from this test because WorkOrderController does not implement `update()` or `destroy()`; those assertions were not meaningful authorization coverage for implemented operations. The route resource declaration is retained unchanged pending a separate API-contract/UI compatibility review.
- Keep the test focused on implemented endpoints: list/detail, create, post, stage movement, and QC inspection.
- No production code, permissions, role grants, or business rules changed.

Next:
1. Re-run all CI workflows for the correction commit and inspect any test failures.
2. Review the Work Order resource route versus frontend usage separately before changing route/API behavior.


## Progress update — Work Order API route contract alignment (2026-12-03)

Status: DONE — route contract narrowed and regression coverage passed all three required GitHub Actions workflows.

Root cause:
- `Route::apiResource('work-orders', WorkOrderController::class)` exposed PUT, PATCH, and DELETE routes automatically, but `WorkOrderController` implements no `update()` or `destroy()` methods.
- The endpoints were therefore advertised by Laravel routing without a corresponding controller action and could fail at runtime. No frontend Work Order API usage was found in the current frontend source tree.

Change:
- Restricted the Work Order resource routes to the implemented `index`, `store`, and `show` actions. The explicit post, stage-movement, and QC-inspection endpoints remain unchanged.
- Added an API regression test asserting PUT, PATCH, and DELETE requests return HTTP 405 instead of reaching nonexistent controller methods.
- No new edit/delete capability was invented; no role grants, production workflow, QC quantities, inventory, invoice, or revenue rules were changed.

Verification:
- Sentanu Jaya CI run `47068909980`: PASS.
- PHP & PostgreSQL Tests run `47068909906`: PASS.
- Browser E2E run `47068909973`: PASS.
- The route contract now exposes only implemented resource actions (`index`, `store`, `show`); PUT/PATCH/DELETE return HTTP 405. Explicit post, stage-movement, and QC-inspection routes remain available.
- The prior Work Order STAFF authorization coverage is independently verified on commit `46a718ca94eeb4ff5e7973703790303a7da18cbd`.

Next:
1. TODO — Continue the next targeted API authorization or lifecycle regression gap, without changing the approved role matrix.
2. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT.
3. BLOCKED — Numeric-cell format decision requires Owner.
4. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.

## Verification update — Goods Receipt STAFF draft edit/cancel regression coverage (2026-12-04)

Status: DONE — commit `0f4e535bbccce9961e52a19ed615bae0f59517b0` passed all three required workflows.
- PHP & PostgreSQL Tests run `47261596207`: PASS.
- Sentanu Jaya CI run `47261596245`: PASS.
- Browser E2E run `47261596202`: PASS.
- STAFF can update draft notes and a receipt-line condition, then cancel the draft; the record becomes `CANCELLED`, the update persists, and no custody ledger/balance movement is created.
- No controller, request authorization, permission matrix, role grants, custody lifecycle, or business rules changed.

Next:
1. TODO — Continue the next targeted API authorization/lifecycle regression gap without changing the approved role matrix.
2. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT.
3. BLOCKED — Numeric-cell format decision requires Owner.
4. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.


## Progress update — Material Receipt and Material Usage STAFF permission regression (2026-12-04)

Status: IN_PROGRESS — focused API regression test added; GitHub Actions verification pending.

Root cause / coverage gap:
- Both controllers use `master.view` for list/detail and `master.manage` for create, post, and cancel.
- The STAFF role has `master.view` but not `master.manage`. Existing inventory material tests covered stock posting behavior but did not explicitly lock down the STAFF read-only boundary for both document types.

Change:
- Added one feature test that creates DRAFT Material Receipt and Material Usage records as ADMIN.
- Confirms STAFF can list and view both document types, but receives HTTP 403 for create, post, and cancel.
- Confirms both documents remain DRAFT, the seeded stock quantity remains unchanged, no stock movement is created, and denied create requests do not add documents.
- No controller, permission matrix, role grant, inventory calculation, stock posting/cancellation behavior, or business rule changed.

Verification: pending PHP & PostgreSQL, Browser E2E, and Sentanu Jaya CI for this commit. Do not mark DONE until all three workflows pass.

Next:
1. Verify all three GitHub Actions workflows for this targeted regression test.
2. If they pass, record workflow IDs and mark this coverage DONE.
3. Continue the next targeted API lifecycle/authorization gap; keep Master Data Excel/LibreOffice UAT, numeric-cell format decision, and blank-after-save reproduction BLOCKED pending required external evidence.


## Progress update — Master Data read permission enforcement (2026-12-04)

Status: DONE — implementation and regression coverage passed all three GitHub Actions workflows on commit `402b0564f64806c722c1eb361770b457545cf9b2`.

Root cause:
- The 17 Master Data API controllers protected create/update/delete with `master.manage`, but list/detail endpoints relied only on the authenticated API route.
- This allowed any authenticated role without `master.view` to read Master Data through direct API requests, even though the approved permission matrix defines STAFF/ADMIN/OWNER/DEV access and unknown roles have no permissions.
- Existing regression coverage proved STAFF read access and mutation denial, but did not test an authenticated role without `master.view`.

Changes:
- Added `master.view` checks to index and show actions for all 17 Master Data resources: UOM, Company, Branch, Color, Treatment, Expense Category, Payment Method, Transport Template, Production Status, Worker, Supplier, Material, Customer, Customer Contact, Customer Item, Price List, and Price List Line.
- Extended `MasterDataApiTest` with a GUEST role fixture and assertions that GUEST receives HTTP 403 for list and detail endpoints across all 17 resources.
- Existing STAFF list/detail access assertions remain in place, as do the existing STAFF mutation-denial and database-integrity assertions.
- No role grants, business rules, master-data validation, or mutation behavior changed.

Commits:
- Controller guards: commits from `8e393721` through `b4f90f11`.
- Regression test: `5c05e0b07f7f1d3a463dc87850ed8157150ae078`.
- Progress record: `402b0564f64806c722c1eb361770b457545cf9b2`.

Verification:
- Sentanu Jaya CI run `47371088170` (#273): PASS.
- PHP & PostgreSQL Tests run `47371088209` (#912): PASS.
- Browser E2E run `47371087871` (#937): PASS.
- Browser E2E's backend integration, frontend TypeScript/production build, Surat Jalan/Invoice print tests, login intro tests (when available), and full browser suite completed successfully.

Next:
1. TODO — Add focused User Management API regression coverage for STAFF denial on list/create/update/deactivate and self-deactivation protection; preserve the current ADMIN/OWNER restrictions.
2. TODO — Review ERP Documentation Center endpoint authorization and role visibility against the existing permission contract; do not change the ADMIN/OWNER distinction without evidence or approval.
3. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT.
4. BLOCKED — Numeric-cell format decision requires Owner.
5. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.

## Verification update — User Management STAFF denial and owner self-deactivation (2026-12-06)

Status: DONE — regression test commit `e17d4e812d214fa6dbabfc244b8ad932b8ad67c5` passed all three required GitHub Actions workflows.

Change:
- Added focused API regression coverage proving STAFF cannot list, create, update, or deactivate users (HTTP 403).
- Verified denied actions do not create or modify target accounts.
- Verified an OWNER cannot deactivate their own account while they are the last active OWNER (HTTP 422).
- Existing ADMIN/OWNER separation and account deactivation semantics remain unchanged; no production controller or role grant was changed.

Verification:
- Sentanu Jaya CI run `47599443897` (#275): PASS — frontend TypeScript/production build, lint, backend PHPUnit.
- PHP & PostgreSQL Tests run `47599443796` (#914): PASS.
- Browser E2E run `47599443761` (#939): PASS.
- No failed steps reported in the completed runs.

## Progress update — ERP Documentation Center authorization review (2026-12-06)

Status: IN_PROGRESS — controller and route-level review completed; targeted regression tests and response-shape verification remain TODO.

Reviewed:
- `backend/routes/api.php`: documentation endpoints are inside authenticated and `EnsurePasswordChanged` middleware groups.
- `ErpDocumentationController.php`: category counts and article listing are filtered by publication status, non-null published timestamp, and minimum role; article detail and feedback compare the caller's role rank to the article's minimum role.
- Draft creation/update requires `documentation.manage`; publishing requires `documentation.publish`. DEV/DEV ADMIN bypass these permission checks. The current User permission matrix intentionally gives ADMIN `documentation.publish` while OWNER has `documentation.manage` but not `documentation.publish`; this distinction is preserved.
- Unknown roles resolve to rank 0 and receive no published article visibility. No confirmed authorization bypass was found in the reviewed paths.

Potential data-exposure concern to verify before changing behavior:
- The public-to-authorized-readers `show` response eager-loads every feedback record, including each feedback comment and user_id, via `with(['category', 'versions', 'feedback'])`. Confirm whether feedback comments are intended to be visible to every reader of the article or only to administrators/the submitting user. No change made because the intended feedback visibility contract is not yet established.
- The detail response also includes all article versions. Confirm whether full historical version bodies are intended to be available to every reader who can access the current article.

Next:
1. TODO — inspect the documentation UI's use of feedback and version history, then add API tests for STAFF/OWNER/ADMIN/DEV access, draft invisibility, minimum-role boundaries, feedback ownership/visibility, and publish/manage distinction.
2. TODO — only change response serialization if tests and existing UI/business intent establish that feedback or version data must be restricted.
3. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT.
4. BLOCKED — Numeric-cell format decision requires Owner.
5. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.

Session note:
- All work remains on `feat/sidebar-collapse-navigation-new`; no branch switch, merge, or deployment.
- No local worktree or local PHPUnit run was available in this GitHub-only session. CI results above are the verification evidence.

## Verification update — ERP Documentation Center response exposure (2026-12-07)

Status: PARTIALLY VERIFIED — first response-shape fix passed all CI; follow-up unpublished-feedback boundary is implemented with regression coverage and awaits CI.

Completed:
- Removed eager loading of `versions` and `feedback` from the article detail endpoint. The reader-facing detail response now contains only the current article and its category; internal feedback comments/user identifiers and historical version bodies are not serialized.
- Added `DocumentationCenterApiTest::test_article_readers_do_not_receive_internal_feedback_or_version_history`.
- Browser UI inspection confirmed the Documentation Center renders current article content, category, related articles, and a helpful/not-helpful action; it does not render historical versions or a list of other readers' feedback.

Root cause found in follow-up:
- The list and detail endpoints require both `publication_status = published` and a non-null `published_at`, but the feedback endpoint previously checked only publication status. A record marked published with a null publication timestamp was hidden from readers but still accepted feedback by article UUID.

Changes:
- Feedback lookup now also requires a non-null `published_at`, matching the visibility contract of list/detail.
- Added `DocumentationCenterApiTest::test_feedback_is_rejected_for_articles_without_a_publication_timestamp`; it expects HTTP 404 and verifies no feedback row is created.
- No permission matrix, role ranks, publish/manage distinction, article lifecycle, or business workflow changed.

Commits:
- Response serialization fix: `820050e80e5c6b1198c9fa9a9c9368efeb5504ac`.
- Response-shape regression test: `29e15d9a3734732b50bb91119affbbaa002cc307`.
- Feedback visibility consistency fix: `81bbc1963bb39d82ec41d6d6072c55f33ec20cce`.
- Hidden-article feedback regression test: `385ba379ca75ba1a73f1ab090d3d36db6e8dabed`.

Verification:
- Combined commit `29e15d9a3734732b50bb91119affbbaa002cc307`: Sentanu Jaya CI run `47612001388` (#278), PHP & PostgreSQL Tests run `47612001359` (#917), and Browser E2E run `47612001317` (#942) all PASS.
- Follow-up feedback timestamp fix and regression test: CI pending. Do not mark this follow-up DONE until all three workflows pass.

Next:
1. TODO — verify all three workflows for the follow-up commit.
2. TODO — after CI passes, mark Documentation Center authorization/response regression DONE and continue next targeted API lifecycle/authorization gap.
3. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT.
4. BLOCKED — Numeric-cell format decision requires Owner.
5. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.

Session note:
- Work remains on `feat/sidebar-collapse-navigation-new`; no branch switch, merge, or deployment.
- This session used GitHub-hosted source edits and CI; no local worktree or local PHPUnit execution was available.

## Verification update — ERP Documentation Center authorization and response regression (2026-12-07)

Status: DONE — latest commit `2f6f8d428ca88dfa28aab4d8efd83eccd8954eda` passed all three required GitHub Actions workflows. This update supersedes the earlier pending-verification notes above.

Completed and verified:
- Article detail responses no longer serialize historical version bodies or reader-wide feedback records/comments/user identifiers; the UI only needs current article content and a helpful/not-helpful action.
- Feedback submission now requires the same visibility conditions as article listing/detail, including `publication_status = published` and non-null `published_at`. Hidden/unpublished articles cannot accept feedback by UUID.
- Minimum-role visibility and the existing `documentation.manage` versus `documentation.publish` boundary are covered by regression tests: STAFF cannot read OWNER-minimum content; OWNER can read it but cannot publish; ADMIN can publish.
- No role grants, role ranking, publish/manage policy, article lifecycle, or ERP business rules changed.

Relevant commits:
- Response serialization fix: `820050e80e5c6b1198c9fa9a9c9368efeb5504ac`.
- Response-shape regression test: `29e15d9a3734732b50bb91119affbbaa002cc307`.
- Feedback visibility consistency fix: `81bbc1963bb39d82ec41d6d6072c55f33ec20cce`.
- Hidden-article feedback regression test: `385ba379ca75ba1a73f1ab090d3d36db6e8dabed`.
- Minimum-role and publish-permission regression test: `2f6f8d428ca88dfa28aab4d8efd83eccd8954eda`.

Verification for commit `2f6f8d428ca88dfa28aab4d8efd83eccd8954eda`:
- Sentanu Jaya CI run `47744234283` (#282): PASS.
- PHP & PostgreSQL Tests run `47744234351` (#921): PASS.
- Browser E2E run `47744234240` (#946): PASS; final poll confirms completed successfully with no failed steps.

Next:
1. TODO — continue targeted API authorization/lifecycle regression review, beginning with inventory/warehouse and stock endpoints; preserve current permission matrix and inventory posting semantics.
2. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT.
3. BLOCKED — Numeric-cell format decision requires Owner.
4. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.

Session note:
- Branch remains `feat/sidebar-collapse-navigation-new`; branch head was confirmed identical to commit `2f6f8d4` before this documentation-only update. No branch switch, merge, deployment, or business-rule change.
- Source edits and CI verification were performed through GitHub; no local worktree or local PHPUnit execution was available.


## Verification update — Material batch consumption integrity (2026-12-07)

Status: DONE — material usage now maintains batch balances and rejects invalid batch consumption; all three required CI workflows passed for commit `04695e09854dfab41e6f4705b102751e4d6965b0`.

Root cause:
- `InventoryService::postMaterialUsage()` reduced warehouse stock but did not reduce `material_batches.quantity_remaining`.
- A supplied `batch_id` was recorded in the stock movement without verifying that the batch belonged to the consumed material or had sufficient active balance. This allowed batch ledger drift and cross-material batch references.

Changes:
- Lock the selected batch during posting; validate existence, material ownership, ACTIVE status, and sufficient remaining quantity.
- Decrement batch remaining quantity to three decimal places and mark it EXHAUSTED when the balance reaches zero.
- Preserve existing warehouse stock decrement and average-cost behavior.
- Added regression tests for successful batch exhaustion, cross-material batch rejection, and batch balance shortage while total warehouse stock is sufficient.
- Invalid posting leaves the usage DRAFT and does not mutate stock, batch balance, or stock movements.

Relevant commits:
- Service fix: `dee218f5523b50056539fd7950fe8ae7343455a2`.
- Batch consumption and validation test fixes: `25c48ed5ea493b342c0e3fed46a4318f03c8a1a7`, `04695e09854dfab41e6f4705b102751e4d6965b0`.

Verification for `04695e09854dfab41e6f4705b102751e4d6965b0`:
- Sentanu Jaya CI run `47792251656`: PASS.
- PHP & PostgreSQL Tests run `47792251901`: PASS.
- Browser E2E run `47792251654`: PASS, including Surat Jalan/Invoice print tests, login intro tests, and full browser E2E.
- No local worktree or local PHPUnit execution was available; GitHub Actions are the verification evidence.

Next:
1. TODO — add regression coverage proving a batch with non-ACTIVE status (for example EXHAUSTED) cannot be consumed, with no stock or movement mutation.
2. TODO — continue targeted inventory lifecycle checks for receipt cancellation/reversal and batch/stock ledger consistency.
3. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT.
4. BLOCKED — Numeric-cell format decision requires Owner.
5. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.

Session note:
- Work remains on `feat/sidebar-collapse-navigation-new`; no branch switch, merge, deployment, or ERP business/tax/payment rule change.

## Verification update — Inventory batch and material receipt lifecycle (2026-12-08)

Status: DONE for batch consumption validation and receipt cancellation regression coverage. CI for the latest branch head e5de5c4d73b33024e852771eb57a1afeba1c3083 passed all three required workflows.

Completed:
- Added the non-ACTIVE batch consumption regression test. A batch that is no longer ACTIVE is rejected and the invalid usage does not mutate stock, batch balance, or stock movements.
- Added material receipt cancellation lifecycle regression coverage:
  - Cancelling a DRAFT receipt changes it to CANCELLED and creates no stock row, material batch, or stock movement.
  - Cancelling a POSTED receipt is rejected with HTTP 422; receipt remains POSTED and the stock quantity, batch received/remaining quantities, ACTIVE status, and receipt movement remain unchanged.
- The receipt cancellation service already enforces draft-only cancellation; this work adds regression coverage rather than changing production inventory behavior.
- The first CI attempt for the receipt test exposed a test-only missing import for StockMovement. Added the import in commit e5de5c4d73b33024e852771eb57a1afeba1c3083; no production code change was required for that failure.
- Reviewed the material batch schema: material_id + batch_number is unique. Re-receipt behavior for an existing EXHAUSTED/EXPIRED batch remains an investigation item; no status behavior was changed based only on a hypothesis.

Commits:
- Material batch stock/consumption service fix: dee218f5523b50056539fd7950fe8ae7343455a2.
- Batch consumption regression coverage: 25c48ed5ea493b342c0e3fed46a4318f03c8a1a7, 04695e09854dfab41e6f4705b102751e4d6965b0, 9df17dbdf770ec91aee8a81fb54de0980425dc48.
- Material receipt cancellation regression: cf9b1471105850f1465f2a107f34c980d2ca1260.
- Test import correction: e5de5c4d73b33024e852771eb57a1afeba1c3083.

Verification for latest branch head e5de5c4d73b33024e852771eb57a1afeba1c3083:
- Sentanu Jaya CI run 48007383299: PASS — frontend build/lint and backend PHPUnit.
- PHP & PostgreSQL Tests run 48007383260: PASS.
- Browser E2E run 48007383279: PASS.
- No local worktree or local test execution was available; GitHub Actions are the verification evidence.

Current task list:
1. DONE — inventory batch consumption maintains batch remaining quantity, validates material ownership, ACTIVE status, and sufficient batch balance.
2. DONE — reject consumption of non-ACTIVE batches without ledger mutation.
3. DONE — draft-only material receipt cancellation behavior is regression-tested; posted receipt cancellation is rejected without stock/batch/movement mutation.
4. TODO — inspect and test re-receipt against an existing EXHAUSTED or EXPIRED batch. Confirm intended lot identity and expiry semantics before changing status behavior.
5. TODO — continue targeted inventory lifecycle review for stock adjustments, receipt/usage reversal, and stock movement ledger consistency; only change behavior when a concrete defect is established.
6. IN_PROGRESS — Master Data bulk import/export completion: native XLSX reader/writer and transactional server batch import exist, but full 11-resource coverage, Excel/LibreOffice interoperability, and Owner UAT remain outstanding. Review earlier Master Data sections in this document for exact implemented scope and test gaps.
7. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT require actual business-user validation.
8. BLOCKED — Numeric-cell format behavior requires Owner decision; do not assume formatting requirements.
9. BLOCKED — Master Data blank-after-save requires a reproducible entity/action sequence or browser console error.
10. TODO — complete full English UI consistency and translate database-resident ERP articles after receiving an export/source of their actual content.
11. TODO — complete realistic end-to-end business UAT: Customer PO → customer-owned goods → production → QC accepted/rejected quantities → Surat Jalan → Invoice → Payment.
12. TODO — complete browser navigation and endpoint-specific permission regression coverage for remaining role/business-action combinations.
13. TODO — verify business document templates and actual browser print output using business data and obtain Owner review.
14. TODO — production readiness checklist: VPS/environment/secrets, storage, queues, logs, monitoring, backup/restore, opening data, training, and Owner sign-off.

Safeguards:
- No business/tax/PPh/PPN/payment rules were changed.
- No branch switch, merge, or deployment was performed.
- Continue only on feat/sidebar-collapse-navigation-new.

## Progress update — Batch-tracked material usage integrity (2026-12-08)

Status: IN_PROGRESS — production validation and regression test are committed; two CI workflows passed and Browser E2E is still running at the time of this note.

Root cause:
- Material Usage allowed a line for a material with `is_batch_tracked = true` to omit `batch_id`.
- `InventoryService::postMaterialUsage()` only decremented `material_batches.quantity_remaining` when a batch ID was supplied. The usage could therefore reduce warehouse stock without reducing any batch balance, causing the batch ledger and warehouse stock to diverge.

Changes:
- `backend/app/Services/InventoryService.php`: reject posting a batch-tracked material usage line when no batch is selected. Existing batch ownership, ACTIVE status, and sufficient-balance checks remain in force.
- `backend/tests/Feature/Api/V1/InventoryMaterialApiTest.php`: added a regression test proving the missing-batch usage remains DRAFT and does not mutate stock or create a stock movement.

Commit:
- `c55d610f42e3d39c649f83ea6aea3cc50808463b` — `fix(inventory): require batch for tracked material usage`.

Verification:
- Sentanu Jaya CI run 48043856360: PASS (Backend PHPUnit; frontend TypeScript/build and lint).
- PHP & PostgreSQL Tests run 48043856558: PASS.
- Browser E2E run 48043856373: IN_PROGRESS when this note was written; Surat Jalan/Invoice print browser tests completed successfully, remaining browser E2E suite still running.
- No local worktree/test execution was available; GitHub Actions are the verification source.

Inventory lifecycle follow-up:
- Re-receipt with an existing `material_id + batch_number` currently increments received/remaining quantities but leaves the existing batch status, expiry date, and unit cost unchanged. No automatic reactivation or expiry behavior has been introduced; confirm the intended lot/expiry policy before changing this.
- Stock adjustments currently operate at warehouse/material level without a batch reference. For batch-tracked materials, the effect on batch balances needs a defined adjustment allocation policy before changing behavior.

Task list:
1. DONE — decrement selected batch balance during material usage and validate material ownership, ACTIVE status, and sufficient balance.
2. DONE — reject consumption of non-ACTIVE batches without inventory/ledger mutation.
3. DONE — regression-test draft-only receipt cancellation and posted receipt cancellation rejection.
4. IN_PROGRESS — require a batch for every usage of batch-tracked materials; implementation committed, Browser E2E still pending.
5. BLOCKED — define same-lot re-receipt behavior, especially EXHAUSTED/EXPIRED status, expiry-date conflicts, and cost differences.
6. BLOCKED — define batch-level allocation rules for stock adjustments before changing adjustment behavior.
7. TODO — inspect receipt/usage reversal and stock movement ledger consistency for concrete defects.
8. IN_PROGRESS — Master Data bulk import/export: native XLSX and transactional batch import exist; 11-resource coverage, Excel/LibreOffice interoperability, and Owner UAT remain outstanding.
9. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT require business-user validation.
10. BLOCKED — Numeric-cell formatting requires Owner decision.
11. BLOCKED — Master Data blank-after-save needs a reproducible entity/action sequence or browser console error.
12. TODO — complete English UI consistency and translate database-resident ERP articles after receiving actual content export.
13. TODO — complete realistic Customer PO → customer-owned goods → production → QC → Surat Jalan → Invoice → Payment UAT.
14. TODO — complete remaining browser navigation and endpoint-specific role/action permission regression.
15. TODO — verify business document templates and print output using business data and obtain Owner review.
16. TODO — production readiness: VPS/environment/secrets, storage, queues, logs, monitoring, backup/restore, opening data, training, and Owner sign-off.

Safeguards:
- No tax, PPh, PPN, payment, or other business rules changed.
- No branch switch, merge, or deployment.
- Continue only on `feat/sidebar-collapse-navigation-new`.

## Verification update — Batch-tracked material receipt integrity (2026-12-08)

Status: IN_PROGRESS — production guard and regression test are committed. Sentanu Jaya CI and PHP/PostgreSQL tests passed; Browser E2E is still running.

Root cause:
- Material Receipt posting accepted a line for a material with `is_batch_tracked = true` even when `batch_number` was empty.
- The service increased warehouse stock and wrote an IN movement without creating/updating a corresponding material batch, causing the warehouse stock ledger and batch ledger to diverge.

Changes:
- `backend/app/Services/InventoryService.php`: before stock mutation, reject a receipt line with missing batch number when its material is batch-tracked.
- `backend/tests/Feature/Api/V1/InventoryMaterialApiTest.php`: regression test confirms posting returns HTTP 422, receipt remains DRAFT, and no stock row, batch, or stock movement is created.
- First CI attempt exposed a test-fixture issue: `material_receipts.supplier_id` is NOT NULL. Added a valid supplier fixture and supplied its ID; production logic was not changed for this test-only failure.

Commits:
- Production guard + regression test: `5a72306d0f3c7e7c27ea76ca50622d7d431e5c2c`.
- Test fixture correction: `75c1819675e7c17dd58c09297d2dc5373044ef38`.

Verification for `75c1819675e7c17dd58c09297d2dc5373044ef38`:
- Sentanu Jaya CI run `48067675276`: PASS (Backend PHPUnit; frontend TypeScript/build and lint).
- PHP & PostgreSQL Tests run `48067675385`: PASS.
- Browser E2E run `48067675305`: IN_PROGRESS; Playwright Chromium installation still running when this note was written.
- No local worktree or local test execution was available; GitHub Actions are the verification source.

Inventory lifecycle findings:
- Material Receipt and Material Usage have only DRAFT cancellation. POSTED records are intentionally not cancelled by current service methods; no reversal endpoints or compensating stock movements exist in the API routes.
- Do not implement posted receipt/usage reversal without defining accounting/stock movement reversal policy, including batch restoration, cost valuation, duplicate reversal prevention, and period/date handling.
- Stock Adjustment currently changes warehouse-level stock without a batch ID. For batch-tracked materials this can desynchronize batch balances. The appropriate IN/OUT batch allocation workflow is not defined; do not invent one or silently mutate batch balances.
- Re-receipt of an existing `material_id + batch_number` still requires an owner-approved policy for EXHAUSTED/EXPIRED lots, expiry conflicts, and unit-cost differences.

Task list:
1. DONE — batch-tracked material usage requires a selected batch; selected batch ownership, ACTIVE status, and sufficient balance are validated.
2. DONE — batch-tracked material receipt requires a batch number before posting; invalid posting does not mutate stock, batch, or movement records.
3. DONE — regression coverage for draft-only receipt/usage cancellation and posted receipt cancellation rejection.
4. BLOCKED — define same-lot re-receipt semantics for EXHAUSTED/EXPIRED batches, expiry conflicts, and changed costs.
5. BLOCKED — define batch-level stock adjustment IN/OUT allocation; current warehouse-only adjustment is not safe for batch-tracked material.
6. BLOCKED — define posted receipt/usage reversal semantics before implementing compensating movements and batch restoration.
7. TODO — continue targeted stock movement ledger checks, including chronological balance snapshots and duplicate posting protection.
8. IN_PROGRESS — Master Data bulk import/export: native XLSX and transactional batch import exist; full 11-resource coverage, Excel/LibreOffice interoperability, and Owner UAT remain outstanding.
9. BLOCKED — Master Data Excel/LibreOffice interoperability and Owner UAT require business-user validation.
10. BLOCKED — Numeric-cell formatting requires Owner decision.
11. BLOCKED — Master Data blank-after-save needs a reproducible entity/action sequence or browser console error.
12. TODO — complete English UI consistency and translate database-resident ERP articles after receiving actual content export.
13. TODO — complete realistic Customer PO → customer-owned goods → production → QC → Surat Jalan → Invoice → Payment UAT.
14. TODO — complete remaining browser navigation and endpoint-specific role/action permission regression.
15. TODO — verify business document templates and print output using business data and obtain Owner review.
16. TODO — production readiness: VPS/environment/secrets, storage, queues, logs, monitoring, backup/restore, opening data, training, and Owner sign-off.

Safeguards:
- No tax, PPh, PPN, payment, or other business rules changed.
- No branch switch, merge, or deployment.
- Continue only on `feat/sidebar-collapse-navigation-new`.


## Progress update — Stock Movement ledger integrity (2026-12-09)

Status: DONE for duplicate-posting regression coverage — all three CI workflows passed. Chronological balance presentation is confirmed to have a backdating consistency issue and remains blocked pending an approved ledger/valuation policy.

Branch:
- Work remains on `feat/sidebar-collapse-navigation-new`.
- Code commit: `4e5338cad1a868c28177eb43eac57dae4ff9ad41` — `test(inventory): verify duplicate posting cannot mutate stock`.

Duplicate posting coverage:
- Existing service behavior locks Material Receipt / Material Usage rows and permits posting only while status is DRAFT.
- Extended `backend/tests/Feature/Api/V1/InventoryMaterialApiTest.php`:
  - Re-posting a POSTED Material Receipt must return HTTP 422, leave stock quantity and average cost unchanged, and retain exactly one MATERIAL_RECEIPT movement for the document.
  - Re-posting a POSTED Material Usage must return HTTP 422, leave stock quantity unchanged, and retain exactly one MATERIAL_USAGE movement for the document.
- This adds regression assertions; no production posting behavior or business rule was changed.

CI verification for code commit `4e5338cad1a868c28177eb43eac57dae4ff9ad41`:
- Sentanu Jaya CI run `48230506267`: PASS (Backend PHPUnit; frontend TypeScript/build and lint).
- PHP & PostgreSQL Tests run `48230506262`: PASS.
- Browser E2E run `48230506265`: PASS — Surat Jalan/Invoice print tests, login intro tests, and full browser E2E suite all completed successfully.
- No local worktree or local PHPUnit execution was available; GitHub Actions are the verification evidence.

Confirmed chronological balance issue:
- `StockController::movements()` orders rows by `movement_date` descending, then `created_at` descending.
- `InventoryService::postMaterialReceipt()` and `postMaterialUsage()` store `balance_qty_after` / `balance_value_after` at posting time after locking and updating the current stock row.
- `MaterialReceiptController` validates `receipt_date` only as `required|date`; `MaterialUsageController` similarly validates `usage_date` only as `required|date`. Neither rejects a past date.
- Therefore a later-posted backdated movement can appear earlier in the movement-date-sorted list while carrying a snapshot created after a later-dated movement. This is a confirmed ordering/snapshot mismatch when backdated postings occur.
- No production fix was applied. Choosing an effective-date running balance requires defining how historical OUT valuation and average-cost balances are recalculated; changing to posting-order presentation changes ledger ordering semantics. Both choices require an explicit Owner-approved policy. Do not silently block backdated documents or rewrite cost history.

Task list:
1. DONE — batch-tracked Material Usage requires a selected batch and validates ownership, ACTIVE status, and sufficient batch balance.
2. DONE — batch-tracked Material Receipt requires a batch number before posting; invalid posting does not mutate stock, batch, or movement rows.
3. DONE — draft-only receipt/usage cancellation regression coverage; posted receipt cancellation is rejected without ledger mutation.
4. DONE — duplicate posting protection assertions for Material Receipt and Material Usage; repeated POST returns HTTP 422 without changing stock/average cost or creating duplicate movements. Sentanu CI, PHP/PostgreSQL, and Browser E2E all PASS.
5. BLOCKED — approve the Stock Movement chronology and valuation policy for backdated receipt/usage dates before changing ledger ordering or balances.
6. BLOCKED — define same-lot re-receipt semantics for EXHAUSTED/EXPIRED batches, expiry conflicts, and changed costs.
7. BLOCKED — define batch-level stock adjustment IN/OUT allocation.
8. BLOCKED — define posted receipt/usage reversal semantics, including batch restoration, cost valuation, duplicate reversal prevention, and period/date handling.
9. IN_PROGRESS — Master Data bulk import/export: native XLSX and transactional batch import exist; Excel/LibreOffice interoperability and Owner UAT remain outstanding.
10. BLOCKED — numeric-cell formatting requires Owner decision.
11. BLOCKED — Master Data blank-after-save needs a reproducible entity/action sequence or browser console error.
12. TODO — complete English UI consistency and translate database-resident ERP articles after receiving actual content export.
13. TODO — complete realistic Customer PO → customer-owned goods → production → QC → Surat Jalan → Invoice → Payment UAT.
14. TODO — complete remaining browser navigation and endpoint-specific role/action permission regression.
15. TODO — verify business document templates and print output using business data and obtain Owner review.
16. TODO — production readiness: VPS/environment/secrets, storage, queues, logs, monitoring, backup/restore, opening data, training, and Owner sign-off.

Safeguards:
- No inventory business, cost, tax, PPh, PPN, or payment rules changed.
- No branch switch, merge, deployment, or destructive Git operation.
- Browser E2E was not cancelled or rerun by this documentation update (`[skip ci]`).


## Verification update — Inventory duplicate posting (2026-12-09)

Status: DONE — duplicate-posting regression coverage is fully verified on the existing branch.

Final verification for code commit `4e5338cad1a868c28177eb43eac57dae4ff9ad41`:
- Sentanu Jaya CI run `48230506267`: PASS.
- PHP & PostgreSQL Tests run `48230506262`: PASS.
- Browser E2E run `48230506265`: PASS. Job `148052843214` completed all 35 reported steps successfully, including Surat Jalan/Invoice print browser tests, login intro tests, and the full browser E2E suite.
- Branch head at verification: `ad66ce9ab230a1b97d827a4447f66d94c1e402bb` (`docs: record stock movement ledger integrity review [skip ci]`), whose parent is the verified code commit.
- No local worktree or local test execution was available; GitHub Actions are the verification evidence.

Next task selection:
- Continue with targeted browser/API permission regression coverage from the existing backlog. Start by identifying an existing, high-impact business action with a clear role boundary and missing negative-path test; do not duplicate the centralized permission matrix tests already completed.
- Keep the backdated Stock Movement ordering/snapshot issue BLOCKED until Owner approves posting-order versus effective-date ledger semantics and historical OUT valuation behavior.
- Master Data XLSX interoperability and business UAT remain BLOCKED pending actual Excel/LibreOffice and Owner validation.
- No production business, inventory valuation, tax, PPh, PPN, or payment rules were changed. No branch switch, merge, or deployment.


## Progress update — Customer PO action permission regression (2026-12-09)

Status: DONE — endpoint-level negative-path coverage added; all three CI workflows passed.

Root cause / coverage gap:
- The centralized `User::hasPermission()` matrix already states STAFF cannot activate, cancel, or close Customer POs.
- The controller methods enforce `po.activate`, `po.cancel`, and `po.close` respectively, but the existing test suite did not have a dedicated Customer PO action permission test. The permission matrix unit test alone did not prove the HTTP endpoints reject unauthorized actions or preserve document state.

Change:
- Added `backend/tests/Feature/Api/V1/CustomerPoPermissionTest.php`.
- The test creates DRAFT and OPEN Customer POs, attempts all three actions as STAFF, expects HTTP 403 for each, and verifies each PO status remains unchanged.
- No controller, role grant, or business workflow behavior was changed.

Commit:
- `df14ba9bfd64afd18e9d9ea2c6d6df45e2099c1b` — `test(permissions): cover staff customer PO action denial`.

Verification:
- Sentanu Jaya CI run `48284823318`: PASS.
- PHP & PostgreSQL Tests run `48284823300`: PASS.
- Browser E2E run `48284823288`: PASS.
- No local worktree or local PHPUnit execution was available; use GitHub Actions results before marking this regression DONE.

Task status:
- DONE — stock duplicate-posting regression coverage; all three CI workflows passed for code commit `4e5338cad1a868c28177eb43eac57dae4ff9ad41`.
- DONE — endpoint-level Customer PO action permission denial coverage for STAFF; activate/cancel/close all return HTTP 403 and preserve document state. All three CI workflows PASS.
- BLOCKED — Stock Movement backdating chronology and valuation policy pending Owner approval.
- BLOCKED — batch re-receipt, batch-level stock adjustment allocation, and posted receipt/usage reversal policy.
- IN_PROGRESS — Master Data XLSX/transactional import-export verification; Excel/LibreOffice interoperability and Owner UAT remain outstanding.
- BLOCKED — numeric-cell formatting decision and Master Data blank-after-save reproduction.
- TODO — remaining browser navigation and endpoint-specific role/action permission regression.
- TODO — full English UI consistency and database-resident ERP article translation after source export.
- TODO — realistic end-to-end business UAT and Owner review of document templates/print output.
- TODO — production readiness and Owner sign-off.

Safeguards:
- No tax, PPh, PPN, payment, inventory valuation, or other business rules changed.
- No branch switch, merge, deployment, or destructive Git operation.
- Continue only on `feat/sidebar-collapse-navigation-new`.


## Verification update — Customer PO action permissions (2026-12-09)

The endpoint-level STAFF denial test is verified:
- Code commit: `df14ba9bfd64afd18e9d9ea2c6d6df45e2099c1b`.
- Sentanu Jaya CI run `48284823318`: PASS.
- PHP & PostgreSQL Tests run `48284823300`: PASS.
- Browser E2E run `48284823288`: PASS.
- Test file: `backend/tests/Feature/Api/V1/CustomerPoPermissionTest.php`.
- The test confirms HTTP 403 for activate, cancel, and close actions and verifies all affected Customer PO statuses remain unchanged.
- No production code or permission policy changed.

Next:
- Continue endpoint-level negative-path coverage for the next critical operational document action, avoiding duplicate centralized permission matrix coverage.
- Backdated Stock Movement ordering/valuation, batch re-receipt, batch adjustment allocation, and posted transaction reversal remain BLOCKED pending Owner decisions.
- No local worktree or local test execution was available; GitHub Actions provide the verification evidence.


## Progress update — Surat Jalan lifecycle permission regression (2026-12-09)

Status: DONE — endpoint-level STAFF denial regression added and all three CI workflows passed.

Root cause / gap:
- The role matrix grants STAFF only `delivery.view` and `delivery.create`, while submit, deliver, and draft cancellation are intentionally reserved for ADMIN/OWNER.
- Existing Delivery Order feature coverage exercised lifecycle and cancellation state rules, but did not explicitly verify that STAFF is denied by all three HTTP actions and that no document/custody state changes occur.

Change:
- Extended `backend/tests/Feature/Api/V1/DeliveryOrderApiTest.php` with `test_staff_cannot_submit_deliver_or_cancel_delivery_orders`.
- STAFF attempts submit on DRAFT, deliver on SUBMITTED, and cancel on DRAFT; each must return HTTP 403.
- Asserts all three document statuses remain unchanged and no custody ledger row is created for the denied delivery attempt.
- No controller, role grant, or business lifecycle rule changed.

Commit:
- `1994b29f3cf73a1b2938c42f9a4e9b5a4bdf98ab` — `test(permissions): cover staff delivery order lifecycle denial`.

CI:
- Sentanu Jaya CI run `48294873572`: PASS.
- PHP & PostgreSQL Tests run `48294873576`: PASS.
- Browser E2E run `48294873583`: PASS.
- No local worktree or local PHPUnit run was available; GitHub Actions are the verification evidence.

Current task status:
- DONE — inventory duplicate-posting regression; all CI workflows PASS.
- DONE — Customer PO activate/cancel/close STAFF denial; all CI workflows PASS.
- DONE — Surat Jalan submit/deliver/draft-cancel STAFF denial; all three CI workflows PASS.
- BLOCKED — Stock Movement backdating chronology/valuation, batch re-receipt, batch-level stock adjustment allocation, and posted receipt/usage reversal pending Owner policy decisions.
- IN_PROGRESS — Master Data XLSX interoperability and transactional import/export; Excel/LibreOffice interoperability and Owner UAT outstanding.
- BLOCKED — numeric-cell formatting decision and Master Data blank-after-save reproduction.
- TODO — remaining endpoint-specific role/action permission regression and browser navigation checks.
- TODO — English UI consistency and database-resident ERP article translation after content export.
- TODO — realistic end-to-end business UAT, document template/print review, and production readiness.

Safeguards:
- No tax, PPh, PPN, payment, stock valuation, or business workflow rules changed.
- No branch switch, merge, deployment, or destructive Git operation.


## Verification update — Surat Jalan lifecycle permissions (2026-12-09)

The STAFF lifecycle denial regression is verified:
- Code commit: `1994b29f3cf73a1b2938c42f9a4e9b5a4bdf98ab`.
- Sentanu Jaya CI run `48294873572`: PASS.
- PHP & PostgreSQL Tests run `48294873576`: PASS.
- Browser E2E run `48294873583`: PASS.
- Test covers HTTP 403 for submit, deliver, and draft cancellation; document statuses remain unchanged and denied delivery creates no custody ledger row.
- No production code, role grants, or business workflow rules changed.

Next task:
- Continue targeted endpoint permission regression on the next high-impact operational action, first checking existing routes, policies, and tests to avoid duplicate coverage.
- Keep inventory backdating/valuation, batch re-receipt, stock adjustment allocation, and posted transaction reversal BLOCKED pending Owner decisions.
- Master Data interoperability/UAT, UI consistency, full business UAT, print review, and production readiness remain open.
- No local worktree or local test execution was available; GitHub Actions provide verification.


## Progress update — Customer Acceptance lifecycle permission regression (2026-12-09)

Status: IN_PROGRESS — endpoint-level STAFF denial regression added; CI verification pending.

Root cause / coverage gap:
- STAFF is granted only `acceptance.view`; ADMIN/OWNER hold `acceptance.create`, `acceptance.submit`, and `acceptance.post`.
- Existing Acceptance API coverage verifies STAFF cannot create an acceptance, but does not verify that STAFF is denied submit, post, and draft cancellation endpoints.
- The controller gates submit/post with their dedicated permissions and cancellation with `acceptance.create`; this test validates the current intended matrix through HTTP requests, without changing it.

Change:
- Extended `backend/tests/Feature/Api/V1/AcceptanceApiTest.php` with `test_staff_cannot_submit_post_or_cancel_customer_acceptance`.
- STAFF attempts submit on DRAFT, post on SUBMITTED, and cancel on DRAFT; each must return HTTP 403.
- Verifies all statuses remain unchanged and denied posting creates no ACCEPTANCE custody ledger entry.
- No controller, role grant, custody behavior, or acceptance/invoice business rule changed.

Commit:
- `31d5bc0a064d9348bf5e7ee00f0269be0a887517` — `test(permissions): cover staff acceptance lifecycle denial`.

CI:
- Awaiting Sentanu Jaya CI, PHP & PostgreSQL Tests, and Browser E2E results for this code commit.
- Do not mark DONE until all three workflows pass. No local worktree or local PHPUnit execution is available.

Current task status:
- DONE — inventory duplicate-posting regression; all three CI workflows PASS.
- DONE — Customer PO activate/cancel/close STAFF denial; all three CI workflows PASS.
- DONE — Surat Jalan submit/deliver/draft-cancel STAFF denial; all three CI workflows PASS.
- IN_PROGRESS — Customer Acceptance submit/post/draft-cancel STAFF denial; CI pending.
- BLOCKED — Stock Movement backdating chronology/valuation, batch re-receipt, batch-level stock adjustment allocation, and posted receipt/usage reversal pending Owner policy decisions.
- IN_PROGRESS — Master Data XLSX interoperability and transactional import/export; Excel/LibreOffice interoperability and Owner UAT outstanding.
- BLOCKED — numeric-cell formatting decision and Master Data blank-after-save reproduction.
- TODO — remaining endpoint-specific role/action permission regression and browser navigation checks.
- TODO — English UI consistency and database-resident ERP article translation after content export.
- TODO — realistic end-to-end business UAT, document template/print review, and production readiness.

Safeguards:
- No tax, PPh, PPN, payment, stock valuation, or business workflow rules changed.
- No branch switch, merge, deployment, or destructive Git operation.


## Progress update — Material inventory mutation permissions (2026-12-09)

Status: IN_PROGRESS — STAFF read-only and mutation-denial regression added; CI pending.

Root cause / coverage gap:
- STAFF has `master.view` but not `master.manage`.
- MaterialReceiptController and MaterialUsageController explicitly require `master.view` for read endpoints and `master.manage` for create/post/cancel.
- Existing inventory tests verify stock posting and business validations, but did not comprehensively verify STAFF's read-only boundary across both material receipt and usage endpoints.

Change:
- Added `test_staff_can_view_material_receipts_and_usages_but_cannot_create_post_or_cancel` to `backend/tests/Feature/Api/V1/InventoryMaterialApiTest.php`.
- Verifies STAFF can list and view both document types.
- Verifies STAFF receives HTTP 403 for create, post, and cancel on both document types.
- Verifies both drafts remain DRAFT and no stock or stock movement is created.
- Test-only change; no controller, role matrix, inventory service, valuation, or stock behavior changed.

Commit:
- `41d1eeba06fa546dee30c605b0e2b5d25a0c522f` — `test(permissions): protect material inventory mutations from staff`.

CI:
- Awaiting Sentanu Jaya CI, PHP & PostgreSQL Tests, and Browser E2E.
- Do not mark DONE until all relevant workflows pass. No local worktree or local PHPUnit execution is available.

Verification dependency:
- Customer Acceptance permission test commit `31d5bc0a064d9348bf5e7ee00f0269be0a887517`: Sentanu Jaya CI and PHP & PostgreSQL Tests PASS; Browser E2E run `48334086281` remains IN_PROGRESS at this update. Keep Acceptance milestone IN_PROGRESS until Browser E2E completes successfully.

Safeguards:
- No production code, permission grants, stock movements, valuation, tax, payment, or business rules changed.
- Only `feat/sidebar-collapse-navigation-new` is used; no branch switch, merge, deployment, or destructive operation.


## Correction — Material inventory permission test syntax (2026-12-09)

The first CI run for inventory permission commit `41d1eeba06fa546dee30c605b0e2b5d25a0c522f` exposed a PHP parse error at line 53 in the newly added test: fully-qualified model namespaces were written with doubled leading namespace separators. Frontend build/lint passed; backend PHPUnit failed before test execution. This is isolated to the new test and does not indicate a production-code regression.

Fix:
- Corrected the two test model references to valid single-leading-backslash PHP namespaces in `backend/tests/Feature/Api/V1/InventoryMaterialApiTest.php`.
- Fix commit: `d462d18de7be10f394bf7a26d3033144790a019e` — `fix(tests): correct inventory model namespace syntax`.
- No production source or business behavior changed.
- Re-run verification is supplied by the workflow triggered from the fix commit; do not close the task until all relevant workflows pass.

Related verification:
- Customer Acceptance commit `31d5bc0a064d9348bf5e7ee00f0269be0a887517` had Sentanu Jaya CI and PHP & PostgreSQL Tests passing, but its Browser E2E run was cancelled when the newer commit superseded it. The newer commit's Browser E2E must pass before Acceptance can be marked DONE.


## Correction — Duplicate material inventory permission test (2026-12-09)

Status: IN_PROGRESS — redundant test removed; verify the existing comprehensive regression test on the updated branch before closing the permission milestone.

Root cause:
- CI for code commit `d462d18de7be10f394bf7a26d3033144790a019e` failed in the newly added test because its manually created Material Receipt omitted required `supplier_id` (PostgreSQL NOT NULL constraint).
- Further review found an earlier test, `test_staff_can_view_material_receipt_and_usage_but_cannot_create_post_or_cancel`, already covers STAFF list/detail access, create/post/cancel denial for both document types, unchanged DRAFT statuses, and no stock movement. The additional test duplicated this coverage.

Resolution:
- Removed only the redundant test method from `backend/tests/Feature/Api/V1/InventoryMaterialApiTest.php` rather than adding another fixture or changing production behavior.
- Existing comprehensive permission test and all inventory business tests were retained unchanged.
- Cleanup commit: `02e666505b47a131fb94800118a03e772ca038e2` — `test(inventory): remove duplicate staff permission coverage`.
- No controller, permission grant, inventory service, database schema, stock valuation, or business rule changed.

Verification:
- The prior CI run for `d462d18de7be10f394bf7a26d3033144790a019e` failed only at the redundant test fixture; frontend build/lint and Browser E2E passed.
- Re-run Sentanu Jaya CI, PHP & PostgreSQL Tests, and Browser E2E for cleanup commit `02e666505b47a131fb94800118a03e772ca038e2` before marking this milestone DONE.
- Customer Acceptance lifecycle permission coverage is included in the same branch history; keep its milestone IN_PROGRESS until all three workflows pass on the new commit.

Next:
- Confirm all three workflows pass for the cleanup commit.
- Then close the duplicate material-permission task and Customer Acceptance permission task only if the existing tests are included and all checks pass.
- Continue with the next missing endpoint-level permission boundary after inspecting existing tests first; do not duplicate coverage.


## Verification and permission-scope review — inventory / acceptance (2026-12-09)

Updated verification for cleanup commit `02e666505b47a131fb94800118a03e772ca038e2`:
- Sentanu Jaya CI run `48342766640`: PASS.
- PHP & PostgreSQL Tests run `48342766496`: PASS. The retained existing STAFF read-only/mutation-denial test for Material Receipt and Material Usage is included in this successful backend suite.
- Browser E2E run `48342766717`: still reports IN_PROGRESS on the same commit at the latest check. Do not mark the combined milestone fully DONE until it completes successfully.

Additional targeted review (no code changes):
- Customer Return already has STAFF list/detail allowed and create/post/cancel denied coverage, including unchanged DRAFT state and no custody ledger entry.
- Work Order already has STAFF list/detail allowed and create/post/stage movement/QC denied coverage, with no production activity persisted.
- Goods Receipt intentionally allows STAFF to create/update/cancel DRAFT receipts while ADMIN/OWNER alone can submit/post; this behavior is already covered by dedicated tests. Do not tighten these permissions without an approved requirement.
- Invoice/Payment, Customer PO, Surat Jalan, and Customer Acceptance endpoint permission tests were also reviewed; avoid duplicate coverage.
- No permission policy or production behavior was changed during this review.

Current status:
- IN_PROGRESS — final Browser E2E for cleanup commit `02e666505b47a131fb94800118a03e772ca038e2` remains outstanding.
- TODO — resume next backlog item only after this verification closes; prioritize actual reproducible browser/navigation defects rather than adding duplicate permission tests.

## Final verification — inventory / acceptance permission regressions (2026-12-09)

Status: DONE — all required CI workflows completed successfully for cleanup commit `02e666505b47a131fb94800118a03e772ca038e2`.

Verified:
- Sentanu Jaya CI run `48342766640`: PASS.
- PHP & PostgreSQL Tests run `48342766496`: PASS.
- Browser E2E run `48342766717`: PASS (completed 2026-12-09 16:20:59 UTC).
- The retained Material Receipt/Usage test confirms STAFF can read but cannot create, post, or cancel either document; no stock movement is created.
- Customer Acceptance lifecycle tests confirm STAFF cannot submit, post, or cancel; denied operations preserve document states and create no ACCEPTANCE custody ledger entry.
- No production code, role grants, inventory valuation, custody behavior, tax, payment, or business workflow rules were changed.

Completed permission milestones:
- DONE — Customer Acceptance submit/post/draft-cancel STAFF denial.
- DONE — Material Receipt/Usage STAFF read-only boundary and mutation denial.
- DONE — Customer Return and Work Order permission boundaries were already covered; no duplicate tests added.
- DONE — Goods Receipt's intentionally broader STAFF draft permissions remain protected by existing tests.

Next actionable work:
- TODO — inspect the existing responsive sidebar/navigation implementation and browser E2E coverage for role-based visibility, collapsed/expanded state, mobile navigation, and direct-route authorization. Add tests or code only for a demonstrated gap; preserve current navigation design and permission matrix.
- BLOCKED — Master Data XLSX interoperability and Owner UAT; requires real Microsoft Excel/LibreOffice round-trip and Owner validation.
- BLOCKED — Master Data blank-after-save; requires the exact entity/action sequence and browser console/network error to reproduce.
- BLOCKED — Stock Movement backdating chronology/valuation, batch re-receipt, batch-level stock adjustment allocation, and posted receipt/usage reversal pending Owner policy decisions.
- TODO — remaining UI language consistency and translation of database-resident articles after a content export.
- TODO — realistic end-to-end business UAT, document template/print review, and production readiness.

Verification limitations:
- No local worktree or local test execution was available; GitHub Actions results above are the verification evidence.
- No branch switch, merge, deployment, or destructive Git operation was performed.

## Progress update — STAFF browser navigation authorization (2026-12-09)

Status: IN_PROGRESS — targeted browser regression test added; CI verification pending.

Coverage gap:
- Existing E2E verified ADMIN desktop/mobile navigation and sidebar collapse behavior, but did not log in as the dedicated BrowserE2ESeeder STAFF account to verify role-filtered navigation and direct-route denial together.
- Backend permission tests already cover API authorization; this browser test protects the frontend route guard and sidebar visibility without changing permission grants.

Change:
- Added `loginAsStaff()` using the dedicated `agus@sentanu.local` account seeded by `BrowserE2ESeeder` (factory password: `password`).
- Added E2E assertions that STAFF sees allowed operational links, does not see invoice/payment/report/template/user-management links, and is redirected to `/403` when directly opening `/users`.
- No production code, permission matrix, or business behavior changed.

Commit:
- `f73d9c86082e95b003b233a59f80ce494d3fd73e` — `test(e2e): cover staff navigation and direct route permissions`.

Verification:
- Awaiting Sentanu Jaya CI, PHP & PostgreSQL Tests, and Browser E2E for this commit.
- No local worktree or local Playwright execution is available. Do not mark DONE until the browser workflow passes.

Next:
- If CI passes, close this browser navigation coverage task and continue to the next reproducible, non-blocked backlog item.
- If CI fails, inspect the exact failed job/log and correct the root cause before closing.
- Master Data interoperability/Owner UAT, blank-after-save reproduction, stock policy decisions, full business UAT, document print review, and production readiness remain open or blocked as documented above.

## Correction — STAFF E2E login URL assertion (2026-12-09)

The first CI run for STAFF browser navigation commit `f73d9c86082e95b003b233a59f80ce494d3fd73e` found a lint parse error in the new test helper: the dashboard URL regex was over-escaped (`/\\\\/dashboard$/`) and Oxlint interpreted the remaining characters as invalid regex flags. TypeScript and production build passed; backend PHPUnit passed. This was a test-source syntax issue, not a runtime or permission defect.

Fix:
- Corrected the assertion to `/\\/dashboard$/` in `frontend/e2e/functional.spec.ts`.
- Fix commit: `1502e288fb23f59b3f7201d83c112e6c8a01d095` — `fix(e2e): correct staff login URL assertion`.
- Await CI on the fix commit. The earlier Browser E2E run for the malformed test commit is not used as final verification.
## CI follow-up — direct forbidden-route regex correction (2026-12-10)

Status: IN_PROGRESS.

Results for fix commit 1502e288fb23f59b3f7201d83c112e6c8a01d095:
- PHP & PostgreSQL Tests run 48349275444: PASS.
- Sentanu Jaya CI run 48349275439: FAIL only at Oxlint due to a second over-escaped regex in the new STAFF direct-route assertion.
- Browser E2E run 48349275436: FAIL before test execution because the same invalid regex prevented Playwright from loading the spec. The log also reports Chromium install retries; the decisive failure was the test-file SyntaxError and no tests were discovered.

Root cause:
- The helper dashboard URL regex was corrected, but the separate /403 URL regex remained over-escaped. This is the same test-source escaping issue, not an application permission failure.

Correction:
- Changed the direct-route assertion to /\\/403$/ in frontend/e2e/functional.spec.ts.
- Commit: 6cdd516d226a74aeb87c4a8b7c647acd1332a2c0 — fix(e2e): correct staff forbidden route regex.
- Awaiting all CI workflows on this commit. Keep the STAFF navigation milestone IN_PROGRESS until Browser E2E passes.

## Final verification — STAFF browser navigation authorization (2026-12-10)

Status: DONE — all required CI workflows passed for commit `6cdd516d226a74aeb87c4a8b7c647acd1332a2c0`.

Verified:
- Sentanu Jaya CI run `48465107365`: PASS.
- PHP & PostgreSQL Tests run `48465107387`: PASS.
- Browser E2E run `48465107394`: PASS (completed 2026-12-10 03:56:19 UTC).
- Browser E2E completed the Surat Jalan/Invoice print checks, login-intro checks, and full browser suite including the new STAFF navigation/direct-route authorization test.
- STAFF sees the permitted operational navigation links, restricted modules remain hidden, and direct access to `/users` is denied through the frontend route guard.
- The two earlier regex/lint failures were corrected in the E2E test source; the final commit passed lint and browser execution.
- No production application code, permission grants, role matrix, or business rules changed.

Commits:
- `f73d9c86082e95b003b233a59f80ce494d3fd73e` — initial STAFF navigation E2E coverage.
- `1502e288fb23f59b3f7201d83c112e6c8a01d095` — dashboard URL assertion correction.
- `6cdd516d226a74aeb87c4a8b7c647acd1332a2c0` — forbidden-route regex correction.

Next:
- Continue with the next non-blocked backlog item. Prioritize UI language consistency and reproducible defects; do not change blocked stock policies or business/tax/payment rules without Owner approval.
- Keep Master Data XLSX interoperability/Owner UAT, blank-after-save reproduction, realistic business UAT, document print review, and production readiness open as previously documented.


## Progress update — language switcher browser regression (2026-12-10)

Status: IN_PROGRESS — locale switching and persistence browser coverage added; CI verification pending.

Coverage gap:
- The ERP exposes Indonesian/English switching and persists the selected locale in localStorage, but the browser suite did not verify that navigation labels update immediately or that the selected language survives a full reload.
- This is a focused regression test, not a claim that every page's translations have completed an end-to-end language audit.

Change:
- Added a browser test that logs in, verifies Indonesian navigation, switches to English and verifies translated navigation, reloads to verify English persistence, switches back to Indonesian, and reloads to verify Indonesian persistence.
- Corrected the new test's dashboard URL assertion before verification.
- No application runtime code, translation content, permissions, or business rules changed.

Commits:
- `ea6f45c897ae1166b414d431767dbae948950ad1` — initial locale switcher/persistence E2E test.
- `944fe17f7f3674f37da88912b29d030dcbaabe4d` — correct dashboard URL regex in the new test.

Verification:
- Awaiting Sentanu Jaya CI, PHP & PostgreSQL Tests, and Browser E2E for the latest test commit.
- No local worktree or local Playwright execution is available. Do not mark DONE until the browser test passes.

Next:
- If all checks pass, close this regression test and continue the UI language consistency work by fixing only verified missing/incorrect translations with targeted tests.
- If a check fails, inspect the failing job/log and correct the root cause before proceeding.


## Final verification — language switcher browser regression (2026-12-10)

Status: DONE — all required CI workflows passed for test commit `944fe17f7f3674f37da88912b29d030dcbaabe4d`.

Verified:
- Browser E2E run `48469773182`: PASS.
- Sentanu Jaya CI run `48469773223`: PASS.
- PHP & PostgreSQL Tests run `48469773249`: PASS.
- The browser test confirms immediate Indonesian/English navigation updates and persistence of both locale choices after a full reload.
- This closes only the locale-switcher regression; it does not claim that every page has complete translations.

## Progress update — Template Management locale consistency (2026-12-10)

Status: IN_PROGRESS — verified untranslated editor labels corrected and a focused browser regression test added; CI verification pending.

Root cause:
- `TemplateManagementPage.tsx` already translated its page shell, most form labels, and version dialogs through its local `tr()` helper, but several editor controls bypassed it and remained English/Indonesian regardless of the selected locale.
- The gaps included the Visual/HTML Editor actions, version action label, HTML source editor heading, source-code label, and isolated live-preview heading.

Changes:
- Routed those user-facing labels through the existing `tr()` helper without changing editor behavior, template formats, persistence, or permissions.
- Added a browser E2E test that opens Template Management, switches ID/EN, opens the upload modal, and verifies the corresponding page and upload-form labels in both locales.
- No backend, API, database, permission, or business-rule changes.

Commits:
- `c59b5fb7eccdfe5b63af1a33de4a29c53ec3e371` — translate Template Management editor controls.
- `743640ae16a7cfac53a628d6085b77af72b37a52` — translate HTML editor modal headings.
- `fba010180caedbb01842667f9c832c93f63dbb0e` — add Template Management locale E2E coverage.

Verification:
- Awaiting Sentanu Jaya CI, PHP & PostgreSQL Tests, and Browser E2E for the latest test commit.
- No local worktree or local test execution is available. Keep this task IN_PROGRESS until the browser test and all required CI checks pass.

Next:
- If all checks pass, close this targeted Template Management translation regression and continue page-by-page UI language consistency review.
- Do not mark the entire English UI audit complete; database-resident documentation articles remain blocked pending a content export.


## Correction — Template Management E2E compatibility (2026-12-11)

Status: IN_PROGRESS — Browser E2E exposed a compatibility regression; corrected and awaiting verification.

Failure evidence for commit `fba010180caedbb01842667f9c832c93f63dbb0e`:
- Sentanu Jaya CI run `48500828340`: PASS (Backend PHPUnit and frontend build/lint).
- PHP & PostgreSQL Tests run `48500828421`: PASS.
- Browser E2E run `48500828348`: FAIL in existing `e2e/document-templates.spec.ts` before the new locale test could run.
- The existing test timed out while locating a row action by accessible name `/HTML Editor/i`; retries failed identically.

Root cause:
- The translation change renamed the established editor action from `HTML Editor` to `Editor HTML` in Indonesian. Existing browser automation and the editor's familiar product label rely on the stable action name.

Correction:
- Restored the action label to the stable `HTML Editor` name in both locales. Other contextual labels remain translated through `tr()`.
- Fix commit: `be479a07481b4bc918ec40eb2a07afbdf39d2f70`.
- No editor functionality, template data, API, permissions, or business rules changed.

Verification:
- Await CI, PHP/PostgreSQL, and Browser E2E for the fix commit.
- Keep Template Management locale consistency IN_PROGRESS until all required checks pass, including the existing document-template workflow and the new locale test.

Next:
- Review the new browser run's exact result. If it passes, mark this focused translation task DONE and continue page-by-page language review; if it fails, inspect the failing assertion and correct the underlying cause.


## Correction — localized HTML editor E2E assertion (2026-12-11)

Status: IN_PROGRESS — corrected the existing browser test to accept the editor heading in either supported locale; CI verification pending.

Failure evidence for fix commit `be479a07481b4bc918ec40eb2a07afbdf39d2f70`:
- Sentanu Jaya CI run `48702181991`: PASS.
- PHP & PostgreSQL Tests run `48702182025`: PASS.
- Browser E2E run `48702182088`: FAIL in existing `e2e/document-templates.spec.ts`, before the new Template Management locale regression could complete.
- The test expected the English-only heading `HTML Source Editor`, while the page correctly rendered the Indonesian heading `Editor Sumber HTML:` when Indonesian was selected.

Root cause:
- The existing document-template E2E assertion was locale-specific even though the application supports both Indonesian and English. The production heading translation is intentional; reverting it would regress the requested localization.

Correction:
- Updated the existing assertion to accept either `HTML Source Editor` or `Editor Sumber HTML` in `frontend/e2e/document-templates.spec.ts`.
- Commit: `e6a45d7c4dde0c96ccf2a57c525fccac32c0c551` — `test(e2e): accept localized HTML editor heading`.
- No production UI, editor behavior, API, permissions, or business rules changed.

Verification:
- Sentanu Jaya CI run `48755609479`: IN_PROGRESS at documentation update.
- Browser E2E run `48755609549`: IN_PROGRESS at documentation update.
- PHP & PostgreSQL Tests run `48755609349`: IN_PROGRESS at documentation update.
- No local worktree or local test execution is available. Keep Template Management locale consistency IN_PROGRESS until all three workflows pass.

Next:
- Poll the three existing workflow runs; do not rerun or cancel them.
- If all pass, close this targeted locale task and continue page-by-page translation consistency review. If Browser E2E fails, inspect its exact failing assertion/log before changing code.

## Final verification — Template Management locale consistency (2026-12-11)

Status: DONE — all required local and CI checks passed for commit `81b24bcd10e4b53157e3f71f39139df4fe9716be`.

Root cause and correction:
- Browser E2E exposed another locale-specific assertion: the visual editor action correctly renders as `Editor Visual` in Indonesian, while the existing test accepted only `Visual Editor`.
- Updated `frontend/e2e/document-templates.spec.ts` to accept both supported action labels: `/Visual Editor|Editor Visual/i`.
- Commit: `81b24bc` — `test(e2e): accept localized visual editor label`.
- No production UI, editor behavior, API, permissions, database, or business rules changed.

Verification:
- Local isolated SQLite test database: migrations and seed completed successfully.
- Focused Playwright `e2e/document-templates.spec.ts`: PASS, 3/3 tests in 1.1m.
- Frontend `npm run lint`: PASS; existing project warnings only.
- Frontend `npm run build`: PASS.
- Sentanu Jaya CI run `48792611066`: PASS.
- PHP & PostgreSQL Tests run `48792610977`: PASS.
- Browser E2E run `48792611248`: PASS.

Scope:
- This closes the targeted Template Management locale consistency regression.
- It does not claim the broader page-by-page English/Indonesian UI audit is complete; continue only with verified missing or incorrect labels and focused coverage.

## Visual editor locale follow-up (2026-12-11)

Status: DONE — verified Template Management visual-editor labels now follow current Indonesian/English locale.

Scope:
- `VisualEditorModal` now uses existing `useLanguage()` state for editor heading, helper text, actions, HTML-only format notice, GrapesJS block categories/labels, and generated block placeholder content.
- Visual editor reinitializes when locale changes so GrapesJS receives current localized labels. No API, stored template data, permission, or business-rule changes.
- E2E accepts both localized editor heading/save controls and asserts Indonesian persistence helper text.

Verification:
- `npm run lint`: PASS; existing project warnings only.
- `npm run build`: PASS.
- Isolated SQLite migration/seed: PASS.
- Focused Playwright `e2e/document-templates.spec.ts`: PASS, 3/3 tests in 1.1m.
- `git diff --check`: PASS.

## Tasklist status — Audit history & production readiness (2026-12-15 09:36 SEAST)

Status: IN_PROGRESS — local implementation complete for listed audit controls; not committed, pushed, or release-verified.

### Done — verified locally

- [x] PRD audit/history and project change log created.
- [x] Owner-only global audit history with validated filters, one-year online retention, CSV export, and browser print-to-PDF.
- [x] Export audit entry excluded from CSV result; archive command previews by default and monthly schedule is declared.
- [x] Archive stores gzip JSON, SHA-256, entry count, then deletes source only in successful transaction.
- [x] Recursive secret redaction before audit JSON serialization.
- [x] PostgreSQL append-only migration blocks audit update/delete; archive path uses transaction-local bypass flag.
- [x] User role change requires reason and writes allowlisted audit diff.
- [x] Price List Line `unit_price` change requires reason, runs atomically with audit diff, and has edit-form support.
- [x] Post/cancel Material Receipt and Material Usage require a reason; receipt UI collects it and transaction audit records the status diff plus reason. `InventoryMaterialApiTest`: 10 tests, 87 assertions PASS.
- [x] Focused audit regression suite: 17 tests, 159 assertions PASS. Frontend lint/build PASS. `git diff --check` PASS.

### Open — next work

- [ ] Commit and push current audit hardening only after review/approval; then verify all three remote CI workflows.
- [ ] Prove append-only trigger and archive bypass on real PostgreSQL or PostgreSQL CI; local verification uses SQLite.
- [ ] Install and verify production scheduler: `php artisan schedule:run` every minute; prove monthly archive execution and recovery.
- [ ] Add persisted `branch_id` to audit contract before exposing global history to branch-scoped Admins; current global history remains Owner-only.
- [ ] Design authorized archived-log browse/restore workflow; current archives are deliberately not exposed online.
- [ ] Complete reason/audit coverage matrix for stock and document-status endpoints, then implement missing endpoint/UI tests only where gap is proven.
- [ ] Triage Composer security advisories (`55` advisories affecting `12` packages) separately; no dependency upgrade applied in this audit task.
- [ ] Complete production readiness: production env (`APP_DEBUG=false`), HTTPS/secrets, backups plus restore drill, queues/logging/monitoring, opening data, business UAT, and Owner sign-off.

### Existing product backlog — still open

- [ ] Reproduce Master Data blank-after-save defect before changing code.
- [ ] Complete page-by-page ID/EN UI consistency review; database-resident documentation article translation waits for content export.
- [ ] Complete Master Data import/export interoperability and business UAT; see earlier sections for XLSX, atomic import, and coverage details.
- [ ] Run realistic business UAT: Customer PO → custody → production → QC → Surat Jalan → Invoice → Payment.
- [ ] Verify real document templates/browser prints with business data and Owner review.

Do not mark production-ready until every production and Owner-UAT item above has evidence.
