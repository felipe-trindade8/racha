<script setup lang="ts">
/**
 * A match's half-time substitutions.
 *
 * Lists the recorded ones for every role. When `editable`, an administrator can
 * also start from the backend's suggestion or from the recorded ones, choose who
 * enters and who leaves in each, add or remove some, and save. Everyone available
 * who is not starting can enter, for either team, once. The updated match is
 * emitted so the parent page stays the owner of it.
 */
import type { AttendanceType } from '~/types/attendance'
import type { MatchTeamType, MatchType, SubstitutionType } from '~/types/match'

const props = withDefaults(
  defineProps<{
    matchId: number
    teams: MatchTeamType[]
    attendances?: AttendanceType[]
    editable?: boolean
    /** Why the substitutions cannot be edited now, if so. */
    blocked?: string
  }>(),
  { attendances: () => [], editable: false, blocked: undefined },
)

const emit = defineEmits<{ saved: [match: MatchType] }>()

const { suggestSubstitutions, saveSubstitutions, loading, error } = useMatches()

/** A substitution being edited; a player is missing until chosen. */
interface DraftRow {
  key: number
  gameMatchTeamId: number
  playerInId?: number
  playerOutId?: number
  /** Who a draw chose to leave, if so. */
  drawnId?: number
}

/** The substitutions being edited; null while not editing. */
const draft = ref<DraftRow[] | null>(null)
let lastKey = 0

const recorded = computed(() => props.teams.flatMap((team) => team.substitutions ?? []))

const groups = computed(() =>
  props.teams
    .map((team) => ({
      id: team.id,
      name: team.teamName,
      rows: (draft.value ?? recorded.value.map((row, key): DraftRow => ({ key, ...row }))).filter(
        ({ gameMatchTeamId }) => gameMatchTeamId === team.id,
      ),
    }))
    .filter(({ rows }) => draft.value || rows.length > 0),
)

const isComplete = computed(() =>
  (draft.value ?? []).every(({ playerInId, playerOutId }) => playerInId && playerOutId),
)

// New rosters or saved substitutions make the draft obsolete.
watch(
  () => props.teams,
  () => {
    draft.value = null
  },
)

const names = computed(() => {
  const entries = props.teams.flatMap((team) => team.players ?? [])
  return new Map(
    [...props.attendances, ...entries].map(({ playerId, player }) => [
      playerId,
      player?.nickname ?? player?.name ?? `#${playerId}`,
    ]),
  )
})

function playerName(playerId?: number) {
  return playerId === undefined ? '' : (names.value.get(playerId) ?? `#${playerId}`)
}

const starterIds = computed(() =>
  props.teams.flatMap((team) => team.players ?? []).flatMap((p) => (p.isStarter ? p.playerId : [])),
)

/** Everyone who may enter: available and not starting, or already entering. */
const candidateIds = computed(() => {
  const available = props.attendances.filter(canPlay).map(({ playerId }) => playerId)
  const entering = recorded.value.map(({ playerInId }) => playerInId)
  return [...new Set([...available, ...entering])].filter((id) => !starterIds.value.includes(id))
})

/** Players as options, without those another row already uses. */
function options(ids: number[], row: DraftRow, field: 'playerInId' | 'playerOutId') {
  const taken = (draft.value ?? [])
    .filter((current) => current.key !== row.key)
    .map((current) => current[field])

  return ids
    .filter((id) => !taken.includes(id))
    .map((id) => ({ label: playerName(id), value: id }))
    .sort((a, b) => a.label.localeCompare(b.label))
}

function leavingOptions(row: DraftRow) {
  const team = props.teams.find(({ id }) => id === row.gameMatchTeamId)
  const ids = (team?.players ?? []).filter((p) => p.isStarter).map((p) => p.playerId)
  return options(ids, row, 'playerOutId')
}

function edit(rows: SubstitutionType[]) {
  draft.value = rows.map(({ isDrawn, ...row }) => ({
    key: ++lastKey,
    ...row,
    drawnId: isDrawn ? row.playerOutId : undefined,
  }))
}

/** Whoever a draw chose and still leaves. */
const drawn = computed(() =>
  (draft.value ?? [])
    .filter(({ drawnId, playerOutId }) => drawnId !== undefined && drawnId === playerOutId)
    .map(({ playerOutId }) => playerName(playerOutId)),
)

function addRow(gameMatchTeamId: number) {
  draft.value = [...(draft.value ?? []), { key: ++lastKey, gameMatchTeamId }]
}

