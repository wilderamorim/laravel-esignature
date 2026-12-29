import { readFileSync } from 'node:fs'
import { defineConfig, type DefaultTheme } from 'vitepress'

const repository = 'https://github.com/wilderamorim/laravel-esignature'
const base = '/laravel-esignature/'
const site = `https://wilderamorim.github.io${base}`

// The structured data of this site, written with "composer docs".
const structuredData: Record<string, string> = JSON.parse(
  readFileSync(new URL('../parts/site.json', import.meta.url), 'utf8'),
)

function sidebar(
  prefix: string,
  using: string,
  requests: string,
  project: string,
  configuration: string,
  about: string,
  limitations: string,
): DefaultTheme.SidebarItem[] {
  return [
    { text: using, items: [{ text: requests, link: `${prefix}/guide/requests` }] },
    { text: project, items: [{ text: configuration, link: `${prefix}/guide/configuration` }] },
    { text: about, items: [{ text: limitations, link: `${prefix}/guide/limitations` }] },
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
          footer: { selectText: 'abrir', navigateText: 'navegar', closeText: 'fechar' },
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
  transformHead: ({ pageData, siteData, title, description }) => {
    const page = pageData.relativePath
    const json = structuredData[page]
    const url = site + page.replace(/(^|\/)index\.md$/, '$1').replace(/\.md$/, '')

    // The 404 page has no address of its own.
    if (json === undefined) {
      return []
    }

    return [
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
    search: { provider: 'local', options: search },
    socialLinks: [{ icon: 'github', link: repository }],
    outline: [2, 3],
  },
  locales: {
    root: {
      label: 'English',
      lang: 'en-US',
      description: 'A unified electronic signature API for Laravel.',
      themeConfig: {
        nav: [{ text: 'Guide', link: '/guide/requests' }],
        sidebar: sidebar('', 'Using the package', 'Requests', 'In your project', 'Configuration', 'Good to know', 'Limitations'),
        editLink: { pattern: `${repository}/edit/main/docs/:path`, text: 'Edit this page' },
        footer: { message: 'MIT License.', copyright: 'Wilder Amorim' },
        notFound: {
          title: 'PAGE NOT FOUND',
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
        nav: [{ text: 'Guia', link: '/pt/guide/requests' }],
        sidebar: sidebar('/pt', 'Usando o pacote', 'Pedidos', 'No seu projeto', 'Configuração', 'Vale saber', 'Limitações'),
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
          title: 'PÁGINA NÃO ENCONTRADA',
          quote: 'O endereço pode ter mudado. A busca encontra qualquer página deste site.',
          linkText: 'Ir para o início',
          linkLabel: 'Ir para o início',
        },
      },
    },
  },
})
