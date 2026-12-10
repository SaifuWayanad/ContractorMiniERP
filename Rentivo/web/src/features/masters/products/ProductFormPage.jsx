import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm, useFieldArray } from 'react-hook-form'
import { z } from 'zod'
import { zodResolver } from '@hookform/resolvers/zod'
import { ChevronRight, Plus, Save, Trash2 } from 'lucide-react'
import { get, post, put } from '../../../services/apiClient'
import { nullsToEmpty } from '../../../utils/formValues'
import FormField from '../../../components/Form/FormField'
import CustomSelect from '../../../components/Form/CustomSelect'
import QuickAddCategory from '../../../components/QuickAdd/QuickAddCategory'
import QuickAddUOM from '../../../components/QuickAdd/QuickAddUOM'
import QuickAddScenario from '../../../components/QuickAdd/QuickAddScenario'

const DEFAULT_UOM = [
  { value: 'Days', label: 'Days' },
  { value: 'Hours', label: 'Hours' },
  { value: 'Weeks', label: 'Weeks' },
  { value: 'Months', label: 'Months' },
  { value: 'Nos', label: 'Nos' },
  { value: 'Sets', label: 'Sets' },
  { value: 'Trips', label: 'Trips' },
]

const schema = z.object({
  category_id: z.string().optional(),
  code: z.string().optional(),
  name: z.string().min(1, 'Required'),
  description: z.string().optional(),
  unit_of_measure: z.string().optional(),
  tracking_method: z.enum(['QUANTITY', 'SERIALIZED']).default('QUANTITY'),
  purchase_rate: z.string().optional()
    .refine((v) => !v || Number(v) >= 0, 'Must be 0 or more'),
  prices: z.array(z.object({
    pricing_scenario_id: z.string().min(1, 'Select a scenario'),
    minimum_rental_days: z.coerce.string().min(1, 'Required'),
    minimum_rental_amount: z.coerce.string().min(1, 'Required'),
    addon_amount_per_day: z.coerce.string().min(1, 'Required'),
  })).min(1, 'Add at least one pricing row')
    .refine((rows) => {
      const chosen = rows.map((r) => r.pricing_scenario_id).filter(Boolean)
      return new Set(chosen).size === chosen.length
    }, 'Each scenario can be used only once'),
  is_active: z.boolean().default(true),
})

const EMPTY_PRICE = { pricing_scenario_id: '', minimum_rental_days: '1', minimum_rental_amount: '0', addon_amount_per_day: '0' }

const toPriceRow = (row) => ({
  pricing_scenario_id: String(row.pricing_scenario_id),
  minimum_rental_days: String(Number(row.minimum_rental_days)),
  minimum_rental_amount: String(Number(row.minimum_rental_amount)),
  addon_amount_per_day: String(Number(row.addon_amount_per_day)),
})

