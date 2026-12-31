<script setup lang="ts">
/** The score moved to a tab of the match page; old links still lead there. */
definePageMeta({
  redirect: (to) => ({ path: `/matches/${to.params.id}`, query: { tab: 'score' } }),
})
</script>

<template>
  <div />
</template>
