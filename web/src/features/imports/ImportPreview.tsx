import { useEffect, useState } from 'react'
import {
    getImportPreview,
    applyImport,
    type ImportPreviewResponse,
    type ImportPreviewRow,
} from '../../services/importService'

interface ImportPreviewProps {
    batchId: number
}

function ImportPreview({ batchId }: ImportPreviewProps) {
    const [preview, setPreview] = useState<ImportPreviewResponse | null>(null)
    const [rows, setRows] = useState<ImportPreviewRow[]>([])
    const [isLoading, setIsLoading] = useState(true)
    const [error, setError] = useState('')
    const [isApplying, setIsApplying] = useState(false)
    const [applyMessage, setApplyMessage] = useState('')
    const [applyError, setApplyError] = useState('')

    useEffect(() => {
        let cancelled = false

        async function loadPreview() {
            setIsLoading(true)
            setError('')

            try {
                const result = await getImportPreview(batchId)

                if (!cancelled) {
                    setPreview(result)
                    setRows(result.rows)
                }
            } catch (err) {
                if (!cancelled) {
                    setError(
                        err instanceof Error
                            ? err.message
                            : 'Unable to retrieve import preview.',
                    )
                }
            } finally {
                if (!cancelled) {
                    setIsLoading(false)
                }
            }
        }

        void loadPreview()

        return () => {
            cancelled = true
        }
    }, [batchId])

    async function handleNextPage() {
        if (!preview || !preview.has_more) return

        setIsLoading(true)
        setError('')

        try {
            const result = await getImportPreview(
                batchId,
                preview.next_after_id,
                preview.limit,
            )

            setPreview(result)
            setRows((currentRows) => [...currentRows, ...result.rows])
        } catch (err) {
            setError(
                err instanceof Error
                    ? err.message
                    : 'Unable to retrieve more preview rows.',
            )
        } finally {
            setIsLoading(false)
        }
    }

    async function handleApply() {
        const confirmed = window.confirm(
            'Are you sure you want to apply this import? This will update the enrolment records.',
        )

        if (!confirmed) return

        setIsApplying(true)
        setApplyError('')
        setApplyMessage('')

        try {
            const result = await applyImport(batchId)

            setPreview((current) =>
                current ? { ...current, status: result.status } : current,
            )

            setApplyMessage(result.message)
        } catch (err) {
            setApplyError(
                err instanceof Error ? err.message : 'Unable to apply import.',
            )
        } finally {
            setIsApplying(false)
        }
    }

    if (isLoading && rows.length === 0) {
        return <p className="preview-message">Loading preview...</p>
    }

    if (error && rows.length === 0) {
        return <p className="preview-error">{error}</p>
    }

    return (
        <div className="preview-container">
            <div className="preview-summary">
                <div>
                    <h3>Preview results</h3>
                    <p>Import batch #{batchId}</p>
                </div>

                <span className="preview-count">
                    {rows.length} rows loaded
                </span>
            </div>

            {error && <p className="preview-error">{error}</p>}

            <div className="table-wrapper">
                <table className="preview-table">
                    <thead>
                        <tr>
                            <th>CSV Line</th>
                            <th>Action</th>
                            <th>Reason</th>
                        </tr>
                    </thead>

                    <tbody>
                        {rows.map((row, index) => (
                            <tr key={`${row.line}-${index}`}>
                                <td>{row.line}</td>
                                <td>
                                    <span className={`action-badge ${row.action}`}>
                                        {row.action}
                                    </span>
                                </td>
                                <td>{row.reason.replaceAll('_', ' ')}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {preview?.status === 'previewed' && (
                <div className="apply-section">
                    <div>
                        <h3>Ready to synchronize?</h3>
                        <p>
                            Apply the reviewed changes to your enrolment database.
                        </p>
                    </div>

                    <button
                        className="primary-button"
                        onClick={handleApply}
                        disabled={isApplying || isLoading}
                    >
                        {isApplying ? 'Applying...' : 'Apply import'}
                    </button>
                </div>
            )}

            {applyMessage && (
                <p className="apply-success">{applyMessage}</p>
            )}

            {applyError && (
                <p className="preview-error">{applyError}</p>
            )}

            {preview?.has_more && (
                <div className="preview-pagination">
                    <button
                        className="secondary-button"
                        onClick={handleNextPage}
                        disabled={isLoading}
                    >
                        {isLoading ? 'Loading...' : 'Load more'}
                    </button>
                </div>
            )}

            {!preview?.has_more && rows.length > 0 && (
                <p className="preview-end">All preview rows loaded.</p>
            )}

            {rows.length === 0 && !error && (
                <p className="preview-message">No preview rows available.</p>
            )}
        </div>
    )
}

export default ImportPreview
