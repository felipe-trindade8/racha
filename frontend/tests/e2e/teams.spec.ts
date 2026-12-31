import { readFile } from 'node:fs/promises'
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

  await page.getByLabel('E-mail').fill(ADMIN_EMAIL)
  await page.getByLabel('Senha').fill(ADMIN_PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
}

test('an administrator generates balanced teams and makes the half-time substitutions', async ({
  page,
  request,
}) => {
  // A planned match with seventeen seeded players confirmed, through
  // the API for speed; attendance.spec covers the screen.
  const session = await request.post(`${API_BASE}/auth/login`, {
    data: { email: ADMIN_EMAIL, password: ADMIN_PASSWORD },
  })
  const headers = { Authorization: `Bearer ${(await session.json()).data.token}` }
  const created = await request.post(`${API_BASE}/matches`, {
    headers,
    data: { date: '2099-01-10', teams: [{ team_name: 'Reds' }, { team_name: 'Blues' }] },
  })
  const matchId = (await created.json()).data.id
  // One will not show up; seven start on each team, leaving two out.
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
  const arrival = page.getByRole('combobox', { name: /Chegada de/ }).first()
  await arrival.click()
  await page.getByRole('option', { name: 'Faltou' }).click()
  await expect(arrival).toContainText('Faltou')

  // The teams tab follows the attendance without a refresh.
  await page.getByRole('tab', { name: 'Times' }).click()
  await expect(page.getByRole('button', { name: /^Vaga/ })).toHaveCount(14)
  await expect(page.getByText('Fora dos times (16)')).toBeVisible()
  await page.getByRole('button', { name: 'Gerar times equilibrados' }).click()

  await expect(page.getByRole('button', { name: /^Vaga/ })).toHaveCount(0)
  await expect(
    page.getByRole('region', { name: 'Fora dos times' }).getByRole('listitem'),
  ).toHaveCount(2)

  await page.getByRole('button', { name: 'Sugerir substituições' }).click()
  await expect(page.getByRole('combobox', { name: /^Quem entra no/ })).toHaveCount(2)
  await page.getByRole('button', { name: 'Salvar substituições' }).click()
  await expect(page.getByRole('button', { name: 'Sugerir substituições' })).toBeVisible()

  // Persisted, and nobody else can enter.
  await page.reload()
  await page.waitForLoadState('networkidle')
  await expect(
    page.getByRole('region', { name: /^(Reds|Blues)$/ }).getByRole('listitem'),
  ).toHaveCount(2)
  await expect(
    page.getByRole('region', { name: 'Fora dos times' }).getByRole('listitem'),
  ).toHaveCount(0)

  // The sheet for the field, already filled in.
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Salvar súmula em PDF' }).click()
  const file = await download
  expect(file.suggestedFilename()).toBe('sumula-2099-01-10.pdf')
  expect((await readFile(await file.path())).subarray(0, 5).toString()).toBe('%PDF-')
})
