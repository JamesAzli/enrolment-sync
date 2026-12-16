# Enrolment Sync

A CSV-based enrolment synchronization tool built with PHP 8.4, PostgreSQL 16, React, and TypeScript.

The application imports enrolment records from CSV files, validates them, compares them against existing database records, and provides a preview before applying changes.

## Features

- CSV upload and parsing
- Enrolment data validation
- Duplicate and role-conflict detection
- Stale record detection using `source_updated_at`
- Import preview with action filtering
- Paginated preview results
- Apply reviewed imports to PostgreSQL
- Download rejected records as `rejects.csv`
- CLI import with dry-run and JSON output
- Transactional database updates

## Tech Stack

| Component | Technology |
|---|---|
| Frontend | React, TypeScript, Vite |
| Backend | PHP 8.4 |
| Database | PostgreSQL 16 |
| Infrastructure | Docker Compose |
| Testing | PHPUnit |

## Prerequisites

- Docker Desktop
- Docker Compose
- Git

## Getting Started

### 1. Clone the repository

```bash
git clone <repository-url>
cd enrolment-sync
```

### 2. Configure environment variables

Configure the database credentials in your Docker Compose environment.

The application uses:

| Variable | Purpose |
|---|---|
| `POSTGRES_USER` | PostgreSQL username |
| `POSTGRES_PASSWORD` | PostgreSQL password |
| `POSTGRES_DB` | PostgreSQL database name |
| `DB_HOST` | Database host |
| `DB_USER` | Database username |
| `DB_PASSWORD` | Database password |
| `DB_NAME` | Database name |

### 3. Start the application

```bash
docker compose up -d --build
```

### 4. Initialize the database schema

```bash
docker compose run --rm api php bin/sync create-schema
```

### 5. Open the application

- Frontend: http://localhost:5173
- API: http://localhost:8000

## Web Application Workflow

1. **Upload:** Select an enrolment CSV file.
2. **Validate:** The application parses and validates the uploaded records.
3. **Preview:** Review the classified records, including their details, actions, and reasons.
4. **Filter:** Filter preview results by action.
5. **Apply:** Apply the reviewed changes to the database.
6. **Download rejects:** Download skipped and conflicting records as `rejects.csv`.

## CLI Usage

The CLI supports CSV imports, dry runs, and JSON or text output.

### Create the database schema

```bash
docker compose run --rm api php bin/sync create-schema
```

### Import a CSV file

```bash
docker compose run --rm api php bin/sync import --file sample/enrolments_sample.csv
```

### Perform a dry run

```bash
docker compose run --rm api php bin/sync import --file sample/enrolments_sample.csv --dry-run
```

### Output JSON

```bash
docker compose run --rm api php bin/sync import --file sample/enrolments_sample.csv --format=json
```

### Dry run with JSON output

```bash
docker compose run --rm api php bin/sync import --file sample/enrolments_sample.csv --dry-run --format=json
```

## Import Actions

| Action | Description |
|---|---|
| `create` | New enrolment record |
| `update` | Existing enrolment record requires an update |
| `unchanged` | Existing record already matches |
| `skip` | Record is invalid, duplicated, or stale |
| `conflict` | Conflicting roles exist for the same enrolment |

## Validation Reason Codes

| Reason | Description |
|---|---|
| `ok` | Record passed validation |
| `invalid_email` | Invalid email address |
| `missing_field` | Required field is missing |
| `bad_date` | Invalid date value |
| `ends_before_start` | End date is earlier than start date |
| `role_conflict_in_file` | Conflicting roles for the same enrolment |
| `stale_source` | Incoming record is older than the existing record |
| `duplicate_in_file` | Duplicate enrolment within the CSV file |

## CSV Format

The CSV file must contain these columns:

```csv
email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at
```

Timestamps are interpreted using the `Pacific/Auckland` timezone and stored in UTC.

## Running Tests

Run the PHPUnit test suite:

```bash
docker compose run --rm api vendor/bin/phpunit backend/tests
```

Build the frontend:

```bash
docker compose run --rm web npm run build
```

## Project Structure

```text
enrolment-sync/
├── backend/
│   ├── database/
│   ├── public/
│   ├── scripts/
│   ├── src/
│   └── tests/
├── web/
│   └── src/
│       ├── features/
│       └── services/
├── sample/
├── docs/
├── bin/
├── docker-compose.yml
├── README.md
├── DECISIONS.md
└── AI_USAGE.md
```
