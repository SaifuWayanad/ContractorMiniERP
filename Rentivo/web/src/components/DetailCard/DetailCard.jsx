import { cn } from '../../utils/cn'

/** White card with an optional title bar, used on document detail pages. */
export function Card({ title, actions, children, className, bodyClassName }) {
  return (
    <section className={cn('rounded-xl bg-white shadow-sm ring-1 ring-gray-200', className)}>
      {title && (
        <div className="flex items-center justify-between border-b border-gray-100 px-5 py-3.5">
          <h2 className="text-sm font-semibold text-gray-900">{title}</h2>
          {actions}
        </div>
      )}
      <div className={cn('p-5', bodyClassName)}>{children}</div>
    </section>
  )
}

/** Icon + label + value row for a `<dl>` of document details. */
export function InfoRow({ icon: Icon, label, children, className }) {
  return (
    <div className={cn('flex gap-3', className)}>
      <div className="mt-0.5 flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg bg-gray-50 text-gray-400 ring-1 ring-gray-100">
        <Icon className="h-4 w-4" />
      </div>
      <div className="min-w-0">
        <dt className="text-xs font-medium uppercase tracking-wide text-gray-400">{label}</dt>
        <dd className="mt-0.5 text-sm text-gray-900">{children}</dd>
      </div>
    </div>
  )
}
