/**
 * Rotation scale contract types: who sat out each half.
 *
 * These mirror the backend rotation endpoints (see docs/product.md for the
 * rules). Response keys are camelCase; the write-side keys stay snake_case, as in
 * the JSON wire contract.
 */

/** How many times, and when, a player served one of the halves. */
export interface RotationHalf {
  /** Set by an administrator for what was served on paper; null when unknown. */
  starting: number | null
  /** What counts before the recorded matches. */
  base: number
  /** `base` plus the recorded matches. */
  total: number
  /** The recorded matches, `YYYY-MM-DD`, oldest first. */
  dates: string[]
}

/** A player on the scale. */
export interface RotationRow {
  playerId: number
  name: string
  nickname: string | null
  firstHalf: RotationHalf
  secondHalf: RotationHalf
}

/** Body accepted by `PUT /rotation/starting-counts`; players left out keep theirs. */
export type StartingCountsPayload = {
  players: { player_id: number; first_half: number | null; second_half: number | null }[]
}
