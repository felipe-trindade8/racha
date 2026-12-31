import { expect, test, type Locator, type Page } from '@playwright/test'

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

/** The center of an element, once scrolled to the middle of the screen. */
async function center(locator: Locator) {
  const box = (await locator.boundingBox())!
  return { x: box.x + box.width / 2, y: box.y + box.height / 2 }
}

test.use({ hasTouch: true })

test('an administrator lines the teams up by mouse, touch and tap', async ({ page, request }) => {
  const session = await request.post(`${API_BASE}/auth/login`, {
    data: { email: ADMIN_EMAIL, password: ADMIN_PASSWORD },
  })
  const headers = { Authorization: `Bearer ${(await session.json()).data.token}` }
  const created = await request.post(`${API_BASE}/matches`, {
    headers,
    data: { date: '2099-02-14', teams: [{ team_name: 'Greens' }, { team_name: 'Whites' }] },
  })
  const matchId = (await created.json()).data.id

  const stamp = Date.now()
  const [ana, bia, caio] = [`Ana ${stamp}`, `Bia ${stamp}`, `Caio ${stamp}`]
  for (const name of [ana, bia, caio]) {
    const player = await request.post(`${API_BASE}/players`, {
      headers,
      data: { name, rating: 3, status: 'active' },
    })
    await request.post(`${API_BASE}/matches/${matchId}/attendance`, {
      headers,
      data: { player_id: (await player.json()).data.id, status: 'available' },
    })
  }

  await page.setViewportSize({ width: 1280, height: 1400 })
  await login(page)
  await page.goto(`/matches/${matchId}?tab=teams`)
  await page.waitForLoadState('networkidle')

  await page.getByRole('combobox', { name: 'Formação do Greens' }).click()
  await page.getByRole('option', { name: '2-2-2' }).click()

  // Mouse: from the players not picked to an empty slot.
  await page.getByRole('button', { name: ana, exact: true }).scrollIntoViewIfNeeded()
  const from = await center(page.getByRole('button', { name: ana, exact: true }))
  const to = await center(page.getByRole('button', { name: 'Vaga ATA do Greens' }).first())
  await page.mouse.move(from.x, from.y)
  await page.mouse.down()
  await page.mouse.move(to.x, to.y, { steps: 5 })
  await page.mouse.up()
  await expect(page.getByRole('button', { name: `${ana}, ATA` })).toBeVisible()

  // Touch: the same, on the other team's goal.
  const touchFrom = await center(page.getByRole('button', { name: bia, exact: true }))
  const touchTo = await center(page.getByRole('button', { name: 'Vaga GOL do Whites' }))
  const cdp = await page.context().newCDPSession(page)
  await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [touchFrom] })
  const middle = { x: (touchFrom.x + touchTo.x) / 2, y: (touchFrom.y + touchTo.y) / 2 }
  for (const point of [middle, touchTo]) {
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [point] })
  }
  await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
  await expect(page.getByRole('button', { name: `${bia}, GOL` })).toBeVisible()

  // Looking at the attendance keeps the lineup being edited; the keyboard switches too.
  await page.getByRole('tab', { name: 'Lista de presença' }).click()
  await expect(page.getByRole('region', { name: 'Confirmado' })).toContainText(ana)
  await page.keyboard.press('ArrowRight')
  await expect(page.getByRole('button', { name: `${bia}, GOL` })).toBeVisible()

  // Tap a player, then the destination.
  await page.getByRole('button', { name: caio, exact: true }).tap()
  await page.getByRole('button', { name: 'Mover para Banco do Whites' }).tap()

  await page.getByRole('button', { name: 'Salvar escalação' }).click()
  await expect(page.getByText('Escalação não salva')).toBeHidden()

  await page.reload()
  await page.waitForLoadState('networkidle')
  await expect(page.getByRole('combobox', { name: 'Formação do Greens' })).toContainText('2-2-2')
  await expect(page.getByRole('list', { name: 'Titulares do Greens' })).toContainText(ana)
  await expect(page.getByRole('list', { name: 'Titulares do Whites' })).toContainText(bia)
  await expect(page.getByRole('region', { name: 'Banco do Whites' })).toContainText(caio)
})
