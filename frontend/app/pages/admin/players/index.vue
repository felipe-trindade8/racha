<script setup lang="ts">
/**
 * Player roster list (administrator-only).
 *
 * Mobile-first list of players with debounced search, a status filter and
 * server-side pagination, driven by {@link usePlayers}. Listing is an
 * administrator-only action on the backend (PlayerPolicy::viewAny), so the page
 * is gated by the `admin` middleware; the create action is additionally guarded
 * by `isAdmin` for clarity. Each {@link PlayerCard} shows the numbers from the
 * reports, which the list does without when they cannot be loaded.
 * {@link AbsenceWarnings} tops the list.
 */
import { PlayerStatus, type PlayerQuery } from '~/types/player'

definePageMeta({ middleware: 'admin' })

const PER_PAGE = 15
const SEARCH_DEBOUNCE_MS = 300

const { isAdmin } = useAuth()
const { players, meta, loading, error, fetchList } = usePlayers()
const { fetchStats, statsOf } = useReports()

const ALL_STATUSES = 'all'

const searchInput = ref('')
const appliedSearch = ref('')
const statusFilter = ref<string>(ALL_STATUSES)
const page = ref(1)

const statusItems = [
  { label: 'Todos', value: ALL_STATUSES },
  { label: 'Ativos', value: PlayerStatus.Active },
  { label: 'Lesionados', value: PlayerStatus.Injured },
  { label: 'Inativos', value: PlayerStatus.Inactive },
]

const query = computed<PlayerQuery>(() => ({
  search: appliedSearch.value || undefined,
  status: statusFilter.value === ALL_STATUSES ? undefined : (statusFilter.value as PlayerStatus),
  per_page: PER_PAGE,
  page: page.value,
}))

const hasResults = computed(() => players.value.length > 0)

/** Refetch the current page; errors are surfaced through the composable's `error`. */
async function load() {
  try {
    await fetchList(query.value)
  } catch {
    // The error is captured in `error` by usePlayers and rendered below.
  }
}

// Initial server-side render load, then refetch whenever the query changes.
await Promise.all([load(), fetchStats().catch(() => null)])
watch(query, load)

// Debounce the search box and reset to the first page on a new term.
let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(searchInput, (value) => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    appliedSearch.value = value.trim()
    page.value = 1
  }, SEARCH_DEBOUNCE_MS)
})

// Reset to the first page when the status filter changes.
function onStatusChange(value: string) {
  statusFilter.value = value
  page.value = 1
}
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-4">
    <div class="flex items-center justify-between gap-3">
      <h1 class="text-2xl font-semibold text-default">Jogadores</h1>
      <UButton
        v-if="isAdmin"
        to="/admin/players/new"
        icon="i-lucide-plus"
        label="Novo jogador"
        color="primary"
      />
    </div>

    <AbsenceWarnings />

    <div class="flex flex-col gap-3 sm:flex-row">
      <UInput
        v-model="searchInput"
        icon="i-lucide-search"
        placeholder="Busque por nome ou apelido"
        class="w-full"
      />
      <USelect
        :model-value="statusFilter"
        :items="statusItems"
        class="w-full sm:w-48"
        @update:model-value="onStatusChange"
      />
    </div>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <div v-if="loading" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <USkeleton v-for="n in 4" :key="n" class="h-36 w-full rounded-xl" />
    </div>

    <p v-else-if="!hasResults" class="py-8 text-center text-muted">Nenhum jogador encontrado.</p>

    <ul v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <li v-for="player in players" :key="player.id">
        <PlayerCard :player="player" :stats="statsOf(player.id)" show-rating>
          <UButton
            :to="`/admin/players/${player.id}/edit`"
            icon="i-lucide-pencil"
            color="neutral"
            variant="outline"
            size="sm"
            :aria-label="`Editar ${player.name}`"
          />
        </PlayerCard>
      </li>
    </ul>

    <div v-if="meta && meta.last_page > 1" class="flex justify-center">
      <UPagination v-model:page="page" :total="meta.total" :items-per-page="PER_PAGE" />
    </div>
  </div>
</template>
