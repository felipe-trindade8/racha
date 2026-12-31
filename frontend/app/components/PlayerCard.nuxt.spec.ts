import { describe, it, expect } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import PlayerCard from './PlayerCard.vue'
import { PlayerStatus, type Player } from '~/types/player'

const player: Player = {
  id: 1,
  name: 'Marcos Cafu',
  nickname: 'Cafu',
  rating: 5,
  status: PlayerStatus.Active,
  isGuest: true,
  joinedAt: '2004-05-01',
  phone: null,
  positions: [{ id: 2, code: 'DEF', name: 'Defender' }],
  createdAt: '2026-06-12T00:00:00Z',
  updatedAt: '2026-06-12T00:00:00Z',
}

describe('PlayerCard', () => {
  it('shows the player without the rating or numbers by default', async () => {
    const wrapper = await mountSuspended(PlayerCard, { props: { player } })

    expect(wrapper.text()).toContain('Marcos Cafu')
    expect(wrapper.text()).toContain('DEF')
    expect(wrapper.text()).toContain('Convidado')
    expect(wrapper.text()).toContain('Desde 01/05/2004')
    expect(wrapper.find('[aria-label="Nota 5"]').exists()).toBe(false)
    expect(wrapper.find('dl').exists()).toBe(false)
  })

  it('shows the shirt number when there is one', async () => {
    const wrapper = await mountSuspended(PlayerCard, { props: { player } })
    expect(wrapper.text()).not.toMatch(/^\d/)
    expect(wrapper.find('[aria-label^="Camisa"]').exists()).toBe(false)

    await wrapper.setProps({ player: { ...player, shirtNumber: 10 } })
    expect(wrapper.get('[aria-label="Camisa 10"]').text()).toBe('10')
  })

  it('shows the rating and numbers when asked to', async () => {
    const stats = { matches: 4, wins: 2, draws: 1, losses: 1, averageRating: null }
    const wrapper = await mountSuspended(PlayerCard, { props: { player, stats, showRating: true } })

    expect(wrapper.find('[aria-label="Nota 5"]').exists()).toBe(true)
    expect(wrapper.findAll('dd').map((value) => value.text())).toEqual(['4', '2', '1', '1', '–'])
  })
})
