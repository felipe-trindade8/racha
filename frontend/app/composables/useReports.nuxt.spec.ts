import { describe, it, expect, vi, beforeEach } from 'vitest'
import { useReports } from './useReports'
import type { ApiError } from '~/types/api'

const monthlyPayments = vi.fn()
const players = vi.fn()
const matches = vi.fn()

vi.mock('~/services/ReportService', () => ({
  ReportService: class {
    monthlyPayments = monthlyPayments
    players = players
    matches = matches
  },
}))

const ana = { playerId: 1, name: 'Ana', nickname: null }

describe('useReports', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    clearNuxtState()
  })

  it('loads the open monthly payments', async () => {
    const report = { total: '50.00', overdueTotal: '0.00', players: [] }
    monthlyPayments.mockResolvedValue({ data: report })

    const { monthlyPayments: state, fetchMonthlyPayments, loading } = useReports()
    await fetchMonthlyPayments()

    expect(state.value).toEqual(report)
    expect(loading.value).toBe(false)
  })

  it('loads the player and match reports for the same range', async () => {
    const playerRow = { ...ana, attended: 2, missed: 1, halves: 3, averageRating: null }
    const matchRow = { ...ana, matches: 2, wins: 1, draws: 0, losses: 1, pointsRate: 50 }
    players.mockResolvedValue({ data: [playerRow] })
    matches.mockResolvedValue({ data: [matchRow] })

    const reports = useReports()
    await reports.fetchStats({ from: '2026-01', to: '2026-06' })

    expect(players).toHaveBeenCalledWith({ from: '2026-01', to: '2026-06' })
    expect(matches).toHaveBeenCalledWith({ from: '2026-01', to: '2026-06' })
    expect(reports.players.value).toEqual([playerRow])
    expect(reports.matches.value).toEqual([matchRow])
  })

  it('combines the numbers of a player from both reports', async () => {
    players.mockResolvedValue({
      data: [{ ...ana, attended: 2, missed: 1, halves: 3, averageRating: 3.5 }],
    })
    matches.mockResolvedValue({
      data: [{ ...ana, playerId: 2, matches: 2, wins: 1, draws: 0, losses: 1, pointsRate: 50 }],
    })

    const { fetchStats, statsOf } = useReports()
    expect(statsOf(1)).toBeNull()
    await fetchStats()

    expect(statsOf(1)).toEqual({ matches: 0, wins: 0, draws: 0, losses: 0, averageRating: 3.5 })
    expect(statsOf(2)).toEqual({ matches: 2, wins: 1, draws: 0, losses: 1, averageRating: null })
  })

  it('captures and re-throws an error', async () => {
    const failure: ApiError = { message: 'Invalid range.' }
    players.mockRejectedValue(failure)
    matches.mockResolvedValue({ data: [] })

    const { fetchStats, error, loading } = useReports()

    await expect(fetchStats()).rejects.toBe(failure)
    expect(error.value).toEqual(failure)
    expect(loading.value).toBe(false)
  })
})
