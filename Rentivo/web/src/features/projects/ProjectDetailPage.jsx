import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import {
  Plus, ArrowRight, Building2, CalendarDays, ChevronRight, ExternalLink, FileText, MapPin, Phone, User, UserRound, Warehouse,
} from 'lucide-react'
import { get } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { verifiedStatus } from '../../utils/verification'
import { Card, InfoRow } from '../../components/DetailCard/DetailCard'
import { cn } from '../../utils/cn'
import CloseProjectModal from './CloseProjectModal'
import ReceiptModal from '../payments/ReceiptModal'
import ReceiptVerification from '../payments/ReceiptVerification'
import { formatDate, formatNumber, formatRupees } from '../../utils/format'

const TABS = ['Overview', 'Equipment', 'Dispatches', 'Returns', 'Transfers', 'Invoices', 'Payments']
const LIST = { per_page: 100 }

const th = 'px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500'
const thRight = 'px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500'
const td = 'px-5 py-3'
const tdRight = 'px-5 py-3 text-right tabular-nums whitespace-nowrap'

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

export default function ProjectDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [activeTab, setActiveTab] = useState('Overview')
  const [closeOpen, setCloseOpen] = useState(false)
  const [receiptOpen, setReceiptOpen] = useState(false)

  const { data, isLoading } = useQuery({ queryKey: ['project', id], queryFn: () => get(`/projects/${id}`) })
  const equipmentQ = useQuery({ queryKey: ['dispatch-details-open', id], queryFn: () => get('/dispatch-details', { project_id: id }) })
  const dispatchesQ = useQuery({ queryKey: ['dispatches', 'project', id], queryFn: () => get('/dispatches', { ...LIST, project_id: id }) })
  const returnsQ = useQuery({ queryKey: ['returns', 'project', id], queryFn: () => get('/returns', { ...LIST, project_id: id }) })
  const transfersQ = useQuery({ queryKey: ['transfers', 'project', id], queryFn: () => get('/transfers', { ...LIST, project_id: id }) })
  const invoicesQ = useQuery({ queryKey: ['invoices', 'project', id], queryFn: () => get('/invoices', { ...LIST, project_id: id }) })
  const paymentsQ = useQuery({ queryKey: ['payments', 'project', id], queryFn: () => get('/payments', { ...LIST, project_id: id }) })

  const project = data?.data ?? data

  if (isLoading) {
    return (
      <div className="space-y-4">
        <div className="h-8 w-56 animate-pulse rounded bg-gray-200" />
        <div className="h-24 animate-pulse rounded-xl bg-gray-100" />
        <div className="h-64 animate-pulse rounded-xl bg-gray-100" />
      </div>
    )
  }
  if (!project) return <p className="text-gray-500">Project not found.</p>

  const equipment = equipmentQ.data?.data ?? []
  const dispatches = (dispatchesQ.data?.data ?? []).filter((d) => d.status !== 'CANCELLED')
  const returns = (returnsQ.data?.data ?? []).filter((r) => r.status !== 'CANCELLED')
  const transfers = (transfersQ.data?.data ?? []).filter((t) => t.status !== 'CANCELLED')
  const invoices = (invoicesQ.data?.data ?? []).filter((i) => i.status !== 'CANCELLED')
  const payments = (paymentsQ.data?.data ?? []).filter((p) => p.status !== 'CANCELLED')

  const atSite = equipment.reduce((sum, e) => sum + Number(e.open_quantity), 0)
  const invoiced = invoices.reduce((sum, i) => sum + Number(i.grand_total), 0)
  const collected = invoices.reduce((sum, i) => sum + Number(i.amount_paid), 0)
  const outstanding = invoiced - collected
  const counts = {
    Equipment: equipment.length, Dispatches: dispatches.length, Returns: returns.length,
    Transfers: transfers.length, Invoices: invoices.length, Payments: payments.length,
  }

  return (
    <div className="mx-auto max-w-6xl">
      <nav className="mb-4 flex items-center gap-1.5 text-sm text-gray-500">
        <Link to="/masters/projects" className="hover:text-gray-900">Projects</Link>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{project.name}</span>
      </nav>

      {/* Header */}
      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold tracking-tight text-gray-900">{project.name}</h1>
            <StatusBadge status={project.status} />
          </div>
          <p className="mt-1 text-sm text-gray-500">
            {project.code} · <Link to={`/masters/customers/${project.customer?.id}`} className="font-medium text-primary-600 hover:underline">{project.customer?.name}</Link>
          </p>
        </div>
        <div className="flex flex-shrink-0 items-center gap-2">
          <button onClick={() => navigate(`/masters/projects/${id}/edit`)}
            className="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Edit</button>
          {['ACTIVE', 'CLOSURE_IN_PROGRESS'].includes(project.status) && (
            <button onClick={() => setCloseOpen(true)}
              className="rounded-lg border border-orange-300 bg-white px-4 py-2 text-sm font-medium text-orange-600 hover:bg-orange-50">Closure</button>
          )}
        </div>
      </div>

      {project.customer && (
        <ReceiptModal isOpen={receiptOpen} onClose={() => setReceiptOpen(false)} customer={project.customer} project={project} />
      )}

      <CloseProjectModal isOpen={closeOpen} onClose={() => setCloseOpen(false)} project={project}
        equipment={equipment} counts={counts} invoiced={invoiced} collected={collected} />

      {/* Stats */}
      <div className="mb-6 grid grid-cols-1 sm:grid-cols-2 gap-4 lg:grid-cols-4">
        <Stat label="Items at site" value={formatNumber(atSite)} hint={`${equipment.length} open line${equipment.length === 1 ? '' : 's'}`} />
        <Stat label="Invoiced" value={formatRupees(invoiced)} hint={`${invoices.length} invoice${invoices.length === 1 ? '' : 's'}`} />
        <Stat label="Collected" value={formatRupees(collected)} tone="text-green-700" />
        <Stat label="Outstanding" value={formatRupees(outstanding)} tone={outstanding > 0 ? 'text-amber-700' : 'text-gray-900'} />
      </div>

      {/* Tabs */}
      <div className="mb-4 overflow-x-auto border-b border-gray-200">
        <div className="flex gap-1">
          {TABS.map((tab) => (
            <button key={tab} onClick={() => setActiveTab(tab)}
              className={cn('-mb-px flex items-center gap-1.5 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition-colors',
                activeTab === tab ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700')}>
              {tab}
              {counts[tab] !== undefined && (
                <span className={cn('rounded-full px-1.5 py-0.5 text-[11px] font-semibold', activeTab === tab ? 'bg-primary-50 text-primary-700' : 'bg-gray-100 text-gray-500')}>{counts[tab]}</span>
              )}
            </button>
          ))}
        </div>
      </div>

      {activeTab === 'Overview' && (
        <Card title="Project Details">
          <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <InfoRow icon={UserRound} label="Customer">
              <Link to={`/masters/customers/${project.customer?.id}`} className="font-medium text-primary-600 hover:underline">{project.customer?.name}</Link>
            </InfoRow>
            <InfoRow icon={Building2} label="Project Code">{project.code}</InfoRow>
            <InfoRow icon={CalendarDays} label="Start Date">{formatDate(project.start_date)}</InfoRow>
            <InfoRow icon={CalendarDays} label="Expected End">{project.expected_end_date ? formatDate(project.expected_end_date) : <span className="text-gray-400">Not set</span>}</InfoRow>
            <InfoRow icon={User} label="Site Contact">{project.contact_person || <span className="text-gray-400">Not set</span>}</InfoRow>
            <InfoRow icon={Phone} label="Contact Phone">{project.contact_phone || <span className="text-gray-400">Not set</span>}</InfoRow>
            <InfoRow icon={Warehouse} label="Default Warehouse">{project.default_location?.name || <span className="text-gray-400">Not set</span>}</InfoRow>
            <InfoRow icon={MapPin} label="Site Address"><span className="whitespace-pre-line">{project.site_address || '—'}</span></InfoRow>
            {project.notes && <InfoRow icon={FileText} label="Notes" className="sm:col-span-2"><span className="whitespace-pre-line">{project.notes}</span></InfoRow>}
          </dl>
        </Card>
      )}

      {activeTab === 'Equipment' && (
        <Card title="Equipment at Site" bodyClassName="p-0">
          <Table loading={equipmentQ.isLoading} isEmpty={equipment.length === 0} empty="No equipment is currently at this site"
            head={<>
              <th className={th}>Product</th><th className={th}>Dispatch</th>
              <th className={thRight}>Dispatched</th><th className={thRight}>Returned</th><th className={thRight}>At Site</th>
            </>}>
            {equipment.map((e) => (
              <tr key={e.id} className="hover:bg-gray-50/50">
                <td className={td}><div className="font-medium text-gray-900">{e.product?.name}</div><div className="text-xs text-gray-400">{e.product?.code}</div></td>
                <td className={td}><span className="font-medium text-gray-700">{e.dispatch_number}</span><div className="text-xs text-gray-400">{formatDate(e.dispatch_date)}</div></td>
                <td className={cn(tdRight, 'text-gray-500')}>{formatNumber(e.dispatched_quantity)}</td>
                <td className={cn(tdRight, 'text-gray-500')}>{formatNumber(e.returned_quantity)}</td>
                <td className={tdRight}><span className="font-semibold text-gray-900">{formatNumber(e.open_quantity)}</span> <span className="text-gray-400">{e.product?.unit_of_measure}</span></td>
              </tr>
            ))}
          </Table>
        </Card>
      )}

      {activeTab === 'Dispatches' && (
        <Card title="Dispatches" bodyClassName="p-0"
          actions={['ACTIVE', 'CLOSURE_IN_PROGRESS'].includes(project.status) && (
            <Link to={`/dispatches/new?customer_id=${project.customer_id}&project_id=${project.id}`} className="flex items-center gap-1 text-sm font-medium text-green-600 hover:underline">
              <Plus className="h-4 w-4" /> New Dispatch
            </Link>
          )}>
          <Table loading={dispatchesQ.isLoading} isEmpty={dispatches.length === 0} empty="No dispatches to this project yet"
            head={<><th className={th}>Dispatch #</th><th className={th}>Date</th><th className={th}>Status</th><th className="w-10" /></>}>
            {dispatches.map((d) => (
              <tr key={d.id} onClick={() => navigate(`/dispatches/${d.id}`)} className="cursor-pointer hover:bg-gray-50/50">
                <td className={cn(td, 'font-medium text-primary-600')}>{d.dispatch_number}</td>
                <td className={td}>{formatDate(d.dispatch_date)}</td>
                <td className={td}><StatusBadge status={verifiedStatus(d)} /></td>
                <td className="pr-5 text-gray-300"><ArrowRight className="h-4 w-4" /></td>
              </tr>
            ))}
          </Table>
        </Card>
      )}

      {activeTab === 'Returns' && (
        <Card title="Returns" bodyClassName="p-0"
          actions={equipment.length > 0 && (
            <Link to={`/returns/new?customer_id=${project.customer_id}&project_id=${project.id}`} className="flex items-center gap-1 text-sm font-medium text-red-600 hover:underline">
              <Plus className="h-4 w-4" /> New Return
            </Link>
          )}>
          <Table loading={returnsQ.isLoading} isEmpty={returns.length === 0} empty="No returns from this project yet"
            head={<>
              <th className={th}>Return #</th><th className={th}>Date</th>
              <th className={thRight}>Amount</th><th className={thRight}>Actual</th><th className={thRight}>Collected</th><th className={thRight}>Balance</th>
              <th className={th}>Status</th>
            </>}>
            {returns.map((r) => {
              const paid = r.invoice ? Number(r.invoice.amount_paid) : null
              const balance = r.invoice ? Number(r.invoice.grand_total) - paid : null
              return (
                <tr key={r.id} onClick={() => navigate(`/returns/${r.id}`)} className="cursor-pointer hover:bg-gray-50/50">
                  <td className={cn(td, 'font-medium text-primary-600')}>{r.return_number}</td>
                  <td className={td}>{formatDate(r.return_date)}</td>
                  <td className={cn(tdRight, 'text-gray-500')}>{r.calculated_amount !== null ? formatRupees(r.calculated_amount) : '—'}</td>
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

      {activeTab === 'Transfers' && (
        <Card title="Transfers" bodyClassName="p-0">
          <Table loading={transfersQ.isLoading} isEmpty={transfers.length === 0} empty="No transfers in or out of this project"
            head={<><th className={th}>Transfer #</th><th className={th}>Date</th><th className={th}>Direction</th><th className={th}>Status</th><th className="w-10" /></>}>
            {transfers.map((t) => {
              const outgoing = String(t.from_project_id) === String(id)
              return (
                <tr key={t.id} onClick={() => navigate(`/transfers/${t.id}`)} className="cursor-pointer hover:bg-gray-50/50">
                  <td className={cn(td, 'font-medium text-primary-600')}>{t.transfer_number}</td>
                  <td className={td}>{formatDate(t.transfer_date)}</td>
                  <td className={td}>
                    <span className={cn('mr-2 rounded px-1.5 py-0.5 text-xs font-medium', outgoing ? 'bg-orange-50 text-orange-700' : 'bg-blue-50 text-blue-700')}>{outgoing ? 'Out' : 'In'}</span>
                    {outgoing ? <>to {t.to_project?.name}</> : <>from {t.from_project?.name}</>}
                  </td>
                  <td className={td}><StatusBadge status={t.status} /></td>
                  <td className="pr-5 text-gray-300"><ArrowRight className="h-4 w-4" /></td>
                </tr>
              )
            })}
          </Table>
        </Card>
      )}

      {activeTab === 'Invoices' && (
        <Card title="Invoices" bodyClassName="p-0">
          <Table loading={invoicesQ.isLoading} isEmpty={invoices.length === 0} empty="No invoices for this project yet"
            head={<>
              <th className={th}>Invoice #</th><th className={th}>Date</th>
              <th className={thRight}>Total</th><th className={thRight}>Paid</th><th className={thRight}>Balance</th><th className={th}>Status</th><th className="w-10" />
            </>}>
            {invoices.map((i) => {
              const balance = Number(i.grand_total) - Number(i.amount_paid)
              return (
                <tr key={i.id} onClick={() => window.open(`/billing/invoices/${i.id}/print`, '_blank', 'noopener')} className="cursor-pointer hover:bg-gray-50/50">
                  <td className={cn(td, 'font-medium text-primary-600')}>{i.invoice_number}</td>
                  <td className={td}>{formatDate(i.invoice_date)}</td>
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
          <Table loading={paymentsQ.isLoading} isEmpty={payments.length === 0} empty="No payments against this project's invoices yet"
            head={<>
              <th className={th}>Receipt #</th><th className={th}>Date</th><th className={th}>Method</th><th className={th}>Reference</th>
              <th className={th}>Applied To</th><th className={thRight}>Amount</th><th className={th}>Status</th><th className="w-24" />
            </>}>
            {payments.map((p) => (
              <tr key={p.id} className="hover:bg-gray-50/50">
                <td className={cn(td, 'font-medium text-gray-900')}>{p.receipt_number}</td>
                <td className={td}>{formatDate(p.payment_date)}</td>
                <td className={td}>{p.payment_method}</td>
                <td className={cn(td, 'text-gray-500')}>{p.reference_number || '—'}</td>
                <td className={cn(td, 'text-gray-600')}>{(p.payment_allocations ?? []).map((a) => a.invoice?.invoice_number).filter(Boolean).join(', ') || <span className="text-gray-400">Advance</span>}</td>
                <td className={cn(tdRight, 'font-medium text-green-700')}>{formatRupees(p.amount)}</td>
                <td className={td}><StatusBadge status={verifiedStatus(p)} /></td>
                <td className={cn(td, 'text-right')}><ReceiptVerification receipt={p} /></td>
              </tr>
            ))}
          </Table>
        </Card>
      )}
    </div>
  )
}
