import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import PlayerBars from './PlayerBars.vue'

function bar(playerId: number, label: string, value: number, total: number) {
  return { playerId, label, value, total, text: String(value), detail: `${value} de ${total}` }
}

function mount(bars: ReturnType<typeof bar>[]) {
  return mountSuspended(PlayerBars, {
    props: { title: 'Quem mais joga', bars, legend: ['Presenças', 'Faltas'] },
  })
}

describe('PlayerBars', () => {
  it('ranks the players on one scale and leaves out those at zero', async () => {
    const wrapper = await mount([bar(1, 'Ana', 2, 4), bar(2, 'Bia', 3, 3), bar(3, 'Caio', 0, 4)])
    const rows = wrapper.findAll('li')

    expect(rows.map((row) => row.attributes('title'))).toEqual(['Bia: 3 de 3', 'Ana: 2 de 4'])
    expect(rows[0]!.html()).toContain('width: 75%')
    expect(rows[1]!.html()).toContain('width: 50%')
  })

  it('shows at most ten players', async () => {
    const bars = Array.from({ length: 12 }, (_, index) => bar(index, `P${index}`, index + 1, 12))

    expect((await mount(bars)).findAll('li')).toHaveLength(10)
  })

  it('renders nothing when nobody has a value', async () => {
    expect((await mount([bar(1, 'Ana', 0, 4)])).find('ol').exists()).toBe(false)
  })
})
