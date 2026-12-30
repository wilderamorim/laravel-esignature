<script setup lang="ts">
import { computed } from 'vue'
import { useData } from 'vitepress'
import { data as example } from './example.data.mts'

const { lang } = useData()
const text = computed(() =>
  lang.value.startsWith('pt')
    ? {
        copy: 'O que o seu código lê',
        scene: `${example.name} assina "${example.title}" e o código passa a ler o status completed, com 1 de 1 assinado.`,
      }
    : {
        copy: 'What your code reads',
        scene: `${example.name} signs "${example.title}", and the code then reads the status completed, with 1 of 1 signed.`,
      },
)

// What $remote holds before and after the signature.
const facts = [
  { name: 'status', before: 'pending', after: 'completed' },
  { name: 'signedCount', before: '0', after: '1' },
  { name: 'signerCount', after: '1' },
]
</script>

<template>
  <div class="hero-form" role="img" :aria-label="text.scene">
    <div class="sheet">
      <p class="title">{{ example.title }}</p>
      <p class="file">{{ example.file }}</p>
      <div class="body"><span /><span /><span /></div>
      <div class="line"><div class="signature" /></div>
      <p class="signer">{{ example.name }}</p>
      <p class="email">{{ example.email }}</p>
    </div>
    <div class="copy">
      <p class="caption">{{ text.copy }}</p>
      <dl>
        <div v-for="fact in facts" :key="fact.name">
          <dt>{{ fact.name }}</dt>
          <dd>
            <span v-if="fact.before" class="before">{{ fact.before }}</span>
            <span :class="{ after: fact.before }">{{ fact.after }}</span>
          </dd>
        </div>
      </dl>
    </div>
  </div>
</template>

<style scoped>
/* The canary copy holds the top sheet, and shows at its side and under it. */
.hero-form {
  --write: 1.1s;
  --start: 0.4s;

  position: relative;
  margin: var(--es-stack) calc(2 * var(--es-stack)) calc(2 * var(--es-stack)) var(--es-stack);
  border-radius: 14px;
  text-align: left;
  background-color: var(--es-canary-sheet);
  box-shadow:
    var(--es-stack) var(--es-stack) 0 var(--es-pink),
    calc(2 * var(--es-stack)) calc(2 * var(--es-stack)) 0 var(--es-sky);
}

.sheet {
  position: relative;
  top: calc(-1 * var(--es-stack));
  left: calc(-1 * var(--es-stack));
  border: 1px solid var(--es-sheet-line);
  border-radius: 14px;
  padding: 26px 28px 22px;
  background-color: var(--es-sheet);
}

.title {
  letter-spacing: -0.015em;
  word-spacing: 0.04em;
  line-height: 1.3;
  font-size: 1.1875rem;
  font-weight: 700;
}

.file,
.email {
  line-height: 1.5;
  font-size: 0.875rem;
  color: var(--vp-c-text-2);
}

/* The text of the contract. */
.body {
  display: grid;
  gap: 11px;
  margin-top: 22px;
}

.body span {
  border-radius: 4px;
  height: 8px;
  background-color: var(--vp-c-default-2);
}

.body span:last-child {
  width: 62%;
}

.line {
  display: flex;
  align-items: end;
  margin: 26px 0 10px;
  border-bottom: 1px solid var(--vp-c-text-3);
  height: 84px;
}

.signature {
  margin: 0 0 -20px 10px;
  width: min(256px, 90%);
  aspect-ratio: 356 / 136;
  background-color: var(--vp-c-brand-1);
  mask: url('./signature.svg') center / contain no-repeat;
}

.signer {
  line-height: 1.5;
  font-weight: 600;
}

.copy {
  padding: 10px 28px 20px calc(28px - var(--es-stack));
  color: var(--es-canary-ink);
}

.caption {
  line-height: 1.5;
  font-size: 0.875rem;
  font-weight: 600;
}

dl {
  margin: 6px 0 0;
  line-height: 1.75;
  font-family: var(--vp-font-family-mono);
  font-size: 0.875rem;
}

dl div {
  display: flex;
  gap: 16px;
}

dt {
  flex: 0 0 7.5rem;
}

dd {
  display: grid;
  margin: 0;
  font-weight: 600;
}

dd span {
  grid-area: 1 / 1;
}

.before {
  opacity: 0;
}

/* One scene, once: the pen writes, and then what the code reads changes. */
@media (prefers-reduced-motion: no-preference) {
  .signature {
    animation: write var(--write) cubic-bezier(0.5, 0.1, 0.3, 1) var(--start) backwards;
  }

  .before {
    animation: leave 0.2s ease-out calc(var(--start) + var(--write)) backwards;
  }

  .after {
    animation: enter 0.2s ease-out calc(var(--start) + var(--write)) backwards;
  }
}

@keyframes write {
  from {
    clip-path: inset(0 100% 0 0);
  }

  to {
    clip-path: inset(0);
  }
}

@keyframes leave {
  from {
    opacity: 1;
  }
}

@keyframes enter {
  from {
    opacity: 0;
  }
}
</style>
