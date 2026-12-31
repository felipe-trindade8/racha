<script setup lang="ts">
/**
 * The next match on the home page: its scoreboard, how many confirmed and, for
 * users linked to a player, the control to answer without opening the match.
 */
import type { ApiError } from '~/types/api'
import { AttendanceStatus } from '~/types/attendance'
import type { MatchType } from '~/types/match'
import type { Player } from '~/types/player'

// The backend maximum: the group has 20–30 players, so the list fits one page.
const PER_PAGE = 100

const props = defineProps<{ match: MatchType }>()

const { user } = useAuth()
const { fetchOne: fetchPlayer } = usePlayers()
const { attendances, saving, error, fetchList, confirm } = useAttendance(props.match.id)

const player = ref<Player | null>(null)
const loadError = ref<string | null>(null)
const playerId = user.value?.player_id ?? null

try {
  const [loadedPlayer] = await Promise.all([
    playerId === null ? null : fetchPlayer(playerId),
    fetchList({ per_page: PER_PAGE }),
  ])
  player.value = loadedPlayer
} catch (e) {
  loadError.value = (e as ApiError).message
}

const ownStatus = computed(
  () => attendances.value.find((current) => current.playerId === playerId)?.status ?? null,
)

const confirmedLabel = computed(() => {
  const count = attendances.value.filter(
    (current) => current.status === AttendanceStatus.Available,
  ).length
  if (count === 0) return 'Ninguém confirmou ainda.'
  return count === 1 ? '1 jogador confirmado' : `${count} jogadores confirmados`
})

async function onConfirm(status: AttendanceStatus) {
  if (!player.value) return
  try {
    await confirm(player.value, status)
  } catch {
    // Captured in `error` by useAttendance and rendered below.
  }
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <MatchScoreboard
      :home="match.teams[0]"
      :away="match.teams[1]"
      :date="match.date"
      :status="match.status"
      :to="`/matches/${match.id}`"
    >
      <p v-if="!loadError" class="flex items-center gap-2 text-sm text-white/80">
        <UIcon name="i-lucide-users" class="size-4" />{{ confirmedLabel }}
      </p>
    </MatchScoreboard>

    <UAlert
      v-if="loadError || error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="loadError ?? error?.message"
    />

    <UCard v-if="player">
      <p class="mb-3 font-medium text-highlighted">Você vai jogar?</p>
      <AttendanceConfirm :current="ownStatus" :saving="saving" @confirm="onConfirm" />
      <p class="mt-3 text-sm text-muted">
        Responda até as 12h do dia da partida. Quem responde depois perde a vaga de titular.
      </p>
    </UCard>
  </div>
</template>
