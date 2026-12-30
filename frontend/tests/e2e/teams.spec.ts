import { expect, test, type Page } from '@playwright/test'

// Credentials seeded by the backend DatabaseSeeder (admin@example.com).
const ADMIN_EMAIL = 'admin@example.com'
const ADMIN_PASSWORD = 'password'

// The setup below calls the API directly, over the Compose network by default.
const API_BASE = process.env.PLAYWRIGHT_API_BASE ?? 'http://backend:8000/api/v1'

/** Open the login form and sign in as the seeded administrator (see auth.spec.ts). */
async function login(page: Page) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')

  await page.getByLabel('Email').fill(ADMIN_EMAIL)
  await page.getByLabel('Password').fill(ADMIN_PASSWORD)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(/\/$/)
}

test('an administrator generates balanced teams and makes the half-time substitutions', async ({
  page,
  request,
}) => {
  // A planned match with seventeen seeded players confirmed. There is no screen for
  // confirming on behalf of other players, so this goes through the API.
  const session = await request.post(`${API_BASE}/auth/login`, {
    data: { email: ADMIN_EMAIL, password: ADMIN_PASSWORD },
  })
  const headers = { Authorization: `Bearer ${(await session.json()).data.token}` }
  const created = await request.post(`${API_BASE}/matches`, {
    headers,
    data: { date: '2099-01-10', teams: [{ team_name: 'Reds' }, { team_name: 'Blues' }] },
  })
  const matchId = (await created.json()).data.id
  // One will not show up; seven start on each team, leaving one on each bench.
  for (let playerId = 1; playerId <= 17; playerId++) {
    const confirmed = await request.post(`${API_BASE}/matches/${matchId}/attendance`, {
      headers,
      data: { player_id: playerId, status: 'available' },
    })
    expect(confirmed.ok()).toBe(true)
  }

  await login(page)
  await page.goto(`/matches/${matchId}`)
  await page.waitForLoadState('networkidle')
  await expect(page.getByText('No players yet.')).toHaveCount(2)

  const arrival = page.getByRole('combobox', { name: /Arrival of/ }).first()
  await arrival.click()
  await page.getByRole('option', { name: 'No-show' }).click()
  await expect(arrival).toContainText('No-show')

  await page.getByRole('button', { name: 'Generate balanced teams' }).click()

  await expect(page.getByRole('region', { name: 'Reds' }).getByRole('listitem')).toHaveCount(8)
  await expect(page.getByRole('region', { name: 'Blues' }).getByRole('listitem')).toHaveCount(8)

  await expect(page.getByText('Bench', { exact: true })).toHaveCount(2)

  await page.getByRole('button', { name: 'Suggest substitutions' }).click()
  await expect(page.getByRole('combobox', { name: /Who leaves for/ })).toHaveCount(2)
  await page.getByRole('button', { name: 'Save substitutions' }).click()
  await expect(page.getByRole('button', { name: 'Suggest substitutions' })).toBeVisible()

  // Persisted: each team now has a roster and a substitutions section.
  await page.reload()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('region', { name: 'Reds' })).toHaveCount(2)
  await expect(page.getByRole('region', { name: 'Blues' })).toHaveCount(2)
})
