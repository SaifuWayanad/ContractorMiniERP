import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import {
  AlertTriangle, Ban, Building2, CalendarDays, CheckCircle2, ChevronRight, FileText, Lock,
  MapPin, Pencil, ShieldCheck, ShieldOff, Wallet, Truck, User, UserRound, Warehouse,
} from 'lucide-react'
import { get, post } from '../../services/apiClient'
import StatusBadge from '../../components/StatusBadge/StatusBadge'
import Modal from '../../components/Modal/Modal'
import { Card, InfoRow } from '../../components/DetailCard/DetailCard'
import { apiErrorMessage, formatDate, formatDateTime, formatNumber, formatRupees } from '../../utils/format'
import { verifiedStatus } from '../../utils/verification'
import { canVerify as userCanVerify } from '../../utils/access'
import { useAuth } from '../../contexts/AuthContext'

/** Same formula as RentalCalculationService (INCLUSIVE day count). */
const estimateLine = (detail, fromDate) => {
  if (!detail.expected_return_date || !fromDate) return null
  const days = Math.round((new Date(detail.expected_return_date.slice(0, 10)) - new Date(fromDate.slice(0, 10))) / 86400000) + 1
  if (days < 1) return null
  const minDays = Number(detail.minimum_rental_days_snapshot)
  const minAmount = Number(detail.minimum_rental_amount_snapshot)
  const perDay = Number(detail.addon_amount_per_day_snapshot)
  const unitAmount = days <= minDays ? minAmount : minAmount + (days - minDays) * perDay
  return { days, amount: unitAmount * Number(detail.quantity) }
}

