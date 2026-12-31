<script setup lang="ts">
/**
 * A match's notes: read by every role, and nothing when there are none.
 *
 * When `editable`, administrators write, change or clear them, whatever the
 * status of the match. The updated match is emitted so the parent page stays the
 * owner of it.
 */
import type { MatchType } from '~/types/match'

const MAX_LENGTH = 2000

const props = withDefaults(defineProps<{ match: MatchType; editable?: boolean }>(), {
  editable: false,
})
const emit = defineEmits<{ saved: [match: MatchType] }>()

const { saveNotes, loading, error } = useMatches()

/** The text being edited; null while not editing. */
const draft = ref<string | null>(null)

async function onSave() {
  try {
    emit('saved', await saveNotes(props.match.id, draft.value?.trim() || null))
    draft.value = null
  } catch {
    // Captured in `error` by useMatches and rendered below.
  }
}
</script>

<template>
  <section
    v-if="draft !== null"
    aria-label="Observações"
    class="flex flex-col gap-3 rounded-lg border border-default bg-default p-3"
  >
    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />
    <UTextarea
      v-model="draft"
      :maxlength="MAX_LENGTH"
      :rows="3"
      autoresize
      autofocus
      placeholder="Ex.: cancelada por causa da chuva"
      aria-label="Texto das observações"
      class="w-full"
    />
    <div class="flex gap-2">
      <UButton label="Salvar observações" :loading="loading" @click="onSave" />
      <UButton
        label="Cancelar"
        color="neutral"
        variant="ghost"
        :disabled="loading"
        @click="draft = null"
      />
    </div>
  </section>

  <section
    v-else-if="match.notes"
    aria-label="Observações"
    class="flex items-start gap-3 rounded-lg border border-default bg-default p-3"
  >
    <UIcon name="i-lucide-sticky-note" class="mt-0.5 size-5 shrink-0 text-muted" />
    <p class="min-w-0 flex-1 break-words whitespace-pre-line text-default">{{ match.notes }}</p>
    <UButton
      v-if="editable"
      icon="i-lucide-pencil"
      color="neutral"
      variant="ghost"
      size="sm"
      aria-label="Editar observações"
      @click="draft = match.notes"
    />
  </section>

  <UButton
    v-else-if="editable"
    icon="i-lucide-sticky-note"
    color="neutral"
    variant="ghost"
    label="Adicionar observações"
    class="w-fit"
    @click="draft = ''"
  />
</template>
