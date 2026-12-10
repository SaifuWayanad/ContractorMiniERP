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
  return_date: z.string().min(1, 'Required'),
  warehouse_location_id: z.string().min(1, 'Required'),
  vehicle_id: z.string().optional(),
  operator_id: z.string().optional(),
  remarks: z.string().optional(),
})

const CONDITION_OPTIONS = [
  { value: 'GOOD', label: 'Good' },
  { value: 'DAMAGED', label: 'Damaged' },
  { value: 'NEEDS_INSPECTION', label: 'Needs Inspection' },
]

const PAYMENT_METHODS = [
  { value: 'CASH', label: 'Cash' },
  { value: 'UPI', label: 'UPI' },
  { value: 'BANK', label: 'Bank transfer' },
  { value: 'CHEQUE', label: 'Cheque' },
  { value: 'OTHER', label: 'Other' },
]

const unique = (values) => [...new Set(values)]

const inputClass = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm tabular-nums focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500'

export default function ReturnFormPage() {
  const navigate = useNavigate()
  const { id } = useParams()
  const isEdit = !!id
  const [searchParams] = useSearchParams()
  const qc = useQueryClient()
  const [lines, setLines] = useState([])
  const [lineError, setLineError] = useState('')
  // Billing: actual amount follows the calculated amount until the user types their own.
  const [received, setReceived] = useState('')
  const [paymentMethod, setPaymentMethod] = useState('CASH')
  const [paymentReference, setPaymentReference] = useState('')
  // Extra charges on the bill, and the advance (customer's credit) adjusted against it.
  const [freight, setFreight] = useState('')
  const [loading, setLoading] = useState('')
  const [advanceInput, setAdvanceInput] = useState(null) // null = adjust as much as is available

  const { register, handleSubmit, setValue, watch, reset, formState: { errors } } = useForm({
    resolver: zodResolver(schema),
    // ?customer_id=&project_id= pre-fills the form (e.g. from the project closure pop-up).
    defaultValues: {
      return_date: new Date().toISOString().slice(0, 10),
      customer_id: searchParams.get('customer_id') ?? '',
      project_id: searchParams.get('project_id') ?? '',
    },
  })

  // Editing: load the saved return and fill the form from it.
  const { data: existing, isLoading: loadingExisting } = useQuery({
    queryKey: ['return', id],
    queryFn: () => get(`/returns/${id}`),
    enabled: isEdit,
  })
  useEffect(() => {
    if (!existing) return
    const str = (v) => (v === null || v === undefined ? '' : String(v))
    reset({
      customer_id: str(existing.customer_id),
      project_id: str(existing.project_id),
      return_date: str(existing.return_date).slice(0, 10),
      warehouse_location_id: str(existing.warehouse_location_id),
      vehicle_id: str(existing.vehicle_id),
      operator_id: str(existing.operator_id),
      remarks: str(existing.remarks),
    })
    // The receipt collected on this return (not an adjusted advance).
    const allocations = existing.invoice?.payment_allocations ?? []
    const payment = (allocations.find((a) => a.payment?.return_id === existing.id) ?? allocations.find((a) => a.payment && !a.payment.dispatch_id && !a.payment.return_id))?.payment
    const adjusted = Number(existing.advance_adjusted ?? 0)
    const collected = existing.invoice ? Number(existing.invoice.amount_paid) - adjusted : 0
    setReceived(collected > 0 ? String(Math.round(collected * 100) / 100) : '')
    setFreight(Number(existing.freight_amount) > 0 ? String(Number(existing.freight_amount)) : '')
    setLoading(Number(existing.loading_amount) > 0 ? String(Number(existing.loading_amount)) : '')
    setAdvanceInput(String(adjusted))
    if (payment) {
      setPaymentMethod(payment.payment_method)
      setPaymentReference(payment.reference_number ?? '')
    }
  }, [existing, reset])

  const customerId = watch('customer_id')
  const projectId = watch('project_id')
  const returnDate = watch('return_date')

  const { data: customersData } = useQuery({ queryKey: ['customers-all'], queryFn: () => get('/customers', { per_page: 500 }) })
  const { data: projectsData } = useQuery({ queryKey: ['projects-all', customerId], queryFn: () => get('/projects', { per_page: 500, customer_id: customerId }), enabled: !!customerId })
  const { data: locationsData } = useQuery({ queryKey: ['locations-all'], queryFn: () => get('/locations', { per_page: 200 }) })
  const { data: vehiclesData } = useQuery({ queryKey: ['vehicles-all'], queryFn: () => get('/vehicles', { per_page: 200 }) })
  const { data: operatorsData } = useQuery({ queryKey: ['operators-all'], queryFn: () => get('/operators', { per_page: 200 }) })
  const { data: dispatchDetailsData } = useQuery({
    queryKey: ['dispatch-details-open', projectId, isEdit ? id : null],
    // When editing, this return's own items count as still at the site.
    queryFn: () => get('/dispatch-details', { project_id: projectId, exclude_return_id: isEdit ? id : undefined }),
    enabled: !!projectId && (!isEdit || !!existing),
  })

  const { data: advanceData } = useQuery({
    queryKey: ['return-advance', customerId, projectId, isEdit ? id : null],
    queryFn: () => get('/returns/advance', { customer_id: customerId, project_id: projectId, exclude_return_id: isEdit ? id : undefined }),
    enabled: !!customerId && !!projectId,
  })

  useEffect(() => {
    const details = dispatchDetailsData?.data ?? []
    const saved = Object.fromEntries((existing?.return_details ?? []).map((d) => [d.dispatch_detail_id, d]))
    setLines(details.map((d) => ({
      dispatch_detail_id: d.id,
      product_id: d.product_id,
      product_name: d.product?.name ?? '',
      unit: d.product?.unit_of_measure ?? '',
      dispatch_ref: `${d.dispatch_number} · ${formatDate(d.dispatch_date)}`,
      dispatched_qty: d.dispatched_quantity ?? 0,
      returned_qty: d.returned_quantity ?? 0,
      pending_qty: d.pending_return_quantity ?? 0,
      max_qty: d.available_quantity,
      quantity_returned: String(d.available_quantity),
      condition: 'GOOD',
      remarks: '',
      rate: null, // rate after discount; null = follow the standard rate
      final_override: null, // saved final amount of an edited return, kept until the row is changed
      selected: false,
      ...(saved[d.id] ? {
        quantity_returned: String(Number(saved[d.id].quantity_returned)),
        condition: saved[d.id].condition,
        remarks: saved[d.id].remarks ?? '',
        final_override: saved[d.id].final_amount !== null ? Number(saved[d.id].final_amount) : null,
        selected: true,
      } : {}),
    })))
  }, [dispatchDetailsData, existing])

  const updateLine = (i, field, value) => setLines((prev) => prev.map((l, idx) => idx === i ? { ...l, [field]: value } : l))
  const toggleLine = (i) => setLines((prev) => prev.map((l, idx) => idx === i
    ? { ...l, selected: !l.selected, quantity_returned: !l.selected && !Number(l.quantity_returned) ? String(l.max_qty) : l.quantity_returned }
    : l))
  // Typing a quantity ticks the line; clearing it unticks.
  // Editing the rate after discount ticks the row (quantity stays at whatever is entered).
  const changeRate = (i, value) => setLines((prev) => prev.map((l, idx) => idx === i ? { ...l, rate: value, final_override: null, selected: Number(l.quantity_returned) > 0 } : l))
  const changeQty = (i, value) => setLines((prev) => prev.map((l, idx) => idx === i ? { ...l, quantity_returned: value, final_override: null, selected: Number(value) > 0 } : l))
  const resetRate = (i) => setLines((prev) => prev.map((l, idx) => idx === i ? { ...l, rate: null, final_override: null } : l))

  const selectedLines = lines.filter((l) => l.selected && Number(l.quantity_returned) > 0)
  // Price every row with a valid quantity (ticked or not) so each row shows its amount;
  // the billing total only counts ticked rows.
  const pricedLines = lines.filter((l) => Number(l.quantity_returned) > 0 && Number(l.quantity_returned) <= Number(l.max_qty))
  const quoteLines = pricedLines.map((l) => ({ dispatch_detail_id: l.dispatch_detail_id, quantity_returned: l.quantity_returned }))
  const quoteReady = !!projectId && !!returnDate && quoteLines.length > 0
  const { data: quote, isFetching: quoting } = useQuery({
    queryKey: ['return-quote', projectId, returnDate, quoteLines, isEdit ? id : null],
    queryFn: () => post('/returns/quote', { project_id: projectId, return_date: returnDate, details: quoteLines, exclude_return_id: isEdit ? id : undefined }),
    enabled: quoteReady,
    placeholderData: keepPreviousData,
  })
  const lineQuote = (line) => {
    const index = pricedLines.indexOf(line)
    return quoteReady && index >= 0 ? quote?.lines?.[index] ?? null : null
  }
  const lineAmount = (line) => lineQuote(line)?.total_amount ?? null
  const calculated = Math.round(selectedLines.reduce((sum, l) => sum + Number(lineAmount(l) ?? 0), 0) * 100) / 100
  const round2 = (n) => Math.round(n * 100) / 100
  // Qty × days for the row (summed over its rental periods, which can differ after a transfer).
  const unitDays = (line) => (lineQuote(line)?.pieces ?? []).reduce((sum, p) => sum + Number(p.quantity) * Number(p.days), 0)
  const daysLabel = (line) => unique((lineQuote(line)?.pieces ?? []).map((p) => p.days)).join(' / ')
  // Rate = the product's per-day rate (incl. tax), averaged over the row's rental periods.
  const perDayTotal = (line) => (lineQuote(line)?.pieces ?? [])
    .reduce((sum, p) => sum + Number(p.quantity) * Number(p.days) * Number(p.addon_per_day) * (1 + Number(p.tax_rate) / 100), 0)
  const standardRate = (line) => (lineAmount(line) != null && unitDays(line) > 0
    ? round2(perDayTotal(line) / unitDays(line)) : null)
  // Rentals shorter than the product's minimum days are charged the minimum amount,
  // so Actual Amount can be more than Rate × Qty × Days.
  // Minimum charge per piece (from the rental period's snapshot), shown next to the rate.
  const minimumFor = (line) => {
    const piece = lineQuote(line)?.pieces?.[0]
    return piece ? { amount: Number(piece.minimum_amount) * (1 + Number(piece.tax_rate) / 100), days: piece.minimum_days } : null
  }
  const minimumPiece = (line) => (lineQuote(line)?.pieces ?? []).find((p) => Number(p.days) < Number(p.minimum_days))
  const minimumApplies = (line) => lineAmount(line) != null && Math.abs(Number(lineAmount(line)) - perDayTotal(line)) > 0.005
  // Rate after discount follows the standard rate until the user types their own. Discounted Amount =
  // Rate After Discount × Qty × Days, scaled the same way when a minimum charge applies.
  const hasOverride = (line) => line.final_override !== null && line.final_override !== undefined
  const isCustomRate = (line) => (line.rate !== null && line.rate !== '') || hasOverride(line)
  // Rate shown in the input: typed value, else derived from an edited return's saved final amount, else standard.
  const displayRate = (line) => {
    if (line.rate !== null && line.rate !== '') return line.rate
    const rate = standardRate(line)
    if (rate == null) return ''
    if (hasOverride(line) && Number(lineAmount(line)) > 0) return String(round2(rate * line.final_override / Number(lineAmount(line))))
    return String(rate)
  }
  const discountedAmount = (line) => {
    if (hasOverride(line)) return line.final_override
    if (!isCustomRate(line)) return Number(lineAmount(line) ?? 0)
    const rate = standardRate(line)
    return rate > 0
      ? round2(Number(lineAmount(line) ?? 0) * Number(line.rate) / rate)
      : round2(Number(line.rate) * unitDays(line))
  }
  // Total charged = sum of the rows' discounted amounts.
  const actual = round2(selectedLines.reduce((sum, l) => sum + discountedAmount(l), 0))
  const collectedValue = Number(received || 0)
  const discount = calculated - actual
  const freightValue = Number(freight || 0)
  const loadingValue = Number(loading || 0)
  const billTotal = round2(actual + freightValue + loadingValue)
  const advanceAvailable = Number(advanceData?.available ?? 0)
  const advanceValue = advanceInput === null ? Math.min(advanceAvailable, billTotal) : Number(advanceInput || 0)
  const balanceDue = round2(billTotal - advanceValue - collectedValue)

  const customers = (customersData?.data ?? []).map((c) => ({ value: c.id, label: c.name }))
  const projects = (projectsData?.data ?? []).map((p) => ({ value: p.id, label: p.name }))
  const locations = (locationsData?.data ?? []).map((l) => ({ value: l.id, label: l.name }))
  const vehicles = (vehiclesData?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))
  const operators = (operatorsData?.data ?? []).map((o) => ({ value: o.id, label: o.name }))

  const mutation = useMutation({
    mutationFn: (payload) => (isEdit ? put(`/returns/${id}`, payload) : post('/returns', payload)),
    onSuccess: (saved) => {
      qc.invalidateQueries({ queryKey: ['returns'] })
      qc.invalidateQueries({ queryKey: ['return'] })
      qc.invalidateQueries({ queryKey: ['invoice'] })
      qc.invalidateQueries({ queryKey: ['dispatch-details-open'] })
      qc.invalidateQueries({ queryKey: ['dispatch'] })
      qc.invalidateQueries({ queryKey: ['payments'] })
      qc.invalidateQueries({ queryKey: ['return-advance'] })
      navigate(saved?.id ? `/returns/${saved.id}` : isEdit ? `/returns/${id}` : '/returns')
    },
  })

  const onSubmit = handleSubmit((header) => {
    if (selectedLines.length === 0) { setLineError('Select at least one item to return'); return }
    const over = selectedLines.find((l) => Number(l.quantity_returned) > Number(l.max_qty))
    if (over) { setLineError(`${over.product_name} (${over.dispatch_ref}): only ${over.max_qty} left to return`); return }
    if (advanceValue > advanceAvailable + 0.005) { setLineError(`Only ${formatRupees(advanceAvailable)} advance is available for this site`); return }
    if (advanceValue > billTotal + 0.005) { setLineError('The advance adjusted cannot be more than the bill'); return }
    if (collectedValue > round2(billTotal - advanceValue) + 0.005) { setLineError('Received amount cannot be more than the bill after the advance'); return }
    setLineError('')
    mutation.mutate({
      ...header,
      actual_amount: actual,
      amount_collected: collectedValue,
      freight_amount: freightValue,
      loading_amount: loadingValue,
      advance_adjusted: round2(advanceValue),
      payment_method: paymentMethod,
      payment_reference: paymentReference || undefined,
      details: selectedLines.map((l) => ({
        dispatch_detail_id: l.dispatch_detail_id,
        product_id: l.product_id,
        quantity_returned: l.quantity_returned,
        condition: l.condition,
        remarks: l.remarks || undefined,
        final_amount: isCustomRate(l) ? discountedAmount(l) : undefined,
      })),
    })
  })

  if (isEdit && loadingExisting) return <div className="h-64 animate-pulse rounded-xl bg-gray-100" />
  if (isEdit && existing?.lock_reason) {
    return (
      <div className="rounded-xl bg-amber-50 p-6 text-sm text-amber-800 ring-1 ring-amber-200">
        <p className="font-medium">{existing.return_number} can no longer be edited</p>
        <p className="mt-1">{existing.lock_reason}</p>
        <Link to={`/returns/${id}`} className="mt-3 inline-block font-medium text-primary-600 hover:underline">Back to the return</Link>
      </div>
    )
  }

  return (
    <div>
      <nav className="mb-6 flex items-center gap-1.5 text-sm text-gray-500">
        <button onClick={() => navigate('/returns')} className="hover:text-gray-900">Returns</button>
        <ChevronRight className="h-3.5 w-3.5" />
        {isEdit && existing && (
          <>
            <Link to={`/returns/${id}`} className="hover:text-gray-900">{existing.return_number}</Link>
            <ChevronRight className="h-3.5 w-3.5" />
          </>
        )}
        <span className="text-gray-900">{isEdit ? 'Edit' : 'New Return'}</span>
      </nav>
      <h1 className="mb-6 text-2xl font-bold text-gray-900">{isEdit ? `Edit Return ${existing?.return_number ?? ''}` : 'New Return'}</h1>

      <div className="space-y-5">
        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          <h2 className="mb-4 text-sm font-semibold text-gray-700">Return Details</h2>
          <div className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Customer" name="customer_id" required options={customers} register={register} setValue={(n, v, o) => { setValue(n, v, o); setValue('project_id', '') }} watch={watch} error={errors.customer_id} disabled={isEdit} />
              <CustomSelect label="Project" name="project_id" required options={projects} register={register} setValue={setValue} watch={watch} error={errors.project_id}
                disabled={!customerId || isEdit} placeholder={customerId ? 'Select project…' : 'Select customer first'} />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormField label="Return Date" name="return_date" type="date" register={register} error={errors.return_date} required />
              <CustomSelect label="Warehouse Location" name="warehouse_location_id" required options={locations} register={register} setValue={setValue} watch={watch} error={errors.warehouse_location_id} />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Vehicle" name="vehicle_id" options={vehicles} register={register} setValue={setValue} watch={watch} placeholder="Select vehicle (optional)" />
              <CustomSelect label="Operator" name="operator_id" options={operators} register={register} setValue={setValue} watch={watch} placeholder="Select operator (optional)" />
            </div>
            <FormField label="Remarks" name="remarks" type="textarea" register={register} error={errors.remarks} />
          </div>
        </div>

        <div className="rounded-xl bg-white shadow-sm ring-1 ring-gray-200 overflow-x-auto">
          <div className="border-b border-gray-100 px-6 py-4">
            <h2 className="text-sm font-semibold text-gray-700">Items to Return</h2>
            {!projectId && <p className="mt-1 text-xs text-gray-400">Select a project to load dispatched items</p>}
          </div>
          {lines.length === 0 && projectId ? (
            <div className="px-6 py-8 text-center">
              <p className="text-sm text-gray-500">No equipment is currently out at this project</p>
              <p className="mt-1 text-xs text-gray-400">Everything dispatched here has already been returned, or the dispatch has not been posted yet.</p>
            </div>
          ) : (
            <table className="scroll-table w-full text-sm">
              <thead className="bg-gray-50 border-b border-gray-100">
                <tr>
                  <th className="w-10 px-4 py-3" />
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">Product</th>
                  <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-28">Balance</th>
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-28">Qty Return</th>
                  <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-28">Rate</th>
                  <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-28 whitespace-nowrap">Min Amount</th>
                  <th className="px-3 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-32 whitespace-nowrap">Rate After Discount</th>
                  <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-32 whitespace-nowrap">Actual Amount</th>
                  <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-32 whitespace-nowrap">Discounted Amount</th>
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-44">Condition</th>
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">Remarks</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50">
                {lines.map((line, i) => (
                  <tr key={i} className={line.selected ? 'bg-primary-50/40' : ''}>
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
                      {Number(line.returned_qty) > 0 && <div className="text-xs text-gray-400">{formatNumber(line.returned_qty)} returned</div>}
                      {line.pending_qty > 0 && <div className="text-xs text-amber-600">{formatNumber(line.pending_qty)} on unposted returns</div>}
                    </td>
                    <td className="px-4 py-2">
                      <input type="number" value={line.quantity_returned} onChange={(e) => changeQty(i, e.target.value)}
                        max={line.max_qty} min="0.001" placeholder="0"
                        className="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium tabular-nums text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500" />
                      {String(line.quantity_returned) !== String(line.max_qty) && (
                        <button type="button" onClick={() => changeQty(i, String(line.max_qty))} className="mt-0.5 text-xs text-primary-600 hover:underline">
                          Balance {formatNumber(line.max_qty)}
                        </button>
                      )}
                    </td>
                    <td className="px-3 py-2 text-right tabular-nums whitespace-nowrap">
                      {standardRate(line) != null ? (
                        <>
                          <div className="text-gray-900">{formatRupees(standardRate(line))}</div>
                          <div className="text-xs text-gray-400">per day</div>
                        </>
                      ) : <span className="text-gray-300">—</span>}
                    </td>
                    <td className="px-3 py-2 text-right tabular-nums whitespace-nowrap">
                      {minimumFor(line) ? (
                        <>
                          <div className={minimumApplies(line) ? 'font-medium text-amber-700' : 'text-gray-900'}>{formatRupees(minimumFor(line).amount)}</div>
                          <div className="text-xs text-gray-400">for {formatNumber(minimumFor(line).days)} day{Number(minimumFor(line).days) === 1 ? '' : 's'}</div>
                        </>
                      ) : <span className="text-gray-300">—</span>}
                    </td>
                    <td className="px-3 py-2">
                      <div className="relative">
                        <span className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-sm text-gray-400">₹</span>
                        <input type="number" min="0" step="0.01"
                          value={displayRate(line)}
                          placeholder={standardRate(line) != null ? String(standardRate(line)) : '0'}
                          onChange={(e) => changeRate(i, e.target.value)}
                          className="w-full rounded-lg border border-gray-300 py-1.5 pl-6 pr-2 text-sm font-medium tabular-nums text-gray-900 focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500" />
                      </div>
                      {isCustomRate(line) && standardRate(line) != null && Number(displayRate(line)) !== standardRate(line) && (
                        <button type="button" onClick={() => resetRate(i)} className="mt-0.5 text-xs text-primary-600 hover:underline">
                          Reset to {formatRupees(standardRate(line))}
                        </button>
                      )}
                    </td>
                    <td className="px-3 py-2 text-right tabular-nums whitespace-nowrap">
                      {lineAmount(line) != null ? (
                        <>
                          <div className={line.selected ? 'text-gray-900' : 'text-gray-400'}>{formatRupees(lineAmount(line))}</div>
                          {minimumApplies(line) && minimumPiece(line) ? (
                            <div className="text-xs text-amber-600" title={`${formatRupees(standardRate(line))} × ${formatNumber(line.quantity_returned)} × ${daysLabel(line)}d would be ${formatRupees(perDayTotal(line))}`}>
                              Min {formatRupees(minimumPiece(line).minimum_amount)}/piece for {formatNumber(minimumPiece(line).minimum_days)}d applies
                            </div>
                          ) : (
                            <div className="text-xs text-gray-400">
                              {formatRupees(standardRate(line))} × {formatNumber(line.quantity_returned)} × {daysLabel(line)}d
                            </div>
                          )}
                        </>
                      ) : <span className="text-gray-300">—</span>}
                    </td>
                    <td className="px-3 py-2 text-right tabular-nums whitespace-nowrap">
                      {lineAmount(line) != null ? (
                        <>
                          <div className={line.selected ? 'font-semibold text-gray-900' : 'text-gray-400'}>{formatRupees(discountedAmount(line))}</div>
                          {isCustomRate(line) && !minimumApplies(line) && (
                            <div className="text-xs text-gray-400">{formatRupees(line.rate)} × {formatNumber(line.quantity_returned)} × {daysLabel(line)}d</div>
                          )}
                          {discountedAmount(line) !== Number(lineAmount(line)) && (
                            <div className="text-xs text-green-700">
                              {discountedAmount(line) < Number(lineAmount(line)) ? '− ' : '+ '}{formatRupees(Math.abs(Number(lineAmount(line)) - discountedAmount(line)))}
                            </div>
                          )}
                        </>
                      ) : <span className="text-gray-300">—</span>}
                    </td>
                    <td className="px-4 py-2">
                      <select value={line.condition} onChange={(e) => updateLine(i, 'condition', e.target.value)} disabled={!line.selected}
                        className="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:bg-gray-50 disabled:text-gray-400">
                        {CONDITION_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                      </select>
                    </td>
                    <td className="px-4 py-2">
                      <input type="text" value={line.remarks} onChange={(e) => updateLine(i, 'remarks', e.target.value)} disabled={!line.selected}
                        placeholder="Optional"
                        className="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:bg-gray-50 disabled:text-gray-400" />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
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
              <div className="space-y-4 lg:col-span-2">
                <div className="grid gap-4 sm:grid-cols-2">
                  <div>
                    <label className="mb-1 block text-sm font-medium text-gray-700">Actual Amount</label>
                    <div className="flex h-[38px] items-center rounded-lg bg-gray-50 px-3 text-sm font-semibold tabular-nums text-gray-900 ring-1 ring-gray-200">
                      {quoting && !quote ? <span className="text-gray-400">Calculating…</span> : formatRupees(calculated)}
                    </div>
                    <p className="mt-1 text-xs text-gray-400">Rental up to the return date, incl. tax</p>
                  </div>
                  <div>
                    <label className="mb-1 block text-sm font-medium text-gray-700">Discounted Amount</label>
                    <div className="flex h-[38px] items-center rounded-lg bg-gray-50 px-3 text-sm font-semibold tabular-nums text-gray-900 ring-1 ring-gray-200">
                      {formatRupees(actual)}
                    </div>
                    <p className="mt-1 text-xs text-gray-400">
                      Total of Discounted Amount{discount !== 0 && <> · {discount > 0 ? 'discount' : 'extra'} {formatRupees(Math.abs(discount))}</>}
                    </p>
                  </div>
                </div>
                <div className="grid gap-4 sm:grid-cols-3">
                  <div>
                    <label htmlFor="freight_amount" className="mb-1 block text-sm font-medium text-gray-700">Freight Charges</label>
                    <input id="freight_amount" type="number" min="0" step="0.01" placeholder="0" className={inputClass}
                      value={freight} onChange={(e) => setFreight(e.target.value)} />
                  </div>
                  <div>
                    <label htmlFor="loading_amount" className="mb-1 block text-sm font-medium text-gray-700">Loading Charges</label>
                    <input id="loading_amount" type="number" min="0" step="0.01" placeholder="0" className={inputClass}
                      value={loading} onChange={(e) => setLoading(e.target.value)} />
                  </div>
                  <div>
                    <label htmlFor="advance_adjusted" className="mb-1 block text-sm font-medium text-gray-700">Advance Adjusted</label>
                    <input id="advance_adjusted" type="number" min="0" step="0.01" placeholder="0" className={inputClass}
                      disabled={advanceAvailable <= 0 && !Number(advanceInput)}
                      value={advanceInput === null ? String(round2(advanceValue)) : advanceInput} onChange={(e) => setAdvanceInput(e.target.value)} />
                    <p className="mt-1 text-xs text-gray-400">
                      {advanceAvailable > 0 ? <>Advance held for this site: <span className="font-medium text-gray-600">{formatRupees(advanceAvailable)}</span></> : 'No advance held for this site'}
                    </p>
                  </div>
                </div>
                <div className="grid gap-4 sm:grid-cols-3">
                  <div>
                    <label className="mb-1 block text-sm font-medium text-gray-700">Received Amount</label>
                    <input type="number" min="0" step="0.01" placeholder="0" className={inputClass}
                      value={received} onChange={(e) => setReceived(e.target.value)} />
                    <button type="button" onClick={() => setReceived(String(round2(Math.max(0, billTotal - advanceValue))))} className="mt-1 text-xs text-primary-600 hover:underline">Received in full</button>
                  </div>
                  <div>
                    <label className="mb-1 block text-sm font-medium text-gray-700">Payment Method</label>
                    <select value={paymentMethod} onChange={(e) => setPaymentMethod(e.target.value)} disabled={!collectedValue}
                      className={`${inputClass} disabled:bg-gray-50 disabled:text-gray-400`}>
                      {PAYMENT_METHODS.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}
                    </select>
                  </div>
                  <div>
                    <label className="mb-1 block text-sm font-medium text-gray-700">Reference</label>
                    <input type="text" placeholder="UPI / cheque no." value={paymentReference} onChange={(e) => setPaymentReference(e.target.value)} disabled={!collectedValue}
                      className={`${inputClass} disabled:bg-gray-50 disabled:text-gray-400`} />
                  </div>
                </div>
              </div>

              <dl className="space-y-2.5 rounded-lg bg-gray-50 p-4 text-sm ring-1 ring-gray-100">
                <div className="flex justify-between"><dt className="text-gray-500">Actual amount</dt><dd className="tabular-nums text-gray-700">{formatRupees(calculated)}</dd></div>
                {discount !== 0 && (
                  <div className="flex justify-between"><dt className="text-gray-500">{discount > 0 ? 'Discount' : 'Extra'}</dt><dd className="tabular-nums text-gray-700">{discount > 0 ? '− ' : '+ '}{formatRupees(Math.abs(discount))}</dd></div>
                )}
                <div className="flex justify-between"><dt className="text-gray-500">Discounted amount</dt><dd className="tabular-nums text-gray-700">{formatRupees(actual)}</dd></div>
                {freightValue > 0 && <div className="flex justify-between"><dt className="text-gray-500">Freight</dt><dd className="tabular-nums text-gray-700">+ {formatRupees(freightValue)}</dd></div>}
                {loadingValue > 0 && <div className="flex justify-between"><dt className="text-gray-500">Loading</dt><dd className="tabular-nums text-gray-700">+ {formatRupees(loadingValue)}</dd></div>}
                <div className="flex justify-between font-medium"><dt className="text-gray-700">Bill total</dt><dd className="tabular-nums text-gray-900">{formatRupees(billTotal)}</dd></div>
                {advanceValue > 0 && <div className="flex justify-between"><dt className="text-gray-500">Advance</dt><dd className="tabular-nums text-green-700">− {formatRupees(advanceValue)}</dd></div>}
                <div className="flex justify-between"><dt className="text-gray-500">Received</dt><dd className="tabular-nums text-green-700">− {formatRupees(collectedValue)}</dd></div>
                <div className="flex items-baseline justify-between border-t border-gray-200 pt-2.5">
                  <dt className="font-medium text-gray-700">Balance due</dt>
                  <dd className={`text-lg font-bold tabular-nums ${balanceDue > 0 ? 'text-amber-700' : balanceDue < 0 ? 'text-red-600' : 'text-green-700'}`}>{formatRupees(balanceDue)}</dd>
                </div>
              </dl>
            </div>
          </div>
        )}

        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 flex justify-end">
          {mutation.error && <p className="mr-auto text-sm text-red-600">{apiErrorMessage(mutation.error)}</p>}
          <button type="button" onClick={onSubmit} disabled={mutation.isPending}
            className="flex items-center gap-2 rounded-lg bg-red-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-60">
            {mutation.isPending && <span className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" />}
            <Save className="h-4 w-4" /> {isEdit ? 'Save Changes' : 'Return Items'}
          </button>
        </div>
      </div>
    </div>
  )
}
