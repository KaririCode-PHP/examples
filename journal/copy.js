'use strict'
;(() => {
  const t = (en, pt) => (document.documentElement.lang.toLowerCase() === 'pt-br' ? pt : en)
  for (const button of document.querySelectorAll('.snippet button.copy')) {
    button.hidden = false
    button.onclick = async () => {
      const code = button.closest('.snippet').querySelector('code')
      try {
        await navigator.clipboard.writeText(code.textContent)
        button.textContent = t('Copied', 'Copiado')
      } catch {
        window.getSelection()?.selectAllChildren(code)
        button.textContent = t('Selected', 'Selecionado')
      }
      setTimeout(() => (button.textContent = t('Copy', 'Copiar')), 2200)
    }
  }
})()