export default function DispatchDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [confirming, setConfirming] = useState(null)
  const { user } = useAuth()

  const { data, isLoading } = useQuery({
    queryKey: ['dispatch', id],
    queryFn: () => get(`/dispatches/${id}`),
  })

  const dispatch = data?.data ?? data
  const operatorName = dispatch?.operator_name ?? dispatch?.operator?.name
  const operatorPhone = dispatch?.operator_phone ?? dispatch?.operator?.phone

  const actionMutation = useMutation({
    mutationFn: (action) => post(`/dispatches/${id}/${action}`),
    onSuccess: () => {
      setConfirming(null)
      qc.invalidateQueries({ queryKey: ['dispatch', id] })
      qc.invalidateQueries({ queryKey: ['dispatches'] })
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
  if (!dispatch) return <p className="text-gray-500">Dispatch not found.</p>

  const details = dispatch.dispatch_details ?? []
  const isPosted = dispatch.status === 'POSTED'
  const isCancelled = dispatch.status === 'CANCELLED'
  // Older dispatches created under the approval workflow may still be unposted.
  const needsPosting = !isPosted && !isCancelled
  const canChange = !isCancelled && !dispatch.lock_reason
  const isVerified = isPosted && dispatch.is_verified
  const mayVerify = userCanVerify(user)
  const canVerify = mayVerify && isPosted && !dispatch.is_verified
  const canRevoke = mayVerify && isVerified
  const estimates = details.map((d) => estimateLine(d, dispatch.dispatch_date))
  const estimatedTotal = estimates.reduce((sum, e) => sum + (e?.amount ?? 0), 0)
  const hasAllEstimates = estimates.every(Boolean)
  const totalQuantity = details.reduce((sum, d) => sum + Number(d.quantity), 0)
  const minimumCharge = details.reduce((sum, d) => sum + Number(d.quantity) * Number(d.minimum_rental_amount_snapshot), 0)

  return (
    <div className="mx-auto max-w-6xl">
      <nav className="mb-4 flex items-center gap-1.5 text-sm text-gray-500">
        <Link to="/dispatches" className="hover:text-gray-900">Dispatches</Link>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{dispatch.dispatch_number}</span>
      </nav>

      {/* Header */}
      <div className="mb-6">
        <div>
          <div className="flex items-center gap-3">
            <h1 className="text-2xl font-bold tracking-tight text-gray-900">{dispatch.dispatch_number}</h1>
            <StatusBadge status={verifiedStatus(dispatch)} />
          </div>
          <p className="mt-1 text-sm text-gray-500">
            Dispatch to <span className="font-medium text-gray-700">{dispatch.project?.name}</span> for{' '}
            <span className="font-medium text-gray-700">{dispatch.customer?.name}</span> · {formatDate(dispatch.dispatch_date)}
          </p>
        </div>
      </div>


      {/* Status */}
      <Card className="mb-6" bodyClassName="px-5 py-4">
        {isCancelled ? (
          <div className="flex items-center gap-3 text-sm text-red-700">
            <Ban className="h-5 w-5" /> This dispatch was cancelled. Any stock it moved went back to {dispatch.source_location?.name} and its rental was removed.
          </div>
        ) : isPosted ? (
          <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
            <span className="flex items-center gap-2 font-medium text-green-700">
              <CheckCircle2 className="h-5 w-5" /> Dispatched to {dispatch.project?.name}
            </span>
            <span className="text-gray-500">
              Rental running since <span className="font-medium text-gray-700">{formatDate(dispatch.dispatch_date)}</span>
              {dispatch.posted_by?.name && <> · by {dispatch.posted_by.name}</>}
              {dispatch.posted_at && <> · {formatDateTime(dispatch.posted_at)}</>}
            </span>
            {isVerified && (
              <span className="flex items-center gap-1.5 font-medium text-green-700">
                <ShieldCheck className="h-4 w-4" /> Verified
                <span className="font-normal text-gray-500">
                  {dispatch.verified_by?.name && <>by {dispatch.verified_by.name}</>}
                  {dispatch.verified_at && <> · {formatDateTime(dispatch.verified_at)}</>}
                </span>
              </span>
            )}
            {dispatch.lock_reason && (
              <span className="flex items-center gap-1.5 text-xs text-amber-700"><Lock className="h-3.5 w-3.5" /> {dispatch.lock_reason}</span>
            )}
          </div>
        ) : (
          <div className="flex items-center gap-3 text-sm text-amber-700">
            <AlertTriangle className="h-5 w-5" /> Not dispatched yet. Stock leaves {dispatch.source_location?.name} and the rental starts once you post it.
          </div>
        )}
      </Card>

      <div className="mb-6 grid items-start gap-6 lg:grid-cols-3">
        {/* Customer & logistics */}
        <Card title="Details" className="lg:col-span-2">
          <dl className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
            <InfoRow icon={UserRound} label="Customer">
              {dispatch.customer ? <Link to={`/masters/customers/${dispatch.customer.id}`} className="font-medium text-primary-600 hover:underline">{dispatch.customer.name}</Link> : '—'}
            </InfoRow>
            <InfoRow icon={Building2} label="Project">
              {dispatch.project ? (
                <Link to={`/projects/${dispatch.project.id}`} className="font-medium text-primary-600 hover:underline">{dispatch.project.name}</Link>
              ) : '—'}
              {dispatch.project?.code && <span className="ml-1.5 text-xs text-gray-400">{dispatch.project.code}</span>}
              {dispatch.project?.site_address && <div className="mt-0.5 flex items-start gap-1 text-xs text-gray-500"><MapPin className="mt-0.5 h-3 w-3 flex-shrink-0" />{dispatch.project.site_address}</div>}
            </InfoRow>
            <InfoRow icon={Warehouse} label="Source Location">{dispatch.source_location?.name ?? '—'}</InfoRow>
            <InfoRow icon={CalendarDays} label="Dispatch Date">{formatDate(dispatch.dispatch_date)}</InfoRow>
            <InfoRow icon={Truck} label="Vehicle">
              {dispatch.vehicle_number ? <span className="font-medium">{dispatch.vehicle_number}</span> : <span className="text-gray-400">Not given</span>}
            </InfoRow>
            <InfoRow icon={User} label="Operator">
              {operatorName || operatorPhone ? (
                <>
                  {operatorName && <span className="font-medium">{operatorName}</span>}
                  {operatorPhone && <div className="text-xs text-gray-500"><a href={`tel:${operatorPhone}`} className="hover:underline">{operatorPhone}</a></div>}
                </>
              ) : <span className="text-gray-400">Not given</span>}
            </InfoRow>
            <InfoRow icon={Wallet} label="Advance Received">
              {dispatch.advance_payment ? (
                <>
                  <span className="font-medium text-gray-900">{formatRupees(dispatch.advance_payment.amount)}</span>
                  <div className="text-xs text-gray-500">
                    {dispatch.advance_payment.receipt_number} · {dispatch.advance_payment.payment_method}
                    {dispatch.advance_payment.reference_number && <> · {dispatch.advance_payment.reference_number}</>}
                  </div>
                  {Number(dispatch.advance_payment.allocated_amount) > 0 && (
                    <div className="text-xs text-green-700">{formatRupees(dispatch.advance_payment.allocated_amount)} adjusted on a bill</div>
                  )}
                </>
              ) : <span className="text-gray-400">None</span>}
            </InfoRow>
            {dispatch.remarks && <InfoRow icon={FileText} label="Remarks"><span className="whitespace-pre-line">{dispatch.remarks}</span></InfoRow>}
          </dl>
        </Card>

        <Card title="Rental Summary">
          <dl className="space-y-3 text-sm">
            <div className="flex justify-between"><dt className="text-gray-500">Lines</dt><dd className="font-medium text-gray-900">{details.length}</dd></div>
            <div className="flex justify-between"><dt className="text-gray-500">Total quantity</dt><dd className="font-medium tabular-nums text-gray-900">{formatNumber(totalQuantity)}</dd></div>
            <div className="flex justify-between"><dt className="text-gray-500">Minimum charge</dt><dd className="font-medium tabular-nums text-gray-900">{formatRupees(minimumCharge)}</dd></div>
            <div className="flex items-baseline justify-between border-t border-gray-100 pt-3">
              <dt className="text-gray-500">Estimated rental</dt>
              <dd className="text-lg font-bold tabular-nums text-gray-900">{estimatedTotal > 0 ? formatRupees(estimatedTotal) : '—'}</dd>
            </div>
          </dl>
          <p className="mt-3 text-xs text-gray-400">
            {hasAllEstimates ? 'Based on expected return dates, excl. tax. ' : 'Some lines have no expected return date. '}
            Final billing uses actual return dates.
          </p>
        </Card>
      </div>

      {/* Line items */}
      <Card title={`Line Items (${details.length})`} bodyClassName="p-0">
        <div className="overflow-x-auto">
          <table className="scroll-table w-full text-sm">
            <thead className="border-b border-gray-100 bg-gray-50/60">
              <tr className="text-xs font-semibold uppercase tracking-wide text-gray-500">
                <th className="px-5 py-3 text-left">Product</th>
                <th className="px-3 py-3 text-right">Qty</th>
                <th className="px-3 py-3 text-right whitespace-nowrap">Min Days</th>
                <th className="px-3 py-3 text-right whitespace-nowrap">Min Rate</th>
                <th className="px-3 py-3 text-right whitespace-nowrap">Per Day</th>
                <th className="px-3 py-3 text-left whitespace-nowrap">Exp. Return</th>
                <th className="px-5 py-3 text-right whitespace-nowrap">Est. Amount</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {details.length === 0 && (
                <tr><td colSpan={7} className="px-5 py-10 text-center text-sm text-gray-400">No line items</td></tr>
              )}
              {details.map((d, index) => {
                const estimate = estimates[index]
                return (
                  <tr key={d.id} className="hover:bg-gray-50/50">
                    <td className="px-5 py-3">
                      <div className="font-medium text-gray-900">{d.product?.name}</div>
                      <div className="text-xs text-gray-400">
                        {d.product?.code}
                        {d.pricing_scenario && <span className="ml-1.5 rounded bg-primary-50 px-1.5 py-0.5 font-medium text-primary-700">{d.pricing_scenario.name}</span>}
                      </div>
                    </td>
                    <td className="px-3 py-3 text-right tabular-nums whitespace-nowrap">
                      <span className="font-medium text-gray-900">{formatNumber(d.quantity)}</span>{' '}
                      <span className="text-gray-400">{d.unit_of_measure_snapshot}</span>
                    </td>
                    <td className="px-3 py-3 text-right tabular-nums text-gray-700">{formatNumber(d.minimum_rental_days_snapshot)}</td>
                    <td className="px-3 py-3 text-right tabular-nums text-gray-700">{formatRupees(d.minimum_rental_amount_snapshot)}</td>
                    <td className="px-3 py-3 text-right tabular-nums text-gray-700">{formatRupees(d.addon_amount_per_day_snapshot)}</td>
                    <td className="px-3 py-3 whitespace-nowrap text-gray-700">{d.expected_return_date ? formatDate(d.expected_return_date) : <span className="text-gray-300">—</span>}</td>
                    <td className="px-5 py-3 text-right tabular-nums">
                      {estimate ? (
                        <>
                          <div className="font-medium text-gray-900">{formatRupees(estimate.amount)}</div>
                          <div className="text-xs text-gray-400">{estimate.days} day{estimate.days === 1 ? '' : 's'}</div>
                        </>
                      ) : <span className="text-gray-300">—</span>}
                    </td>
                  </tr>
                )
              })}
            </tbody>
            {details.length > 0 && (
              <tfoot className="border-t border-gray-200 bg-gray-50/60">
                <tr>
                  <td className="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Total</td>
                  <td className="px-3 py-3 text-right font-semibold tabular-nums text-gray-900">{formatNumber(totalQuantity)}</td>
                  <td colSpan={4} />
                  <td className="px-5 py-3 text-right font-semibold tabular-nums text-gray-900">{estimatedTotal > 0 ? formatRupees(estimatedTotal) : '—'}</td>
                </tr>
              </tfoot>
            )}
          </table>
        </div>
      </Card>

      {actionMutation.error && !confirming && (
        <div className="mt-6 flex items-start gap-2 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700 ring-1 ring-red-200">
          <AlertTriangle className="mt-0.5 h-4 w-4 flex-shrink-0" /> {apiErrorMessage(actionMutation.error)}
        </div>
      )}

      {/* Actions */}
      {(canChange || needsPosting || canVerify || canRevoke) && (
        <div className="mt-6 flex flex-wrap items-center justify-end gap-2 rounded-xl bg-white px-5 py-4 shadow-sm ring-1 ring-gray-200">
          {canChange && (
            <button type="button" onClick={() => setConfirming('cancel')} disabled={actionMutation.isPending}
              className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:border-red-300 hover:bg-red-50 hover:text-red-600 disabled:opacity-60">
              <Ban className="h-4 w-4" /> Cancel Dispatch
            </button>
          )}
          {canChange && (
            <button type="button" onClick={() => navigate(`/dispatches/${id}/edit`)}
              className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
              <Pencil className="h-4 w-4" /> Edit
            </button>
          )}
          {needsPosting && (
            <button type="button" onClick={() => setConfirming('post')} disabled={actionMutation.isPending}
              className="flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-green-700 disabled:opacity-60">
              <CheckCircle2 className="h-4 w-4" /> Post Dispatch
            </button>
          )}
          {canRevoke && (
            <button type="button" onClick={() => setConfirming('unverify')} disabled={actionMutation.isPending}
              className="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:border-red-300 hover:bg-red-50 hover:text-red-600 disabled:opacity-60">
              <ShieldOff className="h-4 w-4" /> Revoke Verification
            </button>
          )}
          {canVerify && (
            <button type="button" onClick={() => setConfirming('verify')} disabled={actionMutation.isPending}
              className="flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-green-700 disabled:opacity-60">
              <ShieldCheck className="h-4 w-4" /> Verify
            </button>
          )}
        </div>
      )}

      <Modal
        isOpen={confirming === 'post'}
        onClose={() => { setConfirming(null); actionMutation.reset() }}
        title="Post this dispatch?"
        confirmLabel="Post Dispatch"
        onConfirm={() => actionMutation.mutate('post')}
        loading={actionMutation.isPending}
      >
        <div className="space-y-3 text-sm text-gray-600">
          <p>Posting will:</p>
          <ul className="list-disc space-y-1 pl-5">
            <li>Move <span className="font-medium text-gray-900">{formatNumber(totalQuantity)} items</span> from {dispatch.source_location?.name} to {dispatch.project?.name}</li>
            <li>Start rental charges from <span className="font-medium text-gray-900">{formatDate(dispatch.dispatch_date)}</span></li>
          </ul>
          {actionMutation.error && <p className="rounded-lg bg-red-50 px-3 py-2 text-red-700 ring-1 ring-red-200">{apiErrorMessage(actionMutation.error)}</p>}
        </div>
      </Modal>

      <Modal
        isOpen={confirming === 'verify'}
        onClose={() => { setConfirming(null); actionMutation.reset() }}
        title="Verify this dispatch?"
        confirmLabel="Verify"
        onConfirm={() => actionMutation.mutate('verify')}
        loading={actionMutation.isPending}
      >
        <p className="text-sm text-gray-600">
          Confirm that <span className="font-medium text-gray-900">{dispatch.dispatch_number}</span> — {formatNumber(totalQuantity)} items to {dispatch.project?.name} — has been checked.
          It will be marked verified in your name. Editing the dispatch later clears the verification.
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
          <span className="font-medium text-gray-900">{dispatch.dispatch_number}</span> will go back to Posted
          {dispatch.verified_by && <> and the verification by {dispatch.verified_by.name ?? 'the verifier'} will be removed</>}.
          Stock and rental charges are not affected. It can be verified again afterwards.
        </p>
        {actionMutation.error && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">{apiErrorMessage(actionMutation.error)}</p>}
      </Modal>

      <Modal
        isOpen={confirming === 'cancel'}
        onClose={() => { setConfirming(null); actionMutation.reset() }}
        title="Cancel this dispatch?"
        confirmLabel="Cancel Dispatch"
        confirmVariant="danger"
        onConfirm={() => actionMutation.mutate('cancel')}
        loading={actionMutation.isPending}
      >
        <p className="text-sm text-gray-600">
          <span className="font-medium text-gray-900">{dispatch.dispatch_number}</span> will be cancelled.
          {isPosted && <> Its {formatNumber(totalQuantity)} items go back to {dispatch.source_location?.name} and the rental is removed.</>}
        </p>
        {actionMutation.error && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">{apiErrorMessage(actionMutation.error)}</p>}
      </Modal>
    </div>
  )
}
