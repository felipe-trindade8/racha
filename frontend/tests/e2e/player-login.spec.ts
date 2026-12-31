import { expect, test, type Page } from '@playwright/test'

// Credentials seeded by the backend DatabaseSeeder (admin@example.com).
const ADMIN_EMAIL = 'admin@example.com'
const ADMIN_PASSWORD = 'password'

/** Open the login form and sign in (see auth.spec.ts). */
async function login(page: Page, email: string, password: string) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')

  await page.getByLabel('E-mail').fill(email)
  await page.getByLabel('Senha').fill(password)
  await page.getByRole('button', { name: 'Entrar' }).click()
  await expect(page).toHaveURL(/\/$/)
}

async function logout(page: Page) {
  await page.getByRole('button', { name: 'Sair' }).click()
  await expect(page).toHaveURL(/\/login$/)
}

test('an administrator creates a login and the player signs in and changes the password', async ({
  page,
}) => {
  const email = `player-${Date.now()}@example.com`

  // Player 1 comes from the seeder; a rerun updates the login it created.
  await login(page, ADMIN_EMAIL, ADMIN_PASSWORD)
  await page.goto('/admin/players/1/edit')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('E-mail').fill(email)
  await page.getByLabel('Senha').fill('first-pass')
  await page.getByRole('button', { name: /Criar acesso|Salvar acesso/ }).click()
  await expect(page.getByText('Acesso salvo.')).toBeVisible()
  await logout(page)

  await login(page, email, 'first-pass')
  await page.goto('/profile')
  await page.waitForLoadState('networkidle')
  await page.getByLabel('Senha atual').fill('first-pass')
  await page.getByLabel('Nova senha', { exact: true }).fill('second-pass')
  await page.getByLabel('Confirme a nova senha').fill('second-pass')
  await page.getByRole('button', { name: 'Alterar senha' }).click()
  await expect(page.getByText('Senha alterada.')).toBeVisible()
  await logout(page)

  await login(page, email, 'second-pass')
})
