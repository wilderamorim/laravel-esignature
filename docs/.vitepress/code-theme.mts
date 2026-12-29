import type { MarkdownOptions } from 'vitepress'

type Inks = { text: string; muted: string; blue: string; green: string; red: string }

/** Code is written with the four inks of a four-colour pen, plus a pencil for the comments. */
function pen(name: string, type: 'light' | 'dark', background: string, inks: Inks) {
  const ink = (foreground: string, scope: string[], fontStyle?: string) => ({ scope, settings: { foreground, fontStyle } })

  return {
    name,
    type,
    colors: { 'editor.background': background, 'editor.foreground': inks.text },
    settings: [
      { settings: { foreground: inks.text, background } },
      ink(inks.muted, ['comment', 'punctuation.definition.comment'], 'italic'),
      ink(inks.red, ['keyword', 'storage', 'constant.language', 'constant.numeric', 'markup.deleted', 'invalid']),
      ink(inks.blue, [
        'entity.name.function',
        'support.function',
        'support.class',
        'entity.name.type',
        'entity.name.tag',
        'support.type.property-name',
        'entity.other.inherited-class',
        'markup.heading',
      ]),
      ink(inks.green, ['string', 'punctuation.definition.string', 'constant.other.symbol', 'markup.inserted']),
      ink(inks.text, [
        'variable',
        'keyword.operator',
        'punctuation',
        'support.other.namespace',
        'entity.name.type.namespace',
        'storage.modifier.import',
      ]),
    ],
  }
}

export const codeTheme: MarkdownOptions['theme'] = {
  light: pen('pen-light', 'light', '#f7f9fe', {
    text: '#161b33',
    muted: '#555c7a',
    blue: '#1d3fbb',
    green: '#0b6637',
    red: '#a81c3b',
  }),
  dark: pen('pen-dark', 'dark', '#0f1329', {
    text: '#e3e7fa',
    muted: '#8f98c4',
    blue: '#a3b8ff',
    green: '#8edcab',
    red: '#ff9fb2',
  }),
}
