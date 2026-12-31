import { expect, test, type Page } from '@playwright/test'

// Credentials seeded by the backend DatabaseSeeder (admin@example.com).
const ADMIN_EMAIL = 'admin@example.com'
const ADMIN_PASSWORD = 'password'

/** Open the login form and sign in as the seeded administrator (see auth.spec.ts). */
async function login(page: Page) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')

  await page.getByLabel('E-mail').fill(ADMIN_EMAIL)
  await page.getByLabel('Senha').fill(ADMIN_PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
}

test('the matches page shows the planned and history tabs', async ({ page }) => {
  await login(page)

  // Reachable from the home hub by every role.
  await page.getByRole('link', { name: 'Partidas' }).click()
  await expect(page).toHaveURL(/\/matches$/)
  await page.waitForLoadState('networkidle')

  await expect(page.getByRole('heading', { name: 'Partidas' })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Agendadas' })).toBeVisible()
  await expect(page.getByRole('tab', { name: 'Histórico' })).toBeVisible()

  // The planned view exposes the status/date filter.
  await expect(page.getByLabel('Data')).toBeVisible()

  // Switching to History activates that tab.
  await page.getByRole('tab', { name: 'Histórico' }).click()
  await expect(page.getByRole('tab', { name: 'Histórico' })).toHaveAttribute(
    'aria-selected',
    'true',
  )
})

test('an administrator creates a match, records the score, and sees it in history', async ({
  page,
}) => {
  await login(page)

  // Create a planned match; the score does not require any player.
  const stamp = Date.now()
  const teamA = `Reds ${stamp}`
  const teamB = `Blues ${stamp}`

  await page.goto('/matches')
  await page.getByRole('link', { name: 'Nova partida' }).click()
  await expect(page).toHaveURL(/\/admin\/matches\/new$/)
  await page.waitForLoadState('networkidle')

  await page.getByLabel('Data').fill('2026-07-11')
  await page.getByLabel('Nome do time 1').fill(teamA)
  await page.getByLabel('Nome do time 2').fill(teamB)
  await page.getByRole('button', { name: 'Criar partida' }).click()

  // The new match opens, and the list shows it as planned.
  await expect(page).toHaveURL(/\/matches\/\d+$/)
  await page.goto('/matches')
  await page.waitForLoadState('networkidle')
  const card = page.locator('li', { hasText: teamA })
  await expect(card).toBeVisible()

  // Open the score tab of this planned match and finish it.
  await card.getByRole('link', { name: /Registrar placar/ }).click()
  await expect(page).toHaveURL(/\/matches\/\d+\?tab=score$/)
  await page.waitForLoadState('networkidle')

  // Two result inputs share the 'Gols' label, one per team.
  await page.getByLabel('Gols').nth(0).fill('3')
  await page.getByLabel('Gols').nth(1).fill('1')
  await page.getByRole('button', { name: 'Encerrar partida' }).click()

  // The page reflects the finished state in place.
  await expect(page.getByText('3 – 1')).toBeVisible()
  await expect(page.getByText('Encerrada', { exact: true })).toBeVisible()

  // The finished match now appears under the History tab with its result.
  await page.goto('/matches')
  await page.waitForLoadState('networkidle')
  await page.getByRole('tab', { name: 'Histórico' }).click()
  await expect(page.locator('li', { hasText: teamA })).toContainText('3 – 1')

  // Reopening starts from the recorded score, which can then be corrected.
  await page.getByRole('link', { name: teamA }).click()
  await expect(page.getByRole('tab', { name: 'Lista de presença' })).toHaveAttribute(
    'aria-selected',
    'true',
  )
  await page.getByRole('tab', { name: 'Placar' }).click()
  await page.getByRole('button', { name: 'Reabrir para corrigir' }).click()
  await expect(page.getByLabel('Gols').nth(0)).toHaveValue('3')
  await page.getByLabel('Gols').nth(0).fill('4')
  await page.getByRole('button', { name: 'Encerrar partida' }).click()
  await expect(page.getByText('4 – 1')).toBeVisible()

  // The address the score used to have leads to its tab.
  const matchId = page.url().match(/matches\/(\d+)/)![1]
  await page.goto(`/admin/matches/${matchId}/score`)
  await expect(page).toHaveURL(new RegExp(`/matches/${matchId}\\?tab=score$`))
  await expect(page.getByRole('tab', { name: 'Placar' })).toHaveAttribute('aria-selected', 'true')
})

test('an administrator cancels a match and reopens it', async ({ page }) => {
  await login(page)
  const teamA = `Rainy ${Date.now()}`

  await page.goto('/admin/matches/new')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('Nome do time 1').fill(teamA)
  await page.getByRole('button', { name: 'Criar partida' }).click()
  await expect(page).toHaveURL(/\/matches\/\d+$/)
  await page.waitForLoadState('networkidle')

  await page.getByRole('button', { name: 'Cancelar partida' }).click()
  await expect(page.getByText('Cancelada', { exact: true })).toBeVisible()

  await page.getByRole('button', { name: 'Adicionar observações' }).click()
  await page.getByLabel('Texto das observações').fill('Chuva forte\nCampo fechado')
  await page.getByRole('button', { name: 'Salvar observações' }).click()
  await expect(page.getByRole('region', { name: 'Observações' })).toContainText('Campo fechado')

  // It leaves the planned list and shows under its own filter.
  await page.goto('/matches')
  await page.waitForLoadState('networkidle')
  await expect(page.locator('li', { hasText: teamA })).toHaveCount(0)
  await page.getByRole('combobox').click()
  await page.getByRole('option', { name: 'Canceladas' }).click()
  await page.getByRole('link', { name: teamA }).click()
  await expect(page.getByRole('region', { name: 'Observações' })).toContainText('Chuva forte')

  await page.getByRole('button', { name: 'Reabrir partida' }).click()
  await expect(page.getByText('Agendada', { exact: true })).toBeVisible()
})