export default function ProductFormPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const isEdit = Boolean(id)
  const [uomOptions, setUomOptions] = useState(DEFAULT_UOM)

  const { data: existing, isLoading } = useQuery({
    queryKey: ['product', id],
    queryFn: () => get(`/products/${id}`),
    enabled: isEdit,
  })

  const { data: categoriesData } = useQuery({
    queryKey: ['categories-all'],
    queryFn: () => get('/categories', { per_page: 200 }),
  })

  const { data: scenariosData } = useQuery({
    queryKey: ['pricing-scenarios-all'],
    queryFn: () => get('/pricing-scenarios', { per_page: 200 }),
  })

  const { register, control, handleSubmit, reset, setValue, watch, formState: { errors } } = useForm({
    resolver: zodResolver(schema),
    defaultValues: { tracking_method: 'QUANTITY', prices: [EMPTY_PRICE], is_active: true },
  })
  const { fields: priceFields, append: appendPrice, remove: removePrice } = useFieldArray({ control, name: 'prices' })

  useEffect(() => {
    if (existing) {
      const p = existing.data ?? existing
      // Ensure current UOM value exists in options
      if (p.unit_of_measure && !uomOptions.find((o) => o.value === p.unit_of_measure)) {
        setUomOptions((prev) => [...prev, { value: p.unit_of_measure, label: p.unit_of_measure }])
      }
      // Products saved before scenarios existed fall back to their single default price.
      const prices = p.prices?.length
        ? p.prices.map(toPriceRow)
        : [{ ...toPriceRow({ ...p, pricing_scenario_id: '' }), pricing_scenario_id: '' }]
      reset({ ...nullsToEmpty(p), category_id: p.category_id ? String(p.category_id) : '', prices })
    }
  }, [existing, reset])

  const mutation = useMutation({
    mutationFn: (payload) => isEdit ? put(`/products/${id}`, payload) : post('/products', payload),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['products'] }); navigate('/masters/products') },
  })

  const categories = (categoriesData?.data ?? []).map((c) => ({ value: c.id, label: c.name }))
  const scenarios = (scenariosData?.data ?? []).map((sc) => ({ value: sc.id, label: sc.name, isActive: sc.is_active }))
  const priceRows = watch('prices') ?? []
  const scenarioOptionsFor = (index) => {
    const usedElsewhere = new Set(priceRows.filter((_, i) => i !== index).map((r) => String(r.pricing_scenario_id)))
    const current = String(priceRows[index]?.pricing_scenario_id ?? '')
    return scenarios.filter((o) => !usedElsewhere.has(String(o.value)) && (o.isActive || String(o.value) === current))
  }
  const pricesError = errors.prices?.message ?? errors.prices?.root?.message

  const handleUomQuickAdd = (item, originalOnSuccess) => {
    setUomOptions((prev) =>
      prev.find((o) => o.value === item.id) ? prev : [...prev, { value: item.id, label: item.name }]
    )
    originalOnSuccess(item)
  }

  if (isEdit && isLoading) return <div className="animate-pulse h-8 w-48 rounded bg-gray-200" />

  return (
    <div>
      <nav className="mb-6 flex items-center gap-1.5 text-sm text-gray-500">
        <button onClick={() => navigate('/masters/products')} className="hover:text-gray-900">Products</button>
        <ChevronRight className="h-3.5 w-3.5" />
        <span className="text-gray-900">{isEdit ? 'Edit Product' : 'New Product'}</span>
      </nav>
      <h1 className="mb-6 text-2xl font-bold text-gray-900">{isEdit ? 'Edit Product' : 'New Product'}</h1>

      <div className="space-y-5">
        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          <h2 className="mb-4 text-sm font-semibold text-gray-700">General Information</h2>
          <div className="space-y-4">
            {/* Row 1: Category + Code */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Category" name="category_id" options={categories} register={register} setValue={setValue} watch={watch} error={errors.category_id}
                quickAdd={{ label: 'category', render: (props) => <QuickAddCategory {...props} /> }} />
              <FormField label="Code" name="code" register={register} error={errors.code} readOnly tabIndex={-1} placeholder="Auto-generated" />
            </div>
            {/* Row 2: Unit of Measure + Name */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect
                label="Unit of Measure"
                name="unit_of_measure"
                options={uomOptions}
                register={register}
                setValue={setValue}
                watch={watch}
                error={errors.unit_of_measure}
                quickAdd={{
                  label: 'unit',
                  render: ({ isOpen, onClose, onSuccess }) => (
                    <QuickAddUOM
                      isOpen={isOpen}
                      onClose={onClose}
                      onSuccess={(item) => handleUomQuickAdd(item, onSuccess)}
                    />
                  ),
                }}
              />
              <FormField label="Name" name="name" register={register} error={errors.name} required />
            </div>
            <FormField label="Description" name="description" type="textarea" register={register} error={errors.description} />
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <CustomSelect label="Tracking Method" name="tracking_method"
                options={[{ value: 'QUANTITY', label: 'Quantity' }, { value: 'SERIALIZED', label: 'Serialized' }]}
                register={register} setValue={setValue} watch={watch} />
              <FormField label="Purchase Rate (₹ per unit)" name="purchase_rate" type="number" min="0" step="any"
                placeholder="What one unit cost to buy" register={register} error={errors.purchase_rate} />
            </div>
          </div>
        </div>

        <div className="rounded-xl bg-white shadow-sm ring-1 ring-gray-200 overflow-x-auto">
          <div className="border-b border-gray-100 px-6 py-4 flex items-center justify-between">
            <div>
              <h2 className="text-sm font-semibold text-gray-700">Rental Pricing</h2>
              <p className="mt-0.5 text-xs text-gray-400">One row per scenario. The first row is the default price used on dispatches.</p>
            </div>
            <button type="button" onClick={() => appendPrice(EMPTY_PRICE)}
              className="flex items-center gap-1.5 rounded-lg border border-primary-300 px-3 py-1.5 text-xs font-medium text-primary-600 hover:bg-primary-50">
              <Plus className="h-3.5 w-3.5" /> Add Scenario
            </button>
          </div>
          <table className="scroll-table w-full text-sm">
            <thead className="bg-gray-50 border-b border-gray-100">
              <tr>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 min-w-[16rem]">Scenario</th>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-36 whitespace-nowrap">Min Rental Days</th>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-44 whitespace-nowrap">Min Rental Amount (₹)</th>
                <th className="px-4 py-3 text-left text-xs font-semibold uppercase text-gray-500 w-40 whitespace-nowrap">Add-on per Day (₹)</th>
                <th className="w-12" />
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-50">
              {priceFields.map((field, i) => {
                const rowErrors = errors.prices?.[i]
                return (
                  <tr key={field.id}>
                    <td className="px-4 py-2 align-top">
                      <div className="flex items-start gap-2">
                        <div className="flex-1">
                          <CustomSelect name={`prices.${i}.pricing_scenario_id`} options={scenarioOptionsFor(i)} placeholder="Select scenario…"
                            register={register} setValue={setValue} watch={watch} error={rowErrors?.pricing_scenario_id}
                            quickAdd={{ label: 'scenario', render: (props) => <QuickAddScenario {...props} /> }} />
                        </div>
                        {i === 0 && <span className="mt-2 rounded-full bg-primary-50 px-2 py-0.5 text-[11px] font-medium text-primary-700">Default</span>}
                      </div>
                    </td>
                    <td className="px-4 py-2 align-top">
                      <FormField name={`prices.${i}.minimum_rental_days`} type="number" min="0" step="any" register={register} error={rowErrors?.minimum_rental_days} />
                    </td>
                    <td className="px-4 py-2 align-top">
                      <FormField name={`prices.${i}.minimum_rental_amount`} type="number" min="0" step="any" register={register} error={rowErrors?.minimum_rental_amount} />
                    </td>
                    <td className="px-4 py-2 align-top">
                      <FormField name={`prices.${i}.addon_amount_per_day`} type="number" min="0" step="any" register={register} error={rowErrors?.addon_amount_per_day} />
                    </td>
                    <td className="px-3 py-2 align-top text-right">
                      <button type="button" onClick={() => removePrice(i)} disabled={priceFields.length === 1} title="Remove row"
                        className="mt-1 rounded p-1 text-gray-400 hover:text-red-500 disabled:opacity-30">
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
          {pricesError && <p className="px-6 py-3 text-sm text-red-600">{pricesError}</p>}
        </div>

        <div className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-200">
          <div className="space-y-4">
            <div className="flex items-center gap-2">
              <input type="checkbox" id="is_active" {...register('is_active')} className="h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
              <label htmlFor="is_active" className="text-sm text-gray-700">Active</label>
            </div>
            {mutation.error && <p className="text-sm text-red-600">{mutation.error.response?.data?.message ?? 'Save failed'}</p>}
            <div className="border-t border-gray-100 pt-4 flex justify-end">
              <button type="button" onClick={handleSubmit((d) => mutation.mutate(d))} disabled={mutation.isPending}
                className="flex items-center gap-2 rounded-lg bg-primary-600 px-6 py-2.5 text-sm font-semibold text-white hover:bg-primary-700 disabled:opacity-60">
                {mutation.isPending && <span className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent" />}
                <Save className="h-4 w-4" />{isEdit ? 'Update Product' : 'Create Product'}
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}
