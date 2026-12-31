import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import HalfTimeSubstitutions from './HalfTimeSubstitutions.vue'
import { USelect } from '#components'
import type { ApiError } from '~/types/api'
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import { MatchStatus, type MatchTeamType, type SubstitutionType } from '~/types/match'
import { PlayerStatus } from '~/types/player'

const { suggestSubstitutions, saveSubstitutions } = vi.hoisted(() => ({
  suggestSubstitutions: vi.fn(),
  saveSubstitutions: vi.fn(),
}))
const error = ref<ApiError | null>(null)

mockNuxtImport('useMatches', () => () => ({
  suggestSubstitutions,
  saveSubstitutions,
  loading: ref(false),
  error,
}))

function entry(id: number, name: string, isStarter: boolean) {
  return {
    id,
    playerId: id,
    positionId: null,
    slot: null,
    gameRating: null,
    isStarter,
    player: {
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
    },
  }
}

function makeTeams(substitutions: SubstitutionType[] = []): MatchTeamType[] {
  return [
    {
      id: 10,
      teamName: 'Reds',
      formation: null,
      result: null,
      players: [entry(1, 'Ana', true), entry(2, 'Bia', true), entry(3, 'Caio', false)],
      substitutions,
    },
    {
      id: 11,
      teamName: 'Blues',
      formation: null,
      result: null,
      players: [entry(5, 'Edu', true)],
      substitutions: [],
    },
  ]
}

function attendance(id: number, name: string, arrival: AttendanceArrival = 'on_time') {
  return {
    id,
    playerId: id,
    gameMatchId: 7,
    status: AttendanceStatus.Available,
    confirmed: true,
    arrival,
    player: entry(id, name, false).player,
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  } satisfies AttendanceType
}

const attendances = [
  attendance(1, 'Ana'),
  attendance(3, 'Caio'),
  attendance(4, 'Davi'),
  attendance(6, 'Fabi', AttendanceArrival.Absent),
]

const suggestion: SubstitutionType[] = [
  { gameMatchTeamId: 10, playerInId: 3, playerOutId: 1 },
  { gameMatchTeamId: 11, playerInId: 4, playerOutId: 5 },
]

async function click(wrapper: VueWrapper, label: string) {
  await wrapper
    .findAll('button')
    .find((button) => button.text() === label)!
    .trigger('click')
  await flushPromises()
}

async function mountWithSuggestion() {
  const wrapper = await mountSuspended(HalfTimeSubstitutions, {
    props: { matchId: 7, teams: makeTeams(), attendances, editable: true },
  })
  await click(wrapper, 'Sugerir substituições')
  return wrapper
}

