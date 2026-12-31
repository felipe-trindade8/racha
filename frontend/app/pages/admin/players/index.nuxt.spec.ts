import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import PlayersPage from './index.vue'
import type { PaginationMeta } from '~/types/api'
import { PlayerStatus, type Player } from '~/types/player'

const cafu: Player = {
  id: 1,
  name: 'Marcos Cafu',
  nickname: 'Cafu',
  rating: 5,
  status: PlayerStatus.Active,
  isGuest: false,
  phone: null,
  positions: [{ id: 1, code: 'RB', name: 'Right Back' }],
  createdAt: '2026-06-12T00:00:00Z',
  updatedAt: '2026-06-12T00:00:00Z',
}

const players = ref<Player[]>([])
const meta = ref<PaginationMeta | null>(null)
const loading = ref(false)
const error = ref<{ message: string } | null>(null)
const fetchList = vi.fn()
const isAdmin = ref(true)

const fetchAbsenceWarnings = vi.fn()
const fetchStats = vi.fn()
const statsOf = vi.fn()

mockNuxtImport('usePlayers', () => () => ({
  players,
  meta,
  loading,
  error,
  fetchList,
  fetchAbsenceWarnings,
}))
mockNuxtImport('useReports', () => () => ({ fetchStats, statsOf }))
mockNuxtImport('useAuth', () => () => ({ isAdmin }))

describe('players list page', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    players.value = [cafu]
    meta.value = { current_page: 1, per_page: 15, total: 1, last_page: 1 }
    loading.value = false
    error.value = null
    isAdmin.value = true
    fetchList.mockResolvedValue(undefined)
    fetchAbsenceWarnings.mockResolvedValue([])
    fetchStats.mockResolvedValue(undefined)
    statsOf.mockReturnValue(null)
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('loads the first page with default query on mount', async () => {
    await mountSuspended(PlayersPage)

    expect(fetchList).toHaveBeenCalledWith({
      search: undefined,
      status: undefined,
      per_page: 15,
      page: 1,
    })
  })

  it('renders the player with nickname, status and position badges', async () => {
    const wrapper = await mountSuspended(PlayersPage)

    expect(wrapper.text()).toContain('Marcos Cafu')
    expect(wrapper.text()).toContain('Cafu')
    expect(wrapper.text()).toContain('Ativo')
    expect(wrapper.text()).toContain('RB')
  })

  it('shows the numbers of each player', async () => {
    statsOf.mockReturnValue({ matches: 12, wins: 7, draws: 2, losses: 3, averageRating: 3.5 })
    const wrapper = await mountSuspended(PlayersPage)

    expect(statsOf).toHaveBeenCalledWith(cafu.id)
    expect(wrapper.get('dl').text()).toContain('12')
    expect(wrapper.get('dl').text()).toContain('3,5')
  })

  it('lists the players even when the numbers cannot be loaded', async () => {
    fetchStats.mockRejectedValue({ message: 'Server error.' })
    const wrapper = await mountSuspended(PlayersPage)

    expect(wrapper.text()).toContain('Marcos Cafu')
    expect(wrapper.find('dl').exists()).toBe(false)
  })

  it('warns about repeated absences', async () => {
    fetchAbsenceWarnings.mockResolvedValue([cafu])
    const wrapper = await mountSuspended(PlayersPage)

    expect(wrapper.text()).toContain('Faltaram às últimas 4 partidas sem avisar')
  })

  it('links the create button to the new player page for an administrator', async () => {
    const wrapper = await mountSuspended(PlayersPage)

    const createLink = wrapper.findAll('a').find((a) => a.text().includes('Novo jogador'))
    expect(createLink).toBeDefined()
    expect(createLink!.attributes('href')).toBe('/admin/players/new')
  })

  it('hides the create button from a non-administrator', async () => {
    isAdmin.value = false
    const wrapper = await mountSuspended(PlayersPage)

    expect(wrapper.text()).not.toContain('Novo jogador')
  })

  it('shows an empty state when there are no players', async () => {
    players.value = []
    const wrapper = await mountSuspended(PlayersPage)

    expect(wrapper.text()).toContain('Nenhum jogador encontrado.')
  })

  it('debounces search input and refetches from the first page', async () => {
    vi.useFakeTimers()
    const wrapper = await mountSuspended(PlayersPage)
    fetchList.mockClear()

    await wrapper.find('input').setValue('cafu')
    expect(fetchList).not.toHaveBeenCalled()

    vi.advanceTimersByTime(300)
    await flushPromises()

    expect(fetchList).toHaveBeenCalledWith(expect.objectContaining({ search: 'cafu', page: 1 }))
  })

  it('surfaces the error message from the composable', async () => {
    error.value = { message: 'Something went wrong.' }
    const wrapper = await mountSuspended(PlayersPage)

    expect(wrapper.text()).toContain('Something went wrong.')
  })
})
