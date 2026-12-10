import { useParams, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Printer } from 'lucide-react'
import { get } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { formatDate, formatNumber } from '../../utils/format'
import { itemRows } from './invoiceRows'

/** Plain bill figures: 10360, 4.00 (no currency sign, like a counter bill). */
const amount = (value) => Number(value ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 })
const rate = (value) => Number(value ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const round2 = (n) => Math.round(n * 100) / 100

function Line({ label, value, strong }) {
  return (
    <div className="flex gap-2">
      <dt className="w-32 shrink-0 font-semibold">{label}</dt>
      <dd className={strong ? 'font-bold' : 'font-semibold'}>: {value}</dd>
    </div>
  )
}

/**
 * Printable bill, opened in its own tab (no app sidebar/header), laid out like a counter rental bill.
 * `?view=standard` prints everything at the standard (actual, calculated) rates; the default prints the
 * final amounts charged. Neither shows a discount.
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
  const project = invoice.project
  const source = invoice.source_return
  const rows = itemRows(invoice.invoice_details ?? [])

  // Footer: Item Amount + Freight + Loading = Total; − Advance = Gross = Net; − Received = Balance.
  // Each print is built only on its own item amounts (standard rates, or the final amounts); no discount is shown.
  const itemAmount = round2(rows.reduce((sum, r) => sum + (standardView ? r.standard : r.final), 0))
  const freight = Number(source?.freight_amount ?? 0)
  const loading = Number(source?.loading_amount ?? 0)
  const total = round2(itemAmount + freight + loading)
  const advanceAdjusted = Number(source?.advance_adjusted ?? 0)
  const gross = round2(total - advanceAdjusted)
  const net = gross
  const received = round2(Number(invoice.amount_paid) - advanceAdjusted)
  const balance = round2(net - received)

  return (
    <div className="min-h-screen bg-gray-100 py-4 sm:py-8 print:bg-white print:py-0">
      {/* Toolbar (hidden when printing) */}
      <div className="mx-auto mb-4 flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 print:hidden">
        <div className="flex items-center gap-2 text-sm text-gray-500">
          {invoice.invoice_number} <StatusBadge status={invoice.status} />
          {standardView && <span className="text-xs font-semibold uppercase tracking-wide text-gray-400">· Standard rates</span>}
        </div>
        <button type="button" onClick={() => window.print()}
          className="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700">
          <Printer className="h-4 w-4" /> Print / Save PDF
        </button>
      </div>

      <article className="mx-auto flex min-h-[640px] max-w-5xl flex-col overflow-x-auto bg-white p-5 text-[13px] text-black shadow-sm ring-1 ring-gray-200 sm:p-8 print:min-h-0 print:max-w-none print:overflow-visible print:p-0 print:shadow-none print:ring-0">
        {/* Letterhead */}
        <header className="grid grid-cols-[1fr_auto_1fr] items-start gap-6">
          <div className="uppercase">
            <h1 className="text-base font-extrabold leading-tight">{company?.legal_name ?? 'Rentivo'}</h1>
            {company?.address && <p className="whitespace-pre-line font-bold leading-snug">{company.address}</p>}
            {company?.tax_number && <p className="mt-0.5 text-xs font-semibold normal-case">GSTIN: {company.tax_number}</p>}
          </div>
          <div className="text-center">
            <p className="rounded-md border-2 border-black px-5 py-1 text-xl font-extrabold tracking-widest">BILL</p>
            <p className="mt-1 text-xs font-semibold">No. {invoice.invoice_number}</p>
            <p className="text-xs font-semibold">{formatDate(invoice.invoice_date)}</p>
          </div>
          <dl className="justify-self-end font-bold uppercase leading-snug">
            {company?.phone && <div className="flex gap-2"><dt className="w-16">Mob</dt><dd>: {company.phone}</dd></div>}
            {company?.gpay_number && <div className="flex gap-2"><dt className="w-16">G-Pay</dt><dd>: {company.gpay_number}</dd></div>}
            {company?.email && <div className="mt-0.5 text-xs font-semibold normal-case">{company.email}</div>}
          </dl>
        </header>

        {/* Party */}
        <section className="mt-3 grid grid-cols-2 gap-x-10 gap-y-0.5 leading-snug">
          <dl className="space-y-0.5">
            <Line label="Party" value={(customer?.legal_name || customer?.name || '').toUpperCase()} />
            <Line label="Phone" value={customer?.phone ?? ''} />
            <Line label="Address" value={customer?.billing_address ?? ''} />
          </dl>
          <dl className="space-y-0.5">
            <Line label="Site" value={(project?.name ?? '').toUpperCase()} />
            <Line label="C/O" value={(project?.contact_person ?? '').toUpperCase()} />
            <Line label="C/O PH" value={project?.contact_phone ?? ''} />
            {source && <Line label="Return" value={`${source.return_number} · ${formatDate(source.return_date)}`} />}
          </dl>
        </section>

        {/* Items */}
        <table className="mt-4 w-full border-collapse border border-black">
          <thead>
            <tr className="text-left font-bold uppercase">
              {['Item Name', 'Rate', 'Qty', 'Days', 'Total', 'Start Date', 'End Date', 'DC No.', 'Note'].map((h) => (
                <th key={h} className="whitespace-nowrap border border-black px-1.5 py-1">{h}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows.map((row) => {
              const lineTotal = standardView ? row.standard : row.final
              return (
                <tr key={row.id} className="break-inside-avoid align-top">
                  <td className="border border-black px-1.5 py-1 font-semibold uppercase">{row.description}</td>
                  <td className="border border-black px-1.5 py-1 tabular-nums">{row.unitDays > 0 ? rate(lineTotal / row.unitDays) : '—'}</td>
                  <td className="border border-black px-1.5 py-1 tabular-nums">{formatNumber(row.quantity)}</td>
                  <td className="border border-black px-1.5 py-1 tabular-nums">{[...new Set(row.days)].join(' / ')}</td>
                  <td className="border border-black px-1.5 py-1 font-semibold tabular-nums">{amount(lineTotal)}</td>
                  <td className="whitespace-nowrap border border-black px-1.5 py-1">{row.start ? formatDate(row.start) : ''}</td>
                  <td className="whitespace-nowrap border border-black px-1.5 py-1">{row.end ? formatDate(row.end) : ''}</td>
                  <td className="whitespace-nowrap border border-black px-1.5 py-1">{row.dispatches.join(', ')}</td>
                  <td className="border border-black px-1.5 py-1 uppercase">{row.note}</td>
                </tr>
              )
            })}
          </tbody>
        </table>

        {/* Pushes the totals to the foot of the page, like a printed bill. */}
        <div className="min-h-12 flex-1" />

        {/* Totals */}
        <footer className="mt-4 border-t-2 border-black pt-2">
          <div className="grid grid-cols-3 gap-6 leading-relaxed">
            <dl>
              <Line label="Item Amount" value={amount(itemAmount)} />
              <Line label="Freight Exp" value={amount(freight)} />
              <Line label="Loading Exp" value={amount(loading)} />
            </dl>
            <dl>
              <Line label="Total Amount" value={amount(total)} />
              <Line label="Advance" value={advanceAdjusted > 0 ? `${amount(advanceAdjusted)} CR` : '0'} />
              <Line label="Gross Amount" value={amount(gross)} />
            </dl>
            <dl>
              <Line label="Net Amount" value={amount(net)} />
              <Line label="Received Rs" value={amount(received)} />
            </dl>
          </div>
          <p className="mt-1 text-right text-base font-extrabold">Balance Rs {amount(balance)}</p>
        </footer>

        {company?.invoice_footer && (
          <p className="mt-4 whitespace-pre-line border-t border-gray-300 pt-2 text-center text-xs">{company.invoice_footer}</p>
        )}
      </article>
    </div>
  )
}
