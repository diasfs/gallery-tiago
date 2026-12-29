import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { RouteLocationNormalized } from 'vue-router'
import router from './index'

function loc(path: string, query: Record<string, string> = {}): RouteLocationNormalized {
  return { path, query, fullPath: path, hash: '', matched: [], meta: {}, name: undefined, params: {}, redirectedFrom: undefined } as RouteLocationNormalized
}

describe('public router', () => {
  it('prefers fixed routes and photo paths over root album slug', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/search', name: 'search', component: { template: '<div />' } },
        {
          path: '/:albumSlug/:filename(.*\\.[a-zA-Z0-9]{2,5})',
          name: 'photo',
          component: { template: '<div />' },
        },
        {
          path: '/albums/:slug',
          redirect: (to) => ({ name: 'album', params: { slug: String(to.params.slug) } }),
        },
        { path: '/:slug', name: 'album', component: { template: '<div />' } },
      ],
    })

    await router.push('/search')
    expect(router.currentRoute.value.name).toBe('search')

    await router.push('/summer/beach.jpg')
    expect(router.currentRoute.value.name).toBe('photo')
    expect(router.currentRoute.value.params).toMatchObject({
      albumSlug: 'summer',
      filename: 'beach.jpg',
    })

    await router.push('/summer')
    expect(router.currentRoute.value.name).toBe('album')
    expect(router.currentRoute.value.params.slug).toBe('summer')

    await router.push('/albums/summer')
    expect(router.currentRoute.value.name).toBe('album')
    expect(router.currentRoute.value.params.slug).toBe('summer')
  })
})

describe('public scroll', () => {
  it('returns to the top when the public page changes', () => {
    const behavior = router.options.scrollBehavior
    expect(behavior).toBeTypeOf('function')
    expect(
      behavior!(loc('/guarapari2026', { photosPage: '2' }), loc('/guarapari2026'), null),
    ).toEqual({ top: 0 })
    expect(behavior!(loc('/popular'), loc('/'), null)).toEqual({ top: 0 })
  })

  it('restores the saved position on back and forward', () => {
    const behavior = router.options.scrollBehavior
    expect(behavior!(loc('/guarapari2026'), loc('/guarapari2026', { photosPage: '2' }), { top: 1146, left: 0 })).toEqual({
      top: 1146,
      left: 0,
    })
  })
})
