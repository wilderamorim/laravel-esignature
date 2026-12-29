import type { MarkdownOptions } from 'vitepress'
import { codeTheme } from './code-theme.mts'

type Markdown = Parameters<NonNullable<MarkdownOptions['config']>>[0]

// VitePress writes these words into the page while it builds, in one language for the whole site. Replacing them depends
// on the exact text and token names of VitePress 1.6.4: check the Portuguese pages when it is updated.
const blocks: Record<string, { en: string; pt: string }> = {
  tip: { en: 'Tip', pt: 'Dica' },
  note: { en: 'Note', pt: 'Nota' },
  info: { en: 'Info', pt: 'Informação' },
  important: { en: 'Important', pt: 'Importante' },
  warning: { en: 'Warning', pt: 'Atenção' },
  caution: { en: 'Caution', pt: 'Cuidado' },
  danger: { en: 'Danger', pt: 'Perigo' },
  details: { en: 'Details', pt: 'Detalhes' },
}
const copyCode = { en: 'Copy code', pt: 'Copiar código' }
const table = { en: 'Table', pt: 'Tabela' }

const languageOf = (env: { relativePath?: string }) => (env.relativePath?.startsWith('pt/') ? 'pt' : 'en')

function translateInterface(md: Markdown): void {
  md.core.ruler.push('interface_words', (state) => {
    const language = languageOf(state.env)

    for (const token of state.tokens) {
      // A block without a title of its own: "::: tip" and "> [!TIP]".
      const container = token.type.match(/^container_(\w+)_open$/)?.[1] ?? ''

      if (container in blocks && token.info.trim() === container) {
        token.info = `${container} ${blocks[container][language]}`
      }

      if (token.type === 'github_alert_open' && token.meta.title === token.meta.type.toUpperCase()) {
        token.meta.title = blocks[token.meta.type][language]
      }

      for (const child of token.children ?? []) {
        const label = child.attrGet('aria-label')

        if (language === 'pt' && label?.startsWith('Permalink to ')) {
          child.attrSet('aria-label', label.replace('Permalink to ', 'Link para '))
        }
      }
    }
  })

  const fence = md.renderer.rules.fence!

  md.renderer.rules.fence = (tokens, index, options, env, self) =>
    fence(tokens, index, options, env, self).replace(`title="${copyCode.en}"`, `title="${copyCode[languageOf(env)]}"`)
}

/** The table scrolls inside a box, so that it keeps its own layout and its meaning for screen readers. */
function wrapTables(md: Markdown): void {
  md.renderer.rules.table_open = (_tokens, _index, _options, env) =>
    `<div class="table-sheet" role="region" aria-label="${table[languageOf(env)]}" tabindex="0"><table>\n`
  md.renderer.rules.table_close = () => '</table></div>\n'
}

export const markdown: MarkdownOptions = {
  theme: codeTheme,
  codeCopyButtonTitle: copyCode.en,
  config: (md) => {
    translateInterface(md)
    wrapTables(md)
  },
}
