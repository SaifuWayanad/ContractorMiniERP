import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ShieldCheck, ShieldOff } from 'lucide-react'
import { post } from '../../services/apiClient'
import Modal from '../../components/Modal/Modal'
import { useAuth } from '../../contexts/AuthContext'
import { canVerify } from '../../utils/access'
import { apiErrorMessage, formatDateTime, formatRupees } from '../../utils/format'

/**
 * Verify / revoke button for one posted receipt, with its confirmation. Used in every receipts
 * list. Clicks are kept inside so a clickable row underneath does not also fire.
 */
export default function ReceiptVerification({ receipt }) {
  const qc = useQueryClient()
  const { user } = useAuth()
  const [confirming, setConfirming] = useState(false)
  const isVerified = !!receipt.is_verified
  const action = isVerified ? 'unverify' : 'verify'

  const mutation = useMutation({
    mutationFn: () => post(`/payments/${receipt.id}/${action}`),
    onSuccess: () => {
      setConfirming(false)
      ;['payments', 'customer', 'project'].forEach((key) => qc.invalidateQueries({ queryKey: [key] }))
    },
  })

  if (receipt.status !== 'POSTED' || !canVerify(user)) return null

  const close = () => { setConfirming(false); mutation.reset() }
  const verifiedBy = receipt.verified_by?.name

  return (
    <span onClick={(e) => e.stopPropagation()}>
      {isVerified ? (
        <button type="button" onClick={() => setConfirming(true)}
          title={[verifiedBy && `Verified by ${verifiedBy}`, receipt.verified_at && formatDateTime(receipt.verified_at)].filter(Boolean).join(' · ')}
          className="inline-flex items-center gap-1 whitespace-nowrap rounded-md border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-600 hover:border-red-300 hover:bg-red-50 hover:text-red-600">
          <ShieldOff className="h-3.5 w-3.5" /> Revoke
        </button>
      ) : (
        <button type="button" onClick={() => setConfirming(true)}
          className="inline-flex items-center gap-1 whitespace-nowrap rounded-md bg-green-600 px-2 py-1 text-xs font-semibold text-white hover:bg-green-700">
          <ShieldCheck className="h-3.5 w-3.5" /> Verify
        </button>
      )}

      <Modal
        isOpen={confirming}
        onClose={close}
        title={isVerified ? 'Revoke verification?' : 'Verify this receipt?'}
        confirmLabel={isVerified ? 'Revoke Verification' : 'Verify'}
        confirmVariant={isVerified ? 'danger' : 'default'}
        onConfirm={() => mutation.mutate()}
        loading={mutation.isPending}
      >
        <p className="text-sm text-gray-600">
          {isVerified ? (
            <>
              <span className="font-medium text-gray-900">{receipt.receipt_number}</span> will go back to Posted
              {verifiedBy && <> and the verification by {verifiedBy} will be removed</>}.
              The amount and what it was applied to are not affected. It can be verified again afterwards.
            </>
          ) : (
            <>
              Confirm that <span className="font-medium text-gray-900">{receipt.receipt_number}</span> — {formatRupees(receipt.amount)}
              {receipt.customer?.name && <> from {receipt.customer.name}</>} — has been received and checked.
              It will be marked verified in your name.
            </>
          )}
        </p>
        {mutation.error && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">{apiErrorMessage(mutation.error)}</p>}
      </Modal>
    </span>
  )
}
