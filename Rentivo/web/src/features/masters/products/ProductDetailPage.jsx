import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle, ArrowDownLeft, ArrowLeftRight, ArrowUpRight, Boxes, Building2, ChevronRight, IndianRupee,
  MapPin, PackagePlus, Pencil, ShoppingCart, ToggleLeft, ToggleRight, Trash2, Warehouse,
} from 'lucide-react'
import { get, put, del } from '../../../services/apiClient'
import StatusBadge from '../../../components/StatusBadge/StatusBadge'
import Modal from '../../../components/Modal/Modal'
import { cn } from '../../../utils/cn'
import { formatDate, formatNumber, formatRupees } from '../../../utils/format'

const DOCUMENT_LINKS = {
  DISPATCH: (id) => `/dispatches/${id}`,
  RETURN: (id) => `/returns/${id}`,
  TRANSFER: (id) => `/transfers/${id}`,
  DAMAGE: (id) => `/damages/${id}`,
  OPENING: () => '/inventory/openings',
}

const MOVEMENT_STYLES = {
  DISPATCH: { label: 'Dispatch', icon: ArrowUpRight, className: 'bg-blue-50 text-blue-700 ring-blue-200' },
  RETURN: { label: 'Return', icon: ArrowDownLeft, className: 'bg-green-50 text-green-700 ring-green-200' },
  TRANSFER_OUT: { label: 'Transfer', icon: ArrowLeftRight, className: 'bg-violet-50 text-violet-700 ring-violet-200' },
  WRITE_OFF: { label: 'Damage', icon: AlertTriangle, className: 'bg-red-50 text-red-700 ring-red-200' },
  OPENING: { label: 'Opening', icon: PackagePlus, className: 'bg-gray-50 text-gray-700 ring-gray-200' },
}

const HISTORY_FILTERS = [
  { key: 'ALL', label: 'All' },
  { key: 'DISPATCH', label: 'Dispatches' },
  { key: 'RETURN', label: 'Returns' },
  { key: 'TRANSFER_OUT', label: 'Transfers' },
  { key: 'WRITE_OFF', label: 'Damages' },
  { key: 'OPENING', label: 'Openings' },
]

function Card({ title, action, children, className, bodyClassName }) {
  return (
    <section className={cn('rounded-xl bg-white shadow-sm ring-1 ring-gray-200', className)}>
      {title && (
        <div className="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3.5">
          <h2 className="text-sm font-semibold text-gray-800">{title}</h2>
          {action}
        </div>
      )}
      <div className={cn('p-5', bodyClassName)}>{children}</div>
    </section>
  )
}

function Kpi({ icon: Icon, label, value, hint, tone = 'gray', className }) {
  const tones = {
    gray: 'bg-gray-100 text-gray-600',
    blue: 'bg-blue-50 text-blue-600',
    green: 'bg-green-50 text-green-600',
    amber: 'bg-amber-50 text-amber-600',
    primary: 'bg-primary-50 text-primary-600',
  }
  return (
    <div className={cn('rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200', className)}>
      <div className="flex items-center gap-2">
        <span className={cn('flex h-7 w-7 items-center justify-center rounded-lg', tones[tone])}><Icon className="h-4 w-4" /></span>
        <p className="text-xs font-medium text-gray-500">{label}</p>
      </div>
      <p className="mt-2 text-2xl font-bold tabular-nums text-gray-900">{value}</p>
      {hint && <p className="mt-0.5 text-xs text-gray-400">{hint}</p>}
    </div>
  )
}

function Row({ label, value }) {
  return (
    <div className="flex items-start justify-between gap-4 py-2 text-sm">
      <dt className="text-gray-500">{label}</dt>
      <dd className="text-right font-medium text-gray-900 tabular-nums">{value ?? <span className="font-normal text-gray-400">—</span>}</dd>
    </div>
  )
}

function Empty({ icon: Icon, title, hint }) {
  return (
    <div className="flex flex-col items-center justify-center py-8 text-center">
      <span className="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-400"><Icon className="h-5 w-5" /></span>
      <p className="mt-3 text-sm font-medium text-gray-700">{title}</p>
      {hint && <p className="mt-1 text-xs text-gray-400">{hint}</p>}
    </div>
  )
}

