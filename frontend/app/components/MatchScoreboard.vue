<script setup lang="ts">
/**
 * A match as a stadium scoreboard: both teams' crests around the score, with the
 * date and status on top. Shared by the match list, history, detail and score
 * pages, so a match looks the same everywhere.
 *
 * With `to`, the whole board links there; the default slot holds actions, which
 * stay clickable above that link.
 */
import type { RouteLocationRaw } from 'vue-router'
import { MatchStatus } from '~/types/match'

interface Side {
  teamName: string
  result: string | null
}

const props = defineProps<{
  home?: Side
  away?: Side
  date: string
  status: MatchStatus
  to?: RouteLocationRaw
}>()

const names = computed(() => [
  props.home?.teamName ?? 'A definir',
  props.away?.teamName ?? 'A definir',
])

// The date has no time, so it is formatted in UTC to never shift a day.
const formattedDate = computed(() =>
  new Intl.DateTimeFormat('pt-BR', {
    weekday: 'short',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(props.date)),
)
</script>

<template>
  <div
    class="relative overflow-hidden rounded-xl bg-scoreboard text-white has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-offset-2 has-[a:focus-visible]:outline-primary"
  >
    <div class="flex items-center justify-between gap-3 bg-black/25 px-4 py-2 text-sm">
      <time :datetime="date">{{ formattedDate }}</time>
      <UBadge :color="matchStatusColor[status]" variant="solid" size="sm">{{
        matchStatusLabel[status]
      }}</UBadge>
    </div>

    <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-3 px-4 py-4">
      <div
        v-for="(name, side) in names"
        :key="side"
        class="flex min-w-0 flex-col items-center gap-1"
        :class="{ 'order-last': side === 1 }"
      >
        <span
          class="relative flex size-12 items-center justify-center"
          :class="side === 0 ? 'text-shirt-home' : 'text-shirt-away'"
          aria-hidden="true"
        >
          <svg viewBox="0 0 48 52" class="absolute inset-0 size-full">
            <path
              d="M24 2 L44 8 V26 C44 38 35 46 24 50 C13 46 4 38 4 26 V8 Z"
              fill="currentColor"
              stroke="white"
              stroke-width="2.5"
              stroke-linejoin="round"
            />
          </svg>
          <span class="relative text-lg font-bold text-white">{{ name.charAt(0) }}</span>
        </span>
        <span class="max-w-full truncate font-semibold">{{ name }}</span>
      </div>

      <p
        v-if="status === MatchStatus.Finished"
        class="font-display text-4xl font-bold whitespace-nowrap tabular-nums"
      >
        {{ home?.result ?? '–' }} – {{ away?.result ?? '–' }}
      </p>
      <p v-else class="text-xl font-semibold text-white/70">x</p>
    </div>

    <NuxtLink
      v-if="to"
      :to="to"
      class="absolute inset-0 outline-none hover:bg-white/5"
      :aria-label="`${names[0]} x ${names[1]}`"
    />

    <div v-if="$slots.default" class="flex justify-center px-4 pb-4">
      <div class="relative"><slot /></div>
    </div>
  </div>
</template>
