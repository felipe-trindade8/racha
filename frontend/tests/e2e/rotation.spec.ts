import { expect, test } from '@playwright/test'

// Credentials seeded by the backend DatabaseSeeder (admin@example.com).
const ADMIN_EMAIL = 'admin@example.com'
const ADMIN_PASSWORD = 'password'

const API_BASE = process.env.PLAYWRIGHT_API_BASE ?? 'http://backend:8000/api/v1'

test('an administrator sets the starting counts and sees who sat out a finished match', async ({
  page,
  request,
}) => {
  const session = await request.post(`${API_BASE}/auth/login`, {
    data: { email: ADMIN_EMAIL, password: ADMIN_PASSWORD },
  })
  const headers = { Authorization: `Bearer ${(await session.json()).data.token}` }
  const names = [`Rodizio A ${Date.now()}`, `Rodizio B ${Date.now()}`]
  const ids: number[] = []
  for (const name of names) {
    const player = await request.post(`${API_BASE}/players`, {
      headers,
      data: { name, rating: 3, status: 'active', joined_at: '2020-01-01' },
    })
    ids.push((await player.json()).data.id)
  }
  // The first player starts and the second one, although present, does not.
  const created = await request.post(`${API_BASE}/matches`, {
    headers,
    data: {
      date: '2020-02-01',
      teams: [
        {
          team_name: 'Azul',
          players: ids.map((id, index) => ({ player_id: id, is_starter: index === 0 })),
        },
        { team_name: 'Vermelho' },
      ],
    },
  })
  const matchId = (await created.json()).data.id
  const scored = await request.patch(`${API_BASE}/matches/${matchId}/score`, {
    headers,
    data: { team_a_result: '1', team_b_result: '0' },
  })
  expect(scored.ok()).toBe(true)

  await page.goto('/login')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('E-mail').fill(ADMIN_EMAIL)
  await page.getByLabel('Senha').fill(ADMIN_PASSWORD)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
  await page.goto('/matches')
  await page.waitForLoadState('networkidle')
  await page.getByRole('link', { name: 'Rodízio' }).click()
  await expect(page).toHaveURL(/\/rotation$/)

  const row = page.getByRole('row', { name: names[1] })
  await expect(row.getByRole('cell').first()).toContainText('01/02/2020')

  await page.getByRole('button', { name: 'Editar contagem inicial' }).click()
  await page.getByLabel(`1º tempo de ${names[1]}`).fill('6')
  await page.getByRole('button', { name: 'Salvar contagem' }).click()

  // Persisted, and added to the recorded match.
  await expect(row.getByRole('cell').first()).toContainText('6 antes')
  await page.reload()
  await expect(row.getByRole('cell').first()).toContainText(/^\s*7/)
})
