import { describe, it, expect } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import type { VueWrapper } from '@vue/test-utils'
import { USelect } from '#components'
import AttendanceList from './AttendanceList.vue'
import { AttendanceArrival, AttendanceStatus, type AttendanceType } from '~/types/attendance'
import { PlayerStatus } from '~/types/player'

function makeAttendance(
  id: number,
  name: string,
  isOverdue?: boolean,
  arrival: AttendanceArrival = AttendanceArrival.OnTime,
): AttendanceType {
  return {
    id,
    playerId: id,
    gameMatchId: 7,
    status: AttendanceStatus.Available,
    confirmed: true,
    arrival,
    isOverdue,
    player: {
      id,
      name,
      nickname: null,
      rating: 3,
      status: PlayerStatus.Active,
      isGuest: false,
      phone: null,
      positions: [],
      createdAt: '2026-07-01T00:00:00Z',
      updatedAt: '2026-07-01T00:00:00Z',
    },
    createdAt: '2026-07-01T00:00:00Z',
    updatedAt: '2026-07-01T00:00:00Z',
  }
}

describe('AttendanceList', () => {
  it('flags only the players known to have an overdue fee', async () => {
    const wrapper = await mountSuspended(AttendanceList, {
      props: {
        attendances: [
          makeAttendance(1, 'Ana', true),
          makeAttendance(2, 'Bia', false),
          makeAttendance(3, 'Caio'),
        ],
      },
    })

    const rows = wrapper.findAll('li').map((item) => item.text())
    expect(rows[0]).toContain('Mensalidade atrasada')
    expect(rows.slice(1)).toEqual(['Bia', 'Caio'])
  })

  it('flags who is late or did not show up', async () => {
    const wrapper = await mountSuspended(AttendanceList, {
      props: {
        attendances: [
          makeAttendance(1, 'Ana', false, AttendanceArrival.Late),
          makeAttendance(2, 'Bia', false, AttendanceArrival.Absent),
          makeAttendance(3, 'Caio'),
        ],
      },
    })

    const rows = wrapper.findAll('li').map((item) => item.text())
    expect(rows[0]).toContain('Atrasado')
    expect(rows[1]).toContain('Faltou')
    expect(rows[2]).toBe('Caio')
    expect(wrapper.findAllComponents(USelect)).toHaveLength(0)
  })

  it('emits the arrival chosen for an available player when editable', async () => {
    const ana = makeAttendance(1, 'Ana')
    const injured = { ...makeAttendance(2, 'Bia'), status: AttendanceStatus.Injured }
    const wrapper = await mountSuspended(AttendanceList, {
      props: { attendances: [ana, injured], editable: true },
    })

    // USelect is generic, which the test utils do not type as a component.
    const selects = wrapper.findAllComponents(USelect) as unknown as VueWrapper[]
    const arrivals = selects.filter((s) =>
      String(s.vm.$attrs['aria-label']).startsWith('Chegada de'),
    )
    expect(arrivals).toHaveLength(1)
    arrivals[0]!.vm.$emit('update:modelValue', AttendanceArrival.Late)

    expect(wrapper.emitted('arrival')).toEqual([[ana, AttendanceArrival.Late]])
  })

  it('emits the answer chosen for unanswered and answered players when editable', async () => {
    const ana = makeAttendance(1, 'Ana')
    const { player: bia } = makeAttendance(2, 'Bia')
    const wrapper = await mountSuspended(AttendanceList, {
      props: { attendances: [ana], unanswered: [bia], editable: true },
    })

    expect(wrapper.get('[aria-labelledby="attendance-unanswered"] li').text()).toContain('Bia')
    const answerOf = (name: string) =>
      (wrapper.findAllComponents(USelect) as unknown as VueWrapper[]).find(
        (s) => s.vm.$attrs['aria-label'] === `Resposta de ${name}`,
      )!
    answerOf('Bia').vm.$emit('update:modelValue', AttendanceStatus.Available)
    answerOf('Ana').vm.$emit('update:modelValue', AttendanceStatus.Missing)

    expect(wrapper.emitted('answer')).toEqual([
      [bia, AttendanceStatus.Available],
      [ana.player, AttendanceStatus.Missing],
    ])
  })

  it('confirms an unanswered player with the arrival in one click', async () => {
    const { player: bia } = makeAttendance(2, 'Bia')
    const wrapper = await mountSuspended(AttendanceList, {
      props: { attendances: [], unanswered: [bia], editable: true },
    })

    await wrapper.get('[aria-label="No horário: Bia"]').trigger('click')
    await wrapper.get('[aria-label="Faltou: Bia"]').trigger('click')

    expect(wrapper.emitted('answer')).toEqual([
      [bia, AttendanceStatus.Available, AttendanceArrival.OnTime],
      [bia, AttendanceStatus.Available, AttendanceArrival.Absent],
    ])
  })

  it('hides the unanswered players unless editable', async () => {
    const wrapper = await mountSuspended(AttendanceList, {
      props: { attendances: [], unanswered: [makeAttendance(1, 'Ana').player] },
    })

    expect(wrapper.text()).toBe('Ninguém confirmou ainda.')
  })

  it('flags guests among the answers and the unanswered', async () => {
    const guest = makeAttendance(1, 'Ana')
    guest.player.isGuest = true
    const wrapper = await mountSuspended(AttendanceList, {
      props: {
        attendances: [guest, makeAttendance(2, 'Bia')],
        unanswered: [{ ...guest.player, id: 3, name: 'Caio' }],
        editable: true,
      },
    })

    const rows = wrapper.findAll('li').map((item) => item.text().includes('Convidado'))
    expect(rows).toEqual([true, true, false])
  })
})
