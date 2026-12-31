/**
 * Brazilian formats for the raw values the API returns.
 *
 * Dates and months are rearranged as text, since parsing them as `Date` could
 * shift a day with the time zone.
 */

/** `2026-07-04` as `04/07/2026`. */
export function formatDate(date: string): string {
  return date.slice(0, 10).split('-').reverse().join('/')
}

/** `2026-07` as `07/2026`. */
export const formatMonth = formatDate

const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })

/** A decimal string or number of reais as `R$ 1.234,56`. */
export function formatMoney(amount: string | number): string {
  return money.format(Number(amount))
}

const list = new Intl.ListFormat('pt-BR')

/** Names as `Ana, Bia e Caio`. */
export function formatList(items: string[]): string {
  return list.format(items)
}

/** A number with one decimal place, as `3,5`. */
export function formatDecimal(value: number): string {
  return value.toFixed(1).replace('.', ',')
}
