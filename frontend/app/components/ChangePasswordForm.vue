<script setup lang="ts">
/**
 * Change your own password.
 *
 * Self-contained: runs the {@link useAuth} mutation, clears the fields on
 * success and surfaces server errors (such as a wrong current password) from the
 * standard envelope.
 */
import type { FormError } from '@nuxt/ui'
import type { ApiError } from '~/types/api'
import type { ChangePasswordPayload } from '~/types/auth'

const { changePassword } = useAuth()

const blank: ChangePasswordPayload = {
  current_password: '',
  password: '',
  password_confirmation: '',
}

const state = reactive<ChangePasswordPayload>({ ...blank })
const form = useTemplateRef('form')
const loading = ref(false)
const saved = ref(false)
const serverError = ref<string | null>(null)

function validate(state: ChangePasswordPayload): FormError[] {
  const errors: FormError[] = []
  if (!state.current_password) {
    errors.push({ name: 'current_password', message: 'Current password is required.' })
  }
  if (!state.password) errors.push({ name: 'password', message: 'New password is required.' })
  if (state.password !== state.password_confirmation) {
    errors.push({ name: 'password_confirmation', message: 'Passwords do not match.' })
  }
  return errors
}

async function onSubmit() {
  serverError.value = null
  saved.value = false
  loading.value = true

  try {
    await changePassword({ ...state })
    Object.assign(state, blank)
    saved.value = true
  } catch (error) {
    const apiError = error as ApiError
    serverError.value = apiError.message
    form.value?.setErrors(
      Object.entries(apiError.errors ?? {}).flatMap(([name, messages]) =>
        messages.map((message) => ({ name, message })),
      ),
    )
  } finally {
    loading.value = false
  }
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
    <UAlert
      v-else-if="saved"
      color="success"
      variant="subtle"
      icon="i-lucide-circle-check"
      title="Password changed."
    />

    <UFormField name="current_password" label="Current password">
      <UInput
        v-model="state.current_password"
        type="password"
        autocomplete="current-password"
        class="w-full"
      />
    </UFormField>

    <UFormField name="password" label="New password" help="At least 8 characters.">
      <UInput v-model="state.password" type="password" autocomplete="new-password" class="w-full" />
    </UFormField>

    <UFormField name="password_confirmation" label="Confirm new password">
      <UInput
        v-model="state.password_confirmation"
        type="password"
        autocomplete="new-password"
        class="w-full"
      />
    </UFormField>

    <UButton type="submit" label="Change password" :loading="loading" class="w-fit" />
  </UForm>
</template>
