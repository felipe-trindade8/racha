<script setup lang="ts">
/**
 * Financial, player and match reports (administrator-only).
 *
 * Mobile-first page with a tab for each report, driven by {@link useReports}.
 * The player and match reports share a range of months; the financial one always
 * shows everything still open. The page is gated by the `admin` middleware.
 */
import type { TabsItem } from '@nuxt/ui'
import type {
  MatchesReportRow,
  MonthlyPaymentsReportRow,
  PlayersReportRow,
  ReportQuery,
} from '~/types/report'

definePageMeta({ middleware: 'admin' })

const { monthlyPayments, players, matches, loading, error, fetchMonthlyPayments, fetchStats } =
  useReports()

const tab = ref('financial')
const tabItems: TabsItem[] = [
  { label: 'Financial', value: 'financial' },
  { label: 'Players', value: 'players' },
  { label: 'Matches', value: 'matches' },
]

const from = ref('')
const to = ref('')
const query = computed<ReportQuery>(() => ({
  from: from.value || undefined,
  to: to.value || undefined,
}))

const paymentColumns = [
  { label: 'Months', value: (row: MonthlyPaymentsReportRow) => row.months.join(', ') },
  { label: 'Total', value: (row: MonthlyPaymentsReportRow) => row.total },
]

const playerColumns = [
  { label: 'Present', value: (row: PlayersReportRow) => row.attended },
  { label: 'Missed', value: (row: PlayersReportRow) => row.missed },
  { label: 'Halves', value: (row: PlayersReportRow) => row.halves },
  { label: 'Rating', value: (row: PlayersReportRow) => row.averageRating?.toFixed(1) ?? '–' },
]

const matchColumns = [
  { label: 'Played', value: (row: MatchesReportRow) => row.matches },
  { label: 'W', value: (row: MatchesReportRow) => row.wins },
  { label: 'D', value: (row: MatchesReportRow) => row.draws },
  { label: 'L', value: (row: MatchesReportRow) => row.losses },
  { label: 'Points', value: (row: MatchesReportRow) => `${row.pointsRate}%` },
]

/** Reload the player and match reports; errors surface through `error`. */
async function loadStats() {
  try {
    await fetchStats(query.value)
  } catch {
    // Captured in `error` by useReports and rendered below.
  }
}

// Load every report up front so switching tabs is instant. One after the other,
// because they share the loading and error state.
try {
  await fetchMonthlyPayments()
  await fetchStats(query.value)
} catch {
  // Captured in `error` by useReports and rendered below.
}
watch(query, loadStats)
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <h1 class="text-2xl font-semibold text-default">Reports</h1>

    <UTabs v-model="tab" :items="tabItems" :content="false" class="w-full" />

    <div v-if="tab !== 'financial'" class="flex gap-3">
      <UFormField label="From" class="w-full">
        <UInput v-model="from" type="month" class="w-full" />
      </UFormField>
      <UFormField label="To" class="w-full">
        <UInput v-model="to" type="month" class="w-full" />
      </UFormField>
    </div>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <USkeleton v-else-if="loading" class="h-60 w-full" />

    <template v-else-if="tab === 'financial' && monthlyPayments">
      <div class="grid grid-cols-2 gap-4">
        <UCard>
          <p class="text-sm text-muted">Open</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-default">
            {{ monthlyPayments.total }}
          </p>
        </UCard>
        <UCard>
          <p class="text-sm text-muted">Overdue</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-error">
            {{ monthlyPayments.overdueTotal }}
          </p>
        </UCard>
      </div>
      <ReportTable
        :rows="monthlyPayments.players"
        :columns="paymentColumns"
        empty="No open monthly payments."
      >
        <template #player="{ row }">
          <UBadge v-if="row.isOverdue" color="error" variant="subtle" size="sm">Overdue</UBadge>
        </template>
      </ReportTable>
    </template>

    <template v-else-if="tab === 'players'">
      <ReportTable :rows="players" :columns="playerColumns" empty="No players found." />
      <p class="text-sm text-muted">
        Finished matches only. A full match is 2 halves; the rating is the average of the match
        ratings.
      </p>
    </template>

    <template v-else-if="tab === 'matches'">
      <ReportTable
        :rows="matches"
        :columns="matchColumns"
        empty="No finished matches with rosters in this period."
      />
      <p class="text-sm text-muted">
        Points: share of the possible points won, with 3 for a win and 1 for a draw.
      </p>
    </template>
  </div>
</template>