function removeRow(row: DraftRow) {
  draft.value = (draft.value ?? []).filter(({ key }) => key !== row.key)
}

async function onSuggest() {
  try {
    edit(await suggestSubstitutions(props.matchId))
  } catch {
    // Captured in `error` by useMatches and rendered below.
  }
}

async function onSave() {
  const substitutions = (draft.value ?? []).map(({ playerInId, playerOutId }) => ({
    player_in_id: playerInId!,
    player_out_id: playerOutId!,
  }))

  try {
    emit('saved', await saveSubstitutions(props.matchId, { substitutions }))
  } catch {
    // Captured in `error` by useMatches and rendered below.
  }
}
</script>

<template>
  <section v-if="editable || groups.length > 0" class="flex flex-col gap-3">
    <h2 class="text-2xl font-bold text-highlighted">Substituições do intervalo</h2>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <p v-if="groups.length === 0" class="text-sm text-muted">Nenhuma substituição ainda.</p>

    <section
      v-for="group in groups"
      :key="group.id"
      :aria-labelledby="`substitutions-${group.id}`"
      class="rounded-lg border border-default"
    >
      <h3
        :id="`substitutions-${group.id}`"
        class="truncate border-b border-default px-3 py-2 font-medium text-default"
      >
        {{ group.name }}
      </h3>
      <ul class="divide-y divide-default">
        <li
          v-for="(row, index) in group.rows"
          :key="row.key"
          class="flex items-center gap-2 px-3 py-2"
        >
          <span class="grid min-w-0 flex-1 grid-cols-2 items-center gap-3">
            <span class="flex min-w-0 items-center gap-2 text-default">
              <UIcon name="i-lucide-arrow-up" class="shrink-0 text-success" />
              <USelect
                v-if="draft"
                v-model="row.playerInId"
                :items="options(candidateIds, row, 'playerInId')"
                placeholder="Entra"
                :aria-label="`Quem entra no ${group.name}, troca ${index + 1}`"
                class="w-full min-w-0"
              />
              <span v-else class="truncate">{{ playerName(row.playerInId) }}</span>
            </span>
            <span class="flex min-w-0 items-center gap-2 text-muted">
              <UIcon name="i-lucide-arrow-down" class="shrink-0 text-error" />
              <USelect
                v-if="draft"
                v-model="row.playerOutId"
                :items="leavingOptions(row)"
                placeholder="Sai"
                :aria-label="`Quem sai do ${group.name}, troca ${index + 1}`"
                class="w-full min-w-0"
              />
              <span v-else class="truncate">{{ playerName(row.playerOutId) }}</span>
            </span>
          </span>
          <UButton
            v-if="draft"
            icon="i-lucide-x"
            color="neutral"
            variant="ghost"
            :aria-label="`Remover a troca ${index + 1} do ${group.name}`"
            @click="removeRow(row)"
          />
        </li>
        <li v-if="draft" class="px-3 py-2">
          <UButton
            icon="i-lucide-plus"
            color="neutral"
            variant="ghost"
            size="sm"
            label="Adicionar troca"
            :aria-label="`Adicionar troca no ${group.name}`"
            @click="addRow(group.id)"
          />
        </li>
      </ul>
    </section>

    <p v-if="drawn.length" class="flex items-start gap-2 text-sm text-default">
      <UIcon name="i-lucide-dices" class="mt-0.5 shrink-0" />
      Empate no rodízio. O sorteio escolheu para sair: {{ formatList(drawn) }}.
    </p>

    <p v-if="editable && blocked" class="text-sm text-muted">{{ blocked }}</p>

    <div v-if="editable" class="flex flex-wrap gap-2">
      <template v-if="draft">
        <UButton
          label="Salvar substituições"
          :loading="loading"
          :disabled="!isComplete || !!blocked"
          @click="onSave"
        />
        <UButton
          label="Cancelar"
          color="neutral"
          variant="ghost"
          :disabled="loading"
          @click="draft = null"
        />
      </template>
      <template v-else>
        <UButton
          icon="i-lucide-arrow-up-down"
          color="neutral"
          variant="subtle"
          label="Sugerir substituições"
          :loading="loading"
          :disabled="!!blocked"
          @click="onSuggest"
        />
        <UButton
          icon="i-lucide-pencil"
          color="neutral"
          variant="ghost"
          :label="recorded.length ? 'Editar' : 'Escolher à mão'"
          :disabled="loading || !!blocked"
          @click="edit(recorded)"
        />
      </template>
    </div>
  </section>
</template>
