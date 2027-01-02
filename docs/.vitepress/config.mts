import { readFileSync } from 'node:fs'
import { defineConfig, type DefaultTheme, type HeadConfig } from 'vitepress'
import { writeMarkdown, type Edition, type Frontmatter } from './llms.mts'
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
    | 'start' | 'whatIsIt' | 'gettingStarted' | 'choosing' | 'using' | 'requests' | 'submitting' | 'status' | 'webhooks' | 'errors'
    | 'providers' | 'capabilities'
    | 'project' | 'configuration' | 'testing' | 'customDriver' | 'aiAssistants' | 'about' | 'security' | 'limitations',
    string
  >,
) {
  const page = (label: string, name: string) => ({ text: label, link: `${prefix}/guide/${name}` })

  return [
    { text: text.start, items: [page(text.whatIsIt, 'what-is-it'), page(text.gettingStarted, 'getting-started'), page(text.choosing, 'choosing-a-provider')] },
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
    { text: text.providers, items: [page(text.capabilities, 'capabilities'), page('Autentique', 'autentique'), page('D4Sign', 'd4sign')] },
    {
      text: text.project,
      items: [
        page(text.configuration, 'configuration'),
        page(text.testing, 'testing'),
        page(text.customDriver, 'custom-driver'),
        page(text.aiAssistants, 'ai-assistants'),
      ],
    },
    { text: text.about, items: [page(text.security, 'security'), page(text.limitations, 'limitations')] },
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

const menu = {
  en: sidebar('', {
    start: 'Start here', whatIsIt: 'What is it?', gettingStarted: 'Getting started', choosing: 'Choosing a provider',
    using: 'Using the package', requests: 'Requests', submitting: 'Submitting', status: 'Status and download', webhooks: 'Webhooks', errors: 'Errors',
    capabilities: 'Capabilities',
    providers: 'Providers', project: 'In your project', configuration: 'Configuration', testing: 'Testing',
    customDriver: 'Custom drivers', aiAssistants: 'Use with AI assistants', about: 'Good to know', security: 'Security', limitations: 'Limitations',
  }),
  pt: sidebar('/pt', {
    start: 'Comece aqui', whatIsIt: 'O que é?', gettingStarted: 'Primeiros passos', choosing: 'Escolher um provedor',
    using: 'Usando o pacote', requests: 'Pedidos', submitting: 'Envio', status: 'Status e download', webhooks: 'Webhooks', errors: 'Erros',
    capabilities: 'Capacidades',
    providers: 'Provedores', project: 'No seu projeto', configuration: 'Configuração', testing: 'Testes',
    customDriver: 'Drivers próprios', aiAssistants: 'Usar com assistentes de IA', about: 'Vale saber', security: 'Segurança', limitations: 'Limitações',
  }),
}

// What the Markdown copies need from the frontmatter, collected while the pages are built.
const frontmatter = new Map<string, Frontmatter>()

// llms.txt lists the pages of the menu, in its order.
function edition(language: 'en' | 'pt'): Edition {
  const folder = language === 'en' ? '' : 'pt/'
  const sections = menu[language].map((group) => ({
    text: group.text,
    pages: group.items.map((item) => `${item.link.slice(1)}.md`),
  }))

  return language === 'en'
    ? {
        folder,
        sections,
        title: 'Laravel eSignature',
        summary:
          'Laravel package (elephpant/laravel-esignature) that sends a PDF for electronic signature, follows who signed, downloads the files and receives webhooks. The driver for Autentique does everything above; the one for D4Sign only reads documents so far.',
        notes: [
          'Requires PHP 8.3 or newer and Laravel 12 or 13. Autentique is complete; D4Sign only has `find()` so far.',
          'Never call `submit()` again after `UnknownOutcome`: the document may already exist. Test with `ESignature::fake()`, since `Http::fake()` does not reach the package. The `sandbox` setting is required and the sandbox sends real messages.',
        ],
        other: { heading: 'Optional', text: 'This documentation in Portuguese', path: 'pt/llms.txt' },
      }
    : {
        folder,
        sections,
        title: 'Laravel eSignature',
        summary:
          'Pacote Laravel (elephpant/laravel-esignature) que envia um PDF para assinatura eletrônica, acompanha quem assinou, baixa os arquivos e recebe webhooks. O driver da Autentique faz tudo isso; o da D4Sign por enquanto só consulta documentos.',
        notes: [
          'Precisa do PHP 8.3 ou mais novo e do Laravel 12 ou 13. A Autentique está completa; a D4Sign por enquanto só tem `find()`.',
          'Nunca chame `submit()` de novo depois de um `UnknownOutcome`: o documento pode já existir. Teste com `ESignature::fake()`, porque o `Http::fake()` não alcança o pacote. A configuração `sandbox` é obrigatória e o sandbox envia mensagens de verdade.',
        ],
        other: { heading: 'Optional', text: 'Esta documentação em inglês', path: 'llms.txt' },
      }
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
  transformPageData: (pageData) => {
    frontmatter.set(pageData.relativePath, pageData.frontmatter)

    // The highlights of the home page are HTML for VitePress, and Markdown for llms.txt.
    const features = (pageData.frontmatter as Frontmatter).features?.map((feature) => ({
      ...feature,
      details: feature.details.replace(/`([^`]+)`/g, '<code>$1</code>'),
    }))

    return features && { frontmatter: { ...pageData.frontmatter, features } }
  },
  buildEnd: ({ srcDir, outDir, pages }) =>
    writeMarkdown({
      source: srcDir,
      output: outDir,
      site,
      frontmatter: new Map(pages.map((page) => [page, frontmatter.get(page) ?? {}])),
      editions: [edition('en'), edition('pt')],
    }),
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
        nav: [{ text: 'Guide', link: '/guide/getting-started' }, { text: 'Changelog', link: `${repository}/blob/main/CHANGELOG.md` }],
        sidebar: menu.en,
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
        nav: [{ text: 'Guia', link: '/pt/guide/getting-started' }, { text: 'Changelog', link: `${repository}/blob/main/CHANGELOG.md` }],
        sidebar: menu.pt,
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
