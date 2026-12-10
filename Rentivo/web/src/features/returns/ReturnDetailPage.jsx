import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle, Ban, Building2, CalendarDays, CheckCircle2, ChevronRight, FileText,
  ExternalLink, Pencil, Printer, ShieldCheck, ShieldOff, Truck, Undo2, User, UserRound, Warehouse,
} from 'lucide-react'
import { get, post } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import Modal from '../../components/Modal/Modal'
import { Card, InfoRow } from '../../components/DetailCard/DetailCard'
import { cn } from '../../utils/cn'
import { verifiedStatus } from '../../utils/verification'
import { canVerify } from '../../utils/access'
import { useAuth } from '../../contexts/AuthContext'
import { apiErrorMessage, formatDate, formatDateTime, formatNumber, formatRupees } from '../../utils/format'

const CONDITIONS = {
  GOOD: { label: 'Good', className: 'bg-green-50 text-green-700 ring-green-200', bar: 'bg-green-500' },
  DAMAGED: { label: 'Damaged', className: 'bg-red-50 text-red-700 ring-red-200', bar: 'bg-red-500' },
  NEEDS_INSPECTION: { label: 'Needs inspection', className: 'bg-amber-50 text-amber-700 ring-amber-200', bar: 'bg-amber-500' },
}

/** Inclusive day count, same as RentalCalculationService. */
const rentalDays = (from, to) => {
  if (!from || !to) return null
  const days = Math.round((new Date(to.slice(0, 10)) - new Date(from.slice(0, 10))) / 86400000) + 1
  return days >= 1 ? days : null
}

function ConditionBadge({ condition }) {
  const meta = CONDITIONS[condition] ?? { label: condition, className: 'bg-gray-50 text-gray-700 ring-gray-200' }
  return <span className={cn('inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1', meta.className)}>{meta.label}</span>
}

