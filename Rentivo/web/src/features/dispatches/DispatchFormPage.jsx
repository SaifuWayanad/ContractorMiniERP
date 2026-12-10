import { useEffect, useState } from 'react'
import { useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { zodResolver } from '@hookform/resolvers/zod'
import { ChevronRight, Plus, Save, Trash2 } from 'lucide-react'
import { get, post, put } from '../../services/apiClient'
import { apiErrorMessage, formatNumber } from '../../utils/format'
import FormField from '../../components/Form/FormField'
import CustomSelect from '../../components/Form/CustomSelect'
import QuickAddCustomer from '../../components/QuickAdd/QuickAddCustomer'
import QuickAddProject from '../../components/QuickAdd/QuickAddProject'
import QuickAddOperator from '../../components/QuickAdd/QuickAddOperator'

const ADVANCE_METHODS = [
  { value: 'CASH', label: 'Cash' },
  { value: 'UPI', label: 'UPI / G-Pay' },
  { value: 'BANK', label: 'Bank transfer' },
  { value: 'CHEQUE', label: 'Cheque' },
  { value: 'OTHER', label: 'Other' },
]

const schema = z.object({
  customer_id: z.string().min(1, 'Required'),
  project_id: z.string().min(1, 'Required'),
  source_location_id: z.string().min(1, 'Required'),
  dispatch_date: z.string().min(1, 'Required'),
  vehicle_number: z.string().max(50, 'Too long').optional(),
  operator_id: z.string().optional(),
  remarks: z.string().optional(),
})

const emptyLine = () => ({ product_id: '', pricing_scenario_id: '', quantity: '', expected_return_date: '' })

/** Rates for a line: the chosen scenario's price, else the product's default rates. */
const ratesFor = (product, scenarioId) => {
  if (!product) return null
  const price = (product.prices ?? []).find((p) => String(p.pricing_scenario_id) === String(scenarioId))
  return price ?? product
}

const formatRupees = (value) => `₹${Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`

/**
 * Mirrors RentalCalculationService (INCLUSIVE day count): the minimum amount covers
 * the first `minimum_rental_days`, each extra day adds `addon_amount_per_day`.
 */
const estimateLineAmount = (rates, quantity, dispatchDate, returnDate) => {
  if (!rates || !quantity || !dispatchDate || !returnDate) return null
  const days = Math.round((new Date(returnDate) - new Date(dispatchDate)) / 86400000) + 1
  if (days < 1) return null
  const minDays = Number(rates.minimum_rental_days)
  const minAmount = Number(rates.minimum_rental_amount)
  const perDay = Number(rates.addon_amount_per_day)
  const unitAmount = days <= minDays ? minAmount : minAmount + (days - minDays) * perDay
  return { days, amount: unitAmount * Number(quantity) }
}

export default function DispatchFormPage() {
  const navigate = useNavigate()
  const { id } = useParams()
  // ?customer_id= (and optionally &project_id=) pre-selects them, e.g. from the customer page.
  const [searchParams] = useSearchParams()
  const isEdit = !!id
  const qc = useQueryClient()
  const [lines, setLines] = useState([emptyLine()])
  const [lineError, setLineError] = useState('')
  // Advance received with the dispatch: kept as the customer's credit and adjusted on the return bill.
  const [advance, setAdvance] = useState({ amount: '', method: 'CASH', reference: '' })

  const { register, handleSubmit, setValue, watch, reset, formState: { errors } } = useForm({
    resolver: zodResolver(schema),
    defaultValues: {
      dispatch_date: new Date().toISOString().slice(0, 10),
      customer_id: id ? undefined : searchParams.get('customer_id') ?? undefined,
      project_id: id ? undefined : searchParams.get('project_id') ?? undefined,
    },
  })

  const customerId = watch('customer_id')

  const { data: customersData } = useQuery({ queryKey: ['customers-all'], queryFn: () => get('/customers', { per_page: 500 }) })
  const { data: projectsData } = useQuery({ queryKey: ['projects-all', customerId], queryFn: () => get('/projects', { per_page: 500, customer_id: customerId }), enabled: !!customerId })
  const { data: locationsData } = useQuery({ queryKey: ['locations-all'], queryFn: () => get('/locations', { per_page: 200 }) })
  const { data: productsData } = useQuery({ queryKey: ['products-all'], queryFn: () => get('/products', { per_page: 500 }) })

  const { data: operatorsData } = useQuery({ queryKey: ['operators-all'], queryFn: () => get('/operators', { per_page: 200 }) })

  const { data: existing, isLoading: loadingExisting } = useQuery({
    queryKey: ['dispatch', id],
    queryFn: () => get(`/dispatches/${id}`),
    enabled: isEdit,
  })

  useEffect(() => {
    if (!existing) return
    const str = (v) => (v === null || v === undefined ? '' : String(v))
    reset({
      customer_id: str(existing.customer_id),
      project_id: str(existing.project_id),
      source_location_id: str(existing.source_location_id),
      dispatch_date: str(existing.dispatch_date).slice(0, 10),
      vehicle_number: str(existing.vehicle_number),
      operator_id: str(existing.operator_id),
      remarks: str(existing.remarks),
    })
    setLines((existing.dispatch_details ?? []).map((d) => ({
      id: d.id,
      product_id: str(d.product_id),
      pricing_scenario_id: str(d.pricing_scenario_id),
      quantity: str(Number(d.quantity)),
      expected_return_date: str(d.expected_return_date).slice(0, 10),
    })))
    const paid = existing.advance_payment
    setAdvance(paid
      ? { amount: String(Number(paid.amount)), method: paid.payment_method, reference: paid.reference_number ?? '' }
      : { amount: '', method: 'CASH', reference: '' })
  }, [existing, reset])

  const mutation = useMutation({
    mutationFn: (payload) => (isEdit ? put(`/dispatches/${id}`, payload) : post('/dispatches', payload)),
    onSuccess: (saved) => {
      qc.invalidateQueries({ queryKey: ['dispatches'] })
      qc.invalidateQueries({ queryKey: ['dispatch'] })
      qc.invalidateQueries({ queryKey: ['dispatch-details-open'] })
      qc.invalidateQueries({ queryKey: ['warehouse-stock'] })
      qc.invalidateQueries({ queryKey: ['payments'] })
      navigate(`/dispatches/${saved?.id ?? id}`)
    },
  })

  const customers = (customersData?.data ?? []).map((c) => ({ value: c.id, label: c.name }))
  const projects = (projectsData?.data ?? []).map((p) => ({ value: p.id, label: p.name }))
  const locations = (locationsData?.data ?? []).map((l) => ({ value: l.id, label: l.name }))
  const products = (productsData?.data ?? []).map((p) => ({ value: p.id, label: p.name }))
  const productById = Object.fromEntries((productsData?.data ?? []).map((p) => [String(p.id), p]))
  const dispatchDate = watch('dispatch_date')
  const sourceLocationId = watch('source_location_id')
  const { data: stockData } = useQuery({
    queryKey: ['warehouse-stock', sourceLocationId],
    queryFn: () => get('/inventory/balances', { location_type: 'WAREHOUSE', location_id: sourceLocationId, per_page: 1000 }),
    enabled: !!sourceLocationId,
  })
  // Stock free to dispatch per product. When editing, this dispatch's own quantities go back to the
  // warehouse before it is re-posted, so they count as available too.
  const stockByProduct = {}
  ;(stockData?.data ?? []).forEach((b) => { stockByProduct[String(b.product_id)] = Number(b.quantity_on_hand) })
  if (isEdit && existing?.status === 'POSTED' && String(existing.source_location_id) === String(sourceLocationId)) {
    (existing.dispatch_details ?? []).forEach((d) => {
      stockByProduct[String(d.product_id)] = (stockByProduct[String(d.product_id)] ?? 0) + Number(d.quantity)
    })
  }
  const requestedByProduct = {}
  lines.forEach((l) => { if (l.product_id) requestedByProduct[l.product_id] = (requestedByProduct[l.product_id] ?? 0) + Number(l.quantity || 0) })
  const stockFor = (productId) => (sourceLocationId && stockData ? stockByProduct[String(productId)] ?? 0 : null)
  const isShort = (productId) => stockFor(productId) !== null && requestedByProduct[productId] > stockFor(productId)
  const lineRates = lines.map((l) => ratesFor(productById[l.product_id], l.pricing_scenario_id))
  const lineEstimates = lines.map((l, i) => estimateLineAmount(lineRates[i], l.quantity, dispatchDate, l.expected_return_date))
  const estimatedTotal = lineEstimates.reduce((sum, e) => sum + (e?.amount ?? 0), 0)

  const operators = (operatorsData?.data ?? []).map((o) => ({ value: o.id, label: o.phone ? `${o.name} · ${o.phone}` : o.name }))

  const updateLine = (i, field, value) => setLines((prev) => prev.map((l, idx) => idx === i ? { ...l, [field]: value } : l))
  // A new product starts on its default (first) scenario.
  const changeProduct = (i, productId) => setLines((prev) => prev.map((l, idx) => idx === i
    ? { ...l, product_id: productId, pricing_scenario_id: String(productById[productId]?.prices?.[0]?.pricing_scenario_id ?? '') }
    : l))
  const scenarioOptions = (product) => (product?.prices ?? []).map((p) => ({ value: p.pricing_scenario_id, label: p.scenario?.name ?? 'Scenario' }))
  const addLine = () => setLines((prev) => [...prev, emptyLine()])
  const removeLine = (i) => setLines((prev) => prev.filter((_, idx) => idx !== i))

  const onSubmit = handleSubmit((header) => {
    const validLines = lines.filter((l) => l.product_id && l.quantity)
    if (validLines.length === 0) { setLineError('Add at least one product line'); return }
    const short = validLines.find((l) => isShort(l.product_id))
    if (short) {
      const p = productById[short.product_id]
      setLineError(`Not enough stock for ${p?.name ?? 'this product'}: requested ${formatNumber(requestedByProduct[short.product_id])}, only ${formatNumber(stockFor(short.product_id))} ${p?.unit_of_measure ?? ''} available.`)
      return
    }
    setLineError('')
    mutation.mutate({
      ...header,
      advance_amount: Number(advance.amount || 0),
      advance_method: advance.method,
      advance_reference: advance.reference || undefined,
      details: validLines.map((l) => ({
        id: l.id,
        product_id: l.product_id,
        pricing_scenario_id: l.pricing_scenario_id || undefined,
        quantity: l.quantity,
        expected_return_date: l.expected_return_date || undefined,
      })),
    })
  })

  if (isEdit && loadingExisting) return <div className="h-64 animate-pulse rounded-xl bg-gray-100" />
  if (isEdit && existing?.lock_reason) {
    return (
      <div className="rounded-xl bg-amber-50 p-6 text-sm text-amber-800 ring-1 ring-amber-200">
        {existing.lock_reason}{' '}
        <button onClick={() => navigate(`/dispatches/${id}`)} className="font-medium underline">Back to dispatch</button>
      </div>
    )
  }

  return (
    <div>
      <nav className="mb-6 flex items-center gap-1.5 text-sm text-gray-500">
        <button onClick={() => navigate('/dispatches')} className="hover:text-gray-900">Dispatches</button>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{isEdit ? `Edit ${existing?.dispatch_number ?? ''}` : 'New Dispatch'}</span>
      </nav>
      <h1 className="mb-6 text-2xl font-bold text-gray-900">{isEdit ? `Edit ${existing?.dispatch_number ?? 'Dispatch'}` : 'New Dispatch'}</h1>

      <div className="space-y-5">
        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          <h2 className="mb-4 text-sm font-semibold text-gray-700">Dispatch Details</h2>
          <div className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Customer" name="customer_id" required options={customers} register={register} setValue={(n, v, o) => { setValue(n, v, o); setValue('project_id', '') }} watch={watch} error={errors.customer_id}
                quickAdd={{ label: 'customer', render: (p) => <QuickAddCustomer {...p} /> }} />
              <CustomSelect label="Project" name="project_id" required options={projects} register={register} setValue={setValue} watch={watch} error={errors.project_id}
                disabled={!customerId} placeholder={customerId ? 'Select project…' : 'Select customer first'}
                quickAdd={{ label: 'project', render: (p) => <QuickAddProject {...p} customerId={customerId} /> }} />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Source Location" name="source_location_id" required options={locations} register={register} setValue={setValue} watch={watch} error={errors.source_location_id} />
              <FormField label="Dispatch Date" name="dispatch_date" type="date" register={register} error={errors.dispatch_date} required />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormField label="Vehicle Number" name="vehicle_number" register={register} error={errors.vehicle_number} placeholder="e.g. KL 07 AB 1234" />
              <CustomSelect label="Operator" name="operator_id" options={operators} register={register} setValue={setValue} watch={watch} placeholder="Select operator (optional)"
                quickAdd={{ label: 'operator', render: (p) => <QuickAddOperator {...p} /> }} />
            </div>
            <FormField label="Remarks" name="remarks" type="textarea" register={register} error={errors.remarks} />
          </div>
        </div>

        <div className="rounded-xl bg-white shadow-sm ring-1 ring-gray-200 overflow-x-auto">
          <div className="border-b border-gray-100 px-6 py-4 flex items-center justify-between">
            <h2 className="text-sm font-semibold text-gray-700">Line Items</h2>
            <button type="button" onClick={addLine} className="flex items-center gap-1.5 rounded-lg border border-primary-300 px-3 py-1.5 text-xs font-medium text-primary-600 hover:bg-primary-50">
              <Plus className="h-3.5 w-3.5" /> Add Product
            </button>
          </div>
          <table className="scroll-table w-full text-sm">
            <thead className="bg-gray-50 border-b border-gray-100">
              <tr>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 min-w-[18rem]">Product</th>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 min-w-[11rem]">Scenario</th>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-24">Quantity</th>
                <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-24 whitespace-nowrap">Min Days</th>
                <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-28">Min Rate</th>
                <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-24">Per Day</th>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-40">Exp. Return Date</th>
                <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-32">Est. Amount</th>
                <th className="w-10" />
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-50">
              {lines.map((line, i) => {
                const product = productById[line.product_id]
                const rates = lineRates[i]
                const estimate = lineEstimates[i]
                const scenarios = scenarioOptions(product)
                return (
                <tr key={i}>
                  <td className="px-4 py-2">
                    <CustomSelect name={`line_product_${i}`} options={products} placeholder="Select product…"
                      register={() => ({})} setValue={(_, v) => changeProduct(i, v)}
                      watch={() => line.product_id} />
                    {line.product_id && stockFor(line.product_id) !== null && (
                      <p className={`mt-0.5 text-xs ${isShort(line.product_id) ? 'font-medium text-red-600' : 'text-gray-400'}`}>
                        In stock: {formatNumber(stockFor(line.product_id))} {product?.unit_of_measure}
                      </p>
                    )}
                  </td>
                  <td className="px-4 py-2">
                    {scenarios.length > 0 ? (
                      <CustomSelect name={`line_scenario_${i}`} options={scenarios} placeholder="Select scenario…"
                        register={() => ({})} setValue={(_, v) => updateLine(i, 'pricing_scenario_id', v)}
                        watch={() => line.pricing_scenario_id} />
                    ) : <span className="text-sm text-gray-300">{product ? 'Standard rates' : '—'}</span>}
                  </td>
                  <td className="px-4 py-2">
                    <input type="number" value={line.quantity} onChange={(e) => updateLine(i, 'quantity', e.target.value)} placeholder="0"
                      className={`w-full rounded-lg border ${line.product_id && isShort(line.product_id) ? 'border-red-400' : 'border-gray-300'} px-3 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500`} />
                  </td>
                  <td className="px-3 py-2 text-right tabular-nums text-gray-700">
                    {rates ? Number(rates.minimum_rental_days) : <span className="text-gray-300">—</span>}
                  </td>
                  <td className="px-3 py-2 text-right tabular-nums text-gray-700">
                    {rates ? formatRupees(rates.minimum_rental_amount) : <span className="text-gray-300">—</span>}
                  </td>
                  <td className="px-3 py-2 text-right tabular-nums text-gray-700">
                    {rates ? formatRupees(rates.addon_amount_per_day) : <span className="text-gray-300">—</span>}
                  </td>
                  <td className="px-4 py-2">
                    <input type="date" value={line.expected_return_date} onChange={(e) => updateLine(i, 'expected_return_date', e.target.value)}
                      className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500" />
                  </td>
                  <td className="px-3 py-2 text-right tabular-nums">
                    {estimate ? (
                      <>
                        <div className="font-medium text-gray-900">{formatRupees(estimate.amount)}</div>
                        <div className="text-xs text-gray-400">{estimate.days} day{estimate.days === 1 ? '' : 's'}</div>
                      </>
                    ) : <span className="text-gray-300">—</span>}
                  </td>
                  <td className="px-4 py-2 text-right">
                    <button type="button" onClick={() => removeLine(i)} disabled={lines.length === 1}
                      className="rounded p-1 text-gray-400 hover:text-red-500 disabled:opacity-30">
                      <Trash2 className="h-4 w-4" />
                    </button>
                  </td>
                </tr>
                )
              })}
            </tbody>
            {estimatedTotal > 0 && (
              <tfoot className="border-t border-gray-100 bg-gray-50">
                <tr>
                  <td colSpan={7} className="px-4 py-3 text-right">
                    <div className="text-xs font-semibold uppercase text-gray-500">Estimated Rental (excl. tax)</div>
                    <div className="text-xs text-gray-400">Final amount is calculated on actual return date</div>
                  </td>
                  <td className="px-3 py-3 text-right font-semibold tabular-nums text-gray-900">{formatRupees(estimatedTotal)}</td>
                  <td />
                </tr>
              </tfoot>
            )}
          </table>
          {lineError && <p className="px-6 py-3 text-sm text-red-600">{lineError}</p>}
        </div>

        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          <div className="mb-4">
            <h2 className="text-sm font-semibold text-gray-700">Advance Received</h2>
            <p className="mt-0.5 text-xs text-gray-400">Optional. Kept as the customer&apos;s credit for this site and adjusted on the bill when items are returned.</p>
          </div>
          <div className="grid gap-4 sm:grid-cols-3">
            <div>
              <label htmlFor="advance_amount" className="mb-1 block text-sm font-medium text-gray-700">Advance Amount</label>
              <div className="relative">
                <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400">₹</span>
                <input id="advance_amount" type="number" min="0" step="0.01" placeholder="0" value={advance.amount}
                  onChange={(e) => setAdvance((a) => ({ ...a, amount: e.target.value }))}
                  className="w-full rounded-lg border border-gray-300 py-2 pl-7 pr-3 text-sm tabular-nums focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500" />
              </div>
              {Number(existing?.advance_payment?.allocated_amount) > 0 && (
                <p className="mt-1 text-xs text-amber-700">{formatRupees(existing.advance_payment.allocated_amount)} already adjusted on a bill</p>
              )}
            </div>
            <div>
              <label htmlFor="advance_method" className="mb-1 block text-sm font-medium text-gray-700">Payment Method</label>
              <select id="advance_method" value={advance.method} onChange={(e) => setAdvance((a) => ({ ...a, method: e.target.value }))} disabled={!Number(advance.amount)}
                className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:bg-gray-50 disabled:text-gray-400">
                {ADVANCE_METHODS.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}
              </select>
            </div>
            <div>
              <label htmlFor="advance_reference" className="mb-1 block text-sm font-medium text-gray-700">Reference</label>
              <input id="advance_reference" type="text" placeholder="UPI / cheque no." value={advance.reference} disabled={!Number(advance.amount)}
                onChange={(e) => setAdvance((a) => ({ ...a, reference: e.target.value }))}
                className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 disabled:bg-gray-50 disabled:text-gray-400" />
            </div>
          </div>
        </div>

        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 flex justify-end">
          {mutation.error && <p className="mr-auto text-sm text-red-600">{apiErrorMessage(mutation.error)}</p>}
          <button type="button" onClick={onSubmit} disabled={mutation.isPending}
            className="flex items-center gap-2 rounded-lg bg-green-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-green-700 disabled:opacity-60">
            {mutation.isPending && <span className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" />}
            <Save className="h-4 w-4" /> {isEdit ? 'Save Changes' : 'Dispatch'}
          </button>
        </div>
      </div>
    </div>
  )
}
