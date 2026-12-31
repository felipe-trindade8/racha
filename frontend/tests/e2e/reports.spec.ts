import { expect, test } from '@playwright/test'

// Credentials seeded by the backend DatabaseSeeder (admin@example.com).
const ADMIN_EMAIL = 'admin@example.com'
const ADMIN_PASSWORD = 'password'

// The setup below calls the API directly, over the Compose network by default.
const API_BASE = process.env.PLAYWRIGHT_API_BASE ?? 'http://backend:8000/api/v1'

test('an administrator opens the reports and filters them by month', async ({ page, request }) => {
  // A finished match in a month of its own, won by player 1 over player 2.
  const session = await request.post(`${API_BASE}/auth/login`, {
    data: { email: ADMIN_EMAIL, password: ADMIN_PASSWORD },
  })
  const headers = { Authorization: `Bearer ${(await session.json()).data.token}` }
  const created = await request.post(`${API_BASE}/matches`, {
    headers,
    data: {
      date: '2019-03-09',
      teams: [
        { team_name: 'Blue', players: [{ player_id: 1, is_starter: true }] },
        { team_name: 'Red', players: [{ player_id: 2, is_starter: true }] },
      ],
    },
  })
  const scored = await request.patch(
    `${API_BASE}/matches/${(await created.json()).data.id}/score`,
    {
      headers,
      data: { team_a_result: '2', team_b_result: '1' },
    },
  )
  expect(scored.ok()).toBe(true)

  await page.goto('/login')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('E-mail').fill(ADMIN_EMAIL)
  await page.getByLabel('Senha').fill(ADMIN_PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)

  await page.goto('/admin')
  await page.getByRole('link', { name: 'Relatórios' }).click()
  await expect(page.getByRole('heading', { name: 'Relatórios' })).toBeVisible()
  await expect(page.getByText('Atrasado', { exact: true }).first()).toBeVisible()
  await page.waitForLoadState('networkidle')

  await page.getByRole('tab', { name: 'Partidas' }).click()
  await page.getByLabel('De', { exact: true }).fill('2019-03')
  await page.getByLabel('Até', { exact: true }).fill('2019-03')
  const rows = page.locator('tbody tr')
  await expect(rows).toHaveCount(2)
  await expect(rows.first()).toContainText('100%')
  await expect(rows.last()).toContainText('0%')

  await page.getByRole('tab', { name: 'Jogadores' }).click()
  await expect(page.getByRole('columnheader', { name: 'Presenças' })).toBeVisible()
  await expect(rows.first()).toBeVisible()
})
