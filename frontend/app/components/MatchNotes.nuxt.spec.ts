import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises, type VueWrapper } from '@vue/test-utils'
import { ref } from 'vue'
import MatchNotes from './MatchNotes.vue'
import type { ApiError } from '~/types/api'
import { MatchStatus, type MatchType } from '~/types/match'

const { saveNotes } = vi.hoisted(() => ({ saveNotes: vi.fn() }))
const error = ref<ApiError | null>(null)

mockNuxtImport('useMatches', () => () => ({ saveNotes, loading: ref(false), error }))

function makeMatch(notes: string | null): MatchType {
  return {
    id: 7,
    date: '2026-07-11',
    status: MatchStatus.Cancelled,
    notes,
    teams: [],
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

async function click(wrapper: VueWrapper, label: string) {
  const button = wrapper
    .findAll('button')
    .find((b) => b.text() === label || b.attributes('aria-label') === label)
  await button!.trigger('click')
  await flushPromises()
}

describe('MatchNotes', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    error.value = null
  })

  it('shows players the notes only when there are some, keeping the line breaks', async () => {
    const wrapper = await mountSuspended(MatchNotes, { props: { match: makeMatch(null) } })
    expect(wrapper.text()).toBe('')

    await wrapper.setProps({ match: makeMatch('Chuva\nCampo fechado') })
    expect(wrapper.get('p').element.textContent).toBe('Chuva\nCampo fechado')
    expect(wrapper.get('p').classes()).toContain('whitespace-pre-line')
    expect(wrapper.findAll('button')).toHaveLength(0)
  })

  it('writes and clears the notes', async () => {
    const saved = makeMatch('Chuva')
    saveNotes.mockResolvedValue(saved)
    const wrapper = await mountSuspended(MatchNotes, {
      props: { match: makeMatch(null), editable: true },
    })

    await click(wrapper, 'Adicionar observações')
    await wrapper.get('textarea').setValue(' Chuva ')
    await click(wrapper, 'Salvar observações')
    expect(saveNotes).toHaveBeenLastCalledWith(7, 'Chuva')
    expect(wrapper.emitted('saved')).toEqual([[saved]])

    await wrapper.setProps({ match: saved })
    await click(wrapper, 'Editar observações')
    await wrapper.get('textarea').setValue('')
    await click(wrapper, 'Salvar observações')
    expect(saveNotes).toHaveBeenLastCalledWith(7, null)
  })

  it('keeps the text when saving fails', async () => {
    saveNotes.mockImplementation(async () => {
      error.value = { message: 'Sem conexão.' }
      throw error.value
    })
    const wrapper = await mountSuspended(MatchNotes, {
      props: { match: makeMatch('Chuva'), editable: true },
    })

    await click(wrapper, 'Editar observações')
    await click(wrapper, 'Salvar observações')

    expect(wrapper.text()).toContain('Sem conexão.')
    expect(wrapper.get('textarea').element.value).toBe('Chuva')
  })
})
