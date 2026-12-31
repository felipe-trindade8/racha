import { expect, test, type Page } from '@playwright/test'

const ADMIN_EMAIL = 'admin@example.com'
const PLAYER_EMAIL = 'player@example.com'
const PASSWORD = 'password'
const API_BASE = process.env.PLAYWRIGHT_API_BASE ?? 'http://backend:8000/api/v1'

async function login(page: Page, email: string) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('E-mail').fill(email)
  await page.getByLabel('Senha').fill(PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
}

test('an administrator reaches every area from the side menu', async ({ page }) => {
  await login(page, ADMIN_EMAIL)
  await expect(page.getByText('Saldo em caixa')).toBeVisible()
  await page.waitForLoadState('networkidle')

  const menu = page.getByRole('navigation', { name: 'Menu' })
  for (const area of ['Partidas', 'Jogadores', 'Finanças', 'Relatórios']) {
    await menu.getByRole('link', { name: area }).click()
    await expect(page.getByRole('heading', { level: 1, name: area })).toBeVisible()
  }

  // The former administration hub leads home.
  await page.goto('/admin')
  await expect(page).toHaveURL(/\/$/)
})

test('a player answers for the next match on the home page of a phone', async ({
  page,
  request,
}) => {
  // Today's match, so no other test's match comes before it.
  const session = await request.post(`${API_BASE}/auth/login`, {
    data: { email: ADMIN_EMAIL, password: PASSWORD },
  })
  const date = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Sao_Paulo' }).format()
  const created = await request.post(`${API_BASE}/matches`, {
    headers: { Authorization: `Bearer ${(await session.json()).data.token}` },
    data: { date, teams: [{ team_name: 'Grays' }, { team_name: 'Pinks' }] },
  })
  expect(created.ok()).toBe(true)

  await page.setViewportSize({ width: 375, height: 800 })
  await login(page, PLAYER_EMAIL)
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('link', { name: 'Grays x Pinks' })).toBeVisible()
  await expect(page.getByText('Saldo em caixa')).toBeHidden()
  await expect(page.getByRole('link', { name: 'Finanças' })).toHaveCount(0)

  await page.getByRole('button', { name: 'Vou jogar' }).click()
  await expect(page.getByText('1 jogador confirmado')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Vou jogar' })).toBeEnabled()

  // Persisted, not just optimistic.
  await page.reload()
  await expect(page.getByText('1 jogador confirmado')).toBeVisible()
  await page.waitForLoadState('networkidle')

  await page
    .getByRole('navigation', { name: 'Menu' })
    .getByRole('link', { name: 'Partidas' })
    .click()
  await expect(page).toHaveURL(/\/matches$/)
})
