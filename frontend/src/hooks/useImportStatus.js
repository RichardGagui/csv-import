import { useState, useEffect, useRef } from 'react'

const POLL_INTERVAL_MS = 2000
const TERMINAL_STATUSES = ['completed', 'failed']

export default function useImportStatus(importId, apiUrl) {
  const [status, setStatus] = useState(null)
  const timerRef = useRef(null)

  useEffect(() => {
    if (timerRef.current) {
      clearInterval(timerRef.current)
      timerRef.current = null
    }

    if (!importId) {
      setStatus(null)
      return
    }

    setStatus(null)

    const fetchStatus = async () => {
      try {
        const res = await fetch(`${apiUrl}/api/import/${importId}`)
        if (!res.ok) return
        const data = await res.json()
        setStatus(data)
        if (TERMINAL_STATUSES.includes(data.status)) {
          clearInterval(timerRef.current)
          timerRef.current = null
        }
      } catch {
        // 네트워크 에러는 무시하고 계속 polling
      }
    }

    fetchStatus()
    timerRef.current = setInterval(fetchStatus, POLL_INTERVAL_MS)

    return () => {
      if (timerRef.current) clearInterval(timerRef.current)
    }
  }, [importId, apiUrl])

  return status
}