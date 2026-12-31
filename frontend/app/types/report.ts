/**
 * Report contract types.
 *
 * These mirror the administrator-only backend report endpoints (`/reports/*`).
 * Money amounts arrive as decimal strings, as in the finance types.
 */

/** The player a report row is about. */
export interface ReportPlayer {
  playerId: number
  name: string
  nickname: string | null
}

/** A player's open monthly payments. */
export interface MonthlyPaymentsReportRow extends ReportPlayer {
  /** The open months, oldest first, as `YYYY-MM`. */
  months: string[]
  total: string
  isOverdue: boolean
}

export interface MonthlyPaymentsReport {
  total: string
  overdueTotal: string
  players: MonthlyPaymentsReportRow[]
}

/** A player's attendance, play time and average match rating. */
export interface PlayersReportRow extends ReportPlayer {
  attended: number
  missed: number
  halves: number
  averageRating: number | null
}

/** A player's results; `pointsRate` is a percentage of the possible points. */
export interface MatchesReportRow extends ReportPlayer {
  matches: number
  wins: number
  draws: number
  losses: number
  pointsRate: number
}

/** A player's numbers in finished matches, combining both reports. */
export type PlayerStats = Pick<MatchesReportRow, 'matches' | 'wins' | 'draws' | 'losses'> &
  Pick<PlayersReportRow, 'averageRating'>

/** Inclusive range of months (`YYYY-MM`) accepted by the player and match reports. */
export type ReportQuery = {
  from?: string
  to?: string
}
