<script setup lang="ts">
/**
 * The rotation scale (all roles): how many times each member sat out each half,
 * and when, like the sheet the group kept on paper.
 *
 * Administrators also set what was served before the matches recorded here.
 * Driven by {@link useRotation}.
 */
import type { RotationHalf, RotationRow } from '~/types/rotation'

const { isAdmin } = useAuth()
const { rows, loading, error, fetchSheet, saveStartingCounts } = useRotation()

const halves = [
  { key: 'firstHalf', label: '1º tempo' },
  { key: 'secondHalf', label: '2º tempo' },
] as const

type Counts = Record<(typeof halves)[number]['key'], string>

/** The starting counts being edited, by player; null while not editing. */
const draft = ref<Record<number, Counts> | null>(null)

function startingCounts({ firstHalf, secondHalf }: RotationRow): Counts {
  return {
    firstHalf: String(firstHalf.starting ?? ''),
    secondHalf: String(secondHalf.starting ?? ''),
  }
}

function onEdit() {
  draft.value = Object.fromEntries(rows.value.map((row) => [row.playerId, startingCounts(row)]))
}

/** The dates served, latest first. */
function servedOn({ dates }: RotationHalf) {
  return dates.map(formatDate).reverse().join(' · ')
}

async function onSave() {
  const count = (value: string) => (value === '' ? null : Number(value))
  const players = rows.value.flatMap((row) => {
    const { firstHalf, secondHalf } = draft.value![row.playerId]!
    const changed =
      count(firstHalf) !== row.firstHalf.starting || count(secondHalf) !== row.secondHalf.starting

    return changed
      ? [
          {
            player_id: row.playerId,
            first_half: count(firstHalf),
            second_half: count(secondHalf),
          },
        ]
      : []
  })

  try {
    if (players.length > 0) await saveStartingCounts({ players })
    draft.value = null
  } catch {
    // Captured in `error` by useRotation and rendered below.
  }
}

try {
  await fetchSheet()
} catch {
  // Captured in `error` by useRotation and rendered below.
}
</script>

<template>
  <div class="mx-auto flex max-w-3xl flex-col gap-4">
    <div class="flex items-center gap-3">
      <UButton
        to="/matches"
        icon="i-lucide-arrow-left"
        color="neutral"
        variant="ghost"
        aria-label="Voltar para as partidas"
      />
      <h1 class="text-3xl font-bold text-highlighted">Rodízio</h1>
    </div>

    <p class="text-sm text-muted">
      Quantas vezes cada um ficou fora de cada tempo. Fica fora primeiro quem cumpriu menos, sem
      repetir quem já ficou fora na última partida em que veio.
    </p>

    <UAlert
      v-if="error"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="error.message"
    />

    <template v-if="isAdmin && rows.length > 0">
      <p v-if="draft" class="text-sm text-muted">
        Informe quantas vezes cada um já tinha cumprido no papel. Quem ficar em branco começa
        empatado com quem cumpriu menos.
      </p>
      <UButton
        v-else
        icon="i-lucide-pencil"
        color="neutral"
        variant="subtle"
        label="Editar contagem inicial"
        class="w-fit"
        @click="onEdit"
      />
    </template>

    <p v-if="rows.length === 0 && !error" class="py-8 text-center text-muted">
      Nenhum jogador cadastrado.
    </p>

    <div v-else-if="rows.length > 0" class="rounded-lg border border-default bg-default">
      <table class="w-full table-fixed text-sm">
        <thead>
          <tr class="border-b border-default text-left text-muted">
            <th scope="col" class="px-3 py-2 font-medium">Jogador</th>
            <th v-for="half in halves" :key="half.key" scope="col" class="px-3 py-2 font-medium">
              {{ half.label }}
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-default">
          <tr v-for="row in rows" :key="row.playerId" class="align-top">
            <th scope="row" class="px-3 py-2 text-left font-medium break-words text-default">
              {{ row.nickname ?? row.name }}
            </th>
            <td v-for="half in halves" :key="half.key" class="px-3 py-2">
              <UInput
                v-if="draft"
                v-model="draft[row.playerId]![half.key]"
                type="number"
                min="0"
                max="999"
                inputmode="numeric"
                class="w-full max-w-24"
                :aria-label="`${half.label} de ${row.nickname ?? row.name}`"
              />
              <template v-else>
                <span class="font-semibold tabular-nums text-default">
                  {{ row[half.key].total }}
                </span>
                <p v-if="row[half.key].dates.length" class="text-xs tabular-nums text-muted">
                  {{ servedOn(row[half.key]) }}
                </p>
                <p v-if="row[half.key].base" class="text-xs text-muted">
                  {{ row[half.key].base }} antes
                </p>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div
      v-if="draft"
      class="sticky bottom-20 z-10 flex justify-end gap-2 rounded-lg border border-default bg-default p-3 shadow-lg lg:bottom-3"
    >
      <UButton
        label="Cancelar"
        color="neutral"
        variant="ghost"
        :disabled="loading"
        @click="draft = null"
      />
      <UButton label="Salvar contagem" :loading="loading" @click="onSave" />
    </div>
  </div>
</template>
