import { readFileSync } from 'node:fs'
import { defineConfig, type DefaultTheme, type HeadConfig } from 'vitepress'
import { markdown } from './markdown.mts'
import { themeColor } from './theme/theme-color'

const repository = 'https://github.com/wilderamorim/laravel-esignature'
const base = '/laravel-esignature/'
const site = `https://wilderamorim.github.io${base}`

// The structured data of this site, written with "composer docs".
const structuredData: Record<string, string> = JSON.parse(
  readFileSync(new URL('../parts/site.json', import.meta.url), 'utf8'),
)

function sidebar(
  prefix: string,
  text: Record<
    | 'start' | 'gettingStarted' | 'choosing' | 'using' | 'requests' | 'submitting' | 'status' | 'webhooks' | 'errors' | 'providers'
    | 'capabilities'
    | 'project' | 'configuration' | 'testing' | 'customDriver' | 'about' | 'limitations',
    string
  >,
): DefaultTheme.SidebarItem[] {
  const page = (label: string, name: string) => ({ text: label, link: `${prefix}/guide/${name}` })

  return [
    { text: text.start, items: [page(text.gettingStarted, 'getting-started'), page(text.choosing, 'choosing-a-provider')] },
    {
      text: text.using,
      items: [
        page(text.requests, 'requests'),
        page(text.submitting, 'submitting'),
        page(text.status, 'status-and-download'),
        page(text.webhooks, 'webhooks'),
        page(text.errors, 'errors'),
      ],
    },
    { text: text.providers, items: [page(text.capabilities, 'capabilities'), page('Autentique', 'autentique')] },
    {
      text: text.project,
      items: [
        page(text.configuration, 'configuration'),
        page(text.testing, 'testing'),
        page(text.customDriver, 'custom-driver'),
      ],
    },
    { text: text.about, items: [page(text.limitations, 'limitations')] },
  ]
}

const search: DefaultTheme.LocalSearchOptions = {
  locales: {
    pt: {
      translations: {
        button: { buttonText: 'Buscar', buttonAriaLabel: 'Buscar' },
        modal: {
          displayDetails: 'Mostrar detalhes',
          resetButtonTitle: 'Limpar busca',
          backButtonTitle: 'Fechar busca',
          noResultsText: 'Nenhum resultado para',
          footer: {
            selectText: 'abrir',
            selectKeyAriaLabel: 'Enter',
            navigateText: 'navegar',
            navigateUpKeyAriaLabel: 'seta para cima',
            navigateDownKeyAriaLabel: 'seta para baixo',
            closeText: 'fechar',
            closeKeyAriaLabel: 'Esc',
          },
        },
      },
    },
  },
}

