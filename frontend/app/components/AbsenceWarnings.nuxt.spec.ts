import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { ref } from 'vue'
import AbsenceWarnings from './AbsenceWarnings.vue'
import type { ApiError } from '~/types/api'
import { PlayerStatus, type Player } from '~/types/player'

const { fetchAbsenceWarnings } = vi.hoisted(() => ({ fetchAbsenceWarnings: vi.fn() }))
const error = ref<ApiError | null>(null)

mockNuxtImport('usePlayers', () => () => ({ fetchAbsenceWarnings, error }))

function makePlayer(id: number, name: string, nickname: string | null = null): Player {
  return {
    id,
    name,
    nickname,
    rating: 3,
    status: PlayerStatus.Active,
    isGuest: false,
    phone: null,
    positions: [],
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

describe('AbsenceWarnings', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    error.value = null
  })

  it('links each absent player to their edit page', async () => {
    fetchAbsenceWarnings.mockResolvedValue([makePlayer(1, 'Ana'), makePlayer(2, 'Beatriz', 'Bia')])
    const wrapper = await mountSuspended(AbsenceWarnings)

    expect(wrapper.text()).toContain('Faltaram às últimas 4 partidas sem avisar')
    expect(wrapper.findAll('a').map((link) => [link.text(), link.attributes('href')])).toEqual([
      ['Ana', '/admin/players/1/edit'],
      ['Bia', '/admin/players/2/edit'],
    ])
  })

  it('renders nothing when nobody is absent', async () => {
    fetchAbsenceWarnings.mockResolvedValue([])
    const wrapper = await mountSuspended(AbsenceWarnings)

    expect(wrapper.text()).toBe('')
  })

  it('surfaces a load error', async () => {
    fetchAbsenceWarnings.mockImplementation(async () => {
      error.value = { message: 'Something went wrong.' }
      throw error.value
    })
    const wrapper = await mountSuspended(AbsenceWarnings)

    expect(wrapper.text()).toContain('Something went wrong.')
  })
})
