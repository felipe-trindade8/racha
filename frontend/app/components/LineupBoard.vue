<script setup lang="ts">
/**
 * Both teams of a match on a pitch, one on each half, with their benches.
 *
 * When `editable`, for administrators of a planned match, players move between
 * slots, benches, teams and the players not picked, by drag and drop or by
 * selecting a player and then the destination (tap or keyboard). An occupied
 * place swaps both players. Nothing is stored until saved; the updated match is
 * then emitted, so the parent page stays the owner of it.
 *
 * The rules live in `utils/lineup`; the backend re-checks them.
 */
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import { FORMATIONS, type Formation, type MatchTeamType, type MatchType } from '~/types/match'
import { PlayerStatus, type Player } from '~/types/player'

const props = withDefaults(
  defineProps<{
    matchId: number
    teams: MatchTeamType[]
    attendances?: AttendanceType[]
    editable?: boolean
    /** Show the players' ratings and team averages, meant for administrators. */
    showRatings?: boolean
  }>(),
  { attendances: () => [], editable: false, showRatings: false },
)

const emit = defineEmits<{ saved: [match: MatchType] }>()

const { saveLineup, loading, error } = useMatches()

const formationItems = FORMATIONS.map((value) => ({ label: value, value }))
const shirtColors = ['home', 'away'] as const

const saved = computed(() => buildLineup(props.teams))
const savedKey = computed(() => JSON.stringify(lineupPayload(saved.value, props.teams)))
const lineup = ref<Lineup>(saved.value)
const isDirty = computed(
  () => JSON.stringify(lineupPayload(lineup.value, props.teams)) !== savedKey.value,
)

/** The player selected to be moved with a second tap. */
const selected = ref<number | null>(null)

function reset() {
  lineup.value = saved.value
  selected.value = null
}

// New rosters make the draft obsolete; other changes to the match keep it.
watch(savedKey, reset)
watch(() => props.editable, reset)

const entries = computed(
  () => new Map(props.teams.flatMap((team) => team.players ?? []).map((e) => [e.playerId, e])),
)

const players = computed(() => {
  const found = new Map<number, Player>()
  props.attendances.forEach(({ player }) => found.set(player.id, player))
  entries.value.forEach(({ player }) => player && found.set(player.id, player))
  return found
})

/** Confirmed players the backend accepts, plus those just taken out of a team. */
const notPicked = computed(() => {
  const eligible = props.attendances
    .filter(
      ({ status, arrival, isOverdue, player }) =>
        status === AttendanceStatus.Available &&
        arrival !== AttendanceArrival.Absent &&
        !isOverdue &&
        player.status === PlayerStatus.Active,
    )
    .map(({ playerId }) => playerId)

  return [...new Set([...entries.value.keys(), ...eligible])].filter(
    (id) => !lineup.value.placements.has(id),
  )
})

const substitutions = computed(() => {
  const all = props.teams.flatMap((team) => team.substitutions ?? [])
  return new Map<number, 'in' | 'out'>([
    ...all.map(({ playerInId }) => [playerInId, 'in'] as const),
    ...all.map(({ playerOutId }) => [playerOutId, 'out'] as const),
  ])
})

const sides = computed(() =>
  props.teams.slice(0, 2).map((team, index) => {
    const side = index as Side
    const formation = lineup.value.formations[side]
    const placed = [...lineup.value.placements].filter(([, place]) => place.side === side)
    const ratings = placed.map(([id]) => players.value.get(id)?.rating ?? 0)

    return {
      side,
      id: team.id,
      name: team.teamName,
      formation,
      size: placed.length,
      average: ratings.length
        ? formatDecimal(ratings.reduce((sum, rating) => sum + rating, 0) / ratings.length)
        : null,
      bench: placed.filter(([, { slot }]) => slot === null).map(([id]) => id),
      // The first team defends the top goal, the second one the bottom goal.
      slots: formationSlots(formation).map((place) => ({
        ...place,
        label: positionLabel(place.code),
        playerId: placed.find(([, { slot }]) => slot === place.slot)?.[0],
        style:
          side === 0
            ? { left: `${100 - place.x}%`, top: `${place.y / 2}%` }
            : { left: `${place.x}%`, top: `${100 - place.y / 2}%` },
      })),
    }
  }),
)

const isEmpty = computed(() => lineup.value.placements.size === 0)

function playerName(id: number) {
  const player = players.value.get(id)
  return player?.nickname ?? player?.name ?? `#${id}`
}

function shirt(id: number) {
  const player = players.value.get(id)
  return {
    name: playerName(id),
    guest: player?.isGuest,
    badge: props.showRatings ? (entries.value.get(id)?.gameRating ?? player?.rating) : null,
    substitution: isDirty.value ? null : substitutions.value.get(id),
  }
}

