<script setup lang="ts">
const { user, isAdmin } = useAuth()
</script>

<template>
  <div class="mx-auto flex max-w-md flex-col gap-4">
    <h1 class="text-2xl font-semibold text-default">Olá, {{ user?.name }}</h1>
    <p class="text-muted">O racha da semana, organizado.</p>
    <div class="flex flex-wrap gap-3">
      <UButton
        to="/matches"
        color="neutral"
        variant="subtle"
        icon="i-lucide-calendar-days"
        label="Partidas"
        class="w-fit"
      />
      <UButton
        v-if="isAdmin"
        to="/admin"
        color="primary"
        icon="i-lucide-shield"
        label="Administração"
        class="w-fit"
      />
      <UButton
        to="/profile"
        color="neutral"
        variant="subtle"
        icon="i-lucide-user"
        label="Meu perfil"
        class="w-fit"
      />
    </div>
  </div>
</template>
