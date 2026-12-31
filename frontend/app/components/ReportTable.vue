<script setup lang="ts" generic="Row extends ReportPlayer">
/**
 * A report with one row per player.
 *
 * Presentational: the first column is the player and the others come from
 * `columns`, right-aligned. The `player` slot adds content next to the name.
 */
import type { ReportPlayer } from '~/types/report'

defineProps<{
  rows: Row[]
  columns: { label: string; value: (row: Row) => string | number }[]
  empty: string
}>()

defineSlots<{ player?: (props: { row: Row }) => unknown }>()
</script>

<template>
  <p v-if="rows.length === 0" class="py-8 text-center text-muted">{{ empty }}</p>

  <div v-else class="overflow-x-auto rounded-lg border border-default">
    <table class="w-full text-sm">
      <thead>
        <tr class="border-b border-default text-left text-muted">
          <th scope="col" class="px-3 py-2 font-medium">Jogador</th>
          <th
            v-for="column in columns"
            :key="column.label"
            scope="col"
            class="px-1.5 py-2 text-right last:pe-3 font-medium"
          >
            {{ column.label }}
          </th>
        </tr>
      </thead>
      <tbody class="divide-y divide-default">
        <tr v-for="row in rows" :key="row.playerId">
          <th scope="row" class="px-3 py-2 text-left font-medium break-words text-default">
            {{ row.nickname ?? row.name }}
            <slot name="player" :row="row" />
          </th>
          <td
            v-for="column in columns"
            :key="column.label"
            class="px-1.5 py-2 text-right last:pe-3 tabular-nums text-default"
          >
            {{ column.value(row) }}
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
