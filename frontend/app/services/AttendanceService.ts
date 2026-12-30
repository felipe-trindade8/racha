/**
 * Attendance API communication.
 *
 * Wraps the {@link useApi} client for a single match's attendance endpoints via
 * the typed helpers on {@link BaseService}; the resource path is nested under
 * the match. Like the other `XxxService` classes it owns API communication only
 * — list state and the optimistic confirm live in {@link useAttendance} (see
 * docs/coding-standards.md).
 */
import { BaseService } from '~/services/BaseService'
import type { Resource } from '~/types/api'
import type {
  AttendanceArrival,
  AttendancePayload,
  AttendanceQuery,
  AttendanceType,
} from '~/types/attendance'

export class AttendanceService extends BaseService<AttendanceType> {
  constructor(matchId: number) {
    super(`matches/${matchId}/attendance`)
  }

  /** Fetch a paginated list of the match's attendance records. */
  override list(query?: AttendanceQuery) {
    return super.list(query)
  }

  /** Confirm (or update) a player's attendance for the match. */
  confirm(payload: AttendancePayload) {
    return super.create(payload)
  }

  /** Mark whether a player arrived on time, late or not at all. */
  updateArrival(id: number, arrival: AttendanceArrival) {
    return this.client<Resource<AttendanceType>>(`${this.resource}/${id}/arrival`, {
      method: 'PATCH',
      body: { arrival },
    })
  }
}
