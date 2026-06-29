import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/vue'
import { createRouter, createMemoryHistory } from 'vue-router'
import { createPinia } from 'pinia'
import LoginView from './LoginView.vue'

// ── Manual mocks ───────────────────────────────────────────────────────────────
// @pinia/testing is NOT installed — mock the auth store manually.
// The mock factory returns a stable store shape that the component imports.
const mockLogin = vi.fn()
const mockPush = vi.fn()

vi.mock('@/stores/auth', () => ({
  useAuthStore: () => ({
    user: null,
    login: mockLogin,
    logout: vi.fn(),
    fetchUser: vi.fn(),
  }),
}))

vi.mock('vue-router', async (importOriginal) => {
  const actual = await importOriginal<typeof import('vue-router')>()
  return {
    ...actual,
    useRouter: () => ({
      push: mockPush,
      currentRoute: { value: { name: 'login' } },
    }),
  }
})

// Mock the axios client to prevent actual HTTP calls during tests
vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn().mockResolvedValue({ data: {} }),
    post: vi.fn().mockResolvedValue({ data: {} }),
    interceptors: { response: { use: vi.fn() } },
  },
}))

// ── Test helpers ───────────────────────────────────────────────────────────────
function renderLoginView() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: LoginView },
      {
        path: '/dashboard',
        name: 'dashboard',
        component: { template: '<div>Dashboard</div>' },
      },
    ],
  })

  return render(LoginView, {
    global: {
      plugins: [createPinia(), router],
    },
  })
}

// ── Suites ─────────────────────────────────────────────────────────────────────
describe('LoginView', () => {
  beforeEach(() => {
    mockLogin.mockReset()
    mockPush.mockReset()
  })

  // §8.1 assertion 1 — Form renders
  it('renders email field, password field, and submit button', () => {
    renderLoginView()

    const emailInput = screen.getByLabelText(/email/i)
    const passwordInput = screen.getByLabelText(/password/i)
    const submitBtn = screen.getByRole('button', { name: /log in/i })

    expect(emailInput).toBeTruthy()
    expect(passwordInput).toBeTruthy()
    expect(submitBtn).toBeTruthy()
  })

  // §8.1 assertion 3 — Empty submit shows validation errors, no store call
  it('shows validation errors on empty submit and does NOT call auth.login', async () => {
    renderLoginView()

    const submitBtn = screen.getByRole('button', { name: /log in/i })
    await fireEvent.click(submitBtn)

    // Vee-Validate triggers async validation — wait for DOM update
    await new Promise((r) => setTimeout(r, 50))

    // Error messages from loginSchema: 'Enter a valid email address' and 'Password is required'
    const emailError = screen.queryByText(/enter a valid email address/i)
    const passwordError = screen.queryByText(/password is required/i)

    expect(emailError).toBeTruthy()
    expect(passwordError).toBeTruthy()
    expect(mockLogin).not.toHaveBeenCalled()
  })

  // §8.1 assertion 2 — Valid submit calls store.login with correct args
  it('calls auth.login with email and password on valid submit', async () => {
    mockLogin.mockResolvedValue(undefined)
    renderLoginView()

    const emailInput = screen.getByLabelText(/email/i)
    const passwordInput = screen.getByLabelText(/password/i)
    const submitBtn = screen.getByRole('button', { name: /log in/i })

    await fireEvent.update(emailInput, 'admin@alix.com')
    await fireEvent.update(passwordInput, 'password')
    await fireEvent.click(submitBtn)

    await new Promise((r) => setTimeout(r, 50))

    expect(mockLogin).toHaveBeenCalledWith('admin@alix.com', 'password')
    expect(mockPush).toHaveBeenCalledWith({ name: 'dashboard' })
  })

  // §8.1 assertion 4 — Failed login shows error, no navigation
  it('shows an error message when auth.login rejects and does NOT navigate', async () => {
    mockLogin.mockRejectedValue(new Error('Invalid credentials'))
    renderLoginView()

    const emailInput = screen.getByLabelText(/email/i)
    const passwordInput = screen.getByLabelText(/password/i)
    const submitBtn = screen.getByRole('button', { name: /log in/i })

    await fireEvent.update(emailInput, 'admin@alix.com')
    await fireEvent.update(passwordInput, 'password')
    await fireEvent.click(submitBtn)

    await new Promise((r) => setTimeout(r, 50))

    const errorMsg = screen.queryByText(/invalid credentials/i)
    expect(errorMsg).toBeTruthy()
    expect(mockPush).not.toHaveBeenCalled()
  })
})
