import { expect, test, type Page } from '@playwright/test'

// Credentials seeded by the backend DatabaseSeeder (admin@example.com).
const ADMIN_EMAIL = 'admin@example.com'
const ADMIN_PASSWORD = 'password'

/**
 * Open the login form and sign in as the seeded administrator. Waits for
 * network idle so the page is hydrated before filling (see auth.spec.ts).
 */
async function loginAsAdmin(page: Page) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')

  await page.getByLabel('E-mail').fill(ADMIN_EMAIL)
  await page.getByLabel('Senha').fill(ADMIN_PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
}

test('an administrator creates a player', async ({ page }) => {
  await loginAsAdmin(page)

  await page.goto('/admin/players')
  await page.getByRole('link', { name: 'Novo jogador' }).click()
  await expect(page).toHaveURL(/\/admin\/players\/new$/)
  await page.waitForLoadState('networkidle')

  // Unique name so the assertion is independent of the seeded roster.
  const name = `Test Player ${Date.now()}`
  await page.getByLabel('Nome', { exact: true }).fill(name)

  // Rating is required for the admin form. The Nuxt UI select opens on Space;
  // type-ahead picks the option and Enter commits it. The trailing assertion
  // confirms the selection landed before submitting.
  const rating = page.getByLabel('Nota')
  await rating.focus()
  await page.keyboard.press('Space')
  await page.keyboard.press('3')
  await page.keyboard.press('Enter')
  await expect(rating).toHaveText('3')

  await page.getByRole('button', { name: 'Criar jogador' }).click()

  // Back on the roster; search by the unique name to find the new player
  // regardless of pagination or ordering.
  await expect(page).toHaveURL(/\/admin\/players$/)
  await page.getByPlaceholder('Busque por nome ou apelido').fill(name)
  await expect(page.getByText(name)).toBeVisible()
})

test('an administrator marks a player as a guest', async ({ page }) => {
  await loginAsAdmin(page)

  await page.goto('/admin/players/new')
  await page.waitForLoadState('networkidle')

  const name = `Guest Player ${Date.now()}`
  await page.getByLabel('Nome', { exact: true }).fill(name)
  const rating = page.getByLabel('Nota')
  await rating.focus()
  await page.keyboard.press('Space')
  await page.keyboard.press('3')
  await page.keyboard.press('Enter')
  await expect(rating).toHaveText('3')
  await page.getByLabel('Número da camisa').fill('88')
  await page.getByRole('switch', { name: 'Convidado' }).click()
  await page.getByRole('button', { name: 'Criar jogador' }).click()

  await expect(page).toHaveURL(/\/admin\/players$/)
  await page.getByPlaceholder('Busque por nome ou apelido').fill(name)
  const card = page.locator('li', { hasText: name })
  await expect(card.getByText('Convidado', { exact: true })).toBeVisible()
  await expect(card.getByRole('img', { name: 'Camisa 88' })).toBeVisible()
})
