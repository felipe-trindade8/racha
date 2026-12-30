<script setup lang="ts">
/**
 * Warning about players who missed the last 4 matches without notice.
 *
 * Administrator-only on the backend. It only informs: each name links to the
 * player's edit page, where an administrator may deactivate them. Renders
 * nothing when there is nobody to warn about.
 */
import type { Player } from '~/types/player'

const { fetchAbsenceWarnings, error } = usePlayers()

const absentees = ref<Player[]>([])

try {
  absentees.value = await fetchAbsenceWarnings()
} catch {
  // Captured in `error` by usePlayers and rendered below.
}
</script>

<template>
  <UAlert
    v-if="error"
    color="error"
    variant="subtle"
    icon="i-lucide-circle-alert"
    :title="error.message"
  />

  <UAlert
    v-else-if="absentees.length > 0"
    color="warning"
    variant="subtle"
    icon="i-lucide-user-x"
    title="Missed the last 4 matches without notice"
  >
    <template #description>
      <p>The board decides whether they leave the group. Nobody is deactivated automatically.</p>
      <ul class="mt-2 flex flex-wrap gap-x-4 gap-y-1">
        <li v-for="player in absentees" :key="player.id">
          <NuxtLink :to="`/admin/players/${player.id}/edit`" class="font-medium underline">
            {{ player.nickname ?? player.name }}
          </NuxtLink>
        </li>
      </ul>
    </template>
  </UAlert>
</template>
