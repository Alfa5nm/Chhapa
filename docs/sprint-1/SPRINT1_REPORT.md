# Sprint 1 report

**Goal** — Implement F01, the business-specific printing catalogue.

**Attainment, 16 November 2026 (Asia/Dhaka)** — F01 is implemented and locally verified; F02–F25 remain planned. All twelve feature tests passed on SQLite with 81 assertions. The isolated MariaDB 10.4.32 database migrated and seeded successfully. Real Chrome checks passed for creation/editing, draft privacy, publication, server validation, second-business denial, provider filters and a focused mobile-width check. Six genuine screenshots are captured and inserted into `docs/srs/Chhapa_CSE470_SRS_Sprint1_EVIDENCED.docx`; original SRS retained. No application source changes were needed during this verification pass.

**Evidence** — See the [test results](../evidence/sprint-1/TEST_RESULTS.md), raw PHPUnit output, source/image hash inventories, and [screenshot manifest](../evidence/sprint-1/SCREENSHOT_MANIFEST.md).

**Repository** — https://github.com/Alfa5nm/Chhapa is public. On 16 November 2026, at the student's request, initial commit `abf602a8289120d60ddf65560cb1e8ca731d5090` was pushed to main and public visibility verified. Local origin is configured and main tracks origin/main. The original SRS/capture records describe the earlier uncommitted state; see PUBLICATION.md. No retrospective Git history or individual student contribution is claimed.

**Remaining checks** — Confirm faculty collaborator requirements, actual individual contributions and technical understanding, requirements/feature-count approval, and the submission destination. No team review ceremony is claimed. This evidence was collected on 16 November, after the stated 15 November checkpoint, and does not establish timely submission. Apache deployment, full automated tests on MariaDB, load/concurrency, and comprehensive cross-browser/accessibility checks were not performed.

**AI use** — ChatGPT Codex assisted with implementation, tests, setup, real browser verification, screenshot capture and documentation. Actual student changes and technical review remain to be recorded.
