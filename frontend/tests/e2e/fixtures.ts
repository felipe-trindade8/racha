import { test as base } from '@playwright/test'

export { expect, type Locator, type Page } from '@playwright/test'

/**
 * The tests run against the dev server, where Nuxt keeps a connection open to
 * report errors, so the network would never be idle. Answering it with "no
 * content" closes it for good; the rest of the network is untouched.
 */
export const test = base.extend({
  context: async ({ context }, use) => {
    await context.route('**/__nuxt_dev__/error/events*', (route) => route.fulfill({ status: 204 }))
    await use(context)
  },
})
