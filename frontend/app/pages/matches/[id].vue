<script setup lang="ts">
/**
 * Match detail with rosters and attendance (all roles).
 *
 * Shows the match, both rosters, the half-time substitutions, the confirmation
 * list and — for users linked to a player, while the match is planned — the
 * control to confirm or change their own attendance. Orchestrates {@link useMatches}, {@link usePlayers} and
 * {@link useAttendance}; the latter updates the list optimistically, so a choice
 * is reflected immediately. The backend re-checks every rule and its errors are
 * surfaced. Administrators also get the link to record or correct the score and,
 * while the match is planned, the actions that mark arrivals, generate balanced
 * rosters and manage the substitutions.
 */
import type { ApiError } from '~/types/api'
import type { AttendanceArrival, AttendanceStatus, AttendanceType } from '~/types/attendance'
import { MatchStatus, type MatchType } from '~/types/match'
import type { Player } from '~/types/player'

// The backend maximum: the group has 20–30 players, so the list fits one page.
const PER_PAGE = 100

const route = useRoute()
const id = Number(route.params.id)

const { user, isAdmin } = useAuth()
const { fetchOne, generateTeams, loading: generating, error: generateError } = useMatches()
const { fetchOne: fetchPlayer } = usePlayers()
const { attendances, saving, error, fetchList, confirm, updateArrival } = useAttendance(id)

const match = ref<MatchType | null>(null)
const player = ref<Player | null>(null)
const loadError = ref<string | null>(null)

const playerId = user.value?.player_id ?? null

try {
  const [loadedMatch, loadedPlayer] = await Promise.all([
    fetchOne(id),
    playerId === null ? null : fetchPlayer(playerId),
    fetchList({ per_page: PER_PAGE }),
  ])
  match.value = loadedMatch
  player.value = loadedPlayer
} catch (e) {
  loadError.value = (e as ApiError).message
}

const isFinished = computed(() => match.value?.status === MatchStatus.Finished)

const ownStatus = computed(
  () => attendances.value.find((current) => current.playerId === playerId)?.status ?? null,
)

async function onGenerateTeams() {
  try {
    match.value = await generateTeams(id)
  } catch {
    // Captured in `generateError` by useMatches and rendered below.
  }
}

async function onConfirm(status: AttendanceStatus) {
  if (!player.value) return

  try {
    await confirm(player.value, status)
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
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <div class="flex items-center gap-3">
      <UButton
        to="/matches"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        aria-label="Back to matches"
      />
      <h1 class="text-2xl font-semibold text-default">Match</h1>
    </div>

    <UAlert
      v-if="loadError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="loadError"
    />

    <template v-else-if="match">
      <UCard>
        <div class="flex items-center justify-between gap-3">
          <div class="min-w-0">
            <p class="truncate font-medium text-default">
              {{ match.teams[0]?.teamName ?? 'TBD' }} vs {{ match.teams[1]?.teamName ?? 'TBD' }}
            </p>
            <p class="text-sm text-muted">{{ match.date }}</p>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <span v-if="isFinished" class="font-semibold tabular-nums text-default">
              {{ match.teams[0]?.result ?? '–' }} – {{ match.teams[1]?.result ?? '–' }}
            </span>
            <UBadge :color="isFinished ? 'success' : 'info'" variant="subtle">
              {{ match.status }}
            </UBadge>
          </div>
        </div>
      </UCard>

      <UButton
        v-if="isAdmin"
        :to="`/admin/matches/${match.id}/score`"
        icon="i-lucide-clipboard-pen"
        color="neutral"
        variant="subtle"
        :label="isFinished ? 'Correct score' : 'Record score'"
        class="w-fit"
      />

      <section class="flex flex-col gap-3">
        <h2 class="text-lg font-semibold text-default">Teams</h2>
        <TeamRosters :teams="match.teams" :show-average="isAdmin" />
        <template v-if="isAdmin && !isFinished">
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
              label="Generate balanced teams"
              :loading="generating"
              class="w-fit"
              @click="onGenerateTeams"
            />
            <p class="text-sm text-muted">
              Replaces both teams and their substitutions. Whoever has less play time starts, seven
              on each team with one goalkeeper.
            </p>
          </div>
        </template>
      </section>

      <HalfTimeSubstitutions
        :match-id="match.id"
        :teams="match.teams"
        :editable="isAdmin && !isFinished"
        @saved="match = $event"
      />

      <UAlert
        v-if="error"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="error.message"
      />

      <section v-if="player && !isFinished" class="flex flex-col gap-3">
        <h2 class="text-lg font-semibold text-default">Your attendance</h2>
        <AttendanceConfirm :current="ownStatus" :saving="saving" @confirm="onConfirm" />
        <p class="text-sm text-muted">
          Answer by 12:00 on match day. Later answers lose the starting place.
        </p>
      </section>

      <section class="flex flex-col gap-3">
        <h2 class="text-lg font-semibold text-default">Confirmation list</h2>
        <p v-if="isAdmin && !isFinished" class="text-sm text-muted">
          Late players start on the bench and no-shows are left out. Generate the teams again after
          changing an arrival.
        </p>
        <AttendanceList
          :attendances="attendances"
          :editable="isAdmin && !isFinished"
          @arrival="onArrival"
        />
      </section>
    </template>
  </div>
</template>
