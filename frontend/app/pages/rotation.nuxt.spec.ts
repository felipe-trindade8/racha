import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import RotationPage from './rotation.vue'
import type { ApiError } from '~/types/api'
import type { RotationRow } from '~/types/rotation'

const { sheet, saveStartingCounts } = vi.hoisted(() => ({
  sheet: vi.fn(),
  saveStartingCounts: vi.fn(),
}))
const isAdmin = ref(true)

vi.mock('~/services/RotationService', () => ({
  RotationService: class {
    sheet = sheet
    saveStartingCounts = saveStartingCounts
  },
}))
mockNuxtImport('useAuth', () => () => ({ isAdmin }))

const rows: RotationRow[] = [
  {
    playerId: 1,
    name: 'Ana Lima',
    nickname: 'Ana',
    firstHalf: { starting: 2, base: 2, total: 4, dates: ['2026-07-04', '2026-07-18'] },
    secondHalf: { starting: null, base: 0, total: 0, dates: [] },
  },
  {
    playerId: 2,
    name: 'Bia',
    nickname: null,
    firstHalf: { starting: null, base: 0, total: 0, dates: [] },
    secondHalf: { starting: null, base: 0, total: 0, dates: [] },
  },
]

function button(wrapper: VueWrapper, label: string) {
  return wrapper.findAll('button').find((current) => current.text() === label)
}

describe('rotation page', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    isAdmin.value = true
    sheet.mockResolvedValue({ data: rows })
  })

  it('shows the times and dates each player served', async () => {
    isAdmin.value = false
    const wrapper = await mountSuspended(RotationPage)

    const [first, second] = wrapper.findAll('tbody tr')[0]!.findAll('td')
    expect(first!.text()).toContain('4')
    expect(first!.text()).toContain('18/07/2026 · 04/07/2026')
    expect(first!.text()).toContain('2 antes')
    expect(second!.text()).toBe('0')
    expect(button(wrapper, 'Editar contagem inicial')).toBeUndefined()
  })

  it('saves only the starting counts that changed', async () => {
    saveStartingCounts.mockResolvedValue({ data: rows })
    const wrapper = await mountSuspended(RotationPage)

    await button(wrapper, 'Editar contagem inicial')!.trigger('click')
    await wrapper.get('[aria-label="1º tempo de Ana"]').setValue('')
    await wrapper.get('[aria-label="2º tempo de Ana"]').setValue('3')
    await button(wrapper, 'Salvar contagem')!.trigger('click')
    await flushPromises()

    expect(saveStartingCounts).toHaveBeenCalledWith({
      players: [{ player_id: 1, first_half: null, second_half: 3 }],
    })
    expect(wrapper.findAll('input')).toHaveLength(0)
  })

  it('keeps the draft and shows the error when saving fails', async () => {
    const failure: ApiError = { message: 'Não foi possível salvar.' }
    saveStartingCounts.mockRejectedValue(failure)
    const wrapper = await mountSuspended(RotationPage)

    await button(wrapper, 'Editar contagem inicial')!.trigger('click')
    await wrapper.get('[aria-label="1º tempo de Bia"]').setValue('1')
    await button(wrapper, 'Salvar contagem')!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain(failure.message)
    expect(wrapper.findAll('input')).toHaveLength(4)
  })
})
