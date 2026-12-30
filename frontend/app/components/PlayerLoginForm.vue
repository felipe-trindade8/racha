<script setup lang="ts">
/**
 * A player's login: email and password (administrator-only).
 *
 * Creates the login when the player has none (password required) or updates it;
 * then a blank password keeps the current one. Persisting belongs to the parent
 * page; server errors from the standard envelope are surfaced like in
 * {@link PlayerForm}.
 */
import type { FormError, FormSubmitEvent } from '@nuxt/ui'
import type { ApiError } from '~/types/api'
import type { PlayerLogin, PlayerLoginPayload } from '~/types/player'

const props = withDefaults(
  defineProps<{
    login?: PlayerLogin | null
    submitting?: boolean
    error?: ApiError | null
  }>(),
  { login: null, submitting: false, error: null },
)

const emit = defineEmits<{ submit: [payload: PlayerLoginPayload] }>()

interface FormState {
  email: string
  password: string
}

const state = reactive<FormState>({ email: props.login?.email ?? '', password: '' })
const form = useTemplateRef('form')

function validate(state: FormState): FormError[] {
  const errors: FormError[] = []
  if (!state.email.trim()) errors.push({ name: 'email', message: 'Email is required.' })
  if (!props.login && !state.password) {
    errors.push({ name: 'password', message: 'Password is required.' })
  }
  return errors
}

// Surface server-side field errors from the standard envelope onto the form.
watch(
  () => props.error,
  (error) => {
    if (!error?.errors) return
    form.value?.setErrors(
      Object.entries(error.errors).flatMap(([name, messages]) =>
        messages.map((message) => ({ name, message })),
      ),
    )
  },
)

// Never keep a saved password on screen.
watch(
  () => props.login,
  () => {
    state.password = ''
  },
)

function onSubmit(event: FormSubmitEvent<FormState>) {
  const payload: PlayerLoginPayload = { email: event.data.email.trim() }
  if (event.data.password) payload.password = event.data.password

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
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <UFormField name="email" label="Email">
      <UInput v-model="state.email" type="email" autocomplete="off" class="w-full" />
    </UFormField>

    <UFormField
      name="password"
      label="Password"
      :help="
        login
          ? 'Leave blank to keep the current password. Changing it signs the player out.'
          : 'At least 8 characters. The player can change it in their profile.'
      "
    >
      <UInput v-model="state.password" type="password" autocomplete="new-password" class="w-full" />
    </UFormField>

    <UButton
      type="submit"
      :label="login ? 'Save login' : 'Create login'"
      :loading="submitting"
      class="w-fit"
    />
  </UForm>
</template>
