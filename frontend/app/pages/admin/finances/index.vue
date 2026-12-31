<script setup lang="ts">
/**
 * Financial transactions list (administrator-only).
 *
 * Mobile-first list of transactions with type/status/category/month filters and
 * server-side pagination, driven by {@link useFinances}. Create and edit happen
 * in a modal sharing {@link TransactionForm}; open transactions can be marked
 * paid and paid ones reopened (the backend locks paid transactions from edits).
 * Listing is administrator-only on the backend (FinancialTransactionPolicy), so
 * the page is gated by the `admin` middleware.
 */
import type { ApiError, ValidationErrors } from '~/types/api'
import {
  TransactionStatus,
  TransactionType,
  type ExpenseCategory,
  type FinancialTransaction,
  type FinancialTransactionPayload,
  type FinancialTransactionQuery,
  type MonthlyPaymentPayload,
} from '~/types/finance'

definePageMeta({ middleware: 'admin' })

const PER_PAGE = 15
const ALL = 'all' as const

const {
  transactions,
  meta,
  loading,
  error,
  fetchList,
  create,
  update,
  pay,
  reopen,
  generateMonthly,
} = useFinances()
const { players: roster, fetchList: loadRoster } = usePlayers()

const typeFilter = ref<TransactionType | typeof ALL>(ALL)
const statusFilter = ref<TransactionStatus | typeof ALL>(ALL)
const categoryFilter = ref<ExpenseCategory | 'none' | typeof ALL>(ALL)
const monthFilter = ref<string>('')
const page = ref(1)

const typeItems = [
  { label: 'Todos os tipos', value: ALL },
  { label: 'Receitas', value: TransactionType.Income },
  { label: 'Despesas', value: TransactionType.Expense },
]

const categoryItems = [
  { label: 'Todas as categorias', value: ALL as typeof ALL },
  ...expenseCategoryItems,
]

const statusItems = [
  { label: 'Todos os status', value: ALL },
  { label: 'Em aberto', value: TransactionStatus.Open },
  { label: 'Pagos', value: TransactionStatus.Paid },
]

const statusLabel: Record<TransactionStatus, string> = {
  [TransactionStatus.Open]: 'Em aberto',
  [TransactionStatus.Paid]: 'Pago',
}

const statusBadgeColor: Record<TransactionStatus, 'warning' | 'success'> = {
  [TransactionStatus.Open]: 'warning',
  [TransactionStatus.Paid]: 'success',
}

const query = computed<FinancialTransactionQuery>(() => ({
  type: typeFilter.value === ALL ? undefined : typeFilter.value,
  status: statusFilter.value === ALL ? undefined : statusFilter.value,
  category: categoryFilter.value === ALL ? undefined : categoryFilter.value,
  month: monthFilter.value || undefined,
  per_page: PER_PAGE,
  page: page.value,
}))

const hasResults = computed(() => transactions.value.length > 0)

const playerName = computed<Record<number, string>>(() =>
  Object.fromEntries(roster.value.map((player) => [player.id, player.nickname || player.name])),
)

/** Refetch the current page; errors are surfaced through the composable's `error`. */
async function load() {
  try {
    await fetchList(query.value)
  } catch {
    // The error is captured in `error` by useFinances and rendered below.
  }
}

// Load the roster (for the player select) and the first page, then refetch
// whenever the query changes.
await Promise.all([loadRoster({ per_page: 100 }).catch(() => undefined), load()])
watch(query, load)

// Reset to the first page whenever a filter changes.
watch([typeFilter, statusFilter, categoryFilter, monthFilter], () => {
  page.value = 1
})

// --- Create / edit modal ---------------------------------------------------
const modalOpen = ref(false)
const editing = ref<FinancialTransaction | null>(null)
const serverError = ref<string | null>(null)
const validationErrors = ref<ValidationErrors | null>(null)

function openCreate() {
  editing.value = null
  serverError.value = null
  validationErrors.value = null
  modalOpen.value = true
}

function openEdit(transaction: FinancialTransaction) {
  editing.value = transaction
  serverError.value = null
  validationErrors.value = null
  modalOpen.value = true
}

async function onSubmit(payload: FinancialTransactionPayload) {
  serverError.value = null
  validationErrors.value = null

  try {
    if (editing.value) {
      await update(editing.value.id, payload)
    } else {
      await create(payload)
    }
    modalOpen.value = false
  } catch (e) {
    const apiError = e as ApiError
    serverError.value = apiError.message
    validationErrors.value = apiError.errors ?? null
  }
}

/** Mark an open transaction paid; the row updates via the composable. */
async function onPay(transaction: FinancialTransaction) {
  try {
    await pay(transaction.id)
  } catch {
    // Surfaced through `error`.
  }
}

/** Reopen a paid transaction so it can be edited again. */
async function onReopen(transaction: FinancialTransaction) {
  try {
    await reopen(transaction.id)
  } catch {
    // Surfaced through `error`.
  }
}

// --- Generate monthly payments modal ---------------------------------------
const generateOpen = ref(false)
const generateError = ref<string | null>(null)
const generateValidationErrors = ref<ValidationErrors | null>(null)
const generateSuccess = ref<string | null>(null)

