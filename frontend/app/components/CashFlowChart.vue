<script setup lang="ts">
/**
 * The latest months of the cash flow: income above zero, expenses below it and
 * the month's balance as a line.
 *
 * The legend doubles as the readout: it shows the values of the month under the
 * pointer, focused or tapped, starting with the latest one.
 */
import type { CashFlowMonth } from '~/types/finance'

const props = defineProps<{ months: CashFlowMonth[] }>()

const points = computed(() =>
  recentMonths(props.months).map((month) => ({
    key: month.month,
    income: Number(month.income),
    expense: Number(month.expense),
    balance: Number(month.balance),
  })),
)

const ticks = computed(() =>
  niceTicks(
    -Math.max(...points.value.map((point) => point.expense)),
    Math.max(...points.value.map((point) => point.income)),
  ),
)

/** Distance from the top of the plot, in percent. */
function top(value: number) {
  const low = ticks.value[0]!
  const high = ticks.value.at(-1)!
  return ((high - value) / (high - low)) * 100
}

/** Horizontal centre of a month's band, in percent. */
function center(index: number) {
  return ((index + 0.5) / points.value.length) * 100
}

const line = computed(() =>
  points.value.map((point, index) => `${center(index)},${top(point.balance)}`).join(' '),
)

const selectedKey = ref<string | null>(null)
const selected = computed(
  () => points.value.find((point) => point.key === selectedKey.value) ?? points.value.at(-1),
)

const readout = computed(() =>
  selected.value
    ? [
        { label: 'Receitas', value: selected.value.income, mark: 'size-2.5 bg-chart-income' },
        { label: 'Despesas', value: selected.value.expense, mark: 'size-2.5 bg-chart-expense' },
        { label: 'Saldo', value: selected.value.balance, mark: 'h-0.5 w-3 bg-inverted' },
      ]
    : [],
)

const tickFormat = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 })
const monthFormat = new Intl.DateTimeFormat('pt-BR', { month: 'short', timeZone: 'UTC' })

function shortMonth(key: string) {
  return monthFormat.format(new Date(`${key}-01`)).replace('.', '')
}

/** The year goes under the first month shown and under each January. */
function yearLabel(key: string, index: number) {
  return index === 0 || key.endsWith('-01') ? key.slice(0, 4) : ''
}

function describe(point: { key: string; income: number; expense: number; balance: number }) {
  return `${formatMonth(point.key)}: receitas ${formatMoney(point.income)}, despesas ${formatMoney(point.expense)}, saldo ${formatMoney(point.balance)}`
}
</script>

<template>
  <figure v-if="selected" class="flex flex-col gap-4">
    <figcaption>
      <p class="text-sm text-muted">{{ formatMonth(selected.key) }}</p>
      <dl class="mt-1 grid grid-cols-3 gap-x-3 sm:flex sm:gap-x-8">
        <div v-for="item in readout" :key="item.label">
          <dt class="flex items-center gap-1.5 text-sm text-muted">
            <span class="rounded-xs" :class="item.mark" aria-hidden="true" />{{ item.label }}
          </dt>
          <dd class="text-sm font-semibold whitespace-nowrap text-highlighted sm:text-base">
            {{ formatMoney(item.value) }}
          </dd>
        </div>
      </dl>
    </figcaption>

    <div class="flex gap-2">
      <div class="relative h-56 w-10 shrink-0 text-xs text-muted tabular-nums" aria-hidden="true">
        <span
          v-for="tick in ticks"
          :key="tick"
          class="absolute right-0 -translate-y-1/2"
          :style="{ top: `${top(tick)}%` }"
          >{{ tickFormat.format(tick) }}</span
        >
      </div>

      <div class="min-w-0 flex-1">
        <div class="relative h-56">
          <span
            v-for="tick in ticks"
            :key="tick"
            class="absolute inset-x-0 border-t"
            :class="tick === 0 ? 'border-inverted/40' : 'border-default'"
            :style="{ top: `${top(tick)}%` }"
            aria-hidden="true"
          />

          <div class="absolute inset-0 flex" role="group" aria-label="Meses do gráfico">
            <button
              v-for="point in points"
              :key="point.key"
              type="button"
              class="relative min-w-0 flex-1 rounded-sm focus-visible:outline-2 focus-visible:outline-primary"
              :class="{ 'bg-inverted/5': point.key === selected.key }"
              :aria-label="describe(point)"
              @mouseenter="selectedKey = point.key"
              @focus="selectedKey = point.key"
              @click="selectedKey = point.key"
            >
              <span
                class="absolute left-1/2 w-3/5 max-w-6 -translate-x-1/2 rounded-t bg-chart-income"
                :style="{ top: `${top(point.income)}%`, bottom: `${100 - top(0)}%` }"
              />
              <span
                class="absolute left-1/2 w-3/5 max-w-6 -translate-x-1/2 rounded-b bg-chart-expense"
                :style="{ top: `${top(0)}%`, bottom: `${100 - top(-point.expense)}%` }"
              />
            </button>
          </div>

          <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="size-full">
              <polyline
                :points="line"
                class="fill-none stroke-(--ui-text-highlighted)"
                stroke-width="2"
                stroke-linejoin="round"
                stroke-linecap="round"
                vector-effect="non-scaling-stroke"
              />
            </svg>
            <span
              v-for="(point, index) in points"
              :key="point.key"
              class="absolute size-2 -translate-1/2 rounded-full bg-inverted ring-2 ring-(--ui-bg)"
              :style="{ left: `${center(index)}%`, top: `${top(point.balance)}%` }"
            />
          </div>
        </div>

        <div class="mt-2 flex text-center text-xs text-muted" aria-hidden="true">
          <span v-for="(point, index) in points" :key="point.key" class="min-w-0 flex-1">
            <!-- Only the initial when many months share a narrow screen. -->
            <template v-if="points.length > 6">
              <span class="uppercase sm:hidden">{{ shortMonth(point.key).charAt(0) }}</span>
              <span class="max-sm:hidden">{{ shortMonth(point.key) }}</span>
            </template>
            <template v-else>{{ shortMonth(point.key) }}</template>
            <br />{{ yearLabel(point.key, index) }}
          </span>
        </div>
      </div>
    </div>
  </figure>
</template>
