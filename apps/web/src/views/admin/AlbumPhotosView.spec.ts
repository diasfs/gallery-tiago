import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import AlbumPhotosView from './AlbumPhotosView.vue'
import { adminApi } from '../../api/client'
import type { AdminAlbum, AdminAlbumDetail, AdminPhotoSummary, Paginated } from '../../api/types'

vi.mock('../../api/client', async () => {
  const actual = await vi.importActual<typeof import('../../api/client')>('../../api/client')
  return {
    ...actual,
    adminApi: {
      listAlbumPhotos: vi.fn(),
      listAlbumChildren: vi.fn(),
      listAlbums: vi.fn(),
      listAlbumParentOptions: vi.fn(),
      getAlbum: vi.fn(),
      createAlbum: vi.fn(),
      updateAlbum: vi.fn(),
      uploadPhoto: vi.fn(),
      reorderAlbumPhotos: vi.fn(),
      reprocessPhoto: vi.fn(),
      reprocessAlbum: vi.fn(),
      deletePhoto: vi.fn(),
      bulkDeletePhotos: vi.fn(),
      bulkMovePhotos: vi.fn(),
      deleteAlbum: vi.fn(),
      searchLocations: vi.fn(),
      createLocation: vi.fn(),
      listPeople: vi.fn(),
      addPersonToPhoto: vi.fn(),
      removePersonFromPhoto: vi.fn(),
    },
  }
})

const mockedApi = adminApi as unknown as {
  listAlbumPhotos: ReturnType<typeof vi.fn>
  listAlbumChildren: ReturnType<typeof vi.fn>
  listAlbums: ReturnType<typeof vi.fn>
  listAlbumParentOptions: ReturnType<typeof vi.fn>
  getAlbum: ReturnType<typeof vi.fn>
  createAlbum: ReturnType<typeof vi.fn>
  updateAlbum: ReturnType<typeof vi.fn>
  uploadPhoto: ReturnType<typeof vi.fn>
  reorderAlbumPhotos: ReturnType<typeof vi.fn>
  reprocessPhoto: ReturnType<typeof vi.fn>
  reprocessAlbum: ReturnType<typeof vi.fn>
  deletePhoto: ReturnType<typeof vi.fn>
  bulkDeletePhotos: ReturnType<typeof vi.fn>
  bulkMovePhotos: ReturnType<typeof vi.fn>
  deleteAlbum: ReturnType<typeof vi.fn>
  searchLocations: ReturnType<typeof vi.fn>
  createLocation: ReturnType<typeof vi.fn>
  listPeople: ReturnType<typeof vi.fn>
  addPersonToPhoto: ReturnType<typeof vi.fn>
  removePersonFromPhoto: ReturnType<typeof vi.fn>
}

function paginatedAlbums(data: AdminAlbum[], page = 1, perPage = 24): Paginated<AdminAlbum> {
  return { data, meta: { page, perPage, total: data.length } }
}

function paginatedPhotos(data: AdminPhotoSummary[], page = 1, perPage = 48): Paginated<AdminPhotoSummary> {
  return { data, meta: { page, perPage, total: data.length } }
}

function makeAlbumDetail(overrides: Partial<AdminAlbumDetail> = {}): AdminAlbumDetail {
  return {
    id: 'album-1',
    title: 'Summer 2026',
    slug: 'summer-2026',
    description: null,
    visibility: 'public',
    sortOrder: 1,
    photosPerPage: 48,
    photoSort: 'upload' as const,
    coverPhotoId: null,
    cover: null,
    parentId: null,
    parent: null,
    childCount: 0,
    photoCount: 2,
    takenAt: null,
    takenAtEnd: null,
    location: null,
    reviewedAt: null,
    createdAt: '2026-07-20T00:00:00Z',
    updatedAt: '2026-07-20T00:00:00Z',
    ...overrides,
  }
}

