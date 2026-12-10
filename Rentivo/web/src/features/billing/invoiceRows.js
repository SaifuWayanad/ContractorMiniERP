/**
 * One row per returned item (an item can span several rental periods, e.g. after a
 * transfer). `standard` = calculated rental before any discount; `final` = what was charged.
 * `unitDays` = pieces × days, so amount ÷ unitDays is the rate per piece per day.
 */
export const itemRows = (details) => {
  const byItem = new Map()
  details.forEach((d) => {
    const key = d.return_detail_id ?? `line-${d.id}`
    const row = byItem.get(key) ?? {
      id: key, description: d.description_snapshot, code: d.product?.code,
      start: null, end: null, quantity: 0, days: [], rates: [], tax: 0, standard: 0, final: 0,
      unitDays: 0, dispatches: [], note: d.return_detail?.remarks ?? '',
    }
    row.quantity += Number(d.quantity)
    row.days.push(d.rental_days)
    row.unitDays += Number(d.quantity) * Number(d.rental_days)
    const dc = d.dispatch_detail?.dispatch?.dispatch_number
    if (dc && !row.dispatches.includes(dc)) row.dispatches.push(dc)
    row.rates.push(Number(d.unit_amount))
    row.tax += Number(d.tax_amount)
    row.standard += Number(d.line_amount) + Number(d.tax_amount)
    row.final += Number(d.total_amount)
    const start = d.rental_period?.rental_start_date
    const end = d.rental_period?.rental_end_date
    if (start && (!row.start || start < row.start)) row.start = start
    if (end && (!row.end || end > row.end)) row.end = end
    byItem.set(key, row)
  })
  return [...byItem.values()]
}

export const unique = (values) => [...new Set(values)]
