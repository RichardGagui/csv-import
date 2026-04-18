import { useState, useRef, useCallback } from 'react'
import useImportStatus from './hooks/useImportStatus'

const API_URL = ''

const STATUS_META = {
  queued: { label: 'Queued', color: '#888' },
  processing: { label: 'Processing', color: '#2563eb' },
  completed: { label: 'Completed', color: '#16a34a' },
  failed: { label: 'Failed', color: '#dc2626' },
}

export default function App() {
  const [file, setFile] = useState(null)
  const [importing, setImporting] = useState(false)
  const [importId, setImportId] = useState(null)
  const [uploadError, setUploadError] = useState(null)
  const inputRef = useRef()

  const status = useImportStatus(importId, API_URL)

  const handleFileChange = (e) => {
    setFile(e.target.files[0] || null)
    setUploadError(null)
  }

  const handleSubmit = useCallback(async (e) => {
    e.preventDefault()
    if (!file) return
    setImporting(true)
    setUploadError(null)
    setImportId(null)

    const formData = new FormData()
    formData.append('file', file)

    try {
      const res = await fetch(`${API_URL}/api/import`, { method: 'POST', body: formData })
      if (!res.ok) {
        const data = await res.json().catch(() => ({}))
        throw new Error(data.message || `Upload failed (HTTP ${res.status})`)
      }
      const { import_id } = await res.json()
      setImportId(import_id)
    } catch (err) {
      setUploadError(err.message)
    } finally {
      setImporting(false)
    }
  }, [file])

  const reset = () => {
    setFile(null); setImportId(null); setUploadError(null)
    if (inputRef.current) inputRef.current.value = ''
  }

  const progressPct = status && status.total_rows > 0
    ? Math.round((status.processed_rows / status.total_rows) * 100) : 0

  return (
    <div style={s.page}>
      <div style={s.card}>
        <h1 style={s.title}>Patient Appointment Import</h1>
        <p style={s.subtitle}>Upload a CSV (up to 100,000 rows). Processing happens in the background.</p>

        {!importId && (
          <form onSubmit={handleSubmit} style={s.form}>
            <label style={s.fileLabel}>
              <input ref={inputRef} type="file" accept=".csv"
                onChange={handleFileChange} style={s.fileInput} />
              {file ? file.name : 'Choose a CSV file…'}
            </label>
            {uploadError && <p style={s.errMsg}>{uploadError}</p>}
            <button type="submit" disabled={!file || importing}
              style={{ ...s.btn, opacity: (!file || importing) ? 0.5 : 1 }}>
              {importing ? 'Uploading…' : 'Import CSV'}
            </button>
          </form>
        )}

        {importId && status && (
          <div>
            <div style={s.statusRow}>
              <span style={s.statusLabel}>Status</span>
              <span style={{ ...s.badge, background: STATUS_META[status.status]?.color || '#888' }}>
                {STATUS_META[status.status]?.label || status.status}
              </span>
            </div>

            <div style={s.track}>
              <div style={{ ...s.bar, width: `${progressPct}%` }} />
            </div>
            <p style={s.progressText}>
              {status.processed_rows.toLocaleString()} / {status.total_rows.toLocaleString()} rows ({progressPct}%)
            </p>

            <div style={s.statsRow}>
              <Stat label="Total rows" value={status.total_rows.toLocaleString()} />
              <Stat label="Processed" value={status.processed_rows.toLocaleString()} />
              <Stat label="Errors" value={status.error_count.toLocaleString()} danger={status.error_count > 0} />
            </div>

            {status.errors?.length > 0 && (
              <div style={{ marginTop: 20 }}>
                <h3 style={s.errTitle}>
                  Validation errors
                  {status.error_count > 100 &&
                    <span style={s.muted}> (showing first 100 of {status.error_count.toLocaleString()})</span>}
                </h3>
                <div style={s.tableWrap}>
                  <table style={s.table}>
                    <thead>
                      <tr>
                        <th style={s.th}>Row</th>
                        <th style={s.th}>Column</th>
                        <th style={s.th}>Message</th>
                      </tr>
                    </thead>
                    <tbody>
                      {status.errors.map((err, i) => (
                        <tr key={i} style={i % 2 === 0 ? s.trE : s.trO}>
                          <td style={s.td}>{err.row}</td>
                          <td style={{ ...s.td, fontFamily: 'monospace' }}>{err.column}</td>
                          <td style={s.td}>{err.message}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            )}

            {(status.status === 'completed' || status.status === 'failed') && (
              <button onClick={reset} style={{ ...s.btn, marginTop: 24 }}>
                Import another file
              </button>
            )}
          </div>
        )}

        {importId && !status && <p style={s.muted}>Waiting for job status…</p>}
      </div>
    </div>
  )
}

function Stat({ label, value, danger = false }) {
  return (
    <div style={s.stat}>
      <span style={{ fontSize: 22, fontWeight: 700, color: danger ? '#dc2626' : '#111' }}>{value}</span>
      <span style={{ fontSize: 12, color: '#64748b' }}>{label}</span>
    </div>
  )
}

const s = {
  page: { minHeight: '100vh', background: '#f1f5f9', display: 'flex', alignItems: 'flex-start', justifyContent: 'center', padding: '48px 16px', fontFamily: 'system-ui,sans-serif' },
  card: { background: '#fff', borderRadius: 12, boxShadow: '0 1px 3px rgba(0,0,0,.1)', padding: 40, width: '100%', maxWidth: 680 },
  title: { fontSize: 24, fontWeight: 600, margin: '0 0 8px', color: '#111' },
  subtitle: { fontSize: 14, color: '#64748b', margin: '0 0 32px' },
  form: { display: 'flex', flexDirection: 'column', gap: 16 },
  fileLabel: { display: 'block', padding: '12px 16px', border: '1.5px dashed #cbd5e1', borderRadius: 8, cursor: 'pointer', fontSize: 14, color: '#475569', textAlign: 'center' },
  fileInput: { display: 'none' },
  btn: { padding: '12px 24px', background: '#2563eb', color: '#fff', border: 'none', borderRadius: 8, fontSize: 15, fontWeight: 500, cursor: 'pointer' },
  errMsg: { color: '#dc2626', fontSize: 14, margin: 0 },
  statusRow: { display: 'flex', alignItems: 'center', gap: 12, marginBottom: 20 },
  statusLabel: { fontSize: 14, color: '#64748b' },
  badge: { fontSize: 13, fontWeight: 600, color: '#fff', padding: '3px 10px', borderRadius: 999 },
  track: { height: 8, background: '#e2e8f0', borderRadius: 99, overflow: 'hidden', marginBottom: 8 },
  bar: { height: '100%', background: '#2563eb', borderRadius: 99, transition: 'width .4s ease' },
  progressText: { fontSize: 13, color: '#64748b', margin: '0 0 20px' },
  statsRow: { display: 'flex', gap: 16, padding: '16px 0', borderTop: '1px solid #f1f5f9', borderBottom: '1px solid #f1f5f9', marginBottom: 24 },
  stat: { display: 'flex', flexDirection: 'column', gap: 2, flex: 1 },
  errTitle: { fontSize: 16, fontWeight: 600, margin: '0 0 12px', color: '#111' },
  muted: { fontSize: 13, color: '#64748b', fontWeight: 400 },
  tableWrap: { overflowX: 'auto', borderRadius: 8, border: '1px solid #e2e8f0' },
  table: { width: '100%', borderCollapse: 'collapse', fontSize: 13 },
  th: { padding: '8px 12px', textAlign: 'left', background: '#f8fafc', color: '#64748b', fontWeight: 600, borderBottom: '1px solid #e2e8f0' },
  td: { padding: '8px 12px', color: '#374151', verticalAlign: 'top' },
  trE: { background: '#fff' },
  trO: { background: '#f8fafc' },
}