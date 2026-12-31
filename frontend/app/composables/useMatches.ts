/**
 * Match list/detail/history state and mutations.
 *
 * Exposes the match list plus pagination metadata, the finished-match history,
 * loading/error flags and the create/update/score mutations. List and history
 * are held in shared SSR-friendly state via `useState`; business logic lives
 * here, API communication in {@link MatchService} (see docs/coding-standards.md).
 */
import { MatchService } from '~/services/MatchService'
import type { ApiError, PaginationMeta } from '~/types/api'
import type {
  LineupPayload,
  MatchHistoryQuery,
  MatchHistoryType,
  MatchPayload,
  MatchQuery,
  MatchScorePayload,
  MatchType,
  MatchUpdatePayload,
  SubstitutionsPayload,
} from '~/types/match'

export function useMatches() {
  const matches = useState<MatchType[]>('matches.list', () => [])
  const meta = useState<PaginationMeta | null>('matches.meta', () => null)
  const history = useState<MatchHistoryType[]>('matches.history', () => [])
  const historyMeta = useState<PaginationMeta | null>('matches.historyMeta', () => null)
  const loading = ref(false)
  const error = ref<ApiError | null>(null)
  const service = new MatchService()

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

  /** Load a page of matches into the shared list. */
  async function fetchList(query?: MatchQuery) {
    await run(async () => {
      const { data, meta: pageMeta } = await service.list(query)
      matches.value = data
      meta.value = pageMeta
    })
  }

  /** Fetch a single match with its teams and rosters, without touching the list. */
  function fetchOne(id: number) {
    return run(async () => (await service.show(id)).data)
  }

  /** Load a page of finished-match history into shared state. */
  async function fetchHistory(query?: MatchHistoryQuery) {
    await run(async () => {
      const { data, meta: pageMeta } = await service.history(query)
      history.value = data
      historyMeta.value = pageMeta
    })
  }

  /** Create a match and prepend it to the current list. */
  function create(payload: MatchPayload) {
    return run(async () => {
      const { data } = await service.create(payload)
      matches.value = [data, ...matches.value]
      return data
    })
  }

  /** Update a match and replace it in the current list when present. */
  function update(id: number, payload: MatchUpdatePayload) {
    return run(async () => {
      const { data } = await service.update(id, payload)
      replaceInList(data)
      return data
    })
  }

  /** Fetch the match sheet, a PDF file, without touching the list. */
  function fetchSheet(id: number) {
    return run(() => service.sheet(id))
  }

  /** Save a match's notes and replace it in the current list when present. */
  function saveNotes(id: number, notes: string | null) {
    return run(async () => {
      const { data } = await service.saveNotes(id, notes)
      replaceInList(data)
      return data
    })
  }

  /** Record a match's score and replace it in the current list when present. */
  function score(id: number, payload: MatchScorePayload) {
    return run(async () => {
      const { data } = await service.score(id, payload)
      replaceInList(data)
      return data
    })
  }

  /** Cancel a planned match and replace it in the current list when present. */
  function cancel(id: number) {
    return run(async () => {
      const { data } = await service.cancel(id)
      replaceInList(data)
      return data
    })
  }

  /** Reopen a finished or cancelled match and replace it in the current list when present. */
  function reopen(id: number) {
    return run(async () => {
      const { data } = await service.reopen(id)
      replaceInList(data)
      return data
    })
  }

  /** Generate balanced rosters and replace the match in the current list when present. */
  function generateTeams(id: number) {
    return run(async () => {
      const { data } = await service.generateTeams(id)
      replaceInList(data)
      return data
    })
  }

  /** Save both teams' lineups and replace the match in the current list when present. */
  function saveLineup(id: number, payload: LineupPayload) {
    return run(async () => {
      const { data } = await service.saveLineup(id, payload)
      replaceInList(data)
      return data
    })
  }

  /** Fetch suggested half-time substitutions without storing them. */
  function suggestSubstitutions(id: number) {
    return run(async () => (await service.suggestSubstitutions(id)).data)
  }

  /** Save the half-time substitutions and replace the match in the current list when present. */
  function saveSubstitutions(id: number, payload: SubstitutionsPayload) {
    return run(async () => {
      const { data } = await service.saveSubstitutions(id, payload)
      replaceInList(data)
      return data
    })
  }

  function replaceInList(match: MatchType) {
    matches.value = matches.value.map((current) => (current.id === match.id ? match : current))
  }

  return {
    matches,
    meta,
    history,
    historyMeta,
    loading,
    error,
    fetchList,
    fetchOne,
    fetchHistory,
    create,
    update,
    fetchSheet,
    saveNotes,
    score,
    cancel,
    reopen,
    generateTeams,
    saveLineup,
    suggestSubstitutions,
    saveSubstitutions,
  }
}
