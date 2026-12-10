import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { AlertCircle, AlertTriangle, ArrowRight, Building2, CalendarClock, Package, PackageCheck, Truck, Undo2 } from 'lucide-react'
import { get } from '../../services/apiClient'
import { useAuth } from '../../contexts/AuthContext'
import { cn } from '../../utils/cn'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { verifiedStatus } from '../../utils/verification'
import { formatDate, formatNumber } from '../../utils/format'
import { DashboardHeader, Empty, Kpi, Panel, th, thRight } from './DashboardParts'

/**
 * Views of the equipment still out. The default, Past Return Date, is what needs chasing now;
 * the day buckets show how long things have been out (each includes the longer ones).
 */
const FILTERS = [
  {
    key: 'overdue', label: 'Past Return Date', tab: 'Overdue', icon: AlertTriangle,
    active: 'ring-2 ring-red-500', tone: 'bg-red-50 text-red-600',
    match: (r) => r.overdue_days > 0, sort: (a, b) => b.overdue_days - a.overdue_days,
    subtitle: 'Equipment that should have come back by now, most overdue first. Follow up for return.',
    empty: 'Nothing is past its expected return date.',
  },
  ...[
    { days: 7, active: 'ring-2 ring-blue-500', tone: 'bg-blue-50 text-blue-600' },
    { days: 21, active: 'ring-2 ring-amber-500', tone: 'bg-amber-50 text-amber-600' },
    { days: 30, active: 'ring-2 ring-orange-500', tone: 'bg-orange-50 text-orange-600' },
  ].map((b) => ({
    ...b, key: `d${b.days}`, label: `Running ${b.days}+ days`, tab: `${b.days}+ days`, icon: CalendarClock,
    match: (r) => r.days >= b.days, sort: (a, c) => c.days - a.days,
    subtitle: 'Equipment still at customer sites, longest running first.',
    empty: `Nothing has been out for ${b.days} days or more.`,
  })),
]

const daysBadge = (days) =>
  days >= 30 ? 'bg-orange-50 text-orange-700' : days >= 21 ? 'bg-amber-50 text-amber-700' : days >= 7 ? 'bg-blue-50 text-blue-700' : 'bg-gray-100 text-gray-600'

