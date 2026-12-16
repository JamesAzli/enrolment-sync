# AI Usage Disclosure

AI tools were used as development assistants during the implementation of Enrolment Sync. All generated suggestions and code were reviewed, tested, and adjusted as necessary.

## Areas Where AI Assisted

### 1. Architecture and Implementation Planning
- Discussed the application structure and separation of responsibilities between the frontend, API, CLI, and shared import logic.
- Reviewed approaches for CSV parsing, validation, staging, and synchronization.
- Discussed database constraints and enrolment identification.

### 2. Backend Development
- Assisted with PHP implementation and debugging.
- Reviewed PostgreSQL queries and staging operations.
- Helped investigate import validation, duplicate detection, stale records, and role conflicts.
- Assisted with CLI and HTTP API implementation.

### 3. Frontend Development
- Assisted with React and TypeScript component implementation.
- Reviewed API integration, pagination, action filters, and import preview rendering.
- Helped troubleshoot frontend build and styling issues.

### 4. Testing and Debugging
- Assisted in interpreting PHPUnit output and resolving errors.
- Helped review API responses and import behavior.
- Suggested commands for verifying Docker services, PHP syntax, and frontend builds.

### 5. Documentation
- Assisted in preparing the README, technical decisions, and this AI usage disclosure.

## Example of an Incorrect AI Suggestion

During API development, an initial suggestion used PHP's `fputcsv()` without explicitly providing the escape parameter.

This produced a PHP 8.4 deprecation warning because the default escape parameter is deprecated.

**Correction:** The implementation was updated to explicitly pass an empty escape string:

```php
fputcsv($stream, $headers, ',', '"', '');
```

The same adjustment was applied when writing CSV data rows.

The updated implementation was tested to verify that CSV output worked without the deprecation warning.

## Verification and Responsibility

AI-generated suggestions were not treated as automatically correct. Implementation decisions and code changes were reviewed and verified through:

- PHPUnit automated tests
- Frontend production builds
- PHP syntax checks
- API endpoint testing
- Browser-based workflow testing
- Manual review of import results

The developer remains responsible for the final implementation, technical decisions, testing, and submitted code.