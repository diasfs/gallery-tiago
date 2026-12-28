<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter, type RouteLocationRaw } from 'vue-router'
import {
  absoluteMediaUrl,
  adminApi,
  api,
  mediaUrl,
  PHOTO_DETAIL_SIZES,
  photoDisplayUrl,
  photoJpegDownloadUrl,
  photoSrcSet,
} from '../api/client'
import type { PersonSummary, PhotoDetail, PhotoSummary } from '../api/types'
import FaceReassignDialog from '../components/admin/FaceReassignDialog.vue'
import Breadcrumb from '../components/Breadcrumb.vue'
import PhotoGrid from '../components/PhotoGrid.vue'
import PhotoPersonDeleteDialog from '../components/PhotoPersonDeleteDialog.vue'
import PhotoPersonEditDialog from '../components/PhotoPersonEditDialog.vue'
import ViewCount from '../components/ViewCount.vue'
import { useAdminSession } from '../composables/useAdminSession'
import { usePageMeta } from '../composables/usePageMeta'
import { photoNavRoute, resolveSearchNeighbor } from '../lib/photoNavContext'
import { photoPath } from '../lib/publicPaths'
import { handleJpegDownloadClick } from '../lib/shareJpeg'
import type { PersonMergedPayload } from '../lib/personMerge'

const props = defineProps<{
  id?: string
  albumSlug?: string
  filename?: string
}>()

const emit = defineEmits<{
  photoLoaded: [id: string]
}>()

const router = useRouter()
const route = useRoute()
const { isAdmin } = useAdminSession()

const photo = ref<PhotoDetail | null>(null)
const deleteTarget = ref<PersonSummary | null>(null)
const deleteDialogOpen = ref(false)
const editTarget = ref<PersonSummary | null>(null)
const editDialogOpen = ref(false)
const reassignFace = ref<{ id: string; personId: string | null } | null>(null)
const similarPhotos = ref<PhotoSummary[]>([])
const loading = ref(true)
const similarLoading = ref(false)
const notFound = ref(false)

let loadGeneration = 0

function photoNavTarget(detail: PhotoDetail, direction: 'prev' | 'next'): RouteLocationRaw | null {
  const filename = direction === 'prev' ? detail.prevFilename : detail.nextFilename
  if (detail.albumSlug && filename) {
    return photoPath({ albumSlug: detail.albumSlug, filename })
  }

  const id = direction === 'prev' ? detail.prevId : detail.nextId
  if (id) {
    return { name: 'photo-legacy', params: { id } }
  }

  return null
}

const prevTarget = ref<RouteLocationRaw | null>(null)
const nextTarget = ref<RouteLocationRaw | null>(null)

async function resolveNavTargets(detail: PhotoDetail, generation: number) {
  if (route.query.nav !== 'search') {
    prevTarget.value = photoNavTarget(detail, 'prev')
    nextTarget.value = photoNavTarget(detail, 'next')
    return
  }

  const [prev, next] = await Promise.all([
    resolveSearchNeighbor(detail.id, 'prev'),
    resolveSearchNeighbor(detail.id, 'next'),
  ])
  if (generation !== loadGeneration) {
    return
  }

  if (prev.kind === 'unknown' && next.kind === 'unknown') {
    prevTarget.value = photoNavTarget(detail, 'prev')
    nextTarget.value = photoNavTarget(detail, 'next')
    return
  }

  prevTarget.value = prev.kind === 'photo' ? photoNavRoute(prev.entry) : null
  nextTarget.value = next.kind === 'photo' ? photoNavRoute(next.entry) : null
}

async function loadSecondary(generation: number, photoId: string) {
  similarLoading.value = true
  similarPhotos.value = []

  const similarPromise = api.listSimilarPhotos(photoId).catch(() => [] as PhotoSummary[])
  const viewPromise = api.recordPhotoView(photoId).catch(() => null)

  const similar = await similarPromise
  if (generation !== loadGeneration) {
    return
  }
  similarPhotos.value = similar
  similarLoading.value = false

  const tracked = await viewPromise
  if (generation !== loadGeneration || !photo.value || photo.value.id !== photoId || !tracked) {
    return
  }
  photo.value.viewCount = tracked.viewCount
}

