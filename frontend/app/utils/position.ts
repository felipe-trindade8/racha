/** The Brazilian abbreviation of a position code; unknown codes are kept. */
const abbreviations: Record<string, string> = { GK: 'GOL', DEF: 'DEF', MID: 'MEI', FWD: 'ATA' }

export function positionLabel(code: string): string {
  return abbreviations[code] ?? code
}
