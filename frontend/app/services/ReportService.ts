/**
 * Report API communication.
 *
 * Wraps the {@link useApi} client for the read-only report endpoints. Like the
 * other `XxxService` classes it owns API communication only — state lives in
 * {@link useReports} (see docs/coding-standards.md).
 */
import { BaseService } from '~/services/BaseService'
import type { Resource } from '~/types/api'
import type {
  MatchesReportRow,
  MonthlyPaymentsReport,
  PlayersReportRow,
  ReportQuery,
} from '~/types/report'

export class ReportService extends BaseService<never> {
  constructor() {
    super('reports')
  }

  /** Fetch the open monthly payments by player. */
  monthlyPayments() {
    return this.client<Resource<MonthlyPaymentsReport>>(`${this.resource}/monthly-payments`)
  }

  /** Fetch attendance, play time and rating by player. */
  players(query?: ReportQuery) {
    return this.client<Resource<PlayersReportRow[]>>(`${this.resource}/players`, { query })
  }

  /** Fetch the match results by player. */
  matches(query?: ReportQuery) {
    return this.client<Resource<MatchesReportRow[]>>(`${this.resource}/matches`, { query })
  }
}
