import { describe, it, expect } from 'vitest'
import { formatDate, formatDecimal, formatMoney, formatMonth } from './format'

describe('format', () => {
  it('formats dates and months', () => {
    expect(formatDate('2026-07-04')).toBe('04/07/2026')
    expect(formatMonth('2026-07')).toBe('07/2026')
  })

  it('formats amounts in reais', () => {
    // Intl separates the symbol with a non-breaking space.
    expect(formatMoney('1234.5')).toBe('R$\u00a01.234,50')
    expect(formatMoney('-25.05')).toBe('-R$\u00a025,05')
  })

  it('formats decimals', () => {
    expect(formatDecimal(4)).toBe('4,0')
    expect(formatDecimal(3.47)).toBe('3,5')
  })
})
