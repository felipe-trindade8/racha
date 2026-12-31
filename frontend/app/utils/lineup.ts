/**
 * Lineup rules: where each slot of a formation stands on the pitch and how
 * players move between slots, benches and the players not picked.
 *
 * Pure functions, so {@link LineupBoard} only deals with the interaction. The
 * formations mirror the backend `FormationEnum`.
 */
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import {
  FORMATIONS,
  type Formation,
  type LineupPayload,
  type MatchTeamType,
  type TeamPlayerType,
} from '~/types/match'
import { PlayerStatus } from '~/types/player'

export const DEFAULT_FORMATION: Formation = FORMATIONS[0]

/** Index of a team within its match. */
export type Side = 0 | 1

/** Where a picked player is: a formation slot, or the bench when `slot` is null. */
export interface Placement {
  side: Side
  slot: number | null
}

/** Both teams' formations and every picked player; the others are not picked. */
export interface Lineup {
  formations: [Formation, Formation]
  placements: Map<number, Placement>
}

export interface FormationSlot {
  slot: number
  code: string
  /** Percentage across the pitch. */
  x: number
  /** Percentage from the team's own goal line to the halfway line. */
  y: number
}

/** Whether the backend accepts the player in the match's teams and substitutions. */
export function canPlay({ status, arrival, isOverdue, player }: AttendanceType): boolean {
  return (
    status === AttendanceStatus.Available &&
    arrival !== AttendanceArrival.Absent &&
    !isOverdue &&
    player.status === PlayerStatus.Active
  )
}

/** The seven slots of a formation, from the goalkeeper to the attack. */
export function formationSlots(formation: Formation): FormationSlot[] {
  const [defenders, midfielders, forwards] = formation.split('-').map(Number)
  const lines = [
    { code: 'GK', size: 1, y: 12 },
    { code: 'DEF', size: defenders!, y: 38 },
    { code: 'MID', size: midfielders!, y: 63 },
    { code: 'FWD', size: forwards!, y: 88 },
  ]

  return lines
    .flatMap(({ code, size, y }) =>
      Array.from({ length: size }, (_, index) => ({ code, x: ((index + 0.5) / size) * 100, y })),
    )
    .map((place, slot) => ({ slot, ...place }))
}

/**
 * Give every starter a slot. Saved ones are kept; the others, from generated
 * teams or older matches, go to their match position, then to a preferred one
 * and finally wherever there is room, the goal last.
 */
function fitStarters(starters: TeamPlayerType[], formation: Formation): Map<number, number> {
  const free = formationSlots(formation)
  const fitted = new Map<number, number>()

  function take(entry: TeamPlayerType, accepts: (slot: FormationSlot) => boolean) {
    const index = free.findIndex(accepts)
    if (fitted.has(entry.playerId) || index === -1) return
    fitted.set(entry.playerId, free.splice(index, 1)[0]!.slot)
  }

  starters.forEach((entry) => take(entry, ({ slot }) => slot === entry.slot))
  starters.forEach((entry) => take(entry, ({ code }) => code === entry.position?.code))
  starters.forEach((entry) =>
    take(
      entry,
      ({ code }) => !!entry.player?.positions?.some((position) => position.code === code),
    ),
  )
  starters.forEach((entry) => take(entry, ({ code }) => code !== 'GK'))
  starters.forEach((entry) => take(entry, () => true))

  return fitted
}

/** The lineup recorded on the match's teams. */
export function buildLineup(teams: MatchTeamType[]): Lineup {
  const formations = [0, 1].map((side) => teams[side]?.formation ?? DEFAULT_FORMATION)
  const placements = new Map<number, Placement>()

  teams.forEach((team, side) => {
    const entries = team.players ?? []
    const slots = fitStarters(
      entries.filter(({ isStarter }) => isStarter),
      formations[side]!,
    )
    entries.forEach(({ playerId }) =>
      placements.set(playerId, { side: side as Side, slot: slots.get(playerId) ?? null }),
    )
  })

  return { formations: formations as [Formation, Formation], placements }
}

/** The player in the given slot, if any. */
export function playerAt(lineup: Lineup, side: Side, slot: number): number | undefined {
  return [...lineup.placements].find(
    ([, placement]) => placement.side === side && placement.slot === slot,
  )?.[0]
}

/**
 * Move a player to a placement, or out of the match with null. Whoever is in the
 * target slot, or `swapWith`, takes the place the player leaves.
 */
export function movePlayer(
  lineup: Lineup,
  playerId: number,
  target: Placement | null,
  swapWith?: number,
): Lineup {
  const source = lineup.placements.get(playerId)
  const displaced =
    swapWith ?? (target?.slot != null ? playerAt(lineup, target.side, target.slot) : undefined)
  if (displaced === playerId) return lineup

  const placements = new Map(lineup.placements)
  function place(id: number, placement: Placement | null | undefined) {
    if (placement) placements.set(id, placement)
    else placements.delete(id)
  }

  place(playerId, target)
  if (displaced !== undefined) place(displaced, source)

  return { ...lineup, placements }
}

/** The body that saves the lineup, in a stable order so two can be compared. */
export function lineupPayload(lineup: Lineup, teams: MatchTeamType[]): LineupPayload {
  return {
    teams: teams.map(({ id }, side) => ({
      id,
      formation: lineup.formations[side]!,
      players: [...lineup.placements]
        .filter(([, placement]) => placement.side === side)
        .map(([playerId, { slot }]) => ({ player_id: playerId, slot }))
        .sort((a, b) => a.player_id - b.player_id),
    })),
  }
}
