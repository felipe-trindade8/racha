<script setup lang="ts">
/**
 * Edit your own player profile and password.
 *
 * Available to any authenticated user. Loads the player linked to the current
 * user (`user.player_id`) and renders the shared {@link PlayerForm} in
 * `restricted` mode, so only own-profile fields are editable — the backend
 * PlayerPolicy enforces the same rule. Users without a linked player see a
 * message instead; everyone can change their password.
 */
import type { ApiError, ValidationErrors } from '~/types/api'
import type { Player, PlayerPayload } from '~/types/player'

const { user } = useAuth()
const { fetchOne, update, loading } = usePlayers()

const player = ref<Player | null>(null)
const loadError = ref<string | null>(null)
const serverError = ref<string | null>(null)
const validationErrors = ref<ValidationErrors | null>(null)
const saved = ref(false)

const playerId = computed(() => user.value?.player_id ?? null)

if (playerId.value !== null) {
  try {
    player.value = await fetchOne(playerId.value)
  } catch (error) {
    loadError.value = (error as ApiError).message
  }
}

async function onSubmit(payload: PlayerPayload) {
  if (playerId.value === null) return

  serverError.value = null
  validationErrors.value = null
  saved.value = false

  try {
    player.value = await update(playerId.value, payload)
    saved.value = true
  } catch (error) {
    const apiError = error as ApiError
    serverError.value = apiError.message
    validationErrors.value = apiError.errors ?? null
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-2xl flex-col gap-4">
    <h1 class="text-3xl font-bold text-highlighted">Meu perfil</h1>

    <UAlert
      v-if="playerId === null"
      color="neutral"
      variant="subtle"
      icon="i-lucide-info"
      title="Sua conta ainda não está ligada a um jogador."
    />

    <UAlert
      v-else-if="loadError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="loadError"
    />

    <template v-else-if="player">
      <UAlert
        v-if="saved"
        color="success"
        variant="subtle"
        icon="i-lucide-circle-check"
        title="Perfil atualizado."
      />

      <PlayerCard :player="player" />

      <PlayerForm
        :initial-values="player"
        restricted
        submit-label="Salvar alterações"
        :submitting="loading"
        :server-error="serverError"
        :validation-errors="validationErrors"
        @submit="onSubmit"
      />
    </template>

    <USeparator />

    <section class="flex flex-col gap-4" aria-labelledby="password-heading">
      <h2 id="password-heading" class="text-lg font-semibold text-default">Senha</h2>
      <ChangePasswordForm />
    </section>
  </div>
</template>
