import { useState, useEffect } from 'react'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { zodResolver } from '@hookform/resolvers/zod'
import { ChevronRight, Save } from 'lucide-react'
import { get, post, put } from '../../services/apiClient'
import FormField from '../../components/Form/FormField'
import CustomSelect from '../../components/Form/CustomSelect'
import { apiErrorMessage, formatDate, formatNumber, formatRupees } from '../../utils/format'

const schema = z.object({
  customer_id: z.string().min(1, 'Required'),
  project_id: z.string().min(1, 'Required'),
  damage_date: z.string().min(1, 'Required'),
  warehouse_location_id: z.string().min(1, 'Required'),
  remarks: z.string().optional(),
})

const DISPOSITIONS = [
  { value: 'REPAIR', label: 'Repair' },
  { value: 'RETURN_TO_AVAILABLE', label: 'Return to stock' },
  { value: 'WRITE_OFF', label: 'Write off' },
]

const PAYMENT_METHODS = [
  { value: 'CASH', label: 'Cash' },
  { value: 'UPI', label: 'UPI' },
  { value: 'BANK', label: 'Bank transfer' },
  { value: 'CHEQUE', label: 'Cheque' },
  { value: 'OTHER', label: 'Other' },
]

const inputClass = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm tabular-nums focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500'
const cellInput = 'w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:bg-gray-50 disabled:text-gray-400'
const round2 = (n) => Math.round(n * 100) / 100

