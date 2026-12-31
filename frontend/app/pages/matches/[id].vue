<script setup lang="ts">
/**
 * Match detail (all roles), in tabs that follow the order the work happens.
 *
 * Above them, the scoreboard, the notes and, for administrators, cancelling or
 * reopening the match and saving its sheet as a PDF. The attendance tab has the own answer, for users linked to a player, and
 * the confirmation list. The teams tab has both teams on the pitch
 * ({@link LineupBoard}) and the half-time substitutions. The score tab is for
 * administrators only ({@link MatchScore}).
 *
 * The open tab is in the address (`?tab=`). The hidden ones stay mounted, so
 * switching keeps whatever is being edited.
 *
 * Orchestrates {@link useMatches}, {@link usePlayers} and {@link useAttendance};
 * the latter updates the list optimistically, so a choice is reflected
 * immediately in every tab. The backend re-checks every rule and its errors are
 * surfaced. While the match is planned, administrators also record the players'
 * answers and arrivals, generate the teams, line them up and manage the
 * substitutions.
 */
import type { TabsItem } from '@nuxt/ui'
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
const { fetchSheet, loading: savingSheet, error: sheetError } = useMatches()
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

const tabItems = computed(
  () =>
    [
      { label: 'Lista de presença', value: 'attendance', slot: 'attendance' as const },
      { label: 'Times', value: 'teams', slot: 'teams' as const },
      ...(isAdmin.value ? [{ label: 'Placar', value: 'score', slot: 'score' as const }] : []),
    ] satisfies TabsItem[],
)

/** The open tab, kept in the address; anything unknown opens the first one. */
const tab = computed({
  get: () =>
    tabItems.value.find(({ value }) => value === route.query.tab)?.value ??
    tabItems.value[0]!.value,
  set: (value) => navigateTo({ query: { tab: value } }, { replace: true }),
})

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

/** Cancel the match, or reopen it once cancelled or finished. */
async function onToggleStatus() {
  try {
    match.value = isPlanned.value ? await cancel(id) : await reopen(id)
  } catch {
    // Captured in `statusError` by useMatches and rendered below.
  }
}

async function onSaveSheet() {
  try {
    saveFile(await fetchSheet(id), `sumula-${match.value!.date}.pdf`)
  } catch {
    // Captured in `sheetError` by useMatches and rendered below.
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
        v-if="statusError ?? sheetError"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="(statusError ?? sheetError)!.message"
      />

      <div v-if="isAdmin" class="flex flex-wrap gap-2">
        <UButton
          :icon="isPlanned ? 'i-lucide-calendar-x' : 'i-lucide-lock-open'"
          :color="isPlanned ? 'error' : 'neutral'"
          variant="subtle"
          :label="isPlanned ? 'Cancelar partida' : 'Reabrir partida'"
          :loading="changingStatus"
          @click="onToggleStatus"
        />
        <UButton
          icon="i-lucide-file-down"
          color="neutral"
          variant="subtle"
          label="Salvar súmula em PDF"
          :loading="savingSheet"
          @click="onSaveSheet"
        />
      </div>

      <MatchNotes :match="match" :editable="isAdmin" @saved="match = $event" />

      <UTabs
        v-model="tab"
        :items="tabItems"
        :unmount-on-hide="false"
        class="w-full"
        :ui="{ content: 'pt-2' }"
      >
        <template #attendance>
          <div class="flex flex-col gap-4">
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

            <section class="flex flex-col gap-3" aria-label="Lista de presença">
              <p v-if="isAdmin && isPlanned" class="text-sm text-muted">
                Marque como cada um chegou: isso já confirma quem não respondeu. Registre também as
                respostas dadas por fora; depois das 12h do dia da partida, elas entram como atraso.
                Atrasados só começam jogando se faltar gente, e quem faltou fica fora. Gere os times
                de novo depois de qualquer mudança.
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
          </div>
        </template>

        <template #teams>
          <div class="flex flex-col gap-4">
            <section class="flex flex-col gap-3">
              <p v-if="drawnOut.length" class="flex items-start gap-2 text-sm text-default">
                <UIcon name="i-lucide-dices" class="mt-0.5 shrink-0" />
                Empate no rodízio. O sorteio deixou fora do primeiro tempo:
                {{ formatList(drawnOut) }}.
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
                    Substitui os dois times e as substituições. Começam sete em cada time, com um
                    goleiro. O
                    <ULink to="/rotation" class="font-medium text-primary">rodízio</ULink> decide
                    quem fica fora; quem ficar pode entrar no intervalo, em qualquer um dos times.
                    Convidados só completam os times.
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
          </div>
        </template>

        <template #score>
          <MatchScore
            :match="match"
            :reopening="changingStatus"
            @saved="match = $event"
            @reopen="onToggleStatus"
          />
        </template>
      </UTabs>
    </template>
  </div>
</template>
