import { describe, it, expect } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import MatchForm from './MatchForm.vue'

describe('MatchForm', () => {
  it('asks only for the date and the two team names', async () => {
    const wrapper = await mountSuspended(MatchForm)

    expect(wrapper.findAll('label').map((label) => label.text())).toEqual([
      'Data',
      'Nome do time 1',
      'Nome do time 2',
    ])
    expect(wrapper.findAll('input')).toHaveLength(3)
  })

  it('starts from the next Saturday, blue against red', async () => {
    const wrapper = await mountSuspended(MatchForm)
    const { state } = wrapper.vm as unknown as {
      state: { date: string; teams: { teamName: string }[] }
    }

    const date = new Date(`${state.date}T12:00:00`)
    const daysAhead = (date.getTime() - Date.now()) / 86_400_000
    expect(date.getDay()).toBe(6)
    expect(daysAhead).toBeGreaterThan(-1)
    expect(daysAhead).toBeLessThan(7)
    expect(state.teams.map(({ teamName }) => teamName)).toEqual(['Azul', 'Vermelho'])
  })

  it('does not emit when the date or a team name is empty (client validation)', async () => {
    const wrapper = await mountSuspended(MatchForm)
    const { state } = wrapper.vm as unknown as {
      state: { date: string; teams: { teamName: string }[] }
    }
    state.date = ''
    state.teams[0]!.teamName = ''

    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.emitted('submit')).toBeFalsy()
    expect(wrapper.text()).toContain('Informe o nome do time.')
    expect(wrapper.text()).toContain('Informe a data.')
  })

  it('emits the date and the trimmed team names on submit', async () => {
    const wrapper = await mountSuspended(MatchForm)
    const { state } = wrapper.vm as unknown as {
      state: { date: string; teams: { teamName: string }[] }
    }

    state.date = '2026-07-11'
    state.teams[0]!.teamName = ' Reds '
    state.teams[1]!.teamName = 'Blues'
    await wrapper.find('form').trigger('submit.prevent')
    await flushPromises()

    expect(wrapper.emitted('submit')).toEqual([
      [{ date: '2026-07-11', teams: [{ team_name: 'Reds' }, { team_name: 'Blues' }] }],
    ])
  })

  it('surfaces the server error message', async () => {
    const wrapper = await mountSuspended(MatchForm, {
      props: { serverError: 'Falha ao criar a partida.' },
    })

    expect(wrapper.text()).toContain('Falha ao criar a partida.')
  })

  it('maps server validation errors onto the fields', async () => {
    const wrapper = await mountSuspended(MatchForm)

    await wrapper.setProps({ validationErrors: { date: ['The date field is required.'] } })
    await flushPromises()

    expect(wrapper.text()).toContain('The date field is required.')
  })
})
