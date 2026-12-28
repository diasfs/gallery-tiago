import { afterEach, describe, expect, it } from 'vitest'
import { applyPageMeta } from './usePageMeta'

describe('usePageMeta', () => {
  afterEach(() => {
    applyPageMeta(null)
    document.head.querySelectorAll('meta[name="description"]').forEach((node) => node.remove())
  })

  it('sets document title and Open Graph tags', () => {
    applyPageMeta({
      title: 'Beach · Gallery',
      description: 'Summer album',
      image: 'http://localhost:5173/media/thumb.avif',
    })

    expect(document.title).toBe('Beach · Gallery')
    expect(document.querySelector('meta[property="og:title"]')?.getAttribute('content')).toBe(
      'Beach · Gallery',
    )
    expect(document.querySelector('meta[property="og:description"]')?.getAttribute('content')).toBe(
      'Summer album',
    )
    expect(document.querySelector('meta[property="og:image"]')?.getAttribute('content')).toBe(
      'http://localhost:5173/media/thumb.avif',
    )
  })

  it('resets managed tags on clear', () => {
    applyPageMeta({ title: 'Temp · Gallery' })
    applyPageMeta(null)

    expect(document.title).toBe('Galeria de fotos')
    expect(document.querySelector('meta[property="og:title"]')).toBeNull()
  })

  it('sets robots noindex when requested', () => {
    applyPageMeta({ title: 'Quiet', robots: 'noindex,nofollow' })

    expect(document.querySelector('meta[name="robots"]')?.getAttribute('content')).toBe(
      'noindex,nofollow',
    )
  })

  it('updates an existing description tag instead of duplicating it', () => {
    const existing = document.createElement('meta')
    existing.setAttribute('name', 'description')
    existing.setAttribute('content', 'Galeria de fotos')
    document.head.appendChild(existing)

    applyPageMeta({ title: 'Home', description: 'Álbuns de fotos' })

    const tags = document.querySelectorAll('meta[name="description"]')
    expect(tags).toHaveLength(1)
    expect(tags[0]?.getAttribute('content')).toBe('Álbuns de fotos')
  })
})
