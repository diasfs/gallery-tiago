import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createRouter, createWebHistory } from 'vue-router'
import SearchView from './SearchView.vue'
import { api } from '../api/client'
import { getPhotoNav, writeSearchPage } from '../lib/photoNavContext'

vi.mock('../api/client', async () => {
  const actual = await vi.importActual<typeof import('../api/client')>('../api/client')
  return {
    ...actual,
    api: {
      ...actual.api,
      search: vi.fn(),
      searchTags: vi.fn(),
      getTag: vi.fn(),
    },
  }
})

const mockedApi = api as unknown as {
  search: ReturnType<typeof vi.fn>
  searchTags: ReturnType<typeof vi.fn>
  getTag: ReturnType<typeof vi.fn>
}

describe('SearchView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    sessionStorage.clear()
    mockedApi.searchTags.mockResolvedValue([])
  })

  afterEach(() => {
    document.body.innerHTML = ''
  })

  async function mountAt(query: Record<string, string | string[]> = {}) {
    const router = createRouter({
      history: createWebHistory(),
      routes: [
        { path: '/', name: 'home', component: { template: '<div />' } },
        { path: '/search', name: 'search', component: SearchView },
        { path: '/albums/:slug', name: 'album', component: { template: '<div />' } },
        { path: '/:albumSlug/:filename', name: 'photo', component: { template: '<div />' } },
        { path: '/photos/:id', name: 'photo-legacy', component: { template: '<div />' } },
      ],
    })
    await router.push({ name: 'search', query })
    await router.isReady()
    const wrapper = mount(SearchView, {
      global: { plugins: [router] },
      attachTo: document.body,
    })
    await flushPromises()
    return { wrapper, router }
  }

  it('shows idle hint when there are no criteria', async () => {
    const { wrapper } = await mountAt()
    expect(wrapper.find('[data-testid="search-idle"]').exists()).toBe(true)
    expect(mockedApi.search).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('searches and renders albums and photos from the query', async () => {
    mockedApi.search.mockResolvedValue({
      data: {
        albums: [
          {
            id: 'a1',
            title: 'Summer',
            slug: 'summer',
            description: null,
            visibility: 'public',
            sortOrder: 0,
            coverPhotoId: null,
            coverPhoto: null,
            parentSlug: null,
            takenAt: null,
            location: null,
            viewCount: 11,
          },
        ],
        photos: [
          {
            id: 'ph1',
            albumSlug: 'summer',
            filename: 'sunset.jpg',
            title: 'Sunset',
            avifPath: 'x.avif',
            thumbPaths: { '320': 't.avif' },
            viewCount: 8,
          },
        ],
      },
      meta: {
        albums: { page: 1, perPage: 24, total: 1 },
        photos: { page: 1, perPage: 48, total: 1 },
      },
    })

    const { wrapper } = await mountAt({ q: 'Summer', year: '2024', scope: 'both' })
    await flushPromises()

    expect(mockedApi.search).toHaveBeenCalledWith(
      expect.objectContaining({ q: 'Summer', year: '2024' }),
    )
    expect(wrapper.find('[data-testid="search-albums"]').text()).toContain('Summer')
    expect(wrapper.find('[data-testid="search-albums"]').text()).toContain('11')
    expect(wrapper.find('[data-testid="search-photos"]').text()).toContain('8')
    expect(wrapper.find('[data-testid="search-photos"]').text()).not.toContain('Sunset')
    expect(wrapper.find('[data-testid="search-photos"] a').attributes('href')).toBe(
      '/summer/sunset.jpg?nav=search',
    )
    expect(getPhotoNav()).toMatchObject({
      kind: 'search',
      params: { q: 'Summer', year: '2024', scope: 'both' },
      perPage: 48,
      total: 1,
      pages: {
        1: [{ id: 'ph1', albumSlug: 'summer', filename: 'sunset.jpg' }],
      },
    })
    wrapper.unmount()
  })

  it('clears search photo nav when there are no criteria', async () => {
    writeSearchPage({ q: 'Summer' }, 1, [{ id: 'ph1' }], 1)
    const { wrapper } = await mountAt()
    expect(getPhotoNav()).toBeNull()
    wrapper.unmount()
  })

  it('requests the per-page size from the query, defaulting to 50', async () => {
    mockedApi.search.mockResolvedValue({
      data: { albums: [], photos: [] },
      meta: {
        albums: { page: 1, perPage: 200, total: 0 },
        photos: { page: 1, perPage: 200, total: 0 },
      },
    })

    const first = await mountAt({ q: 'Beach', perPage: '200' })
    await flushPromises()
    expect(mockedApi.search).toHaveBeenLastCalledWith(
      expect.objectContaining({ albumPerPage: 200, photoPerPage: 200 }),
    )
    first.wrapper.unmount()

    const second = await mountAt({ q: 'Beach', perPage: '73' })
    await flushPromises()
    expect(mockedApi.search).toHaveBeenLastCalledWith(
      expect.objectContaining({ albumPerPage: 50, photoPerPage: 50 }),
    )
    second.wrapper.unmount()
  })

  it('submitting the bar updates the route query including date mode', async () => {
    mockedApi.search.mockResolvedValue({
      data: { albums: [], photos: [] },
      meta: {
        albums: { page: 1, perPage: 24, total: 0 },
        photos: { page: 1, perPage: 48, total: 0 },
      },
    })

    const { wrapper, router } = await mountAt()
    const q = wrapper.find('[data-testid="search-q"]')
    await q.setValue('Louvre')
    await wrapper.find('[data-testid="search-date-range-mode"]').trigger('click')
    await wrapper.find('[data-testid="search-from"]').setValue('2024-01-01')
    await wrapper.find('[data-testid="search-to"]').setValue('2024-12-31')
    await wrapper.find('[data-testid="search-submit"]').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.query).toMatchObject({
      q: 'Louvre',
      from: '2024-01-01',
      to: '2024-12-31',
    })
    wrapper.unmount()
  })
})
