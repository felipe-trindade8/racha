<script setup lang="ts">
/**
 * Match detail with rosters and attendance (all roles).
 *
 * Shows the match, both teams on the pitch ({@link LineupBoard}), the half-time
 * substitutions, the confirmation list and — for users linked to a player, while the match is planned — the
 * control to confirm or change their own attendance. Orchestrates {@link useMatches}, {@link usePlayers} and
 * {@link useAttendance}; the latter updates the list optimistically, so a choice
 * is reflected immediately. The backend re-checks every rule and its errors are
 * surfaced. Administrators also cancel the match or reopen a cancelled one, and
 * get the link to record or correct the score and,
 * while the match is planned, the actions that record the players' answers and
 * arrivals, generate balanced rosters, line the teams up and manage the substitutions.
 */
import type { ApiError } from '~/types/api'
import type { AttendanceArrival, AttendanceStatus, AttendanceType } from '~/types/attendance'
import { MatchStatus, type MatchType } from '~/types/match'
import { PlayerStatus, type Player } from '~/types/player'

// The backend maximum: the group has 20–30 players, so the list fits one page.
const PER_PAGE = 100

const route = useRoute()
const id = Number(route.params.id)

const { user, isAdmin } = useAuth()
const { fetchOne, generateTeams, loading: generating, error: generateError } = useMatches()
const { cancel, reopen, loading: changingStatus, error: statusError } = useMatches()
const { players, fetchList: fetchPlayers, fetchOne: fetchPlayer } = usePlayers()
const { attendances, saving, error, fetchList, confirm, updateArrival } = useAttendance(id)

const match = ref<MatchType | null>(null)
const player = ref<Player | null>(null)
const loadError = ref<string | null>(null)
/** The lineup has unsaved changes, which the substitutions would not follow. */
const lineupDirty = ref(false)

const playerId = user.value?.player_id ?? null

try {
  const [loadedMatch, loadedPlayer] = await Promise.all([
    fetchOne(id),
    playerId === null ? null : fetchPlayer(playerId),
    fetchList({ per_page: PER_PAGE }),
    isAdmin.value ? fetchPlayers({ status: PlayerStatus.Active, per_page: PER_PAGE }) : null,
  ])
  match.value = loadedMatch
  player.value = loadedPlayer
} catch (e) {
  loadError.value = (e as ApiError).message
}

const isPlanned = computed(() => match.value?.status === MatchStatus.Planned)
const isFinished = computed(() => match.value?.status === MatchStatus.Finished)

const ownStatus = computed(
  () => attendances.value.find((current) => current.playerId === playerId)?.status ?? null,
)

/** The active players still to answer, guests last; loaded for administrators only. */
const unanswered = computed(() => {
  if (!isAdmin.value) return []

  const answered = new Set(attendances.value.map((current) => current.playerId))
  return players.value
    .filter((current) => !answered.has(current.id))
    .sort((a, b) => Number(a.isGuest) - Number(b.isGuest) || a.name.localeCompare(b.name))
})

/** Who lost the draw for the first half and still does not start. */
const drawnOut = computed(() => {
  const starters = match.value?.teams.flatMap((team) => team.players ?? []) ?? []
  const out = (match.value?.drawnOut ?? []).filter(
    (id) => !starters.some((entry) => entry.isStarter && entry.playerId === id),
  )

  return attendances.value
    .filter((current) => out.includes(current.playerId))
    .map(({ player: { nickname, name } }) => nickname ?? name)
})

/** Cancel the match, or reopen it once cancelled. */
async function onToggleCancelled() {
  try {
    match.value = isPlanned.value ? await cancel(id) : await reopen(id)
  } catch {
    // Captured in `statusError` by useMatches and rendered below.
  }
}

async function onGenerateTeams() {
  try {
    match.value = await generateTeams(id)
  } catch {
    // Captured in `generateError` by useMatches and rendered below.
  }
}

async function onAnswer(answering: Player, status: AttendanceStatus, arrival?: AttendanceArrival) {
  try {
    await confirm(answering, status, arrival)
  } catch {
    // Captured in `error` by useAttendance and rendered below.
  }
}

