import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import MatchPage from './[id].vue'
import AttendanceConfirm from '~/components/AttendanceConfirm.vue'
import MatchScoreboard from '~/components/MatchScoreboard.vue'
import AttendanceList from '~/components/AttendanceList.vue'
import type { ApiError } from '~/types/api'
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import { MatchStatus, type MatchType } from '~/types/match'
import { PlayerStatus, type Player } from '~/types/player'

const { fetchMatch, generateTeams, cancel, reopen, fetchPlayer, fetchList, confirm } = vi.hoisted(
  () => ({
    cancel: vi.fn(),
    reopen: vi.fn(),
    fetchMatch: vi.fn(),
    generateTeams: vi.fn(),
    fetchPlayer: vi.fn(),
    fetchList: vi.fn(),
    confirm: vi.fn(),
  }),
)

const attendances = ref<AttendanceType[]>([])
const saving = ref(false)
const error = ref<ApiError | null>(null)
const generateError = ref<ApiError | null>(null)
// The global auth guard also calls useAuth(); give it the shape it reads so the
// mock satisfies both the page and the middleware.
const user = ref<{ id: number; player_id: number | null }>({ id: 1, player_id: 1 })
const isAuthenticated = ref(true)
const isAdmin = ref(false)

mockNuxtImport('useMatches', () => () => ({
  fetchOne: fetchMatch,
  generateTeams,
  fetchSheet,
  cancel,
  reopen,
  loading: ref(false),
  error: generateError,
}))
const players = ref<Player[]>([])
const fetchPlayers = vi.fn()

mockNuxtImport('usePlayers', () => () => ({
  players,
  fetchList: fetchPlayers,
  fetchOne: fetchPlayer,
}))
mockNuxtImport('useAttendance', () => () => ({ attendances, saving, error, fetchList, confirm }))
mockNuxtImport('useAuth', () => () => ({ user, isAuthenticated, isAdmin, fetchUser: vi.fn() }))
const query = ref<{ tab?: string }>({})
const { navigateTo, saveFile, fetchSheet } = vi.hoisted(() => ({
  navigateTo: vi.fn(),
  saveFile: vi.fn(),
  fetchSheet: vi.fn(),
}))
mockNuxtImport('saveFile', () => saveFile)
mockNuxtImport('useRoute', () => () => ({
  params: { id: '7' },
  get query() {
    return query.value
  },
}))
mockNuxtImport('navigateTo', () => navigateTo)

