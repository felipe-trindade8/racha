import { describe, expect, it } from 'vitest'
import { niceTicks, recentMonths } from './chart'

function month(key: string, income = '10.00') {
  return { month: key, income, expense: '0.00', balance: income }
}

describe('niceTicks', () => {
  it('covers both sides of zero with round steps', () => {
    expect(niceTicks(-800, 1100)).toEqual([-1000, -500, 0, 500, 1000, 1500])
  })

  it('always includes zero', () => {
    expect(niceTicks(300, 400)).toEqual([0, 100, 200, 300, 400])
    expect(niceTicks(0, 0)).toEqual([0, 1])
  })
})

describe('recentMonths', () => {
  it('fills the months without transactions, across years', () => {
    const months = recentMonths([month('2026-11'), month('2027-02')])

    expect(months.map((current) => current.month)).toEqual([
      '2026-11',
      '2026-12',
      '2027-01',
      '2027-02',
    ])
    expect(months[1]!.income).toBe('0.00')
  })

  it('keeps only the latest months', () => {
    const months = recentMonths([month('2024-01'), month('2026-06')], 3)

    expect(months.map((current) => current.month)).toEqual(['2026-04', '2026-05', '2026-06'])
  })

  it('is empty without data', () => {
    expect(recentMonths([])).toEqual([])
  })
})
