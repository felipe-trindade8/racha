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
  { label: 'Financeiro', value: 'financial' },
  { label: 'Jogadores', value: 'players' },
  { label: 'Partidas', value: 'matches' },
]

const from = ref('')
const to = ref('')
const query = computed<ReportQuery>(() => ({
  from: from.value || undefined,
  to: to.value || undefined,
}))

const paymentColumns = [
  {
    label: 'Meses',
    value: (row: MonthlyPaymentsReportRow) => row.months.map(formatMonth).join(', '),
  },
  { label: 'Total', value: (row: MonthlyPaymentsReportRow) => formatMoney(row.total) },
]

const playerColumns = [
  { label: 'Presenças', value: (row: PlayersReportRow) => row.attended },
  { label: 'Faltas', value: (row: PlayersReportRow) => row.missed },
  { label: 'Tempos', value: (row: PlayersReportRow) => row.halves },
  {
    label: 'Nota',
    value: (row: PlayersReportRow) =>
      row.averageRating === null ? '–' : formatDecimal(row.averageRating),
  },
]

const matchColumns = [
  { label: 'Jogos', value: (row: MatchesReportRow) => row.matches },
  { label: 'V', value: (row: MatchesReportRow) => row.wins },
  { label: 'E', value: (row: MatchesReportRow) => row.draws },
  { label: 'D', value: (row: MatchesReportRow) => row.losses },
  { label: 'Aproveitamento', value: (row: MatchesReportRow) => `${row.pointsRate}%` },
]

const attendanceBars = computed(() =>
  players.value.map((row) => ({
    playerId: row.playerId,
    label: row.nickname ?? row.name,
    value: row.attended,
    total: row.attended + row.missed,
    text: String(row.attended),
    detail: `${row.attended} de ${row.attended + row.missed} partidas`,
  })),
)

/**
 * Matches needed to enter the points rate chart: half of what the most frequent
 * player has, so that a single win does not lead it.
 */
const minimumMatches = computed(() =>
  Math.ceil(Math.max(0, ...matches.value.map((row) => row.matches)) / 2),
)

const pointsBars = computed(() =>
  matches.value
    .filter((row) => row.matches >= minimumMatches.value)
    .map((row) => ({
      playerId: row.playerId,
      label: row.nickname ?? row.name,
      value: row.pointsRate,
      total: 100,
      text: `${row.pointsRate}%`,
      detail: `${row.pointsRate}% dos pontos em ${row.matches} ${row.matches === 1 ? 'jogo' : 'jogos'}`,
    })),
)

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
    <h1 class="text-3xl font-bold text-highlighted">Relatórios</h1>

    <UTabs v-model="tab" :items="tabItems" :content="false" class="w-full" />

    <div v-if="tab !== 'financial'" class="flex gap-3">
      <UFormField label="De" class="w-full">
        <UInput v-model="from" type="month" class="w-full" />
      </UFormField>
      <UFormField label="Até" class="w-full">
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
          <p class="text-sm text-muted">Em aberto</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-default">
            {{ formatMoney(monthlyPayments.total) }}
          </p>
        </UCard>
        <UCard>
          <p class="text-sm text-muted">Atrasado</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-error">
            {{ formatMoney(monthlyPayments.overdueTotal) }}
          </p>
        </UCard>
      </div>
      <ReportTable
        :rows="monthlyPayments.players"
        :columns="paymentColumns"
        empty="Nenhuma mensalidade em aberto."
      >
        <template #player="{ row }">
          <UBadge v-if="row.isOverdue" color="error" variant="subtle" size="sm">Atrasado</UBadge>
        </template>
      </ReportTable>
    </template>

    <template v-else-if="tab === 'players'">
      <PlayerBars title="Quem mais joga" :bars="attendanceBars" :legend="['Presenças', 'Faltas']" />
      <ReportTable :rows="players" :columns="playerColumns" empty="Nenhum jogador encontrado." />
      <p class="text-sm text-muted">
        Só partidas encerradas. Uma partida inteira tem 2 tempos; a nota é a média das notas nas
        partidas.
      </p>
    </template>

    <template v-else-if="tab === 'matches'">
      <PlayerBars
        title="Melhores aproveitamentos"
        :bars="pointsBars"
        :legend="['Pontos ganhos', 'Pontos perdidos']"
      />
      <ReportTable
        :rows="matches"
        :columns="matchColumns"
        empty="Nenhuma partida encerrada com times neste período."
      />
      <p class="text-sm text-muted">
        V, E e D: vitórias, empates e derrotas. Aproveitamento: parte dos pontos possíveis que foi
        conquistada, com 3 por vitória e 1 por empate.
        <template v-if="minimumMatches > 1">
          No gráfico só entra quem jogou pelo menos {{ minimumMatches }} partidas, metade do jogador
          mais presente no período.
        </template>
      </p>
    </template>
  </div>
</template>
