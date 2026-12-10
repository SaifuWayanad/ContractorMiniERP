import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Building2, CheckCircle2, KeyRound, Pencil, Plus, Search, ShieldCheck, Trash2, UserRound, Users } from 'lucide-react'
import { del, get, post, put } from '../../services/apiClient'
import { useAuth } from '../../contexts/AuthContext'
import Modal from '../../components/Modal/Modal'
import { cn } from '../../utils/cn'
import { apiErrorMessage } from '../../utils/format'

const input = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:bg-gray-50 disabled:text-gray-500'
const label = 'mb-1 block text-sm font-medium text-gray-700'
const primaryButton = 'inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700 disabled:opacity-60'

function Field({ name, title, hint, error, children, className }) {
  return (
    <div className={className}>
      <label htmlFor={name} className={label}>{title}</label>
      {children}
      {hint && !error && <p className="mt-1 text-xs text-gray-400">{hint}</p>}
      {error && <p className="mt-1 text-xs text-red-600">{error}</p>}
    </div>
  )
}

function Card({ title, subtitle, children, footer }) {
  return (
    <section className="rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
      <header className="border-b border-gray-100 px-6 py-4">
        <h2 className="text-base font-semibold text-gray-900">{title}</h2>
        {subtitle && <p className="mt-0.5 text-sm text-gray-500">{subtitle}</p>}
      </header>
      <div className="px-6 py-5">{children}</div>
      {footer && <footer className="flex items-center justify-end gap-3 border-t border-gray-100 bg-gray-50/60 px-6 py-3">{footer}</footer>}
    </section>
  )
}

function Saved({ show }) {
  return show ? <span className="inline-flex items-center gap-1.5 text-sm text-green-700"><CheckCircle2 className="h-4 w-4" /> Saved</span> : null
}

const fieldErrors = (error) => {
  const errors = error?.response?.data?.errors ?? {}
  return Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]]))
}

/* ---------------------------------------------------------------- Company */

function CompanyTab({ canEdit }) {
  const queryClient = useQueryClient()
  const { data } = useQuery({ queryKey: ['settings-company'], queryFn: () => get('/settings/company') })
  const [form, setForm] = useState(null)
  const [saved, setSaved] = useState(false)

  useEffect(() => {
    if (data) {
      setForm({
        legal_name: data.legal_name ?? '', address: data.address ?? '', tax_number: data.tax_number ?? '',
        phone: data.phone ?? '', gpay_number: data.gpay_number ?? '', email: data.email ?? '', invoice_footer: data.invoice_footer ?? '',
      })
    }
  }, [data])

  const save = useMutation({
    mutationFn: (body) => put('/settings/company', body),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['settings-company'] })
      setSaved(true)
      setTimeout(() => setSaved(false), 2500)
    },
  })
  const errors = fieldErrors(save.error)

  if (!form) return <div className="h-80 animate-pulse rounded-xl bg-gray-100" />

  const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }))

  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate(form) }}>
      <Card
        title="Company Details"
        subtitle="Printed at the top of every invoice and receipt."
        footer={canEdit && (<>
          <Saved show={saved} />
          <button type="submit" disabled={save.isPending} className={primaryButton}>{save.isPending ? 'Saving…' : 'Save Changes'}</button>
        </>)}
      >
        {!canEdit && <p className="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Only administrators can change company details.</p>}
        {save.isError && !Object.keys(errors).length && <p className="mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{apiErrorMessage(save.error)}</p>}
        <div className="grid gap-5 sm:grid-cols-2">
          <Field name="legal_name" title="Company name" error={errors.legal_name} className="sm:col-span-2">
            <input id="legal_name" className={input} value={form.legal_name} onChange={set('legal_name')} disabled={!canEdit} required />
          </Field>
          <Field name="address" title="Address" error={errors.address} className="sm:col-span-2">
            <textarea id="address" rows={3} className={input} value={form.address} onChange={set('address')} disabled={!canEdit} />
          </Field>
          <Field name="tax_number" title="GSTIN" error={errors.tax_number}>
            <input id="tax_number" className={cn(input, 'uppercase')} value={form.tax_number} onChange={set('tax_number')} disabled={!canEdit} placeholder="32ABCDE1234F1Z5" />
          </Field>
          <Field name="phone" title="Phone" error={errors.phone}>
            <input id="phone" className={input} value={form.phone} onChange={set('phone')} disabled={!canEdit} />
          </Field>
          <Field name="gpay_number" title="G-Pay number" hint="Printed on bills for customers to pay by G-Pay / UPI." error={errors.gpay_number}>
            <input id="gpay_number" className={input} value={form.gpay_number} onChange={set('gpay_number')} disabled={!canEdit} />
          </Field>
          <Field name="email" title="Email" error={errors.email}>
            <input id="email" type="email" className={input} value={form.email} onChange={set('email')} disabled={!canEdit} />
          </Field>
          <Field name="invoice_footer" title="Invoice footer" hint="Bank details, terms or a thank-you note. Shown at the bottom of each invoice." error={errors.invoice_footer} className="sm:col-span-2">
            <textarea id="invoice_footer" rows={3} className={input} value={form.invoice_footer} onChange={set('invoice_footer')} disabled={!canEdit} />
          </Field>
        </div>
      </Card>
    </form>
  )
}

