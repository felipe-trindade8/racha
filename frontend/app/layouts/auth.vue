<template>
  <div
    class="relative flex min-h-dvh flex-col items-center justify-center gap-6 overflow-hidden bg-scoreboard p-4"
  >
    <!-- The halfway line and centre circle of a pitch. -->
    <span class="absolute inset-x-0 top-1/2 border-t-2 border-white/10" aria-hidden="true" />
    <span
      class="absolute top-1/2 left-1/2 size-[34rem] -translate-1/2 rounded-full border-2 border-white/10"
      aria-hidden="true"
    />
    <AppLogo class="relative text-white" />
    <div class="relative flex w-full justify-center">
      <slot />
    </div>
  </div>
</template>
