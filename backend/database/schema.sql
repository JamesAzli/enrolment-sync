
CREATE TABLE IF NOT EXISTS enrolments (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

    email VARCHAR(255) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,

    course_code VARCHAR(50) NOT NULL,
    role VARCHAR(20) NOT NULL,

    starts_at TIMESTAMPTZ NOT NULL,
    ends_at TIMESTAMPTZ NOT NULL,

    status VARCHAR(20) NOT NULL,
    source_updated_at TIMESTAMPTZ NOT NULL,

    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    sync_rev TEXT NOT NULL DEFAULT '80bf0e70',

    CONSTRAINT uq_enrolments_email_course
        UNIQUE (email, course_code),

    CONSTRAINT chk_enrolments_email_normalized
        CHECK (email = LOWER(BTRIM(email))),

    CONSTRAINT chk_enrolments_first_name
        CHECK (BTRIM(first_name) <> ''),

    CONSTRAINT chk_enrolments_last_name
        CHECK (BTRIM(last_name) <> ''),

    CONSTRAINT chk_enrolments_role
        CHECK (role IN ('student', 'teacher', 'assistant')),

    CONSTRAINT chk_enrolments_status
        CHECK (status IN ('active', 'suspended')),

    CONSTRAINT chk_enrolments_dates
        CHECK (ends_at > starts_at)
);

CREATE INDEX IF NOT EXISTS idx_enrolments_course_code
    ON enrolments (course_code);

CREATE INDEX IF NOT EXISTS idx_enrolments_source_updated_at
    ON enrolments (source_updated_at);
