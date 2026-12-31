import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { ref } from 'vue'
import DefaultLayout from './default.vue'

const isAdmin = ref(false)
const path = ref('/')

mockNuxtImport('useAuth', () => () => ({
  user: ref({ id: 1, name: 'Ana', player_id: 1 }),
  isAdmin,
  isAuthenticated: ref(true),
  fetchUser: vi.fn(),
  logout: vi.fn(),
}))
mockNuxtImport('useRoute', () => () => ({ path: path.value }))

async function bottomMenu() {
  const wrapper = await mountSuspended(DefaultLayout)
  return wrapper.findAll('nav').at(-1)!
}

describe('default layout', () => {
  beforeEach(() => {
    isAdmin.value = false
    path.value = '/'
  })

  it('hides the administrator areas from players', async () => {
    const wrapper = await mountSuspended(DefaultLayout)

    expect(wrapper.find('a[href="/matches"]').exists()).toBe(true)
    expect(wrapper.find('a[href^="/admin"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Administração')
  })

  it('lists every area to administrators', async () => {
    isAdmin.value = true

    expect((await bottomMenu()).findAll('a').map((link) => link.text())).toEqual([
      'Início',
      'Partidas',
      'Jogadores',
      'Finanças',
      'Relatórios',
    ])
  })

  it('keeps the area marked on its inner pages', async () => {
    isAdmin.value = true
    path.value = '/admin/matches/7/score'

    expect((await bottomMenu()).findAll('[aria-current="page"]').map((l) => l.text())).toEqual([
      'Partidas',
    ])
  })
})
