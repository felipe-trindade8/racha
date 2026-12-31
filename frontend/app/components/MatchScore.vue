<script setup lang="ts">
/**
 * Record a match's score (administrators).
 *
 * While the match is planned, orchestrates the shared {@link ScoreForm} and the
 * {@link useMatches} score mutation, emitting the finished match so the parent
 * page stays the owner of it. A finished or cancelled match is locked by the
 * backend, so it asks to be reopened first; the form then starts from the
 * recorded score, if any.
 */
import type { ApiError, ValidationErrors } from '~/types/api'
import { MatchStatus, type MatchScorePayload, type MatchType } from '~/types/match'

const props = defineProps<{ match: MatchType; reopening?: boolean }>()
const emit = defineEmits<{ saved: [match: MatchType]; reopen: [] }>()

const { score, loading } = useMatches()

const serverError = ref<string | null>(null)
const validationErrors = ref<ValidationErrors | null>(null)

async function onSubmit(payload: MatchScorePayload) {
  serverError.value = null
  validationErrors.value = null

  try {
    emit('saved', await score(props.match.id, payload))
  } catch (error) {
    const apiError = error as ApiError
    serverError.value = apiError.message
    validationErrors.value = apiError.errors ?? null
  }
}
</script>

<template>
  <ScoreForm
    v-if="match.status === MatchStatus.Planned"
    :match="match"
    :submitting="loading"
    :server-error="serverError"
    :validation-errors="validationErrors"
    @submit="onSubmit"
  />

  <UCard v-else>
    <div class="flex flex-col items-center gap-4">
      <p class="text-center text-sm text-muted">
        {{
          match.status === MatchStatus.Finished
            ? 'Esta partida está encerrada. Reabra para alterar o placar.'
            : 'Esta partida foi cancelada. Reabra para registrar o placar.'
        }}
      </p>
      <UButton
        icon="i-lucide-lock-open"
        color="neutral"
        variant="subtle"
        label="Reabrir para corrigir"
        :loading="reopening"
        @click="emit('reopen')"
      />
    </div>
  </UCard>
</template>
