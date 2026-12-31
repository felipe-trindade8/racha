import { describe, it, expect } from 'vitest'
import { buildLineup, formationSlots, lineupPayload, movePlayer, playerAt } from './lineup'
import { FORMATIONS, type MatchTeamType, type TeamPlayerType } from '~/types/match'

function entry(playerId: number, overrides: Partial<TeamPlayerType> = {}): TeamPlayerType {
  return {
    id: playerId,
    playerId,
    positionId: null,
    slot: null,
    gameRating: null,
    isStarter: true,
    ...overrides,
  }
}

function makeTeams(home: TeamPlayerType[], away: TeamPlayerType[] = []): MatchTeamType[] {
  return [
    { id: 10, teamName: 'Reds', formation: '2-2-2', result: null, players: home },
    { id: 11, teamName: 'Blues', formation: null, result: null, players: away },
  ]
}

const bench = { isStarter: false }

describe('lineup', () => {
  it.each(FORMATIONS)('has seven slots with one goalkeeper in %s', (formation) => {
    const slots = formationSlots(formation)

    expect(slots.map(({ slot }) => slot)).toEqual([0, 1, 2, 3, 4, 5, 6])
    expect(slots.filter(({ code }) => code === 'GK')).toHaveLength(1)
  })

  it('keeps the saved slots and defaults the formation', () => {
    const lineup = buildLineup(
      makeTeams([entry(1, { slot: 5 }), entry(2, bench)], [entry(3, { slot: 0 })]),
    )

    expect(lineup.formations).toEqual(['2-2-2', '2-3-1'])
    expect(playerAt(lineup, 0, 5)).toBe(1)
    expect(lineup.placements.get(2)).toEqual({ side: 0, slot: null })
    expect(playerAt(lineup, 1, 0)).toBe(3)
  })

  it('fits starters without a slot by position, leaving the goal for last', () => {
    const lineup = buildLineup(
      makeTeams([
        entry(1),
        entry(2, { position: { id: 4, code: 'FWD', name: 'Forward' } }),
        entry(3, { position: { id: 1, code: 'GK', name: 'Goalkeeper' } }),
      ]),
    )

    expect(playerAt(lineup, 0, 0)).toBe(3)
    expect(playerAt(lineup, 0, 5)).toBe(2)
    expect(playerAt(lineup, 0, 1)).toBe(1)
  })

  it('swaps with whoever is in the slot, also across teams', () => {
    const lineup = buildLineup(makeTeams([entry(1, { slot: 2 })], [entry(2, { slot: 6 })]))
    const moved = movePlayer(lineup, 1, { side: 1, slot: 6 })

    expect(playerAt(moved, 1, 6)).toBe(1)
    expect(playerAt(moved, 0, 2)).toBe(2)
    expect(playerAt(lineup, 0, 2)).toBe(1)
  })

  it('takes out whoever loses the slot to a player not picked', () => {
    const moved = movePlayer(buildLineup(makeTeams([entry(1, { slot: 2 })])), 9, {
      side: 0,
      slot: 2,
    })

    expect([...moved.placements.keys()]).toEqual([9])
  })

  it('builds the payload in a stable order', () => {
    const teams = makeTeams([entry(1, { slot: 0 }), entry(2, bench)])
    const lineup = buildLineup(teams)
    const back = movePlayer(movePlayer(lineup, 1, null), 1, { side: 0, slot: 0 })

    expect(lineupPayload(back, teams)).toEqual(lineupPayload(lineup, teams))
    expect(lineupPayload(lineup, teams).teams[0]).toEqual({
      id: 10,
      formation: '2-2-2',
      players: [
        { player_id: 1, slot: 0 },
        { player_id: 2, slot: null },
      ],
    })
  })
})
