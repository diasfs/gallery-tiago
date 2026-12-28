<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api/client'
import type { AlbumSummary, PhotoSummary } from '../api/types'
import AlbumGrid from '../components/AlbumGrid.vue'
import PaginationBar from '../components/PaginationBar.vue'
import PhotoGrid from '../components/PhotoGrid.vue'
import PublicSearchBar, { type PublicSearchBarState } from '../components/PublicSearchBar.vue'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import {
  SEARCH_PER_PAGE_OPTIONS,
  hasSearchCriteria,
  resolveSearchPillLabels,
  searchParamsFromState,
  searchPerPageFromQuery,
  searchRouteQuery,
  searchStateFromQuery,
} from '../lib/publicSearch'
import { SEARCH_NAV_QUERY, clearPhotoNav, writeSearchPage } from '../lib/photoNavContext'
import { usePageMeta } from '../composables/usePageMeta'

usePageMeta({
  title: 'Busca · Gallery',
  description: 'Busca de álbuns e fotos',
  robots: 'noindex,follow',
})

const route = useRoute()
const router = useRouter()

const bar = ref<PublicSearchBarState>(searchStateFromQuery(route.query))
const albums = ref<AlbumSummary[]>([])
const photos = ref<PhotoSummary[]>([])
const albumTotal = ref(0)
const photoTotal = ref(0)
const loading = ref(false)
const error = ref<string | null>(null)
const idle = ref(true)

const albumPage = computed(() => {
  const raw = Number(route.query.albumPage ?? 1)
  return Number.isFinite(raw) && raw >= 1 ? Math.floor(raw) : 1
})

const photoPage = computed(() => {
  const raw = Number(route.query.photoPage ?? 1)
  return Number.isFinite(raw) && raw >= 1 ? Math.floor(raw) : 1
})

const perPage = computed(() => searchPerPageFromQuery(route.query))

const showAlbums = computed(() => bar.value.scope === 'albums' || bar.value.scope === 'both')
const showPhotos = computed(() => bar.value.scope === 'photos' || bar.value.scope === 'both')

async function loadFromRoute() {
  const next = searchStateFromQuery(route.query)
  bar.value = await resolveSearchPillLabels(next)

  if (!hasSearchCriteria(bar.value)) {
    idle.value = true
    loading.value = false
    error.value = null
    albums.value = []
    photos.value = []
    albumTotal.value = 0
    photoTotal.value = 0
    clearPhotoNav()
    return
  }

  idle.value = false
  loading.value = true
  error.value = null
  try {
    const result = await api.search(
      searchParamsFromState(bar.value, {
        albumPage: albumPage.value,
        photoPage: photoPage.value,
        perPage: perPage.value,
      }),
    )
    albums.value = result.data.albums
    photos.value = result.data.photos
    albumTotal.value = result.meta.albums.total
    photoTotal.value = result.meta.photos.total
    if (result.data.photos.length > 0) {
      writeSearchPage(
        searchParamsFromState(bar.value, { photoPage: photoPage.value }),
        photoPage.value,
        result.data.photos,
        result.meta.photos.total,
        result.meta.photos.perPage,
      )
    } else {
      clearPhotoNav()
    }
  } catch {
    error.value = 'Não foi possível realizar a busca. Tente novamente.'
    albums.value = []
    photos.value = []
    albumTotal.value = 0
    photoTotal.value = 0
    clearPhotoNav()
  } finally {
    loading.value = false
  }
}

function onSubmit(state: PublicSearchBarState) {
  bar.value = state
  void router.push({ name: 'search', query: searchRouteQuery(state, { perPage: perPage.value }) })
}

function setAlbumPage(page: number) {
  void router.push({
    name: 'search',
    query: searchRouteQuery(bar.value, { albumPage: page, photoPage: photoPage.value, perPage: perPage.value }),
  })
}

function setPhotoPage(page: number) {
  void router.push({
    name: 'search',
    query: searchRouteQuery(bar.value, { albumPage: albumPage.value, photoPage: page, perPage: perPage.value }),
  })
}

function setPerPage(value: unknown) {
  void router.push({ name: 'search', query: searchRouteQuery(bar.value, { perPage: Number(value) }) })
}

watch(
  () => route.query,
  () => {
    void loadFromRoute()
  },
  { immediate: true },
)
</script>

<template>
  <section class="search-page">
    <h1>Busca</h1>
    <PublicSearchBar v-model="bar" data-testid="search-page-bar" @submit="onSubmit" />

    <div v-if="!idle" class="search-page__per-page">
      <span id="search-per-page-label">Resultados por página</span>
      <Select :model-value="String(perPage)" @update:model-value="setPerPage">
        <SelectTrigger size="sm" class="w-24" aria-labelledby="search-per-page-label" data-testid="search-per-page">
          <SelectValue>{{ perPage }}</SelectValue>
        </SelectTrigger>
        <SelectContent>
          <SelectItem v-for="option in SEARCH_PER_PAGE_OPTIONS" :key="option" :value="String(option)">
            {{ option }}
          </SelectItem>
        </SelectContent>
      </Select>
    </div>

    <p v-if="idle" class="search-page__hint" data-testid="search-idle">
      Digite uma consulta, pessoas, tags ou uma data para encontrar fotos e álbuns públicos.
    </p>
    <p v-else-if="loading" data-testid="search-loading">Buscando…</p>
    <p v-else-if="error" class="error" data-testid="search-error">{{ error }}</p>
    <template v-else>
      <section v-if="showAlbums" class="search-page__section" data-testid="search-albums">
        <h2>Álbuns <span class="search-page__count">({{ albumTotal }})</span></h2>
        <p v-if="albums.length === 0" class="search-page__empty">Nenhum álbum encontrado.</p>
        <template v-else>
          <AlbumGrid :albums="albums" />
          <PaginationBar
            class="pager"
            :page="albumPage"
            :total="albumTotal"
            :per-page="perPage"
            @update:page="setAlbumPage"
          />
        </template>
      </section>

      <section v-if="showPhotos" class="search-page__section" data-testid="search-photos">
        <h2>Fotos <span class="search-page__count">({{ photoTotal }})</span></h2>
        <p v-if="photos.length === 0" class="search-page__empty">Nenhuma foto encontrada.</p>
        <template v-else>
          <PhotoGrid :photos="photos" :link-query="SEARCH_NAV_QUERY" />
          <PaginationBar
            class="pager"
            :page="photoPage"
            :total="photoTotal"
            :per-page="perPage"
            @update:page="setPhotoPage"
          />
        </template>
      </section>
    </template>
  </section>
</template>

<style scoped>
.search-page {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
}

.search-page__hint,
.search-page__empty,
.search-page__count {
  color: var(--muted, #888);
}

.search-page__per-page {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 0.5rem;
  color: var(--muted, #888);
  font-size: 0.875rem;
}

.search-page__section {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  margin-top: 0.5rem;
}

.search-page__section h2 {
  margin: 0;
  font-size: 1.15rem;
}

.pager {
  margin-top: 0.5rem;
}

.error {
  color: #f87171;
}
</style>