function openGenerate() {
  generateError.value = null
  generateValidationErrors.value = null
  generateOpen.value = true
}

async function onGenerate(payload: MonthlyPaymentPayload) {
  generateError.value = null
  generateValidationErrors.value = null
  generateSuccess.value = null

  try {
    const created = await generateMonthly(payload)
    await load()
    generateOpen.value = false
    const month = formatMonth(payload.date.slice(0, 7))
    generateSuccess.value = `Mensalidades de ${month}: ${created.length}.`
  } catch (e) {
    const apiError = e as ApiError
    generateError.value = apiError.message
    generateValidationErrors.value = apiError.errors ?? null
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-3xl font-bold text-highlighted">Finanças</h1>
      <div class="flex flex-wrap items-center gap-2">
        <UButton
          to="/admin/finances/cash-flow"
          icon="i-lucide-chart-column"
          label="Fluxo de caixa"
          color="neutral"
          variant="subtle"
        />
        <UButton
          icon="i-lucide-calendar-plus"
          label="Gerar mensalidades"
          color="neutral"
          variant="subtle"
          @click="openGenerate"
        />
        <UButton icon="i-lucide-plus" label="Novo lançamento" color="primary" @click="openCreate" />
      </div>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <USelect v-model="typeFilter" :items="typeItems" class="w-full" aria-label="Tipo" />
      <USelect v-model="statusFilter" :items="statusItems" class="w-full" aria-label="Status" />
      <USelect
        v-model="categoryFilter"
        :items="categoryItems"
        class="w-full"
        aria-label="Categoria"
      />
      <UInput v-model="monthFilter" type="month" class="w-full" aria-label="Mês" />
    </div>

    <UAlert
      v-if="generateSuccess"
      color="success"
      variant="subtle"
      icon="i-lucide-circle-check"
      :title="generateSuccess"
      :close="true"
      @update:open="generateSuccess = null"
    />

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <div v-if="loading" class="flex flex-col gap-3">
      <USkeleton v-for="n in 4" :key="n" class="h-24 w-full" />
    </div>

    <p v-else-if="!hasResults" class="py-8 text-center text-muted">Nenhum lançamento encontrado.</p>

    <ul v-else class="flex flex-col gap-3">
      <li v-for="transaction in transactions" :key="transaction.id">
        <UCard>
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="truncate font-medium text-default">{{ transaction.description }}</p>
              <p class="text-sm text-muted">
                {{ formatDate(transaction.date) }}
                <template v-if="transaction.category">
                  · {{ expenseCategoryLabel[transaction.category] }}
                </template>
                <template v-if="transaction.playerId">
                  · {{ playerName[transaction.playerId] ?? 'Jogador' }}
                </template>
              </p>
            </div>
            <p
              class="shrink-0 font-semibold tabular-nums"
              :class="transaction.type === TransactionType.Income ? 'text-success' : 'text-error'"
            >
              {{ transaction.type === TransactionType.Income ? '+' : '−'
              }}{{ formatMoney(transaction.amount) }}
            </p>
          </div>

          <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
            <UBadge :color="statusBadgeColor[transaction.status]" variant="subtle">
              {{ statusLabel[transaction.status] }}
            </UBadge>

            <div class="flex items-center gap-2">
              <template v-if="transaction.status === TransactionStatus.Open">
                <UButton
                  icon="i-lucide-pencil"
                  color="neutral"
                  variant="ghost"
                  size="sm"
                  :aria-label="`Editar ${transaction.description}`"
                  @click="openEdit(transaction)"
                />
                <UButton
                  icon="i-lucide-check"
                  color="primary"
                  variant="subtle"
                  size="sm"
                  label="Marcar como pago"
                  @click="onPay(transaction)"
                />
              </template>
              <UButton
                v-else
                icon="i-lucide-rotate-ccw"
                color="neutral"
                variant="subtle"
                size="sm"
                label="Reabrir"
                @click="onReopen(transaction)"
              />
            </div>
          </div>
        </UCard>
      </li>
    </ul>

    <div v-if="meta && meta.last_page > 1" class="flex justify-center">
      <UPagination v-model:page="page" :total="meta.total" :items-per-page="PER_PAGE" />
    </div>

    <UModal v-model:open="modalOpen" :title="editing ? 'Editar lançamento' : 'Novo lançamento'">
      <template #body>
        <TransactionForm
          :key="editing?.id ?? 'new'"
          :initial-values="editing"
          :players="roster"
          :submit-label="editing ? 'Salvar alterações' : 'Criar lançamento'"
          :submitting="loading"
          :server-error="serverError"
          :validation-errors="validationErrors"
          @submit="onSubmit"
        />
      </template>
    </UModal>

    <UModal v-model:open="generateOpen" title="Gerar mensalidades">
      <template #body>
        <MonthlyPaymentForm
          :submitting="loading"
          :server-error="generateError"
          :validation-errors="generateValidationErrors"
          @submit="onGenerate"
        />
      </template>
    </UModal>
  </div>
</template>
