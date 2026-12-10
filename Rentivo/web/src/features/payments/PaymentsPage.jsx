import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { get } from '../../services/apiClient'
import DataTable from '../../components/DataTable/DataTable'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import { formatDate, formatRupees } from '../../utils/format'
import ReceiptModal from './ReceiptModal'
import ReceiptVerification from './ReceiptVerification'
import { verifiedStatus } from '../../utils/verification'

const METHOD_LABELS = { CASH: 'Cash', UPI: 'UPI', BANK: 'Bank transfer', CHEQUE: 'Cheque', OTHER: 'Other' }

const columns = [
  { key: 'receipt_number', label: 'Receipt #', render: (v) => <span className="font-medium text-gray-900">{v}</span> },
  { key: 'payment_date', label: 'Date', render: (v) => formatDate(v) },
  { key: 'customer_name', label: 'Customer', render: (v) => <span className="font-medium text-primary-600">{v}</span> },
  { key: 'project_name', label: 'Project', render: (v) => v ?? <span className="text-gray-400">All</span> },
  { key: 'payment_method', label: 'Method', render: (v, row) => <>{METHOD_LABELS[v] ?? v}{row.reference_number && <div className="text-xs text-gray-400">{row.reference_number}</div>}</> },
  { key: 'applied_to', label: 'Applied To', render: (v) => v || <span className="text-gray-400">—</span> },
  { key: 'amount', label: 'Amount', render: (v) => <span className="font-medium text-green-700 tabular-nums">{formatRupees(v)}</span> },
  { key: 'advance', label: 'Advance', render: (v) => <span className={v > 0 ? 'tabular-nums text-primary-700' : 'tabular-nums text-gray-400'}>{formatRupees(v)}</span> },
  { key: 'status', label: 'Status', render: (v, row) => <StatusBadge status={verifiedStatus(row)} /> },
  { key: 'verify', label: '', render: (v, row) => <ReceiptVerification receipt={row} /> },
]

export default function PaymentsPage() {
  const navigate = useNavigate()
  const [page, setPage] = useState(1)
  const [search, setSearch] = useState('')
  const [receiptOpen, setReceiptOpen] = useState(false)
  useEffect(() => { setPage(1) }, [search])

  const { data, isLoading } = useQuery({
    queryKey: ['payments', page, search],
    queryFn: () => get('/payments', { page, search, per_page: 20 }),
  })

  const rows = (data?.data ?? []).map((row) => ({
    ...row,
    customer_name: row.customer?.name ?? row.customer_name,
    project_name: row.project?.name ?? null,
    applied_to: (row.payment_allocations ?? []).map((a) => a.invoice?.invoice_number).filter(Boolean).join(', '),
    advance: row.status === 'POSTED' ? Number(row.amount) - Number(row.allocated_amount ?? 0) : 0,
  }))

  return (
    <div>
      <div className="mb-6 flex items-center justify-between flex-wrap gap-3">
        <div><h1 className="text-2xl font-bold text-gray-900">Receipts</h1><p className="mt-1 text-sm text-gray-500">Money received from customers</p></div>
        <button onClick={() => setReceiptOpen(true)} className="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">
          <Plus className="h-4 w-4" /> Add Receipt
        </button>
      </div>
      <DataTable columns={columns} data={rows} loading={isLoading}
        onRowClick={(row) => navigate(`/masters/customers/${row.customer_id}`)}
        pagination={data ? { page, perPage: 20, total: data.meta?.total ?? data.total ?? rows.length } : undefined}
        onPageChange={setPage} onSearch={setSearch} searchPlaceholder="Search by customer, receipt # or reference…" />
      <ReceiptModal isOpen={receiptOpen} onClose={() => setReceiptOpen(false)} />
    </div>
  )
}
