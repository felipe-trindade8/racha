import { describe, it, expect } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import AttendanceConfirm from './AttendanceConfirm.vue'
import { AttendanceStatus } from '~/types/attendance'

describe('AttendanceConfirm', () => {
  it('marks no option as pressed before the first confirmation', async () => {
    const wrapper = await mountSuspended(AttendanceConfirm)

    expect(wrapper.findAll('button')).toHaveLength(3)
    expect(wrapper.findAll('[aria-pressed="true"]')).toHaveLength(0)
  })

  it('marks only the current status as pressed', async () => {
    const wrapper = await mountSuspended(AttendanceConfirm, {
      props: { current: AttendanceStatus.Injured },
    })

    const pressed = wrapper.findAll('[aria-pressed="true"]')
    expect(pressed.map((button) => button.text())).toEqual(['Lesionado'])
  })

  it('emits the status of each option', async () => {
    const wrapper = await mountSuspended(AttendanceConfirm)

    for (const button of wrapper.findAll('button')) await button.trigger('click')

    expect(wrapper.emitted('confirm')).toEqual([
      [AttendanceStatus.Available],
      [AttendanceStatus.Injured],
      [AttendanceStatus.Missing],
    ])
  })

  it('disables the options while saving', async () => {
    const wrapper = await mountSuspended(AttendanceConfirm, { props: { saving: true } })

    expect(wrapper.findAll('button[disabled]')).toHaveLength(3)
  })
})
