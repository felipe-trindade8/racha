<script setup lang="ts">
/**
 * Match create form (administrator-only).
 *
 * Builds the create payload for a match: a date and the names of the two teams.
 * The players are chosen on the match itself, from its attendance list. It starts
 * from the group's usual match: the next Saturday, blue against red.
 *
 * Server errors from the standard `{ message, errors }` envelope are surfaced via
 * the alert and mapped onto the matching fields.
 */
import type { FormError, FormSubmitEvent } from '@nuxt/ui'
import type { ValidationErrors } from '~/types/api'
import type { MatchPayload } from '~/types/match'

const props = withDefaults(
  defineProps<{
    submitting?: boolean
    submitLabel?: string
    serverError?: string | null
    validationErrors?: ValidationErrors | null
  }>(),
  {
    submitting: false,
    submitLabel: 'Criar partida',
    serverError: null,
    validationErrors: null,
  },
)

const emit = defineEmits<{ submit: [payload: MatchPayload] }>()

interface FormState {
  date: string
  teams: { teamName: string }[]
}

/** The next Saturday as `YYYY-MM-DD`; today when it is one. */
function nextSaturday(): string {
  const date = new Date()
  date.setDate(date.getDate() + (6 - date.getDay()))
  const pad = (value: number) => String(value).padStart(2, '0')
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`
}

const state = reactive<FormState>({
  date: nextSaturday(),
  teams: [{ teamName: 'Azul' }, { teamName: 'Vermelho' }],
})

const form = useTemplateRef('form')

function validate(state: FormState): FormError[] {
  const errors: FormError[] = []
  if (!state.date) errors.push({ name: 'date', message: 'Informe a data.' })
  state.teams.forEach((team, index) => {
    if (!team.teamName.trim()) {
      errors.push({ name: `teams.${index}.team_name`, message: 'Informe o nome do time.' })
    }
  })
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

function onSubmit({ data }: FormSubmitEvent<FormState>) {
  emit('submit', {
    date: data.date,
    teams: data.teams.map(({ teamName }) => ({ team_name: teamName.trim() })),
  })
}
</script>

<template>
  <UForm
    ref="form"
    :validate="validate"
    :state="state"
    class="flex flex-col gap-6"
    @submit="onSubmit"
  >
    <UAlert
      v-if="serverError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="serverError"
    />

    <UFormField name="date" label="Data">
      <UInput v-model="state.date" type="date" class="w-full sm:w-48" />
    </UFormField>

    <div class="grid gap-6 sm:grid-cols-2">
      <UFormField
        v-for="(team, index) in state.teams"
        :key="index"
        :name="`teams.${index}.team_name`"
        :label="`Nome do time ${index + 1}`"
      >
        <UInput v-model="team.teamName" class="w-full" />
      </UFormField>
    </div>

    <UButton type="submit" :label="submitLabel" :loading="submitting" class="w-fit" />
  </UForm>
</template>