async function onArrival(attendance: AttendanceType, arrival: AttendanceArrival) {
  try {
    await updateArrival(attendance, arrival)
  } catch {
    // Captured in `error` by useAttendance and rendered below.
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-5xl flex-col gap-4">
    <div class="flex items-center gap-3">
      <UButton
        to="/matches"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        aria-label="Voltar para as partidas"
      />
      <h1 class="text-3xl font-bold text-highlighted">Partida</h1>
    </div>

    <UAlert
      v-if="loadError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="loadError"
    />

    <template v-else-if="match">
      <MatchScoreboard
        :home="match.teams[0]"
        :away="match.teams[1]"
        :date="match.date"
        :status="match.status"
      />

      <UAlert
        v-if="statusError"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="statusError.message"
      />

      <div v-if="isAdmin" class="flex flex-wrap gap-2">
        <UButton
          v-if="isPlanned || isFinished"
          :to="`/admin/matches/${match.id}/score`"
          icon="i-lucide-clipboard-pen"
          color="neutral"
          variant="subtle"
          :label="isFinished ? 'Corrigir placar' : 'Registrar placar'"
        />
        <UButton
          v-if="!isFinished"
          :icon="isPlanned ? 'i-lucide-calendar-x' : 'i-lucide-lock-open'"
          :color="isPlanned ? 'error' : 'neutral'"
          variant="subtle"
          :label="isPlanned ? 'Cancelar partida' : 'Reabrir partida'"
          :loading="changingStatus"
          @click="onToggleCancelled"
        />
      </div>

      <section class="flex flex-col gap-3">
        <h2 class="text-2xl font-bold text-highlighted">Times</h2>
        <p v-if="drawnOut.length" class="flex items-start gap-2 text-sm text-default">
          <UIcon name="i-lucide-dices" class="mt-0.5 shrink-0" />
          Empate no rodízio. O sorteio deixou fora do primeiro tempo: {{ formatList(drawnOut) }}.
        </p>
        <LineupBoard
          :match-id="match.id"
          :teams="match.teams"
          :attendances="attendances"
          :editable="isAdmin && isPlanned"
          :show-ratings="isAdmin"
          @saved="match = $event"
          @dirty="lineupDirty = $event"
        />
        <template v-if="isAdmin && isPlanned">
          <UAlert
            v-if="generateError"
            color="error"
            variant="subtle"
            icon="i-lucide-circle-alert"
            :title="generateError.message"
          />
          <div class="flex flex-col gap-1">
            <UButton
              icon="i-lucide-shuffle"
              label="Gerar times equilibrados"
              :loading="generating"
              class="w-fit"
              @click="onGenerateTeams"
            />
            <p class="text-sm text-muted">
              Substitui os dois times e as substituições. Começam sete em cada time, com um goleiro.
              O <ULink to="/rotation" class="font-medium text-primary">rodízio</ULink> decide quem
              fica fora; quem ficar pode entrar no intervalo, em qualquer um dos times. Convidados
              só completam os times.
            </p>
          </div>
        </template>
      </section>

      <HalfTimeSubstitutions
        :match-id="match.id"
        :teams="match.teams"
        :attendances="attendances"
        :editable="isAdmin && isPlanned"
        :blocked="
          lineupDirty ? 'Salve ou descarte a escalação antes de mexer nas trocas.' : undefined
        "
        @saved="match = $event"
      />

      <UAlert
        v-if="error"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="error.message"
      />

      <section v-if="player && isPlanned" class="flex flex-col gap-3">
        <h2 class="text-2xl font-bold text-highlighted">Sua presença</h2>
        <AttendanceConfirm
          :current="ownStatus"
          :saving="saving"
          @confirm="onAnswer(player, $event)"
        />
        <p class="text-sm text-muted">
          Responda até as 12h do dia da partida. Quem responde depois perde a vaga de titular.
        </p>
      </section>

      <section class="flex flex-col gap-3">
        <h2 class="text-2xl font-bold text-highlighted">Lista de presença</h2>
        <p v-if="isAdmin && isPlanned" class="text-sm text-muted">
          Marque como cada um chegou: isso já confirma quem não respondeu. Registre também as
          respostas dadas por fora; depois das 12h do dia da partida, elas entram como atraso.
          Atrasados só começam jogando se faltar gente, e quem faltou fica fora. Gere os times de
          novo depois de qualquer mudança.
        </p>
        <AttendanceList
          :attendances="attendances"
          :unanswered="unanswered"
          :editable="isAdmin && isPlanned"
          :saving="saving"
          @answer="onAnswer"
          @arrival="onArrival"
        />
      </section>
    </template>
  </div>
</template>