export default function DamageFormPage() {
  const navigate = useNavigate()
  const { id } = useParams()
  const isEdit = !!id
  const [searchParams] = useSearchParams()
  const qc = useQueryClient()
  const [lines, setLines] = useState([])
  const [lineError, setLineError] = useState('')
  const [received, setReceived] = useState('')
  const [paymentMethod, setPaymentMethod] = useState('CASH')
  const [paymentReference, setPaymentReference] = useState('')

  const { register, handleSubmit, setValue, watch, reset, formState: { errors } } = useForm({
    resolver: zodResolver(schema),
    defaultValues: {
      damage_date: new Date().toISOString().slice(0, 10),
      customer_id: searchParams.get('customer_id') ?? '',
      project_id: searchParams.get('project_id') ?? '',
    },
  })

  // Editing: load the saved damage and fill the form from it.
  const { data: existing, isLoading: loadingExisting } = useQuery({
    queryKey: ['damage', id],
    queryFn: () => get(`/damages/${id}`),
    enabled: isEdit,
  })
  useEffect(() => {
    if (!existing) return
    const str = (v) => (v === null || v === undefined ? '' : String(v))
    reset({
      customer_id: str(existing.customer_id),
      project_id: str(existing.project_id),
      damage_date: str(existing.damage_date).slice(0, 10),
      warehouse_location_id: str(existing.warehouse_location_id),
      remarks: str(existing.remarks),
    })
    const payment = existing.invoice?.payment_allocations?.[0]?.payment
    setReceived(existing.invoice && Number(existing.invoice.amount_paid) > 0 ? String(Number(existing.invoice.amount_paid)) : '')
    if (payment) {
      setPaymentMethod(payment.payment_method)
      setPaymentReference(payment.reference_number ?? '')
    }
  }, [existing, reset])

  const customerId = watch('customer_id')
  const projectId = watch('project_id')
  const damageDate = watch('damage_date')

  const { data: customersData } = useQuery({ queryKey: ['customers-all'], queryFn: () => get('/customers', { per_page: 500 }) })
  const { data: projectsData } = useQuery({ queryKey: ['projects-all', customerId], queryFn: () => get('/projects', { per_page: 500, customer_id: customerId }), enabled: !!customerId })
  const { data: locationsData } = useQuery({ queryKey: ['locations-all'], queryFn: () => get('/locations', { per_page: 200 }) })
  const { data: dispatchDetailsData } = useQuery({
    queryKey: ['dispatch-details-open', projectId, 'damage', isEdit ? id : null],
    // When editing, this damage's own items count as still at the site.
    queryFn: () => get('/dispatch-details', { project_id: projectId, exclude_damage_id: isEdit ? id : undefined }),
    enabled: !!projectId && (!isEdit || !!existing),
  })

  useEffect(() => {
    const saved = Object.fromEntries((existing?.damage_details ?? []).map((d) => [d.source_dispatch_detail_id, d]))
    setLines((dispatchDetailsData?.data ?? []).map((d) => ({
      dispatch_detail_id: d.id,
      product_id: d.product_id,
      product_name: d.product?.name ?? '',
      unit: d.product?.unit_of_measure ?? '',
      dispatch_ref: `${d.dispatch_number} · ${formatDate(d.dispatch_date)}`,
      dispatched_qty: d.dispatched_quantity ?? 0,
      returned_qty: d.returned_quantity ?? 0,
      max_qty: d.available_quantity,
      quantity: String(d.available_quantity),
      damage_amount: '',
      disposition: 'REPAIR',
      remarks: '',
      selected: false,
      ...(saved[d.id] ? {
        quantity: String(Number(saved[d.id].quantity)),
        damage_amount: String(Number(saved[d.id].damage_amount)),
        disposition: saved[d.id].disposition,
        remarks: saved[d.id].damage_description ?? '',
        selected: true,
      } : {}),
    })))
  }, [dispatchDetailsData, existing])

  const updateLine = (i, field, value) => setLines((prev) => prev.map((l, idx) => (idx === i ? { ...l, [field]: value } : l)))
  const toggleLine = (i) => setLines((prev) => prev.map((l, idx) => (idx === i
    ? { ...l, selected: !l.selected, quantity: !l.selected && !Number(l.quantity) ? String(l.max_qty) : l.quantity }
    : l)))
  // Typing a quantity or a damage amount ticks the row.
  const changeQty = (i, value) => setLines((prev) => prev.map((l, idx) => (idx === i ? { ...l, quantity: value, selected: Number(value) > 0 } : l)))
  const changeAmount = (i, value) => setLines((prev) => prev.map((l, idx) => (idx === i ? { ...l, damage_amount: value, selected: Number(l.quantity) > 0 } : l)))

  const selectedLines = lines.filter((l) => l.selected && Number(l.quantity) > 0)
  // Rental is priced for every row with a valid quantity, so each row shows what it costs.
  const pricedLines = lines.filter((l) => Number(l.quantity) > 0 && Number(l.quantity) <= Number(l.max_qty))
  const quoteLines = pricedLines.map((l) => ({ dispatch_detail_id: l.dispatch_detail_id, quantity: l.quantity }))
  const quoteReady = !!projectId && !!damageDate && quoteLines.length > 0
  const { data: quote, isFetching: quoting } = useQuery({
    queryKey: ['damage-quote', projectId, damageDate, quoteLines, isEdit ? id : null],
    queryFn: () => post('/damages/quote', { project_id: projectId, damage_date: damageDate, details: quoteLines, exclude_damage_id: isEdit ? id : undefined }),
    enabled: quoteReady,
    placeholderData: keepPreviousData,
  })
  const lineQuote = (line) => {
    const index = pricedLines.indexOf(line)
    return quoteReady && index >= 0 ? quote?.lines?.[index] ?? null : null
  }
  const rentalFor = (line) => lineQuote(line)?.total_amount ?? null
  const daysLabel = (line) => [...new Set((lineQuote(line)?.pieces ?? []).map((p) => p.days))].join(' / ')

  const rentalTotal = round2(selectedLines.reduce((sum, l) => sum + Number(rentalFor(l) ?? 0), 0))
  const damageTotal = round2(selectedLines.reduce((sum, l) => sum + Number(l.damage_amount || 0), 0))
  const total = round2(rentalTotal + damageTotal)
  const collectedValue = Number(received || 0)
  const balanceDue = round2(total - collectedValue)

  const customers = (customersData?.data ?? []).map((c) => ({ value: c.id, label: c.name }))
  const projects = (projectsData?.data ?? []).map((p) => ({ value: p.id, label: p.name }))
  const locations = (locationsData?.data ?? []).map((l) => ({ value: l.id, label: l.name }))

  const mutation = useMutation({
    mutationFn: (payload) => (isEdit ? put(`/damages/${id}`, payload) : post('/damages', payload)),
    onSuccess: (saved) => {
      qc.invalidateQueries({ queryKey: ['damages'] })
      qc.invalidateQueries({ queryKey: ['damage'] })
      qc.invalidateQueries({ queryKey: ['invoice'] })
      qc.invalidateQueries({ queryKey: ['dispatch-details-open'] })
      qc.invalidateQueries({ queryKey: ['dispatch'] })
      navigate(saved?.id ? `/damages/${saved.id}` : isEdit ? `/damages/${id}` : '/damages')
    },
  })

  const onSubmit = handleSubmit((header) => {
    if (selectedLines.length === 0) { setLineError('Select at least one damaged item'); return }
    const over = selectedLines.find((l) => Number(l.quantity) > Number(l.max_qty))
    if (over) { setLineError(`${over.product_name} (${over.dispatch_ref}): only ${over.max_qty} at the site`); return }
    const missing = selectedLines.find((l) => l.damage_amount === '')
    if (missing) { setLineError(`Enter the damage amount for ${missing.product_name} (0 if there is no charge)`); return }
    if (collectedValue > total) { setLineError('Received amount cannot be more than the total'); return }
    setLineError('')
    mutation.mutate({
      ...header,
      amount_collected: collectedValue,
      payment_method: paymentMethod,
      payment_reference: paymentReference || undefined,
      details: selectedLines.map((l) => ({
        source_dispatch_detail_id: l.dispatch_detail_id,
        product_id: l.product_id,
        quantity: l.quantity,
        damage_amount: Number(l.damage_amount || 0),
        disposition: l.disposition,
        damage_description: l.remarks || undefined,
      })),
    })
  })

  if (isEdit && loadingExisting) return <div className="h-64 animate-pulse rounded-xl bg-gray-100" />
  if (isEdit && existing?.lock_reason) {
    return (
      <div className="rounded-xl bg-amber-50 p-6 text-sm text-amber-800 ring-1 ring-amber-200">
        <p className="font-medium">{existing.damage_number} can no longer be edited</p>
        <p className="mt-1">{existing.lock_reason}</p>
        <Link to={`/damages/${id}`} className="mt-3 inline-block font-medium text-primary-600 hover:underline">Back to the damage</Link>
      </div>
    )
  }

  return (
    <div>
      <nav className="mb-6 flex items-center gap-1.5 text-sm text-gray-500">
        <button onClick={() => navigate('/damages')} className="hover:text-gray-900">Damages</button>
        <ChevronRight className="h-3.5 w-3.5" />
        {isEdit && existing && (
          <>
            <Link to={`/damages/${id}`} className="hover:text-gray-900">{existing.damage_number}</Link>
            <ChevronRight className="h-3.5 w-3.5" />
          </>
        )}
        <span className="text-gray-900">{isEdit ? 'Edit' : 'New Damage'}</span>
      </nav>
      <h1 className="mb-6 text-2xl font-bold text-gray-900">{isEdit ? `Edit Damage ${existing?.damage_number ?? ''}` : 'New Damage'}</h1>

      <div className="space-y-5">
        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          <h2 className="mb-4 text-sm font-semibold text-gray-700">Damage Details</h2>
          <div className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Customer" name="customer_id" required options={customers} register={register} setValue={(n, v, o) => { setValue(n, v, o); setValue('project_id', '') }} watch={watch} error={errors.customer_id} disabled={isEdit} />
              <CustomSelect label="Project" name="project_id" required options={projects} register={register} setValue={setValue} watch={watch} error={errors.project_id}
                disabled={!customerId || isEdit} placeholder={customerId ? 'Select project…' : 'Select customer first'} />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormField label="Damage Date" name="damage_date" type="date" register={register} error={errors.damage_date} required />
              <CustomSelect label="Warehouse (for repair / return to stock)" name="warehouse_location_id" required options={locations} register={register} setValue={setValue} watch={watch} error={errors.warehouse_location_id} />
            </div>
            <FormField label="Remarks" name="remarks" type="textarea" register={register} error={errors.remarks} />
          </div>
        </div>

        <div className="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
          <div className="border-b border-gray-100 px-6 py-4">
            <h2 className="text-sm font-semibold text-gray-700">Damaged Items</h2>
            <p className="mt-1 text-xs text-gray-400">
              {projectId ? 'Rental for these items stops on the damage date and is billed with the damage charge.' : 'Select a project to load the equipment at the site'}
            </p>
          </div>
          {lines.length === 0 && projectId ? (
            <div className="px-6 py-8 text-center text-sm text-gray-500">No equipment is currently out at this project</div>
          ) : (
            <div className="overflow-x-auto">
              <table className="scroll-table w-full text-sm">
                <thead className="border-b border-gray-100 bg-gray-50">
                  <tr>
                    <th className="w-10 px-4 py-3" />
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">Product</th>
                    <th className="w-28 px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500">At Site</th>
                    <th className="w-28 px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 whitespace-nowrap">Qty Damaged</th>
                    <th className="w-36 px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500">Rental</th>
                    <th className="w-36 px-3 py-3 text-left text-xs font-semibold uppercase text-gray-500 whitespace-nowrap">Damage Amount</th>
                    <th className="w-40 px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">Action</th>
                    <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">Remarks</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-50">
                  {lines.map((line, i) => (
                    <tr key={line.dispatch_detail_id} className={line.selected ? 'bg-red-50/40' : ''}>
                      <td className="px-4 py-2 text-center">
                        <input type="checkbox" checked={line.selected} onChange={() => toggleLine(i)}
                          className="h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
                      </td>
                      <td className="px-4 py-2">
                        <div className="font-medium text-gray-900">{line.product_name}</div>
                        <div className="text-xs text-gray-400">{line.dispatch_ref}</div>
                      </td>
                      <td className="px-3 py-2 text-right tabular-nums">
                        <span className="font-semibold text-gray-900">{formatNumber(line.max_qty)}</span><span className="text-gray-400">/{formatNumber(line.dispatched_qty)}</span> <span className="text-gray-400">{line.unit}</span>
                      </td>
                      <td className="px-4 py-2">
                        <input type="number" value={line.quantity} onChange={(e) => changeQty(i, e.target.value)} max={line.max_qty} min="0.001" placeholder="0"
                          className={`${cellInput} font-medium tabular-nums text-gray-900`} />
                      </td>
                      <td className="px-3 py-2 text-right tabular-nums whitespace-nowrap">
                        {rentalFor(line) != null ? (
                          <>
                            <div className={line.selected ? 'text-gray-900' : 'text-gray-400'}>{formatRupees(rentalFor(line))}</div>
                            <div className="text-xs text-gray-400">{formatNumber(line.quantity)} × {daysLabel(line)}d</div>
                          </>
                        ) : <span className="text-gray-300">—</span>}
                      </td>
                      <td className="px-3 py-2">
                        <div className="relative">
                          <span className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-sm text-gray-400">₹</span>
                          <input type="number" min="0" step="0.01" value={line.damage_amount} onChange={(e) => changeAmount(i, e.target.value)} placeholder="0"
                            className="w-full rounded-lg border border-gray-300 py-1.5 pl-6 pr-2 text-sm font-medium tabular-nums text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500" />
                        </div>
                      </td>
                      <td className="px-4 py-2">
                        <select value={line.disposition} onChange={(e) => updateLine(i, 'disposition', e.target.value)} disabled={!line.selected} className={cellInput}>
                          {DISPOSITIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                        </select>
                      </td>
                      <td className="px-4 py-2">
                        <input type="text" value={line.remarks} onChange={(e) => updateLine(i, 'remarks', e.target.value)} disabled={!line.selected} placeholder="What happened?" className={cellInput} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {lineError && <p className="px-6 py-3 text-sm text-red-600">{lineError}</p>}
        </div>

        {selectedLines.length > 0 && (
          <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
            <div className="mb-4 flex items-center justify-between">
              <h2 className="text-sm font-semibold text-gray-700">Billing</h2>
              <span className="text-xs text-gray-400">An invoice is created automatically when you save</span>
            </div>
            <div className="grid gap-6 lg:grid-cols-3">
              <div className="grid content-start gap-4 sm:grid-cols-3 lg:col-span-2">
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Received Amount</label>
                  <input type="number" min="0" step="0.01" placeholder="0" className={inputClass} value={received} onChange={(e) => setReceived(e.target.value)} />
                  <button type="button" onClick={() => setReceived(String(total))} className="mt-1 text-xs text-primary-600 hover:underline">Received in full</button>
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Payment Method</label>
                  <select value={paymentMethod} onChange={(e) => setPaymentMethod(e.target.value)} disabled={!collectedValue} className={`${inputClass} disabled:bg-gray-50 disabled:text-gray-400`}>
                    {PAYMENT_METHODS.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}
                  </select>
                </div>
                <div>
                  <label className="mb-1 block text-sm font-medium text-gray-700">Reference</label>
                  <input type="text" placeholder="UPI / cheque no." value={paymentReference} onChange={(e) => setPaymentReference(e.target.value)} disabled={!collectedValue}
                    className={`${inputClass} disabled:bg-gray-50 disabled:text-gray-400`} />
                </div>
              </div>

              <dl className="space-y-2.5 rounded-lg bg-gray-50 p-4 text-sm ring-1 ring-gray-100">
                <div className="flex justify-between"><dt className="text-gray-500">Rental</dt><dd className="tabular-nums text-gray-700">{quoting && !quote ? 'Calculating…' : formatRupees(rentalTotal)}</dd></div>
                <div className="flex justify-between"><dt className="text-gray-500">Damage charges</dt><dd className="tabular-nums text-gray-700">{formatRupees(damageTotal)}</dd></div>
                <div className="flex justify-between font-medium"><dt className="text-gray-700">Total</dt><dd className="tabular-nums text-gray-900">{formatRupees(total)}</dd></div>
                <div className="flex justify-between"><dt className="text-gray-500">Received</dt><dd className="tabular-nums text-green-700">− {formatRupees(collectedValue)}</dd></div>
                <div className="flex items-baseline justify-between border-t border-gray-200 pt-2.5">
                  <dt className="font-medium text-gray-700">Balance due</dt>
                  <dd className={`text-lg font-bold tabular-nums ${balanceDue > 0 ? 'text-amber-700' : balanceDue < 0 ? 'text-red-600' : 'text-green-700'}`}>{formatRupees(balanceDue)}</dd>
                </div>
              </dl>
            </div>
          </div>
        )}

        <div className="flex justify-end rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          {mutation.error && <p className="mr-auto text-sm text-red-600">{apiErrorMessage(mutation.error)}</p>}
          <button type="button" onClick={onSubmit} disabled={mutation.isPending}
            className="flex items-center gap-2 rounded-lg bg-primary-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60">
            {mutation.isPending && <span className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" />}
            <Save className="h-4 w-4" /> {isEdit ? 'Save Changes' : 'Save Damage'}
          </button>
        </div>
      </div>
    </div>
  )
}
