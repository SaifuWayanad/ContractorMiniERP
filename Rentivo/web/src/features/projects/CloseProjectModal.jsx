import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, ArrowRightLeft, CheckCircle2, Undo2 } from 'lucide-react'
import { post } from '../../services/apiClient'
import Modal from '../../components/Modal/Modal'
import { apiErrorMessage, formatNumber, formatRupees } from '../../utils/format'

const inputClass = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500'

/**
 * Closes a project in one step. Blocked while equipment is still at the site;
 * unpaid invoices are allowed and stay open after closing.
 */
export default function CloseProjectModal({ isOpen, onClose, project, equipment, counts, invoiced, collected }) {
  const qc = useQueryClient()
  const [closureDate, setClosureDate] = useState(new Date().toISOString().slice(0, 10))
  const [notes, setNotes] = useState('')

  const atSite = equipment.reduce((sum, e) => sum + Number(e.open_quantity), 0)
  const outstanding = invoiced - collected
  const blocked = atSite > 0

  const mutation = useMutation({
    mutationFn: () => post(`/projects/${project.id}/closure/close`, { closure_date: closureDate, closure_notes: notes || undefined }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['project', String(project.id)] })
      qc.invalidateQueries({ queryKey: ['projects'] })
      qc.invalidateQueries({ queryKey: ['projects-all'] })
      handleClose()
    },
  })

  const handleClose = () => { mutation.reset(); onClose() }

  return (
    <Modal isOpen={isOpen} onClose={handleClose} title={`Close ${project.name}`} size="lg"
      onConfirm={() => mutation.mutate()} confirmLabel="Close Project" confirmVariant="danger"
      loading={mutation.isPending} confirmDisabled={blocked}>
      <div className="space-y-5">
        {blocked ? (
          <div className="rounded-lg bg-amber-50 p-4 ring-1 ring-amber-200">
            <div className="flex items-start gap-2.5">
              <AlertTriangle className="mt-0.5 h-4 w-4 flex-shrink-0 text-amber-600" />
              <div className="min-w-0 flex-1">
                <p className="text-sm font-medium text-amber-900">
                  {formatNumber(atSite)} item{atSite === 1 ? ' is' : 's are'} still at the site
                </p>
                <p className="mt-0.5 text-xs text-amber-700">Return them to the warehouse or transfer them to another project of this customer before closing.</p>
                <ul className="mt-3 divide-y divide-amber-100 rounded-md bg-white/70 text-sm ring-1 ring-amber-100">
                  {equipment.map((e) => (
                    <li key={e.id} className="flex items-center justify-between gap-3 px-3 py-2">
                      <span className="truncate text-gray-800">{e.product?.name} <span className="text-xs text-gray-400">{e.dispatch_number}</span></span>
                      <span className="flex-shrink-0 tabular-nums font-medium text-gray-900">{formatNumber(e.open_quantity)} {e.product?.unit_of_measure}</span>
                    </li>
                  ))}
                </ul>
                <div className="mt-3 flex flex-wrap gap-2">
                  <Link to={`/returns/new?customer_id=${project.customer_id}&project_id=${project.id}`}
                    className="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-primary-700">
                    <Undo2 className="h-4 w-4" /> Create Return
                  </Link>
                  <Link to={`/transfers/new?customer_id=${project.customer_id}&from_project_id=${project.id}`}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    <ArrowRightLeft className="h-4 w-4" /> Transfer to Another Project
                  </Link>
                </div>
              </div>
            </div>
          </div>
        ) : (
          <div className="flex items-center gap-2.5 rounded-lg bg-green-50 p-3 text-sm text-green-800 ring-1 ring-green-200">
            <CheckCircle2 className="h-4 w-4 flex-shrink-0 text-green-600" /> All equipment has been returned.
          </div>
        )}

        <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2.5 rounded-lg bg-gray-50 p-4 text-sm ring-1 ring-gray-100 sm:grid-cols-3">
          <div><dt className="text-xs text-gray-500">Dispatches</dt><dd className="font-semibold tabular-nums text-gray-900">{counts.Dispatches}</dd></div>
          <div><dt className="text-xs text-gray-500">Returns</dt><dd className="font-semibold tabular-nums text-gray-900">{counts.Returns}</dd></div>
          <div><dt className="text-xs text-gray-500">Transfers</dt><dd className="font-semibold tabular-nums text-gray-900">{counts.Transfers}</dd></div>
          <div><dt className="text-xs text-gray-500">Invoiced</dt><dd className="font-semibold tabular-nums text-gray-900">{formatRupees(invoiced)}</dd></div>
          <div><dt className="text-xs text-gray-500">Collected</dt><dd className="font-semibold tabular-nums text-green-700">{formatRupees(collected)}</dd></div>
          <div><dt className="text-xs text-gray-500">Outstanding</dt><dd className={`font-semibold tabular-nums ${outstanding > 0 ? 'text-amber-700' : 'text-gray-900'}`}>{formatRupees(outstanding)}</dd></div>
        </dl>
        {!blocked && outstanding > 0 && (
          <p className="-mt-2 text-xs text-amber-700">{formatRupees(outstanding)} is still due. The invoices stay open and can be collected after closing.</p>
        )}

        <div className="grid gap-4 sm:grid-cols-3">
          <div>
            <label className="mb-1 block text-sm font-medium text-gray-700">Closure Date</label>
            <input type="date" value={closureDate} onChange={(e) => setClosureDate(e.target.value)} disabled={blocked} className={`${inputClass} disabled:bg-gray-50`} />
          </div>
          <div className="sm:col-span-2">
            <label className="mb-1 block text-sm font-medium text-gray-700">Notes</label>
            <input type="text" value={notes} onChange={(e) => setNotes(e.target.value)} disabled={blocked} placeholder="Optional" className={`${inputClass} disabled:bg-gray-50`} />
          </div>
        </div>

        {mutation.error && <p className="text-sm text-red-600">{apiErrorMessage(mutation.error)}</p>}
      </div>
    </Modal>
  )
}
