<script setup lang="ts">
/**
 * The group's balance and late monthly payments, each linking to its details.
 *
 * Administrator-only on the backend, so render it for administrators only.
 */
import { CashFlowStatus } from '~/types/finance'

const { summary, error: summaryError, fetchSummary } = useFinances()
const { monthlyPayments, error: paymentsError, fetchMonthlyPayments } = useReports()

// Failures are captured in each composable's `error` and rendered below.
await Promise.allSettled([fetchSummary({ status: CashFlowStatus.Paid }), fetchMonthlyPayments()])

const error = computed(() => summaryError.value ?? paymentsError.value)

const overdueLabel = computed(() => {
  const count = monthlyPayments.value?.players.filter((row) => row.isOverdue).length ?? 0
  if (count === 0) return 'Ninguém em atraso'
  return count === 1 ? '1 jogador' : `${count} jogadores`
})

const cards = computed(() => [
  ...(summary.value
    ? [
        {
          label: 'Saldo em caixa',
          icon: 'i-lucide-wallet',
          value: formatMoney(summary.value.totals.balance),
          hint: 'Só lançamentos pagos',
          isBad: Number(summary.value.totals.balance) < 0,
          to: '/admin/finances/cash-flow',
        },
      ]
    : []),
  ...(monthlyPayments.value
    ? [
        {
          label: 'Mensalidades atrasadas',
          icon: 'i-lucide-calendar-clock',
          value: formatMoney(monthlyPayments.value.overdueTotal),
          hint: overdueLabel.value,
          isBad: Number(monthlyPayments.value.overdueTotal) > 0,
          to: '/admin/reports',
        },
      ]
    : []),
])
</script>

<template>
  <div class="flex flex-col gap-3">
    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-1">
      <NuxtLink
        v-for="card in cards"
        :key="card.label"
        :to="card.to"
        class="rounded-xl border border-default bg-default p-4 hover:border-accented focus-visible:outline-2 focus-visible:outline-primary"
      >
        <span class="flex items-center gap-2 text-sm text-muted">
          <UIcon :name="card.icon" class="size-4" />{{ card.label }}
        </span>
        <span
          class="mt-1 block font-display text-3xl font-bold tabular-nums"
          :class="card.isBad ? 'text-error' : 'text-highlighted'"
          >{{ card.value }}</span
        >
        <span class="text-sm text-muted">{{ card.hint }}</span>
      </NuxtLink>
    </div>
  </div>
</template>
