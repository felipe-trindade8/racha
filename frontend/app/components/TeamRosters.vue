<script setup lang="ts">
/**
 * A match's two rosters side by side (stacked on small screens).
 *
 * Presentational. `showAverage` adds each team's average player rating, meant
 * for administrators checking the balance.
 */
import type { MatchTeamType } from '~/types/match'

const props = withDefaults(defineProps<{ teams: MatchTeamType[]; showAverage?: boolean }>(), {
  showAverage: false,
})

const rosters = computed(() =>
  props.teams.map((team) => {
    const players = (team.players ?? []).flatMap(({ player }) => (player ? [player] : []))
    const total = players.reduce((sum, { rating }) => sum + rating, 0)

    return {
      id: team.id,
      name: team.teamName,
      players,
      average: players.length > 0 ? (total / players.length).toFixed(1) : null,
    }
  }),
)
</script>

<template>
  <div class="grid gap-3 sm:grid-cols-2">
    <section
      v-for="roster in rosters"
      :key="roster.id"
      :aria-labelledby="`roster-${roster.id}`"
      class="min-w-0 rounded-lg border border-default"
    >
      <div class="flex items-center justify-between gap-2 border-b border-default px-3 py-2">
        <h3 :id="`roster-${roster.id}`" class="truncate font-medium text-default">
          {{ roster.name }}
        </h3>
        <span class="shrink-0 text-sm text-muted">
          {{ roster.players.length }} players<template v-if="showAverage && roster.average">
            · avg {{ roster.average }}</template
          >
        </span>
      </div>
      <p v-if="roster.players.length === 0" class="px-3 py-2 text-sm text-muted">No players yet.</p>
      <ul v-else class="divide-y divide-default">
        <li
          v-for="player in roster.players"
          :key="player.id"
          class="truncate px-3 py-2 text-default"
        >
          {{ player.nickname ?? player.name }}
        </li>
      </ul>
    </section>
  </div>
</template>
