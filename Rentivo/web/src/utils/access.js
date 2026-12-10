/**
 * Role-based access in the app. The server enforces what matters (e.g. verification); this only
 * shapes the menu and keeps users on the pages meant for them.
 */
const OPERATIONS_ROLE = 'Operations User'

/** Pages an Operations User can open: their dashboard, the Operations section, plus pages it links to. */
const OPERATIONS_PATHS = ['/dashboard', '/masters/customers', '/dispatches', '/returns', '/payments', '/transfers', '/damages', '/projects', '/settings']

/** Whose only role is Operations User. */
export const isOperationsOnly = (user) => {
  const roles = user?.roles ?? []
  return roles.length > 0 && roles.every((role) => role === OPERATIONS_ROLE)
}

export const canVerify = (user) => !isOperationsOnly(user)

export const homePath = () => '/dashboard'

export const canOpenPath = (user, path) =>
  !isOperationsOnly(user) || OPERATIONS_PATHS.some((p) => path === p || path.startsWith(`${p}/`))
