/** Presentation of a player's status, shared by the cards, filters and forms. */
import { PlayerStatus } from '~/types/player'

export const playerStatusLabel = {
  [PlayerStatus.Active]: 'Ativo',
  [PlayerStatus.Injured]: 'Lesionado',
  [PlayerStatus.Inactive]: 'Inativo',
} as const satisfies Record<PlayerStatus, string>
