import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { get, post } from '../../services/apiClient'
import Modal from '../../components/Modal/Modal'
import FormField, { baseInput } from '../../components/Form/FormField'
import CustomSelect from '../../components/Form/CustomSelect'
import { apiErrorMessage, formatRupees } from '../../utils/format'

const METHODS = [
  { value: 'CASH', label: 'Cash' },
  { value: 'UPI', label: 'UPI' },
  { value: 'BANK', label: 'Bank transfer' },
  { value: 'CHEQUE', label: 'Cheque' },
  { value: 'OTHER', label: 'Other' },
]

// Selects match :read-only in browsers, so drop FormField's read-only styling for them.
const selectInput = `${baseInput.split(' ').filter((c) => !c.startsWith('read-only:')).join(' ')} bg-white`

const today = () => new Date().toLocaleDateString('en-CA')
const blank = (projectId) => ({ project_id: projectId ? String(projectId) : '', payment_date: today(), payment_method: 'CASH', reference_number: '', amount: '', notes: '' })

/**
 * Records a customer receipt, optionally for one project. The server posts it and clears the
 * oldest unpaid invoices first (only that project's, if one is chosen); anything left over is
 * kept as an advance. Pass `customer` (and `project`) to fix them; without `customer` the user
 * picks the customer, and then optionally one of its projects.
 */
export default function ReceiptModal({ isOpen, onClose, customer = null, project = null, projects = null }) {
  const qc = useQueryClient()
  const [form, setForm] = useState(() => blank(project?.id))
  const [pickedCustomerId, setPickedCustomerId] = useState('')
  const [error, setError] = useState('')

  useEffect(() => {
    if (isOpen) { setForm(blank(project?.id)); setPickedCustomerId(''); setError('') }
  }, [isOpen, project?.id])

  const { data: customersData } = useQuery({
    queryKey: ['customers-all'],
    queryFn: () => get('/customers', { per_page: 500 }),
    enabled: isOpen && !customer,
  })
  const customerOptions = (customersData?.data ?? []).map((c) => ({ value: c.id, label: c.code ? `${c.name} · ${c.code}` : c.name }))
  const pickedCustomer = (customersData?.data ?? []).find((c) => String(c.id) === pickedCustomerId)
  const activeCustomer = customer ?? pickedCustomer ?? null
  const customerId = activeCustomer?.id

  const { data: projectsData } = useQuery({
    queryKey: ['projects-all', String(customerId)],
    queryFn: () => get('/projects', { customer_id: customerId, per_page: 500 }),
    enabled: isOpen && !!customerId && !project && !projects,
  })
  const projectChoices = projects ?? projectsData?.data ?? []

  const { data: invoicesData } = useQuery({
    queryKey: ['invoices', 'receipt', customerId],
    queryFn: () => get('/invoices', { customer_id: customerId, per_page: 500 }),
    enabled: isOpen && !!customerId,
  })
  const unpaid = (invoicesData?.data ?? []).filter((i) => ['POSTED', 'PART_PAID'].includes(i.status))
  const dueOn = (list) => list.reduce((sum, i) => sum + Number(i.grand_total) - Number(i.amount_paid), 0)
  const totalOutstanding = dueOn(unpaid)
  const outstanding = form.project_id ? dueOn(unpaid.filter((i) => String(i.project_id) === form.project_id)) : totalOutstanding

  const setField = (field, value) => setForm((f) => ({ ...f, [field]: value }))
  const amount = Number(form.amount) || 0
  const advance = Math.max(0, amount - outstanding)

  const mutation = useMutation({
    mutationFn: (payload) => post('/payments', payload),
    onSuccess: () => {
      ['payments', 'invoices', 'customer', 'report', 'returns', 'project'].forEach((key) => qc.invalidateQueries({ queryKey: [key] }))
      onClose()
    },
  })

  const pickCustomer = (id) => { setPickedCustomerId(String(id ?? '')); setField('project_id', '') }

  const submit = () => {
    if (!customerId) return setError('Choose the customer.')
    if (amount <= 0) return setError('Enter the amount received.')
    if (!form.payment_date) return setError('Enter the receipt date.')
    setError('')
    mutation.mutate({ ...form, customer_id: customerId, project_id: form.project_id || undefined, amount })
  }

  return (
    <Modal isOpen={isOpen} onClose={onClose}
      title={customer ? `Add Receipt — ${project ? `${project.name} · ` : ''}${customer.name}` : 'Add Receipt'}
      onConfirm={submit} confirmLabel="Save Receipt" loading={mutation.isPending}>
      <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); submit() }}>
        {!customer && (
          <CustomSelect label="Customer" name="receipt_customer" required options={customerOptions} placeholder="Select customer…"
            register={() => ({})} setValue={(_, v) => pickCustomer(v)} watch={() => pickedCustomerId} />
        )}
        {!project && projectChoices.length > 0 && (
          <FormField label="Project" name="project_id">
            <select id="project_id" value={form.project_id} onChange={(e) => setField('project_id', e.target.value)} className={selectInput}>
              <option value="">All projects (oldest invoices first)</option>
              {projectChoices.map((p) => <option key={p.id} value={p.id}>{p.name}{p.code ? ` · ${p.code}` : ''}</option>)}
            </select>
          </FormField>
        )}
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FormField label="Amount Received" name="amount" type="number" required min="0" step="0.01" autoFocus
            value={form.amount} onChange={(e) => setField('amount', e.target.value)} placeholder="0" />
          <FormField label="Date" name="payment_date" type="date" required
            value={form.payment_date} onChange={(e) => setField('payment_date', e.target.value)} />
          <FormField label="Method" name="payment_method" required>
            <select id="payment_method" value={form.payment_method} onChange={(e) => setField('payment_method', e.target.value)} className={selectInput}>
              {METHODS.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}
            </select>
          </FormField>
          <FormField label="Reference" name="reference_number" placeholder="UTR / cheque no."
            value={form.reference_number} onChange={(e) => setField('reference_number', e.target.value)} />
        </div>
        <FormField label="Notes" name="notes" type="textarea" value={form.notes} onChange={(e) => setField('notes', e.target.value)} />

        {customerId && <dl className="space-y-1.5 rounded-lg bg-gray-50 px-4 py-3 text-sm">
          {form.project_id && (
            <div className="flex items-center justify-between">
              <dt className="text-gray-500">Outstanding on this project</dt>
              <dd className="tabular-nums font-medium text-gray-900">{formatRupees(outstanding)}</dd>
            </div>
          )}
          <div className="flex items-center justify-between">
            <dt className="text-gray-500">Total outstanding{form.project_id ? ' (all projects)' : ''}</dt>
            <dd className="tabular-nums font-medium text-gray-900">{formatRupees(totalOutstanding)}</dd>
          </div>
        </dl>}
        {customerId && advance > 0 && (
          <p className="text-xs text-gray-500">{formatRupees(advance)} more than what is due — it will be kept as an advance.</p>
        )}
        {(error || mutation.error) && <p className="text-sm text-red-600">{error || apiErrorMessage(mutation.error)}</p>}
      </form>
    </Modal>
  )
}
