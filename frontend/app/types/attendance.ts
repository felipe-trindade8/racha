/**
 * Attendance contract types.
 *
 * These mirror the backend attendance endpoints (see docs/architecture.md and
 * `App\Http\Resources\AttendanceResource`). Resource keys are camelCase, but the
 * write-side `player_id` and the `per_page` query key stay snake_case on purpose
 * — they reflect the JSON wire contract, not frontend code style.
 */
import type { Player } from '~/types/player'

/**
 * A player's availability for a match, mirroring the backend
 * `AttendanceStatusEnum`. `missing` means the player cannot attend.
 */
export const AttendanceStatus = {
  Available: 'available',
  Injured: 'injured',
  Missing: 'missing',
} as const

export type AttendanceStatus = (typeof AttendanceStatus)[keyof typeof AttendanceStatus]

/**
 * How a player turned up, mirroring the backend `AttendanceArrivalEnum`. `late`
 * also covers answers given after the list closed (12:00 on match day).
 */
export const AttendanceArrival = {
  OnTime: 'on_time',
  Late: 'late',
  Absent: 'absent',
} as const

export type AttendanceArrival = (typeof AttendanceArrival)[keyof typeof AttendanceArrival]

/** An attendance record as returned by `AttendanceResource`. */
export interface AttendanceType {
  id: number
  playerId: number
  gameMatchId: number
  status: AttendanceStatus
  confirmed: boolean
  arrival: AttendanceArrival
  /** Has an overdue monthly payment; present for administrators and the player themself. */
  isOverdue?: boolean
  player: Player
  createdAt: string
  updatedAt: string
}

/**
 * Body accepted by the confirm endpoint (`POST /matches/{id}/attendance`).
 * `player_id` defaults to the caller's own linked player when omitted.
 */
export type AttendancePayload = {
  status: AttendanceStatus
  player_id?: number
  /** Administrators only, with the `available` status. */
  arrival?: AttendanceArrival
}

/** Query params accepted by the attendance listing endpoint. */
export type AttendanceQuery = {
  per_page?: number
  page?: number
}
