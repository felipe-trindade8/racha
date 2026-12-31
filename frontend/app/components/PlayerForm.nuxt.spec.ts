import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import PlayerForm from './PlayerForm.vue'
import { PlayerStatus, type Player, type Position } from '~/types/player'

const positions = ref<Position[]>([
  { id: 1, code: 'GK', name: 'Goalkeeper' },
  { id: 2, code: 'DEF', name: 'Defender' },
])
const ensureLoaded = vi.fn().mockResolvedValue(undefined)

mockNuxtImport('usePositions', () => () => ({ positions, ensureLoaded }))

const { fetchByShirtNumber } = vi.hoisted(() => ({ fetchByShirtNumber: vi.fn() }))
mockNuxtImport('usePlayers', () => () => ({ fetchByShirtNumber }))

const player: Player = {
  id: 7,
  name: 'Marcos Cafu',
  nickname: 'Cafu',
  shirtNumber: 2,
  rating: 4,
  status: PlayerStatus.Active,
  isGuest: false,
  joinedAt: '2004-05-01',
  phone: '+55 11 99999-0000',
  positions: [{ id: 2, code: 'DEF', name: 'Defender' }],
  createdAt: '2026-06-12T00:00:00Z',
  updatedAt: '2026-06-12T00:00:00Z',
}

describe('PlayerForm', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    fetchByShirtNumber.mockResolvedValue([])
  })

  it('loads the positions reference data on mount', async () => {
    await mountSuspended(PlayerForm)
    expect(ensureLoaded).toHaveBeenCalled()
  })

  it('shows rating and status fields for the full (admin) form', async () => {
    const wrapper = await mountSuspended(PlayerForm)

    expect(wrapper.text()).toContain('Nota')
    expect(wrapper.text()).toContain('Convidado')
    expect(wrapper.text()).toContain('Status')
    expect(wrapper.text()).toContain('Posições')
  })

  it('hides rating and status in restricted mode', async () => {
    const wrapper = await mountSuspended(PlayerForm, { props: { restricted: true } })

    expect(wrapper.text()).not.toContain('Nota')
    expect(wrapper.text()).not.toContain('Convidado')
    expect(wrapper.text()).not.toContain('Status')
    expect(wrapper.text()).toContain('Posições')
  })

  it('emits a payload built from the initial values on submit', async () => {
    const wrapper = await mountSuspended(PlayerForm, { props: { initialValues: player } })

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    const emitted = wrapper.emitted('submit')
    expect(emitted).toBeTruthy()
    expect(emitted![0]![0]).toEqual({
      name: 'Marcos Cafu',
      nickname: 'Cafu',
      shirt_number: 2,
      phone: '+55 11 99999-0000',
      position_ids: [2],
      rating: 4,
      status: PlayerStatus.Active,
      is_guest: false,
      joined_at: '2004-05-01',
    })
  })

  it('omits rating and status from the payload in restricted mode', async () => {
    const wrapper = await mountSuspended(PlayerForm, {
      props: { initialValues: player, restricted: true },
    })

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    const payload = wrapper.emitted('submit')![0]![0]
    expect(payload).not.toHaveProperty('rating')
    expect(payload).not.toHaveProperty('status')
    expect(payload).not.toHaveProperty('joined_at')
    expect(payload).toMatchObject({ name: 'Marcos Cafu', position_ids: [2] })
  })

  it('does not emit when the name is empty (client validation)', async () => {
    const wrapper = await mountSuspended(PlayerForm)

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(wrapper.text()).toContain('Informe o nome.')
  })

  it('surfaces the server error message', async () => {
    const wrapper = await mountSuspended(PlayerForm, {
      props: { serverError: 'Something went wrong.' },
    })

    expect(wrapper.text()).toContain('Something went wrong.')
  })

  it('maps server validation errors onto the fields', async () => {
    const wrapper = await mountSuspended(PlayerForm)

    await wrapper.setProps({ validationErrors: { name: ['The name has already been taken.'] } })
    await flushPromises()

    expect(wrapper.text()).toContain('The name has already been taken.')
  })

  it('emits whether the player is a guest', async () => {
    const wrapper = await mountSuspended(PlayerForm, { props: { initialValues: player } })

    await wrapper.find('button[role="switch"]').trigger('click')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.emitted('submit')![0]![0]).toMatchObject({ is_guest: true })
  })

  it('warns about a repeated shirt number and still saves it', async () => {
    fetchByShirtNumber.mockImplementation(async (number: number) =>
      number === 10 ? [player, { ...player, id: 8, name: 'Rivaldo' }] : [player],
    )
    const wrapper = await mountSuspended(PlayerForm, { props: { initialValues: player } })
    await flushPromises()
    expect(wrapper.text()).not.toContain('Também é o número')

    await wrapper.get('input[name="shirt_number"]').setValue('10')
    await flushPromises()
    expect(wrapper.get('[role="status"]').text()).toBe('Também é o número de Rivaldo.')

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(wrapper.emitted('submit')![0]![0]).toMatchObject({ shirt_number: 10 })
  })

  it('rejects an invalid shirt number and accepts none', async () => {
    const wrapper = await mountSuspended(PlayerForm, { props: { initialValues: player } })
    const input = wrapper.get('input[name="shirt_number"]')

    await input.setValue('0')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(wrapper.text()).toContain('Use um número de 1 a 99.')
    expect(wrapper.emitted('submit')).toBeUndefined()

    await input.setValue('')
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()
    expect(wrapper.emitted('submit')![0]![0]).toMatchObject({ shirt_number: null })
  })
})