export default defineConfig({
  title: 'Laravel eSignature',
  base,
  srcExclude: ['parts/**', 'README.md'],
  cleanUrls: true,
  sitemap: { hostname: site },
  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: `${base}logo.svg` }],
    ['link', { rel: 'apple-touch-icon', href: `${base}apple-touch-icon.png` }],
    ['meta', { name: 'theme-color', media: '(prefers-color-scheme: light)', content: themeColor.light }],
    ['meta', { name: 'theme-color', media: '(prefers-color-scheme: dark)', content: themeColor.dark }],
  ],
  markdown,
  transformHead: ({ pageData, siteData, title, description, assets }) => {
    const page = pageData.relativePath
    const json = structuredData[page]
    const url = site + page.replace(/(^|\/)index\.md$/, '$1').replace(/\.md$/, '')

    // The font of the text, asked for before the browser finds it in the stylesheet.
    const font = assets.filter((asset) => /schibsted-grotesk\..*woff2$/.test(asset))
    const preload: HeadConfig[] = font.map((href) => [
      'link',
      { rel: 'preload', href, as: 'font', type: 'font/woff2', crossorigin: '' },
    ])

    // The 404 page has no address of its own.
    if (json === undefined) {
      return preload
    }

    return [
      ...preload,
      ['link', { rel: 'canonical', href: url }],
      ['meta', { property: 'og:type', content: 'website' }],
      ['meta', { property: 'og:site_name', content: siteData.title }],
      ['meta', { property: 'og:url', content: url }],
      ['meta', { property: 'og:title', content: pageData.title || title }],
      ['meta', { property: 'og:description', content: description }],
      ['meta', { property: 'og:image', content: `${site}og.png` }],
      ['meta', { property: 'og:image:width', content: '1200' }],
      ['meta', { property: 'og:image:height', content: '630' }],
      ['meta', { name: 'twitter:card', content: 'summary_large_image' }],
      ['meta', { name: 'twitter:image', content: `${site}og.png` }],
      ['script', { type: 'application/ld+json' }, json],
    ]
  },
  themeConfig: {
    logo: '/logo.svg',
    search: { provider: 'local', options: search },
    outline: [2, 3],
  },
  locales: {
    root: {
      label: 'English',
      lang: 'en-US',
      description: 'A unified electronic signature API for Laravel.',
      themeConfig: {
        nav: [{ text: 'Guide', link: '/guide/getting-started' }],
        sidebar: sidebar('', {
          start: 'Start here', gettingStarted: 'Getting started', choosing: 'Choosing a provider',
          using: 'Using the package', requests: 'Requests', submitting: 'Submitting', status: 'Status and download', webhooks: 'Webhooks', errors: 'Errors',
          capabilities: 'Capabilities',
          providers: 'Providers', project: 'In your project', configuration: 'Configuration', testing: 'Testing',
          customDriver: 'Custom drivers', about: 'Good to know', limitations: 'Limitations',
        }),
        socialLinks: [{ icon: 'github', link: repository, ariaLabel: 'GitHub repository' }],
        editLink: { pattern: `${repository}/edit/main/docs/:path`, text: 'Edit this page' },
        footer: { message: 'MIT License.', copyright: 'Wilder Amorim' },
        notFound: {
          title: 'Page not found',
          quote: 'The address may have changed. The search finds any page of this site.',
          linkText: 'Go to the home page',
          linkLabel: 'Go to the home page',
        },
      },
    },
    pt: {
      label: 'Português',
      lang: 'pt-BR',
      link: '/pt/',
      description: 'Uma API única de assinatura eletrônica para Laravel.',
      themeConfig: {
        nav: [{ text: 'Guia', link: '/pt/guide/getting-started' }],
        sidebar: sidebar('/pt', {
          start: 'Comece aqui', gettingStarted: 'Primeiros passos', choosing: 'Escolher um provedor',
          using: 'Usando o pacote', requests: 'Pedidos', submitting: 'Envio', status: 'Status e download', webhooks: 'Webhooks', errors: 'Erros',
          capabilities: 'Capacidades',
          providers: 'Provedores', project: 'No seu projeto', configuration: 'Configuração', testing: 'Testes',
          customDriver: 'Drivers próprios', about: 'Vale saber', limitations: 'Limitações',
        }),
        socialLinks: [{ icon: 'github', link: repository, ariaLabel: 'Repositório no GitHub' }],
        editLink: { pattern: `${repository}/edit/main/docs/:path`, text: 'Editar esta página' },
        footer: { message: 'Licença MIT.', copyright: 'Wilder Amorim' },
        outline: { level: [2, 3], label: 'Nesta página' },
        docFooter: { prev: 'Anterior', next: 'Próxima' },
        returnToTopLabel: 'Voltar ao topo',
        sidebarMenuLabel: 'Menu',
        darkModeSwitchLabel: 'Tema',
        lightModeSwitchTitle: 'Usar tema claro',
        darkModeSwitchTitle: 'Usar tema escuro',
        langMenuLabel: 'Mudar idioma',
        skipToContentLabel: 'Ir para o conteúdo',
        notFound: {
          title: 'Página não encontrada',
          quote: 'O endereço pode ter mudado. A busca encontra qualquer página deste site.',
          linkText: 'Ir para o início',
          linkLabel: 'Ir para o início',
        },
      },
    },
  },
})
