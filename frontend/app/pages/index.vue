<script setup lang="ts">
/**
 * Home (all roles): the next match with the own answer, and the last result.
 * Administrators also see the group's finances and the absence warnings.
 */
import { MatchStatus, type MatchHistoryType, type MatchType } from '~/types/match'

// The backend maximum. The list comes newest first, so the nearest match is last.
const PER_PAGE = 100

const { user, isAdmin } = useAuth()
const { matches, history, error, fetchList, fetchHistory } = useMatches()

// Failures are captured in `error` by useMatches and rendered below.
await Promise.allSettled([
  fetchList({ status: MatchStatus.Planned, per_page: PER_PAGE }),
  fetchHistory({ per_page: 1 }),
])

// Copied, since the matches page fills the same shared lists while this one leaves.
const next = ref<MatchType | null>(error.value ? null : nextMatch(matches.value))
const last = ref<MatchHistoryType | null>(error.value ? null : (history.value[0] ?? null))
</script>

<template>
  <div class="mx-auto flex max-w-5xl flex-col gap-6">
    <h1 class="text-3xl font-bold text-highlighted">Olá, {{ user?.name }}</h1>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <AbsenceWarnings v-if="isAdmin" />

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
      <section v-if="!error" class="flex flex-col gap-3">
        <h2 class="text-2xl font-bold text-highlighted">Próxima partida</h2>
        <NextMatch v-if="next" :match="next" />
        <UCard v-else>
          <p class="text-muted">Nenhuma partida marcada.</p>
          <UButton
            v-if="isAdmin"
            to="/admin/matches/new"
            icon="i-lucide-plus"
            label="Nova partida"
            class="mt-3"
          />
        </UCard>
      </section>

      <div class="flex flex-col gap-6">
        <section v-if="isAdmin" class="flex flex-col gap-3">
          <h2 class="text-2xl font-bold text-highlighted">Caixa</h2>
          <FinanceHighlights />
        </section>

        <section v-if="last" class="flex flex-col gap-3">
          <h2 class="text-2xl font-bold text-highlighted">Último resultado</h2>
          <MatchScoreboard
            :home="last.teamA"
            :away="last.teamB"
            :date="last.date"
            :status="last.status"
            :to="`/matches/${last.id}`"
          />
        </section>
      </div>
    </div>
  </div>
</template>
