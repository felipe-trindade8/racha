import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import MatchScore from './MatchScore.vue'
import ScoreForm from './ScoreForm.vue'
import {
  MatchStatus,
  type MatchScorePayload,
  type MatchType,
  type TeamPlayerType,
} from '~/types/match'

const { score } = vi.hoisted(() => ({ score: vi.fn() }))

mockNuxtImport('useMatches', () => () => ({ score, loading: ref(false) }))

function makeMatch(
  status: MatchStatus,
  results: [string | null, string | null] = [null, null],
  players: TeamPlayerType[] = [],
): MatchType {
  return {
    id: 7,
    date: '2026-07-11',
    status,
    teams: [
      { id: 10, teamName: 'Reds', formation: null, result: results[0], players },
      { id: 11, teamName: 'Blues', formation: null, result: results[1], players: [] },
    ],
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

const payload: MatchScorePayload = { team_a_result: '3', team_b_result: '1' }

describe('MatchScore', () => {
  beforeEach(() => {
    vi.clearAllMocks()
  })

  it('records the score and hands the finished match over', async () => {
    const finished = makeMatch(MatchStatus.Finished, ['3', '1'])
    score.mockResolvedValue(finished)
    const wrapper = await mountSuspended(MatchScore, {
      props: { match: makeMatch(MatchStatus.Planned) },
    })

    wrapper.findComponent(ScoreForm).vm.$emit('submit', payload)
    await flushPromises()

    expect(score).toHaveBeenCalledWith(7, payload)
    expect(wrapper.emitted('saved')).toEqual([[finished]])
  })

  it('surfaces a server error without replacing the form', async () => {
    score.mockRejectedValue({ message: 'A partida está encerrada.', errors: { status: ['x'] } })
    const wrapper = await mountSuspended(MatchScore, {
      props: { match: makeMatch(MatchStatus.Planned) },
    })

    wrapper.findComponent(ScoreForm).vm.$emit('submit', payload)
    await flushPromises()

    expect(wrapper.findComponent(ScoreForm).exists()).toBe(true)
    expect(wrapper.text()).toContain('A partida está encerrada.')
    expect(wrapper.emitted('saved')).toBeUndefined()
  })

  it('asks to reopen a locked match, then starts from the recorded score', async () => {
    const wrapper = await mountSuspended(MatchScore, {
      props: { match: makeMatch(MatchStatus.Cancelled) },
    })
    expect(wrapper.text()).toContain('Esta partida foi cancelada.')

    await wrapper.setProps({ match: makeMatch(MatchStatus.Finished, ['2', '0']) })
    expect(wrapper.text()).toContain('Reabra para alterar o placar.')
    expect(wrapper.findComponent(ScoreForm).exists()).toBe(false)
    await wrapper.get('button').trigger('click')
    expect(wrapper.emitted('reopen')).toHaveLength(1)

    await wrapper.setProps({ match: makeMatch(MatchStatus.Planned, ['2', '0']) })
    const results = wrapper.findComponent(ScoreForm).findAll<HTMLInputElement>('input')
    expect(results.map((input) => input.element.value)).toEqual(['2', '0'])
  })

  it('keeps the typed score when the rosters change and rates only who is on them', async () => {
    const entry = (id: number): TeamPlayerType => ({
      id,
      playerId: id,
      positionId: null,
      slot: null,
      gameRating: 4,
      isStarter: true,
    })
    const wrapper = await mountSuspended(MatchScore, {
      props: { match: makeMatch(MatchStatus.Planned, [null, null], [entry(1), entry(2)]) },
    })
    const [home, away] = wrapper.findAll('input')
    await home!.setValue('5')
    await away!.setValue('4')

    await wrapper.setProps({ match: makeMatch(MatchStatus.Planned, [null, null], [entry(2)]) })
    await wrapper.get('form').trigger('submit.prevent')
    await flushPromises()

    expect(score).toHaveBeenCalledWith(7, {
      team_a_result: '5',
      team_b_result: '4',
      player_ratings: [{ team_player_id: 2, game_rating: 4 }],
    })
  })
})
