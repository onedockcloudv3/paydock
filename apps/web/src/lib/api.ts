const apiBase = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000').replace(/\/$/, '')

function readCookie(name: string): string | null {
  const match = document.cookie.split('; ').find((row) => row.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.split('=').slice(1).join('=')) : null
}

export async function api<T>(path: string, options: RequestInit = {}): Promise<T> {
  const method = (options.method || 'GET').toUpperCase()
  const headers = new Headers(options.headers || {})
  headers.set('Accept', 'application/json')
  if (options.body && !(options.body instanceof FormData)) headers.set('Content-Type', 'application/json')
  const csrf = readCookie('XSRF-TOKEN')
  if (csrf && !['GET', 'HEAD', 'OPTIONS'].includes(method)) headers.set('X-XSRF-TOKEN', csrf)

  const response = await fetch(`${apiBase}${path}`, {
    ...options,
    method,
    headers,
    credentials: 'include',
  })

  const payload = await response.json().catch(() => ({}))
  if (!response.ok) {
    const validation = payload.errors ? Object.values(payload.errors).flat().join(' ') : null
    throw new Error(validation || payload.message || 'Something went wrong. Please try again.')
  }
  return payload as T
}

export async function csrf(): Promise<void> {
  await fetch(`${apiBase}/sanctum/csrf-cookie`, { credentials: 'include', headers: { Accept: 'application/json' } })
}
