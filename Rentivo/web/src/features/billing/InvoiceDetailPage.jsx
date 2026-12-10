import { Link, useParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Building2, CalendarDays, ChevronRight, FileText, Printer, Receipt, Undo2, UserRound } from 'lucide-react'
import { get } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { Card, InfoRow } from '../../components/DetailCard/DetailCard'
import { cn } from '../../utils/cn'
import { formatDate, formatNumber, formatRupees } from '../../utils/format'
import { itemRows, unique } from './invoiceRows'

const th = 'px-5 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500'
const thRight = 'px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500'
const td = 'px-5 py-3'
const tdRight = 'px-5 py-3 text-right tabular-nums whitespace-nowrap'

const TYPE_LABEL = { RENTAL: 'Rental', LOSS_RECOVERY: 'Loss recovery', DAMAGE_RECOVERY: 'Damage recovery', ADJUSTMENT: 'Adjustment' }

export default function InvoiceDetailPage() {
  const { id } = useParams()
  const { data: invoice, isLoading } = useQuery({ queryKey: ['invoice', id], queryFn: () => get(`/invoices/${id}`) })

  if (isLoading) {
    return (
      <div className="space-y-4">
        <div className="h-8 w-56 animate-pulse rounded bg-gray-200" />
        <div className="h-40 animate-pulse rounded-xl bg-gray-100" />
        <div className="h-64 animate-pulse rounded-xl bg-gray-100" />
      </div>
    )
  }
  if (!invoice) return <p className="text-gray-500">Invoice not found.</p>

  const rows = itemRows(invoice.invoice_details ?? [])
  const payments = (invoice.payment_allocations ?? []).filter((a) => a.payment)
  const standard = Number(invoice.subtotal) + Number(invoice.tax_total)
  const discount = Number(invoice.discount_total)
  const total = Number(invoice.grand_total)
  const paid = Number(invoice.amount_paid)
  const balance = total - paid
  const totals = rows.reduce((acc, r) => ({ standard: acc.standard + r.standard, final: acc.final + r.final }), { standard: 0, final: 0 })
  const printUrl = `/billing/invoices/${invoice.id}/print`

  return (
    <div className="mx-auto max-w-6xl">
      <nav className="mb-4 flex items-center gap-1.5 text-sm text-gray-500">
        {invoice.customer && (
          <>
            <Link to={`/masters/customers/${invoice.customer.id}`} className="hover:text-gray-900">{invoice.customer.name}</Link>
            <ChevronRight className="h-3.5 w-3.5" />
          </>
        )}
        <span className="text-gray-900">{invoice.invoice_number}</span>
      </nav>

      {/* Header */}
      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold tracking-tight text-gray-900">{invoice.invoice_number}</h1>
            <StatusBadge status={invoice.status} />
          </div>
          <p className="mt-1 text-sm text-gray-500">
            {TYPE_LABEL[invoice.invoice_type] ?? invoice.invoice_type} invoice · {formatDate(invoice.invoice_date)}
          </p>
        </div>
        <div className="flex flex-shrink-0 flex-wrap items-center gap-2">
          <a href={`${printUrl}?view=standard`} target="_blank" rel="noopener noreferrer"
            className="flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
            <Printer className="h-4 w-4" /> Print Standard Rate
          </a>
          <a href={printUrl} target="_blank" rel="noopener noreferrer"
            className="flex items-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">
            <Printer className="h-4 w-4" /> Print Final Amount
          </a>
        </div>
      </div>

      {/* Status strip */}
      <div className={cn('mb-6 flex flex-wrap items-center justify-between gap-2 rounded-xl px-5 py-3 text-sm ring-1',
        balance <= 0 ? 'bg-green-50 text-green-800 ring-green-200' : paid > 0 ? 'bg-amber-50 text-amber-800 ring-amber-200' : 'bg-gray-50 text-gray-700 ring-gray-200')}>
        <span className="font-medium">
          {balance <= 0 ? 'Paid in full' : paid > 0 ? `${formatRupees(balance)} still due` : `Unpaid · ${formatRupees(balance)} due`}
        </span>
        {invoice.due_date && <span className="text-xs opacity-80">Due {formatDate(invoice.due_date)}</span>}
      </div>

      {/* Details + amounts */}
      <div className="mb-6 grid gap-6 lg:grid-cols-3">
        <Card title="Details" className="lg:col-span-2">
          <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <InfoRow icon={UserRound} label="Customer">
              {invoice.customer
                ? <Link to={`/masters/customers/${invoice.customer.id}`} className="font-medium text-primary-600 hover:underline">{invoice.customer.name}</Link>
                : '—'}
            </InfoRow>
            <InfoRow icon={Building2} label="Project">
              {invoice.project
                ? <Link to={`/projects/${invoice.project.id}`} className="font-medium text-primary-600 hover:underline">{invoice.project.name}</Link>
                : '—'}
            </InfoRow>
            <InfoRow icon={CalendarDays} label="Invoice Date">{formatDate(invoice.invoice_date)}</InfoRow>
            <InfoRow icon={CalendarDays} label="Due Date">{invoice.due_date ? formatDate(invoice.due_date) : '—'}</InfoRow>
            <InfoRow icon={Undo2} label="Raised From">
              {invoice.source_return
                ? <Link to={`/returns/${invoice.source_return.id}`} className="font-medium text-primary-600 hover:underline">{invoice.source_return.return_number}</Link>
                : invoice.source_damage
                  ? <Link to={`/damages/${invoice.source_damage.id}`} className="font-medium text-primary-600 hover:underline">{invoice.source_damage.damage_number}</Link>
                  : <span className="text-gray-400">Manual invoice</span>}
            </InfoRow>
            {invoice.customer?.tax_number && <InfoRow icon={FileText} label="Customer GSTIN">{invoice.customer.tax_number}</InfoRow>}
            {invoice.notes && <InfoRow icon={FileText} label="Notes" className="sm:col-span-2"><span className="whitespace-pre-line">{invoice.notes}</span></InfoRow>}
          </dl>
        </Card>

        <Card title="Amount">
          <dl className="space-y-2.5 text-sm">
            <div className="flex justify-between"><dt className="text-gray-500">Standard amount</dt><dd className="tabular-nums text-gray-700">{formatRupees(standard)}</dd></div>
            {discount !== 0 && (
              <div className="flex justify-between"><dt className="text-gray-500">{discount > 0 ? 'Discount' : 'Extra'}</dt><dd className="tabular-nums text-gray-700">{discount > 0 ? '− ' : '+ '}{formatRupees(Math.abs(discount))}</dd></div>
            )}
            <div className="flex justify-between font-medium"><dt className="text-gray-700">Total</dt><dd className="tabular-nums text-gray-900">{formatRupees(total)}</dd></div>
            <div className="flex justify-between"><dt className="text-gray-500">Paid</dt><dd className="tabular-nums text-green-700">− {formatRupees(paid)}</dd></div>
            <div className="flex items-baseline justify-between border-t border-gray-100 pt-2.5">
              <dt className="font-medium text-gray-700">Balance due</dt>
              <dd className={cn('text-lg font-bold tabular-nums', balance > 0 ? 'text-amber-700' : 'text-green-700')}>{formatRupees(balance)}</dd>
            </div>
          </dl>
        </Card>
      </div>

      {/* Items */}
      <Card title="Items" className="mb-6" bodyClassName="p-0">
        <div className="overflow-x-auto">
          <table className="scroll-table w-full text-sm">
            <thead className="border-b border-gray-100 bg-gray-50/60">
              <tr>
                <th className={th}>Item</th><th className={th}>Period</th>
                <th className={thRight}>Qty</th><th className={thRight}>Days</th>
                <th className={thRight}>Standard</th><th className={thRight}>Discount</th><th className={thRight}>Final Amount</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {rows.length === 0 && <tr><td colSpan={7} className="px-5 py-10 text-center text-sm text-gray-400">No items on this invoice</td></tr>}
              {rows.map((r) => {
                const lineDiscount = r.standard - r.final
                return (
                  <tr key={r.id} className="hover:bg-gray-50/50">
                    <td className={td}><div className="font-medium text-gray-900">{r.description}</div>{r.code && <div className="text-xs text-gray-400">{r.code}</div>}</td>
                    <td className={cn(td, 'whitespace-nowrap text-gray-600')}>{r.start ? `${formatDate(r.start)} – ${formatDate(r.end)}` : '—'}</td>
                    <td className={tdRight}>{formatNumber(r.quantity)}</td>
                    <td className={cn(tdRight, 'text-gray-600')}>{unique(r.days).join(' / ')}</td>
                    <td className={cn(tdRight, 'text-gray-600')}>{formatRupees(r.standard)}</td>
                    <td className={cn(tdRight, lineDiscount !== 0 ? 'text-green-700' : 'text-gray-300')}>
                      {lineDiscount !== 0 ? `${lineDiscount > 0 ? '− ' : '+ '}${formatRupees(Math.abs(lineDiscount))}` : '—'}
                    </td>
                    <td className={cn(tdRight, 'font-semibold text-gray-900')}>{formatRupees(r.final)}</td>
                  </tr>
                )
              })}
            </tbody>
            {rows.length > 1 && (
              <tfoot className="border-t-2 border-gray-200 bg-gray-50 font-semibold text-gray-900">
                <tr>
                  <td className={td} colSpan={4}>Total</td>
                  <td className={tdRight}>{formatRupees(totals.standard)}</td>
                  <td className={cn(tdRight, 'text-green-700')}>{totals.standard - totals.final !== 0 ? `− ${formatRupees(totals.standard - totals.final)}` : '—'}</td>
                  <td className={tdRight}>{formatRupees(totals.final)}</td>
                </tr>
              </tfoot>
            )}
          </table>
        </div>
      </Card>

      {/* Payments */}
      <Card title="Payments" bodyClassName="p-0">
        <div className="overflow-x-auto">
          <table className="scroll-table w-full text-sm">
            <thead className="border-b border-gray-100 bg-gray-50/60">
              <tr><th className={th}>Receipt #</th><th className={th}>Date</th><th className={th}>Method</th><th className={th}>Reference</th><th className={thRight}>Amount</th></tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {payments.length === 0 && <tr><td colSpan={5} className="px-5 py-10 text-center text-sm text-gray-400">No payments received against this invoice yet</td></tr>}
              {payments.map((a) => (
                <tr key={a.id}>
                  <td className={cn(td, 'font-medium text-gray-900')}><span className="inline-flex items-center gap-1.5"><Receipt className="h-3.5 w-3.5 text-gray-400" />{a.payment.receipt_number}</span></td>
                  <td className={td}>{formatDate(a.payment.payment_date)}</td>
                  <td className={td}>{a.payment.payment_method}</td>
                  <td className={cn(td, 'text-gray-500')}>{a.payment.reference_number || '—'}</td>
                  <td className={cn(tdRight, 'font-medium text-green-700')}>{formatRupees(a.allocated_amount)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  )
}