describe('HalfTimeSubstitutions', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    error.value = null
    suggestSubstitutions.mockImplementation(async () => suggestion.map((row) => ({ ...row })))
  })

  it('renders nothing for players until there are substitutions', async () => {
    const wrapper = await mountSuspended(HalfTimeSubstitutions, {
      props: { matchId: 7, teams: makeTeams() },
    })
    expect(wrapper.text()).toBe('')

    await wrapper.setProps({ teams: makeTeams([suggestion[0]!]) })

    const row = wrapper.get('[aria-labelledby="substitutions-10"] li')
    expect(row.text()).toContain('Caio')
    expect(row.text()).toContain('Ana')
    expect(wrapper.findAll('button')).toHaveLength(0)
  })

  it('saves the suggestion as it is', async () => {
    const saved = {
      id: 7,
      date: '2026-07-11',
      status: MatchStatus.Planned,
      teams: makeTeams(suggestion),
      createdAt: '2026-07-01T00:00:00Z',
      updatedAt: '2026-07-01T00:00:00Z',
    }
    saveSubstitutions.mockResolvedValue(saved)
    const wrapper = await mountWithSuggestion()

    await click(wrapper, 'Salvar substituições')

    expect(suggestSubstitutions).toHaveBeenCalledWith(7)
    expect(saveSubstitutions).toHaveBeenCalledWith(7, {
      substitutions: [
        { player_in_id: 3, player_out_id: 1 },
        { player_in_id: 4, player_out_id: 5 },
      ],
    })
    expect(wrapper.emitted('saved')).toEqual([[saved]])
  })

  it('offers whoever is free and saves only complete substitutions', async () => {
    const wrapper = await mountWithSuggestion()
    // USelect is generic, which the test utils do not type as a component.
    const select = (label: string) =>
      (wrapper.findAllComponents(USelect) as unknown as VueWrapper[]).find(
        (current) => current.vm.$attrs['aria-label'] === label,
      )!
    const labels = (label: string) =>
      (select(label).props() as { items: { label: string }[] }).items.map((item) => item.label)
    const save = () => wrapper.findAll('button').find((b) => b.text() === 'Salvar substituições')!

    // Davi enters the other team, Ana is starting and Fabi did not show up.
    expect(labels('Quem entra no Reds, troca 1')).toEqual(['Caio'])
    expect(labels('Quem sai do Reds, troca 1')).toEqual(['Ana', 'Bia'])

    await wrapper.get('[aria-label="Remover a troca 1 do Blues"]').trigger('click')
    await wrapper.get('[aria-label="Adicionar troca no Reds"]').trigger('click')
    expect(labels('Quem entra no Reds, troca 2')).toEqual(['Davi'])
    expect(labels('Quem sai do Reds, troca 2')).toEqual(['Bia'])
    expect(save().attributes('disabled')).toBeDefined()

    select('Quem entra no Reds, troca 2').vm.$emit('update:modelValue', 4)
    select('Quem sai do Reds, troca 2').vm.$emit('update:modelValue', 2)
    await flushPromises()
    await click(wrapper, 'Salvar substituições')

    expect(saveSubstitutions).toHaveBeenCalledWith(7, {
      substitutions: [
        { player_in_id: 3, player_out_id: 1 },
        { player_in_id: 4, player_out_id: 2 },
      ],
    })
  })

  it('says who was drawn to leave, until someone else is chosen', async () => {
    suggestSubstitutions.mockResolvedValue([{ ...suggestion[0]!, isDrawn: true }, suggestion[1]!])
    const wrapper = await mountWithSuggestion()

    expect(wrapper.text()).toContain('O sorteio escolheu para sair: Ana.')

    const [, leaving] = wrapper.findAllComponents(USelect) as unknown as VueWrapper[]
    leaving!.vm.$emit('update:modelValue', 2)
    await flushPromises()
    expect(wrapper.text()).not.toContain('sorteio')
  })

  it('edits the recorded substitutions without a new suggestion', async () => {
    const wrapper = await mountSuspended(HalfTimeSubstitutions, {
      props: { matchId: 7, teams: makeTeams([suggestion[0]!]), attendances, editable: true },
    })

    await click(wrapper, 'Editar')
    await wrapper.get('[aria-label="Remover a troca 1 do Reds"]').trigger('click')
    await click(wrapper, 'Salvar substituições')

    expect(suggestSubstitutions).not.toHaveBeenCalled()
    expect(saveSubstitutions).toHaveBeenCalledWith(7, { substitutions: [] })
  })

  it('waits while it is blocked', async () => {
    const wrapper = await mountSuspended(HalfTimeSubstitutions, {
      props: { matchId: 7, teams: makeTeams(), editable: true, blocked: 'Salve a escalação.' },
    })

    expect(wrapper.text()).toContain('Salve a escalação.')
    expect(wrapper.findAll('button').every((b) => 'disabled' in b.attributes())).toBe(true)
  })

  it('drops the draft when the rosters change', async () => {
    const wrapper = await mountWithSuggestion()

    await wrapper.setProps({ teams: makeTeams() })

    expect(wrapper.findAllComponents(USelect)).toHaveLength(0)
    expect(wrapper.text()).toContain('Nenhuma substituição ainda.')
  })

  it('surfaces an error and keeps the draft', async () => {
    saveSubstitutions.mockImplementation(async () => {
      error.value = { message: 'Substitutions cannot be changed.' }
      throw error.value
    })
    const wrapper = await mountWithSuggestion()

    await click(wrapper, 'Salvar substituições')

    expect(wrapper.text()).toContain('Substitutions cannot be changed.')
    expect(wrapper.findAllComponents(USelect)).toHaveLength(4)
    expect(wrapper.emitted('saved')).toBeUndefined()
  })
})
