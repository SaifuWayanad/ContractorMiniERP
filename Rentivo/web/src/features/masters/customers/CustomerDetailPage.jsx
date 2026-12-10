import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import {
  ArrowRight, Ban, ChevronRight, ExternalLink, FileText, Hash, Mail, MapPin, Pencil, Phone, Plus, Power, Receipt, User,
} from 'lucide-react'
import { get, put } from '../../../services/apiClient'
import StatusBadge from '../../../components/StatusBadge/StatusBadge'
import { verifiedStatus } from '../../../utils/verification'
import Modal from '../../../components/Modal/Modal'
import { Card, InfoRow } from '../../../components/DetailCard/DetailCard'
import { cn } from '../../../utils/cn'
import { apiErrorMessage, formatDate, formatNumber, formatRupees } from '../../../utils/format'
import ReceiptModal from '../../payments/ReceiptModal'
import ReceiptVerification from '../../payments/ReceiptVerification'

const TABS = ['Projects', 'Equipment', 'Dispatches', 'Returns', 'Invoices', 'Payments']
const LIST = { per_page: 200 }

const th = 'px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500'
const thRight = 'px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500'
const td = 'px-5 py-3'
const tdRight = 'px-5 py-3 text-right tabular-nums whitespace-nowrap'
const notSet = <span className="text-gray-400">Not set</span>

function Table({ head, children, empty, isEmpty, loading }) {
  return (
    <div className="overflow-x-auto">
      <table className="scroll-table w-full text-sm">
        <thead className="border-b border-gray-100 bg-gray-50/60"><tr>{head}</tr></thead>
        <tbody className="divide-y divide-gray-100">
          {loading && <tr><td colSpan={20} className="px-5 py-10 text-center text-sm text-gray-400">Loading…</td></tr>}
          {!loading && isEmpty && <tr><td colSpan={20} className="px-5 py-10 text-center text-sm text-gray-400">{empty}</td></tr>}
          {!loading && children}
        </tbody>
      </table>
    </div>
  )
}

function Stat({ label, value, tone = 'text-gray-900', hint }) {
  return (
    <div className="rounded-xl bg-white px-5 py-4 shadow-sm ring-1 ring-gray-200">
      <p className="text-xs font-medium uppercase tracking-wide text-gray-400">{label}</p>
      <p className={cn('mt-1 text-2xl font-bold tabular-nums', tone)}>{value}</p>
      {hint && <p className="mt-0.5 text-xs text-gray-400">{hint}</p>}
    </div>
  )
}

const initials = (name = '') => name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()

