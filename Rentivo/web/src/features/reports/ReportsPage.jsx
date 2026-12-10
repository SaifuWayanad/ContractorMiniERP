import { useState } from 'react'
import { useQuery, keepPreviousData } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { RotateCcw } from 'lucide-react'
import { get } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { cn } from '../../utils/cn'
import { apiErrorMessage, formatDate, formatNumber, formatRupees } from '../../utils/format'

// Column kinds decide formatting, alignment and whether the footer shows a total.
const text = (key, label) => ({ key, label })
const date = (key, label) => ({ key, label, kind: 'date' })
const qty = (key, label) => ({ key, label, kind: 'qty' })
const money = (key, label) => ({ key, label, kind: 'money' })
const status = (key = 'status', label = 'Status') => ({ key, label, kind: 'status' })

const GROUPS = [
  {
    label: 'Equipment',
    reports: [
      { id: 'project-outstanding', label: 'Equipment at Sites', description: 'Everything currently out at project sites and how long it has been there.',
        filters: ['customer', 'project', 'product'],
        columns: [text('customer_name', 'Customer'), text('project_name', 'Project'), text('product_name', 'Product'), qty('quantity', 'Qty at Site'), text('unit', 'Unit'), date('out_since', 'Out Since'), { key: 'days_out', label: 'Days Out', kind: 'number' }] },
      { id: 'customer-outstanding', label: 'Customer-wise Equipment', description: 'Equipment out, summarised per customer.',
        filters: ['customer'],
        columns: [text('customer_name', 'Customer'), text('customer_code', 'Code'), { key: 'projects', label: 'Sites', kind: 'number' }, { key: 'products', label: 'Products', kind: 'number' }, qty('total_quantity', 'Total Qty')] },
      { id: 'item-movement', label: 'Item Movement', description: 'Every stock movement: dispatches, returns, transfers and adjustments.',
        filters: ['product', 'project', 'dates'],
        columns: [date('movement_date', 'Date'), text('movement_number', 'Movement #'), text('product_name', 'Product'), status('movement_type', 'Type'), text('from', 'From'), text('to', 'To'), qty('quantity', 'Qty')] },
      { id: 'lost-equipment', label: 'Lost Equipment', description: 'Posted equipment losses.',
        filters: ['customer', 'project', 'dates'],
        columns: [text('loss_number', 'Loss #'), date('loss_date', 'Date'), text('customer_name', 'Customer'), text('project_name', 'Project'), text('product_name', 'Product'), qty('quantity', 'Qty'), money('recovery_amount', 'Recovery'), text('reason', 'Reason')] },
      { id: 'damaged-equipment', label: 'Damaged Equipment', description: 'Posted damage reports.',
        filters: ['customer', 'project', 'dates'],
        columns: [text('damage_number', 'Damage #'), date('damage_date', 'Date'), text('customer_name', 'Customer'), text('project_name', 'Project'), text('product_name', 'Product'), qty('quantity', 'Qty'), status('disposition', 'Disposition'), money('estimated_repair_cost', 'Est. Repair')] },
    ],
  },
  {
    label: 'Inventory',
    reports: [
      { id: 'available-inventory', label: 'Available Inventory', description: 'Stock in warehouses, ready to dispatch.',
        filters: ['product'],
        columns: [text('product_name', 'Product'), text('product_code', 'Code'), text('category_name', 'Category'), text('location_name', 'Warehouse'), qty('quantity_on_hand', 'On Hand'), qty('quantity_reserved', 'Reserved'), qty('quantity_available', 'Available'), text('unit', 'Unit')] },
      { id: 'inventory-by-location', label: 'Inventory by Location', description: 'What every warehouse and project site is holding.',
        filters: ['product', 'locationType'],
        columns: [status('location_type', 'Type'), text('location_name', 'Location'), text('product_name', 'Product'), text('product_code', 'Code'), qty('quantity', 'Qty'), text('unit', 'Unit')] },
    ],
  },
  {
    label: 'Financial',
    reports: [
      { id: 'invoice-register', label: 'Invoice Register', description: 'All billed invoices with standard rate, discount and what is still due.',
        filters: ['customer', 'project', 'dates', 'invoiceStatus'],
        columns: [{ key: 'invoice_number', label: 'Invoice #', kind: 'invoice' }, date('invoice_date', 'Date'), text('customer_name', 'Customer'), text('project_name', 'Project'), money('standard_amount', 'Standard'), money('discount_total', 'Discount'), money('grand_total', 'Total'), money('amount_paid', 'Paid'), money('balance', 'Balance'), status()] },
      { id: 'customer-financial-outstanding', label: 'Customer Dues', description: 'Money owed per customer, largest first.',
        filters: ['customer'],
        columns: [text('customer_name', 'Customer'), text('phone', 'Phone'), { key: 'invoices', label: 'Invoices', kind: 'number' }, money('invoiced', 'Invoiced'), money('paid', 'Paid'), money('outstanding', 'Outstanding'), date('last_invoice', 'Last Invoice')] },
      { id: 'rental-revenue', label: 'Rental Revenue', description: 'Monthly rental revenue: standard rate vs. billed vs. collected.',
        filters: ['customer', 'project', 'dates'],
        columns: [text('month_label', 'Month'), { key: 'invoices', label: 'Invoices', kind: 'number' }, money('standard_amount', 'Standard'), money('discount_total', 'Discount'), money('revenue', 'Revenue'), money('collected', 'Collected'), money('outstanding', 'Outstanding')] },
      { id: 'project-closures', label: 'Project Closures', description: 'Project closures and their final settlement.',
        filters: ['customer', 'project'],
        columns: [text('closure_number', 'Closure #'), text('customer_name', 'Customer'), text('project_name', 'Project'), date('initiated_date', 'Initiated'), date('closure_date', 'Closed'), money('total_invoiced_amount', 'Invoiced'), money('total_paid_amount', 'Paid'), money('financial_outstanding', 'Outstanding'), status()] },
    ],
  },
]
const REPORTS = GROUPS.flatMap((g) => g.reports)

