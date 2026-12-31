import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ref, type Component } from 'vue'
import LineupBoard from './LineupBoard.vue'
import { USelect } from '#components'
import type { ApiError } from '~/types/api'
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import type { MatchTeamType, TeamPlayerType } from '~/types/match'
import { PlayerStatus, type Player } from '~/types/player'

const { saveLineup } = vi.hoisted(() => ({ saveLineup: vi.fn() }))
const error = ref<ApiError | null>(null)

mockNuxtImport('useMatches', () => () => ({ saveLineup, loading: ref(false), error }))

function makePlayer(id: number, name: string): Player {
  return {
    id,
    name,
    nickname: null,
    rating: 4,
    status: PlayerStatus.Active,
    isGuest: false,
    phone: null,
    positions: [],
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

function entry(id: number, name: string, slot: number | null): TeamPlayerType {
  return {
    id,
    playerId: id,
    positionId: null,
    slot,
    gameRating: null,
    isStarter: slot !== null,
    player: makePlayer(id, name),
  }
}

function attendance(
  id: number,
  name: string,
  overrides: Partial<AttendanceType> = {},
): AttendanceType {
  return {
    id,
    playerId: id,
    gameMatchId: 7,
    status: AttendanceStatus.Available,
    confirmed: true,
    arrival: AttendanceArrival.OnTime,
    player: makePlayer(id, name),
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
    ...overrides,
  }
}

const teams: MatchTeamType[] = [
  {
    id: 10,
    teamName: 'Reds',
    formation: '2-3-1',
    result: null,
    players: [entry(1, 'Ana', 0), entry(2, 'Bia', null)],
  },
  { id: 11, teamName: 'Blues', formation: '2-2-2', result: null, players: [entry(3, 'Caio', 6)] },
]

function mount(props: Record<string, unknown> = {}) {
  return mountSuspended(LineupBoard, {
    props: { matchId: 7, teams, editable: true, attendances: [attendance(4, 'Davi')], ...props },
  })
}

const click = (wrapper: VueWrapper, label: string) =>
  wrapper.get(`button[aria-label="${label}"]`).trigger('click')
const save = (wrapper: VueWrapper) =>
  wrapper.findAll('button').find((button) => button.text() === 'Salvar escalação')

describe('LineupBoard', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    error.value = null
  })

  it('shows both teams without controls to players', async () => {
    const wrapper = await mount({ editable: false })

    expect(wrapper.get('[aria-label="Titulares do Reds"]').text()).toContain('Ana')
    expect(wrapper.get('[aria-label="Banco do Reds"]').text()).toContain('Bia')
    expect(wrapper.get('[aria-label="Titulares do Blues"]').text()).toContain('Caio')
    expect(wrapper.text()).toContain('2-2-2')
    expect(wrapper.text()).not.toContain('Davi')
    expect(wrapper.text()).not.toContain('média')
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('says when there are no teams to show', async () => {
    const empty = teams.map((team) => ({ ...team, players: [] }))

    expect((await mount({ editable: false, teams: empty })).text()).toContain(
      'Os times ainda não foram definidos.',
    )
  })

  it('moves the selected player to an empty slot and saves', async () => {
    const updated = { id: 7 }
    saveLineup.mockResolvedValue(updated)
    const wrapper = await mount()
    expect(save(wrapper)).toBeUndefined()

    await click(wrapper, 'Davi')
    await click(wrapper, 'Vaga ATA do Reds')
    await save(wrapper)!.trigger('click')
    await flushPromises()

    expect(saveLineup).toHaveBeenCalledWith(7, {
      teams: [
        {
          id: 10,
          formation: '2-3-1',
          players: [
            { player_id: 1, slot: 0 },
            { player_id: 2, slot: null },
            { player_id: 4, slot: 6 },
          ],
        },
        { id: 11, formation: '2-2-2', players: [{ player_id: 3, slot: 6 }] },
      ],
    })
    expect(wrapper.emitted('saved')).toEqual([[updated]])
  })

  it('swaps a starter with a bench player', async () => {
    const wrapper = await mount()

    await click(wrapper, 'Ana, GOL')
    await click(wrapper, 'Bia')

    expect(wrapper.find('button[aria-label="Bia, GOL"]').exists()).toBe(true)
    expect(wrapper.get('[aria-label="Banco do Reds"]').text()).toContain('Ana')
  })

  it('takes a player out and discards the changes', async () => {
    const wrapper = await mount()

    await click(wrapper, 'Caio, ATA')
    await click(wrapper, 'Mover para Fora dos times')
    expect(wrapper.get('[aria-label="Fora dos times"]').text()).toContain('Caio')

    const discard = wrapper.findAll('button').find((button) => button.text() === 'Descartar')
    await discard!.trigger('click')
    expect(wrapper.find('button[aria-label="Caio, ATA"]').exists()).toBe(true)
    expect(save(wrapper)).toBeUndefined()
    expect(wrapper.emitted('dirty')).toEqual([[true], [false]])
  })

  it('changes the position of the slots with the formation', async () => {
    const wrapper = await mount()

    wrapper.findAllComponents(USelect as Component)[1]!.vm.$emit('update:modelValue', '4-1-1')
    await flushPromises()

    expect(wrapper.findAll('[aria-label="Vaga DEF do Blues"]')).toHaveLength(4)
    expect(save(wrapper)).toBeDefined()
  })

  it('offers only players who can be added', async () => {
    const wrapper = await mount({
      attendances: [
        attendance(4, 'Davi'),
        attendance(5, 'Edu', { status: AttendanceStatus.Missing }),
        attendance(6, 'Fred', { arrival: AttendanceArrival.Absent }),
        attendance(7, 'Gil', { isOverdue: true }),
      ],
    })

    expect(wrapper.get('[aria-label="Fora dos times"]').findAll('li')).toHaveLength(1)
  })

  it('surfaces an error and keeps the draft', async () => {
    saveLineup.mockImplementation(async () => {
      error.value = { message: 'The lineup cannot be changed.' }
      throw error.value
    })
    const wrapper = await mount()

    await click(wrapper, 'Davi')
    await click(wrapper, 'Vaga ATA do Reds')
    await save(wrapper)!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('The lineup cannot be changed.')
    expect(wrapper.find('button[aria-label="Davi, ATA"]').exists()).toBe(true)
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('shows the shirt number next to the position', async () => {
    const ana = entry(1, 'Ana', 0)
    const wrapper = await mount({
      teams: [
        { ...teams[0]!, players: [{ ...ana, player: { ...ana.player!, shirtNumber: 99 } }] },
        teams[1]!,
      ],
    })

    const shirts = wrapper.findAllComponents({ name: 'PlayerShirt' })
    const text = (name: string) => shirts.find((s) => s.props('name') === name)!.text()
    expect(text('Ana')).toMatch(/99\s*GOL/)
    expect(text('Caio')).not.toMatch(/\d/)
  })
})