function makeAlbum(overrides: Partial<AdminAlbum> = {}): AdminAlbum {
  return {
    id: 'album-1',
    title: 'Summer 2026',
    slug: 'summer-2026',
    description: null,
    visibility: 'public',
    sortOrder: 1,
    photosPerPage: 48,
    photoSort: 'upload' as const,
    coverPhotoId: null,
    cover: null,
    parentId: null,
    childCount: 0,
    photoCount: 2,
    takenAt: null,
    takenAtEnd: null,
    location: null,
    reviewedAt: null,
    createdAt: '2026-07-20T00:00:00Z',
    updatedAt: '2026-07-20T00:00:00Z',
    ...overrides,
  }
}

function makePhoto(overrides: Partial<AdminPhotoSummary> = {}): AdminPhotoSummary {
  return {
    id: 'photo-1',
    albumId: 'album-1',
    title: 'beach.jpg',
    avifPath: '/media/beach.avif',
    thumbPaths: { sm: '/media/beach-sm.avif' },
    mediaStatus: 'done',
    facesStatus: 'done',
    tagsStatus: 'done',
    processingError: null,
    createdAt: '2026-07-20T00:00:00Z',
    ...overrides,
  }
}

function button(label: string) {
  return [...document.querySelectorAll<HTMLButtonElement>('button')].find(
    (element) => element.textContent?.trim() === label,
  )
}

async function mountView(albumId = 'album-1') {
  document.body.innerHTML = '<div id="admin-portal-root" class="admin-root"></div>'
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/albums/:albumId/photos',
        name: 'admin-album-photos',
        component: AlbumPhotosView,
        props: true,
      },
      { path: '/photos/:id/edit', name: 'admin-photo-edit', component: { template: '<div />' } },
      { path: '/people/:id', name: 'admin-person-edit', component: { template: '<div />' } },
      { path: '/admin', name: 'admin-albums', component: { template: '<div />' } },
    ],
  })
  await router.push({ name: 'admin-album-photos', params: { albumId } })
  await router.isReady()

  const wrapper = mount(AlbumPhotosView, {
    props: { albumId },
    attachTo: document.body,
    global: { plugins: [router] },
  })
  await flushPromises()
  return { wrapper, router }
}

