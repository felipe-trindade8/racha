<script setup lang="ts">
/**
 * The leading players of a report as horizontal bars.
 *
 * Presentational: each bar is `value` out of `total`, on a scale shared by all,
 * so the paler part is what is missing. The report's table has every player.
 */
const LIMIT = 10

export interface PlayerBar {
  playerId: number
  label: string
  value: number
  total: number
  /** The value as written at the end of the bar. */
  text: string
  /** Both parts in words, for the tooltip and screen readers. */
  detail: string
}

const props = defineProps<{
  title: string
  bars: PlayerBar[]
  /** Names of the filled and the paler parts. */
  legend: [string, string]
}>()

const leaders = computed(() =>
  props.bars
    .filter((bar) => bar.value > 0)
    .sort((a, b) => b.value - a.value || b.total - a.total || a.label.localeCompare(b.label))
    .slice(0, LIMIT),
)

const scale = computed(() => Math.max(...leaders.value.map((bar) => bar.total)))

function width(value: number) {
  return { width: `${(value / scale.value) * 100}%` }
}
</script>

<template>
  <UCard v-if="leaders.length > 0">
    <h2 class="text-2xl font-bold text-highlighted">{{ title }}</h2>
    <p class="mt-1 flex flex-wrap gap-x-4 text-sm text-muted">
      <span class="flex items-center gap-1.5">
        <span class="size-2.5 rounded-xs bg-primary" aria-hidden="true" />{{ legend[0] }}
      </span>
      <span class="flex items-center gap-1.5">
        <span class="size-2.5 rounded-xs bg-primary/25" aria-hidden="true" />{{ legend[1] }}
      </span>
    </p>

    <ol class="mt-4 flex flex-col gap-1">
      <li
        v-for="bar in leaders"
        :key="bar.playerId"
        class="grid grid-cols-[6.5rem_minmax(0,1fr)_2.75rem] items-center gap-2 rounded-sm py-1 text-sm hover:bg-elevated sm:grid-cols-[10rem_minmax(0,1fr)_2.75rem]"
        :title="`${bar.label}: ${bar.detail}`"
      >
        <span class="truncate text-default">{{ bar.label }}</span>
        <span class="flex h-4 gap-0.5" aria-hidden="true">
          <span
            class="bg-primary"
            :class="{ 'rounded-r': bar.value === bar.total }"
            :style="width(bar.value)"
          />
          <span
            v-if="bar.total > bar.value"
            class="rounded-r bg-primary/25"
            :style="width(bar.total - bar.value)"
          />
        </span>
        <span class="text-right font-medium text-highlighted tabular-nums" aria-hidden="true">{{
          bar.text
        }}</span>
        <span class="sr-only">{{ bar.detail }}</span>
      </li>
    </ol>
  </UCard>
</template>
