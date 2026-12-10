import { Link } from 'react-router-dom'
import { ArrowLeftRight, Truck, Undo2 } from 'lucide-react'
import { cn } from '../../utils/cn'

const QUICK_ACTIONS = [
  { to: '/dispatches/new', label: 'New Dispatch', icon: Truck, tone: 'bg-green-600 text-white hover:bg-green-700' },
  { to: '/returns/new', label: 'New Return', icon: Undo2, tone: 'bg-red-600 text-white hover:bg-red-700' },
  { to: '/transfers/new', label: 'Transfer', icon: ArrowLeftRight, tone: 'bg-blue-600 text-white hover:bg-blue-700' },
]

const greeting = () => {
  const hour = new Date().getHours()
  return hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening'
}

const plural = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`

export function Panel({ title, subtitle, action, children, className, bodyClassName }) {
  return (
    <section className={cn('flex flex-col rounded-xl bg-white shadow-sm ring-1 ring-gray-200', className)}>
      <header className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4">
        <div>
          <h2 className="text-sm font-semibold text-gray-900">{title}</h2>
          {subtitle && <p className="mt-0.5 text-xs text-gray-500">{subtitle}</p>}
        </div>
        {action}
      </header>
      <div className={cn('flex-1', bodyClassName)}>{children}</div>
    </section>
  )
}

export function Kpi({ icon: Icon, tone, label, value, children }) {
  return (
    <div className="rounded-xl bg-white p-5 shadow-sm ring-1 ring-gray-200">
      <div className="flex items-center justify-between">
        <p className="text-sm font-medium text-gray-500">{label}</p>
        <span className={cn('rounded-lg p-2', tone)}><Icon className="h-4 w-4" /></span>
      </div>
      <p className="mt-2 text-2xl font-bold tabular-nums tracking-tight text-gray-900">{value}</p>
      <div className="mt-2 text-xs text-gray-500">{children}</div>
    </div>
  )
}

export function Bar({ value, className = 'bg-primary-500' }) {
  return (
    <div className="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
      <div className={cn('h-full rounded-full', className)} style={{ width: `${Math.min(100, Math.max(0, value))}%` }} />
    </div>
  )
}

export function Empty({ icon: Icon, text }) {
  return (
    <div className="flex flex-col items-center justify-center gap-2 px-5 py-10 text-center text-sm text-gray-400">
      <Icon className="h-6 w-6 text-gray-300" />
      {text}
    </div>
  )
}

export const th = 'px-5 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500'
export const thRight = 'px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-500'

/** Greeting, today's date, this month's movements and the quick-action buttons. */
export function DashboardHeader({ user, kpis }) {
  return (
      <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-gray-900">{greeting()}{user?.name ? `, ${user.name.split(' ')[0]}` : ''}</h1>
          <p className="mt-1 text-sm text-gray-500">
            {new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
            {' · '}{plural(kpis.dispatches_this_month, 'dispatch', 'dispatches')} and {plural(kpis.returns_this_month, 'return')} this month
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {QUICK_ACTIONS.map(({ to, label, icon: Icon, tone }) => (
            <Link key={to} to={to}
              className={cn('flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold shadow-sm',
                tone ?? 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50')}>
              <Icon className="h-4 w-4" /> {label}
            </Link>
          ))}
        </div>
      </div>
  )
}
