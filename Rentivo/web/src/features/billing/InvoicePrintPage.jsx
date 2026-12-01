import { useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Printer } from 'lucide-react'
import { get } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { formatDate, formatNumber, formatRupees } from '../../utils/format'
import { itemRows, unique } from './invoiceRows'


/**
 * Printable invoice, opened in its own tab (no app sidebar/header).
 * `?view=standard` prints the standard (calculated) rates; default prints the final amounts.
 */
export default function InvoicePrintPage() {
  const { id } = useParams()
  const [searchParams] = useSearchParams()
  const standardView = searchParams.get('view') === 'standard'
  const { data: invoice, isLoading, error } = useQuery({
    queryKey: ['invoice', id],
    queryFn: () => get(`/invoices/${id}`),
  })

  if (isLoading) {
    return <div className="flex h-screen items-center justify-center"><div className="h-8 w-8 animate-spin rounded-full border-4 border-primary-600 border-t-transparent" /></div>
  }
  if (error || !invoice) return <p className="p-10 text-center text-gray-500">Invoice not found.</p>

  const company = invoice.company
  const customer = invoice.customer
  const rows = itemRows(invoice.invoice_details ?? [])
  const payments = (invoice.payment_allocations ?? []).filter((a) => a.payment)
  const standardTotal = Number(invoice.subtotal) + Number(invoice.tax_total)
  const balance = Number(invoice.grand_total) - Number(invoice.amount_paid)

  return (
    <div className="min-h-screen bg-gray-100 py-4 sm:py-8 print:bg-white print:py-0">
      {/* Toolbar (hidden when printing) */}
      <div className="mx-auto mb-4 flex max-w-4xl flex-wrap items-center justify-between gap-3 px-4 print:hidden">
        <div className="flex items-center gap-2 text-sm text-gray-500">
          {invoice.invoice_number} <StatusBadge status={invoice.status} />
        </div>
        <button type="button" onClick={() => window.print()}
          className="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700">
          <Printer className="h-4 w-4" /> Print / Save PDF
        </button>
      </div>

      <article className="mx-auto max-w-4xl overflow-x-auto bg-white p-5 sm:p-10 print:overflow-visible shadow-sm ring-1 ring-gray-200 print:max-w-none print:p-0 print:shadow-none print:ring-0">
        {/* Letterhead */}
        <header className="flex flex-col gap-4 border-b border-gray-200 pb-6 sm:flex-row sm:items-start sm:justify-between sm:gap-8 print:flex-row print:justify-between">
          <div>
            <h1 className="text-xl font-bold text-gray-900">{company?.legal_name ?? 'Rentivo'}</h1>
            {company?.address && <p className="mt-1 whitespace-pre-line text-sm text-gray-600">{company.address}</p>}
            <p className="mt-1 text-sm text-gray-600">
              {[company?.phone, company?.email].filter(Boolean).join(' · ')}
            </p>
            {company?.tax_number && <p className="mt-1 text-sm text-gray-600">GSTIN: {company.tax_number}</p>}
          </div>
          <div className="text-right">
            <p className="text-2xl font-bold tracking-tight text-gray-900">INVOICE</p>
            {standardView && <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">Standard Rates</p>}
            <dl className="mt-2 space-y-0.5 text-sm">
              <div><dt className="inline text-gray-500">No. </dt><dd className="inline font-semibold text-gray-900">{invoice.invoice_number}</dd></div>
              <div><dt className="inline text-gray-500">Date </dt><dd className="inline text-gray-900">{formatDate(invoice.invoice_date)}</dd></div>
              {invoice.due_date && <div><dt className="inline text-gray-500">Due </dt><dd className="inline text-gray-900">{formatDate(invoice.due_date)}</dd></div>}
            </dl>
          </div>
        </header>

        {/* Parties */}
        <section className="grid grid-cols-1 gap-6 py-6 text-sm sm:grid-cols-2 sm:gap-8 print:grid-cols-2">
          <div>
            <p className="text-xs font-semibold uppercase tracking-wide text-gray-400">Bill To</p>
            <p className="mt-1 font-semibold text-gray-900">{customer?.legal_name || customer?.name}</p>
            {customer?.billing_address && <p className="whitespace-pre-line text-gray-600">{customer.billing_address}</p>}
            {customer?.phone && <p className="text-gray-600">{customer.phone}</p>}
            {customer?.tax_number && <p className="text-gray-600">GSTIN: {customer.tax_number}</p>}
          </div>
          {invoice.project && (
            <div>
              <p className="text-xs font-semibold uppercase tracking-wide text-gray-400">Project / Site</p>
              <p className="mt-1 font-semibold text-gray-900">{invoice.project.name}</p>
              {invoice.project.site_address && <p className="whitespace-pre-line text-gray-600">{invoice.project.site_address}</p>}
              {invoice.notes && <p className="mt-1 text-gray-500">{invoice.notes}</p>}
            </div>
          )}
        </section>

        {/* Lines */}
        <table className="w-full text-sm">
          <thead>
            <tr className="border-y border-gray-200 bg-gray-50 text-xs font-semibold uppercase tracking-wide text-gray-500 print:bg-gray-100">
              <th className="px-3 py-2.5 text-left">#</th>
              <th className="px-3 py-2.5 text-left">Item</th>
              <th className="px-3 py-2.5 text-left">Period</th>
              <th className="px-3 py-2.5 text-right">Qty</th>
              <th className="px-3 py-2.5 text-right">Days</th>
              {standardView && <th className="px-3 py-2.5 text-right">Rate</th>}
              {standardView && <th className="px-3 py-2.5 text-right">Tax</th>}
              <th className="px-3 py-2.5 text-right">Amount</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-100">
            {rows.map((row, index) => (
              <tr key={row.id} className="break-inside-avoid">
                <td className="px-3 py-2.5 text-gray-400">{index + 1}</td>
                <td className="px-3 py-2.5">
                  <div className="font-medium text-gray-900">{row.description}</div>
                  {row.code && <div className="text-xs text-gray-400">{row.code}</div>}
                </td>
                <td className="px-3 py-2.5 whitespace-nowrap text-gray-600">{row.start ? `${formatDate(row.start)} – ${formatDate(row.end)}` : '—'}</td>
                <td className="px-3 py-2.5 text-right tabular-nums">{formatNumber(row.quantity)}</td>
                <td className="px-3 py-2.5 text-right tabular-nums">{unique(row.days).join(' / ')}</td>
                {standardView && <td className="px-3 py-2.5 text-right tabular-nums">{unique(row.rates).map((r) => formatRupees(r)).join(' / ')}</td>}
                {standardView && <td className="px-3 py-2.5 text-right tabular-nums text-gray-600">{row.tax > 0 ? formatRupees(row.tax) : '—'}</td>}
                <td className="px-3 py-2.5 text-right font-medium tabular-nums text-gray-900">{formatRupees(standardView ? row.standard : row.final)}</td>
              </tr>
            ))}
          </tbody>
        </table>

        {/* Totals */}
        <section className="mt-6 flex justify-end">
          {standardView ? (
            <dl className="w-72 space-y-1.5 text-sm">
              <div className="flex justify-between"><dt className="text-gray-500">Subtotal</dt><dd className="tabular-nums">{formatRupees(invoice.subtotal)}</dd></div>
              {Number(invoice.tax_total) > 0 && <div className="flex justify-between"><dt className="text-gray-500">Tax</dt><dd className="tabular-nums">{formatRupees(invoice.tax_total)}</dd></div>}
              <div className="flex justify-between border-t border-gray-200 pt-2 text-base font-bold"><dt>Total</dt><dd className="tabular-nums">{formatRupees(standardTotal)}</dd></div>
            </dl>
          ) : (
            <dl className="w-72 space-y-1.5 text-sm">
              <div className="flex justify-between border-t border-gray-200 pt-2 text-base font-bold"><dt>Total</dt><dd className="tabular-nums">{formatRupees(invoice.grand_total)}</dd></div>
              <div className="flex justify-between text-green-700"><dt>Paid</dt><dd className="tabular-nums">{formatRupees(invoice.amount_paid)}</dd></div>
              <div className="flex justify-between border-t border-gray-200 pt-2 font-semibold"><dt>Balance Due</dt><dd className="tabular-nums">{formatRupees(balance)}</dd></div>
            </dl>
          )}
        </section>

        {!standardView && payments.length > 0 && (
          <section className="mt-6 border-t border-gray-100 pt-4 text-sm">
            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-400">Payments Received</p>
            {payments.map((a) => (
              <div key={a.id} className="flex justify-between text-gray-600">
                <span>{a.payment.receipt_number} · {formatDate(a.payment.payment_date)} · {a.payment.payment_method}{a.payment.reference_number ? ` · ${a.payment.reference_number}` : ''}</span>
                <span className="tabular-nums">{formatRupees(a.allocated_amount)}</span>
              </div>
            ))}
          </section>
        )}

        {company?.invoice_footer && (
          <footer className="mt-10 border-t border-gray-200 pt-4 text-center text-xs text-gray-500 whitespace-pre-line">{company.invoice_footer}</footer>
        )}
      </article>
    </div>
  )
}
