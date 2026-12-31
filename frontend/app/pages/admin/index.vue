<script setup lang="ts">
definePageMeta({ middleware: 'admin' })
</script>

<template>
  <div class="mx-auto flex max-w-md flex-col gap-4">
    <h1 class="text-2xl font-semibold text-default">Administração</h1>
    <p class="text-muted">Só administradores têm acesso a esta área.</p>
    <UButton
      to="/admin/players"
      color="primary"
      variant="subtle"
      icon="i-lucide-users"
      label="Jogadores"
      class="w-fit"
    />
    <UButton
      to="/admin/finances"
      color="primary"
      variant="subtle"
      icon="i-lucide-wallet"
      label="Finanças"
      class="w-fit"
    />
    <UButton
      to="/admin/reports"
      color="primary"
      variant="subtle"
      icon="i-lucide-clipboard-list"
      label="Relatórios"
      class="w-fit"
    />
  </div>
</template>
