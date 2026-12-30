<script setup lang="ts">
/**
 * A match's confirmation list, grouped by availability status.
 *
 * Presentational: every status with at least one player gets a labeled section
 * with its count, in a fixed order; the players keep the order they are given.
 * Late players and no-shows are flagged; when `editable`, a select on the
 * available players marks how each one turned up instead. Players with an overdue monthly payment are flagged when the API reveals it.
 */
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'

const props = withDefaults(defineProps<{ attendances: AttendanceType[]; editable?: boolean }>(), {
  editable: false,
})

const emit = defineEmits<{ arrival: [attendance: AttendanceType, arrival: AttendanceArrival] }>()

const arrivals = [
  { label: 'On time', value: AttendanceArrival.OnTime },
  { label: 'Late', value: AttendanceArrival.Late },
  { label: 'No-show', value: AttendanceArrival.Absent },
]

function arrivalLabel(arrival: AttendanceArrival) {
  return arrivals.find(({ value }) => value === arrival)?.label
}

const sections = [
  { status: AttendanceStatus.Available, label: 'Available', color: 'success' },
  { status: AttendanceStatus.Injured, label: 'Injured', color: 'warning' },
  { status: AttendanceStatus.Missing, label: "Can't make it", color: 'neutral' },
] as const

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
  <p v-if="groups.length === 0" class="py-8 text-center text-muted">No confirmations yet.</p>

  <div v-else class="flex flex-col gap-4">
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
          class="flex items-center justify-between gap-2 px-3 py-2 text-default"
        >
          <span class="truncate">
            {{ attendance.player.name }}
            <span v-if="attendance.player.nickname" class="text-sm text-muted">
              ({{ attendance.player.nickname }})
            </span>
          </span>
          <span class="flex shrink-0 items-center gap-2">
            <UBadge v-if="attendance.isOverdue" color="error" variant="subtle">Overdue fee</UBadge>
            <template v-if="group.status === AttendanceStatus.Available">
              <USelect
                v-if="editable"
                :model-value="attendance.arrival"
                :items="arrivals"
                size="sm"
                class="w-28"
                :aria-label="`Arrival of ${attendance.player.name}`"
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