async function load() {
  const generation = ++loadGeneration
  loading.value = true
  notFound.value = false
  photo.value = null
  prevTarget.value = null
  nextTarget.value = null
  similarPhotos.value = []
  similarLoading.value = false

  try {
    if (props.id) {
      photo.value = await api.getPhoto(props.id)
    } else if (props.albumSlug && props.filename) {
      photo.value = await api.getPhotoByPath(props.albumSlug, props.filename)
    } else {
      notFound.value = true
      return
    }

    if (generation !== loadGeneration) {
      return
    }

    await resolveNavTargets(photo.value, generation)
    if (generation !== loadGeneration) {
      return
    }

    emit('photoLoaded', photo.value.id)
    loading.value = false
    if (props.id && photo.value.albumSlug && photo.value.filename) {
      void router.replace({
        ...photoPath({ albumSlug: photo.value.albumSlug, filename: photo.value.filename }),
        query: route.query,
      })
    }
    void loadSecondary(generation, photo.value.id)
  } catch {
    if (generation === loadGeneration) {
      notFound.value = true
      loading.value = false
      similarLoading.value = false
    }
  }
}

watch(
  () => [props.id, props.albumSlug, props.filename] as const,
  () => {
    void load()
  },
  { immediate: true },
)

const fullSrc = computed(() => (photo.value ? photoDisplayUrl(photo.value) : null))
const jpegDownloadHref = computed(() => (photo.value ? photoJpegDownloadUrl(photo.value.id) : null))
const srcSet = computed(() => (photo.value ? photoSrcSet(photo.value) : null))

function onJpegDownloadClick(event: MouseEvent) {
  const current = photo.value
  const href = jpegDownloadHref.value
  if (!current || !href) {
    return
  }
  const title = current.title?.trim()
  void handleJpegDownloadClick(event, href, `${title || current.id}.jpg`)
}

const breadcrumbAncestors = computed(() => {
  if (!photo.value) {
    return []
  }
  return [
    ...photo.value.albumAncestors,
    { slug: photo.value.albumSlug, title: photo.value.albumTitle },
  ]
})

const breadcrumbCurrent = computed(() => photo.value?.title?.trim() || 'Sem título')

usePageMeta(
  computed(() => {
    if (notFound.value) {
      return { title: 'Foto não encontrada', robots: 'noindex,nofollow' }
    }
    if (!photo.value) return null
    const title = photo.value.title?.trim() || 'Foto sem título'
    return {
      title: `${title} · Gallery`,
      description: `${title} — ${photo.value.albumTitle}`,
      image: absoluteMediaUrl(photoDisplayUrl(photo.value)),
      robots: photo.value.albumVisibility === 'unlisted' ? 'noindex,nofollow' : null,
    }
  }),
)

function onKeydown(event: KeyboardEvent) {
  if (!photo.value) return
  if (event.key === 'ArrowLeft' && prevTarget.value) {
    event.preventDefault()
    void router.push(prevTarget.value)
  }
  if (event.key === 'ArrowRight' && nextTarget.value) {
    event.preventDefault()
    void router.push(nextTarget.value)
  }
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => window.removeEventListener('keydown', onKeydown))

function personAvatarSrc(person: PersonSummary): string | null {
  return mediaUrl(person.avatarCropPath)
}

function openDeleteDialog(person: PersonSummary) {
  deleteTarget.value = person
  deleteDialogOpen.value = true
}

function openEditDialog(person: PersonSummary) {
  editTarget.value = person
  editDialogOpen.value = true
}

async function openReassign(person: PersonSummary) {
  if (!photo.value) {
    return
  }
  try {
    const detail = await adminApi.getPhoto(photo.value.id)
    const face = (detail.faces ?? []).find((item) => item.personId === person.id)
    if (!face) {
      return
    }
    reassignFace.value = { id: face.id, personId: face.personId }
  } catch {
    return
  }
}

function onReassignOpen(open: boolean) {
  if (!open) {
    reassignFace.value = null
  }
}

function onFaceReassigned() {
  void load()
}

function onPersonDeleted() {
  if (!photo.value || !deleteTarget.value) {
    return
  }
  const removedId = deleteTarget.value.id
  photo.value.people = photo.value.people.filter((person) => person.id !== removedId)
  deleteTarget.value = null
}

function onPersonNamed(payload: { id: string; name: string | null }) {
  if (!photo.value) return
  photo.value.people = photo.value.people.map((person) =>
    person.id === payload.id ? { ...person, name: payload.name } : person,
  )
  if (editTarget.value?.id === payload.id) {
    editTarget.value = { ...editTarget.value, name: payload.name }
  }
}