/** The first position a player prefers, shown on the shirts outside the pitch. */
function preferred(id: number) {
  const code = players.value.get(id)?.positions?.[0]?.code
  return code && positionLabel(code)
}

function setFormation(side: Side, formation: Formation) {
  const formations: Lineup['formations'] = [...lineup.value.formations]
  formations[side] = formation
  lineup.value = { ...lineup.value, formations }
}

/**
 * Move a player to a drop key: `slot:<side>:<slot>`, `bench:<side>`, `out`, or
 * `player:<id>` for someone outside the pitch, who swaps with a starter.
 */
function moveTo(id: number, key: string) {
  const [kind, first, second] = key.split(':')
  selected.value = null

  if (kind === 'slot') {
    const target = { side: Number(first) as Side, slot: Number(second) }
    lineup.value = movePlayer(lineup.value, id, target)
  } else if (kind === 'bench') {
    lineup.value = movePlayer(lineup.value, id, { side: Number(first) as Side, slot: null })
  } else if (kind === 'player') {
    const other = Number(first)
    const isStarter = lineup.value.placements.get(id)?.slot != null
    const target = lineup.value.placements.get(other) ?? null
    lineup.value = movePlayer(lineup.value, id, target, isStarter ? other : undefined)
  } else {
    lineup.value = movePlayer(lineup.value, id, null)
  }
}

/** Select the player on the first tap; on the second, move the selected one there. */
function onTap(key: string, id?: number) {
  if (selected.value !== null && selected.value !== id) moveTo(selected.value, key)
  else selected.value = selected.value === id ? null : (id ?? null)
}

const { dragging, over, onPointerDown, isPointerClick } = usePointerDrag(moveTo, onTap)

function onClick(event: MouseEvent, key: string, id?: number) {
  if (!isPointerClick(event)) onTap(key, id)
}

