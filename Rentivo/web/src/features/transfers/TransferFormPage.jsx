import { useState, useEffect } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { zodResolver } from '@hookform/resolvers/zod'
import { ChevronRight, Save } from 'lucide-react'
import { get, post } from '../../services/apiClient'
import FormField from '../../components/Form/FormField'
import CustomSelect from '../../components/Form/CustomSelect'
import { formatDate, formatNumber, apiErrorMessage } from '../../utils/format'

const schema = z.object({
  customer_id: z.string().min(1, 'Required'),
  from_project_id: z.string().min(1, 'Required'),
  to_project_id: z.string().min(1, 'Required'),
  transfer_date: z.string().min(1, 'Required'),
  vehicle_id: z.string().optional(),
  operator_id: z.string().optional(),
  remarks: z.string().optional(),
})

export default function TransferFormPage() {
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const qc = useQueryClient()
  const [lines, setLines] = useState([])
  const [lineError, setLineError] = useState('')

  const { register, handleSubmit, setValue, watch, formState: { errors } } = useForm({
    resolver: zodResolver(schema),
    // ?customer_id=&from_project_id= pre-fills the form (e.g. from the project closure pop-up).
    defaultValues: {
      transfer_date: new Date().toISOString().slice(0, 10),
      customer_id: searchParams.get('customer_id') ?? '',
      from_project_id: searchParams.get('from_project_id') ?? '',
    },
  })

  const customerId = watch('customer_id')
  const fromProjectId = watch('from_project_id')
  const toProjectId = watch('to_project_id')

  const { data: projectsData } = useQuery({ queryKey: ['projects-all', customerId], queryFn: () => get('/projects', { per_page: 500, customer_id: customerId }), enabled: !!customerId })
  const { data: customersData } = useQuery({ queryKey: ['customers-all'], queryFn: () => get('/customers', { per_page: 500 }) })
  const { data: vehiclesData } = useQuery({ queryKey: ['vehicles-all'], queryFn: () => get('/vehicles', { per_page: 200 }) })
  const { data: operatorsData } = useQuery({ queryKey: ['operators-all'], queryFn: () => get('/operators', { per_page: 200 }) })
  const { data: dispatchDetailsData } = useQuery({
    queryKey: ['dispatch-details-open', fromProjectId],
    queryFn: () => get('/dispatch-details', { project_id: fromProjectId }),
    enabled: !!fromProjectId,
  })

  useEffect(() => {
    const details = dispatchDetailsData?.data ?? []
    setLines(details.map((d) => ({
      source_dispatch_detail_id: d.id,
      product_id: d.product_id,
      product_name: d.product?.name ?? '',
      unit: d.product?.unit_of_measure ?? '',
      dispatch_ref: `${d.dispatch_number} · ${formatDate(d.dispatch_date)}`,
      dispatched_qty: d.dispatched_quantity ?? 0,
      pending_qty: d.pending_return_quantity ?? 0,
      max_qty: d.available_quantity,
      quantity_transferred: String(d.available_quantity),
      remarks: '',
      selected: false,
    })))
  }, [dispatchDetailsData])

  const updateLine = (i, field, value) => setLines((prev) => prev.map((l, idx) => idx === i ? { ...l, [field]: value } : l))
  const toggleLine = (i) => setLines((prev) => prev.map((l, idx) => idx === i
    ? { ...l, selected: !l.selected, quantity_transferred: !l.selected && !Number(l.quantity_transferred) ? String(l.max_qty) : l.quantity_transferred }
    : l))
  // Typing a quantity ticks the line; clearing it unticks.
  const changeQty = (i, value) => setLines((prev) => prev.map((l, idx) => idx === i ? { ...l, quantity_transferred: value, selected: Number(value) > 0 } : l))

  const projects = (projectsData?.data ?? []).map((p) => ({ value: p.id, label: p.name }))
  const fromProjects = projects.filter((p) => String(p.value) !== String(toProjectId))
  const toProjects = projects.filter((p) => String(p.value) !== String(fromProjectId))
  const customers = (customersData?.data ?? []).map((c) => ({ value: c.id, label: c.name }))
  const vehicles = (vehiclesData?.data ?? []).map((v) => ({ value: v.id, label: v.registration_number }))
  const operators = (operatorsData?.data ?? []).map((o) => ({ value: o.id, label: o.name }))

  const mutation = useMutation({
    mutationFn: (payload) => post('/transfers', payload),
    onSuccess: (saved) => {
      qc.invalidateQueries({ queryKey: ['transfers'] })
      qc.invalidateQueries({ queryKey: ['dispatch-details-open'] })
      navigate(saved?.id ? `/transfers/${saved.id}` : '/transfers')
    },
  })

  const onSubmit = handleSubmit((header) => {
    const selectedLines = lines.filter((l) => l.selected && l.quantity_transferred)
    if (selectedLines.length === 0) { setLineError('Select at least one item to transfer'); return }
    const over = selectedLines.find((l) => Number(l.quantity_transferred) > Number(l.max_qty))
    if (over) { setLineError(`${over.product_name} (${over.dispatch_ref}): only ${over.max_qty} at the source project`); return }
    setLineError('')
    mutation.mutate({
      ...header,
      details: selectedLines.map((l) => ({
        source_dispatch_detail_id: l.source_dispatch_detail_id,
        product_id: l.product_id,
        quantity_transferred: l.quantity_transferred,
        remarks: l.remarks || undefined,
      })),
    })
  })

  return (
    <div>
      <nav className="mb-6 flex items-center gap-1.5 text-sm text-gray-500">
        <button onClick={() => navigate('/transfers')} className="hover:text-gray-900">Transfers</button>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">New Transfer</span>
      </nav>
      <h1 className="mb-6 text-2xl font-bold text-gray-900">New Transfer</h1>

      <div className="space-y-5">
        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          <h2 className="mb-4 text-sm font-semibold text-gray-700">Transfer Details</h2>
          <div className="space-y-4">
            <CustomSelect label="Customer" name="customer_id" required options={customers} register={register} watch={watch} error={errors.customer_id}
              setValue={(n, v, o) => { setValue(n, v, o); setValue('from_project_id', ''); setValue('to_project_id', ''); setLines([]) }} />
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="From Project" name="from_project_id" required options={fromProjects} register={register} watch={watch} error={errors.from_project_id}
                setValue={(n, v, o) => { setValue(n, v, o); setLines([]) }}
                disabled={!customerId} placeholder={customerId ? 'Select project…' : 'Select customer first'} />
              <CustomSelect label="To Project" name="to_project_id" required options={toProjects} register={register} setValue={setValue} watch={watch} error={errors.to_project_id}
                disabled={!customerId} placeholder={customerId ? 'Select project…' : 'Select customer first'} />
            </div>
            {customerId && projects.length < 2 && (
              <p className="text-xs text-amber-700">This customer has only {projects.length} project. Transfers move equipment between two projects of the same customer.</p>
            )}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <FormField label="Transfer Date" name="transfer_date" type="date" register={register} error={errors.transfer_date} required />
              <CustomSelect label="Vehicle" name="vehicle_id" options={vehicles} register={register} setValue={setValue} watch={watch} placeholder="Select vehicle (optional)" />
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Operator" name="operator_id" options={operators} register={register} setValue={setValue} watch={watch} placeholder="Select operator (optional)" />
              <FormField label="Remarks" name="remarks" register={register} error={errors.remarks} />
            </div>
          </div>
        </div>

        <div className="rounded-xl bg-white shadow-sm ring-1 ring-gray-200 overflow-x-auto">
          <div className="border-b border-gray-100 px-6 py-4">
            <h2 className="text-sm font-semibold text-gray-700">Items to Transfer</h2>
            {!fromProjectId && <p className="mt-1 text-xs text-gray-400">Select a source project to load dispatched items</p>}
          </div>
          {lines.length === 0 && fromProjectId ? (
            <p className="px-6 py-8 text-center text-sm text-gray-400">No equipment is currently out at this project</p>
          ) : (
            <table className="stack-table w-full text-sm">
              <thead className="bg-gray-50 border-b border-gray-100">
                <tr>
                  <th className="w-10 px-4 py-3" />
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500">Product</th>
                  <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-24">Dispatched</th>
                  <th className="px-3 py-3 text-right text-xs font-semibold uppercase text-gray-500 w-28">At Site</th>
                  <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-32">Qty Transfer</th>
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
                    <td className="px-3 py-2 text-right tabular-nums text-gray-500">{formatNumber(line.dispatched_qty)}</td>
                    <td className="px-3 py-2 text-right tabular-nums">
                      <span className="font-semibold text-gray-900">{formatNumber(line.max_qty)}</span> <span className="text-gray-400">{line.unit}</span>
                      {line.pending_qty > 0 && <div className="text-xs text-amber-600">{formatNumber(line.pending_qty)} on unposted returns</div>}
                    </td>
                    <td className="px-4 py-2">
                      <input type="number" value={line.quantity_transferred} onChange={(e) => changeQty(i, e.target.value)}
                        max={line.max_qty} min="0.001" placeholder="0"
                        className={`w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm tabular-nums focus:border-primary-500 focus:outline-none focus:ring-1 focus:ring-primary-500 ${line.selected ? 'text-gray-900' : 'text-gray-400'}`} />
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

        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200 flex justify-end">
          {mutation.error && <p className="mr-auto text-sm text-red-600">{apiErrorMessage(mutation.error)}</p>}
          <button type="button" onClick={onSubmit} disabled={mutation.isPending}
            className="flex items-center gap-2 rounded-lg bg-primary-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60">
            {mutation.isPending && <span className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" />}
            <Save className="h-4 w-4" /> Transfer Items
          </button>
        </div>
      </div>
    </div>
  )
}
