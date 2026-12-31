/**
 * Rotation scale state.
 *
 * Exposes the sheet plus loading/error flags, held in shared SSR-friendly state
 * via `useState`; API communication lives in {@link RotationService} (see
 * docs/coding-standards.md).
 */
import { RotationService } from '~/services/RotationService'
import type { ApiError, Resource } from '~/types/api'
import type { RotationRow, StartingCountsPayload } from '~/types/rotation'

export function useRotation() {
  const rows = useState<RotationRow[]>('rotation.rows', () => [])
  const loading = ref(false)
  const error = ref<ApiError | null>(null)
  const service = new RotationService()

  /** Run a call that answers with the sheet; its error is captured and re-thrown. */
  async function load(action: () => Promise<Resource<RotationRow[]>>) {
    loading.value = true
    error.value = null
    try {
      rows.value = (await action()).data
    } catch (e) {
      error.value = e as ApiError
      throw e
    } finally {
      loading.value = false
    }
  }

  const fetchSheet = () => load(() => service.sheet())
  const saveStartingCounts = (payload: StartingCountsPayload) =>
    load(() => service.saveStartingCounts(payload))

  return { rows, loading, error, fetchSheet, saveStartingCounts }
}