export default function ProductDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [deleteOpen, setDeleteOpen] = useState(false)
  const [historyFilter, setHistoryFilter] = useState('ALL')

  const { data, isLoading } = useQuery({
    queryKey: ['product', id],
    queryFn: () => get(`/products/${id}`),
  })

  const { data: insights, isLoading: insightsLoading } = useQuery({
    queryKey: ['product-insights', id],
    queryFn: () => get(`/products/${id}/insights`),
  })

  const toggleMutation = useMutation({
    mutationFn: (p) => put(`/products/${p.id}`, { ...p, category_id: p.category_id, is_active: !p.is_active }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['product', id] }),
  })

  const deleteMutation = useMutation({
    mutationFn: () => del(`/products/${id}`),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['products'] }); navigate('/masters/products') },
  })

  if (isLoading) {
    return (
      <div className="animate-pulse space-y-4">
        <div className="h-8 w-64 rounded bg-gray-200" />
        <div className="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">{[...Array(6)].map((_, i) => <div key={i} className="h-24 rounded-xl bg-gray-200" />)}</div>
        <div className="h-64 rounded-xl bg-gray-200" />
      </div>
    )
  }
  const p = data?.data ?? data
  if (!p) return <p className="text-gray-500">Product not found.</p>

  const uom = p.unit_of_measure ?? ''
  const stock = insights?.stock
  const sites = insights?.sites ?? []
  const lifetime = insights?.lifetime
  const history = (insights?.history ?? []).filter((m) => historyFilter === 'ALL' || m.movement_type === historyFilter)
  const warehousePct = stock?.total ? (stock.in_warehouse / stock.total) * 100 : 0
  const overdueSites = sites.filter((s) => s.is_overdue).length
  const qty = (value) => `${formatNumber(value)}${uom ? ` ${uom}` : ''}`

  return (
    <div>
      <nav className="mb-4 flex items-center gap-1.5 text-sm text-gray-500">
        <button onClick={() => navigate('/masters/products')} className="hover:text-gray-900">Products</button>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{p.name}</span>
      </nav>

      {/* Header */}
      <div className="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div className="flex items-start gap-4">
          <span className="hidden h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-600 sm:flex">
            <Boxes className="h-6 w-6" />
          </span>
          <div>
            <div className="flex flex-wrap items-center gap-2">
              <h1 className="text-2xl font-bold text-gray-900">{p.name}</h1>
              <StatusBadge status={p.is_active ? 'ACTIVE' : 'INACTIVE'} />
            </div>
            <p className="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-gray-500">
              <span className="font-mono text-gray-700">{p.code}</span>
              {p.category?.name && <><span className="text-gray-300">•</span><span>{p.category.name}</span></>}
              {uom && <><span className="text-gray-300">•</span><span>{uom}</span></>}
              <span className="text-gray-300">•</span><span>{p.tracking_method === 'SERIALIZED' ? 'Serialized' : 'Quantity tracked'}</span>
            </p>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <button onClick={() => toggleMutation.mutate(p)} disabled={toggleMutation.isPending}
            className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition-colors disabled:opacity-60 ${p.is_active ? 'border-green-200 bg-green-50 text-green-700 hover:bg-green-100' : 'border-gray-200 bg-gray-50 text-gray-600 hover:bg-gray-100'}`}>
            {p.is_active ? <ToggleRight className="h-4 w-4" /> : <ToggleLeft className="h-4 w-4" />}
            {p.is_active ? 'Active' : 'Inactive'}
          </button>
          <button onClick={() => navigate(`/masters/products/${id}/edit`)} className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <Pencil className="h-4 w-4" /> Edit
          </button>
          <button onClick={() => setDeleteOpen(true)} className="flex items-center gap-2 rounded-lg border border-red-200 bg-white px-3 py-2 text-sm font-medium text-red-600 hover:bg-red-50">
            <Trash2 className="h-4 w-4" /> Delete
          </button>
        </div>
      </div>

      {/* KPIs */}
      <div className="mb-6 grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <Kpi icon={ShoppingCart} label="Purchase Rate" tone="gray"
          value={p.purchase_rate != null ? formatRupees(p.purchase_rate) : '—'}
          hint={p.purchase_rate == null ? 'not set' : stock?.value_at_cost != null ? `stock value ${formatRupees(stock.value_at_cost)}` : null} />
        <Kpi icon={Boxes} label="Total Stock" tone="primary" value={insightsLoading ? '…' : formatNumber(stock?.total ?? 0)} hint={uom ? `${uom} owned` : 'owned'} />
        <Kpi icon={Warehouse} label="In Warehouse" tone="green" value={insightsLoading ? '…' : formatNumber(stock?.in_warehouse ?? 0)} hint="available to dispatch" />
        <Kpi icon={MapPin} label="At Sites" tone="blue" value={insightsLoading ? '…' : formatNumber(stock?.at_sites ?? 0)}
          hint={`${sites.length} site${sites.length === 1 ? '' : 's'} · ${stock?.utilisation ?? 0}% utilised`} />
        <Kpi icon={IndianRupee} label="Running Rent" tone="amber" value={insightsLoading ? '…' : formatRupees(lifetime?.running_rent ?? 0)} hint="accrued at open sites, excl. tax" />
        <Kpi icon={IndianRupee} label="Billed to Date" tone="gray" value={insightsLoading ? '…' : formatRupees(lifetime?.billed ?? 0)} hint="invoiced, incl. tax" />
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        {/* Main column */}
        <div className="space-y-5 lg:col-span-2">
          {/* Stock split */}
          <Card title="Stock Position">
            {stock?.total ? (
              <>
                <div className="flex h-3 overflow-hidden rounded-full bg-gray-100">
                  <div className="bg-green-500" style={{ width: `${warehousePct}%` }} />
                  <div className="bg-blue-500" style={{ width: `${100 - warehousePct}%` }} />
                </div>
                <div className="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm">
                  <span className="flex items-center gap-2"><span className="h-2.5 w-2.5 rounded-full bg-green-500" />In warehouse <strong className="tabular-nums">{qty(stock.in_warehouse)}</strong></span>
                  <span className="flex items-center gap-2"><span className="h-2.5 w-2.5 rounded-full bg-blue-500" />At sites <strong className="tabular-nums">{qty(stock.at_sites)}</strong></span>
                </div>
              </>
            ) : (
              <Empty icon={Boxes} title="No stock yet" hint="Post an inventory opening to bring this product into a warehouse." />
            )}
          </Card>

          {/* Sites */}
          <Card title="Currently at Sites" bodyClassName="p-0"
            action={overdueSites > 0 && (
              <span className="flex items-center gap-1 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700">
                <AlertTriangle className="h-3.5 w-3.5" /> {overdueSites} overdue
              </span>
            )}>
            {sites.length ? (
              <div className="overflow-x-auto">
                <table className="scroll-table w-full text-sm">
                  <thead className="bg-gray-50 text-left text-xs font-semibold uppercase text-gray-500">
                    <tr>
                      <th className="px-5 py-2.5">Site / Customer</th>
                      <th className="px-3 py-2.5 text-right">Qty</th>
                      <th className="px-3 py-2.5">On Rent Since</th>
                      <th className="px-3 py-2.5">Expected Return</th>
                      <th className="px-3 py-2.5 text-right">Running Rent</th>
                      <th className="px-5 py-2.5">Dispatch</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-gray-100">
                    {sites.map((s) => (
                      <tr key={s.project_id} className="align-top hover:bg-gray-50/60">
                        <td className="px-5 py-3">
                          <Link to={`/projects/${s.project_id}`} className="font-medium text-gray-900 hover:text-primary-600">{s.project_name}</Link>
                          {s.project_code && <span className="ml-1.5 font-mono text-xs text-gray-400">{s.project_code}</span>}
                          <div className="mt-0.5 flex items-center gap-1 text-xs text-gray-500">
                            <Building2 className="h-3 w-3" />
                            <Link to={`/masters/customers/${s.customer_id}`} className="hover:text-primary-600">{s.customer_name}</Link>
                          </div>
                          {s.site_address && <div className="mt-0.5 text-xs text-gray-400">{s.site_address}</div>}
                        </td>
                        <td className="px-3 py-3 text-right font-semibold tabular-nums text-gray-900">{formatNumber(s.quantity)}</td>
                        <td className="px-3 py-3">
                          <div className="text-gray-900">{formatDate(s.since)}</div>
                          <div className="text-xs text-gray-400">{s.days_on_rent} day{s.days_on_rent === 1 ? '' : 's'}</div>
                        </td>
                        <td className="px-3 py-3">
                          {s.expected_return_date ? (
                            <span className={cn(s.is_overdue ? 'font-medium text-red-600' : 'text-gray-900')}>
                              {formatDate(s.expected_return_date)}
                              {s.is_overdue && <span className="ml-1.5 rounded bg-red-50 px-1.5 py-0.5 text-[11px] font-medium text-red-700">Overdue</span>}
                            </span>
                          ) : <span className="text-gray-400">—</span>}
                        </td>
                        <td className="px-3 py-3 text-right font-medium tabular-nums text-gray-900">{formatRupees(s.running_rent)}</td>
                        <td className="px-5 py-3">
                          <div className="flex flex-wrap gap-1">
                            {s.dispatches.map((d) => (
                              <Link key={d.id} to={`/dispatches/${d.id}`} className="rounded bg-gray-100 px-1.5 py-0.5 font-mono text-xs text-gray-700 hover:bg-primary-50 hover:text-primary-700">{d.number}</Link>
                            ))}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                  {sites.length > 1 && (
                    <tfoot className="border-t border-gray-100 bg-gray-50 text-sm font-semibold">
                      <tr>
                        <td className="px-5 py-2.5 text-gray-500">Total</td>
                        <td className="px-3 py-2.5 text-right tabular-nums">{formatNumber(stock?.at_sites)}</td>
                        <td colSpan={2} />
                        <td className="px-3 py-2.5 text-right tabular-nums">{formatRupees(lifetime?.running_rent)}</td>
                        <td />
                      </tr>
                    </tfoot>
                  )}
                </table>
              </div>
            ) : (
              <Empty icon={MapPin} title={insightsLoading ? 'Loading…' : 'Not at any site right now'} hint={insightsLoading ? null : 'Sites appear here once this product is dispatched.'} />
            )}
          </Card>

          {/* History */}
          <Card title="Movement History" bodyClassName="p-0"
            action={<span className="text-xs text-gray-400">Latest 100</span>}>
            <div className="flex gap-1 overflow-x-auto border-b border-gray-100 px-4 py-2">
              {HISTORY_FILTERS.map((f) => (
                <button key={f.key} type="button" onClick={() => setHistoryFilter(f.key)}
                  className={cn('whitespace-nowrap rounded-full px-3 py-1 text-xs font-medium transition-colors',
                    historyFilter === f.key ? 'bg-primary-600 text-white' : 'text-gray-600 hover:bg-gray-100')}>
                  {f.label}
                </button>
              ))}
            </div>
            {history.length ? (
              <ul className="divide-y divide-gray-100">
                {history.map((m) => {
                  const style = MOVEMENT_STYLES[m.movement_type] ?? MOVEMENT_STYLES.OPENING
                  const Icon = style.icon
                  const link = m.document_type && DOCUMENT_LINKS[m.document_type]?.(m.document_id)
                  return (
                    <li key={m.id} className="flex items-start gap-3 px-5 py-3">
                      <span className={cn('mt-0.5 flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg ring-1', style.className)}>
                        <Icon className="h-4 w-4" />
                      </span>
                      <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-x-2 text-sm">
                          <span className="font-medium text-gray-900">{style.label}</span>
                          {m.document_number && (link
                            ? <Link to={link} className="font-mono text-xs text-primary-600 hover:underline">{m.document_number}</Link>
                            : <span className="font-mono text-xs text-gray-500">{m.document_number}</span>)}
                          {m.customer_name && <span className="text-xs text-gray-500">· {m.customer_name}</span>}
                        </div>
                        <p className="mt-0.5 truncate text-xs text-gray-500">
                          {m.from ?? (m.movement_type === 'OPENING' ? 'Opening stock' : '—')}
                          <span className="mx-1 text-gray-300">→</span>
                          {m.to ?? (m.movement_type === 'WRITE_OFF' ? 'Written off' : '—')}
                        </p>
                      </div>
                      <div className="text-right">
                        <div className="font-semibold tabular-nums text-gray-900">{formatNumber(m.quantity)}</div>
                        <div className="text-xs text-gray-400">{formatDate(m.date)}</div>
                      </div>
                    </li>
                  )
                })}
              </ul>
            ) : (
              <Empty icon={ArrowLeftRight} title={insightsLoading ? 'Loading…' : 'No movements yet'} />
            )}
          </Card>
        </div>

        {/* Side column */}
        <div className="space-y-5">
          <Card title="Warehouse Stock" bodyClassName="py-2">
            {stock?.warehouses?.length ? (
              <ul className="divide-y divide-gray-100">
                {stock.warehouses.map((w) => (
                  <li key={w.location_id} className="flex items-center justify-between gap-3 py-2.5 text-sm">
                    <Link to={`/masters/locations/${w.location_id}`} className="flex min-w-0 items-center gap-2 text-gray-700 hover:text-primary-600">
                      <Warehouse className="h-4 w-4 flex-shrink-0 text-gray-400" />
                      <span className="truncate">{w.name}</span>
                    </Link>
                    <span className="font-semibold tabular-nums text-gray-900">{formatNumber(w.quantity)}</span>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="py-3 text-sm text-gray-400">Nothing in any warehouse.</p>
            )}
          </Card>

          <Card title="Lifetime Activity" bodyClassName="py-1">
            <dl className="divide-y divide-gray-100">
              <Row label="Dispatches" value={formatNumber(lifetime?.dispatches ?? 0)} />
              <Row label="Quantity dispatched" value={qty(lifetime?.dispatched_quantity ?? 0)} />
              <Row label="Quantity returned" value={qty(lifetime?.returned_quantity ?? 0)} />
              <Row label="Damaged / written off" value={qty(lifetime?.damaged_quantity ?? 0)} />
              <Row label="Lost" value={qty(lifetime?.lost_quantity ?? 0)} />
              <Row label="Customers served" value={formatNumber(lifetime?.customers ?? 0)} />
              <Row label="Sites served" value={formatNumber(lifetime?.projects ?? 0)} />
            </dl>
          </Card>

          <Card title="Rental Pricing" bodyClassName="p-0">
            {p.prices?.length ? (
              <ul className="divide-y divide-gray-100">
                {p.prices.map((row, i) => (
                  <li key={row.id} className="px-5 py-3">
                    <div className="flex items-center justify-between">
                      <span className="text-sm font-medium text-gray-900">{row.scenario?.name ?? '—'}</span>
                      {i === 0 && <span className="rounded-full bg-primary-50 px-2 py-0.5 text-[11px] font-medium text-primary-700">Default</span>}
                    </div>
                    <p className="mt-1 text-xs text-gray-500">
                      <strong className="text-gray-800">{formatRupees(row.minimum_rental_amount)}</strong> for first {formatNumber(row.minimum_rental_days)} day{Number(row.minimum_rental_days) === 1 ? '' : 's'},
                      then <strong className="text-gray-800">{formatRupees(row.addon_amount_per_day)}</strong>/day
                    </p>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="px-5 py-3 text-xs text-gray-500">
                <strong className="text-gray-800">{formatRupees(p.minimum_rental_amount)}</strong> for first {formatNumber(p.minimum_rental_days)} days,
                then <strong className="text-gray-800">{formatRupees(p.addon_amount_per_day)}</strong>/day
              </p>
            )}
          </Card>

          <Card title="Details" bodyClassName="py-1">
            <dl className="divide-y divide-gray-100">
              <Row label="Code" value={p.code} />
              <Row label="Category" value={p.category?.name} />
              <Row label="Unit of measure" value={p.unit_of_measure} />
              <Row label="Tracking" value={p.tracking_method === 'SERIALIZED' ? 'Serialized' : 'Quantity'} />
              <Row label="Purchase rate" value={p.purchase_rate != null ? formatRupees(p.purchase_rate) : null} />
              <Row label="Stock value at cost" value={stock?.value_at_cost != null ? formatRupees(stock.value_at_cost) : null} />
              <Row label="Billed vs cost" value={stock?.value_at_cost > 0 ? `${Math.round(((lifetime?.billed ?? 0) / stock.value_at_cost) * 100)}% recovered` : null} />
              <Row label="Tax rate" value={p.default_tax_rate ? `${p.default_tax_rate.name ?? ''} (${Number(p.default_tax_rate.percentage)}%)`.trim() : null} />
            </dl>
            {p.description && <p className="border-t border-gray-100 py-3 text-sm text-gray-600">{p.description}</p>}
          </Card>
        </div>
      </div>

      <Modal isOpen={deleteOpen} onClose={() => setDeleteOpen(false)} title="Delete Product" confirmLabel="Delete" confirmVariant="danger" onConfirm={() => deleteMutation.mutate()} loading={deleteMutation.isPending}>
        <p className="text-sm text-gray-600">Are you sure you want to delete <span className="font-medium">{p.name}</span>?</p>
        {deleteMutation.error && <p className="mt-3 text-sm text-red-600">{deleteMutation.error.response?.data?.message ?? 'Delete failed'}</p>}
      </Modal>
    </div>
  )
}
