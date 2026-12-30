/**
 * Report state.
 *
 * Exposes the three administrator reports plus loading/error flags. They are
 * held in shared SSR-friendly state via `useState`; API communication lives in
 * {@link ReportService} (see docs/coding-standards.md).
 */
import { ReportService } from '~/services/ReportService'
import type { ApiError } from '~/types/api'
import type {
  MatchesReportRow,
  MonthlyPaymentsReport,
  PlayersReportRow,
  ReportQuery,
} from '~/types/report'

export function useReports() {
  const monthlyPayments = useState<MonthlyPaymentsReport | null>(
    'reports.monthlyPayments',
    () => null,
  )
  const players = useState<PlayersReportRow[]>('reports.players', () => [])
  const matches = useState<MatchesReportRow[]>('reports.matches', () => [])
  const loading = ref(false)
  const error = ref<ApiError | null>(null)
  const service = new ReportService()

  /**
   * Run a service call while tracking loading and error state. The error is
   * captured for consumers and re-thrown so callers can react to failures.
   */
  async function run<T>(action: () => Promise<T>): Promise<T> {
    loading.value = true
    error.value = null
    try {
      return await action()
    } catch (e) {
      error.value = e as ApiError
      throw e
    } finally {
      loading.value = false
    }
  }

  /** Load the open monthly payments. */
  async function fetchMonthlyPayments() {
    monthlyPayments.value = await run(async () => (await service.monthlyPayments()).data)
  }

  /** Load the player and match reports for the same range of months. */
  async function fetchStats(query?: ReportQuery) {
    await run(async () => {
      const [playersReport, matchesReport] = await Promise.all([
        service.players(query),
        service.matches(query),
      ])
      players.value = playersReport.data
      matches.value = matchesReport.data
    })
  }

  return { monthlyPayments, players, matches, loading, error, fetchMonthlyPayments, fetchStats }
}
