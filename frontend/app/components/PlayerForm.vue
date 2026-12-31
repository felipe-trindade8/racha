<script setup lang="ts">
/**
 * Player create/edit form.
 *
 * A single reusable form shared by the admin create/edit pages and the player
 * self-edit profile page. In `restricted` mode (a player editing their own
 * record) the shirt number, rating, status, guest and joining date fields are
 * hidden, so players can only edit their own profile fields; the backend enforces the same rule via PlayerPolicy.
 *
 * A shirt number someone else wears only gets a warning, since the group allows it.
 *
 * The component owns client-side validation and surfaces server errors from the
 * standard `{ message, errors }` envelope: `serverError` renders an alert and
 * `validationErrors` are mapped onto the matching fields.
 */
import type { FormError, FormSubmitEvent } from '@nuxt/ui'
import type { ValidationErrors } from '~/types/api'
import { PlayerStatus, type Player, type PlayerPayload } from '~/types/player'

const props = withDefaults(
  defineProps<{
    initialValues?: Player | null
    restricted?: boolean
    submitting?: boolean
    submitLabel?: string
    serverError?: string | null
    validationErrors?: ValidationErrors | null
  }>(),
  {
    initialValues: null,
    restricted: false,
    submitting: false,
    submitLabel: 'Salvar',
    serverError: null,
    validationErrors: null,
  },
)

const emit = defineEmits<{ submit: [payload: PlayerPayload] }>()

interface FormState {
  name: string
  nickname: string
  shirtNumber: string
  rating: number | undefined
  status: PlayerStatus
  isGuest: boolean
  joinedAt: string
  phone: string
  positionIds: number[]
}

const { positions, ensureLoaded } = usePositions()
await ensureLoaded()

const state = reactive<FormState>({
  name: props.initialValues?.name ?? '',
  nickname: props.initialValues?.nickname ?? '',
  shirtNumber: String(props.initialValues?.shirtNumber ?? ''),
  rating: props.initialValues?.rating,
  status: props.initialValues?.status ?? PlayerStatus.Active,
  isGuest: props.initialValues?.isGuest ?? false,
  joinedAt: props.initialValues?.joinedAt ?? '',
  phone: props.initialValues?.phone ?? '',
  positionIds: props.initialValues?.positions.map((position) => position.id) ?? [],
})

const form = useTemplateRef('form')

const ratingItems = [1, 2, 3, 4, 5].map((value) => ({ label: String(value), value }))

const statusItems = [
  { label: playerStatusLabel.active, value: PlayerStatus.Active },
  { label: playerStatusLabel.injured, value: PlayerStatus.Injured },
  { label: playerStatusLabel.inactive, value: PlayerStatus.Inactive },
]

const positionItems = computed(() =>
  positions.value.map((position) => ({
    label: `${positionLabel(position.code)} — ${position.name}`,
    value: position.id,
  })),
)

function validate(state: FormState): FormError[] {
  const errors: FormError[] = []
  if (!state.name.trim()) errors.push({ name: 'name', message: 'Informe o nome.' })
  if (!props.restricted && (state.rating === undefined || state.rating < 1 || state.rating > 5)) {
    errors.push({ name: 'rating', message: 'Informe a nota.' })
  }
  if (state.shirtNumber && !isShirtNumber(state.shirtNumber)) {
    errors.push({ name: 'shirt_number', message: 'Use um número de 1 a 99.' })
  }
  return errors
}

function isShirtNumber(value: string) {
  return /^[1-9]\d?$/.test(value)
}

const { fetchByShirtNumber } = usePlayers()

/** Who else wears the number in the form. */
const sameNumber = ref<Player[]>([])

async function checkShirtNumber() {
  const number = state.shirtNumber
  sameNumber.value = []
  if (props.restricted || !isShirtNumber(number)) return
  try {
    const found = await fetchByShirtNumber(Number(number))
    // The number may have changed while waiting.
    if (number !== state.shirtNumber) return
    sameNumber.value = found.filter(({ id }) => id !== props.initialValues?.id)
  } catch {
    // Only a warning: saving does not depend on it.
  }
}

onMounted(checkShirtNumber)
watch(() => state.shirtNumber, checkShirtNumber)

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

  const payload: PlayerPayload = {
    name: data.name.trim(),
    nickname: data.nickname.trim() || null,
    phone: data.phone.trim() || null,
    position_ids: data.positionIds,
    // Players cannot change their own rating; admins always set it (validated
    // present above), so the fallback only guards the type.
    rating: data.rating ?? 1,
  }

  if (props.restricted) {
    // Players may not change their own rating or status; omit both so a partial
    // update never touches them.
    delete (payload as Partial<PlayerPayload>).rating
  } else {
    payload.status = data.status
    payload.shirt_number = data.shirtNumber ? Number(data.shirtNumber) : null
    payload.is_guest = data.isGuest
    payload.joined_at = data.joinedAt || null
  }

  emit('submit', payload)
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

    <UFormField name="name" label="Nome">
      <UInput v-model="state.name" placeholder="Nome completo" class="w-full" />
    </UFormField>

    <UFormField name="nickname" label="Apelido">
      <UInput v-model="state.nickname" placeholder="Opcional" class="w-full" />
    </UFormField>

    <UFormField v-if="!restricted" name="shirt_number" label="Número da camisa">
      <UInput
        v-model.trim="state.shirtNumber"
        inputmode="numeric"
        maxlength="2"
        placeholder="Opcional"
        class="w-full sm:w-32"
      />
      <p v-if="sameNumber.length" role="status" class="mt-1 text-sm text-warning">
        Também é o número de {{ formatList(sameNumber.map(({ name }) => name)) }}.
      </p>
    </UFormField>

    <UFormField v-if="!restricted" name="rating" label="Nota">
      <USelect
        v-model="state.rating"
        :items="ratingItems"
        placeholder="1–5"
        class="w-full sm:w-32"
      />
    </UFormField>

    <UFormField v-if="!restricted" name="status" label="Status">
      <USelect v-model="state.status" :items="statusItems" class="w-full sm:w-48" />
    </UFormField>

    <UFormField v-if="!restricted" name="is_guest">
      <USwitch
        v-model="state.isGuest"
        label="Convidado"
        description="Não paga mensalidade e só começa jogando quando faltam jogadores do grupo."
      />
    </UFormField>

    <UFormField
      v-if="!restricted"
      name="joined_at"
      label="No racha desde"
      help="Opcional. Partidas anteriores não contam como falta. Sem a data, vale o dia do cadastro."
    >
      <UInput v-model="state.joinedAt" type="date" class="w-full sm:w-48" />
    </UFormField>

    <UFormField name="position_ids" label="Posições">
      <USelectMenu
        v-model="state.positionIds"
        :items="positionItems"
        value-key="value"
        multiple
        placeholder="Escolha as posições"
        class="w-full"
      />
    </UFormField>

    <UFormField name="phone" label="Telefone">
      <UInput v-model="state.phone" placeholder="Opcional" class="w-full" />
    </UFormField>

    <UButton type="submit" :label="submitLabel" :loading="submitting" class="w-fit" />
  </UForm>
</template>