async function onSave() {
  try {
    emit('saved', await saveLineup(props.matchId, lineupPayload(lineup.value, props.teams)))
  } catch {
    // Captured in `error` by useMatches and rendered below.
  }
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <div class="grid grid-cols-2 gap-3">
      <div
        v-for="team in sides"
        :key="team.id"
        class="flex min-w-0 flex-col gap-2 rounded-lg border-t-4 bg-elevated px-3 py-2"
        :class="team.side === 0 ? 'border-shirt-home' : 'border-shirt-away'"
      >
        <div class="min-w-0">
          <h3 class="truncate font-semibold text-default">{{ team.name }}</h3>
          <p class="text-sm text-muted">
            {{ team.size }} {{ team.size === 1 ? 'jogador' : 'jogadores'
            }}<template v-if="showRatings && team.average"> · média {{ team.average }}</template>
          </p>
        </div>
        <USelect
          v-if="editable"
          :model-value="team.formation"
          :items="formationItems"
          icon="i-lucide-layout-grid"
          class="w-full sm:w-36"
          :aria-label="`Formação do ${team.name}`"
          @update:model-value="setFormation(team.side, $event as Formation)"
        />
        <p v-else-if="!isEmpty" class="text-sm font-medium tabular-nums text-default">
          {{ team.formation }}
        </p>
      </div>
    </div>

    <p v-if="editable" class="text-sm text-muted">
      Arraste os jogadores, ou toque em um e depois no destino. Se o lugar estiver ocupado, os dois
      trocam.
    </p>

    <p v-if="isEmpty && !editable" class="py-8 text-center text-muted">
      Os times ainda não foram definidos.
    </p>

    <div v-else class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_18rem]">
      <div class="pitch relative h-[44rem] w-full overflow-hidden rounded-xl">
        <span class="pitch-line inset-3 rounded-sm" />
        <span class="pitch-line inset-x-3 top-1/2 h-0" />
        <span class="pitch-line top-1/2 left-1/2 size-28 -translate-1/2 rounded-full" />
        <span class="pitch-line top-3 left-1/2 h-20 w-1/2 -translate-x-1/2" />
        <span class="pitch-line bottom-3 left-1/2 h-20 w-1/2 -translate-x-1/2" />

        <ul v-for="team in sides" :key="team.id" :aria-label="`Titulares do ${team.name}`">
          <li
            v-for="place in team.slots"
            :key="place.slot"
            class="absolute flex min-h-16 min-w-16 -translate-1/2 items-center justify-center rounded-lg"
            :class="{ 'bg-white/30': over === `slot:${team.side}:${place.slot}` }"
            :style="place.style"
            :data-drop="`slot:${team.side}:${place.slot}`"
          >
            <component
              :is="editable ? 'button' : 'span'"
              v-if="place.playerId !== undefined"
              :type="editable ? 'button' : undefined"
              class="rounded-lg text-white"
              :class="{
                'cursor-grab touch-none select-none focus-visible:outline-2 focus-visible:outline-white':
                  editable,
                'ring-2 ring-white': selected === place.playerId,
                'opacity-30': dragging?.id === place.playerId,
              }"
              :aria-pressed="editable ? selected === place.playerId : undefined"
              :aria-label="`${playerName(place.playerId)}, ${place.label}`"
              @pointerdown="
                editable && onPointerDown($event, `slot:${team.side}:${place.slot}`, place.playerId)
              "
              @click="
                editable && onClick($event, `slot:${team.side}:${place.slot}`, place.playerId)
              "
            >
              <PlayerShirt
                v-bind="shirt(place.playerId)"
                :label="place.label"
                :color="place.slot === 0 ? 'goalkeeper' : shirtColors[team.side]"
              />
            </component>
            <button
              v-else-if="editable"
              type="button"
              class="flex size-12 items-center justify-center rounded-full border-2 border-dashed border-white/70 text-xs font-semibold text-white focus-visible:outline-2 focus-visible:outline-white"
              :aria-label="`Vaga ${place.label} do ${team.name}`"
              @pointerdown="onPointerDown($event, `slot:${team.side}:${place.slot}`)"
              @click="onClick($event, `slot:${team.side}:${place.slot}`)"
            >
              {{ place.label }}
            </button>
          </li>
        </ul>
      </div>

      <div class="flex flex-col gap-3">
        <template
          v-for="group in [
            ...sides.map((team) => ({
              key: `bench:${team.side}`,
              title: `Banco do ${team.name}`,
              ids: team.bench,
              color: shirtColors[team.side],
            })),
            { key: 'out', title: 'Fora dos times', ids: notPicked, color: 'neutral' as const },
          ]"
          :key="group.key"
        >
          <section
            v-if="editable || (group.key !== 'out' && group.ids.length > 0)"
            :aria-label="group.title"
            class="min-h-28 rounded-lg border border-default p-3"
            :class="{ 'border-primary bg-primary/10': over === group.key }"
            :data-drop="group.key"
          >
            <div class="flex min-h-7 items-center justify-between gap-2">
              <h4 class="truncate text-sm font-medium text-muted">
                {{ group.title }} ({{ group.ids.length }})
              </h4>
              <UButton
                v-if="selected !== null"
                size="xs"
                variant="subtle"
                label="Mover para cá"
                :aria-label="`Mover para ${group.title}`"
                @click="moveTo(selected, group.key)"
              />
            </div>
            <ul class="mt-2 flex flex-wrap gap-1">
              <li v-for="id in group.ids" :key="id" :data-drop="`player:${id}`">
                <component
                  :is="editable ? 'button' : 'span'"
                  :type="editable ? 'button' : undefined"
                  class="block rounded-lg py-1 text-muted"
                  :class="{
                    'cursor-grab touch-none select-none': editable,
                    'ring-2 ring-primary': selected === id || over === `player:${id}`,
                    'opacity-30': dragging?.id === id,
                  }"
                  :aria-pressed="editable ? selected === id : undefined"
                  :aria-label="playerName(id)"
                  @pointerdown="editable && onPointerDown($event, `player:${id}`, id)"
                  @click="editable && onClick($event, `player:${id}`, id)"
                >
                  <PlayerShirt v-bind="shirt(id)" :label="preferred(id)" :color="group.color" />
                </component>
              </li>
            </ul>
          </section>
        </template>
      </div>
    </div>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <div
      v-if="editable && isDirty"
      class="sticky bottom-20 z-10 lg:bottom-3 flex items-center justify-between gap-3 rounded-lg border border-default bg-default p-3 shadow-lg"
    >
      <span class="text-sm font-medium text-default">Escalação não salva</span>
      <span class="flex gap-2">
        <UButton
          label="Descartar"
          color="neutral"
          variant="ghost"
          :disabled="loading"
          @click="reset"
        />
        <UButton label="Salvar escalação" :loading="loading" @click="onSave" />
      </span>
    </div>

    <div
      v-if="dragging"
      class="pointer-events-none fixed z-50 -translate-1/2 scale-110 text-default"
      :style="{ left: `${dragging.x}px`, top: `${dragging.y}px` }"
      aria-hidden="true"
    >
      <PlayerShirt v-bind="shirt(dragging.id)" color="neutral" />
    </div>
  </div>
</template>

<style scoped>
.pitch {
  background: repeating-linear-gradient(
    var(--color-pitch-light) 0 12.5%,
    var(--color-pitch-dark) 12.5% 25%
  );
}

.pitch-line {
  position: absolute;
  border: 2px solid rgb(255 255 255 / 0.55);
}
</style>
