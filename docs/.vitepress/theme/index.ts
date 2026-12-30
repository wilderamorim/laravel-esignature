import { h, watchEffect } from 'vue'
import { useData, type Theme } from 'vitepress'
import DefaultTheme from 'vitepress/theme-without-fonts'
import HeroForm from './HeroForm.vue'
import { themeColor } from './theme-color'
import './custom.css'

export default {
  extends: DefaultTheme,
  Layout: () => h(DefaultTheme.Layout, null, { 'home-hero-image': () => h(HeroForm) }),
  setup() {
    const { isDark } = useData()

    // The switch of the page may disagree with the system, which is all the media queries in the head know about.
    watchEffect(() => {
      if (import.meta.env.SSR) {
        return
      }

      for (const meta of document.querySelectorAll('meta[name="theme-color"]')) {
        meta.setAttribute('content', isDark.value ? themeColor.dark : themeColor.light)
      }
    })
  },
} satisfies Theme
