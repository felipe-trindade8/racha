import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mountSuspended, mockNuxtImport } from '@nuxt/test-utils/runtime'
import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import ChangePasswordForm from './ChangePasswordForm.vue'

const { changePassword } = vi.hoisted(() => ({ changePassword: vi.fn() }))

// The global auth guard also calls useAuth(); give it the shape it reads.
mockNuxtImport('useAuth', () => () => ({
  changePassword,
  user: ref({ id: 1 }),
  isAuthenticated: ref(true),
  fetchUser: vi.fn(),
}))

async function fillAndSubmit(values: [string, string, string]) {
  const wrapper = await mountSuspended(ChangePasswordForm)
  const inputs = wrapper.findAll('input')
  for (const [index, value] of values.entries()) await inputs[index]!.setValue(value)
  await wrapper.find('form').trigger('submit')
  // UForm validates asynchronously before emitting.
  await new Promise((resolve) => setTimeout(resolve))
  await flushPromises()
  return wrapper
}

describe('ChangePasswordForm', () => {
  beforeEach(() => {
    vi.resetAllMocks()
  })

  it('changes the password and clears the fields', async () => {
    const wrapper = await fillAndSubmit(['old-pass', 'new-pass-1', 'new-pass-1'])

    expect(changePassword).toHaveBeenCalledWith({
      current_password: 'old-pass',
      password: 'new-pass-1',
      password_confirmation: 'new-pass-1',
    })
    expect(wrapper.text()).toContain('Password changed.')
    expect(wrapper.findAll('input').map((input) => input.element.value)).toEqual(['', '', ''])
  })

  it('blocks a confirmation that does not match', async () => {
    const wrapper = await fillAndSubmit(['old-pass', 'new-pass-1', 'other'])

    expect(changePassword).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Passwords do not match.')
  })

  it('surfaces a wrong current password', async () => {
    changePassword.mockRejectedValue({
      message: 'Validation failed',
      errors: { current_password: ['The password is incorrect.'] },
    })
    const wrapper = await fillAndSubmit(['wrong', 'new-pass-1', 'new-pass-1'])

    expect(wrapper.text()).toContain('The password is incorrect.')
    expect(wrapper.text()).not.toContain('Password changed.')
  })
})
