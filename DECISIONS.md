# Technical Decisions

This document records the key implementation decisions made during the development of Enrolment Sync.

## 1. Enrolment Identity

**Decision:** Use the combination of normalized email and course code as the enrolment's natural key.

**Rationale:** An enrolment is associated with a specific person and course. Using both fields identifies the record while allowing a person to enrol in multiple courses.

The database enforces uniqueness through a composite constraint on `(email, course_code)`.

## 2. Source of Truth

**Decision:** Treat the incoming CSV file as the source of truth, subject to source timestamp validation.

**Rationale:** The import should reflect the institution's latest enrolment data. However, an incoming record must not overwrite an existing record when its `source_updated_at` is older.

## 3. Timestamp Handling

**Decision:** Interpret incoming timestamps using the `Pacific/Auckland` timezone and store them in PostgreSQL as UTC timestamps.

**Rationale:** This ensures consistent timestamp handling while respecting the institution's local timezone.

## 4. Duplicate Records

**Decision:** Identify duplicates using normalized email, course code, and role.

**Rationale:** When multiple records refer to the same enrolment with the same role, the later record is classified as a duplicate. Older source timestamps are classified as stale instead.

## 5. Role Conflicts

**Decision:** Treat records with the same email and course code but different roles as conflicts.

**Rationale:** The database identifies enrolments by email and course code. Different roles for the same enrolment therefore require review rather than automatic application.

## 6. Staging Before Applying

**Decision:** Stage imported CSV records in the database before applying changes to enrolments.

**Rationale:** Separating import preparation from application allows records to be parsed, validated, classified, and reviewed before modifying existing enrolment data.

## 7. Transactional Application

**Decision:** Apply reviewed changes within a database transaction.

**Rationale:** This prevents partially applied imports if an error occurs during synchronization.

## 8. Paginated Preview

**Decision:** Retrieve preview results in pages instead of loading the entire import into the frontend.

**Rationale:** Pagination limits the amount of data returned per request and supports large CSV imports.

## 9. Shared Import Logic

**Decision:** Use a shared backend import core for both CLI and HTTP API workflows.

**Rationale:** Both entry points should follow the same parsing, validation, and classification rules to avoid inconsistent import behavior.

## 10. Dry-Run Support

**Decision:** Support dry-run imports through the CLI.

**Rationale:** Users can inspect import results without permanently applying enrolment changes.