function onPersonMerged(payload: PersonMergedPayload) {
  if (!photo.value) {
    return
  }

  const { survivorId, removedId, survivorName, survivorAvatarCropPath } = payload
  const hadRemoved = photo.value.people.some((person) => person.id === removedId)
  const hadSurvivor = photo.value.people.some((person) => person.id === survivorId)

  let people = photo.value.people.filter((person) => person.id !== removedId)
  if (hadSurvivor) {
    people = people.map((person) =>
      person.id === survivorId
        ? {
            ...person,
            name: survivorName ?? person.name,
            avatarCropPath: survivorAvatarCropPath ?? person.avatarCropPath,
          }
        : person,
    )
  } else if (hadRemoved && removedId !== survivorId) {
    people.push({ id: survivorId, name: survivorName, avatarCropPath: survivorAvatarCropPath })
  }

  photo.value.people = people
  editTarget.value = { id: survivorId, name: survivorName, avatarCropPath: survivorAvatarCropPath }
}
</script>

<template>
  <section>
    <p v-if="loading">Carregando foto…</p>
    <p v-else-if="notFound">Foto não encontrada.</p>
    <template v-else-if="photo">
      <Breadcrumb :ancestors="breadcrumbAncestors" :current="breadcrumbCurrent" />

      <figure class="photo-detail__figure">
        <img
          v-if="fullSrc"
          :src="fullSrc"
          :srcset="srcSet ?? undefined"
          :sizes="srcSet ? PHOTO_DETAIL_SIZES : undefined"
          :width="photo.width ?? undefined"
          :height="photo.height ?? undefined"
          :alt="photo.title ?? 'Foto sem título'"
          data-testid="photo-detail-image"
          tabindex="0"
        />
        <figcaption v-if="photo.title">{{ photo.title }}</figcaption>
      </figure>

      <nav class="photo-detail__nav">
        <RouterLink v-if="prevTarget" :to="prevTarget">← Anterior</RouterLink>
        <span v-else />
        <RouterLink v-if="nextTarget" :to="nextTarget">Próxima →</RouterLink>
      </nav>

      <p class="photo-detail__views">
        <ViewCount :count="photo.viewCount" />
        <a
          v-if="jpegDownloadHref"
          :href="jpegDownloadHref"
          class="photo-detail__download"
          data-testid="photo-jpeg-download"
          download
          @click="onJpegDownloadClick"
        >
          Baixar Foto
        </a>
      </p>

      <div v-if="photo.tags.length > 0" class="photo-detail__tags">
        <RouterLink
          v-for="tag in photo.tags"
          :key="tag.id"
          :to="{ name: 'tag', params: { slug: tag.slug } }"
          class="tag-chip"
        >
          #{{ tag.name }}
        </RouterLink>
      </div>

      <div v-if="photo.people.length > 0" class="photo-detail__people">
        <h2>Pessoas</h2>
        <div class="photo-detail__people-grid">
          <div
            v-for="person in photo.people"
            :key="person.id"
            class="person-card"
            data-testid="photo-person-row"
          >
            <RouterLink
              :to="{ name: 'person', params: { id: person.id } }"
              class="person-card__link"
            >
              <img
                v-if="personAvatarSrc(person)"
                :src="personAvatarSrc(person)!"
                alt=""
                class="person-card__avatar"
                data-testid="photo-person-avatar"
              />
              <div
                v-else
                class="person-card__avatar person-card__avatar--empty"
                data-testid="photo-person-avatar-empty"
              >
                —
              </div>
              <span class="person-card__name">{{ person.name ?? 'Sem nome' }}</span>
            </RouterLink>
            <button
              v-if="isAdmin"
              type="button"
              class="person-card__edit"
              aria-label="Editar pessoa"
              data-testid="photo-person-edit"
              @click="openEditDialog(person)"
            >
              ✎
            </button>
            <button
              v-if="isAdmin"
              type="button"
              class="person-card__reassign"
              aria-label="Vincular rosto"
              data-testid="photo-person-reassign"
              @click="openReassign(person)"
            >
              ⇄
            </button>
            <button
              v-if="isAdmin"
              type="button"
              class="person-card__delete"
              aria-label="Remover pessoa"
              data-testid="photo-person-delete"
              @click="openDeleteDialog(person)"
            >
              ×
            </button>
          </div>
        </div>
      </div>

      <div v-if="similarLoading || similarPhotos.length > 0" class="photo-detail__similar">
        <h2>Fotos parecidas</h2>
        <p v-if="similarLoading" class="photo-detail__similar-status">Carregando fotos parecidas…</p>
        <PhotoGrid v-else :photos="similarPhotos" />
      </div>

      <PhotoPersonDeleteDialog
        v-if="photo"
        v-model:open="deleteDialogOpen"
        :person="deleteTarget"
        :photo-id="photo.id"
        @done="onPersonDeleted"
      />
      <PhotoPersonEditDialog
        v-model:open="editDialogOpen"
        :person="editTarget"
        @named="onPersonNamed"
        @merged="onPersonMerged"
      />
      <FaceReassignDialog
        v-if="photo"
        :open="reassignFace !== null"
        :photo-id="photo.id"
        :face="reassignFace"
        @update:open="onReassignOpen"
        @changed="onFaceReassigned"
      />
    </template>
  </section>
