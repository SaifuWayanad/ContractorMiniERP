import { useState } from 'react'
import { Link } from 'react-router-dom'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import {
  AlertCircle, AlertTriangle, ArrowLeftRight, ArrowRight, Building2, Clock, IndianRupee,
  Package, PackageX, Truck, Undo2, Wallet,
} from 'lucide-react'
import { get } from '../../services/apiClient'
import { useAuth } from '../../contexts/AuthContext'
import { cn } from '../../utils/cn'
import { formatDate, formatNumber, formatRupees } from '../../utils/format'

const PERIODS = [
  { days: 30, label: '30 days' },
  { days: 90, label: '90 days' },
  { days: 365, label: '1 year' },
  { days: 0, label: 'All time' },
]

const ACTIVITY = {
  DISPATCH: { label: 'Dispatch', icon: Truck, className: 'bg-blue-50 text-blue-600', to: (a) => `/dispatches/${a.id}` },
  RETURN: { label: 'Return', icon: Undo2, className: 'bg-green-50 text-green-600', to: (a) => `/returns/${a.id}` },
  TRANSFER: { label: 'Transfer', icon: ArrowLeftRight, className: 'bg-purple-50 text-purple-600', to: (a) => `/transfers/${a.id}` },
  DAMAGE: { label: 'Damage', icon: AlertTriangle, className: 'bg-amber-50 text-amber-600', to: (a) => `/damages/${a.id}` },
  PAYMENT: { label: 'Payment', icon: Wallet, className: 'bg-emerald-50 text-emerald-600', to: (a) => `/masters/customers/${a.id}` },
}

const QUICK_ACTIONS = [
  { to: '/dispatches/new', label: 'New Dispatch', icon: Truck, primary: true },
  { to: '/returns/new', label: 'New Return', icon: Undo2 },
  { to: '/transfers/new', label: 'Transfer', icon: ArrowLeftRight },
  { to: '/damages/new', label: 'Damage', icon: AlertTriangle },
]

const greeting = () => {
  const hour = new Date().getHours()
  return hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening'
}

