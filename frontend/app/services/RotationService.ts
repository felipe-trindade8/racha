/**
 * Rotation scale API communication.
 *
 * Wraps the {@link useApi} client for the rotation endpoints. Like the other
 * `XxxService` classes it owns API communication only — state lives in
 * {@link useRotation} (see docs/coding-standards.md).
 */
import { BaseService } from '~/services/BaseService'
import type { Resource } from '~/types/api'
import type { RotationRow, StartingCountsPayload } from '~/types/rotation'

export class RotationService extends BaseService<never> {
  constructor() {
    super('rotation')
  }

  /** Fetch the scale of the current members. */
  sheet() {
    return this.client<Resource<RotationRow[]>>(this.resource)
  }

  /** Set what players served before the recorded matches. */
  saveStartingCounts(payload: StartingCountsPayload) {
    return this.client<Resource<RotationRow[]>>(`${this.resource}/starting-counts`, {
      method: 'PUT',
      body: payload,
    })
  }
}
