import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { Plus, Eye, Pencil } from 'lucide-react'
import { get } from '../../services/apiClient'
import DataTable from '../../components/DataTable/DataTable'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { verifiedStatus } from '../../utils/verification'
import { formatDate, formatRupees } from '../../utils/format'

const money = (value, className = 'text-gray-900') =>
  value === null || value === undefined ? <span className="text-gray-300">—</span> : <span className={`tabular-nums whitespace-nowrap ${className}`}>{formatRupees(value)}</span>

const columns = [
  { key: 'return_number', label: 'Return #' },
  { key: 'customer_name', label: 'Customer' },
  { key: 'project_name', label: 'Project' },
  { key: 'return_date', label: 'Date', render: (v) => formatDate(v) },
  { key: 'calculated_amount', label: 'Amount', render: (v) => money(v, 'text-gray-500') },
  { key: 'actual_amount', label: 'Actual Amount', render: (v) => money(v, 'font-medium text-gray-900') },
  { key: 'collected', label: 'Collected', render: (v) => money(v, 'text-green-700') },
  {
    key: 'balance',
    label: 'Balance',
    render: (v) => (v === null ? <span className="text-gray-300">—</span> : money(v, v > 0 ? 'font-semibold text-amber-700' : 'text-gray-400')),
  },
  {
    key: 'invoice',
    label: 'Invoice',
    render: (invoice) => (invoice
      ? <span className="flex items-center gap-2 whitespace-nowrap"><span className="text-gray-700">{invoice.invoice_number}</span><StatusBadge status={invoice.status} /></span>
      : <span className="text-gray-300">—</span>),
  },
  { key: 'status', label: 'Status', render: (v, row) => <StatusBadge status={verifiedStatus(row)} /> },
  { key: 'actions', label: '' },
]

export default function ReturnsPage() {
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')

  const { data, isLoading } = useQuery({
    queryKey: ['returns', page, search],
    queryFn: () => get('/returns', { page, search, per_page: 20 }),
  })

  const rows = (data?.data ?? []).map((row) => ({
    ...row,
    customer_name: row.customer?.name ?? row.customer_name,
    project_name: row.project?.name ?? row.project_name,
    // Collected tracks the invoice, so later payments against it show up here too.
    collected: row.invoice ? Number(row.invoice.amount_paid) : null,
    balance: row.invoice ? Number(row.invoice.grand_total) - Number(row.invoice.amount_paid) : null,
    actions: (
      <div className="flex items-center gap-0.5">
        <button onClick={() => navigate(`/returns/${row.id}`)} title="View" className="rounded p-1 text-gray-400 hover:bg-primary-50 hover:text-primary-600"><Eye className="h-4 w-4" /></button>
        {row.status === 'POSTED' && (
          <button onClick={() => navigate(`/returns/${row.id}/edit`)} title="Edit" className="rounded p-1 text-gray-400 hover:bg-amber-50 hover:text-amber-600"><Pencil className="h-4 w-4" /></button>
        )}
      </div>
    ),
  }))

  return (
    <div>
      <div className="mb-6 flex items-center justify-between flex-wrap gap-3">
        <div><h1 className="text-2xl font-bold text-gray-900">Returns</h1><p className="mt-1 text-sm text-gray-500">Equipment return records</p></div>
        <button onClick={() => navigate('/returns/new')} className="flex items-center gap-2 rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">
          <Plus className="h-4 w-4" /> New Return
        </button>
      </div>
      <DataTable columns={columns} data={rows} loading={isLoading}
        pagination={data ? { page, perPage: 20, total: data.meta?.total ?? data.total ?? rows.length } : undefined}
        onPageChange={setPage} onSearch={setSearch} searchPlaceholder="Search returns…" />
    </div>
  )
}
