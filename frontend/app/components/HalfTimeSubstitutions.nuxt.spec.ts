import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import HalfTimeSubstitutions from './HalfTimeSubstitutions.vue'
import { USelect } from '#components'
import type { ApiError } from '~/types/api'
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
      players: [
        entry(1, 'Ana', true),
        entry(2, 'Bia', true),
        entry(3, 'Caio', false),
        entry(4, 'Davi', false),
      ],
      substitutions,
    },
    { id: 11, teamName: 'Blues', formation: null, result: null, players: [], substitutions: [] },
  ]
}

const suggestion: SubstitutionType[] = [
  { gameMatchTeamId: 10, playerInId: 3, playerOutId: 1 },
  { gameMatchTeamId: 10, playerInId: 4, playerOutId: 2 },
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
    props: { matchId: 7, teams: makeTeams(), editable: true },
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
        { player_in_id: 4, player_out_id: 2 },
      ],
    })
    expect(wrapper.emitted('saved')).toEqual([[saved]])
  })

  it('lets a bench player stay, freeing the starter for the others', async () => {
    const wrapper = await mountWithSuggestion()
    // USelect is generic, which the test utils do not type as a component.
    const selects = () => wrapper.findAllComponents(USelect) as unknown as VueWrapper[]
    const labels = (index: number) =>
      (selects()[index]!.props() as { items: { label: string }[] }).items.map(({ label }) => label)

    // Ana is taken by the first row, so the second one does not offer her.
    expect(labels(1)).toEqual(['Fica no banco', 'Bia'])

    selects()[0]!.vm.$emit('update:modelValue', 0)
    await flushPromises()
    expect(labels(1)).toEqual(['Fica no banco', 'Ana', 'Bia'])

    await click(wrapper, 'Salvar substituições')
    expect(saveSubstitutions).toHaveBeenCalledWith(7, {
      substitutions: [{ player_in_id: 4, player_out_id: 2 }],
    })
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
    expect(wrapper.findAllComponents(USelect)).toHaveLength(2)
    expect(wrapper.emitted('saved')).toBeUndefined()
  })
})
