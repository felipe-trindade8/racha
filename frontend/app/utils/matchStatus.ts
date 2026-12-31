/** Presentation of a match's status, shared by the list, detail and score pages. */
import { MatchStatus } from '~/types/match'

export const matchStatusColor = {
  [MatchStatus.Planned]: 'info',
  [MatchStatus.Finished]: 'success',
  [MatchStatus.Cancelled]: 'neutral',
} as const satisfies Record<MatchStatus, string>

export const matchStatusLabel = {
  [MatchStatus.Planned]: 'Agendada',
  [MatchStatus.Finished]: 'Encerrada',
  [MatchStatus.Cancelled]: 'Cancelada',
} as const satisfies Record<MatchStatus, string>
