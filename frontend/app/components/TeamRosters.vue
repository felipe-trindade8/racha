<script setup lang="ts">
/**
 * A match's two rosters side by side (stacked on small screens).
 *
 * Presentational. Starters and bench are listed apart once a team has starters
 * defined. `showAverage` adds each team's average player rating, meant
 * for administrators checking the balance.
 */
import type { MatchTeamType, TeamPlayerType } from '~/types/match'

const props = withDefaults(defineProps<{ teams: MatchTeamType[]; showAverage?: boolean }>(), {
  showAverage: false,
})

function playersOf(entries: TeamPlayerType[]) {
  return entries.flatMap(({ player }) => (player ? [player] : []))
}

const rosters = computed(() =>
  props.teams.map((team) => {
    const entries = team.players ?? []
    const starters = entries.filter(({ isStarter }) => isStarter)
    const bench = entries.filter(({ isStarter }) => !isStarter)
    const players = playersOf(entries)
    const total = players.reduce((sum, { rating }) => sum + rating, 0)

    return {
      id: team.id,
      name: team.teamName,
      players,
      groups: [
        { label: 'Starters', players: playersOf(starters) },
        { label: starters.length > 0 ? 'Bench' : null, players: playersOf(bench) },
      ].filter((group) => group.players.length > 0),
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
      <template v-for="group in roster.groups" v-else :key="group.label">
        <p v-if="group.label" class="bg-elevated px-3 py-1 text-xs font-medium text-muted">
          {{ group.label }}
        </p>
        <ul class="divide-y divide-default">
          <li
            v-for="player in group.players"
            :key="player.id"
            class="flex items-center justify-between gap-2 px-3 py-2 text-default"
          >
            <span class="truncate">{{ player.nickname ?? player.name }}</span>
            <UBadge v-if="player.isGuest" color="info" variant="subtle">Guest</UBadge>
          </li>
        </ul>
      </template>
    </section>
  </div>
</template>
