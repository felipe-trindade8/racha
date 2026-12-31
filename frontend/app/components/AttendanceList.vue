<script setup lang="ts">
/**
 * A match's confirmation list, grouped by availability status.
 *
 * Presentational: every status with at least one player gets a labeled section
 * with its count, in a fixed order; the players keep the order they are given.
 * Guests, late players, no-shows and, when the API reveals it, overdue monthly payments
 * are flagged.
 *
 * When `editable`, for administrators, the `unanswered` players come first, with a
 * button for each arrival, which also confirms them. A select on every player
 * records or corrects their answer, and another one on the confirmed players
 * corrects how each one turned up.
 */
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import type { Player } from '~/types/player'

const props = withDefaults(
  defineProps<{
    attendances: AttendanceType[]
    unanswered?: Player[]
    editable?: boolean
    saving?: boolean
  }>(),
  { unanswered: () => [], editable: false, saving: false },
)

const emit = defineEmits<{
  answer: [player: Player, status: AttendanceStatus, arrival?: AttendanceArrival]
  arrival: [attendance: AttendanceType, arrival: AttendanceArrival]
}>()

const arrivals = [
  { label: 'No horário', value: AttendanceArrival.OnTime, color: 'success' },
  { label: 'Atrasado', value: AttendanceArrival.Late, color: 'warning' },
  { label: 'Faltou', value: AttendanceArrival.Absent, color: 'error' },
] as const

const arrivalOptions = arrivals.map(({ label, value }) => ({ label, value }))

function arrivalLabel(arrival: AttendanceArrival) {
  return arrivals.find(({ value }) => value === arrival)?.label
}

const sections = [
  { status: AttendanceStatus.Available, label: 'Confirmado', color: 'success' },
  { status: AttendanceStatus.Injured, label: 'Lesionado', color: 'warning' },
  { status: AttendanceStatus.Missing, label: 'Não vai', color: 'neutral' },
] as const

const answers = sections.map(({ status, label }) => ({ label, value: status }))

const groups = computed(() =>
  sections
    .map((section) => ({
      ...section,
      attendances: props.attendances.filter(({ status }) => status === section.status),
    }))
    .filter((group) => group.attendances.length > 0),
)
</script>

<template>
  <div class="flex flex-col gap-4">
    <section
      v-if="editable && unanswered.length > 0"
      aria-labelledby="attendance-unanswered"
      class="flex flex-col gap-2"
    >
      <div class="flex items-center gap-2">
        <h3 id="attendance-unanswered" class="font-medium text-default">Sem resposta</h3>
        <UBadge color="neutral" variant="subtle">{{ unanswered.length }}</UBadge>
      </div>
      <ul class="divide-y divide-default rounded-lg border border-default">
        <li
          v-for="player in unanswered"
          :key="player.id"
          class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-default"
        >
          <span class="truncate">
            {{ player.name }}
            <span v-if="player.nickname" class="text-sm text-muted">({{ player.nickname }})</span>
          </span>
          <span class="flex flex-wrap items-center gap-1.5">
            <UBadge v-if="player.isGuest" color="info" variant="subtle">Convidado</UBadge>
            <UButton
              v-for="{ label, value, color } in arrivals"
              :key="value"
              :label="label"
              :color="color"
              :disabled="saving"
              variant="subtle"
              size="sm"
              :aria-label="`${label}: ${player.name}`"
              @click="emit('answer', player, AttendanceStatus.Available, value)"
            />
            <USelect
              :model-value="undefined"
              :items="answers"
              :disabled="saving"
              placeholder="Outra"
              size="sm"
              class="w-24 shrink-0"
              :aria-label="`Resposta de ${player.name}`"
              @update:model-value="emit('answer', player, $event)"
            />
          </span>
        </li>
      </ul>
    </section>

    <p v-if="groups.length === 0" class="py-8 text-center text-muted">Ninguém confirmou ainda.</p>

    <section
      v-for="group in groups"
      :key="group.status"
      :aria-labelledby="`attendance-${group.status}`"
      class="flex flex-col gap-2"
    >
      <div class="flex items-center gap-2">
        <h3 :id="`attendance-${group.status}`" class="font-medium text-default">
          {{ group.label }}
        </h3>
        <UBadge :color="group.color" variant="subtle">{{ group.attendances.length }}</UBadge>
      </div>
      <ul class="divide-y divide-default rounded-lg border border-default">
        <li
          v-for="attendance in group.attendances"
          :key="attendance.playerId"
          class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-default"
        >
          <span class="truncate">
            {{ attendance.player.name }}
            <span v-if="attendance.player.nickname" class="text-sm text-muted">
              ({{ attendance.player.nickname }})
            </span>
          </span>
          <span class="flex shrink-0 items-center gap-2">
            <UBadge v-if="attendance.player.isGuest" color="info" variant="subtle"
              >Convidado</UBadge
            >
            <UBadge v-if="attendance.isOverdue" color="error" variant="subtle"
              >Mensalidade atrasada</UBadge
            >
            <USelect
              v-if="editable"
              :model-value="attendance.status"
              :items="answers"
              :disabled="saving"
              size="sm"
              class="w-32"
              :aria-label="`Resposta de ${attendance.player.name}`"
              @update:model-value="emit('answer', attendance.player, $event)"
            />
            <template v-if="group.status === AttendanceStatus.Available">
              <USelect
                v-if="editable"
                :model-value="attendance.arrival"
                :items="arrivalOptions"
                :disabled="saving"
                size="sm"
                class="w-28"
                :aria-label="`Chegada de ${attendance.player.name}`"
                @update:model-value="emit('arrival', attendance, $event)"
              />
              <UBadge
                v-else-if="attendance.arrival !== AttendanceArrival.OnTime"
                color="warning"
                variant="subtle"
              >
                {{ arrivalLabel(attendance.arrival) }}
              </UBadge>
            </template>
          </span>
        </li>
      </ul>
    </section>
  </div>
</template>
