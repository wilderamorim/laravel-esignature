import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

const page = fileURLToPath(new URL('../../index.md', import.meta.url))

export type Example = { title: string; file: string; name: string; email: string }

declare const data: Example
export { data }

/**
 * The request of the example in the home page, which the tests run. The hero draws it from here, so that the two always
 * tell the same story. The code is the same in both languages.
 */
export default {
  watch: [page],
  load(): Example {
    const markdown = readFileSync(page, 'utf8')
    const find = (pattern: RegExp) => {
      const value = pattern.exec(markdown)?.[1]

      if (value === undefined) {
        throw new Error(`The hero needs ${pattern} in the example of ${page}.`)
      }

      return value
    }

    return {
      title: find(/SignatureRequest::make\('([^']+)'\)/),
      file: find(/Document::from\w+\([^)]*'([^']+)'\)/),
      name: find(/new Signer\(name: '([^']+)'/),
      email: find(/email: '([^']+)'/),
    }
  },
}