const NUMERIC = ['qty', 'money', 'number']
const SUMMED = ['qty', 'money']
const formatCell = (col, value, row) => {
  if (value === null || value === undefined || value === '') return <span className="text-gray-300">—</span>
  switch (col.kind) {
    case 'date': return formatDate(value)
    case 'qty': case 'number': return formatNumber(value)
    case 'money': return formatRupees(value)
    case 'status': return <StatusBadge status={value} />
    case 'invoice': return <Link to={`/billing/invoices/${row.id}/print`} target="_blank" className="font-medium text-primary-600 hover:underline">{value}</Link>
    default: return value
  }
}

const selectClass = 'min-w-0 flex-1 basis-full sm:basis-auto sm:flex-none rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500'

const EMPTY_FILTERS = { customer_id: '', project_id: '', product_id: '', from_date: '', to_date: '', status: '', location_type: '' }

export default function ReportsPage() {
  const navigate = useNavigate()
  const { '*': slug } = useParams()
  const report = REPORTS.find((r) => r.id === slug) ?? REPORTS[0]
  const [filters, setFilters] = useState(EMPTY_FILTERS)
  const setFilter = (key, value) => setFilters((f) => ({ ...f, [key]: value, ...(key === 'customer_id' ? { project_id: '' } : {}) }))
  const has = (f) => report.filters.includes(f)

  const { data: customersData } = useQuery({ queryKey: ['customers-all'], queryFn: () => get('/customers', { per_page: 500 }) })
  const { data: projectsData } = useQuery({ queryKey: ['projects-all', filters.customer_id], queryFn: () => get('/projects', { per_page: 500, customer_id: filters.customer_id || undefined }) })
  const { data: productsData } = useQuery({ queryKey: ['products-all'], queryFn: () => get('/products', { per_page: 500 }) })

  // Only send the filters this report understands.
  const params = Object.fromEntries(Object.entries({
    customer_id: has('customer') ? filters.customer_id : '',
    project_id: has('project') ? filters.project_id : '',
    product_id: has('product') ? filters.product_id : '',
    from_date: has('dates') ? filters.from_date : '',
    to_date: has('dates') ? filters.to_date : '',
    status: has('invoiceStatus') ? filters.status : '',
    location_type: has('locationType') ? filters.location_type : '',
  }).filter(([, v]) => v))

  const { data, isLoading, isFetching, error } = useQuery({
    queryKey: ['report', report.id, params],
    queryFn: () => get(`/reports/${report.id}`, params),
    placeholderData: keepPreviousData,
  })
  const rows = data?.data ?? []
  const totals = data?.totals ?? {}
  const showTotals = rows.length > 1 && report.columns.some((c) => SUMMED.includes(c.kind))
  const filtersActive = Object.keys(params).length > 0

  return (
    <div>
      <div className="mb-6">
        <h1 className="text-2xl font-bold text-gray-900">Reports</h1>
        <p className="mt-1 text-sm text-gray-500">Operational and financial reports</p>
      </div>

      <div className="flex flex-col gap-6 lg:flex-row">
        <label className="block lg:hidden">
          <span className="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-400">Report</span>
          <select value={report.id} onChange={(e) => navigate(`/reports/${e.target.value}`)}
            className="w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm font-medium text-gray-900 shadow-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500">
            {GROUPS.map((group) => (
              <optgroup key={group.label} label={group.label}>
                {group.reports.map((r) => <option key={r.id} value={r.id}>{r.label}</option>)}
              </optgroup>
            ))}
          </select>
        </label>

        <nav className="hidden w-56 shrink-0 space-y-4 lg:block">
          {GROUPS.map((group) => (
            <div key={group.label}>
              <p className="mb-1.5 px-1 text-xs font-semibold uppercase tracking-wide text-gray-400">{group.label}</p>
              <div className="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
                {group.reports.map((r) => (
                  <button key={r.id} type="button" onClick={() => navigate(`/reports/${r.id}`)}
                    className={cn('w-full border-b border-gray-100 px-4 py-2.5 text-left text-sm last:border-0 hover:bg-gray-50',
                      report.id === r.id ? 'bg-primary-50 font-medium text-primary-700' : 'text-gray-700')}>
                    {r.label}
                  </button>
                ))}
              </div>
            </div>
          ))}
        </nav>

        <div className="min-w-0 flex-1">
          <div className="rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
            <div className="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4">
              <div>
                <h2 className="text-base font-semibold text-gray-900">{report.label}</h2>
                <p className="mt-0.5 text-sm text-gray-500">{report.description}</p>
              </div>
            </div>

            {/* Filters */}
            <div className="flex flex-wrap items-center gap-2 border-b border-gray-100 bg-gray-50/60 px-5 py-3">
              {has('customer') && (
                <select value={filters.customer_id} onChange={(e) => setFilter('customer_id', e.target.value)} className={selectClass}>
                  <option value="">All customers</option>
                  {(customersData?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
              )}
              {has('project') && (
                <select value={filters.project_id} onChange={(e) => setFilter('project_id', e.target.value)} className={selectClass}>
                  <option value="">All projects</option>
                  {(projectsData?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                </select>
              )}
              {has('product') && (
                <select value={filters.product_id} onChange={(e) => setFilter('product_id', e.target.value)} className={selectClass}>
                  <option value="">All products</option>
                  {(productsData?.data ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                </select>
              )}
              {has('locationType') && (
                <select value={filters.location_type} onChange={(e) => setFilter('location_type', e.target.value)} className={selectClass}>
                  <option value="">Warehouses & sites</option>
                  <option value="WAREHOUSE">Warehouses</option>
                  <option value="PROJECT">Project sites</option>
                </select>
              )}
              {has('invoiceStatus') && (
                <select value={filters.status} onChange={(e) => setFilter('status', e.target.value)} className={selectClass}>
                  <option value="">All statuses</option>
                  <option value="POSTED">Unpaid</option>
                  <option value="PART_PAID">Part paid</option>
                  <option value="PAID">Paid</option>
                </select>
              )}
              {has('dates') && (
                <div className="flex w-full items-center gap-1.5 text-sm text-gray-500 sm:w-auto">
                  <input type="date" value={filters.from_date} onChange={(e) => setFilter('from_date', e.target.value)} className={selectClass} />
                  to
                  <input type="date" value={filters.to_date} onChange={(e) => setFilter('to_date', e.target.value)} className={selectClass} />
                </div>
              )}
              {filtersActive && (
                <button type="button" onClick={() => setFilters(EMPTY_FILTERS)} className="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-900">
                  <RotateCcw className="h-3.5 w-3.5" /> Clear
                </button>
              )}
              <span className="ml-auto text-xs text-gray-400">
                {isFetching ? 'Loading…' : `${rows.length} ${rows.length === 1 ? 'row' : 'rows'}`}
              </span>
            </div>

            <div className="overflow-x-auto">
              <table className="scroll-table w-full text-sm">
                <thead className="border-b border-gray-100 bg-gray-50">
                  <tr>
                    {report.columns.map((c) => (
                      <th key={c.key} className={cn('whitespace-nowrap px-4 py-3 text-xs font-semibold uppercase text-gray-500', NUMERIC.includes(c.kind) ? 'text-right' : 'text-left')}>{c.label}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {isLoading ? (
                    [...Array(5)].map((_, i) => (
                      <tr key={i}>{report.columns.map((c) => <td key={c.key} className="px-4 py-3"><div className="h-4 animate-pulse rounded bg-gray-100" /></td>)}</tr>
                    ))
                  ) : error ? (
                    <tr><td colSpan={report.columns.length} className="px-4 py-12 text-center text-sm text-red-600">{apiErrorMessage(error)}</td></tr>
                  ) : rows.length === 0 ? (
                    <tr><td colSpan={report.columns.length} className="px-4 py-12 text-center text-sm text-gray-400">
                      {filtersActive ? 'Nothing matches these filters.' : 'Nothing to report yet.'}
                    </td></tr>
                  ) : rows.map((row, i) => (
                    <tr key={i} className="hover:bg-gray-50/60">
                      {report.columns.map((c) => (
                        <td key={c.key} className={cn('whitespace-nowrap px-4 py-2.5', NUMERIC.includes(c.kind) ? 'text-right tabular-nums' : 'text-gray-700', c.kind === 'money' && 'text-gray-900')}>
                          {formatCell(c, row[c.key], row)}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
                {showTotals && (
                  <tfoot className="border-t-2 border-gray-200 bg-gray-50 font-semibold text-gray-900">
                    <tr>
                      {report.columns.map((c, i) => (
                        <td key={c.key} className={cn('whitespace-nowrap px-4 py-3', NUMERIC.includes(c.kind) && 'text-right tabular-nums')}>
                          {i === 0 ? 'Total' : SUMMED.includes(c.kind) && totals[c.key] !== undefined
                            ? (c.kind === 'money' ? formatRupees(totals[c.key]) : formatNumber(totals[c.key])) : ''}
                        </td>
                      ))}
                    </tr>
                  </tfoot>
                )}
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
