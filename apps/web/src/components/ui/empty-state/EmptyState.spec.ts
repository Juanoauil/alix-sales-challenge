import { describe, expect, it } from 'vitest'
import { render, screen } from '@testing-library/vue'
import { EmptyState } from '@/components/ui/empty-state'

describe('EmptyState', () => {
  it('renders the title', () => {
    render(EmptyState, { props: { title: 'No clients yet' } })
    expect(screen.getByText('No clients yet')).toBeTruthy()
  })

  it('renders the description when provided', () => {
    render(EmptyState, {
      props: { title: 'No clients yet', description: 'Create your first client to get started' },
    })
    expect(screen.getByText('Create your first client to get started')).toBeTruthy()
  })

  it('omits the description when not provided', () => {
    const { container } = render(EmptyState, { props: { title: 'No clients yet' } })
    expect(container.querySelectorAll('p').length).toBe(0)
  })

  it('renders the action slot when provided', () => {
    render(EmptyState, {
      props: { title: 'No clients yet' },
      slots: { action: '<button data-testid="cta">+ New Client</button>' },
    })
    expect(screen.getByTestId('cta')).toBeTruthy()
  })
})
