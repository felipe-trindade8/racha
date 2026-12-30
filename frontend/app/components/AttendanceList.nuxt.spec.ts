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
    expect(rows[0]).toContain('Overdue fee')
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
    expect(rows[0]).toContain('Late')
    expect(rows[1]).toContain('No-show')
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
    expect(selects).toHaveLength(1)
    selects[0]!.vm.$emit('update:modelValue', AttendanceArrival.Late)

    expect(wrapper.emitted('arrival')).toEqual([[ana, AttendanceArrival.Late]])
  })
})
