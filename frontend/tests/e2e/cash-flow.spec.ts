import { expect, test, type Page } from './fixtures'

// Credentials seeded by the backend DatabaseSeeder (admin@example.com).
const ADMIN_EMAIL = 'admin@example.com'
const ADMIN_PASSWORD = 'password'

/**
 * Open the login form and sign in as the seeded administrator. Waits for
 * network idle so the page is hydrated before filling (see players.spec.ts).
 */
async function loginAsAdmin(page: Page) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')

  await page.getByLabel('E-mail').fill(ADMIN_EMAIL)
  await page.getByLabel('Senha').fill(ADMIN_PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
}

test('an administrator sees a paid transaction reflected in the cash flow', async ({ page }) => {
  await loginAsAdmin(page)

  // Create an income transaction. Type (Income) and date (today) keep their
  // defaults, so only the description and amount need filling.
  const description = `Smoke income ${Date.now()}`
  await page.goto('/admin/finances')
  await page.waitForLoadState('networkidle')
  await page.getByRole('button', { name: 'Novo lançamento' }).click()
  await page.getByLabel('Descrição').fill(description)
  await page.getByLabel('Valor', { exact: true }).fill('123.45')
  await page.getByRole('button', { name: 'Criar lançamento' }).click()

  // The new (open) transaction appears; mark it paid so it counts towards the
  // realized cash flow, then confirm the row flipped to paid.
  const card = page.locator('li', { hasText: description })
  await expect(card).toBeVisible()
  await card.getByRole('button', { name: 'Marcar como pago' }).click()
  await expect(card.getByRole('button', { name: 'Reabrir' })).toBeVisible()

  // The cash-flow dashboard (paid by default) reflects the transaction: balance
  // and totals are shown and the current month appears in the breakdown.
  const [year, month] = new Date().toISOString().split('-')
  await page.goto('/admin/finances/cash-flow')
  await page.waitForLoadState('networkidle')

  // The totals card labels and the breakdown headers share text ('Saldo',
  // 'Receitas', 'Despesas'), so scope to the first match (the cards come first).
  await expect(page.getByRole('heading', { name: 'Fluxo de caixa' })).toBeVisible()
  await expect(page.getByText('Saldo').first()).toBeVisible()
  await expect(page.getByText('Receitas').first()).toBeVisible()
  await expect(page.getByText('Despesas').first()).toBeVisible()
  await expect(page.getByText('Mês a mês')).toBeVisible()
  await expect(page.getByText(`${month}/${year}`).first()).toBeVisible()
  await expect(
    page.getByRole('button', { name: new RegExp(`^${month}/${year}: receitas`) }),
  ).toBeVisible()
})

test('an administrator categorises an expense and sees it in the cash flow', async ({ page }) => {
  await loginAsAdmin(page)
  const description = `Smoke expense ${Date.now()}`
  await page.goto('/admin/finances')
  await page.waitForLoadState('networkidle')
  await page.getByRole('button', { name: 'Novo lançamento' }).click()
  const dialog = page.getByRole('dialog', { name: 'Novo lançamento' })
  await dialog.getByLabel('Descrição').fill(description)
  await dialog.getByLabel('Valor', { exact: true }).fill('45.67')
  // A month of its own, so that the totals are only this expense's.
  await dialog.getByLabel('Data').fill('2031-03-10')
  await dialog.getByLabel('Tipo').click()
  await page.getByRole('option', { name: 'Despesa' }).click()
  await dialog.getByLabel('Categoria').click()
  await page.getByRole('option', { name: 'Carvão' }).click()
  await dialog.getByRole('button', { name: 'Criar lançamento' }).click()
  await expect(dialog).toBeHidden()

  await page.getByLabel('Categoria').click()
  await page.getByRole('option', { name: 'Carvão' }).click()
  const card = page.locator('li', { hasText: description })
  await expect(card).toContainText('Carvão')
  await card.getByRole('button', { name: 'Marcar como pago' }).click()
  await expect(card.getByRole('button', { name: 'Reabrir' })).toBeVisible()

  await page.goto('/admin/finances/cash-flow')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('De', { exact: true }).fill('2031-03')
  await page.getByLabel('Até', { exact: true }).fill('2031-03')
  await expect(page.locator('li', { hasText: 'Carvão' })).toContainText(/45,67\s*100%/)
})
