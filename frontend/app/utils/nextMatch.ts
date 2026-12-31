import { MatchStatus, type MatchType } from '~/types/match'

/** Today in São Paulo, where the group plays, as `YYYY-MM-DD`. */
export function today(now = new Date()): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Sao_Paulo' }).format(now)
}

/** The nearest planned match from the given day on; null when there is none. */
export function nextMatch(matches: MatchType[], from = today()): MatchType | null {
  const upcoming = matches.filter(
    (match) => match.status === MatchStatus.Planned && match.date.slice(0, 10) >= from,
  )
  return upcoming.sort((a, b) => a.date.localeCompare(b.date))[0] ?? null
}
