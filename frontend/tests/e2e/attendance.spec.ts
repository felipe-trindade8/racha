import { expect, test, type Page } from '@playwright/test'

// Credentials seeded by the backend DatabaseSeeder.
const ADMIN_EMAIL = 'admin@example.com'
const PLAYER_EMAIL = 'player@example.com'
const PLAYER_NAME = 'Seeded Player'
const PASSWORD = 'password'

/** Open the login form and sign in with a seeded account (see auth.spec.ts). */
async function login(page: Page, email: string) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')

  await page.getByLabel('E-mail').fill(email)
  await page.getByLabel('Senha').fill(PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
}

test('a player confirms attendance, appears in the list and can change status', async ({
  page,
}) => {
  // An administrator plans a match of its own, so reruns start unconfirmed.
  await login(page, ADMIN_EMAIL)
  const teamA = `Greens ${Date.now()}`
  await page.goto('/admin/matches/new')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('Data').fill('2099-01-03')
  await page.getByLabel('Nome do time 1').fill(teamA)
  await page.getByLabel('Nome do time 2').fill('Whites')
  await page.getByRole('button', { name: 'Criar partida' }).click()
  await expect(page).toHaveURL(/\/matches$/)
  await page.getByRole('button', { name: 'Sair' }).click()
  await expect(page).toHaveURL(/\/login$/)

  await login(page, PLAYER_EMAIL)
  await page.getByRole('link', { name: 'Partidas' }).click()
  await page.getByRole('link', { name: teamA }).click()
  await expect(page).toHaveURL(/\/matches\/\d+$/)
  await expect(page.getByText('Ninguém confirmou ainda.')).toBeVisible()

  await page.getByRole('button', { name: 'Vou jogar' }).click()
  await expect(page.getByRole('region', { name: 'Disponível' })).toContainText(PLAYER_NAME)

  // The confirmation is persisted, not just optimistic.
  await expect(page.getByRole('button', { name: 'Vou jogar' })).toBeEnabled()
  await page.reload()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('region', { name: 'Disponível' })).toContainText(PLAYER_NAME)

  // Changing the status moves the player to the other group.
  await page.getByRole('button', { name: 'Lesionado' }).click()
  await expect(page.getByRole('region', { name: 'Lesionado' })).toContainText(PLAYER_NAME)
  await expect(page.getByRole('region', { name: 'Disponível' })).toBeHidden()
})

test('an administrator records and corrects the answer of a player', async ({ page }) => {
  await login(page, ADMIN_EMAIL)
  const teamA = `Oranges ${Date.now()}`
  await page.goto('/admin/matches/new')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('Data').fill('2099-01-03')
  await page.getByLabel('Nome do time 1').fill(teamA)
  await page.getByRole('button', { name: 'Criar partida' }).click()
  await expect(page).toHaveURL(/\/matches$/)
  await page.getByRole('link', { name: `${teamA} x Vermelho`, exact: true }).click()
  await expect(page).toHaveURL(/\/matches\/\d+$/)
  await page.waitForLoadState('networkidle')

  const answer = page.getByRole('combobox', { name: `Resposta de ${PLAYER_NAME}` })
  await expect(page.getByRole('region', { name: 'Sem resposta' })).toContainText(PLAYER_NAME)
  await answer.click()
  await page.getByRole('option', { name: 'Disponível' }).click()
  await expect(page.getByRole('region', { name: 'Disponível' })).toContainText(PLAYER_NAME)
  await expect(page.getByRole('region', { name: 'Sem resposta' })).not.toContainText(PLAYER_NAME)

  await expect(answer).toBeEnabled()
  await answer.click()
  await page.getByRole('option', { name: 'Não vai' }).click()
  await expect(answer).toBeEnabled()

  // Persisted, not just optimistic.
  await page.reload()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('region', { name: 'Não vai' })).toContainText(PLAYER_NAME)
})