export default function CustomerDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [activeTab, setActiveTab] = useState('Projects')
  const [pendingStatus, setPendingStatus] = useState(null)
  const [receiptOpen, setReceiptOpen] = useState(false)

  const { data, isLoading } = useQuery({ queryKey: ['customer', id], queryFn: () => get(`/customers/${id}`) })
  const projectsQ = useQuery({ queryKey: ['projects', 'customer', id], queryFn: () => get('/projects', { ...LIST, customer_id: id }) })
  const equipmentQ = useQuery({ queryKey: ['report', 'project-outstanding', { customer_id: id }], queryFn: () => get('/reports/project-outstanding', { customer_id: id }) })
  const dispatchesQ = useQuery({ queryKey: ['dispatches', 'customer', id], queryFn: () => get('/dispatches', { ...LIST, customer_id: id }) })
  const returnsQ = useQuery({ queryKey: ['returns', 'customer', id], queryFn: () => get('/returns', { ...LIST, customer_id: id }) })
  const invoicesQ = useQuery({ queryKey: ['invoices', 'customer', id], queryFn: () => get('/invoices', { ...LIST, customer_id: id }) })
  const paymentsQ = useQuery({ queryKey: ['payments', 'customer', id], queryFn: () => get('/payments', { ...LIST, customer_id: id }) })

  const statusMutation = useMutation({
    mutationFn: ({ cust, nextStatus }) => put(`/customers/${cust.id}`, { ...cust, status: nextStatus }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['customer', id] })
      qc.invalidateQueries({ queryKey: ['customers'] })
      setPendingStatus(null)
    },
  })

  if (isLoading) {
    return (
      <div className="space-y-4">
        <div className="h-8 w-56 animate-pulse rounded bg-gray-200" />
        <div className="h-24 animate-pulse rounded-xl bg-gray-100" />
        <div className="h-64 animate-pulse rounded-xl bg-gray-100" />
      </div>
    )
  }
  const c = data?.data ?? data
  if (!c) return <p className="text-gray-500">Customer not found.</p>

  const projects = projectsQ.data?.data ?? []
  const equipment = equipmentQ.data?.data ?? []
  const dispatches = (dispatchesQ.data?.data ?? []).filter((d) => d.status !== 'CANCELLED')
  const returns = (returnsQ.data?.data ?? []).filter((r) => r.status !== 'CANCELLED')
  const invoices = (invoicesQ.data?.data ?? []).filter((i) => !['CANCELLED', 'DRAFT'].includes(i.status))
  const payments = (paymentsQ.data?.data ?? []).filter((p) => p.status !== 'CANCELLED')

  const activeProjects = projects.filter((p) => ['ACTIVE', 'CLOSURE_IN_PROGRESS'].includes(p.status)).length
  const atSite = equipment.reduce((sum, e) => sum + Number(e.quantity), 0)
  // Standard = rental at standard rates (before discount); invoiced = what was actually billed.
  const standard = invoices.reduce((sum, i) => sum + Number(i.subtotal) + Number(i.tax_total), 0)
  const invoiced = invoices.reduce((sum, i) => sum + Number(i.grand_total), 0)
  const discount = standard - invoiced
  const collected = invoices.reduce((sum, i) => sum + Number(i.amount_paid), 0)
  const outstanding = invoiced - collected
  // Receipt money not yet applied to any invoice.
  const advance = payments.filter((p) => p.status === 'POSTED').reduce((sum, p) => sum + Number(p.amount) - Number(p.allocated_amount ?? 0), 0)
  const creditLimit = Number(c.credit_limit) || 0
  const creditUsed = creditLimit > 0 ? Math.min(100, (outstanding / creditLimit) * 100) : 0

  // Per-project roll-ups for the Projects tab.
  const atSiteByProject = equipment.reduce((acc, e) => ({ ...acc, [e.project_name]: (acc[e.project_name] ?? 0) + Number(e.quantity) }), {})
  const dueByProject = invoices.reduce((acc, i) => ({ ...acc, [i.project_id]: (acc[i.project_id] ?? 0) + Number(i.grand_total) - Number(i.amount_paid) }), {})

  const counts = {
    Projects: projects.length, Equipment: equipment.length, Dispatches: dispatches.length,
    Returns: returns.length, Invoices: invoices.length, Payments: payments.length,
  }

  const statusActions = c.status === 'ACTIVE'
    ? [{ status: 'INACTIVE', label: 'Set Inactive', icon: Power }, { status: 'BLOCKED', label: 'Block', icon: Ban, danger: true }]
    : [{ status: 'ACTIVE', label: 'Set Active', icon: Power }]
  const STATUS_COPY = {
    ACTIVE: 'The customer will be available again for new dispatches and projects.',
    INACTIVE: 'The customer will be hidden from new dispatches and projects. Existing records are kept.',
    BLOCKED: 'No new dispatches or projects can be created for a blocked customer until it is set active again.',
  }

  return (
    <div className="mx-auto max-w-6xl">
      <nav className="mb-4 flex items-center gap-1.5 text-sm text-gray-500">
        <Link to="/masters/customers" className="hover:text-gray-900">Customers</Link>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{c.name}</span>
      </nav>

      {/* Header */}
      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div className="flex items-center gap-4">
          <div className="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-xl bg-primary-50 text-base font-bold text-primary-700 ring-1 ring-primary-100">
            {initials(c.name)}
          </div>
          <div className="min-w-0">
            <div className="flex items-center gap-3">
              <h1 className="truncate text-2xl font-bold tracking-tight text-gray-900">{c.name}</h1>
              <StatusBadge status={c.status} />
            </div>
            <p className="mt-0.5 text-sm text-gray-500">{c.code}{c.legal_name && c.legal_name !== c.name ? ` · ${c.legal_name}` : ''}</p>
          </div>
        </div>
        <div className="flex flex-shrink-0 flex-wrap items-center gap-2">
          {statusActions.map((a) => (
            <button key={a.status} onClick={() => setPendingStatus(a)}
              className={cn('flex items-center gap-1.5 rounded-lg border bg-white px-3 py-2 text-sm font-medium',
                a.danger ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-gray-300 text-gray-700 hover:bg-gray-50')}>
              <a.icon className="h-4 w-4" /> {a.label}
            </button>
          ))}
          <button onClick={() => setReceiptOpen(true)}
            className="flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <Receipt className="h-4 w-4" /> Add Receipt
          </button>
          <button onClick={() => navigate(`/masters/customers/${id}/edit`)}
            className="flex items-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">
            <Pencil className="h-4 w-4" /> Edit
          </button>
        </div>
      </div>

      {/* Stats */}
      <div className="mb-6 grid grid-cols-1 sm:grid-cols-2 gap-4 lg:grid-cols-4">
        <Stat label="Active projects" value={formatNumber(activeProjects)} hint={`${projects.length} in total`} />
        <Stat label="Items at sites" value={formatNumber(atSite)} hint={`${equipment.length} line${equipment.length === 1 ? '' : 's'} out`} />
        <Stat label="Invoiced" value={formatRupees(invoiced)} hint={`${formatRupees(collected)} collected`} />
        <Stat label="Outstanding" value={formatRupees(outstanding)} tone={outstanding > 0 ? 'text-amber-700' : 'text-gray-900'}
          hint={creditLimit > 0 ? `of ${formatRupees(creditLimit)} credit limit` : 'No credit limit'} />
      </div>

      {/* Details + account */}
      <div className="mb-6 grid gap-6 lg:grid-cols-3">
        <Card title="Customer Details" className="lg:col-span-2">
          <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <InfoRow icon={User} label="Contact Person">{c.contact_person || notSet}</InfoRow>
            <InfoRow icon={Phone} label="Phone">{c.phone ? <a href={`tel:${c.phone}`} className="hover:underline">{c.phone}</a> : notSet}</InfoRow>
            <InfoRow icon={Mail} label="Email">{c.email ? <a href={`mailto:${c.email}`} className="break-all hover:underline">{c.email}</a> : notSet}</InfoRow>
            <InfoRow icon={Hash} label="GSTIN">{c.tax_number || notSet}</InfoRow>
            <InfoRow icon={MapPin} label="Billing Address" className="sm:col-span-2"><span className="whitespace-pre-line">{c.billing_address || '—'}</span></InfoRow>
            {c.notes && <InfoRow icon={FileText} label="Notes" className="sm:col-span-2"><span className="whitespace-pre-line">{c.notes}</span></InfoRow>}
          </dl>
        </Card>

        <Card title="Account">
          <dl className="space-y-2.5 text-sm">
            <div className="flex justify-between"><dt className="text-gray-500">Standard amount</dt><dd className="tabular-nums text-gray-700">{formatRupees(standard)}</dd></div>
            {discount !== 0 && (
              <div className="flex justify-between"><dt className="text-gray-500">{discount > 0 ? 'Discount given' : 'Extra charged'}</dt><dd className="tabular-nums text-gray-500">{discount > 0 ? '− ' : '+ '}{formatRupees(Math.abs(discount))}</dd></div>
            )}
            <div className="flex justify-between font-medium"><dt className="text-gray-700">Invoiced</dt><dd className="tabular-nums text-gray-900">{formatRupees(invoiced)}</dd></div>
            <div className="flex justify-between"><dt className="text-gray-500">Received</dt><dd className="tabular-nums text-green-700">− {formatRupees(collected)}</dd></div>
            <div className="flex items-baseline justify-between border-t border-gray-100 pt-2.5">
              <dt className="font-medium text-gray-700">Outstanding</dt>
              <dd className={cn('text-lg font-bold tabular-nums', outstanding > 0 ? 'text-amber-700' : 'text-gray-900')}>{formatRupees(outstanding)}</dd>
            </div>
            {advance > 0 && (
              <div className="flex justify-between"><dt className="text-gray-500">Advance held</dt><dd className="tabular-nums font-medium text-primary-700">{formatRupees(advance)}</dd></div>
            )}
          </dl>
          <div className="mt-5 space-y-3 border-t border-gray-100 pt-4 text-sm">
            <div>
              <div className="flex justify-between"><span className="text-gray-500">Credit limit</span><span className="tabular-nums text-gray-900">{creditLimit > 0 ? formatRupees(creditLimit) : '—'}</span></div>
              {creditLimit > 0 && (
                <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-gray-100">
                  <div className={cn('h-full rounded-full', creditUsed >= 90 ? 'bg-red-500' : creditUsed >= 70 ? 'bg-amber-500' : 'bg-green-500')} style={{ width: `${creditUsed}%` }} />
                </div>
              )}
            </div>
            <div className="flex justify-between"><span className="text-gray-500">Payment terms</span><span className="text-gray-900">{c.payment_terms || '—'}</span></div>
          </div>
        </Card>
      </div>

      {/* Tabs */}
      <div className="mb-4 overflow-x-auto border-b border-gray-200">
        <div className="flex gap-1">
          {TABS.map((tab) => (
            <button key={tab} onClick={() => setActiveTab(tab)}
              className={cn('-mb-px flex items-center gap-1.5 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
                activeTab === tab ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700')}>
              {tab}
              <span className={cn('rounded-full px-1.5 py-0.5 text-[11px] font-semibold', activeTab === tab ? 'bg-primary-50 text-primary-700' : 'bg-gray-100 text-gray-500')}>{counts[tab]}</span>
            </button>
          ))}
        </div>
      </div>

      {activeTab === 'Projects' && (
        <Card title="Projects" bodyClassName="p-0"
          actions={<Link to="/masters/projects/new" className="flex items-center gap-1 text-sm font-medium text-primary-600 hover:underline"><Plus className="h-4 w-4" /> New Project</Link>}>
          <Table loading={projectsQ.isLoading} isEmpty={projects.length === 0} empty="No projects for this customer yet"
            head={<>
              <th className={th}>Project</th><th className={th}>Start</th>
              <th className={thRight}>At Site</th><th className={thRight}>Outstanding</th><th className={th}>Status</th><th className="w-10" />
            </>}>
            {projects.map((p) => (
              <tr key={p.id} onClick={() => navigate(`/projects/${p.id}`)} className="cursor-pointer hover:bg-gray-50/50">
                <td className={td}><div className="font-medium text-primary-600">{p.name}</div><div className="text-xs text-gray-400">{p.code}</div></td>
                <td className={td}>{formatDate(p.start_date)}</td>
                <td className={cn(tdRight, atSiteByProject[p.name] ? 'font-medium text-gray-900' : 'text-gray-400')}>{formatNumber(atSiteByProject[p.name] ?? 0)}</td>
                <td className={cn(tdRight, dueByProject[p.id] > 0 ? 'font-semibold text-amber-700' : 'text-gray-400')}>{formatRupees(dueByProject[p.id] ?? 0)}</td>
                <td className={td}><StatusBadge status={p.status} /></td>
                <td className="pr-5 text-gray-300"><ArrowRight className="h-4 w-4" /></td>
              </tr>
            ))}
          </Table>
        </Card>
      )}

      {activeTab === 'Equipment' && (
        <Card title="Equipment at Sites" bodyClassName="p-0">
          <Table loading={equipmentQ.isLoading} isEmpty={equipment.length === 0} empty="Nothing is out with this customer"
            head={<><th className={th}>Product</th><th className={th}>Project</th><th className={thRight}>Qty</th><th className={th}>Out Since</th><th className={thRight}>Days</th></>}>
            {equipment.map((e, i) => (
              <tr key={i} className="hover:bg-gray-50/50">
                <td className={td}><div className="font-medium text-gray-900">{e.product_name}</div><div className="text-xs text-gray-400">{e.product_code}</div></td>
                <td className={td}>{e.project_name}</td>
                <td className={tdRight}><span className="font-semibold text-gray-900">{formatNumber(e.quantity)}</span> <span className="text-gray-400">{e.unit}</span></td>
                <td className={td}>{e.out_since ? formatDate(e.out_since) : '—'}</td>
                <td className={cn(tdRight, 'text-gray-500')}>{e.days_out ?? '—'}</td>
              </tr>
            ))}
          </Table>
        </Card>
      )}

      {activeTab === 'Dispatches' && (
        <Card title="Dispatches" bodyClassName="p-0"
          actions={<Link to={`/dispatches/new?customer_id=${c.id}`} className="flex items-center gap-1 text-sm font-medium text-green-600 hover:underline"><Plus className="h-4 w-4" /> New Dispatch</Link>}>
          <Table loading={dispatchesQ.isLoading} isEmpty={dispatches.length === 0} empty="No dispatches yet"
            head={<><th className={th}>Dispatch #</th><th className={th}>Date</th><th className={th}>Project</th><th className={th}>Status</th><th className="w-10" /></>}>
            {dispatches.map((d) => (
              <tr key={d.id} onClick={() => navigate(`/dispatches/${d.id}`)} className="cursor-pointer hover:bg-gray-50/50">
                <td className={cn(td, 'font-medium text-primary-600')}>{d.dispatch_number}</td>
                <td className={td}>{formatDate(d.dispatch_date)}</td>
                <td className={td}>{d.project?.name}</td>
                <td className={td}><StatusBadge status={verifiedStatus(d)} /></td>
                <td className="pr-5 text-gray-300"><ArrowRight className="h-4 w-4" /></td>
              </tr>
            ))}
          </Table>
        </Card>
      )}

      {activeTab === 'Returns' && (
        <Card title="Returns" bodyClassName="p-0"
          actions={<Link to={`/returns/new?customer_id=${c.id}`} className="flex items-center gap-1 text-sm font-medium text-red-600 hover:underline"><Plus className="h-4 w-4" /> New Return</Link>}>
          <Table loading={returnsQ.isLoading} isEmpty={returns.length === 0} empty="No returns yet"
            head={<>
              <th className={th}>Return #</th><th className={th}>Date</th><th className={th}>Project</th>
              <th className={thRight}>Actual</th><th className={thRight}>Collected</th><th className={thRight}>Balance</th><th className={th}>Status</th>
            </>}>
            {returns.map((r) => {
              const paid = r.invoice ? Number(r.invoice.amount_paid) : null
              const balance = r.invoice ? Number(r.invoice.grand_total) - paid : null
              return (
                <tr key={r.id} onClick={() => navigate(`/returns/${r.id}`)} className="cursor-pointer hover:bg-gray-50/50">
                  <td className={cn(td, 'font-medium text-primary-600')}>{r.return_number}</td>
                  <td className={td}>{formatDate(r.return_date)}</td>
                  <td className={td}>{r.project?.name}</td>
                  <td className={cn(tdRight, 'font-medium')}>{r.actual_amount !== null ? formatRupees(r.actual_amount) : '—'}</td>
                  <td className={cn(tdRight, 'text-green-700')}>{paid !== null ? formatRupees(paid) : '—'}</td>
                  <td className={cn(tdRight, balance > 0 ? 'font-semibold text-amber-700' : 'text-gray-400')}>{balance !== null ? formatRupees(balance) : '—'}</td>
                  <td className={td}><StatusBadge status={verifiedStatus(r)} /></td>
                </tr>
              )
            })}
          </Table>
        </Card>
      )}

      {activeTab === 'Invoices' && (
        <Card title="Invoices" bodyClassName="p-0">
          <Table loading={invoicesQ.isLoading} isEmpty={invoices.length === 0} empty="No invoices yet"
            head={<>
              <th className={th}>Invoice #</th><th className={th}>Date</th><th className={th}>Project</th>
              <th className={thRight}>Total</th><th className={thRight}>Paid</th><th className={thRight}>Balance</th><th className={th}>Status</th><th className="w-10" />
            </>}>
            {invoices.map((i) => {
              const balance = Number(i.grand_total) - Number(i.amount_paid)
              return (
                <tr key={i.id} onClick={() => window.open(`/billing/invoices/${i.id}`, '_blank', 'noopener')} className="cursor-pointer hover:bg-gray-50/50">
                  <td className={cn(td, 'font-medium text-primary-600')}>{i.invoice_number}</td>
                  <td className={td}>{formatDate(i.invoice_date)}</td>
                  <td className={td}>{i.project?.name ?? '—'}</td>
                  <td className={cn(tdRight, 'font-medium')}>{formatRupees(i.grand_total)}</td>
                  <td className={cn(tdRight, 'text-green-700')}>{formatRupees(i.amount_paid)}</td>
                  <td className={cn(tdRight, balance > 0 ? 'font-semibold text-amber-700' : 'text-gray-400')}>{formatRupees(balance)}</td>
                  <td className={td}><StatusBadge status={i.status} /></td>
                  <td className="pr-5 text-gray-300"><ExternalLink className="h-4 w-4" /></td>
                </tr>
              )
            })}
          </Table>
        </Card>
      )}

      {activeTab === 'Payments' && (
        <Card title="Payments" bodyClassName="p-0"
          actions={<button onClick={() => setReceiptOpen(true)} className="flex items-center gap-1 text-sm font-medium text-primary-600 hover:underline"><Plus className="h-4 w-4" /> Add Receipt</button>}>
          <Table loading={paymentsQ.isLoading} isEmpty={payments.length === 0} empty="No payments received yet"
            head={<>
              <th className={th}>Receipt #</th><th className={th}>Date</th><th className={th}>Method</th><th className={th}>Reference</th>
              <th className={th}>Project</th><th className={th}>Applied To</th><th className={thRight}>Amount</th><th className={thRight}>Advance</th><th className={th}>Status</th><th className="w-24" />
            </>}>
            {payments.map((p) => (
              <tr key={p.id} className="hover:bg-gray-50/50">
                <td className={cn(td, 'font-medium text-gray-900')}><span className="inline-flex items-center gap-1.5"><Receipt className="h-3.5 w-3.5 text-gray-400" />{p.receipt_number}</span></td>
                <td className={td}>{formatDate(p.payment_date)}</td>
                <td className={td}>{p.payment_method}</td>
                <td className={cn(td, 'text-gray-500')}>{p.reference_number || '—'}</td>
                <td className={cn(td, 'text-gray-600')}>{p.project?.name ?? <span className="text-gray-400">All</span>}</td>
                <td className={cn(td, 'text-gray-600')}>{(p.payment_allocations ?? []).map((a) => a.invoice?.invoice_number).filter(Boolean).join(', ') || '—'}</td>
                <td className={cn(tdRight, 'font-medium text-green-700')}>{formatRupees(p.amount)}</td>
                <td className={cn(tdRight, Number(p.amount) - Number(p.allocated_amount ?? 0) > 0 ? 'text-primary-700' : 'text-gray-400')}>{formatRupees(Number(p.amount) - Number(p.allocated_amount ?? 0))}</td>
                <td className={td}><StatusBadge status={verifiedStatus(p)} /></td>
                <td className={cn(td, 'text-right')}><ReceiptVerification receipt={p} /></td>
              </tr>
            ))}
          </Table>
        </Card>
      )}

      <ReceiptModal isOpen={receiptOpen} onClose={() => setReceiptOpen(false)} customer={c} projects={projects} />

      <Modal isOpen={!!pendingStatus} onClose={() => { setPendingStatus(null); statusMutation.reset() }}
        title={pendingStatus ? `${pendingStatus.label} – ${c.name}` : ''} confirmLabel={pendingStatus?.label}
        confirmVariant={pendingStatus?.danger ? 'danger' : 'default'} loading={statusMutation.isPending}
        onConfirm={() => statusMutation.mutate({ cust: c, nextStatus: pendingStatus.status })}>
        <p className="text-sm text-gray-600">{pendingStatus && STATUS_COPY[pendingStatus.status]}</p>
        {statusMutation.error && <p className="mt-3 text-sm text-red-600">{apiErrorMessage(statusMutation.error)}</p>}
      </Modal>
    </div>
  )
}
