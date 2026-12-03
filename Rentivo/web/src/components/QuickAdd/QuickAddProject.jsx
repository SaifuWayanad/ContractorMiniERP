import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { get, post } from '../../services/apiClient'
import Modal from '../Modal/Modal'
import FormField from '../Form/FormField'
import CustomSelect from '../Form/CustomSelect'

/**
 * @param {string|number} [customerId]   Pre-selects and locks the customer (e.g. from a dispatch form).
 */
export default function QuickAddProject({ isOpen, onClose, onSuccess, customerId }) {
  const qc = useQueryClient()
  const defaults = {
    customer_id: customerId ? String(customerId) : '',
    start_date: new Date().toISOString().slice(0, 10),
  }
  const { register, handleSubmit, reset, setValue, watch, formState: { errors } } = useForm({ defaultValues: defaults })

  const { data: customersData } = useQuery({
    queryKey: ['customers-all'],
    queryFn: () => get('/customers', { per_page: 500, status: 'ACTIVE' }),
    enabled: isOpen,
  })

  const mutation = useMutation({
    mutationFn: (data) => post('/projects', data),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['projects-all'] })
      qc.invalidateQueries({ queryKey: ['projects'] })
      onSuccess(res)
      reset(defaults)
    },
  })

  const handleClose = () => { reset(defaults); mutation.reset(); onClose() }
  const customers = customersData?.data ?? []
  const fieldErrors = mutation.error?.response?.data?.errors ?? {}
  const serverError = (field) => (fieldErrors[field] ? { message: fieldErrors[field][0] } : undefined)

  return (
    <Modal
      isOpen={isOpen}
      onClose={handleClose}
      title="Quick Add Project"
      size="lg"
      onConfirm={handleSubmit((d) => mutation.mutate(d))}
      confirmLabel="Add Project"
      loading={mutation.isPending}
    >
      <form className="space-y-3">
        <CustomSelect
          label="Customer" name="customer_id" required
          options={customers.map((c) => ({ value: c.id, label: c.name }))}
          register={(n) => register(n, { required: 'Required' })} setValue={setValue} watch={watch}
          error={errors.customer_id ?? serverError('customer_id')}
          disabled={!!customerId}
        />
        <FormField label="Name" name="name" register={(n) => register(n, { required: 'Required' })} error={errors.name ?? serverError('name')} required />
        <FormField label="Site Address" name="site_address" register={register} error={serverError('site_address')} />
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <FormField label="Start Date" name="start_date" type="date" register={(n) => register(n, { required: 'Required' })} error={errors.start_date ?? serverError('start_date')} required />
        </div>
        {mutation.error && !Object.keys(fieldErrors).length && (
          <p className="text-sm text-red-600">{mutation.error.response?.data?.message ?? 'Save failed'}</p>
        )}
      </form>
    </Modal>
  )
}
