/**
 * Attendance list state and confirmation for a single match.
 *
 * Exposes the match's attendance list plus pagination metadata,
 * loading/saving/error flags and the confirm and arrival mutations. The list is held in
 * shared SSR-friendly state via `useState`, keyed by match so one match never
 * shows another's list; business logic lives here, API communication in
 * {@link AttendanceService} (see docs/coding-standards.md).
 */
import { AttendanceService } from '~/services/AttendanceService'
import type { ApiError, PaginationMeta } from '~/types/api'
import {
  AttendanceArrival,
  type AttendanceQuery,
  type AttendanceStatus,
  type AttendanceType,
} from '~/types/attendance'
import type { Player } from '~/types/player'

/** Placeholder id of a record that is shown before the server has created it. */
const OPTIMISTIC_ID = 0

export function useAttendance(matchId: number) {
  const attendances = useState<AttendanceType[]>(`attendance.${matchId}.list`, () => [])
  const meta = useState<PaginationMeta | null>(`attendance.${matchId}.meta`, () => null)
  const loading = ref(false)
  const saving = ref(false)
  const error = ref<ApiError | null>(null)
  const service = new AttendanceService(matchId)

  /** Load a page of the match's attendance into the shared list. */
  async function fetchList(query?: AttendanceQuery) {
    loading.value = true
    error.value = null
    try {
      const { data, meta: pageMeta } = await service.list(query)
      attendances.value = data
      meta.value = pageMeta
    } catch (e) {
      error.value = e as ApiError
      throw e
    } finally {
      loading.value = false
    }
  }

  /**
   * Confirm (or update) a player's attendance, optionally with their arrival.
   *
   * The new status shows in the list immediately; the server record then
   * replaces it, or the previous state is restored when the request fails. The
   * error is captured for consumers and re-thrown so callers can react.
   */
  async function confirm(player: Player, status: AttendanceStatus, arrival?: AttendanceArrival) {
    const previousList = attendances.value
    const previousMeta = meta.value

    saving.value = true
    error.value = null
    upsert(optimisticRecord(player, status, arrival))
    try {
      const { data } = await service.confirm({
        player_id: player.id,
        status,
        ...(arrival && { arrival }),
      })
      upsert(data)
      return data
    } catch (e) {
      attendances.value = previousList
      meta.value = previousMeta
      error.value = e as ApiError
      throw e
    } finally {
      saving.value = false
    }
  }

  /** Mark how a player turned up and replace their record in the list. */
  async function updateArrival(attendance: AttendanceType, arrival: AttendanceArrival) {
    saving.value = true
    error.value = null
    try {
      const { data } = await service.updateArrival(attendance.id, arrival)
      upsert(data)
      return data
    } catch (e) {
      error.value = e as ApiError
      throw e
    } finally {
      saving.value = false
    }
  }

  function optimisticRecord(
    player: Player,
    status: AttendanceStatus,
    arrival?: AttendanceArrival,
  ): AttendanceType {
    const existing = attendances.value.find((current) => current.playerId === player.id)
    if (existing) return { ...existing, status, confirmed: true, ...(arrival && { arrival }) }

    const now = new Date().toISOString()
    return {
      id: OPTIMISTIC_ID,
      playerId: player.id,
      gameMatchId: matchId,
      status,
      confirmed: true,
      arrival: arrival ?? AttendanceArrival.OnTime,
      player,
      createdAt: now,
      updatedAt: now,
    }
  }

  /** Replace the player's record, or add it keeping the list ordered by name. */
  function upsert(attendance: AttendanceType) {
    const exists = attendances.value.some((current) => current.playerId === attendance.playerId)

    if (exists) {
      attendances.value = attendances.value.map((current) =>
        current.playerId === attendance.playerId ? attendance : current,
      )
      return
    }

    attendances.value = [...attendances.value, attendance].sort((a, b) =>
      a.player.name.localeCompare(b.player.name),
    )
    if (meta.value) {
      meta.value = { ...meta.value, total: meta.value.total + 1 }
    }
  }

  return { attendances, meta, loading, saving, error, fetchList, confirm, updateArrival }
}
