import { useRef, useState } from 'react'
import { uploadImport, type ImportUploadResponse } from '../../services/importService'

interface ImportUploadProps {
  onUploaded: (result: ImportUploadResponse) => void
}

function ImportUpload({ onUploaded }: ImportUploadProps) {
  const fileInputRef = useRef<HTMLInputElement>(null)

  const [file, setFile] = useState<File | null>(null)
  const [isUploading, setIsUploading] = useState(false)
  const [error, setError] = useState('')

  const handleFileChange = (selectedFile?: File) => {
    setError('')
    setFile(selectedFile ?? null)
  }

  const handleUpload = async () => {
    if (!file) {
      setError('Please select a CSV file.')
      return
    }

    if (!file.name.toLowerCase().endsWith('.csv')) {
      setError('Only CSV files are accepted.')
      return
    }

    setIsUploading(true)
    setError('')

    try {
      const result = await uploadImport(file)
      onUploaded(result)
      setFile(null)

      if (fileInputRef.current) {
        fileInputRef.current.value = ''
      }
    } catch (err) {
      setError(
        err instanceof Error ? err.message : 'Unable to upload CSV file.',
      )
    } finally {
      setIsUploading(false)
    }
  }

  return (
    <div className="upload-area">
      <input
        ref={fileInputRef}
        type="file"
        accept=".csv,text/csv"
        hidden
        onChange={(event) => handleFileChange(event.target.files?.[0])}
      />

      <div className="upload-icon">↑</div>
      <h3>Upload your CSV file</h3>
      <p>Choose a CSV file containing your SIS enrolment records.</p>

      <button
        className="secondary-button"
        type="button"
        onClick={() => fileInputRef.current?.click()}
        disabled={isUploading}
      >
        Browse files
      </button>

      {file && (
        <div className="selected-file">
          <strong>{file.name}</strong>
          <span>{(file.size / 1024).toFixed(1)} KB</span>
        </div>
      )}

      {error && <p className="upload-error">{error}</p>}

      <button
        className="primary-button"
        type="button"
        onClick={handleUpload}
        disabled={!file || isUploading}
      >
        {isUploading ? 'Uploading...' : 'Upload and preview'}
      </button>

      <span className="upload-hint">
        CSV format only · Maximum file size depends on server configuration
      </span>
    </div>
  )
}

export default ImportUpload
