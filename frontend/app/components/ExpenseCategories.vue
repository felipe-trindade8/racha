<script setup lang="ts">
/**
 * What the group's money went to: the expenses of a period by category, as bars
 * on a shared scale with the amount and share of the total written out.
 *
 * Presentational, and nothing without expenses.
 */
import type { CashFlowType } from '~/types/finance'

const props = defineProps<{ categories: CashFlowType['expensesByCategory'] }>()

const rows = computed(() => {
  const totals = props.categories.map(({ total }) => Number(total))
  const sum = totals.reduce((a, b) => a + b, 0)
  const largest = Math.max(...totals)

  return props.categories.map(({ category, total }) => ({
    key: category ?? 'none',
    label: category ? expenseCategoryLabel[category] : 'Sem categoria',
    amount: formatMoney(total),
    share: `${Math.round((Number(total) / sum) * 100)}%`,
    width: `${(Number(total) / largest) * 100}%`,
  }))
})
</script>

<template>
  <UCard v-if="rows.length > 0">
    <h2 class="mb-3 text-2xl font-bold text-highlighted">Despesas por categoria</h2>
    <ul class="flex flex-col gap-3">
      <li v-for="row in rows" :key="row.key" class="text-sm">
        <p class="flex items-baseline justify-between gap-3">
          <span class="text-default">{{ row.label }}</span>
          <span class="shrink-0 tabular-nums">
            <span class="font-medium text-highlighted">{{ row.amount }}</span>
            <span class="ms-2 inline-block w-9 text-right text-muted">{{ row.share }}</span>
          </span>
        </p>
        <span
          class="mt-1 block h-2 rounded-r"
          :class="row.key === 'none' ? 'bg-accented' : 'bg-primary'"
          :style="{ width: row.width }"
          aria-hidden="true"
        />
      </li>
    </ul>
  </UCard>
</template>
