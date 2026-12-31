<script setup lang="ts">
/**
 * Financial transaction create/edit form.
 *
 * A reusable form rendered inside the finances page modal. It owns client-side
 * validation and surfaces server errors from the standard `{ message, errors }`
 * envelope: `serverError` renders an alert and `validationErrors` are mapped
 * onto the matching fields. The optional player select lets a transaction be
 * attached to a roster member or left group-wide (the backend `player_id` is
 * nullable). Only expenses have a category, also optional.
 */
import type { FormError, FormSubmitEvent } from '@nuxt/ui'
import type { ValidationErrors } from '~/types/api'
import type { Player } from '~/types/player'
import {
  TransactionType,
  type ExpenseCategory,
  type FinancialTransaction,
  type FinancialTransactionPayload,
} from '~/types/finance'

const props = withDefaults(
  defineProps<{
    initialValues?: FinancialTransaction | null
    players?: Player[]
    submitting?: boolean
    submitLabel?: string
    serverError?: string | null
    validationErrors?: ValidationErrors | null
  }>(),
  {
    initialValues: null,
    players: () => [],
    submitting: false,
    submitLabel: 'Salvar',
    serverError: null,
    validationErrors: null,
  },
)

const emit = defineEmits<{ submit: [payload: FinancialTransactionPayload] }>()

// Sentinel value for the "no player" (group-wide) option, since the select
// cannot bind a null option value cleanly.
const NO_PLAYER = 0

interface FormState {
  description: string
  amount: number | undefined
  type: TransactionType
  category: ExpenseCategory | 'none'
  date: string
  playerId: number
}

function today(): string {
  return new Date().toISOString().slice(0, 10)
}

const state = reactive<FormState>({
  description: props.initialValues?.description ?? '',
  amount: props.initialValues ? Number(props.initialValues.amount) : undefined,
  type: props.initialValues?.type ?? TransactionType.Income,
  category: props.initialValues?.category ?? 'none',
  date: props.initialValues?.date ?? today(),
  playerId: props.initialValues?.playerId ?? NO_PLAYER,
})

const form = useTemplateRef('form')

const typeItems = [
  { label: 'Receita', value: TransactionType.Income },
  { label: 'Despesa', value: TransactionType.Expense },
]

const playerItems = computed(() => [
  { label: 'Sem jogador (do grupo todo)', value: NO_PLAYER },
  ...props.players.map((player) => ({
    label: player.nickname ? `${player.name} (${player.nickname})` : player.name,
    value: player.id,
  })),
])

function validate(state: FormState): FormError[] {
  const errors: FormError[] = []
  if (!state.description.trim()) {
    errors.push({ name: 'description', message: 'Informe a descrição.' })
  }
  if (state.amount === undefined || state.amount <= 0) {
    errors.push({ name: 'amount', message: 'O valor deve ser maior que zero.' })
  }
  if (!state.date) errors.push({ name: 'date', message: 'Informe a data.' })
  return errors
}

// Surface server-side field errors from the standard envelope onto the form.
watch(
  () => props.validationErrors,
  (errors) => {
    if (!errors) return
    form.value?.setErrors(
      Object.entries(errors).flatMap(([name, messages]) =>
        messages.map((message) => ({ name, message })),
      ),
    )
  },
)

function onSubmit(event: FormSubmitEvent<FormState>) {
  const data = event.data

  emit('submit', {
    description: data.description.trim(),
    amount: data.amount ?? 0,
    type: data.type,
    category:
      data.type === TransactionType.Expense && data.category !== 'none' ? data.category : null,
    date: data.date,
    player_id: data.playerId === NO_PLAYER ? null : data.playerId,
  })
}
</script>

<template>
  <UForm
    ref="form"
    :validate="validate"
    :state="state"
    class="flex flex-col gap-4"
    @submit="onSubmit"
  >
    <UAlert
      v-if="serverError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="serverError"
    />

    <UFormField name="description" label="Descrição">
      <UInput v-model="state.description" placeholder="Ex.: Aluguel do campo" class="w-full" />
    </UFormField>

    <div class="flex flex-col gap-4 sm:flex-row">
      <UFormField name="amount" label="Valor" class="w-full">
        <UInput
          v-model.number="state.amount"
          type="number"
          step="0.01"
          min="0"
          placeholder="0,00"
          class="w-full"
        />
      </UFormField>

      <UFormField name="type" label="Tipo" class="w-full">
        <USelect v-model="state.type" :items="typeItems" class="w-full" />
      </UFormField>
    </div>

    <UFormField v-if="state.type === TransactionType.Expense" name="category" label="Categoria">
      <USelect v-model="state.category" :items="expenseCategoryItems" class="w-full" />
    </UFormField>

    <div class="flex flex-col gap-4 sm:flex-row">
      <UFormField name="date" label="Data" class="w-full">
        <UInput v-model="state.date" type="date" class="w-full" />
      </UFormField>

      <UFormField name="player_id" label="Jogador" class="w-full">
        <USelect v-model="state.playerId" :items="playerItems" class="w-full" />
      </UFormField>
    </div>

    <UButton type="submit" :label="submitLabel" :loading="submitting" class="w-fit" />
  </UForm>
</template>