function makePlayer(id: number, name: string): Player {
  return {
    id,
    name,
    nickname: null,
    rating: 3,
    status: PlayerStatus.Active,
    isGuest: false,
    phone: null,
    positions: [],
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

function makeAttendance(player: Player, status: AttendanceStatus): AttendanceType {
  return {
    id: player.id,
    playerId: player.id,
    gameMatchId: 7,
    status,
    confirmed: true,
    arrival: AttendanceArrival.OnTime,
    player,
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

function makeMatch(status: MatchStatus): MatchType {
  const finished = status === MatchStatus.Finished
  return {
    id: 7,
    date: '2026-07-11',
    status,
    teams: [
      { id: 10, teamName: 'Reds', formation: null, result: finished ? '3' : null },
      { id: 11, teamName: 'Blues', formation: null, result: finished ? '1' : null },
    ],
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

const ana = makePlayer(1, 'Ana')
const bia = makePlayer(2, 'Bia')
const caio = makePlayer(3, 'Caio')

function generateButton(wrapper: VueWrapper) {
  return wrapper.findAll('button').find((button) => button.text() === 'Gerar times equilibrados')
}

describe('match detail page', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    attendances.value = []
    players.value = []
    saving.value = false
    error.value = null
    generateError.value = null
    isAdmin.value = false
    query.value = {}
    navigateTo.mockImplementation((to: { query: { tab: string } }) => {
      query.value = to.query
    })
    user.value = { id: 1, player_id: ana.id }
    fetchMatch.mockResolvedValue(makeMatch(MatchStatus.Planned))
    fetchPlayer.mockResolvedValue(ana)
  })

  it('loads the match, the own player and the attendance list', async () => {
    const wrapper = await mountSuspended(MatchPage)

    expect(fetchMatch).toHaveBeenCalledWith(7)
    expect(fetchPlayer).toHaveBeenCalledWith(ana.id)
    expect(fetchList).toHaveBeenCalledWith({ per_page: 100 })
    expect(wrapper.findComponent(MatchScoreboard).text()).toContain('Reds')
    expect(wrapper.findComponent(MatchScoreboard).text()).toContain('Blues')
    expect(wrapper.text()).toContain('Ninguém confirmou ainda.')
  })

  it('groups the confirmation list by status', async () => {
    attendances.value = [
      makeAttendance(ana, AttendanceStatus.Available),
      makeAttendance(bia, AttendanceStatus.Injured),
      makeAttendance(caio, AttendanceStatus.Available),
    ]
    const wrapper = await mountSuspended(MatchPage)

    const available = wrapper.get('[aria-labelledby="attendance-available"]')
    expect(available.findAll('li').map((item) => item.text())).toEqual(['Ana', 'Caio'])
    const injured = wrapper.get('[aria-labelledby="attendance-injured"]')
    expect(injured.findAll('li').map((item) => item.text())).toEqual(['Bia'])
    expect(wrapper.find('[aria-labelledby="attendance-missing"]').exists()).toBe(false)
  })

  it('says who the draw left out, unless they start after all', async () => {
    attendances.value = [ana, bia, caio].map((p) => makeAttendance(p, AttendanceStatus.Available))
    const match = makeMatch(MatchStatus.Planned)
    match.drawnOut = [ana.id, bia.id, caio.id]
    match.teams[0]!.players = [
      { id: 1, playerId: caio.id, positionId: null, slot: null, gameRating: null, isStarter: true },
    ]
    fetchMatch.mockResolvedValue(match)
    const wrapper = await mountSuspended(MatchPage)

    expect(wrapper.text()).toContain('deixou fora do primeiro tempo: Ana e Bia.')
  })

  it('confirms the own attendance with the chosen status', async () => {
    const wrapper = await mountSuspended(MatchPage)

    wrapper.findComponent(AttendanceConfirm).vm.$emit('confirm', AttendanceStatus.Injured)
    await flushPromises()

    expect(confirm).toHaveBeenCalledWith(ana, AttendanceStatus.Injured, undefined)
  })

  it('highlights the own current status', async () => {
    attendances.value = [
      makeAttendance(ana, AttendanceStatus.Missing),
      makeAttendance(bia, AttendanceStatus.Available),
    ]
    const wrapper = await mountSuspended(MatchPage)

    expect(wrapper.findComponent(AttendanceConfirm).props('current')).toBe(AttendanceStatus.Missing)
  })

  it('surfaces a rejected confirmation', async () => {
    confirm.mockImplementation(async () => {
      error.value = { message: 'Only active players can confirm.' }
      throw error.value
    })
    const wrapper = await mountSuspended(MatchPage)

    wrapper.findComponent(AttendanceConfirm).vm.$emit('confirm', AttendanceStatus.Available)
    await flushPromises()

    expect(wrapper.text()).toContain('Only active players can confirm.')
  })

  it('shows only the list to a user without a linked player', async () => {
    user.value = { id: 1, player_id: null }
    attendances.value = [makeAttendance(bia, AttendanceStatus.Available)]
    const wrapper = await mountSuspended(MatchPage)

    expect(fetchPlayer).not.toHaveBeenCalled()
    expect(wrapper.findComponent(AttendanceConfirm).exists()).toBe(false)
    expect(wrapper.text()).toContain('Bia')
  })

  it('lets an administrator answer for the players who have not', async () => {
    isAdmin.value = true
    players.value = [caio, bia, ana]
    attendances.value = [makeAttendance(ana, AttendanceStatus.Available)]
    const wrapper = await mountSuspended(MatchPage)
    const list = wrapper.findComponent(AttendanceList)

    expect(fetchPlayers).toHaveBeenCalledWith({ status: PlayerStatus.Active, per_page: 100 })
    expect(list.props('unanswered')).toEqual([bia, caio])

    list.vm.$emit('answer', bia, AttendanceStatus.Missing)
    await flushPromises()
    expect(confirm).toHaveBeenCalledWith(bia, AttendanceStatus.Missing, undefined)
  })

  it('does not load the other players for a player', async () => {
    players.value = [bia]
    const wrapper = await mountSuspended(MatchPage)

    expect(fetchPlayers).not.toHaveBeenCalled()
    expect(wrapper.text()).not.toContain('Bia')
  })

  it('locks the confirmation once the match is finished', async () => {
    fetchMatch.mockResolvedValue(makeMatch(MatchStatus.Finished))
    const wrapper = await mountSuspended(MatchPage)

    expect(wrapper.findComponent(AttendanceConfirm).exists()).toBe(false)
    expect(wrapper.text()).toContain('3 – 1')
  })

  it('lets an administrator generate the teams and shows the new rosters', async () => {
    isAdmin.value = true
    const planned = makeMatch(MatchStatus.Planned)
    generateTeams.mockResolvedValue({
      ...planned,
      teams: [ana, bia].map((player, index) => ({
        ...planned.teams[index]!,
        players: [
          {
            id: index,
            playerId: player.id,
            positionId: null,
            slot: null,
            gameRating: null,
            isStarter: false,
            player,
          },
        ],
      })),
    })
    const wrapper = await mountSuspended(MatchPage)
    expect(wrapper.find('[aria-label="Banco do Reds"]').text()).not.toContain('Ana')

    await generateButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(generateTeams).toHaveBeenCalledWith(7)
    expect(wrapper.get('[aria-label="Banco do Reds"]').text()).toContain('Ana')
    expect(wrapper.text()).toContain('média 3,0')
    expect(wrapper.get('[aria-label="Banco do Blues"]').text()).toContain('Bia')
  })

  it('surfaces an error when the teams cannot be generated', async () => {
    isAdmin.value = true
    generateTeams.mockImplementation(async () => {
      generateError.value = { message: 'At least two available players are needed.' }
      throw generateError.value
    })
    const wrapper = await mountSuspended(MatchPage)

    await generateButton(wrapper)!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('At least two available players are needed.')
  })

  it('offers generating teams only to administrators on planned matches', async () => {
    expect(generateButton(await mountSuspended(MatchPage))).toBeUndefined()

    isAdmin.value = true
    fetchMatch.mockResolvedValue(makeMatch(MatchStatus.Finished))
    expect(generateButton(await mountSuspended(MatchPage))).toBeUndefined()
  })

  it('lets an administrator cancel and reopen the match', async () => {
    isAdmin.value = true
    cancel.mockResolvedValue(makeMatch(MatchStatus.Cancelled))
    reopen.mockResolvedValue(makeMatch(MatchStatus.Planned))
    const wrapper = await mountSuspended(MatchPage)
    const button = (label: string) => wrapper.findAll('button').find((b) => b.text() === label)

    await button('Cancelar partida')!.trigger('click')
    await flushPromises()

    expect(cancel).toHaveBeenCalledWith(7)
    expect(wrapper.text()).toContain('Cancelada')
    expect(wrapper.findComponent(AttendanceConfirm).exists()).toBe(false)
    expect(generateButton(wrapper)).toBeUndefined()

    await button('Reabrir partida')!.trigger('click')
    await flushPromises()

    expect(reopen).toHaveBeenCalledWith(7)
    expect(button('Cancelar partida')).toBeDefined()
  })

  it('saves the sheet as a PDF for administrators', async () => {
    const sheet = new Blob(['%PDF-'])
    fetchSheet.mockResolvedValue(sheet)
    const button = (wrapper: VueWrapper) =>
      wrapper.findAll('button').find((b) => b.text() === 'Salvar súmula em PDF')
    expect(button(await mountSuspended(MatchPage))).toBeUndefined()

    isAdmin.value = true
    await button(await mountSuspended(MatchPage))!.trigger('click')
    await flushPromises()

    expect(fetchSheet).toHaveBeenCalledWith(7)
    expect(saveFile).toHaveBeenCalledWith(sheet, 'sumula-2026-07-11.pdf')
  })

  it('does not offer cancelling to players or on a finished match', async () => {
    expect((await mountSuspended(MatchPage)).text()).not.toContain('Cancelar partida')

    isAdmin.value = true
    fetchMatch.mockResolvedValue(makeMatch(MatchStatus.Finished))
    expect((await mountSuspended(MatchPage)).text()).not.toContain('Cancelar partida')
  })

  it('opens on the attendance and gives the score tab to administrators only', async () => {
    const openTab = (wrapper: VueWrapper) =>
      wrapper.get('[role="tab"][aria-selected="true"]').text()
    const tabs = (wrapper: VueWrapper) => wrapper.findAll('[role="tab"]').map((t) => t.text())
    query.value = { tab: 'score' }

    const asPlayer = await mountSuspended(MatchPage)
    expect(tabs(asPlayer)).toEqual(['Lista de presença', 'Times'])
    expect(openTab(asPlayer)).toBe('Lista de presença')

    isAdmin.value = true
    const asAdmin = await mountSuspended(MatchPage)
    expect(tabs(asAdmin)).toEqual(['Lista de presença', 'Times', 'Placar'])
    expect(openTab(asAdmin)).toBe('Placar')
  })

  it('keeps what is being edited when switching tabs', async () => {
    isAdmin.value = true
    query.value = { tab: 'score' }
    const wrapper = await mountSuspended(MatchPage)
    const open = async (label: string) => {
      const target = wrapper.findAll('[role="tab"]').find((t) => t.text() === label)!
      await target.trigger('mousedown', { button: 0 })
      await flushPromises()
    }
    await wrapper.get('input[placeholder="Ex.: 3"]').setValue('4')

    await open('Times')
    expect(navigateTo).toHaveBeenCalledWith({ query: { tab: 'teams' } }, { replace: true })
    expect(wrapper.get('[role="tab"][aria-selected="true"]').text()).toBe('Times')

    await open('Placar')
    const input = wrapper.get<HTMLInputElement>('input[placeholder="Ex.: 3"]')
    expect(input.element.value).toBe('4')
  })

  it('surfaces a load error', async () => {
    fetchMatch.mockRejectedValue({ message: 'Resource not found.' })
    const wrapper = await mountSuspended(MatchPage)

    expect(wrapper.text()).toContain('Resource not found.')
  })
})
