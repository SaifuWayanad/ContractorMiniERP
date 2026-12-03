import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { post } from '../../services/apiClient'
import Modal from '../Modal/Modal'
import FormField from '../Form/FormField'

export default function QuickAddScenario({ isOpen, onClose, onSuccess }) {
  const qc = useQueryClient()
  const { register, handleSubmit, reset, formState: { errors } } = useForm()

  const mutation = useMutation({
    mutationFn: (data) => post('/pricing-scenarios', { ...data, is_active: true }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['pricing-scenarios-all'] })
      onSuccess(res)
      reset()
    },
  })

  const handleClose = () => { reset(); mutation.reset(); onClose() }

  return (
    <Modal
      isOpen={isOpen}
      onClose={handleClose}
      title="Quick Add Scenario"
      onConfirm={handleSubmit((d) => mutation.mutate(d))}
      confirmLabel="Add Scenario"
      loading={mutation.isPending}
    >
      <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); handleSubmit((d) => mutation.mutate(d))() }}>
        <FormField label="Name" name="name" register={register} error={errors.name} required
          placeholder="e.g. Standard, Long term, Weekend" />
        {mutation.error && (
          <p className="text-sm text-red-600">{mutation.error.response?.data?.message ?? 'Save failed'}</p>
        )}
      </form>
    </Modal>
  )
}
