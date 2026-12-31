import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import ReportsPage from './reports.vue'
import { UTabs } from '#components'
import type { ApiError } from '~/types/api'
import type { MatchesReportRow, MonthlyPaymentsReport, PlayersReportRow } from '~/types/report'

const ana = { playerId: 1, name: 'Ana', nickname: null }
const bia = { playerId: 2, name: 'Beatriz', nickname: 'Bia' }

const monthlyPayments = ref<MonthlyPaymentsReport | null>(null)
const players = ref<PlayersReportRow[]>([])
const matches = ref<MatchesReportRow[]>([])
const error = ref<ApiError | null>(null)
const fetchMonthlyPayments = vi.fn()
const fetchStats = vi.fn()

mockNuxtImport('useReports', () => () => ({
  monthlyPayments,
  players,
  matches,
  loading: ref(false),
  error,
  fetchMonthlyPayments,
  fetchStats,
}))

function rows(wrapper: VueWrapper) {
  return wrapper
    .findAll('tbody tr')
    .map((row) => row.findAll('th, td').map((cell) => cell.text().replace(/\s+/g, ' ')))
}

async function openTab(wrapper: VueWrapper, value: string) {
  ;(wrapper.findComponent(UTabs) as unknown as VueWrapper).vm.$emit('update:modelValue', value)
  await flushPromises()
}

describe('reports page', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    error.value = null
    monthlyPayments.value = {
      total: '125.00',
      overdueTotal: '75.00',
      players: [
        { ...bia, months: ['2026-05', '2026-06'], total: '75.00', isOverdue: true },
        { ...ana, months: ['2026-07'], total: '50.00', isOverdue: false },
      ],
    }
    players.value = [
      { ...ana, attended: 3, missed: 1, halves: 5, averageRating: 4 },
      { ...bia, attended: 0, missed: 4, halves: 0, averageRating: null },
    ]
    matches.value = [{ ...ana, matches: 3, wins: 2, draws: 0, losses: 1, pointsRate: 67 }]
  })

  it('shows the open monthly payments and totals first', async () => {
    const wrapper = await mountSuspended(ReportsPage)

    expect(fetchMonthlyPayments).toHaveBeenCalled()
    expect(fetchStats).toHaveBeenCalledWith({ from: undefined, to: undefined })
    expect(wrapper.text()).toContain('125,00')
    expect(rows(wrapper)).toEqual([
      ['Bia Atrasado', '05/2026, 06/2026', 'R$ 75,00'],
      ['Ana', '07/2026', 'R$ 50,00'],
    ])
    expect(wrapper.find('input[type="month"]').exists()).toBe(false)
  })

  it('charts only who played half the matches of the most frequent player', async () => {
    const row = { wins: 1, draws: 0, losses: 0, pointsRate: 100 }
    matches.value = [
      { ...ana, ...row, matches: 7 },
      { ...bia, ...row, matches: 4 },
      { playerId: 3, name: 'Caio', nickname: null, ...row, matches: 3 },
    ]
    const wrapper = await mountSuspended(ReportsPage)
    await openTab(wrapper, 'matches')

    expect(wrapper.findAll('ol li')).toHaveLength(2)
    expect(wrapper.get('ol').text()).not.toContain('Caio')
    expect(rows(wrapper)).toHaveLength(3)
    expect(wrapper.text().replace(/\s+/g, ' ')).toContain('pelo menos 4 partidas')
  })

  it('shows the player and match reports in their tabs', async () => {
    const wrapper = await mountSuspended(ReportsPage)

    await openTab(wrapper, 'players')
    expect(rows(wrapper)).toEqual([
      ['Ana', '3', '1', '5', '4,0'],
      ['Bia', '0', '4', '0', '–'],
    ])

    await openTab(wrapper, 'matches')
    expect(rows(wrapper)).toEqual([['Ana', '3', '2', '0', '1', '67%']])
  })

  it('reloads the player and match reports when the range changes', async () => {
    const wrapper = await mountSuspended(ReportsPage)
    await openTab(wrapper, 'players')
    fetchStats.mockClear()

    await wrapper.findAll('input[type="month"]')[0]!.setValue('2026-01')
    await flushPromises()

    expect(fetchStats).toHaveBeenCalledWith({ from: '2026-01', to: undefined })
  })

  it('surfaces an error', async () => {
    error.value = { message: 'The to month is invalid.' }
    const wrapper = await mountSuspended(ReportsPage)

    expect(wrapper.text()).toContain('The to month is invalid.')
    expect(wrapper.find('table').exists()).toBe(false)
  })
})
