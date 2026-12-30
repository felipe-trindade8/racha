<script setup lang="ts">
/**
 * Own-attendance control: one button per availability status.
 *
 * Presentational — highlights the player's current status and emits `confirm`
 * with the chosen one. Persisting it belongs to the parent page through
 * {@link useAttendance}.
 */
import { AttendanceStatus } from '~/types/attendance'

const props = withDefaults(
  defineProps<{
    /** The player's current status, or null when not confirmed yet. */
    current?: AttendanceStatus | null
    saving?: boolean
  }>(),
  { current: null, saving: false },
)

const emit = defineEmits<{ confirm: [status: AttendanceStatus] }>()

const options = [
  { status: AttendanceStatus.Available, label: "I'm in", icon: 'i-lucide-check' },
  { status: AttendanceStatus.Injured, label: 'Injured', icon: 'i-lucide-bandage' },
  { status: AttendanceStatus.Missing, label: "Can't make it", icon: 'i-lucide-x' },
]
</script>

<template>
  <div role="group" aria-label="Your attendance" class="grid grid-cols-1 gap-2 sm:grid-cols-3">
    <UButton
      v-for="option in options"
      :key="option.status"
      :icon="option.icon"
      :label="option.label"
      :color="props.current === option.status ? 'primary' : 'neutral'"
      :variant="props.current === option.status ? 'solid' : 'subtle'"
      :aria-pressed="props.current === option.status"
      :disabled="props.saving"
      size="lg"
      block
      @click="emit('confirm', option.status)"
    />
  </div>
</template>
