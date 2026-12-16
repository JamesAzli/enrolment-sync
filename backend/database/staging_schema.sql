CREATE TABLE IF NOT EXISTS import_batches (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

    filename TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'processing',

    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMPTZ,

    CONSTRAINT valid_import_batch_status
        CHECK (status IN ('processing', 'previewed', 'applied', 'failed'))
);

CREATE TABLE IF NOT EXISTS import_rows (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,

    batch_id BIGINT NOT NULL
        REFERENCES import_batches(id) ON DELETE CASCADE,

    line_number BIGINT NOT NULL,

    data JSONB,

    action VARCHAR(20),
    reason VARCHAR(50),

    CONSTRAINT unique_import_row
        UNIQUE (batch_id, line_number),

    CONSTRAINT valid_import_action
        CHECK (
            action IS NULL
            OR action IN ('create', 'update', 'unchanged', 'skip', 'conflict')
        )
);

CREATE INDEX IF NOT EXISTS idx_import_rows_batch
    ON import_rows(batch_id);

CREATE INDEX IF NOT EXISTS idx_import_rows_batch_action
    ON import_rows(batch_id, action);

CREATE INDEX IF NOT EXISTS idx_import_rows_role_conflicts
ON import_rows (
    batch_id,
    (data->>'email'),
    (data->>'course_code'),
    (data->>'role')
)
WHERE action IS NULL;

CREATE INDEX IF NOT EXISTS idx_import_rows_duplicates
ON import_rows (
    batch_id,
    (data->>'email'),
    (data->>'course_code'),
    (data->>'role'),
    line_number
)
WHERE action IS NULL;

CREATE INDEX IF NOT EXISTS idx_import_rows_batch_id
ON import_rows (batch_id, id);
