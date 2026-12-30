import { describe, it, expect } from 'vitest'
import { mountSuspended } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import PlayerLoginForm from './PlayerLoginForm.vue'
import type { PlayerLogin } from '~/types/player'

const login: PlayerLogin = {
  id: 5,
  playerId: 1,
  email: 'ana@example.com',
  createdAt: '2026-07-01T00:00:00Z',
  updatedAt: '2026-07-01T00:00:00Z',
}

type Wrapper = Awaited<ReturnType<typeof mountSuspended>>

async function submit(wrapper: Wrapper) {
  await wrapper.find('form').trigger('submit')
  // UForm validates asynchronously before emitting.
  await new Promise((resolve) => setTimeout(resolve))
  await flushPromises()
}

describe('PlayerLoginForm', () => {
  it('requires a password to create a login', async () => {
    const wrapper = await mountSuspended(PlayerLoginForm)

    await wrapper.find('input[type="email"]').setValue('ana@example.com')
    await submit(wrapper)
    expect(wrapper.emitted('submit')).toBeUndefined()
    expect(wrapper.text()).toContain('Password is required.')

    await wrapper.find('input[type="password"]').setValue('first-pass')
    await submit(wrapper)
    expect(wrapper.emitted('submit')).toEqual([
      [{ email: 'ana@example.com', password: 'first-pass' }],
    ])
  })

  it('omits a blank password when updating an existing login', async () => {
    const wrapper = await mountSuspended(PlayerLoginForm, { props: { login } })

    await wrapper.find('input[type="email"]').setValue('new@example.com')
    await submit(wrapper)

    expect(wrapper.emitted('submit')).toEqual([[{ email: 'new@example.com' }]])
  })

  it('surfaces server errors on the fields', async () => {
    const wrapper = await mountSuspended(PlayerLoginForm)

    await wrapper.setProps({
      error: { message: 'Validation failed', errors: { email: ['Email already taken.'] } },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('Validation failed')
    expect(wrapper.text()).toContain('Email already taken.')
  })

  it('clears the password once the login is saved', async () => {
    const wrapper = await mountSuspended(PlayerLoginForm)
    const password = wrapper.find<HTMLInputElement>('input[type="password"]')
    await password.setValue('first-pass')

    await wrapper.setProps({ login })
    await flushPromises()

    expect(password.element.value).toBe('')
  })
})
