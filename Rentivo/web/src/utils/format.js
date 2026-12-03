/** Formats an API date/datetime ("2026-11-20" or "2026-11-20T00:00:00.000000Z") as dd/mm/yyyy. */
export const formatDate = (value) => {
  if (!value) return '—'
  const [year, month, day] = String(value).slice(0, 10).split('-')
  return day && month && year ? `${day}/${month}/${year}` : String(value)
}

/** Extracts a readable message from an axios error (Laravel validation or plain message). */
export const apiErrorMessage = (error) => {
  const data = error?.response?.data
  const firstFieldError = data?.errors ? Object.values(data.errors).flat()[0] : null
  return firstFieldError ?? data?.message ?? error?.message ?? 'Something went wrong'
}

/** Formats a decimal string like "100.000" as "100" (keeps real fractions, Indian grouping). */
export const formatNumber = (value) =>
  value === null || value === undefined || value === '' ? '—' : Number(value).toLocaleString('en-IN', { maximumFractionDigits: 3 })

/** Formats an amount as ₹1,23,456 or ₹15.50. */
export const formatRupees = (value) =>
  value === null || value === undefined || value === '' ? '—' : `₹${Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2 })}`

/** Formats an API datetime as "20/11/2026, 4:05 pm". */
export const formatDateTime = (value) => {
  if (!value) return '—'
  const date = new Date(value)
  return Number.isNaN(date.getTime())
    ? String(value)
    : date.toLocaleString('en-IN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: 'numeric', minute: '2-digit' })
}
