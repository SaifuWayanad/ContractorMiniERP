import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Building2, CalendarDays, ChevronRight, ExternalLink, FileText, Pencil, Printer, Receipt, UserRound, Warehouse } from 'lucide-react'
import { get } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { Card, InfoRow } from '../../components/DetailCard/DetailCard'
import { cn } from '../../utils/cn'
import { formatDate, formatNumber, formatRupees } from '../../utils/format'

const DISPOSITION = {
  REPAIR: { label: 'Repair', className: 'bg-blue-50 text-blue-700' },
  RETURN_TO_AVAILABLE: { label: 'Back to stock', className: 'bg-green-50 text-green-700' },
  WRITE_OFF: { label: 'Written off', className: 'bg-red-50 text-red-700' },
}

const th = 'px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500'
const thRight = 'px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500'
const td = 'px-5 py-3'
const tdRight = 'px-5 py-3 text-right tabular-nums whitespace-nowrap'

export default function DamageDetailPage() {
  const { id } = useParams()
  const { data: d, isLoading } = useQuery({ queryKey: ['damage', id], queryFn: () => get(`/damages/${id}`) })

  if (isLoading) {
    return (
      <div className="space-y-4">
        <div className="h-8 w-56 animate-pulse rounded bg-gray-200" />
        <div className="h-40 animate-pulse rounded-xl bg-gray-100" />
      </div>
    )
  }
  if (!d) return <p className="text-gray-500">Damage not found.</p>

  const invoice = d.invoice
  const paid = invoice ? Number(invoice.amount_paid) : 0
  const balance = invoice ? Number(invoice.grand_total) - paid : 0
  const payments = (invoice?.payment_allocations ?? []).filter((a) => a.payment)
  const details = d.damage_details ?? []

  return (
    <div className="mx-auto max-w-6xl">
      <nav className="mb-4 flex items-center gap-1.5 text-sm text-gray-500">
        <Link to="/damages" className="hover:text-gray-900">Damages</Link>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{d.damage_number}</span>
      </nav>

      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold tracking-tight text-gray-900">{d.damage_number}</h1>
            <StatusBadge status={d.status} />
          </div>
          <p className="mt-1 text-sm text-gray-500">
            Damage at <span className="font-medium text-gray-700">{d.project?.name}</span> for{' '}
            <span className="font-medium text-gray-700">{d.customer?.name}</span> · {formatDate(d.damage_date)}
          </p>
        </div>
        {(invoice || d.status === 'POSTED') && (
          <div className="flex flex-shrink-0 flex-wrap items-center gap-2">
            {d.status === 'POSTED' && (d.lock_reason ? (
              <span title={d.lock_reason} className="flex cursor-not-allowed items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-400">
                <Pencil className="h-4 w-4" /> Edit
              </span>
            ) : (
              <Link to={`/damages/${d.id}/edit`}
                className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50">
                <Pencil className="h-4 w-4" /> Edit
              </Link>
            ))}
            {invoice && <>
            <Link to={`/billing/invoices/${invoice.id}`}
              className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50">
              <FileText className="h-4 w-4" /> {invoice.invoice_number}
            </Link>
            <a href={`/billing/invoices/${invoice.id}/print`} target="_blank" rel="noopener noreferrer"
              className="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700">
              <Printer className="h-4 w-4" /> Print Invoice <ExternalLink className="h-3.5 w-3.5" />
            </a>
            </>}
          </div>
        )}
      </div>

      <div className="mb-6 grid gap-6 lg:grid-cols-3">
        <Card title="Details" className="lg:col-span-2">
          <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <InfoRow icon={UserRound} label="Customer">
              <Link to={`/masters/customers/${d.customer?.id}`} className="font-medium text-primary-600 hover:underline">{d.customer?.name}</Link>
            </InfoRow>
            <InfoRow icon={Building2} label="Project">
              <Link to={`/projects/${d.project?.id}`} className="font-medium text-primary-600 hover:underline">{d.project?.name}</Link>
            </InfoRow>
            <InfoRow icon={CalendarDays} label="Damage Date">{formatDate(d.damage_date)}</InfoRow>
            <InfoRow icon={Warehouse} label="Warehouse">{d.warehouse_location?.name ?? '—'}</InfoRow>
            {d.remarks && <InfoRow icon={FileText} label="Remarks" className="sm:col-span-2"><span className="whitespace-pre-line">{d.remarks}</span></InfoRow>}
          </dl>
        </Card>

        <Card title="Billing">
          <dl className="space-y-2.5 text-sm">
            <div className="flex justify-between"><dt className="text-gray-500">Rental</dt><dd className="tabular-nums text-gray-700">{formatRupees(d.rental_amount ?? 0)}</dd></div>
            <div className="flex justify-between"><dt className="text-gray-500">Damage charges</dt><dd className="tabular-nums text-gray-700">{formatRupees(d.damage_amount ?? 0)}</dd></div>
            <div className="flex justify-between font-medium"><dt className="text-gray-700">Total</dt><dd className="tabular-nums text-gray-900">{formatRupees(d.total_amount ?? 0)}</dd></div>
            <div className="flex justify-between"><dt className="text-gray-500">Received</dt><dd className="tabular-nums text-green-700">− {formatRupees(paid)}</dd></div>
            <div className="flex items-baseline justify-between border-t border-gray-100 pt-2.5">
              <dt className="font-medium text-gray-700">Balance due</dt>
              <dd className={cn('text-lg font-bold tabular-nums', balance > 0 ? 'text-amber-700' : 'text-green-700')}>{formatRupees(balance)}</dd>
            </div>
          </dl>
          {payments.length > 0 && (
            <div className="mt-4 space-y-1.5 border-t border-gray-100 pt-3 text-xs text-gray-500">
              {payments.map((a) => (
                <div key={a.id} className="flex items-center justify-between gap-2">
                  <span className="inline-flex items-center gap-1.5"><Receipt className="h-3.5 w-3.5" />{a.payment.receipt_number} · {a.payment.payment_method}</span>
                  <span className="tabular-nums text-green-700">{formatRupees(a.allocated_amount)}</span>
                </div>
              ))}
            </div>
          )}
        </Card>
      </div>

      <Card title="Damaged Items" bodyClassName="p-0">
        <div className="overflow-x-auto">
          <table className="scroll-table w-full text-sm">
            <thead className="border-b border-gray-100 bg-gray-50/60">
              <tr>
                <th className={th}>Product</th><th className={th}>Dispatch</th><th className={thRight}>Qty</th>
                <th className={thRight}>Rental</th><th className={thRight}>Damage Amount</th><th className={thRight}>Total</th>
                <th className={th}>Action</th><th className={th}>Remarks</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {details.map((x) => {
                const disp = DISPOSITION[x.disposition] ?? { label: x.disposition, className: 'bg-gray-100 text-gray-700' }
                return (
                  <tr key={x.id}>
                    <td className={td}><div className="font-medium text-gray-900">{x.product?.name}</div><div className="text-xs text-gray-400">{x.product?.code}</div></td>
                    <td className={cn(td, 'text-gray-600')}>{x.source_dispatch_detail?.dispatch?.dispatch_number ?? '—'}</td>
                    <td className={tdRight}>{formatNumber(x.quantity)} <span className="text-gray-400">{x.product?.unit_of_measure}</span></td>
                    <td className={cn(tdRight, 'text-gray-600')}>{formatRupees(x.rental_amount ?? 0)}</td>
                    <td className={tdRight}>{formatRupees(x.damage_amount ?? 0)}</td>
                    <td className={cn(tdRight, 'font-semibold text-gray-900')}>{formatRupees(Number(x.rental_amount ?? 0) + Number(x.damage_amount ?? 0))}</td>
                    <td className={td}><span className={cn('rounded px-2 py-0.5 text-xs font-medium', disp.className)}>{disp.label}</span></td>
                    <td className={cn(td, 'text-gray-500')}>{x.damage_description || '—'}</td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  )
}