/* ------------------------------------------------------------------ Users */

const EMPTY_USER = { name: '', email: '', password: '', roles: [] }

function UserModal({ user, roles, onClose }) {
  const queryClient = useQueryClient()
  const editing = Boolean(user?.id)
  const [form, setForm] = useState(() => editing
    ? { name: user.name, email: user.email, password: '', roles: user.roles.map((r) => r.name) }
    : EMPTY_USER)

  const save = useMutation({
    mutationFn: () => {
      const body = { name: form.name, email: form.email, roles: form.roles, ...(form.password ? { password: form.password } : {}) }
      return editing ? put(`/users/${user.id}`, body) : post('/users', body)
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['users'] })
      onClose()
    },
  })
  const errors = fieldErrors(save.error)
  const toggleRole = (name) => setForm((f) => ({ ...f, roles: f.roles.includes(name) ? f.roles.filter((r) => r !== name) : [...f.roles, name] }))

  return (
    <Modal isOpen onClose={onClose} title={editing ? `Edit ${user.name}` : 'Add User'} onConfirm={() => save.mutate()}
      confirmLabel={editing ? 'Save Changes' : 'Add User'} loading={save.isPending}
      confirmDisabled={!form.name || !form.email || (!editing && form.password.length < 8)}>
      <div className="space-y-4">
        {save.isError && !Object.keys(errors).length && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{apiErrorMessage(save.error)}</p>}
        <Field name="user_name" title="Name" error={errors.name}>
          <input id="user_name" className={input} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
        </Field>
        <Field name="user_email" title="Email (used to sign in)" error={errors.email}>
          <input id="user_email" type="email" className={input} value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
        </Field>
        <Field name="user_password" title={editing ? 'New password' : 'Password'} error={errors.password}
          hint={editing ? 'Leave blank to keep the current password.' : 'At least 8 characters. Share it with the user so they can sign in.'}>
          <input id="user_password" type="text" autoComplete="new-password" className={input} value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
        </Field>
        <div>
          <p className={label}>Roles</p>
          <div className="grid gap-2 sm:grid-cols-2">
            {roles.map((role) => (
              <label key={role} className={cn('flex cursor-pointer items-center gap-2.5 rounded-lg px-3 py-2 text-sm ring-1',
                form.roles.includes(role) ? 'bg-primary-50 text-primary-800 ring-primary-200' : 'text-gray-700 ring-gray-200 hover:bg-gray-50')}>
                <input type="checkbox" className="h-4 w-4 accent-primary-600" checked={form.roles.includes(role)} onChange={() => toggleRole(role)} />
                {role}
              </label>
            ))}
          </div>
        </div>
      </div>
    </Modal>
  )
}

