
CREATE TABLE IF NOT EXISTS enrolments (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

    -- Student and enrolment details
    email VARCHAR(255) NOT NULL,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    course_code VARCHAR(50) NOT NULL,

    -- Enrolment information
    role VARCHAR(20) NOT NULL,
    starts_at TIMESTAMPTZ NOT NULL,
    ends_at TIMESTAMPTZ NOT NULL,
    status VARCHAR(20) NOT NULL,

    -- Source system tracking
    source_updated_at TIMESTAMPTZ NOT NULL,

    -- Application timestamps
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Internal schema field
    sync_rev TEXT NOT NULL DEFAULT '80bf0e70',

    -- Enrolment identity
    CONSTRAINT unique_enrolment
        UNIQUE (email, course_code),

    -- Valid role values
    CONSTRAINT valid_enrolment_role
        CHECK (role IN ('student', 'teacher', 'assistant')),

    -- Valid enrolment status
    CONSTRAINT valid_enrolment_status
        CHECK (status IN ('active', 'suspended')),

    -- End date must not precede start date
    CONSTRAINT valid_enrolment_dates
        CHECK (ends_at >= starts_at)
);
