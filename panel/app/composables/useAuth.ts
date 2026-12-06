const STORAGE_KEY = 'wa-agent-panel-token'

/**
 * Admin token kept in localStorage. Demo-grade: a real multi-agent panel
 * would use per-user login.
 */
export function useAuth() {
  const token = useState<string | null>('auth-token', () =>
    import.meta.client ? localStorage.getItem(STORAGE_KEY) : null,
  )

  function login(value: string) {
    token.value = value
    localStorage.setItem(STORAGE_KEY, value)
  }

  function logout() {
    token.value = null
    localStorage.removeItem(STORAGE_KEY)
  }

  return { token, isLoggedIn: computed(() => Boolean(token.value)), login, logout }
}
