import { describe, it, expect } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import AttendanceList from './AttendanceList.vue'
import { AttendanceStatus, type AttendanceType } from '~/types/attendance'
import { PlayerStatus } from '~/types/player'

function makeAttendance(id: number, name: string, isOverdue?: boolean): AttendanceType {
  return {
    id,
    playerId: id,
    gameMatchId: 7,
    status: AttendanceStatus.Available,
    confirmed: true,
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
})
