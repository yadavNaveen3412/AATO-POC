import { createContext, useCallback, useEffect, useState } from 'react'
import AuthService from '../services/auth.service'

/**
 * AuthContext shape:
 * {
 *   user:          Object | null   — current user with permissions
 *   isLoading:     boolean         — true while /me is in-flight on mount
 *   isAuthenticated: boolean
 *   login:         (credentials) => Promise<void>
 *   logout:        () => Promise<void>
 *   refreshUser:   () => Promise<void>  — re-fetch /me after role changes etc.
 * }
 */
export const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser]         = useState(null)
  const [isLoading, setIsLoading] = useState(true) // start true — check token on mount

  // ── Bootstrap: if a token exists, fetch current user ──────────────────
  useEffect(() => {
    if (!AuthService.hasToken()) {
      setIsLoading(false)
      return
    }
    AuthService.me()
      .then(setUser)
      .catch(() => {
        // Token invalid or expired — clear it
        localStorage.removeItem('auth_token')
        setUser(null)
      })
      .finally(() => setIsLoading(false))
  }, [])

  // ── Login ──────────────────────────────────────────────────────────────
  const login = useCallback(async (credentials) => {
    const { user: loggedInUser } = await AuthService.login(credentials)
    // Fetch full user object (with permissions) after login
    const fullUser = await AuthService.me()
    const signedIn = fullUser ?? loggedInUser
    setUser(signedIn)

    /*
     * Returned as well as stored, because the caller needs it IMMEDIATELY to
     * decide which shell to land in — and the state set above is not readable
     * until the next render, by which time the navigate has already happened.
     */
    return signedIn
  }, [])

  // ── Logout ─────────────────────────────────────────────────────────────
  const logout = useCallback(async () => {
    await AuthService.logout()
    setUser(null)
  }, [])

  // ── Refresh (e.g. after role assignment changes) ───────────────────────
  const refreshUser = useCallback(async () => {
    try {
      const fresh = await AuthService.me()
      setUser(fresh)
    } catch {
      // silently ignore refresh failures
    }
  }, [])

  const value = {
    user,
    isLoading,
    isAuthenticated: !!user,
    login,
    logout,
    refreshUser,
  }

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}