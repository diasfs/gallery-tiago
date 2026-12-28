import { describe, expect, it } from 'vitest'
import { CRAWLER_USER_AGENT, SHARE_PREVIEW_PATH } from './share-preview-proxy'

describe('share-preview-proxy', () => {
  it('matches legacy and root public album/photo paths', () => {
    expect(SHARE_PREVIEW_PATH.test('/albums/summer')).toBe(true)
    expect(SHARE_PREVIEW_PATH.test('/photos/550e8400-e29b-41d4-a716-446655440000')).toBe(true)
    expect(SHARE_PREVIEW_PATH.test('/summer')).toBe(true)
    expect(SHARE_PREVIEW_PATH.test('/summer/DSC_0001.jpg')).toBe(true)
  })

  it('does not match admin, api, robots.txt, or sitemap.xml', () => {
    expect(SHARE_PREVIEW_PATH.test('/admin/login')).toBe(false)
    expect(SHARE_PREVIEW_PATH.test('/api/albums/summer')).toBe(false)
    expect(SHARE_PREVIEW_PATH.test('/robots.txt')).toBe(false)
    expect(SHARE_PREVIEW_PATH.test('/sitemap.xml')).toBe(false)
    expect(SHARE_PREVIEW_PATH.test('/sitemap-pages.xml')).toBe(false)
    expect(SHARE_PREVIEW_PATH.test('/sitemap-photos.xml')).toBe(false)
  })

  it('treats social apps as crawlers and leaves Googlebot on the SPA', () => {
    expect(CRAWLER_USER_AGENT.test('facebookexternalhit/1.1')).toBe(true)
    expect(CRAWLER_USER_AGENT.test('Mozilla/5.0 (compatible; Googlebot/2.1)')).toBe(false)
    expect(CRAWLER_USER_AGENT.test('Mozilla/5.0 (compatible; bingbot/2.0)')).toBe(false)
  })
})