describe('AlbumPhotosView', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    vi.stubGlobal(
      'IntersectionObserver',
      class {
        observe() {}
        unobserve() {}
        disconnect() {}
      },
    )
    mockedApi.getAlbum.mockResolvedValue(makeAlbumDetail())
    mockedApi.listPeople.mockResolvedValue({ data: [], meta: { page: 1, perPage: 20, total: 0 } })
    mockedApi.listAlbumChildren.mockResolvedValue(paginatedAlbums([]))
    mockedApi.listAlbumPhotos.mockResolvedValue(
      paginatedPhotos([
        makePhoto(),
        makePhoto({ id: 'photo-2', title: 'portrait.png', facesStatus: 'detecting' }),
      ]),
    )
    mockedApi.listAlbums.mockResolvedValue(paginatedAlbums([makeAlbum()]))
    mockedApi.listAlbumParentOptions.mockResolvedValue({
      data: [
        { id: 'album-1', title: 'Summer 2026', parentId: null },
        { id: 'album-2', title: 'Other', parentId: null },
      ],
      meta: { page: 1, perPage: 20, total: 2 },
    })
    mockedApi.createAlbum.mockResolvedValue(
      makeAlbum({
        id: 'album-child',
        title: 'Child',
        slug: 'child',
        visibility: 'private',
        sortOrder: 0,
        parentId: 'album-1',
        photoCount: 0,
      }),
    )
    mockedApi.deletePhoto.mockResolvedValue(undefined)
    mockedApi.bulkDeletePhotos.mockResolvedValue(undefined)
    mockedApi.bulkMovePhotos.mockResolvedValue(undefined)
    mockedApi.deleteAlbum.mockResolvedValue(undefined)
    mockedApi.reorderAlbumPhotos.mockResolvedValue([])
    mockedApi.updateAlbum.mockImplementation(async (_id: string, payload: { coverPhotoId?: string | null }) =>
      makeAlbum({
        coverPhotoId: payload.coverPhotoId ?? null,
        cover:
          payload.coverPhotoId != null
            ? {
                id: payload.coverPhotoId,
                avifPath: '/media/cover.avif',
                thumbPaths: { sm: '/media/cover-sm.avif' },
                originalPath: null,
              }
            : null,
      }),
    )
  })

  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('renders the upload card, toolbar, photo rows, and status badges', async () => {
    const { wrapper } = await mountView()

    expect(mockedApi.listAlbums).not.toHaveBeenCalled()
    expect(mockedApi.getAlbum).toHaveBeenCalledWith('album-1')
    expect(mockedApi.listAlbumChildren).toHaveBeenCalledWith('album-1', { page: 1, perPage: 24 })
    expect(mockedApi.listAlbumPhotos).toHaveBeenCalledWith('album-1', { page: 1, perPage: 48 })
    expect(wrapper.find('[data-slot="card"]').exists()).toBe(true)
    expect(wrapper.findAll('[data-testid="photo-row"]')).toHaveLength(2)
    expect(wrapper.findAll('[data-slot="checkbox"]')).toHaveLength(3)
    expect(wrapper.findAll('[data-slot="badge"]').map((badge) => badge.text())).toEqual([
      'Mídia concluída',
      'Rostos concluídos',
      'Tags concluídas',
      'Mídia concluída',
      'Detectando rostos',
      'Tags concluídas',
    ])
    expect(wrapper.text()).toContain('beach.jpg')
    expect(wrapper.text()).toContain('portrait.png')

    wrapper.unmount()
  })

  it('supports cancelling and confirming bulk deletion', async () => {
    const { wrapper } = await mountView()
    const checkboxes = wrapper.findAll('[data-slot="checkbox"]')

    await checkboxes[1]!.trigger('click')
    await checkboxes[2]!.trigger('click')
    await flushPromises()
    await button('Excluir selecionadas (2)')!.click()
    await flushPromises()

    expect(document.querySelector('[data-slot="dialog-content"]')?.textContent).toContain('2 fotos selecionadas')
    await button('Cancelar')!.click()
    await flushPromises()
    expect(mockedApi.bulkDeletePhotos).not.toHaveBeenCalled()

    await button('Excluir selecionadas (2)')!.click()
    await flushPromises()
    await button('Excluir fotos')!.click()
    await flushPromises()

    expect(mockedApi.bulkDeletePhotos).toHaveBeenCalledWith(['photo-1', 'photo-2'])
    expect(wrapper.findAll('[data-testid="photo-row"]')).toHaveLength(0)

    wrapper.unmount()
  })

  it('moves selected photos to another album and clears cover if it left', async () => {
    mockedApi.getAlbum.mockResolvedValue(makeAlbumDetail({ coverPhotoId: 'photo-1' }))
    const { wrapper } = await mountView()
    const checkboxes = wrapper.findAll('[data-slot="checkbox"]')

    await checkboxes[1]!.trigger('click')
    await checkboxes[2]!.trigger('click')
    await flushPromises()
    await button('Mover selecionadas (2)')!.click()
    await flushPromises()

    const input = document.querySelector('[data-testid="photo-move-search"]') as HTMLInputElement
    input.dispatchEvent(new Event('focus', { bubbles: true }))
    await flushPromises()

    const suggestion = [...document.querySelectorAll<HTMLButtonElement>('[data-testid="photo-move-suggestion"]')].find(
      (el) => el.textContent?.trim() === 'Other',
    )
    suggestion!.click()
    await flushPromises()
    ;(document.querySelector('[data-testid="photo-move-confirm"]') as HTMLButtonElement).click()
    await flushPromises()

    expect(mockedApi.bulkMovePhotos).toHaveBeenCalledWith(['photo-1', 'photo-2'], 'album-2')
    expect(wrapper.findAll('[data-testid="photo-row"]')).toHaveLength(0)
    expect(wrapper.find('[data-testid="clear-cover"]').exists()).toBe(false)

    wrapper.unmount()
  })

  it('reprocesses the whole album with the selected scope', async () => {
    mockedApi.reprocessAlbum.mockResolvedValue([
      makePhoto({ facesStatus: 'detecting', tagsStatus: 'detecting' }),
      makePhoto({ id: 'photo-2', title: 'portrait.png', facesStatus: 'detecting', tagsStatus: 'detecting' }),
    ])
    const { wrapper } = await mountView()

    await wrapper.find('[data-testid="reprocess-album"]').trigger('click')
    await flushPromises()

    expect(mockedApi.reprocessAlbum).toHaveBeenCalledWith('album-1', 'all')
    expect(wrapper.findAll('[data-testid="status-faces"]').map((badge) => badge.text())).toEqual([
      'Detectando rostos',
      'Detectando rostos',
    ])
    expect(wrapper.findAll('[data-testid="status-tags"]').map((badge) => badge.text())).toEqual([
      'Sugerindo tags',
      'Sugerindo tags',
    ])

    wrapper.unmount()
  })

  it('sets and clears the album cover from the photo grid', async () => {
    const { wrapper } = await mountView()

    const setCoverButtons = wrapper.findAll('[data-testid="set-cover"]')
    expect(setCoverButtons).toHaveLength(2)
    expect(wrapper.find('[data-testid="cover-badge"]').exists()).toBe(false)

    await setCoverButtons[0]!.trigger('click')
    await flushPromises()

    expect(mockedApi.updateAlbum).toHaveBeenCalledWith('album-1', { coverPhotoId: 'photo-1' })
    expect(wrapper.find('[data-testid="cover-badge"]').text()).toBe('Capa')
    expect(wrapper.findAll('[data-testid="set-cover"]')).toHaveLength(1)

    await wrapper.find('[data-testid="clear-cover"]').trigger('click')
    await flushPromises()

    expect(mockedApi.updateAlbum).toHaveBeenCalledWith('album-1', { coverPhotoId: null })
    expect(wrapper.find('[data-testid="cover-badge"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid="set-cover"]')).toHaveLength(2)

    wrapper.unmount()
  })

  it('reloads when navigating to a different album id', async () => {
    const childAlbum = makeAlbum({
      id: 'album-child',
      title: 'San Diego',
      slug: 'usa-sandiego',
      parentId: 'album-1',
      photoCount: 1,
    })
    mockedApi.getAlbum
      .mockResolvedValueOnce(
        makeAlbumDetail({
          title: 'Trips',
          slug: 'trips',
          childCount: 1,
          photoCount: 0,
        }),
      )
      .mockResolvedValueOnce(
        makeAlbumDetail({
          id: 'album-child',
          title: 'San Diego',
          slug: 'usa-sandiego',
          parentId: 'album-1',
          parent: { id: 'album-1', title: 'Trips' },
          childCount: 0,
          photoCount: 1,
        }),
      )
    mockedApi.listAlbumChildren
      .mockResolvedValueOnce(paginatedAlbums([childAlbum]))
      .mockResolvedValueOnce(paginatedAlbums([]))
    mockedApi.listAlbumPhotos
      .mockResolvedValueOnce(paginatedPhotos([]))
      .mockResolvedValueOnce(
        paginatedPhotos([makePhoto({ id: 'photo-child', albumId: 'album-child', title: 'harbor.jpg' })]),
      )

    const { wrapper, router } = await mountView()
    expect(wrapper.text()).toContain('Trips')
    expect(mockedApi.getAlbum).toHaveBeenCalledWith('album-1')
    expect(mockedApi.listAlbumChildren).toHaveBeenCalledWith('album-1', { page: 1, perPage: 24 })
    expect(mockedApi.listAlbumPhotos).toHaveBeenCalledWith('album-1', { page: 1, perPage: 48 })

    await router.push({ name: 'admin-album-photos', params: { albumId: 'album-child' } })
    await wrapper.setProps({ albumId: 'album-child' })
    await flushPromises()

    expect(mockedApi.getAlbum).toHaveBeenCalledWith('album-child')
    expect(mockedApi.listAlbumChildren).toHaveBeenCalledWith('album-child', { page: 1, perPage: 24 })
    expect(mockedApi.listAlbumPhotos).toHaveBeenCalledWith('album-child', { page: 1, perPage: 48 })
    expect(wrapper.text()).toContain('San Diego')
    expect(wrapper.text()).toContain('harbor.jpg')
    expect(wrapper.text()).not.toContain('Trips')

    wrapper.unmount()
  })

  it('lists sub-albums before photos and can use a child cover', async () => {
    mockedApi.getAlbum.mockResolvedValue(
      makeAlbumDetail({
        title: 'Trips',
        slug: 'trips',
        childCount: 1,
        photoCount: 0,
      }),
    )
    mockedApi.listAlbumChildren.mockResolvedValue(
      paginatedAlbums([
        makeAlbum({
          id: 'album-child',
          title: 'San Diego',
          slug: 'usa-sandiego',
          coverPhotoId: 'photo-child-cover',
          cover: {
            id: 'photo-child-cover',
            avifPath: '/media/child.avif',
            thumbPaths: { sm: '/media/child-sm.avif' },
            originalPath: null,
          },
          parentId: 'album-1',
          photoCount: 4,
        }),
      ]),
    )
    mockedApi.listAlbumPhotos.mockResolvedValue(paginatedPhotos([]))

    const { wrapper } = await mountView()

    expect(wrapper.findAll('[data-testid="subalbum-tile"]')).toHaveLength(1)
    expect(wrapper.text()).toContain('San Diego')
    expect(wrapper.text()).toContain('Nenhuma foto neste álbum ainda — abra um subálbum acima')

    await wrapper.find('[data-testid="use-child-cover"]').trigger('click')
    await flushPromises()

    expect(mockedApi.updateAlbum).toHaveBeenCalledWith('album-1', {
      coverPhotoId: 'photo-child-cover',
    })

    wrapper.unmount()
  })

  it('creates a sub-album under the current album', async () => {
    const childAlbum = makeAlbum({
      id: 'album-child',
      title: 'Beach day',
      slug: 'beach-day',
      visibility: 'private',
      sortOrder: 0,
      parentId: 'album-1',
      photoCount: 0,
    })
    mockedApi.listAlbumPhotos.mockResolvedValue(paginatedPhotos([]))
    mockedApi.getAlbum
      .mockResolvedValueOnce(makeAlbumDetail({ photoCount: 0 }))
      .mockResolvedValueOnce(makeAlbumDetail({ childCount: 1, photoCount: 0 }))
    mockedApi.listAlbumChildren
      .mockResolvedValueOnce(paginatedAlbums([]))
      .mockResolvedValueOnce(paginatedAlbums([childAlbum]))

    const { wrapper } = await mountView()

    expect(wrapper.text()).toContain('Nenhum subálbum ainda')
    expect(mockedApi.listAlbums).not.toHaveBeenCalled()

    await wrapper.find('[data-testid="new-subalbum"]').trigger('click')
    await flushPromises()

    expect(mockedApi.listAlbums).not.toHaveBeenCalled()
    const dialog = document.querySelector('[data-slot="dialog-content"]')
    expect(dialog?.textContent).toContain('Novo álbum')
    expect(dialog?.querySelector('#album-parent')).toBeNull()

    const title = dialog!.querySelector<HTMLInputElement>('#album-title')!
    const slug = dialog!.querySelector<HTMLInputElement>('#album-slug')!
    title.value = 'Beach day'
    title.dispatchEvent(new Event('input', { bubbles: true }))
    slug.value = 'beach-day'
    slug.dispatchEvent(new Event('input', { bubbles: true }))
    await flushPromises()

    await button('Salvar')!.click()
    await flushPromises()

    expect(mockedApi.createAlbum).toHaveBeenCalledWith(
      expect.objectContaining({
        title: 'Beach day',
        slug: 'beach-day',
        parentId: 'album-1',
      }),
    )
    expect(mockedApi.createAlbum.mock.calls[0][0]).not.toHaveProperty('coverPhotoId')
    expect(mockedApi.getAlbum).toHaveBeenCalledTimes(2)
    expect(mockedApi.listAlbumChildren).toHaveBeenCalledTimes(2)
    expect(mockedApi.listAlbumPhotos).toHaveBeenCalledTimes(2)
    expect(wrapper.findAll('[data-testid="subalbum-tile"]')).toHaveLength(1)
    expect(wrapper.text()).toContain('Beach day')

    wrapper.unmount()
  })

  it('edits current album metadata without a cover photo picker', async () => {
    const { wrapper } = await mountView()

    expect(mockedApi.listAlbums).not.toHaveBeenCalled()

    await button('Editar álbum')!.click()
    await flushPromises()

    expect(mockedApi.getAlbum).toHaveBeenCalledWith('album-1')
    expect(document.querySelector('#album-parent-search')).not.toBeNull()

    await button('Salvar')!.click()
    await flushPromises()

    expect(mockedApi.updateAlbum).toHaveBeenCalledWith(
      'album-1',
      expect.objectContaining({ title: 'Summer 2026', parentId: null, photoSort: 'upload' }),
    )
    expect(mockedApi.updateAlbum.mock.calls.at(-1)?.[1]).not.toHaveProperty('coverPhotoId')

    wrapper.unmount()
  })

  it('moves a sub-album to another parent from the edit dialog', async () => {
    const childAlbum = makeAlbum({
      id: 'album-child',
      title: 'Beach day',
      slug: 'beach-day',
      parentId: 'album-1',
      photoCount: 0,
    })
    mockedApi.listAlbumChildren.mockResolvedValue(paginatedAlbums([childAlbum]))
    mockedApi.getAlbum.mockImplementation(async (id: string) => {
      if (id === 'album-child') {
        return makeAlbumDetail({
          id: 'album-child',
          title: 'Beach day',
          slug: 'beach-day',
          parentId: 'album-1',
          parent: { id: 'album-1', title: 'Summer 2026' },
          photoCount: 0,
        })
      }
      return makeAlbumDetail()
    })
    mockedApi.listAlbumParentOptions.mockResolvedValue({
      data: [
        { id: 'album-1', title: 'Summer 2026', parentId: null },
        { id: 'album-2', title: 'Other', parentId: null },
      ],
      meta: { page: 1, perPage: 20, total: 2 },
    })

    const { wrapper } = await mountView()
    await wrapper.find('[data-testid="edit-subalbum"]').trigger('click')
    await flushPromises()

    expect(mockedApi.getAlbum).toHaveBeenCalledWith('album-child')
    expect(document.querySelector('#album-parent-search')).not.toBeNull()

    await button('Salvar')!.click()
    await flushPromises()

    expect(mockedApi.updateAlbum).toHaveBeenCalledWith(
      'album-child',
      expect.objectContaining({ parentId: 'album-1' }),
    )

    wrapper.unmount()
  })

  it('deletes the current album only after confirming and navigates to albums list', async () => {
    const { wrapper, router } = await mountView()
    const pushSpy = vi.spyOn(router, 'push')

    wrapper.find('[data-testid="delete-album"]').trigger('click')
    await flushPromises()
    expect(document.querySelector('[data-slot="dialog-content"]')?.textContent).toContain('Summer 2026')
    expect(mockedApi.deleteAlbum).not.toHaveBeenCalled()

    const confirm = [...document.querySelectorAll<HTMLButtonElement>('button')].find(
      (element) =>
        element.textContent?.trim() === 'Excluir álbum' &&
        element.closest('[data-slot="dialog-content"]') !== null,
    )
    await confirm!.click()
    await flushPromises()

    expect(mockedApi.deleteAlbum).toHaveBeenCalledWith('album-1')
    expect(pushSpy).toHaveBeenCalledWith({ name: 'admin-albums' })

    wrapper.unmount()
  })

  it('enters reorder mode and saves the new photo order', async () => {
    const photos = [
      makePhoto({ id: 'photo-1', title: 'A', sortOrder: 0 }),
      makePhoto({ id: 'photo-2', title: 'B', sortOrder: 1 }),
    ]
    mockedApi.listAlbumPhotos.mockResolvedValue(paginatedPhotos(photos))
    mockedApi.reorderAlbumPhotos.mockResolvedValue([
      makePhoto({ id: 'photo-2', title: 'B', sortOrder: 0 }),
      makePhoto({ id: 'photo-1', title: 'A', sortOrder: 1 }),
    ])
    const { wrapper } = await mountView()

    await wrapper.find('[data-testid="reorder-start"]').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="reorder-save"]').exists()).toBe(true)
    expect(wrapper.findAll('[data-testid="photo-row"]')).toHaveLength(2)

    const rows = wrapper.findAll('[data-testid="photo-row"]')
    await rows[0]!.trigger('dragstart', {
      dataTransfer: { setData: vi.fn(), effectAllowed: 'move' },
    })
    await rows[1]!.trigger('dragover', {
      dataTransfer: { dropEffect: 'move' },
      preventDefault: vi.fn(),
    })
    await rows[1]!.trigger('drop', {
      dataTransfer: { getData: () => '0' },
      preventDefault: vi.fn(),
    })
    await flushPromises()

    await wrapper.find('[data-testid="reorder-save"]').trigger('click')
    await flushPromises()

    expect(mockedApi.reorderAlbumPhotos).toHaveBeenCalledWith('album-1', ['photo-2', 'photo-1'])
    expect(wrapper.find('[data-testid="reorder-start"]').exists()).toBe(true)

    wrapper.unmount()
  })

  it('enters review mode with large photos and people editors', async () => {
    mockedApi.listAlbumPhotos.mockImplementation(
      async (_id: string, params?: { include?: string; page?: number }) => {
        if (params?.include === 'people') {
          return paginatedPhotos(
            [
              makePhoto({ id: 'photo-1', people: [{ id: 'p1', name: 'Ana', avatarCropPath: null }] }),
              makePhoto({ id: 'photo-2', people: [] }),
            ],
            params.page ?? 1,
            12,
          )
        }
        return paginatedPhotos([makePhoto(), makePhoto({ id: 'photo-2' })])
      },
    )
    const { wrapper } = await mountView()

    await wrapper.find('[data-testid="review-mode-toggle"]').trigger('click')
    await flushPromises()

    expect(mockedApi.listAlbumPhotos).toHaveBeenCalledWith('album-1', {
      page: 1,
      perPage: 12,
      include: 'people',
    })
    expect(wrapper.find('[data-testid="review-mode-stack"]').exists()).toBe(true)
    expect(wrapper.findAll('[data-testid="review-photo-block"]')).toHaveLength(2)
    expect(wrapper.find('[data-testid="photos-grid"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid="photo-person-row"]').length).toBeGreaterThan(0)

    wrapper.unmount()
  })

  it('marks and unmarks album as reviewed', async () => {
    mockedApi.updateAlbum.mockResolvedValueOnce(
      makeAlbumDetail({ reviewedAt: '2026-09-06T12:00:00Z' }),
    )
    mockedApi.updateAlbum.mockResolvedValueOnce(makeAlbumDetail({ reviewedAt: null }))
    const { wrapper } = await mountView()

    expect(wrapper.find('[data-testid="album-reviewed-badge"]').exists()).toBe(false)

    await wrapper.find('[data-testid="toggle-album-reviewed"]').trigger('click')
    await flushPromises()

    expect(mockedApi.updateAlbum).toHaveBeenCalledWith('album-1', { reviewed: true })
    expect(wrapper.find('[data-testid="album-reviewed-badge"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="toggle-album-reviewed"]').text()).toContain('Desmarcar')

    await wrapper.find('[data-testid="toggle-album-reviewed"]').trigger('click')
    await flushPromises()

    expect(mockedApi.updateAlbum).toHaveBeenCalledWith('album-1', { reviewed: false })
    expect(wrapper.find('[data-testid="album-reviewed-badge"]').exists()).toBe(false)

    wrapper.unmount()
  })
})
