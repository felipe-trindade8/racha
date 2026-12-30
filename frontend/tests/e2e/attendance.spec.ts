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

  await page.getByLabel('Email').fill(email)
  await page.getByLabel('Password').fill(PASSWORD)
  await page.getByRole('button', { name: 'Sign in' }).click()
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
  await page.getByLabel('Date').fill('2099-01-03')
  await page.getByLabel('Team 1 name').fill(teamA)
  await page.getByLabel('Team 2 name').fill('Whites')
  await page.getByRole('button', { name: 'Create match' }).click()
  await expect(page).toHaveURL(/\/matches$/)
  await page.getByRole('button', { name: 'Logout' }).click()
  await expect(page).toHaveURL(/\/login$/)

  await login(page, PLAYER_EMAIL)
  await page.getByRole('link', { name: 'Matches' }).click()
  await page.getByRole('link', { name: teamA }).click()
  await expect(page).toHaveURL(/\/matches\/\d+$/)
  await expect(page.getByText('No confirmations yet.')).toBeVisible()

  await page.getByRole('button', { name: "I'm in" }).click()
  await expect(page.getByRole('region', { name: 'Available' })).toContainText(PLAYER_NAME)

  // The confirmation is persisted, not just optimistic.
  await expect(page.getByRole('button', { name: "I'm in" })).toBeEnabled()
  await page.reload()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('region', { name: 'Available' })).toContainText(PLAYER_NAME)

  // Changing the status moves the player to the other group.
  await page.getByRole('button', { name: 'Injured' }).click()
  await expect(page.getByRole('region', { name: 'Injured' })).toContainText(PLAYER_NAME)
  await expect(page.getByRole('region', { name: 'Available' })).toBeHidden()
})

test('an administrator records and corrects the answer of a player', async ({ page }) => {
  await login(page, ADMIN_EMAIL)
  const teamA = `Oranges ${Date.now()}`
  await page.goto('/admin/matches/new')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('Date').fill('2099-01-03')
  await page.getByLabel('Team 1 name').fill(teamA)
  await page.getByRole('button', { name: 'Create match' }).click()
  await expect(page).toHaveURL(/\/matches$/)
  await page.getByRole('link', { name: `${teamA} vs Red`, exact: true }).click()
  await expect(page).toHaveURL(/\/matches\/\d+$/)
  await page.waitForLoadState('networkidle')

  const answer = page.getByRole('combobox', { name: `Answer of ${PLAYER_NAME}` })
  await expect(page.getByRole('region', { name: 'No answer' })).toContainText(PLAYER_NAME)
  await answer.click()
  await page.getByRole('option', { name: 'Available' }).click()
  await expect(page.getByRole('region', { name: 'Available' })).toContainText(PLAYER_NAME)
  await expect(page.getByRole('region', { name: 'No answer' })).not.toContainText(PLAYER_NAME)

  await expect(answer).toBeEnabled()
  await answer.click()
  await page.getByRole('option', { name: "Can't make it" }).click()
  await expect(answer).toBeEnabled()

  // Persisted, not just optimistic.
  await page.reload()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('region', { name: "Can't make it" })).toContainText(PLAYER_NAME)
})
