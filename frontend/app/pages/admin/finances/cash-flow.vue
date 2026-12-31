<script setup lang="ts">
/**
 * Cash flow dashboard (administrator-only).
 *
 * Shows the balance, income/expense totals, the expenses by category and a
 * monthly breakdown from the cash-flow endpoint, for an optional range of months, driven by {@link useFinances}. A status toggle selects
 * the scope (paid = realized cash by default, open = pending, all = both). The
 * cash-flow summary is administrator-only on the backend, so the page is gated
 * by the `admin` middleware.
 */
import { CashFlowStatus } from '~/types/finance'

definePageMeta({ middleware: 'admin' })

const { summary, loading, error, fetchSummary } = useFinances()

const statusFilter = ref<CashFlowStatus>(CashFlowStatus.Paid)

/** Inclusive range of months; an empty bound leaves that side open. */
const from = ref('')
const to = ref('')

const statusItems = [
  { label: 'Pagos', value: CashFlowStatus.Paid },
  { label: 'Em aberto', value: CashFlowStatus.Open },
  { label: 'Todos', value: CashFlowStatus.All },
]

/** Refetch the summary; errors are surfaced through the composable's `error`. */
async function load() {
  try {
    await fetchSummary({
      status: statusFilter.value,
      from: from.value || undefined,
      to: to.value || undefined,
    })
  } catch {
    // The error is captured in `error` by useFinances and rendered below.
  }
}

// Initial server-side render load, then refetch whenever a filter changes.
await load()
watch([statusFilter, from, to], load)

const isPositive = computed(() => Number(summary.value?.totals.balance ?? 0) >= 0)
const hasMonthly = computed(() => (summary.value?.monthly.length ?? 0) > 0)
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <div class="flex items-center gap-3">
      <UButton
        to="/admin/finances"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        aria-label="Voltar para as finanças"
      />
      <h1 class="text-3xl font-bold text-highlighted">Fluxo de caixa</h1>
      <USelect v-model="statusFilter" :items="statusItems" class="ms-auto w-32" />
    </div>

    <div class="flex flex-wrap gap-3">
      <UFormField label="De" class="min-w-0 flex-1 sm:flex-none">
        <UInput v-model="from" type="month" :max="to || undefined" class="w-full sm:w-44" />
      </UFormField>
      <UFormField label="Até" class="min-w-0 flex-1 sm:flex-none">
        <UInput v-model="to" type="month" :min="from || undefined" class="w-full sm:w-44" />
      </UFormField>
    </div>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <div v-if="loading" class="flex flex-col gap-3">
      <USkeleton class="h-28 w-full" />
      <USkeleton class="h-40 w-full" />
    </div>

    <template v-else-if="summary">
      <UCard>
        <p class="text-sm text-muted">Saldo</p>
        <p
          class="mt-1 text-3xl font-semibold tabular-nums"
          :class="isPositive ? 'text-success' : 'text-error'"
        >
          {{ formatMoney(summary.totals.balance) }}
        </p>
      </UCard>

      <div class="grid grid-cols-2 gap-4">
        <UCard>
          <p class="text-sm text-muted">Receitas</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-success">
            {{ formatMoney(summary.totals.income) }}
          </p>
        </UCard>
        <UCard>
          <p class="text-sm text-muted">Despesas</p>
          <p class="mt-1 text-xl font-semibold tabular-nums text-error">
            {{ formatMoney(summary.totals.expense) }}
          </p>
        </UCard>
      </div>

      <ExpenseCategories :categories="summary.expensesByCategory" />

      <UCard>
        <h2 class="mb-3 text-2xl font-bold text-highlighted">Mês a mês</h2>

        <p v-if="!hasMonthly" class="py-6 text-center text-muted">Nenhum lançamento no período.</p>

        <CashFlowChart v-if="hasMonthly" :months="summary.monthly" class="mb-6" />

        <div v-if="hasMonthly" class="overflow-x-auto">
          <table class="w-full text-xs whitespace-nowrap sm:text-sm">
            <thead>
              <tr class="border-b border-default text-left text-muted">
                <th class="py-2 pe-3 font-medium">Mês</th>
                <th class="py-2 pe-3 text-right font-medium">Receitas</th>
                <th class="py-2 pe-3 text-right font-medium">Despesas</th>
                <th class="py-2 text-right font-medium">Saldo</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="month in summary.monthly"
                :key="month.month"
                class="border-b border-default/50 last:border-0"
              >
                <td class="py-2 pe-3 text-default">{{ formatMonth(month.month) }}</td>
                <td class="py-2 pe-3 text-right tabular-nums text-success">
                  {{ formatMoney(month.income) }}
                </td>
                <td class="py-2 pe-3 text-right tabular-nums text-error">
                  {{ formatMoney(month.expense) }}
                </td>
                <td
                  class="py-2 text-right font-medium tabular-nums"
                  :class="Number(month.balance) >= 0 ? 'text-success' : 'text-error'"
                >
                  {{ formatMoney(month.balance) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </UCard>
    </template>
  </div>
</template>
