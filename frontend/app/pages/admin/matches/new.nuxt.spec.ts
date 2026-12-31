import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import NewMatchPage from './new.vue'
import MatchForm from '~/components/MatchForm.vue'
import { MatchStatus, type MatchPayload, type MatchType } from '~/types/match'

const loading = ref(false)
const { create, navigateTo } = vi.hoisted(() => ({
  create: vi.fn(),
  navigateTo: vi.fn(),
}))

mockNuxtImport('useMatches', () => () => ({ create, loading }))
mockNuxtImport('navigateTo', () => navigateTo)

const payload: MatchPayload = {
  date: '2026-07-11',
  teams: [{ team_name: 'Reds' }, { team_name: 'Blues' }],
}

const created: MatchType = {
  id: 1,
  date: '2026-07-11',
  status: MatchStatus.Planned,
  teams: [
    { id: 10, teamName: 'Reds', formation: null, result: null },
    { id: 11, teamName: 'Blues', formation: null, result: null },
  ],
  createdAt: '2026-07-01T00:00:00Z',
  updatedAt: '2026-07-01T00:00:00Z',
}

describe('new match page', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    loading.value = false
  })

  it('creates the match and opens it on success', async () => {
    create.mockResolvedValue(created)
    const wrapper = await mountSuspended(NewMatchPage)

    wrapper.findComponent(MatchForm).vm.$emit('submit', payload)
    await flushPromises()

    expect(create).toHaveBeenCalledWith(payload)
    expect(navigateTo).toHaveBeenCalledWith('/matches/1')
  })

  it('surfaces a server validation error without navigating', async () => {
    create.mockRejectedValue({
      message: 'Validation failed',
      errors: { teams: ['A match must have exactly two teams.'] },
    })
    const wrapper = await mountSuspended(NewMatchPage)

    wrapper.findComponent(MatchForm).vm.$emit('submit', payload)
    await flushPromises()

    expect(navigateTo).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Validation failed')
  })
})