function UsersTab({ currentUserId }) {
  const queryClient = useQueryClient()
  const [search, setSearch] = useState('')
  const [editing, setEditing] = useState(null)
  const [deleting, setDeleting] = useState(null)
  const { data, isLoading } = useQuery({ queryKey: ['users', search], queryFn: () => get('/users', { search, per_page: 100 }) })
  const { data: roles = [] } = useQuery({ queryKey: ['roles'], queryFn: () => get('/settings/roles') })
  const remove = useMutation({
    mutationFn: (id) => del(`/users/${id}`),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['users'] })
      setDeleting(null)
    },
  })
  const users = data?.data ?? []

  return (
    <Card title="Users" subtitle="People who can sign in to Rentivo, and what they are allowed to do.">
      <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div className="relative sm:w-72">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input className={cn(input, 'pl-9')} placeholder="Search name or email" value={search} onChange={(e) => setSearch(e.target.value)} />
        </div>
        <button type="button" className={primaryButton} onClick={() => setEditing(EMPTY_USER)}><Plus className="h-4 w-4" /> Add User</button>
      </div>

      <div className="-mx-6 overflow-x-auto">
        <table className="scroll-table w-full text-sm">
          <thead className="border-y border-gray-100 bg-gray-50/60">
            <tr>
              <th className="px-6 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">User</th>
              <th className="px-6 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Roles</th>
              <th className="px-6 py-2.5" />
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-100">
            {isLoading && <tr><td colSpan={3} className="px-6 py-8 text-center text-gray-400">Loading…</td></tr>}
            {!isLoading && users.length === 0 && <tr><td colSpan={3} className="px-6 py-8 text-center text-gray-400">No users found</td></tr>}
            {users.map((u) => (
              <tr key={u.id} className="hover:bg-gray-50/60">
                <td className="px-6 py-3">
                  <div className="flex items-center gap-3">
                    <span className="flex h-9 w-9 items-center justify-center rounded-full bg-primary-100 text-sm font-semibold text-primary-700">{u.name.charAt(0).toUpperCase()}</span>
                    <div>
                      <div className="font-medium text-gray-900">{u.name}{u.id === currentUserId && <span className="ml-2 rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-500">You</span>}</div>
                      <div className="text-xs text-gray-500">{u.email}</div>
                    </div>
                  </div>
                </td>
                <td className="px-6 py-3">
                  <div className="flex flex-wrap gap-1.5">
                    {u.roles.length === 0 && <span className="text-xs text-gray-400">No role</span>}
                    {u.roles.map((r) => (
                      <span key={r.id} className={cn('inline-flex items-center gap-1 rounded px-2 py-0.5 text-xs font-medium',
                        r.name === 'Administrator' ? 'bg-primary-50 text-primary-700' : 'bg-gray-100 text-gray-700')}>
                        {r.name === 'Administrator' && <ShieldCheck className="h-3 w-3" />}{r.name}
                      </span>
                    ))}
                  </div>
                </td>
                <td className="whitespace-nowrap px-6 py-3 text-right">
                  <button type="button" onClick={() => setEditing(u)} className="rounded-lg p-2 text-gray-400 hover:bg-gray-100 hover:text-gray-700" title="Edit"><Pencil className="h-4 w-4" /></button>
                  {u.id !== currentUserId && (
                    <button type="button" onClick={() => setDeleting(u)} className="rounded-lg p-2 text-gray-400 hover:bg-red-50 hover:text-red-600" title="Delete"><Trash2 className="h-4 w-4" /></button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {editing && <UserModal user={editing} roles={roles} onClose={() => setEditing(null)} />}
      <Modal isOpen={Boolean(deleting)} onClose={() => setDeleting(null)} title="Delete user" confirmLabel="Delete" confirmVariant="danger"
        loading={remove.isPending} onConfirm={() => remove.mutate(deleting.id)} size="sm">
        <p className="text-sm text-gray-600"><span className="font-medium text-gray-900">{deleting?.name}</span> will no longer be able to sign in. Records they created are kept.</p>
        {remove.isError && <p className="mt-3 text-sm text-red-600">{apiErrorMessage(remove.error)}</p>}
      </Modal>
    </Card>
  )
}

/* ------------------------------------------------------------- My account */

function AccountTab() {
  const { user, refreshUser } = useAuth()
  const [form, setForm] = useState({ name: user?.name ?? '', current_password: '', password: '', password_confirmation: '' })
  const [saved, setSaved] = useState(false)
  const save = useMutation({
    mutationFn: () => put('/settings/account', form.password ? form : { name: form.name }),
    onSuccess: async () => {
      await refreshUser()
      setForm((f) => ({ ...f, current_password: '', password: '', password_confirmation: '' }))
      setSaved(true)
      setTimeout(() => setSaved(false), 2500)
    },
  })
  const errors = fieldErrors(save.error)
  const set = (key) => (e) => setForm((f) => ({ ...f, [key]: e.target.value }))
  const mismatch = form.password && form.password_confirmation && form.password !== form.password_confirmation

  return (
    <form onSubmit={(e) => { e.preventDefault(); save.mutate() }}>
      <Card title="My Account" subtitle={`Signed in as ${user?.email ?? ''}`}
        footer={<>
          <Saved show={saved} />
          <button type="submit" disabled={save.isPending || mismatch || !form.name} className={primaryButton}>{save.isPending ? 'Saving…' : 'Save Changes'}</button>
        </>}>
        <div className="grid max-w-xl gap-5">
          <Field name="account_name" title="Your name" error={errors.name}>
            <input id="account_name" className={input} value={form.name} onChange={set('name')} />
          </Field>
          <div className="border-t border-gray-100 pt-5">
            <h3 className="flex items-center gap-2 text-sm font-semibold text-gray-900"><KeyRound className="h-4 w-4 text-gray-400" /> Change password</h3>
            <p className="mt-0.5 text-xs text-gray-500">Leave these blank to keep your current password.</p>
          </div>
          <Field name="current_password" title="Current password" error={errors.current_password}>
            <input id="current_password" type="password" autoComplete="current-password" className={input} value={form.current_password} onChange={set('current_password')} />
          </Field>
          <div className="grid gap-5 sm:grid-cols-2">
            <Field name="new_password" title="New password" hint="At least 8 characters." error={errors.password}>
              <input id="new_password" type="password" autoComplete="new-password" className={input} value={form.password} onChange={set('password')} />
            </Field>
            <Field name="password_confirmation" title="Confirm new password" error={mismatch ? 'Passwords do not match' : null}>
              <input id="password_confirmation" type="password" autoComplete="new-password" className={input} value={form.password_confirmation} onChange={set('password_confirmation')} />
            </Field>
          </div>
        </div>
      </Card>
    </form>
  )
}

/* ------------------------------------------------------------------- Page */

export default function SettingsPage() {
  const { user } = useAuth()
  const isAdmin = (user?.roles ?? []).includes('Administrator')
  const [params, setParams] = useSearchParams()
  const tabs = [
    { id: 'company', label: 'Company', icon: Building2 },
    ...(isAdmin ? [{ id: 'users', label: 'Users', icon: Users }] : []),
    { id: 'account', label: 'My Account', icon: UserRound },
  ]
  const active = tabs.find((t) => t.id === params.get('tab'))?.id ?? 'company'

  return (
    <div className="mx-auto max-w-5xl">
      <div className="mb-6">
        <h1 className="text-2xl font-bold tracking-tight text-gray-900">Settings</h1>
        <p className="mt-1 text-sm text-gray-500">Company details, user access and your own account.</p>
      </div>

      <div className="flex flex-col gap-6 md:flex-row">
        <nav className="flex gap-1 overflow-x-auto md:w-52 md:flex-shrink-0 md:flex-col">
          {tabs.map(({ id, label: text, icon: Icon }) => (
            <button key={id} type="button" onClick={() => setParams({ tab: id })}
              className={cn('flex items-center gap-2.5 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium',
                active === id ? 'bg-white text-primary-700 shadow-sm ring-1 ring-gray-200' : 'text-gray-600 hover:bg-white/60 hover:text-gray-900')}>
              <Icon className="h-4 w-4" /> {text}
            </button>
          ))}
        </nav>
        <div className="min-w-0 flex-1">
          {active === 'company' && <CompanyTab canEdit={isAdmin} />}
          {active === 'users' && isAdmin && <UsersTab currentUserId={user?.id} />}
          {active === 'account' && <AccountTab key={user?.id} />}
        </div>
      </div>
    </div>
  )
}
