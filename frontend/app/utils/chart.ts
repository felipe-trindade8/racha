import type { CashFlowMonth } from '~/types/finance'

/** Round tick values covering `min` to `max`, zero included. */
export function niceTicks(min: number, max: number, intervals = 4): number[] {
  const low = Math.min(min, 0)
  const high = Math.max(max, 0)
  if (low === high) return [0, 1]

  const rough = (high - low) / intervals
  const magnitude = 10 ** Math.floor(Math.log10(rough))
  const step = [1, 2, 5, 10].map((n) => n * magnitude).find((n) => n >= rough)!
  const first = Math.floor(low / step)
  const last = Math.ceil(high / step)

  return Array.from({ length: last - first + 1 }, (_, index) => (first + index) * step)
}

/**
 * The latest months up to `limit`, oldest first. The API leaves out months
 * without transactions; they come back as zeros, so time runs evenly.
 */
export function recentMonths(months: CashFlowMonth[], limit = 12): CashFlowMonth[] {
  if (months.length === 0) return []

  const byMonth = new Map(months.map((month) => [month.month, month]))
  const keys = [...byMonth.keys()].sort()
  const first = monthIndex(keys[0]!)
  const last = monthIndex(keys.at(-1)!)
  const start = Math.max(first, last - limit + 1)

  return Array.from({ length: last - start + 1 }, (_, offset) => {
    const month = monthKey(start + offset)
    return byMonth.get(month) ?? { month, income: '0.00', expense: '0.00', balance: '0.00' }
  })
}

/** Months counted from year zero, for `YYYY-MM`. */
function monthIndex(key: string): number {
  const [year, month] = key.split('-').map(Number)
  return year! * 12 + month! - 1
}

function monthKey(index: number): string {
  return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`
}
