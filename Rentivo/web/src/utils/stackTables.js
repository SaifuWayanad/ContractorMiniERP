/**
 * Labels every cell of a .stack-table with its column heading (data-label) so the
 * phone layout in index.css can show "HEADING  value" rows. Runs whenever the DOM changes.
 */
const labelTables = () => {
  document.querySelectorAll('table.stack-table').forEach((table) => {
    const headings = []
    table.querySelectorAll(':scope > thead > tr:last-child > th').forEach((th) => {
      for (let i = 0; i < (th.colSpan || 1); i++) headings.push(th.textContent.trim())
    })
    table.querySelectorAll(':scope > tbody > tr').forEach((tr) => {
      let column = 0
      Array.from(tr.children).forEach((td) => {
        const label = (td.colSpan || 1) > 1 ? '' : headings[column] ?? ''
        if (td.dataset.label !== label) td.dataset.label = label
        column += td.colSpan || 1
      })
    })
  })
}

export function startStackTableLabels() {
  let queued = false
  const schedule = () => {
    if (queued) return
    queued = true
    requestAnimationFrame(() => {
      queued = false
      labelTables()
    })
  }
  new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true, characterData: true })
  schedule()
}
