<script setup lang="ts">
/**
 * A match's half-time substitutions.
 *
 * Lists the recorded ones for every role. When `editable`, an administrator can
 * also load the backend's suggestion (bench players in queue order), change who
 * leaves for each of them, or keep them on the bench, and save. The updated
 * match is emitted so the parent page stays the owner of it.
 */
import type { MatchTeamType, MatchType, SubstitutionType } from '~/types/match'

const props = withDefaults(
  defineProps<{ matchId: number; teams: MatchTeamType[]; editable?: boolean }>(),
  { editable: false },
)

const emit = defineEmits<{ saved: [match: MatchType] }>()

const { suggestSubstitutions, saveSubstitutions, loading, error } = useMatches()

/** Select value for a bench player who does not enter. */
const STAYS = 0

/** The substitutions being edited; null while not editing. */
const draft = ref<SubstitutionType[] | null>(null)

const groups = computed(() =>
  props.teams
    .map((team) => ({
      id: team.id,
      name: team.teamName,
      substitutions: (draft.value ?? props.teams.flatMap((t) => t.substitutions ?? [])).filter(
        ({ gameMatchTeamId }) => gameMatchTeamId === team.id,
      ),
    }))
    .filter(({ substitutions }) => substitutions.length > 0),
)

// New rosters or saved substitutions make the draft obsolete.
watch(
  () => props.teams,
  () => {
    draft.value = null
  },
)

function playerName(playerId: number) {
  const entry = props.teams
    .flatMap((team) => team.players ?? [])
    .find((current) => current.playerId === playerId)

  return entry?.player?.nickname ?? entry?.player?.name ?? `#${playerId}`
}

/** The starters who may leave in this row: those no other row already uses. */
function leavingOptions(row: SubstitutionType) {
  const taken = (draft.value ?? [])
    .filter((current) => current !== row)
    .map(({ playerOutId }) => playerOutId)
  const starters = (props.teams.find(({ id }) => id === row.gameMatchTeamId)?.players ?? []).filter(
    ({ isStarter, playerId }) => isStarter && !taken.includes(playerId),
  )

  return [
    { label: 'Fica no banco', value: STAYS },
    ...starters.map(({ playerId }) => ({ label: playerName(playerId), value: playerId })),
  ]
}

async function onSuggest() {
  try {
    draft.value = await suggestSubstitutions(props.matchId)
  } catch {
    // Captured in `error` by useMatches and rendered below.
  }
}

async function onSave() {
  const substitutions = (draft.value ?? [])
    .filter(({ playerOutId }) => playerOutId !== STAYS)
    .map(({ playerInId, playerOutId }) => ({
      player_in_id: playerInId,
      player_out_id: playerOutId,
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

    <p v-if="groups.length === 0" class="text-sm text-muted">
      {{ draft ? 'Não há ninguém no banco para entrar.' : 'Nenhuma substituição ainda.' }}
    </p>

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
          v-for="row in group.substitutions"
          :key="row.playerInId"
          class="grid grid-cols-2 items-center gap-3 px-3 py-2"
        >
          <span class="flex min-w-0 items-center gap-2 text-default">
            <UIcon name="i-lucide-arrow-up" class="shrink-0 text-success" />
            <span class="truncate">{{ playerName(row.playerInId) }}</span>
          </span>
          <USelect
            v-if="draft"
            v-model="row.playerOutId"
            :items="leavingOptions(row)"
            :aria-label="`Quem sai para entrar ${playerName(row.playerInId)}`"
            class="w-full"
          />
          <span v-else class="flex min-w-0 items-center gap-2 text-muted">
            <UIcon name="i-lucide-arrow-down" class="shrink-0 text-error" />
            <span class="truncate">{{ playerName(row.playerOutId) }}</span>
          </span>
        </li>
      </ul>
    </section>

    <div v-if="editable" class="flex flex-wrap gap-2">
      <template v-if="draft">
        <UButton label="Salvar substituições" :loading="loading" @click="onSave" />
        <UButton
          label="Cancelar"
          color="neutral"
          variant="ghost"
          :disabled="loading"
          @click="draft = null"
        />
      </template>
      <UButton
        v-else
        icon="i-lucide-arrow-up-down"
        color="neutral"
        variant="subtle"
        label="Sugerir substituições"
        :loading="loading"
        @click="onSuggest"
      />
    </div>
  </section>
</template>
