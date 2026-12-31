import { describe, expect, it } from 'vitest'
import { MatchStatus, type MatchType } from '~/types/match'
import { nextMatch, today } from './nextMatch'

function match(id: number, date: string, status: MatchStatus = MatchStatus.Planned): MatchType {
  return { id, date, status, teams: [], createdAt: '', updatedAt: '' }
}

describe('nextMatch', () => {
  it('picks the nearest planned match, today included', () => {
    const matches = [match(1, '2026-07-18'), match(2, '2026-07-11'), match(3, '2026-07-04')]

    expect(nextMatch(matches, '2026-07-05')?.id).toBe(2)
    expect(nextMatch(matches, '2026-07-04')?.id).toBe(3)
  })

  it('ignores past, finished and cancelled matches', () => {
    const matches = [
      match(1, '2026-07-04'),
      match(2, '2026-07-11', MatchStatus.Finished),
      match(3, '2026-07-18', MatchStatus.Cancelled),
    ]

    expect(nextMatch(matches, '2026-07-05')).toBeNull()
  })
})

describe('today', () => {
  it('uses the day in São Paulo, not in UTC', () => {
    expect(today(new Date('2026-07-05T02:00:00Z'))).toBe('2026-07-04')
  })
})
