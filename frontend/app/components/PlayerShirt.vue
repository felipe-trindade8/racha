<script setup lang="ts">
/**
 * A player as a shirt with a name plate, used on the pitch and the benches.
 *
 * Presentational. The shirt takes the team's color, or the goalkeeper's; `badge`
 * is a short text on its corner, such as the rating.
 */
withDefaults(
  defineProps<{
    name: string
    color?: 'home' | 'away' | 'goalkeeper' | 'neutral'
    /** The player's number, above the label. */
    number?: number | null
    label?: string
    badge?: string | number | null
    guest?: boolean
    /** Leaves or enters at half time. */
    substitution?: 'in' | 'out' | null
  }>(),
  {
    color: 'neutral',
    number: null,
    label: undefined,
    badge: null,
    guest: false,
    substitution: null,
  },
)

const shirtColor = {
  home: 'text-shirt-home',
  away: 'text-shirt-away',
  goalkeeper: 'text-shirt-goalkeeper',
  neutral: 'text-shirt-neutral',
}
</script>

<template>
  <span class="flex w-20 flex-col items-center">
    <span class="relative" :class="shirtColor[color]">
      <svg viewBox="0 0 48 44" class="h-10 w-11 drop-shadow" aria-hidden="true">
        <path
          d="M16 3 L4 9 L1 20 L10 23 L11 19 V41 H37 V19 L38 23 L47 20 L44 9 L32 3 C30 8 18 8 16 3 Z"
          fill="currentColor"
          stroke="white"
          stroke-width="1.5"
          stroke-linejoin="round"
        />
      </svg>
      <span
        v-if="number || label"
        class="absolute inset-0 flex flex-col items-center justify-center pt-1 text-[0.625rem] font-bold text-white"
      >
        <span v-if="number" class="text-base leading-4 tabular-nums">{{ number }}</span>
        <span v-if="label" :class="{ 'leading-3': number }">{{ label }}</span>
      </span>
      <span
        v-if="badge != null"
        class="absolute -top-1 -right-2 flex h-5 min-w-5 items-center justify-center rounded-full bg-white px-1 text-xs font-bold tabular-nums text-black shadow"
      >
        {{ badge }}
      </span>
      <UIcon
        v-if="substitution"
        :name="substitution === 'in' ? 'i-lucide-circle-arrow-up' : 'i-lucide-circle-arrow-down'"
        class="absolute -bottom-0.5 -left-2 size-5 rounded-full bg-default"
        :class="substitution === 'in' ? 'text-success' : 'text-error'"
      />
    </span>
    <span
      class="mt-0.5 max-w-full truncate rounded bg-black/75 px-1.5 text-xs leading-5 font-medium text-white"
    >
      {{ name }}
    </span>
    <span v-if="guest" class="text-[0.625rem] leading-3 font-semibold uppercase">Convid.</span>
  </span>
</template>
