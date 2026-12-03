import { createContext, useContext, useEffect, useState } from 'react'
import api, { tokenStore } from '../services/apiClient'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [token, setToken] = useState(() => tokenStore.get())
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (token) {
      api.get('/auth/me')
        .then((r) => setUser(r.data.data ?? r.data))
        .catch(() => {
          tokenStore.clear()
          setToken(null)
        })
        .finally(() => setLoading(false))
    } else {
      setLoading(false)
    }
  }, [])

  const login = async (email, password, remember = true) => {
    const r = await api.post('/auth/login', { email, password })
    const data = r.data.data ?? r.data
    tokenStore.set(data.token, remember)
    setToken(data.token)
    setUser(data.user)
    return data
  }

  const refreshUser = async () => {
    const r = await api.get('/auth/me')
    setUser(r.data.data ?? r.data)
  }

  const logout = async () => {
    try {
      await api.post('/auth/logout')
    } catch {
      // proceed even if server rejects
    } finally {
      tokenStore.clear()
      setToken(null)
      setUser(null)
    }
  }

  return (
    <AuthContext.Provider value={{ user, token, login, logout, loading, refreshUser }}>
      {children}
    </AuthContext.Provider>
  )
}

export const useAuth = () => {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used within AuthProvider')
  return ctx
}
