import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mockNuxtImport, mountSuspended } from '@nuxt/test-utils/runtime'
import { ref } from 'vue'
import HomePage from './index.vue'
import type { ApiError } from '~/types/api'
import { AttendanceStatus } from '~/types/attendance'
import { MatchStatus, type MatchHistoryType, type MatchType } from '~/types/match'

const {
  fetchList,
  fetchHistory,
  fetchPlayer,
  fetchWarnings,
  fetchSummary,
  fetchPayments,
  confirm,
} = vi.hoisted(() => ({
  fetchList: vi.fn(),
  fetchHistory: vi.fn(),
  fetchPlayer: vi.fn(),
  fetchWarnings: vi.fn(),
  fetchSummary: vi.fn(),
  fetchPayments: vi.fn(),
  confirm: vi.fn(),
}))

const user = ref<{ id: number; name: string; player_id: number | null }>()
const isAdmin = ref(false)
const matches = ref<MatchType[]>([])
const history = ref<MatchHistoryType[]>([])
const error = ref<ApiError | null>(null)
const attendances = ref<{ playerId: number; status: AttendanceStatus }[]>([])
const ana = { id: 1, name: 'Ana' }

mockNuxtImport('useAuth', () => () => ({
  user,
  isAdmin,
  isAuthenticated: ref(true),
  fetchUser: vi.fn(),
  logout: vi.fn(),
}))
mockNuxtImport('useMatches', () => () => ({ matches, history, error, fetchList, fetchHistory }))
mockNuxtImport('usePlayers', () => () => ({
  fetchOne: fetchPlayer,
  fetchAbsenceWarnings: fetchWarnings,
  error: ref(null),
}))
mockNuxtImport('useAttendance', () => () => ({
  attendances,
  saving: ref(false),
  error: ref(null),
  fetchList: vi.fn(),
  confirm,
}))
mockNuxtImport('useFinances', () => () => ({
  summary: ref({ totals: { income: '100', expense: '150', balance: '-50' }, monthly: [] }),
  error: ref(null),
  fetchSummary,
}))
mockNuxtImport('useReports', () => () => ({
  monthlyPayments: ref({
    total: '120',
    overdueTotal: '60',
    players: [{ isOverdue: true }, { isOverdue: false }],
  }),
  error: ref(null),
  fetchMonthlyPayments: fetchPayments,
}))

function planned(id: number, date: string, home: string): MatchType {
  return {
    id,
    date,
    status: MatchStatus.Planned,
    teams: [
      { id: 10, teamName: home, formation: null, result: null },
      { id: 11, teamName: 'Blues', formation: null, result: null },
    ],
    createdAt: '',
    updatedAt: '',
  }
}

describe('home page', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    fetchPlayer.mockResolvedValue(ana)
    fetchWarnings.mockResolvedValue([])
    user.value = { id: 1, name: 'Ana', player_id: 1 }
    isAdmin.value = false
    error.value = null
    matches.value = [planned(2, '2099-02-07', 'Greens'), planned(1, '2099-01-31', 'Reds')]
    attendances.value = [
      { playerId: 2, status: AttendanceStatus.Available },
      { playerId: 3, status: AttendanceStatus.Available },
      { playerId: 4, status: AttendanceStatus.Missing },
    ]
    history.value = [
      {
        id: 9,
        date: '2026-07-04',
        status: MatchStatus.Finished,
        teamA: { id: 1, teamName: 'Whites', result: '3' },
        teamB: { id: 2, teamName: 'Blacks', result: '2' },
      },
    ]
  })

  it('shows the nearest match with its confirmations and the last result', async () => {
    const wrapper = await mountSuspended(HomePage)

    expect(wrapper.find('a[aria-label="Reds x Blues"]').attributes('href')).toBe('/matches/1')
    expect(wrapper.find('a[aria-label="Greens x Blues"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('2 jogadores confirmados')
    expect(wrapper.text()).toContain('3 – 2')
  })

  it('records the own answer', async () => {
    const wrapper = await mountSuspended(HomePage)

    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Vou jogar')!
      .trigger('click')

    expect(confirm).toHaveBeenCalledWith(ana, AttendanceStatus.Available)
  })

  it('neither shows nor requests administrator data for players', async () => {
    const wrapper = await mountSuspended(HomePage)

    expect(wrapper.text()).not.toContain('Saldo em caixa')
    expect(fetchSummary).not.toHaveBeenCalled()
    expect(fetchPayments).not.toHaveBeenCalled()
    expect(fetchWarnings).not.toHaveBeenCalled()
  })

  it('shows the finances to administrators, without an answer when not linked to a player', async () => {
    isAdmin.value = true
    user.value = { id: 1, name: 'Admin', player_id: null }
    const wrapper = await mountSuspended(HomePage)

    expect(wrapper.text()).toContain('-R$ 50,00'.replace(' ', '\u00a0'))
    expect(wrapper.text()).toContain('1 jogador')
    expect(wrapper.text()).not.toContain('Você vai jogar?')
  })

  it('offers a new match to administrators only when none is planned', async () => {
    matches.value = []
    expect((await mountSuspended(HomePage)).text()).toContain('Nenhuma partida marcada.')
    expect((await mountSuspended(HomePage)).text()).not.toContain('Nova partida')

    isAdmin.value = true
    expect((await mountSuspended(HomePage)).text()).toContain('Nova partida')
  })

  it('surfaces a failure instead of claiming there is no match', async () => {
    error.value = { message: 'Server error.' }
    const wrapper = await mountSuspended(HomePage)

    expect(wrapper.text()).toContain('Server error.')
    expect(wrapper.text()).not.toContain('Nenhuma partida marcada.')
  })
})
