<script setup lang="ts">
/**
 * Signed-in shell: a side menu on large screens; a top bar and a bottom menu,
 * within reach of the thumb, on smaller ones. Administrators also get their
 * areas; the pages themselves are guarded by the `admin` middleware.
 */
import type { NavigationMenuItem } from '@nuxt/ui'

const { user, isAdmin, logout } = useAuth()
const route = useRoute()

/** Whether the current page belongs to an area, including its inner pages. */
function isWithin(...areas: string[]) {
  return areas.some((area) => route.path === area || route.path.startsWith(`${area}/`))
}

const mainItems = computed<NavigationMenuItem[]>(() => [
  { label: 'Início', icon: 'i-lucide-house', to: '/', active: route.path === '/' },
  {
    label: 'Partidas',
    icon: 'i-lucide-calendar-days',
    to: '/matches',
    active: isWithin('/matches', '/admin/matches', '/rotation'),
  },
])

const adminItems = computed<NavigationMenuItem[]>(() => [
  {
    label: 'Jogadores',
    icon: 'i-lucide-users',
    to: '/admin/players',
    active: isWithin('/admin/players'),
  },
  {
    label: 'Finanças',
    icon: 'i-lucide-wallet',
    to: '/admin/finances',
    active: isWithin('/admin/finances'),
  },
  {
    label: 'Relatórios',
    icon: 'i-lucide-clipboard-list',
    to: '/admin/reports',
    active: isWithin('/admin/reports'),
  },
])

const sideItems = computed<NavigationMenuItem[][]>(() =>
  isAdmin.value
    ? [mainItems.value, [{ label: 'Administração', type: 'label' }, ...adminItems.value]]
    : [mainItems.value],
)

const bottomItems = computed(() =>
  isAdmin.value ? [...mainItems.value, ...adminItems.value] : mainItems.value,
)

async function onLogout() {
  await logout()
  await navigateTo('/login')
}
</script>

<template>
  <div class="min-h-dvh bg-muted lg:flex dark:bg-default">
    <!-- Always dark, like the scoreboards. -->
    <aside
      class="dark sticky top-0 hidden h-dvh w-60 shrink-0 flex-col gap-6 overflow-y-auto bg-scoreboard p-4 text-default lg:flex"
    >
      <NuxtLink to="/" class="text-white" aria-label="Racha"><AppLogo /></NuxtLink>
      <UNavigationMenu
        orientation="vertical"
        aria-label="Menu"
        :items="sideItems"
        class="flex-1"
        :ui="{ link: 'py-2 text-base' }"
      />
      <div class="flex flex-col gap-1 border-t border-white/10 pt-3">
        <UButton
          to="/profile"
          color="neutral"
          variant="ghost"
          icon="i-lucide-user"
          :label="user?.name"
          aria-label="Meu perfil"
          block
          class="justify-start"
        />
        <UButton
          color="neutral"
          variant="ghost"
          icon="i-lucide-log-out"
          label="Sair"
          block
          class="justify-start"
          @click="onLogout"
        />
      </div>
    </aside>

    <header class="flex items-center justify-between bg-scoreboard px-4 py-2 text-white lg:hidden">
      <NuxtLink to="/" aria-label="Racha"><AppLogo /></NuxtLink>
      <div class="dark flex items-center gap-1">
        <UButton
          to="/profile"
          color="neutral"
          variant="ghost"
          size="lg"
          icon="i-lucide-user"
          aria-label="Meu perfil"
        />
        <UButton
          color="neutral"
          variant="ghost"
          size="lg"
          icon="i-lucide-log-out"
          aria-label="Sair"
          @click="onLogout"
        />
      </div>
    </header>

    <main class="min-w-0 flex-1 p-4 pb-24 lg:p-8">
      <slot />
    </main>

    <nav
      aria-label="Menu"
      class="fixed inset-x-0 bottom-0 z-20 flex border-t border-default bg-default pb-[env(safe-area-inset-bottom)] lg:hidden"
    >
      <NuxtLink
        v-for="item in bottomItems"
        :key="item.label"
        :to="item.to"
        :aria-current="item.active ? 'page' : undefined"
        class="flex min-w-0 flex-1 flex-col items-center gap-0.5 py-2 text-xs font-medium"
        :class="item.active ? 'text-primary' : 'text-muted'"
      >
        <UIcon :name="item.icon!" class="size-5" />
        <span class="max-w-full truncate">{{ item.label }}</span>
      </NuxtLink>
    </nav>
  </div>
</template>