const plural = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`

/** Ageing colour for the oldest unpaid invoice. */
const ageClass = (days) =>
  days == null ? '' : days > 60 ? 'bg-red-50 text-red-700' : days > 30 ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600'

function Panel({ title, subtitle, action, children, className, bodyClassName }) {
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

function Kpi({ icon: Icon, tone, label, value, children }) {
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

function Bar({ value, className = 'bg-primary-500' }) {
  return (
    <div className="h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
      <div className={cn('h-full rounded-full', className)} style={{ width: `${Math.min(100, Math.max(0, value))}%` }} />
    </div>
  )
}

function Empty({ icon: Icon, text }) {
  return (
    <div className="flex flex-col items-center justify-center gap-2 px-5 py-10 text-center text-sm text-gray-400">
      <Icon className="h-6 w-6 text-gray-300" />
      {text}
    </div>
  )
}

const th = 'px-5 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500'
const thRight = 'px-5 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-500'

export default function DashboardPage() {
  const { user } = useAuth()
  const [days, setDays] = useState(90)
  const { data, isLoading, isError, isFetching } = useQuery({
    queryKey: ['dashboard', days],
    queryFn: () => get('/dashboard/stats', { days }),
    placeholderData: keepPreviousData,
    retry: 1,
  })

  if (isLoading) {
    return (
      <div className="space-y-6">
        <div className="h-10 w-72 animate-pulse rounded bg-gray-200" />
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {[0, 1, 2, 3].map((i) => <div key={i} className="h-32 animate-pulse rounded-xl bg-gray-100" />)}
        </div>
        <div className="h-80 animate-pulse rounded-xl bg-gray-100" />
      </div>
    )
  }

  if (isError || !data) {
    return (
      <div className="flex items-center gap-2 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">
        <AlertCircle className="h-4 w-4 shrink-0" /> Could not load the dashboard. Check that the API server is running.
      </div>
    )
  }

  const { kpis, customers, top_items: topItems, sites, low_stock: lowStock, recent } = data
  const collectedShare = kpis.billed_this_month > 0 ? (kpis.collected_this_month / kpis.billed_this_month) * 100 : 0
  const maxExposure = Math.max(1, ...customers.map((c) => c.outstanding + c.running_rent))
  const maxDispatched = Math.max(1, ...topItems.map((i) => i.dispatched))
  const totals = customers.reduce((t, c) => ({ outstanding: t.outstanding + c.outstanding, running: t.running + c.running_rent }), { outstanding: 0, running: 0 })

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-gray-900">{greeting()}{user?.name ? `, ${user.name.split(' ')[0]}` : ''}</h1>
          <p className="mt-1 text-sm text-gray-500">
            {new Date().toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
            {' · '}{plural(kpis.dispatches_this_month, 'dispatch', 'dispatches')} and {plural(kpis.returns_this_month, 'return')} this month
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {QUICK_ACTIONS.map(({ to, label, icon: Icon, primary }) => (
            <Link key={to} to={to}
              className={cn('flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold shadow-sm',
                primary ? 'bg-primary-600 text-white hover:bg-primary-700' : 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50')}>
              <Icon className="h-4 w-4" /> {label}
            </Link>
          ))}
        </div>
      </div>

      {/* KPIs */}
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Kpi icon={IndianRupee} tone="bg-red-50 text-red-600" label="To Collect" value={formatRupees(kpis.outstanding)}>
          Unpaid invoices from {kpis.outstanding_customers} customer{kpis.outstanding_customers === 1 ? '' : 's'}
        </Kpi>
        <Kpi icon={Clock} tone="bg-amber-50 text-amber-600" label="Running Rent" value={formatRupees(kpis.running_rent)}>
          Not billed yet · on equipment at {kpis.sites_with_equipment} site{kpis.sites_with_equipment === 1 ? '' : 's'} (standard rate)
        </Kpi>
        <Kpi icon={Wallet} tone="bg-green-50 text-green-600" label="Collected This Month" value={formatRupees(kpis.collected_this_month)}>
          <div className="mb-1.5 flex justify-between"><span>of {formatRupees(kpis.billed_this_month)} billed</span><span>{Math.round(collectedShare)}%</span></div>
          <Bar value={collectedShare} className="bg-green-500" />
        </Kpi>
        <Kpi icon={Package} tone="bg-blue-50 text-blue-600" label="Equipment at Sites" value={formatNumber(kpis.equipment_at_sites)}>
          <div className="mb-1.5 flex justify-between"><span>{formatNumber(kpis.warehouse_stock)} in warehouse</span><span>{kpis.utilisation}% out</span></div>
          <Bar value={kpis.utilisation} />
        </Kpi>
      </div>

      {/* Customer outstanding + sites */}
      <div className="grid gap-6 xl:grid-cols-3">
        <Panel className="xl:col-span-2" title="Customer Outstanding"
          subtitle="Unpaid invoices plus rent still running on equipment at their sites"
          action={<Link to="/reports/customer-financial-outstanding" className="flex items-center gap-1 text-xs font-medium text-primary-600 hover:underline">Customer dues report <ArrowRight className="h-3.5 w-3.5" /></Link>}>
          {customers.length === 0 ? <Empty icon={Wallet} text="Nobody owes anything right now." /> : (
            <div className="overflow-x-auto">
              <table className="stack-table w-full text-sm">
                <thead className="bg-gray-50/60">
                  <tr>
                    <th className={th}>Customer</th>
                    <th className={thRight}>Unpaid Invoices</th>
                    <th className={thRight}>Running Rent</th>
                    <th className={cn(th, 'min-w-[150px]')}>Total</th>
                    <th className={th}>Last Payment</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {customers.map((c) => {
                    const total = c.outstanding + c.running_rent
                    return (
                      <tr key={c.id} className="hover:bg-gray-50/60">
                        <td className="px-5 py-3">
                          <Link to={`/masters/customers/${c.id}`} className="font-medium text-gray-900 hover:text-primary-600">{c.name}</Link>
                          <div className="text-xs text-gray-400">
                            {c.phone || c.code}
                            {c.quantity_at_sites > 0 && ` · ${formatNumber(c.quantity_at_sites)} items at ${c.sites} site${c.sites === 1 ? '' : 's'}`}
                          </div>
                        </td>
                        <td className="px-5 py-3 text-right">
                          <div className={cn('font-semibold tabular-nums', c.outstanding > 0 ? 'text-red-600' : 'text-gray-300')}>{c.outstanding > 0 ? formatRupees(c.outstanding) : '—'}</div>
                          {c.unpaid_invoices > 0 && (
                            <span className={cn('mt-0.5 inline-block rounded px-1.5 py-0.5 text-[11px] font-medium', ageClass(c.oldest_unpaid_days))}>
                              {c.unpaid_invoices} inv · oldest {c.oldest_unpaid_days}d
                            </span>
                          )}
                        </td>
                        <td className="px-5 py-3 text-right tabular-nums text-amber-700">{c.running_rent > 0 ? formatRupees(c.running_rent) : <span className="text-gray-300">—</span>}</td>
                        <td className="px-5 py-3">
                          <div className="mb-1 font-semibold tabular-nums text-gray-900">{formatRupees(total)}</div>
                          <div className="flex h-1.5 w-full overflow-hidden rounded-full bg-gray-100">
                            <div className="h-full bg-red-500" style={{ width: `${(c.outstanding / maxExposure) * 100}%` }} />
                            <div className="h-full bg-amber-400" style={{ width: `${(c.running_rent / maxExposure) * 100}%` }} />
                          </div>
                        </td>
                        <td className="whitespace-nowrap px-5 py-3 text-gray-600">{c.last_payment ? formatDate(c.last_payment) : <span className="text-gray-400">Never</span>}</td>
                      </tr>
                    )
                  })}
                </tbody>
                {customers.length > 1 && (
                  <tfoot className="border-t-2 border-gray-200 bg-gray-50 text-sm font-semibold">
                    <tr>
                      <td className="px-5 py-3 text-gray-700">Total</td>
                      <td className="px-5 py-3 text-right tabular-nums text-red-600">{formatRupees(totals.outstanding)}</td>
                      <td className="px-5 py-3 text-right tabular-nums text-amber-700">{formatRupees(totals.running)}</td>
                      <td className="px-5 py-3 tabular-nums text-gray-900" colSpan={2}>{formatRupees(totals.outstanding + totals.running)}</td>
                    </tr>
                  </tfoot>
                )}
              </table>
              <div className="flex gap-4 border-t border-gray-100 px-5 py-2.5 text-[11px] text-gray-500">
                <span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-red-500" />Unpaid invoices</span>
                <span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-amber-400" />Running rent (not billed yet)</span>
              </div>
            </div>
          )}
        </Panel>

        <Panel title="Sites with Equipment" subtitle="Where your equipment is right now"
          action={<Link to="/reports/project-outstanding" className="flex items-center gap-1 text-xs font-medium text-primary-600 hover:underline">Details <ArrowRight className="h-3.5 w-3.5" /></Link>}>
          {sites.length === 0 ? <Empty icon={Building2} text="All equipment is back in the warehouse." /> : (
            <ul className="divide-y divide-gray-100">
              {sites.map((s) => (
                <li key={s.id}>
                  <Link to={`/projects/${s.id}`} className="flex items-center gap-3 px-5 py-3 hover:bg-gray-50/60">
                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-500"><Building2 className="h-4 w-4" /></span>
                    <div className="min-w-0 flex-1">
                      <div className="truncate font-medium text-gray-900">{s.name}</div>
                      <div className="truncate text-xs text-gray-500">{s.customer_name} · {formatNumber(s.quantity)} items ({s.items} types) · {s.days}d</div>
                    </div>
                    <div className="text-right text-sm font-semibold tabular-nums text-amber-700">{formatRupees(s.running_rent)}</div>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Panel>
      </div>

      {/* Top items + side column */}
      <div className="grid gap-6 xl:grid-cols-3">
        <Panel className="xl:col-span-2" title="Top Used Items" subtitle="Ranked by quantity dispatched"
          action={
            <div className={cn('flex rounded-lg bg-gray-100 p-0.5 text-xs', isFetching && 'opacity-60')}>
              {PERIODS.map((p) => (
                <button key={p.days} type="button" onClick={() => setDays(p.days)}
                  className={cn('rounded-md px-2.5 py-1 font-medium', days === p.days ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-800')}>
                  {p.label}
                </button>
              ))}
            </div>
          }>
          {topItems.length === 0 ? <Empty icon={Package} text="Nothing dispatched in this period." /> : (
            <div className="overflow-x-auto">
              <table className="stack-table w-full text-sm">
                <thead className="bg-gray-50/60">
                  <tr>
                    <th className={th}>Item</th>
                    <th className={cn(th, 'min-w-[160px]')}>Dispatched</th>
                    <th className={cn(th, 'min-w-[140px]')}>Out Now</th>
                    <th className={thRight}>Revenue</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-100">
                  {topItems.map((item, index) => (
                    <tr key={item.id} className="hover:bg-gray-50/60">
                      <td className="px-5 py-3">
                        <div className="flex items-center gap-3">
                          <span className={cn('flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                            index === 0 ? 'bg-amber-100 text-amber-700' : index < 3 ? 'bg-primary-50 text-primary-700' : 'bg-gray-100 text-gray-500')}>{index + 1}</span>
                          <div>
                            <Link to={`/masters/products/${item.id}`} className="font-medium text-gray-900 hover:text-primary-600">{item.name}</Link>
                            <div className="text-xs text-gray-400">{item.code}</div>
                          </div>
                        </div>
                      </td>
                      <td className="px-5 py-3">
                        <div className="mb-1 flex items-baseline justify-between gap-2">
                          <span className="font-semibold tabular-nums text-gray-900">{formatNumber(item.dispatched)} <span className="text-xs font-normal text-gray-400">{item.unit}</span></span>
                          <span className="text-xs text-gray-500">{item.dispatches}× · {item.customers} cust.</span>
                        </div>
                        <Bar value={(item.dispatched / maxDispatched) * 100} />
                      </td>
                      <td className="px-5 py-3">
                        <div className="mb-1 flex items-baseline justify-between gap-2 text-xs">
                          <span className="text-gray-700">{formatNumber(item.at_sites)} out · {formatNumber(item.in_warehouse)} in</span>
                          <span className={cn('font-semibold', item.utilisation >= 90 ? 'text-red-600' : 'text-gray-500')}>{item.utilisation}%</span>
                        </div>
                        <Bar value={item.utilisation} className={item.utilisation >= 90 ? 'bg-red-500' : 'bg-emerald-500'} />
                      </td>
                      <td className="px-5 py-3 text-right font-medium tabular-nums text-gray-900">{item.revenue > 0 ? formatRupees(item.revenue) : <span className="text-gray-300">—</span>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Panel>

        <div className="space-y-6">
          <Panel title="Low Warehouse Stock" subtitle="Almost everything is out at sites"
            action={<Link to="/reports/available-inventory" className="flex items-center gap-1 text-xs font-medium text-primary-600 hover:underline">Inventory <ArrowRight className="h-3.5 w-3.5" /></Link>}>
            {lowStock.length === 0 ? <Empty icon={Package} text="Stock levels look healthy." /> : (
              <ul className="divide-y divide-gray-100">
                {lowStock.map((p) => (
                  <li key={p.id} className="flex items-center gap-3 px-5 py-2.5">
                    <PackageX className={cn('h-4 w-4 shrink-0', p.in_warehouse === 0 ? 'text-red-500' : 'text-amber-500')} />
                    <div className="min-w-0 flex-1">
                      <div className="truncate text-sm font-medium text-gray-900">{p.name}</div>
                      <div className="text-xs text-gray-400">{p.code}</div>
                    </div>
                    <div className="text-right text-xs">
                      <div className={cn('font-semibold', p.in_warehouse === 0 ? 'text-red-600' : 'text-amber-700')}>{p.in_warehouse === 0 ? 'None left' : `${formatNumber(p.in_warehouse)} left`}</div>
                      <div className="text-gray-400">of {formatNumber(p.total)}</div>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Panel>

          <Panel title="Recent Activity">
            {recent.length === 0 ? <Empty icon={Clock} text="No activity yet." /> : (
              <ul className="divide-y divide-gray-100">
                {recent.map((a) => {
                  const cfg = ACTIVITY[a.type]
                  return (
                    <li key={`${a.type}-${a.number}`}>
                      <Link to={cfg.to(a)} className="flex items-center gap-3 px-5 py-2.5 hover:bg-gray-50/60">
                        <span className={cn('flex h-8 w-8 shrink-0 items-center justify-center rounded-lg', cfg.className)}><cfg.icon className="h-4 w-4" /></span>
                        <div className="min-w-0 flex-1">
                          <div className="truncate text-sm font-medium text-gray-900">{a.number} <span className="font-normal text-gray-400">· {cfg.label}</span></div>
                          <div className="truncate text-xs text-gray-500">{[a.customer, a.detail].filter(Boolean).join(' · ')}</div>
                        </div>
                        <div className="text-right text-xs">
                          {a.amount != null && <div className="font-semibold tabular-nums text-gray-900">{formatRupees(a.amount)}</div>}
                          {a.quantity != null && <div className="font-semibold tabular-nums text-gray-900">{formatNumber(a.quantity)} items</div>}
                          <div className="text-gray-400">{formatDate(a.date)}</div>
                        </div>
                      </Link>
                    </li>
                  )
                })}
              </ul>
            )}
          </Panel>
        </div>
      </div>
    </div>
  )
}
