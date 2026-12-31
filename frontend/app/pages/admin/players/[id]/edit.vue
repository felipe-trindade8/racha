<script setup lang="ts">
/**
 * Edit a player (administrator-only).
 *
 * Loads the player by route id, then orchestrates the shared {@link PlayerForm}
 * and the {@link usePlayers} update mutation, surfacing server errors from the
 * standard envelope and returning to the roster list on success. A second
 * section manages the player's login through {@link PlayerLoginForm}, saved on
 * its own.
 */
import type { ApiError, ValidationErrors } from '~/types/api'
import type { Player, PlayerLogin, PlayerLoginPayload, PlayerPayload } from '~/types/player'

definePageMeta({ middleware: 'admin' })

const route = useRoute()
const id = Number(route.params.id)

const { fetchOne, update, loading } = usePlayers()
// A separate instance, so each form has its own loading and error state.
const { fetchLogin, saveLogin, loading: savingLogin, error: loginError } = usePlayers()

const { fetchStats, statsOf } = useReports()

const player = ref<Player | null>(null)
const login = ref<PlayerLogin | null>(null)
const loginSaved = ref(false)
const loadError = ref<string | null>(null)
const serverError = ref<string | null>(null)
const validationErrors = ref<ValidationErrors | null>(null)

try {
  ;[player.value, login.value] = await Promise.all([
    fetchOne(id),
    fetchLogin(id),
    // The card does without the numbers when they cannot be loaded.
    fetchStats().catch(() => null),
  ])
} catch (error) {
  loadError.value = (error as ApiError).message
}

async function onSubmit(payload: PlayerPayload) {
  serverError.value = null
  validationErrors.value = null

  try {
    await update(id, payload)
    await navigateTo('/admin/players')
  } catch (error) {
    const apiError = error as ApiError
    serverError.value = apiError.message
    validationErrors.value = apiError.errors ?? null
  }
}

async function onSaveLogin(payload: PlayerLoginPayload) {
  loginSaved.value = false

  try {
    login.value = await saveLogin(id, payload)
    loginSaved.value = true
  } catch {
    // Captured in `loginError` by usePlayers and rendered by the form.
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <div class="flex items-center gap-3">
      <UButton
        to="/admin/players"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        aria-label="Voltar para os jogadores"
      />
      <h1 class="text-3xl font-bold text-highlighted">Editar jogador</h1>
    </div>

    <UAlert
      v-if="loadError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="loadError"
    />

    <template v-else-if="player">
      <PlayerCard :player="player" :stats="statsOf(player.id)" show-rating />

      <PlayerForm
        :initial-values="player"
        submit-label="Salvar alterações"
        :submitting="loading"
        :server-error="serverError"
        :validation-errors="validationErrors"
        @submit="onSubmit"
      />

      <USeparator />

      <section class="flex flex-col gap-4" aria-labelledby="login-heading">
        <h2 id="login-heading" class="text-lg font-semibold text-default">Acesso</h2>
        <UAlert
          v-if="loginSaved"
          color="success"
          variant="subtle"
          icon="i-lucide-circle-check"
          title="Acesso salvo."
        />
        <PlayerLoginForm
          :login="login"
          :submitting="savingLogin"
          :error="loginError"
          @submit="onSaveLogin"
        />
      </section>
    </template>
  </div>
</template>
