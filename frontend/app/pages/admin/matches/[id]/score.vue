<script setup lang="ts">
/**
 * Record a match's score (administrator-only).
 *
 * Loads the match by route id and, while it is planned, orchestrates the shared
 * {@link ScoreForm} and the {@link useMatches} score mutation. On success the
 * returned (finished) match replaces the local one, so the UI reflects the
 * finished state in place. A finished or cancelled match is shown read-only,
 * since the backend locks it, until it is reopened here; the form then starts
 * from the recorded score, if any. Server errors from the standard envelope are surfaced.
 */
import type { ApiError, ValidationErrors } from '~/types/api'
import { MatchStatus, type MatchScorePayload, type MatchType } from '~/types/match'

definePageMeta({ middleware: 'admin' })

const route = useRoute()
const id = Number(route.params.id)

const { fetchOne, score, reopen, loading } = useMatches()

const match = ref<MatchType | null>(null)
const loadError = ref<string | null>(null)
const serverError = ref<string | null>(null)
const validationErrors = ref<ValidationErrors | null>(null)

try {
  match.value = await fetchOne(id)
} catch (error) {
  loadError.value = (error as ApiError).message
}

const isPlanned = computed(() => match.value?.status === MatchStatus.Planned)
const isFinished = computed(() => match.value?.status === MatchStatus.Finished)

async function onSubmit(payload: MatchScorePayload) {
  serverError.value = null
  validationErrors.value = null

  try {
    // Replace the local match with the finished one so the page reflects the
    // settled result without another fetch.
    match.value = await score(id, payload)
  } catch (error) {
    const apiError = error as ApiError
    serverError.value = apiError.message
    validationErrors.value = apiError.errors ?? null
  }
}

async function onReopen() {
  serverError.value = null
  validationErrors.value = null

  try {
    match.value = await reopen(id)
  } catch (error) {
    serverError.value = (error as ApiError).message
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-4xl flex-col gap-4">
    <div class="flex items-center gap-3">
      <UButton
        to="/matches"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        aria-label="Voltar para as partidas"
      />
      <h1 class="text-2xl font-semibold text-default">Registrar placar</h1>
    </div>

    <UAlert
      v-if="loadError"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="loadError"
    />

    <template v-else-if="match">
      <MatchScoreboard
        :home="match.teams[0]"
        :away="match.teams[1]"
        :date="match.date"
        :status="match.status"
      />

      <!-- Finished or cancelled: locked, show the settled result read-only. -->
      <UCard v-if="!isPlanned">
        <p class="text-center text-sm text-muted">
          {{
            isFinished
              ? 'Esta partida está encerrada. Reabra para alterar o placar.'
              : 'Esta partida foi cancelada. Reabra para registrar o placar.'
          }}
        </p>
        <UAlert
          v-if="serverError"
          color="error"
          variant="subtle"
          icon="i-lucide-circle-alert"
          class="mt-4"
          :title="serverError"
        />
        <div class="mt-4 flex justify-center">
          <UButton
            icon="i-lucide-lock-open"
            color="neutral"
            variant="subtle"
            label="Reabrir partida"
            :loading="loading"
            @click="onReopen"
          />
        </div>
      </UCard>

      <!-- Planned: enter the score. -->
      <ScoreForm
        v-else
        :match="match"
        :submitting="loading"
        :server-error="serverError"
        :validation-errors="validationErrors"
        @submit="onSubmit"
      />
    </template>
  </div>
</template>
