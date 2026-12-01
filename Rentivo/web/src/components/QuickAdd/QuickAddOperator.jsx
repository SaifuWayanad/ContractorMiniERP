import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { post } from '../../services/apiClient'
import Modal from '../Modal/Modal'
import FormField from '../Form/FormField'

const RULES = {
  name: { required: 'Name is required', validate: (v) => v.trim() !== '' || 'Name is required' },
  phone: { required: 'Phone is required', pattern: { value: /^[0-9+\-\s()]{6,20}$/, message: 'Enter a valid phone number' } },
}

export default function QuickAddOperator({ isOpen, onClose, onSuccess }) {
  const qc = useQueryClient()
  const { register, handleSubmit, reset, formState: { errors } } = useForm()

  const mutation = useMutation({
    mutationFn: (data) => post('/operators', { ...data, status: 'ACTIVE', is_active: true }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['operators-all'] })
      onSuccess(res)
      reset()
    },
  })

  const withRules = (name) => register(name, RULES[name])
  const handleClose = () => { reset(); mutation.reset(); onClose() }

  return (
    <Modal
      isOpen={isOpen}
      onClose={handleClose}
      title="Quick Add Operator"
      onConfirm={handleSubmit((d) => mutation.mutate(d))}
      confirmLabel="Add Operator"
      loading={mutation.isPending}
    >
      <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); handleSubmit((d) => mutation.mutate(d))() }}>
        <FormField label="Name" name="name" register={withRules} error={errors.name} required />
        <FormField label="Phone" name="phone" type="tel" register={withRules} error={errors.phone} required placeholder="e.g. 98470 12345" />
        {mutation.error && (
          <p className="text-sm text-red-600">{mutation.error.response?.data?.message ?? 'Save failed'}</p>
        )}
      </form>
    </Modal>
  )
}