</template>

<style scoped>
.photo-detail__figure {
  margin: 0;
}

.photo-detail__figure img {
  display: block;
  width: auto;
  max-width: 100%;
  height: auto;
  max-height: calc(100vh - 12rem);
  max-height: calc(100dvh - 12rem);
  margin-inline: auto;
  object-fit: contain;
  border-radius: 8px;
}

.photo-detail__figure figcaption {
  margin-top: 0.5rem;
  color: var(--muted, #888);
}

.photo-detail__views {
  margin: 0.75rem 0 0;
  color: var(--muted, #888);
  display: flex;
  align-items: center;
  gap: 1rem;
}

.photo-detail__download {
  display: inline-flex;
  align-items: center;
  padding: 0.4rem 0.85rem;
  border-radius: 8px;
  background: #1a1a1a;
  color: var(--fg, #eee);
  font-size: 0.85rem;
  text-decoration: none;
}

.photo-detail__download:hover {
  background: #262626;
}

.photo-detail__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 1rem;
}

.tag-chip {
  padding: 0.25rem 0.7rem;
  border-radius: 999px;
  background: #1a1a1a;
  color: inherit;
  text-decoration: none;
  font-size: 0.85rem;
}

.tag-chip:hover {
  background: #262626;
}

.photo-detail__people {
  margin-top: 1.5rem;
}

.photo-detail__similar {
  margin-top: 2rem;
}

.photo-detail__similar h2 {
  font-size: 0.95rem;
  margin: 0 0 0.75rem;
  color: var(--muted, #888);
}

.photo-detail__similar-status {
  margin: 0;
  color: var(--muted, #888);
  font-size: 0.9rem;
}

.photo-detail__people h2 {
  font-size: 0.95rem;
  margin: 0 0 0.75rem;
  color: var(--muted, #888);
}

.photo-detail__people-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
  gap: 0.85rem;
}

.person-card {
  position: relative;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border-radius: 10px;
  background: #1a1a1a;
  color: inherit;
  transition: transform 0.15s ease;
}

.person-card:hover {
  transform: translateY(-2px);
}

.person-card__link {
  display: flex;
  flex-direction: column;
  color: inherit;
  text-decoration: none;
}

.person-card__edit,
.person-card__reassign,
.person-card__delete {
  position: absolute;
  top: 0.35rem;
  width: 1.5rem;
  height: 1.5rem;
  border: 0;
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.65);
  color: #fff;
  font-size: 0.85rem;
  line-height: 1;
  cursor: pointer;
}

.person-card__edit {
  left: 0.35rem;
}

.person-card__reassign {
  left: 2rem;
}

.person-card__delete {
  right: 0.35rem;
  font-size: 1.1rem;
}

.person-card__edit:hover,
.person-card__reassign:hover {
  background: rgba(60, 60, 60, 0.95);
}

.person-card__delete:hover {
  background: rgba(180, 40, 40, 0.9);
}

.person-card__avatar {
  aspect-ratio: 1;
  width: 100%;
  object-fit: cover;
  display: block;
  background: #2a2a2a;
}

.person-card__avatar--empty {
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.25rem;
  color: #666;
}

.person-card__name {
  padding: 0.55rem 0.65rem 0.7rem;
  font-size: 0.9rem;
  text-align: center;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.photo-detail__nav {
  display: flex;
  justify-content: space-between;
  margin-top: 0.75rem;
}

.photo-detail__nav a {
  color: inherit;
  text-decoration: none;
}
</style>
