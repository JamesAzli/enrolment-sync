export interface ImportUploadResponse {
  message: string
  batch_id: number
  filename: string
  status: 'previewed'
}

export interface ApiError {
  error: string
}

export type ImportAction =
  | 'create'
  | 'update'
  | 'unchanged'
  | 'skip'
  | 'conflict'

export interface ImportPreviewRow {
  line: number
  email: string
  first_name: string
  last_name: string
  course_code: string
  role: string
  starts_at: string
  ends_at: string
  status: string
  source_updated_at: string
  action: ImportAction
  reason: string
}

export interface ImportPreviewResponse {
  batch_id: number
  status: 'previewed' | 'applied'
  after_id: number
  next_after_id: number
  limit: number
  has_more: boolean
  rows: ImportPreviewRow[]
}

export interface ImportApplyResponse {
  message: string
  batch_id: number
  status: 'applied'
}

const API_BASE_URL = '/api'

async function handleResponse<T>(response: Response): Promise<T> {
  const data = await response.json()

  if (!response.ok) {
    throw new Error(
      (data as ApiError).error || 'An unexpected API error occurred.',
    )
  }

  return data as T
}

export async function uploadImport(
  file: File,
): Promise<ImportUploadResponse> {
  const formData = new FormData()
  formData.append('file', file)

  const response = await fetch(`${API_BASE_URL}/imports`, {
    method: 'POST',
    body: formData,
  })

  return handleResponse<ImportUploadResponse>(response)
}

export async function getImportPreview(
  batchId: number,
  afterId = 0,
  limit = 50,
  action?: ImportAction,
): Promise<ImportPreviewResponse> {
  const params = new URLSearchParams({
    after_id: String(afterId),
    limit: String(limit),
  })

  if (action) {
    params.set('action', action)
  }

  const response = await fetch(
    `${API_BASE_URL}/imports/${batchId}/preview?${params}`,
  )

  return handleResponse<ImportPreviewResponse>(response)
}

export async function applyImport(
  batchId: number,
): Promise<ImportApplyResponse> {
  const response = await fetch(
    `${API_BASE_URL}/imports/${batchId}/apply`,
    {
      method: 'POST',
    },
  )

  return handleResponse<ImportApplyResponse>(response)
}

export function downloadRejects(batchId: number): void {
  window.location.href = `${API_BASE_URL}/imports/${batchId}/rejects`
}