export default function ReturnDetailPage() {
  const { id } = useParams()
  const qc = useQueryClient()
  const [confirming, setConfirming] = useState(null)
  const { user } = useAuth()

  const { data, isLoading } = useQuery({
    queryKey: ['return', id],
    queryFn: () => get(`/returns/${id}`),
  })
  const equipmentReturn = data?.data ?? data

  const actionMutation = useMutation({
    mutationFn: (action) => post(`/returns/${id}/${action}`),
    onSuccess: () => {
      setConfirming(null)
      qc.invalidateQueries({ queryKey: ['return', id] })
      qc.invalidateQueries({ queryKey: ['returns'] })
      qc.invalidateQueries({ queryKey: ['dispatch-details-open'] })
    },
  })

  if (isLoading) {
    return (
      <div className="space-y-4">
        <div className="h-8 w-56 animate-pulse rounded bg-gray-200" />
        <div className="h-24 animate-pulse rounded-xl bg-gray-100" />
        <div className="h-64 animate-pulse rounded-xl bg-gray-100" />
      </div>
    )
  }
  if (!equipmentReturn) return <p className="text-gray-500">Return not found.</p>

  const r = equipmentReturn
  const details = r.return_details ?? []
  const isPosted = r.status === 'POSTED'
  const isCancelled = r.status === 'CANCELLED'
  // Older returns created under the approval workflow may still be unposted.
  const needsPosting = !isPosted && !isCancelled
  const isVerified = isPosted && !!r.is_verified

  const totalQuantity = details.reduce((sum, d) => sum + Number(d.quantity_returned), 0)
  const invoice = r.invoice
  const payments = (invoice?.payment_allocations ?? []).filter((a) => a.payment)
  const calculated = r.calculated_amount === null || r.calculated_amount === undefined ? null : Number(r.calculated_amount)
  // Items after discount; the bill adds freight and loading, then the advance and cash received come off.
  const actual = r.actual_amount === null || r.actual_amount === undefined ? (invoice ? Number(invoice.grand_total) : null) : Number(r.actual_amount)
  const freight = Number(r.freight_amount ?? 0)
  const loading = Number(r.loading_amount ?? 0)
  const billTotal = invoice ? Number(invoice.grand_total) : (actual ?? 0) + freight + loading
  const advanceAdjusted = Number(r.advance_adjusted ?? 0)
  const collected = invoice ? Number(invoice.amount_paid) - advanceAdjusted : 0
  const discount = calculated !== null && actual !== null ? calculated - actual : 0
  const showBilling = isPosted && (calculated !== null || !!invoice)
  const invoiceUrl = invoice ? `/billing/invoices/${invoice.id}/print` : null
  const standardInvoiceUrl = invoiceUrl ? `${invoiceUrl}?view=standard` : null

  return (
    <div className="mx-auto max-w-6xl">
      <nav className="mb-4 flex items-center gap-1.5 text-sm text-gray-500">
        <Link to="/returns" className="hover:text-gray-900">Returns</Link>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{r.return_number}</span>
      </nav>

      {/* Header */}
      <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold tracking-tight text-gray-900">{r.return_number}</h1>
            <StatusBadge status={verifiedStatus(r)} />
          </div>
          <p className="mt-1 text-sm text-gray-500">
            Return from <span className="font-medium text-gray-700">{r.project?.name}</span> for{' '}
            <span className="font-medium text-gray-700">{r.customer?.name}</span> · {formatDate(r.return_date)}
          </p>
        </div>
        {(invoiceUrl || r.status === 'POSTED') && (
          <div className="flex flex-shrink-0 flex-wrap items-center gap-2">
            {isPosted && canVerify(user) && (isVerified ? (
              <button type="button" onClick={() => setConfirming('unverify')} disabled={actionMutation.isPending}
                className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:border-red-300 hover:bg-red-50 hover:text-red-600 disabled:opacity-60">
                <ShieldOff className="h-4 w-4" /> Revoke Verification
              </button>
            ) : (
              <button type="button" onClick={() => setConfirming('verify')} disabled={actionMutation.isPending}
                className="flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-green-700 disabled:opacity-60">
                <ShieldCheck className="h-4 w-4" /> Verify
              </button>
            ))}
            {r.status === 'POSTED' && (r.lock_reason ? (
              <span title={r.lock_reason} className="flex cursor-not-allowed items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-4 py-2 text-sm font-medium text-gray-400">
                <Pencil className="h-4 w-4" /> Edit
              </span>
            ) : (
              <Link to={`/returns/${r.id}/edit`}
                className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50">
                <Pencil className="h-4 w-4" /> Edit
              </Link>
            ))}
            {invoiceUrl && <>
            <a href={standardInvoiceUrl} target="_blank" rel="noopener noreferrer"
              className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50">
              <Printer className="h-4 w-4" /> Print Standard Rate <ExternalLink className="h-3.5 w-3.5" />
            </a>
            <a href={invoiceUrl} target="_blank" rel="noopener noreferrer"
              className="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-700">
              <Printer className="h-4 w-4" /> Print Final Amount <ExternalLink className="h-3.5 w-3.5" />
            </a>
            </>}
          </div>
        )}
        {needsPosting && (
          <div className="flex flex-shrink-0 items-center gap-2">
            <button type="button" onClick={() => setConfirming('cancel')} disabled={actionMutation.isPending}
              className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:border-red-300 hover:bg-red-50 hover:text-red-600 disabled:opacity-60">
              <Ban className="h-4 w-4" /> Cancel Return
            </button>
            <button type="button" onClick={() => setConfirming('post')} disabled={actionMutation.isPending}
              className="flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-green-700 disabled:opacity-60">
              <CheckCircle2 className="h-4 w-4" /> Post Return
            </button>
          </div>
        )}
      </div>

      {actionMutation.error && !confirming && (
        <div className="mb-4 flex items-start gap-2 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">
          <AlertTriangle className="mt-0.5 h-4 w-4 flex-shrink-0" /> {apiErrorMessage(actionMutation.error)}
        </div>
      )}

      {/* Status */}
      <Card className="mb-6" bodyClassName="px-5 py-4">
        {isCancelled ? (
          <div className="flex items-center gap-3 text-sm text-red-700">
            <Ban className="h-5 w-5" /> This return was cancelled. No stock was moved and the rental was not stopped.
          </div>
        ) : isPosted ? (
          <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
            <span className="flex items-center gap-2 font-medium text-green-700">
              <Undo2 className="h-5 w-5" /> Returned to {r.warehouse_location?.name}
            </span>
            <span className="text-gray-500">
              Rental stopped on <span className="font-medium text-gray-700">{formatDate(r.return_date)}</span>
              {r.posted_by?.name && <> · by {r.posted_by.name}</>}
              {r.posted_at && <> · {formatDateTime(r.posted_at)}</>}
            </span>
            {isVerified && (
              <span className="flex items-center gap-1.5 font-medium text-green-700">
                <ShieldCheck className="h-4 w-4" /> Verified
                <span className="font-normal text-gray-500">
                  {r.verified_by?.name && <>by {r.verified_by.name}</>}
                  {r.verified_at && <> · {formatDateTime(r.verified_at)}</>}
                </span>
              </span>
            )}
          </div>
        ) : (
          <div className="flex items-center gap-3 text-sm text-amber-700">
            <AlertTriangle className="h-5 w-5" /> Not posted yet. These items are still counted at {r.project?.name} and the rental is still running.
          </div>
        )}
      </Card>

      {/* Details + billing */}
      <div className="mb-6 grid gap-6 lg:grid-cols-3">
        <Card title="Details" className={showBilling ? 'lg:col-span-2' : 'lg:col-span-3'}>
          <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <InfoRow icon={UserRound} label="Customer">
              {r.customer ? <Link to={`/masters/customers/${r.customer.id}`} className="font-medium text-primary-600 hover:underline">{r.customer.name}</Link> : '—'}
            </InfoRow>
            <InfoRow icon={Building2} label="Project">
              {r.project ? <Link to={`/projects/${r.project.id}`} className="font-medium text-primary-600 hover:underline">{r.project.name}</Link> : '—'}
              {r.project?.code && <span className="ml-1.5 text-xs text-gray-400">{r.project.code}</span>}
            </InfoRow>
            <InfoRow icon={Warehouse} label="Returned To">{r.warehouse_location?.name ?? '—'}</InfoRow>
            <InfoRow icon={CalendarDays} label="Return Date">{formatDate(r.return_date)}</InfoRow>
            <InfoRow icon={Truck} label="Vehicle">
              {r.vehicle ? (
                <>
                  <span className="font-medium">{r.vehicle.registration_number}</span>
                  <div className="text-xs text-gray-500">{[r.vehicle.vehicle_type, r.vehicle.make_model].filter(Boolean).join(' · ')}</div>
                </>
              ) : <span className="text-gray-400">Not assigned</span>}
            </InfoRow>
            <InfoRow icon={User} label="Operator">
              {r.operator ? (
                <>
                  <span className="font-medium">{r.operator.name}</span>
                  {r.operator.phone && <div className="text-xs text-gray-500">{r.operator.phone}</div>}
                </>
              ) : <span className="text-gray-400">Not assigned</span>}
            </InfoRow>
            {r.remarks && (
              <InfoRow icon={FileText} label="Remarks" className="sm:col-span-2">
                <span className="whitespace-pre-line">{r.remarks}</span>
              </InfoRow>
            )}
          </dl>
        </Card>

        {showBilling && (
          <Card title="Billing" actions={invoice && <StatusBadge status={invoice.status} />}>
            <dl className="space-y-2.5 text-sm">
              {calculated !== null && (
                <div className="flex justify-between"><dt className="text-gray-500">Amount</dt><dd className="tabular-nums text-gray-700">{formatRupees(calculated)}</dd></div>
              )}
              {discount !== 0 && (
                <div className="flex justify-between"><dt className="text-gray-500">{discount > 0 ? 'Discount' : 'Extra'}</dt><dd className="tabular-nums text-gray-700">{discount > 0 ? '− ' : '+ '}{formatRupees(Math.abs(discount))}</dd></div>
              )}
              <div className="flex justify-between"><dt className="text-gray-500">Actual amount</dt><dd className="tabular-nums text-gray-700">{formatRupees(actual ?? 0)}</dd></div>
              {freight > 0 && <div className="flex justify-between"><dt className="text-gray-500">Freight</dt><dd className="tabular-nums text-gray-700">+ {formatRupees(freight)}</dd></div>}
              {loading > 0 && <div className="flex justify-between"><dt className="text-gray-500">Loading</dt><dd className="tabular-nums text-gray-700">+ {formatRupees(loading)}</dd></div>}
              <div className="flex justify-between font-medium"><dt className="text-gray-700">Bill total</dt><dd className="tabular-nums text-gray-900">{formatRupees(billTotal)}</dd></div>
              {advanceAdjusted > 0 && <div className="flex justify-between"><dt className="text-gray-500">Advance</dt><dd className="tabular-nums text-green-700">− {formatRupees(advanceAdjusted)}</dd></div>}
              <div className="flex justify-between"><dt className="text-gray-500">Collected</dt><dd className="tabular-nums text-green-700">{formatRupees(collected)}</dd></div>
              <div className="flex items-baseline justify-between border-t border-gray-100 pt-2.5">
                <dt className="font-medium text-gray-700">Balance due</dt>
                <dd className={cn('text-lg font-bold tabular-nums', billTotal - advanceAdjusted - collected > 0 ? 'text-amber-700' : 'text-green-700')}>{formatRupees(billTotal - advanceAdjusted - collected)}</dd>
              </div>
            </dl>

            {invoice ? (
              <div className="mt-4 space-y-2 border-t border-gray-100 pt-4 text-sm">
                <p className="text-xs text-gray-400">{invoice.invoice_number}</p>
                <div className="grid grid-cols-2 gap-2">
                  <a href={standardInvoiceUrl} target="_blank" rel="noopener noreferrer"
                    className="flex flex-col items-center rounded-lg border border-gray-200 bg-gray-50 px-2 py-2 text-center text-gray-700 hover:bg-gray-100">
                    <span className="flex items-center gap-1 text-xs font-semibold">Standard Rate <ExternalLink className="h-3 w-3" /></span>
                    <span className="font-semibold tabular-nums">{formatRupees(calculated ?? 0)}</span>
                  </a>
                  <a href={invoiceUrl} target="_blank" rel="noopener noreferrer"
                    className="flex flex-col items-center rounded-lg border border-primary-200 bg-primary-50 px-2 py-2 text-center text-primary-700 hover:bg-primary-100">
                    <span className="flex items-center gap-1 text-xs font-semibold">Final Amount <ExternalLink className="h-3 w-3" /></span>
                    <span className="font-semibold tabular-nums">{formatRupees(billTotal)}</span>
                  </a>
                </div>
                {payments.map((a) => (
                  <div key={a.id} className="flex justify-between text-xs text-gray-500">
                    <span>{a.payment.receipt_number} · {a.payment.payment_method}{a.payment.reference_number ? ` · ${a.payment.reference_number}` : ''}</span>
                    <span className="tabular-nums">{formatRupees(a.allocated_amount)}</span>
                  </div>
                ))}
              </div>
            ) : (
              <p className="mt-4 border-t border-gray-100 pt-4 text-xs text-gray-400">No invoice: nothing was charged for this return.</p>
            )}
          </Card>
        )}
      </div>

      {/* Line items */}
      <Card title={`Items Returned (${details.length})`} bodyClassName="p-0">
        <div className="overflow-x-auto">
          <table className="scroll-table w-full text-sm">
            <thead className="border-b border-gray-100 bg-gray-50/60">
              <tr className="text-xs font-semibold uppercase tracking-wide text-gray-500">
                <th className="px-5 py-3 text-left">Product</th>
                <th className="px-3 py-3 text-left whitespace-nowrap">From Dispatch</th>
                <th className="px-3 py-3 text-right">Qty</th>
                <th className="px-3 py-3 text-left">Condition</th>
                <th className="px-3 py-3 text-right whitespace-nowrap">Days on Site</th>
                <th className="px-3 py-3 text-right whitespace-nowrap">Final Amount</th>
                <th className="px-5 py-3 text-left">Remarks</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {details.length === 0 && (
                <tr><td colSpan={7} className="px-5 py-10 text-center text-sm text-gray-400">No items</td></tr>
              )}
              {details.map((d) => {
                const dispatch = d.dispatch_detail?.dispatch
                const days = rentalDays(dispatch?.dispatch_date, r.return_date)
                return (
                  <tr key={d.id} className="hover:bg-gray-50/50">
                    <td className="px-5 py-3">
                      <div className="font-medium text-gray-900">{d.product?.name}</div>
                      <div className="text-xs text-gray-400">{d.product?.code}</div>
                    </td>
                    <td className="px-3 py-3 whitespace-nowrap">
                      {dispatch ? (
                        <>
                          <Link to={`/dispatches/${dispatch.id}`} className="font-medium text-primary-600 hover:underline">{dispatch.dispatch_number}</Link>
                          <div className="text-xs text-gray-400">{formatDate(dispatch.dispatch_date)}</div>
                        </>
                      ) : <span className="text-gray-300">—</span>}
                    </td>
                    <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                      <span className="font-medium text-gray-900">{formatNumber(d.quantity_returned)}</span>{' '}
                      <span className="text-gray-400">{d.product?.unit_of_measure}</span>
                    </td>
                    <td className="px-3 py-3"><ConditionBadge condition={d.condition} /></td>
                    <td className="px-3 py-3 text-right tabular-nums text-gray-700">{days ?? '—'}</td>
                    <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                      {d.final_amount !== null && d.final_amount !== undefined
                        ? <span className="font-medium text-gray-900">{formatRupees(d.final_amount)}</span>
                        : <span className="text-gray-300">—</span>}
                    </td>
                    <td className="px-5 py-3 text-gray-600">{d.remarks || <span className="text-gray-300">—</span>}</td>
                  </tr>
                )
              })}
            </tbody>
            {details.length > 0 && (
              <tfoot className="border-t border-gray-200 bg-gray-50/60">
                <tr>
                  <td colSpan={2} className="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Total</td>
                  <td className="px-3 py-3 text-right font-semibold tabular-nums text-gray-900">{formatNumber(totalQuantity)}</td>
                  <td colSpan={2} />
                  <td className="px-3 py-3 text-right font-semibold tabular-nums text-gray-900">
                    {details.some((d) => d.final_amount !== null && d.final_amount !== undefined)
                      ? formatRupees(details.reduce((sum, d) => sum + Number(d.final_amount ?? 0), 0))
                      : '—'}
                  </td>
                  <td />
                </tr>
              </tfoot>
            )}
          </table>
        </div>
      </Card>

      <Modal
        isOpen={confirming === 'post'}
        onClose={() => { setConfirming(null); actionMutation.reset() }}
        title="Post this return?"
        confirmLabel="Post Return"
        onConfirm={() => actionMutation.mutate('post')}
        loading={actionMutation.isPending}
      >
        <div className="space-y-3 text-sm text-gray-600">
          <p>Posting will:</p>
          <ul className="list-disc space-y-1 pl-5">
            <li>Move <span className="font-medium text-gray-900">{formatNumber(totalQuantity)} items</span> from {r.project?.name} back to {r.warehouse_location?.name}</li>
            <li>Stop the rental for these items on <span className="font-medium text-gray-900">{formatDate(r.return_date)}</span></li>
          </ul>
          {actionMutation.error && <p className="rounded-lg bg-red-50 px-3 py-2 text-red-700 ring-1 ring-red-200">{apiErrorMessage(actionMutation.error)}</p>}
        </div>
      </Modal>

      <Modal
        isOpen={confirming === 'verify'}
        onClose={() => { setConfirming(null); actionMutation.reset() }}
        title="Verify this return?"
        confirmLabel="Verify"
        onConfirm={() => actionMutation.mutate('verify')}
        loading={actionMutation.isPending}
      >
        <p className="text-sm text-gray-600">
          Confirm that <span className="font-medium text-gray-900">{r.return_number}</span> — {formatNumber(totalQuantity)} items back to {r.warehouse_location?.name} — has been checked.
          It will be marked verified in your name. Editing the return later clears the verification.
        </p>
        {actionMutation.error && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">{apiErrorMessage(actionMutation.error)}</p>}
      </Modal>

      <Modal
        isOpen={confirming === 'unverify'}
        onClose={() => { setConfirming(null); actionMutation.reset() }}
        title="Revoke verification?"
        confirmLabel="Revoke Verification"
        confirmVariant="danger"
        onConfirm={() => actionMutation.mutate('unverify')}
        loading={actionMutation.isPending}
      >
        <p className="text-sm text-gray-600">
          <span className="font-medium text-gray-900">{r.return_number}</span> will go back to Posted
          {r.verified_by?.name && <> and the verification by {r.verified_by.name} will be removed</>}.
          Stock, rental and billing are not affected. It can be verified again afterwards.
        </p>
        {actionMutation.error && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">{apiErrorMessage(actionMutation.error)}</p>}
      </Modal>

      <Modal
        isOpen={confirming === 'cancel'}
        onClose={() => { setConfirming(null); actionMutation.reset() }}
        title="Cancel this return?"
        confirmLabel="Cancel Return"
        confirmVariant="danger"
        onConfirm={() => actionMutation.mutate('cancel')}
        loading={actionMutation.isPending}
      >
        <p className="text-sm text-gray-600">
          <span className="font-medium text-gray-900">{r.return_number}</span> will be cancelled. The items stay at {r.project?.name} and the rental keeps running.
        </p>
        {actionMutation.error && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">{apiErrorMessage(actionMutation.error)}</p>}
      </Modal>
    </div>
  )
}
