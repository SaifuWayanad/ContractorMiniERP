import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router-dom'
import { Plus, Eye } from 'lucide-react'
import { get } from '../../services/apiClient'
import DataTable from '../../components/DataTable/DataTable'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { verifiedStatus } from '../../utils/verification'
import { formatDate } from '../../utils/format'

const columns = [
  { key: 'dispatch_number', label: 'Dispatch #' },
  { key: 'customer_name', label: 'Customer' },
  { key: 'project_name', label: 'Project' },
  { key: 'dispatch_date', label: 'Date', render: (v) => formatDate(v) },
  { key: 'status', label: 'Status', render: (v, row) => <StatusBadge status={verifiedStatus(row)} /> },
  { key: 'actions', label: '' },
]

export default function DispatchesPage() {
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')

  const { data, isLoading } = useQuery({
    queryKey: ['dispatches', page, search],
    queryFn: () => get('/dispatches', { page, search, per_page: 20 }),
  })

  const rows = (data?.data ?? []).map((row) => ({
    ...row,
    customer_name: row.customer?.name ?? row.customer_name,
    project_name: row.project?.name ?? row.project_name,
    actions: (
      <button onClick={() => navigate(`/dispatches/${row.id}`)} className="rounded p-1 text-gray-400 hover:text-primary-600 hover:bg-primary-50">
        <Eye className="h-4 w-4" />
      </button>
    ),
  }))

  return (
    <div>
      <div className="mb-6 flex items-center justify-between flex-wrap gap-3">
        <div><h1 className="text-2xl font-bold text-gray-900">Dispatches</h1><p className="mt-1 text-sm text-gray-500">Equipment dispatch records</p></div>
        <button onClick={() => navigate('/dispatches/new')} className="flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700">
          <Plus className="h-4 w-4" /> New Dispatch
        </button>
      </div>
      <DataTable columns={columns} data={rows} loading={isLoading}
        pagination={data ? { page, perPage: 20, total: data.meta?.total ?? data.total ?? rows.length } : undefined}
        onPageChange={setPage} onSearch={setSearch} searchPlaceholder="Search dispatches…" />
    </div>
  )
}
