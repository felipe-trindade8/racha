<script setup lang="ts">
/**
 * Match list & history (all roles).
 *
 * Mobile-first page with two tabs: a "Planned" list of matches with a
 * status/date filter and server-side pagination, and a "History" tab of
 * finished matches with their results. Both are driven by {@link useMatches};
 * the page is read-only (creating, editing and scoring live elsewhere) and each
 * match links to its detail page, where attendance is confirmed. Viewing
 * matches is allowed for every role, so the page relies on the global auth guard
 * and adds no `admin` middleware.
 */
import type { TabsItem } from '@nuxt/ui'
import { MatchStatus, type MatchHistoryQuery, type MatchQuery, type MatchType } from '~/types/match'

const PER_PAGE = 15
const ALL = 'all'

const { isAdmin } = useAuth()
const { matches, meta, history, historyMeta, loading, error, fetchList, fetchHistory } =
  useMatches()

const tab = ref<string>('planned')
const tabItems: TabsItem[] = [
  { label: 'Agendadas', value: 'planned' },
  { label: 'Histórico', value: 'history' },
]

const statusFilter = ref<string>(MatchStatus.Planned)
const dateFilter = ref('')
const page = ref(1)
const historyPage = ref(1)

const statusItems = [
  { label: 'Agendadas', value: MatchStatus.Planned },
  { label: 'Encerradas', value: MatchStatus.Finished },
  { label: 'Canceladas', value: MatchStatus.Cancelled },
  { label: 'Todas', value: ALL },
]

const listQuery = computed<MatchQuery>(() => ({
  status: statusFilter.value === ALL ? undefined : (statusFilter.value as MatchStatus),
  date: dateFilter.value || undefined,
  per_page: PER_PAGE,
  page: page.value,
}))

const historyQuery = computed<MatchHistoryQuery>(() => ({
  per_page: PER_PAGE,
  page: historyPage.value,
}))

const hasMatches = computed(() => matches.value.length > 0)
const hasHistory = computed(() => history.value.length > 0)

/** A match's team at the given side; matches always have two teams. */
function teamName(match: MatchType, side: number) {
  return match.teams[side]?.teamName ?? 'A definir'
}

/** Refetch the current list page; errors surface through the composable's `error`. */
async function loadList() {
  try {
    await fetchList(listQuery.value)
  } catch {
    // Captured in `error` by useMatches and rendered below.
  }
}

/** Refetch the current history page; errors surface through the composable's `error`. */
async function loadHistory() {
  try {
    await fetchHistory(historyQuery.value)
  } catch {
    // Captured in `error` by useMatches and rendered below.
  }
}

// Load both views up front (server-side on first paint) so switching tabs is
// instant, then refetch each whenever its own query changes.
await Promise.all([loadList(), loadHistory()])
watch(listQuery, loadList)
watch(historyQuery, loadHistory)

// Reset to the first page whenever a list filter changes.
watch([statusFilter, dateFilter], () => {
  page.value = 1
})
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <div class="flex items-center justify-between gap-3">
      <h1 class="text-3xl font-bold text-highlighted">Partidas</h1>
      <div class="flex flex-wrap justify-end gap-2">
        <UButton
          to="/rotation"
          icon="i-lucide-refresh-cw"
          label="Rodízio"
          color="neutral"
          variant="subtle"
        />
        <UButton
          v-if="isAdmin"
          to="/admin/matches/new"
          icon="i-lucide-plus"
          label="Nova partida"
          color="primary"
        />
      </div>
    </div>

    <UTabs v-model="tab" :items="tabItems" :content="false" class="w-full" />

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <!-- Planned / list view ------------------------------------------------ -->
    <template v-if="tab === 'planned'">
      <div class="flex flex-col gap-3 sm:flex-row">
        <USelect v-model="statusFilter" :items="statusItems" class="w-full sm:w-40" />
        <UInput v-model="dateFilter" type="date" class="w-full sm:w-44" aria-label="Data" />
      </div>

      <div v-if="loading" class="flex flex-col gap-3">
        <USkeleton v-for="n in 4" :key="n" class="h-36 w-full rounded-xl" />
      </div>

      <p v-else-if="!hasMatches" class="py-8 text-center text-muted">Nenhuma partida encontrada.</p>

      <ul v-else class="flex flex-col gap-3">
        <li v-for="match in matches" :key="match.id">
          <MatchScoreboard
            :home="match.teams[0]"
            :away="match.teams[1]"
            :date="match.date"
            :status="match.status"
            :to="`/matches/${match.id}`"
          >
            <UButton
              v-if="isAdmin && match.status === MatchStatus.Planned"
              :to="`/admin/matches/${match.id}/score`"
              icon="i-lucide-clipboard-pen"
              color="neutral"
              size="sm"
              variant="outline"
              label="Registrar placar"
              :aria-label="`Registrar placar de ${teamName(match, 0)} x ${teamName(match, 1)}`"
            />
          </MatchScoreboard>
        </li>
      </ul>

      <div v-if="meta && meta.last_page > 1" class="flex justify-center">
        <UPagination v-model:page="page" :total="meta.total" :items-per-page="PER_PAGE" />
      </div>
    </template>

    <!-- History view ------------------------------------------------------- -->
    <template v-else>
      <div v-if="loading" class="flex flex-col gap-3">
        <USkeleton v-for="n in 4" :key="n" class="h-36 w-full rounded-xl" />
      </div>

      <p v-else-if="!hasHistory" class="py-8 text-center text-muted">
        Nenhuma partida encerrada ainda.
      </p>

      <ul v-else class="flex flex-col gap-3">
        <li v-for="entry in history" :key="entry.id">
          <MatchScoreboard
            :home="entry.teamA"
            :away="entry.teamB"
            :date="entry.date"
            :status="entry.status"
            :to="`/matches/${entry.id}`"
          />
        </li>
      </ul>

      <div v-if="historyMeta && historyMeta.last_page > 1" class="flex justify-center">
        <UPagination
          v-model:page="historyPage"
          :total="historyMeta.total"
          :items-per-page="PER_PAGE"
        />
      </div>
    </template>
  </div>
</template>