/** Recent dispatches or returns: number, date, where, how many, status. */
function RecentList({ title, subtitle, rows, to, allTo, icon: Icon, iconTone, empty }) {
  return (
    <Panel title={title} subtitle={subtitle} bodyClassName="p-0"
      action={<Link to={allTo} className="flex items-center gap-1 text-xs font-medium text-primary-600 hover:underline">View all <ArrowRight className="h-3.5 w-3.5" /></Link>}>
      {rows.length === 0 ? <Empty icon={Icon} text={empty} /> : (
        <ul className="divide-y divide-gray-100">
          {rows.map((r) => (
            <li key={r.id}>
              <Link to={to(r)} className="flex items-center gap-3 px-5 py-3 hover:bg-gray-50/50">
                <span className={cn('rounded-lg p-2', iconTone)}><Icon className="h-4 w-4" /></span>
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-2">
                    <span className="font-medium text-gray-900">{r.number}</span>
                    <span className="text-xs text-gray-400">{formatDate(r.date)}</span>
                  </div>
                  <div className="truncate text-xs text-gray-500">{r.customer}{r.project && <> · {r.project}</>}</div>
                </div>
                <div className="text-right">
                  <div className="text-sm font-medium tabular-nums text-gray-900">{formatNumber(r.quantity)} <span className="text-xs font-normal text-gray-400">items</span></div>
                  <StatusBadge status={verifiedStatus(r)} />
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Panel>
  )
}

const summarise = (rows) => ({
  quantity: rows.reduce((sum, r) => sum + r.quantity, 0),
  sites: new Set(rows.map((r) => r.project?.id)).size,
  customers: new Set(rows.map((r) => r.customer?.id)).size,
})

export default function OperationsDashboard() {
  const { user } = useAuth()
  const navigate = useNavigate()
  const [filterKey, setFilterKey] = useState('overdue')
  const { data, isLoading, isError } = useQuery({
    queryKey: ['dashboard', 'operations'],
    queryFn: () => get('/dashboard/operations'),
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

  const { kpis, running, recent_dispatches: recentDispatches = [], recent_returns: recentReturns = [] } = data
  const selected = FILTERS.find((f) => f.key === filterKey)
  const rows = running.filter(selected.match).sort(selected.sort)

  return (
    <div className="space-y-6">
      <DashboardHeader user={user} kpis={kpis} />

      {/* Running buckets */}
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {FILTERS.map((f) => {
          const s = summarise(running.filter(f.match))
          return (
            <button key={f.key} type="button" onClick={() => setFilterKey(f.key)}
              className={cn('rounded-xl bg-white p-5 text-left shadow-sm ring-1 ring-gray-200 transition hover:shadow-md', filterKey === f.key && f.active)}>
              <div className="flex items-center justify-between">
                <p className="text-sm font-medium text-gray-500">{f.label}</p>
                <span className={cn('rounded-lg p-2', f.tone)}><f.icon className="h-4 w-4" /></span>
              </div>
              <p className="mt-2 text-2xl font-bold tabular-nums tracking-tight text-gray-900">
                {formatNumber(s.quantity)} <span className="text-sm font-medium text-gray-500">items</span>
              </p>
              <p className="mt-2 text-xs text-gray-500">at {s.sites} {s.sites === 1 ? 'site' : 'sites'} · {s.customers} {s.customers === 1 ? 'customer' : 'customers'}</p>
            </button>
          )
        })}
      </div>

      {/* Running equipment list */}
      <Panel
        title={selected.label}
        subtitle={selected.subtitle}
        bodyClassName="p-0"
        action={(
          <div className="flex rounded-lg bg-gray-100 p-0.5 text-xs font-medium">
            {FILTERS.map((f) => (
              <button key={f.key} type="button" onClick={() => setFilterKey(f.key)}
                className={cn('whitespace-nowrap rounded-md px-3 py-1.5', filterKey === f.key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700')}>
                {f.tab}
              </button>
            ))}
          </div>
        )}
      >
        {rows.length === 0 ? (
          <Empty icon={PackageCheck} text={selected.empty} />
        ) : (
          <div className="overflow-x-auto">
            <table className="scroll-table w-full text-sm">
              <thead className="border-b border-gray-100 bg-gray-50/60">
                <tr>
                  <th className={th}>Customer</th>
                  <th className={th}>Site</th>
                  <th className={th}>Item</th>
                  <th className={thRight}>Qty</th>
                  <th className={th}>Dispatched</th>
                  <th className={th}>Expected Return</th>
                  <th className={thRight}>Running</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100">
                {rows.map((r) => (
                  <tr key={r.id} onClick={() => r.project && navigate(`/projects/${r.project.id}`)} className="cursor-pointer hover:bg-gray-50/50">
                    <td className="px-5 py-3">
                      <div className="font-medium text-gray-900">{r.customer?.name}</div>
                      {r.customer?.phone && <div className="text-xs text-gray-400">{r.customer.phone}</div>}
                    </td>
                    <td className="px-5 py-3 text-gray-700">{r.project?.name}</td>
                    <td className="px-5 py-3">
                      <div className="text-gray-900">{r.product?.name}</div>
                      <div className="text-xs text-gray-400">{r.product?.code}</div>
                    </td>
                    <td className="px-5 py-3 text-right tabular-nums whitespace-nowrap">
                      <span className="font-medium text-gray-900">{formatNumber(r.quantity)}</span>{' '}
                      <span className="text-gray-400">{r.product?.unit_of_measure}</span>
                    </td>
                    <td className="px-5 py-3 whitespace-nowrap">
                      <div className="text-gray-700">{formatDate(r.start)}</div>
                      {r.dispatch && (
                        <Link to={`/dispatches/${r.dispatch.id}`} onClick={(e) => e.stopPropagation()} className="text-xs font-medium text-primary-600 hover:underline">
                          {r.dispatch.dispatch_number}
                        </Link>
                      )}
                    </td>
                    <td className="px-5 py-3 whitespace-nowrap">
                      {r.expected_return_date ? (
                        <>
                          <div className={r.overdue_days > 0 ? 'font-medium text-red-700' : 'text-gray-700'}>{formatDate(r.expected_return_date)}</div>
                          {r.overdue_days > 0 && <div className="text-xs font-semibold text-red-600">{r.overdue_days} {r.overdue_days === 1 ? 'day' : 'days'} late</div>}
                        </>
                      ) : <span className="text-gray-300">Not set</span>}
                    </td>
                    <td className="px-5 py-3 text-right">
                      <span className={cn('inline-flex rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', daysBadge(r.days))}>{r.days} days</span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Panel>

      {/* Recent movements */}
      <div className="grid gap-6 lg:grid-cols-2">
        <RecentList title="Recent Dispatches" subtitle="Latest equipment sent to sites" rows={recentDispatches}
          to={(r) => `/dispatches/${r.id}`} allTo="/dispatches" icon={Truck} iconTone="bg-green-50 text-green-600" empty="No dispatches yet." />
        <RecentList title="Recent Returns" subtitle="Latest equipment back from sites" rows={recentReturns}
          to={(r) => `/returns/${r.id}`} allTo="/returns" icon={Undo2} iconTone="bg-red-50 text-red-600" empty="No returns yet." />
      </div>

      {/* Totals */}
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <Kpi icon={Package} tone="bg-blue-50 text-blue-600" label="Equipment at Sites" value={formatNumber(kpis.equipment_at_sites)}>All items out right now</Kpi>
        <Kpi icon={Building2} tone="bg-purple-50 text-purple-600" label="Sites with Equipment" value={formatNumber(kpis.sites_with_equipment)}>Sites holding our equipment</Kpi>
        <Kpi icon={Truck} tone="bg-green-50 text-green-600" label="Dispatches This Month" value={formatNumber(kpis.dispatches_this_month)}>Posted since the 1st</Kpi>
        <Kpi icon={Undo2} tone="bg-red-50 text-red-600" label="Returns This Month" value={formatNumber(kpis.returns_this_month)}>Posted since the 1st</Kpi>
      </div>
    </div>
  )
}
