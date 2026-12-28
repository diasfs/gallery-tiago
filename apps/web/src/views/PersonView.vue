<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { api } from '../api/client'
import type { PersonSummary, PhotoSummary } from '../api/types'
import PersonAdminPanel from '../components/PersonAdminPanel.vue'
import PhotoGrid from '../components/PhotoGrid.vue'
import PaginationBar from '../components/PaginationBar.vue'
import { useAdminSession } from '../composables/useAdminSession'
import {
  SEARCH_DEFAULT_PER_PAGE,
  SEARCH_PER_PAGE_OPTIONS,
  searchPerPageFromQuery,
} from '../lib/publicSearch'
import { usePageMeta } from '../composables/usePageMeta'

const props = defineProps<{ id: string }>()
const route = useRoute()
const router = useRouter()
const { isAdmin } = useAdminSession()

const person = ref<PersonSummary | null>(null)
const photos = ref<PhotoSummary[]>([])
const total = ref(0)
const perPage = computed(() => searchPerPageFromQuery(route.query))
const loading = ref(true)
const notFound = ref(false)

usePageMeta(
  computed(() => {
    if (notFound.value) {
      return { title: 'Pessoa não encontrada', robots: 'noindex,nofollow' }
    }
    if (!person.value?.name) return null
    return {
      title: `${person.value.name} · Gallery`,
      description: `Fotos de ${person.value.name}`,
    }
  }),
)

const page = computed(() => {
  const raw = Number(route.query.page ?? 1)
  return Number.isFinite(raw) && raw >= 1 ? Math.floor(raw) : 1
})

function personQuery(overrides: { page?: number; perPage?: number } = {}) {
  const nextPage = overrides.page ?? page.value
  const nextPerPage = overrides.perPage ?? perPage.value
  const query: Record<string, string> = {}
  if (nextPage > 1) query.page = String(nextPage)
  if (nextPerPage !== SEARCH_DEFAULT_PER_PAGE) query.perPage = String(nextPerPage)
  return query
}

async function load() {
  loading.value = true
  notFound.value = false
  person.value = null
  photos.value = []
  try {
    const [personResult, photosResult] = await Promise.all([
      api.getPerson(props.id),
      api.getPersonPhotos(props.id, { page: page.value, perPage: perPage.value }),
    ])
    person.value = personResult
    photos.value = photosResult.data
    total.value = photosResult.meta.total
  } catch {
    notFound.value = true
  } finally {
    loading.value = false
  }
}

watch(
  () => [props.id, page.value, perPage.value] as const,
  () => {
    void load()
  },
  { immediate: true },
)

function setPage(next: number) {
  router.push({
    name: 'person',
    params: { id: props.id },
    query: personQuery({ page: next }),
  })
}

function setPerPage(value: unknown) {
  router.push({
    name: 'person',
    params: { id: props.id },
    query: personQuery({ perPage: Number(value), page: 1 }),
  })
}

function onNamed(payload: { id: string; name: string | null }) {
  if (!person.value || person.value.id !== payload.id) return
  person.value = { ...person.value, name: payload.name }
}

async function onMerged(payload: { survivorId: string }) {
  if (payload.survivorId !== props.id) {
    await router.push({ name: 'person', params: { id: payload.survivorId } })
    return
  }
  await load()
}
</script>

<template>
  <section>
    <p v-if="loading">Carregando…</p>
    <p v-else-if="notFound">Pessoa não encontrada.</p>
    <template v-else-if="person">
      <h1>{{ person.name ?? 'Pessoa sem nome' }}</h1>

      <PersonAdminPanel
        v-if="isAdmin"
        :person-id="person.id"
        @named="onNamed"
        @merged="onMerged"
      />

      <div class="person-page__per-page">
        <span id="person-per-page-label">Resultados por página</span>
        <Select :model-value="String(perPage)" @update:model-value="setPerPage">
          <SelectTrigger
            size="sm"
            class="w-24"
            aria-labelledby="person-per-page-label"
            data-testid="person-per-page"
          >
            <SelectValue>{{ perPage }}</SelectValue>
          </SelectTrigger>
          <SelectContent>
            <SelectItem v-for="option in SEARCH_PER_PAGE_OPTIONS" :key="option" :value="String(option)">
              {{ option }}
            </SelectItem>
          </SelectContent>
        </Select>
      </div>

      <PhotoGrid :photos="photos" />
      <PaginationBar class="pager" :page="page" :total="total" :per-page="perPage" @update:page="setPage" />
    </template>
  </section>
</template>

<style scoped>
.person-page__per-page {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.75rem;
  margin: 1rem 0;
  font-size: 0.875rem;
  color: var(--muted);
}

.pager {
  margin-top: 1.5rem;
}
</style>