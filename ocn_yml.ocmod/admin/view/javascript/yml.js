(() => {
  'use strict'

  const editor = document.getElementById('ocn-yml-editor')
  if (!editor) return

  // Kit observes hidden to reload history and backups when their tab becomes active.
  const panels = editor.querySelectorAll(':scope > .tab-content > [role="tabpanel"]')
  editor.querySelector('[role="tablist"]').addEventListener('shown.bs.tab', event => {
    for (const panel of panels) panel.hidden = panel.id !== event.target.getAttribute('aria-controls')
  })

  const reset = document.querySelector('[data-settings-reset]')
  reset.addEventListener('click', () => {
    if (document.querySelector('button[form="form-feed"][type="submit"]:disabled')) return
    if (window.confirm(reset.dataset.confirm)) location.reload()
  })

  const refresh = editor.querySelector('#button-refresh')
  refresh.addEventListener('click', async () => {
    refresh.disabled = true
    const alert = document.createElement('div')
    alert.className = 'alert alert-danger alert-dismissible'
    alert.setAttribute('role', 'alert')
    try {
      const response = await fetch(refresh.dataset.url, { cache: 'no-store' })
      const data = await response.json()
      if (!response.ok || !(data.success || data.error)) throw new Error()
      if (!data.error) alert.classList.replace('alert-danger', 'alert-success')
      alert.textContent = data.error || data.success
    } catch {
      alert.textContent = refresh.dataset.failure
    } finally {
      refresh.disabled = false
    }
    const close = document.createElement('button')
    close.type = 'button'
    close.className = 'btn-close'
    close.dataset.bsDismiss = 'alert'
    alert.append(close)
    document.getElementById('alert').prepend(alert)
  })
})()
