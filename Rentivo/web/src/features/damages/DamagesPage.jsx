import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { Plus, Eye, Pencil } from 'lucide-react'
import { get } from '../../services/apiClient'
import DataTable from '../../components/DataTable/DataTable'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { formatDate, formatRupees } from '../../utils/format'

const money = (value, className = 'text-gray-900') =>
  value === null || value === undefined ? <span className="text-gray-300">—</span> : <span className={`tabular-nums whitespace-nowrap ${className}`}>{formatRupees(value)}</span>

const columns = [
  { key: 'damage_number', label: 'Damage #' },
  { key: 'customer_name', label: 'Customer' },
  { key: 'project_name', label: 'Project' },
  { key: 'damage_date', label: 'Date', render: (v) => formatDate(v) },
  { key: 'rental_amount', label: 'Rental', render: (v) => money(v, 'text-gray-500') },
  { key: 'damage_amount', label: 'Damage Charge', render: (v) => money(v, 'text-gray-700') },
  { key: 'total_amount', label: 'Total', render: (v) => money(v, 'font-medium text-gray-900') },
  { key: 'collected', label: 'Collected', render: (v) => money(v, 'text-green-700') },
  {
    key: 'balance',
    label: 'Balance',
    render: (v) => (v === null ? <span className="text-gray-300">—</span> : money(v, v > 0 ? 'font-semibold text-amber-700' : 'text-gray-400')),
  },
  { key: 'status', label: 'Status', render: (v) => <StatusBadge status={v} /> },
  { key: 'actions', label: '' },
]

export default function DamagesPage() {
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')

  const { data, isLoading } = useQuery({
    queryKey: ['damages', page, search],
    queryFn: () => get('/damages', { page, search, per_page: 20 }),
  })

  const rows = (data?.data ?? []).map((row) => ({
    ...row,
    customer_name: row.customer?.name,
    project_name: row.project?.name,
    collected: row.invoice ? Number(row.invoice.amount_paid) : null,
    balance: row.invoice ? Number(row.invoice.grand_total) - Number(row.invoice.amount_paid) : null,
    actions: (
      <div className="flex items-center gap-0.5">
        <button onClick={() => navigate(`/damages/${row.id}`)} title="View" className="rounded p-1 text-gray-400 hover:bg-primary-50 hover:text-primary-600"><Eye className="h-4 w-4" /></button>
        {row.status === 'POSTED' && (
          <button onClick={() => navigate(`/damages/${row.id}/edit`)} title="Edit" className="rounded p-1 text-gray-400 hover:bg-amber-50 hover:text-amber-600"><Pencil className="h-4 w-4" /></button>
        )}
      </div>
    ),
  }))

  return (
    <div>
      <div className="mb-6 flex items-center justify-between flex-wrap gap-3">
        <div><h1 className="text-2xl font-bold text-gray-900">Damages</h1><p className="mt-1 text-sm text-gray-500">Damaged equipment and damage charges</p></div>
        <button onClick={() => navigate('/damages/new')} className="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">
          <Plus className="h-4 w-4" /> New Damage
        </button>
      </div>
      <DataTable columns={columns} data={rows} loading={isLoading}
        pagination={data ? { page, perPage: 20, total: data.meta?.total ?? data.total ?? rows.length } : undefined}
        onPageChange={setPage} onSearch={setSearch} searchPlaceholder="Search damages…" />
    </div>
  )
}
