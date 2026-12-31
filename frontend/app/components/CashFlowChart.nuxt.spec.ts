import { describe, expect, it } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import CashFlowChart from './CashFlowChart.vue'

const months = [
  { month: '2026-05', income: '50.00', expense: '0.00', balance: '50.00' },
  { month: '2026-07', income: '100.00', expense: '200.00', balance: '-100.00' },
]

describe('CashFlowChart', () => {
  it('starts on the latest month and reads out the focused one', async () => {
    const wrapper = await mountSuspended(CashFlowChart, { props: { months } })
    expect(wrapper.get('figcaption').text()).toContain('07/2026')
    expect(wrapper.get('figcaption').text()).toContain('200,00')

    await wrapper.findAll('button')[0]!.trigger('focus')

    expect(wrapper.get('figcaption').text()).toContain('05/2026')
    expect(wrapper.get('figcaption').text()).toContain('50,00')
  })

  it('draws every month, empty ones included, described in words', async () => {
    const wrapper = await mountSuspended(CashFlowChart, { props: { months } })
    const labels = wrapper.findAll('button').map((button) => button.attributes('aria-label'))

    expect(labels).toHaveLength(3)
    expect(labels[1]).toContain('06/2026')
    expect(labels[2]?.replaceAll('\u00a0', ' ')).toBe(
      '07/2026: receitas R$ 100,00, despesas R$ 200,00, saldo -R$ 100,00',
    )
  })

  it('draws income up and expenses down from the same zero', async () => {
    const wrapper = await mountSuspended(CashFlowChart, { props: { months } })
    const [income, expense] = wrapper
      .findAll('button')[2]!
      .findAll('span')
      .map((bar) => (bar.element as HTMLElement).style)

    // The axis runs from -200 to 100.
    expect(parseFloat(income!.top)).toBeCloseTo(0)
    expect(parseFloat(income!.bottom)).toBeCloseTo(66.67, 1)
    expect(parseFloat(expense!.top)).toBeCloseTo(33.33, 1)
    expect(parseFloat(expense!.bottom)).toBeCloseTo(0)
  })

  it('renders nothing without months', async () => {
    const wrapper = await mountSuspended(CashFlowChart, { props: { months: [] } })

    expect(wrapper.find('figure').exists()).toBe(false)
  })
})
