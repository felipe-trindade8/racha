<script setup lang="ts">
/**
 * A player as a football card: rating, positions, shirt and, when given, their
 * numbers in finished matches.
 *
 * Presentational. The rating is meant for administrators, so it only shows with
 * `showRating`; the default slot holds actions for the corner of the card.
 */
import { PlayerStatus, type Player } from '~/types/player'
import type { PlayerStats } from '~/types/report'

const props = withDefaults(
  defineProps<{
    player: Player
    stats?: PlayerStats | null
    showRating?: boolean
  }>(),
  { stats: null, showRating: false },
)

const statusBadgeColor: Record<PlayerStatus, 'success' | 'warning' | 'neutral'> = {
  [PlayerStatus.Active]: 'success',
  [PlayerStatus.Injured]: 'warning',
  [PlayerStatus.Inactive]: 'neutral',
}

const numbers = computed(() =>
  props.stats
    ? [
        { label: 'Jogos', value: props.stats.matches },
        { label: 'Vitórias', value: props.stats.wins },
        { label: 'Empates', value: props.stats.draws },
        { label: 'Derrotas', value: props.stats.losses },
        {
          label: 'Média',
          value:
            props.stats.averageRating === null ? '–' : formatDecimal(props.stats.averageRating),
        },
      ]
    : [],
)
</script>

<template>
  <article class="flex h-full flex-col overflow-hidden rounded-xl bg-scoreboard text-white">
    <div class="flex flex-1 items-start gap-3 p-4">
      <div class="flex w-14 shrink-0 flex-col items-center gap-1">
        <span
          v-if="showRating"
          class="text-3xl leading-none font-bold tabular-nums"
          :aria-label="`Nota ${player.rating}`"
          role="img"
        >
          {{ player.rating }}
        </span>
        <span class="relative">
          <UIcon name="i-lucide-shirt" class="block size-10 text-scoreboard-accent" />
          <span
            v-if="player.shirtNumber"
            class="absolute inset-0 flex items-center justify-center pt-1 text-sm font-bold tabular-nums"
            :aria-label="`Camisa ${player.shirtNumber}`"
            role="img"
          >
            {{ player.shirtNumber }}
          </span>
        </span>
      </div>

      <div class="flex min-w-0 flex-1 flex-col gap-2">
        <div class="min-w-0">
          <p class="truncate text-lg leading-tight font-semibold">{{ player.name }}</p>
          <p v-if="player.nickname" class="truncate text-sm text-white/75">
            {{ player.nickname }}
          </p>
          <p v-if="player.joinedAt" class="text-xs text-white/75">
            Desde {{ formatDate(player.joinedAt) }}
          </p>
        </div>
        <div class="flex flex-wrap gap-1.5">
          <span
            v-for="position in player.positions"
            :key="position.id"
            :title="position.name"
            class="rounded bg-white/15 px-1.5 text-xs leading-5 font-semibold"
          >
            {{ positionLabel(position.code) }}
          </span>
          <UBadge :color="statusBadgeColor[player.status]" variant="solid" size="sm">
            {{ playerStatusLabel[player.status] }}
          </UBadge>
          <UBadge v-if="player.isGuest" color="info" variant="solid" size="sm">Convidado</UBadge>
        </div>
      </div>

      <slot />
    </div>

    <dl v-if="numbers.length" class="grid grid-cols-5 bg-black/25 px-2 py-2 text-center">
      <div v-for="{ label, value } in numbers" :key="label" class="flex flex-col-reverse">
        <dt class="text-xs text-white/75">{{ label }}</dt>
        <dd class="font-semibold tabular-nums">{{ value }}</dd>
      </div>
    </dl>
  </article>
</template>
