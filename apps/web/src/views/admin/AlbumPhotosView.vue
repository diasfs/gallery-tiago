<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Pencil, RefreshCw } from '@lucide/vue'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { ApiError, adminApi, photoDisplayUrl } from '../../api/client'
import type {
  AdminAlbum,
  AdminAlbumDetail,
  AdminPhotoSummary,
  FacesStatus,
  MediaStatus,
  PersonSummary,
  ReprocessScope,
  TagsStatus,
} from '../../api/types'
import AlbumFormDialog from '../../components/admin/AlbumFormDialog.vue'
import PhotoMoveDialog from '../../components/admin/PhotoMoveDialog.vue'
import PhotoPeopleEditor from '../../components/admin/PhotoPeopleEditor.vue'
import PaginationBar from '../../components/PaginationBar.vue'

const props = defineProps<{ albumId: string }>()
const route = useRoute()
const router = useRouter()

const photos = ref<AdminPhotoSummary[]>([])
const children = ref<AdminAlbum[]>([])
const albumMeta = ref<AdminAlbumDetail | null>(null)
const editingAlbum = ref<AdminAlbumDetail | null>(null)
const childrenTotal = ref(0)
const photosTotal = ref(0)
const childrenPerPage = 24
const photosPerPage = 48
const coverPhotoId = ref<string | null>(null)
const editingId = ref<string | 'new' | null>(null)
const deletingAlbum = ref(false)
const deletingAlbumInProgress = ref(false)
const loading = ref(true)
const error = ref<string | null>(null)
const coverSaving = ref(false)
const uploadingCount = ref(0)
const uploadError = ref<string | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const selectedIds = ref<Set<string>>(new Set())
const deleting = ref(false)
const deleteTarget = ref<'selected' | null>(null)
const moveOpen = ref(false)

const reorderMode = ref(false)
const reorderPhotos = ref<AdminPhotoSummary[]>([])
const reorderSaving = ref(false)
const reorderLoading = ref(false)
const dragFromIndex = ref<number | null>(null)

type ReviewPhoto = AdminPhotoSummary & { people: PersonSummary[] }

const reviewMode = ref(false)
const reviewPhotos = ref<ReviewPhoto[]>([])
const reviewPage = ref(0)
const reviewTotal = ref(0)
const reviewLoading = ref(false)
const reviewLoadingMore = ref(false)
const reviewSaving = ref(false)
const reviewPerPage = 12
const reviewSentinel = ref<HTMLElement | null>(null)
let reviewObserver: IntersectionObserver | null = null

function asReviewPhoto(photo: AdminPhotoSummary): ReviewPhoto {
  return { ...photo, people: photo.people ?? [] }
}

const childrenPage = computed(() => {
  const raw = Number(route.query.childrenPage ?? 1)
  return Number.isFinite(raw) && raw >= 1 ? Math.floor(raw) : 1
})

const photosPage = computed(() => {
  const raw = Number(route.query.photosPage ?? 1)
  return Number.isFinite(raw) && raw >= 1 ? Math.floor(raw) : 1
})

const MEDIA_LABEL: Record<MediaStatus, string> = {
  pending: 'Mídia pendente',
  converting: 'Convertendo',
  done: 'Mídia concluída',
  failed: 'Falha na mídia',
}

const FACE_LABEL: Record<FacesStatus, string> = {
  pending: 'Rostos pendentes',
  queued: 'Rostos na fila',
  detecting: 'Detectando rostos',
  done: 'Rostos concluídos',
  failed: 'Falha nos rostos',
  disabled: 'Rostos desativados',
}

const TAG_LABEL: Record<TagsStatus, string> = {
  pending: 'Tags pendentes',
  queued: 'Tags na fila',
  detecting: 'Sugerindo tags',
  done: 'Tags concluídas',
  failed: 'Falha nas tags',
  disabled: 'Tags desativadas',
}

function isInFlight(p: AdminPhotoSummary): boolean {
  return (
    p.mediaStatus === 'pending' ||
    p.mediaStatus === 'converting' ||
    p.facesStatus === 'queued' ||
    p.facesStatus === 'detecting' ||
    p.tagsStatus === 'queued' ||
    p.tagsStatus === 'detecting'
  )
}

const inFlight = computed(() => photos.value.some(isInFlight))

const allSelected = computed(
  () => photos.value.length > 0 && photos.value.every((p) => selectedIds.value.has(p.id)),
)

const selectedCount = computed(() => selectedIds.value.size)

let pollTimer: ReturnType<typeof setInterval> | null = null

function thumbSrc(photo: AdminPhotoSummary): string | null {
  return photoDisplayUrl(photo)
}

function albumCoverSrc(album: AdminAlbum): string | null {
  return album.cover ? photoDisplayUrl(album.cover) : null
}

function previewPlaceholder(photo: AdminPhotoSummary): string {
  if (photo.mediaStatus === 'pending' || photo.mediaStatus === 'converting') {
    return 'Convertendo…'
  }
  if (photo.mediaStatus === 'failed') {
    return 'Falha na conversão'
  }
  return 'Sem prévia'
}

const backLink = computed(() => {
  if (albumMeta.value?.parentId) {
    return { name: 'admin-album-photos' as const, params: { albumId: albumMeta.value.parentId } }
  }
  return { name: 'admin-albums' as const }
})

const backLabel = computed(() => (albumMeta.value?.parentId ? '← Álbum pai' : '← Álbuns'))

const formDialogOpen = computed({
  get: () => editingId.value !== null,
  set: (open: boolean) => {
    if (!open) editingId.value = null
  },
})

function startCreateChild() {
  editingAlbum.value = null
  editingId.value = 'new'
}

async function startEditCurrent() {
  if (!albumMeta.value) return
  try {
    editingAlbum.value = await adminApi.getAlbum(albumMeta.value.id)
    editingId.value = albumMeta.value.id
  } catch {
    editingAlbum.value = null
    editingId.value = null
  }
}

async function startEditChild(child: AdminAlbum) {
  try {
    editingAlbum.value = await adminApi.getAlbum(child.id)
    editingId.value = child.id
  } catch {
    editingAlbum.value = null
    editingId.value = null
  }
}

function requestDeleteAlbum() {
  deletingAlbum.value = true
}

function closeDeleteAlbumDialog() {
  if (!deletingAlbumInProgress.value) {
    deletingAlbum.value = false
  }
}

async function confirmDeleteAlbum() {
  if (!albumMeta.value || deletingAlbumInProgress.value) return
  deletingAlbumInProgress.value = true
  error.value = null
  try {
    const parentId = albumMeta.value.parentId
    await adminApi.deleteAlbum(albumMeta.value.id)
    deletingAlbum.value = false
    if (parentId) {
      await router.push({ name: 'admin-album-photos', params: { albumId: parentId } })
    } else {
      await router.push({ name: 'admin-albums' })
    }
  } catch {
    error.value = 'Falha ao excluir álbum.'
  } finally {
    deletingAlbumInProgress.value = false
  }
}

function setChildrenPage(next: number) {
  router.push({
    name: 'admin-album-photos',
    params: { albumId: props.albumId },
    query: {
      ...route.query,
      ...(next > 1 ? { childrenPage: String(next) } : { childrenPage: undefined }),
    },
  })
}

function setPhotosPage(next: number) {
  router.push({
    name: 'admin-album-photos',
    params: { albumId: props.albumId },
    query: {
      ...route.query,
      ...(next > 1 ? { photosPage: String(next) } : { photosPage: undefined }),
    },
  })
}

async function load() {
  loading.value = true
  error.value = null
  try {
    const [album, childrenPageResult, photosPageResult] = await Promise.all([
      adminApi.getAlbum(props.albumId),
      adminApi.listAlbumChildren(props.albumId, { page: childrenPage.value, perPage: childrenPerPage }),
      adminApi.listAlbumPhotos(props.albumId, { page: photosPage.value, perPage: photosPerPage }),
    ])
    albumMeta.value = album
    children.value = childrenPageResult.data
    childrenTotal.value = childrenPageResult.meta.total
    coverPhotoId.value = album.coverPhotoId
    photos.value = photosPageResult.data
    photosTotal.value = photosPageResult.meta.total
    const valid = new Set(photos.value.map((p) => p.id))
    selectedIds.value = new Set([...selectedIds.value].filter((id) => valid.has(id)))
  } catch {
    error.value = 'Falha ao carregar fotos deste álbum.'
  } finally {
    loading.value = false
  }
}

async function useChildAsCover(child: AdminAlbum) {
  const coverId = child.coverPhotoId ?? child.cover?.id ?? null
  if (coverSaving.value || !coverId || coverPhotoId.value === coverId) {
    return
  }
  coverSaving.value = true
  error.value = null
  try {
    const album = await adminApi.updateAlbum(props.albumId, { coverPhotoId: coverId })
    coverPhotoId.value = album.coverPhotoId
    if (albumMeta.value) {
      albumMeta.value = { ...albumMeta.value, coverPhotoId: album.coverPhotoId, cover: album.cover }
    }
  } catch (err) {
    error.value =
      err instanceof ApiError
        ? `Falha ao definir capa: ${err.message}`
        : `Falha ao usar capa de "${child.title}".`
  } finally {
    coverSaving.value = false
  }
}

async function setAsCover(photo: AdminPhotoSummary) {
  if (coverSaving.value || coverPhotoId.value === photo.id) {
    return
  }
  coverSaving.value = true
  error.value = null
  try {
    const album = await adminApi.updateAlbum(props.albumId, { coverPhotoId: photo.id })
    coverPhotoId.value = album.coverPhotoId
    if (albumMeta.value) {
      albumMeta.value = { ...albumMeta.value, coverPhotoId: album.coverPhotoId, cover: album.cover }
    }  } catch (err) {
    error.value =
      err instanceof ApiError
        ? `Falha ao definir capa: ${err.message}`
        : `Falha ao definir capa para "${photo.title ?? photo.id}".`
  } finally {
    coverSaving.value = false
  }
}

async function clearCover() {
  if (coverSaving.value || !coverPhotoId.value) {
    return
  }
  coverSaving.value = true
  error.value = null
  try {
    const album = await adminApi.updateAlbum(props.albumId, { coverPhotoId: null })
    coverPhotoId.value = album.coverPhotoId
    if (albumMeta.value) {
      albumMeta.value = { ...albumMeta.value, coverPhotoId: null, cover: null }
    }  } catch (err) {
    error.value = err instanceof ApiError ? `Falha ao remover capa: ${err.message}` : 'Falha ao remover capa.'
  } finally {
    coverSaving.value = false
  }
}

function schedulePoll() {
  if (pollTimer) {
    return
  }
  pollTimer = setInterval(async () => {
    if (!inFlight.value) {
      if (pollTimer) {
        clearInterval(pollTimer)
        pollTimer = null
      }
      return
    }
    try {
      const result = await adminApi.listAlbumPhotos(props.albumId, {
        page: photosPage.value,
        perPage: photosPerPage,
      })
      photos.value = result.data
      photosTotal.value = result.meta.total
    } catch {
      // Ignore transient polling failures; the next tick will retry.
    }
  }, 3000)
}

watch(inFlight, (active) => {
  if (active) {
    schedulePoll()
  }
})

watch(
  () => [props.albumId, childrenPage.value, photosPage.value] as const,
  async () => {
    editingId.value = null
    editingAlbum.value = null
    deletingAlbum.value = false
    selectedIds.value = new Set()
    deleteTarget.value = null
    uploadError.value = null
    cancelReorderMode()
    if (pollTimer) {
      clearInterval(pollTimer)
      pollTimer = null
    }
    await load()
    if (inFlight.value) {
      schedulePoll()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  if (pollTimer) {
    clearInterval(pollTimer)
  }
  disconnectReviewObserver()
})

async function onFilesSelected(event: Event) {
  const input = event.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  if (files.length === 0) {
    return
  }

  uploadError.value = null
  uploadingCount.value = files.length

  for (const file of files) {
    try {
      const uploaded = await adminApi.uploadPhoto(props.albumId, file)
      photos.value = [...photos.value, uploaded]
      photosTotal.value += 1
    } catch (err) {
      uploadError.value =
        err instanceof ApiError ? `Falha ao enviar "${file.name}": ${err.message}` : `Falha ao enviar "${file.name}".`
    } finally {
      uploadingCount.value -= 1
    }
  }

  if (fileInput.value) {
    fileInput.value.value = ''
  }
  await load()
  schedulePoll()
}

const reprocessing = ref<Set<string>>(new Set())
const reprocessScope = ref<ReprocessScope>('all')
const reprocessingAlbum = ref(false)

const SCOPE_LABEL: Record<ReprocessScope, string> = {
  all: 'Rostos + tags',
  faces: 'Apenas rostos',
  tags: 'Apenas tags',
}

async function reprocessAlbum() {
  if (reprocessingAlbum.value || photos.value.length === 0) {
    return
  }
  reprocessingAlbum.value = true
  error.value = null
  try {
    const updated = await adminApi.reprocessAlbum(props.albumId, reprocessScope.value)
    const byId = new Map(updated.map((p) => [p.id, p]))
    photos.value = photos.value.map((p) => {
      const u = byId.get(p.id)
      return u
        ? {
            ...p,
            mediaStatus: u.mediaStatus,
            facesStatus: u.facesStatus,
            tagsStatus: u.tagsStatus,
            processingError: u.processingError,
          }
        : p
    })
    schedulePoll()
  } catch {
    error.value = 'Falha ao reprocessar este álbum.'
  } finally {
    reprocessingAlbum.value = false
  }
}

async function reprocess(photo: AdminPhotoSummary) {
  reprocessing.value.add(photo.id)
  try {
    const updated = await adminApi.reprocessPhoto(photo.id)
    photos.value = photos.value.map((p) =>
      p.id === photo.id
        ? {
            ...p,
            mediaStatus: updated.mediaStatus,
            facesStatus: updated.facesStatus,
            tagsStatus: updated.tagsStatus,
            processingError: updated.processingError,
          }
        : p,
    )
    schedulePoll()
  } catch {
    error.value = `Falha ao reprocessar "${photo.title ?? photo.id}".`
  } finally {
    reprocessing.value.delete(photo.id)
  }
}

function toggleSelect(id: string, checked: boolean) {
  const next = new Set(selectedIds.value)
  if (checked) {
    next.add(id)
  } else {
    next.delete(id)
  }
  selectedIds.value = next
}

function toggleSelectAll(checked: boolean) {
  selectedIds.value = checked ? new Set(photos.value.map((p) => p.id)) : new Set()
}

function requestDeleteSelected() {
  if (selectedIds.value.size > 0) {
    deleteTarget.value = 'selected'
  }
}

function requestMoveSelected() {
  if (selectedIds.value.size > 0) {
    moveOpen.value = true
  }
}

function onPhotosMoved() {
  const moved = selectedIds.value
  photos.value = photos.value.filter((p) => !moved.has(p.id))
  if (coverPhotoId.value && moved.has(coverPhotoId.value)) {
    coverPhotoId.value = null
  }
  selectedIds.value = new Set()
}

function closeDeleteDialog() {
  if (!deleting.value) {
    deleteTarget.value = null
  }
}

async function confirmDelete() {
  if (deleteTarget.value !== 'selected') return

  deleting.value = true
  error.value = null
  try {
    const ids = [...selectedIds.value]
    await adminApi.bulkDeletePhotos(ids)
    const removed = new Set(ids)
    photos.value = photos.value.filter((p) => !removed.has(p.id))
    selectedIds.value = new Set()
    if (coverPhotoId.value && removed.has(coverPhotoId.value)) {
      coverPhotoId.value = null
    }
    deleteTarget.value = null
  } catch {
    error.value = 'Falha ao excluir fotos selecionadas.'
  } finally {
    deleting.value = false
  }
}

function badgeVariantFor(status: string) {
  if (status === 'done' || status === 'disabled') return 'default'
  if (status === 'failed') return 'destructive'
  if (status === 'pending') return 'secondary'
  return 'outline'
}

async function fetchAllAlbumPhotos(): Promise<AdminPhotoSummary[]> {
  const perPage = 100
  let page = 1
  const all: AdminPhotoSummary[] = []
  for (;;) {
    const result = await adminApi.listAlbumPhotos(props.albumId, { page, perPage })
    all.push(...result.data)
    if (all.length >= result.meta.total || result.data.length === 0) {
      break
    }
    page += 1
  }
  return all
}

async function enterReorderMode() {
  if (reorderLoading.value || photosTotal.value === 0) {
    return
  }
  if (reviewMode.value) {
    exitReviewMode()
  }
  reorderLoading.value = true
  error.value = null
  try {
    reorderPhotos.value = await fetchAllAlbumPhotos()
    reorderMode.value = true
    selectedIds.value = new Set()
  } catch (err) {
    error.value =
      err instanceof ApiError ? `Falha ao carregar fotos para reordenar: ${err.message}` : 'Falha ao carregar fotos para reordenar.'
  } finally {
    reorderLoading.value = false
  }
}

function cancelReorderMode() {
  reorderMode.value = false
  reorderPhotos.value = []
  dragFromIndex.value = null
}

async function saveReorder() {
  if (reorderSaving.value || reorderPhotos.value.length === 0) {
    return
  }
  reorderSaving.value = true
  error.value = null
  try {
    await adminApi.reorderAlbumPhotos(
      props.albumId,
      reorderPhotos.value.map((p) => p.id),
    )
    reorderMode.value = false
    reorderPhotos.value = []
    dragFromIndex.value = null
    await load()
  } catch (err) {
    error.value =
      err instanceof ApiError ? `Falha ao salvar ordem: ${err.message}` : 'Falha ao salvar ordem.'
  } finally {
    reorderSaving.value = false
  }
}

function onReorderDragStart(index: number, event: DragEvent) {
  dragFromIndex.value = index
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', String(index))
  }
}

function onReorderDragOver(event: DragEvent) {
  event.preventDefault()
  if (event.dataTransfer) {
    event.dataTransfer.dropEffect = 'move'
  }
}

function onReorderDrop(toIndex: number, event: DragEvent) {
  event.preventDefault()
  const from = dragFromIndex.value
  dragFromIndex.value = null
  if (from === null || from === toIndex) {
    return
  }
  const next = [...reorderPhotos.value]
  const [moved] = next.splice(from, 1)
  if (!moved) {
    return
  }
  next.splice(toIndex, 0, moved)
  reorderPhotos.value = next
}

function onReorderDragEnd() {
  dragFromIndex.value = null
}

function disconnectReviewObserver() {
  reviewObserver?.disconnect()
  reviewObserver = null
}

function exitReviewMode() {
  reviewMode.value = false
  reviewPhotos.value = []
  reviewPage.value = 0
  reviewTotal.value = 0
  disconnectReviewObserver()
}

async function loadReviewPage(page: number): Promise<boolean> {
  const result = await adminApi.listAlbumPhotos(props.albumId, {
    page,
    perPage: reviewPerPage,
    include: 'people',
  })
  reviewTotal.value = result.meta.total
  reviewPhotos.value = [
    ...reviewPhotos.value,
    ...result.data.map(asReviewPhoto),
  ]
  reviewPage.value = page
  return reviewPhotos.value.length < result.meta.total && result.data.length > 0
}

async function enterReviewMode() {
  if (reviewLoading.value || photosTotal.value === 0) {
    return
  }
  if (reorderMode.value) {
    cancelReorderMode()
  }
  reviewLoading.value = true
  error.value = null
  reviewPhotos.value = []
  reviewPage.value = 0
  selectedIds.value = new Set()
  try {
    await loadReviewPage(1)
    reviewMode.value = true
    await nextTick()
    setupReviewObserver()
  } catch (err) {
    error.value =
      err instanceof ApiError
        ? `Falha ao entrar no modo revisão: ${err.message}`
        : 'Falha ao entrar no modo revisão.'
    exitReviewMode()
  } finally {
    reviewLoading.value = false
  }
}

async function loadMoreReviewPhotos() {
  if (
    !reviewMode.value ||
    reviewLoadingMore.value ||
    reviewLoading.value ||
    reviewPhotos.value.length >= reviewTotal.value
  ) {
    return
  }
  reviewLoadingMore.value = true
  try {
    await loadReviewPage(reviewPage.value + 1)
  } catch (err) {
    error.value =
      err instanceof ApiError
        ? `Falha ao carregar mais fotos: ${err.message}`
        : 'Falha ao carregar mais fotos.'
  } finally {
    reviewLoadingMore.value = false
  }
}

function setupReviewObserver() {
  disconnectReviewObserver()
  const el = reviewSentinel.value
  if (!el || typeof IntersectionObserver === 'undefined') {
    return
  }
  reviewObserver = new IntersectionObserver((entries) => {
    if (entries.some((entry) => entry.isIntersecting)) {
      void loadMoreReviewPhotos()
    }
  })
  reviewObserver.observe(el)
}

watch(reviewSentinel, async (el) => {
  if (!reviewMode.value || !el) {
    return
  }
  await nextTick()
  setupReviewObserver()
})

async function toggleAlbumReviewed() {
  if (!albumMeta.value || reviewSaving.value) {
    return
  }
  const next = albumMeta.value.reviewedAt === null
  reviewSaving.value = true
  error.value = null
  try {
    const updated = await adminApi.updateAlbum(props.albumId, { reviewed: next })
    albumMeta.value = { ...albumMeta.value, reviewedAt: updated.reviewedAt }
  } catch (err) {
    error.value =
      err instanceof ApiError
        ? `Falha ao atualizar revisão: ${err.message}`
        : 'Falha ao atualizar revisão.'
  } finally {
    reviewSaving.value = false
  }
}

function onReviewPeopleError(message: string) {
  error.value = message
}
</script>

<template>
  <section class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <RouterLink :to="backLink" class="admin-back-link">{{ backLabel }}</RouterLink>
        <h1 v-if="albumMeta" class="mt-2 text-xl font-semibold tracking-tight">{{ albumMeta.title }}</h1>
      </div>
      <div v-if="albumMeta" class="flex flex-wrap items-center gap-2">
        <Badge
          v-if="albumMeta.reviewedAt"
          variant="secondary"
          data-testid="album-reviewed-badge"
        >
          Revisado
        </Badge>
        <Button
          type="button"
          size="sm"
          variant="outline"
          :disabled="reviewSaving"
          data-testid="toggle-album-reviewed"
          @click="toggleAlbumReviewed"
        >
          {{
            reviewSaving
              ? 'Salvando…'
              : albumMeta.reviewedAt
                ? 'Desmarcar revisão'
                : 'Marcar como revisado'
          }}
        </Button>
        <Button
          type="button"
          size="sm"
          :variant="reviewMode ? 'default' : 'outline'"
          :disabled="reviewLoading || photosTotal === 0"
          data-testid="review-mode-toggle"
          @click="reviewMode ? exitReviewMode() : enterReviewMode()"
        >
          {{ reviewLoading ? 'Carregando…' : reviewMode ? 'Sair da revisão' : 'Modo revisão' }}
        </Button>
        <Button type="button" size="sm" variant="outline" @click="startEditCurrent">Editar álbum</Button>
        <Button
          type="button"
          size="sm"
          variant="outline"
          class="text-destructive hover:bg-destructive/10 hover:text-destructive"
          data-testid="delete-album"
          @click="requestDeleteAlbum"
        >
          Excluir álbum
        </Button>
        <Button type="button" size="sm" class="h-9 px-4" data-testid="new-subalbum" @click="startCreateChild">
          Novo álbum
        </Button>
      </div>
    </div>

    <Card v-if="!reviewMode" class="admin-panel rounded-2xl border shadow-none">
      <CardHeader class="pb-3">
        <CardTitle class="text-base font-semibold">Enviar</CardTitle>
        <CardDescription class="text-sm">JPEG, PNG ou WebP — vários arquivos de uma vez.</CardDescription>
      </CardHeader>
      <CardContent>
        <label class="admin-upload-zone flex cursor-pointer flex-col items-center gap-2 rounded-xl px-6 py-12 text-center">
          <span class="text-sm font-medium text-foreground">Escolha arquivos ou arraste aqui</span>
          <span class="text-xs text-muted-foreground">Convertido para AVIF automaticamente</span>
          <input
            ref="fileInput"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            multiple
            class="sr-only"
            @change="onFilesSelected"
          />
        </label>
        <p v-if="uploadingCount > 0" class="mt-3 text-center text-sm text-muted-foreground">
          Enviando {{ uploadingCount }} arquivo(s)…
        </p>
        <Alert v-if="uploadError" class="mt-3" variant="destructive">
          <AlertDescription>{{ uploadError }}</AlertDescription>
        </Alert>
      </CardContent>
    </Card>

    <div v-if="loading" class="admin-panel rounded-xl p-12 text-center text-sm text-muted-foreground">
      Carregando fotos…
    </div>

    <Alert v-else-if="error" variant="destructive">
      <AlertDescription>{{ error }}</AlertDescription>
    </Alert>

    <template v-else>
      <div v-if="!reviewMode" class="space-y-3">
        <h2 class="text-sm font-semibold text-foreground">Subálbuns</h2>
        <p v-if="children.length === 0" class="text-sm text-muted-foreground">
          Nenhum subálbum ainda. Crie um com Novo álbum acima.
        </p>
        <div v-else class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
          <article
            v-for="child in children"
            :key="child.id"
            data-testid="subalbum-tile"
            class="admin-photo-tile group min-w-0 overflow-hidden rounded-2xl"
          >
            <RouterLink
              :to="{ name: 'admin-album-photos', params: { albumId: child.id } }"
              class="relative block aspect-square bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              <img
                v-if="albumCoverSrc(child)"
                :src="albumCoverSrc(child)!"
                :alt="child.title"
                class="size-full object-cover transition duration-300 group-hover:scale-[1.03]"
              />
              <div
                v-else
                class="flex size-full items-center justify-center px-3 text-center text-3xl font-medium text-muted-foreground"
              >
                {{ child.title.slice(0, 1).toUpperCase() }}
              </div>
              <div
                class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent px-3 pb-2.5 pt-8"
              >
                <p class="truncate text-sm font-medium text-white">{{ child.title }}</p>
                <p class="truncate text-[11px] text-white/75">
                  {{ child.photoCount }} foto{{ child.photoCount === 1 ? '' : 's' }}
                </p>
              </div>
            </RouterLink>
            <div class="border-t border-border/60 px-3 py-2 flex flex-wrap gap-x-3 gap-y-1">
              <button
                type="button"
                class="admin-action-link"
                data-testid="edit-subalbum"
                @click="startEditChild(child)"
              >
                Editar
              </button>
              <button
                type="button"
                class="admin-action-link"
                data-testid="use-child-cover"
                :disabled="coverSaving || deleting || !(child.coverPhotoId ?? child.cover?.id)"
                :title="
                  child.coverPhotoId ?? child.cover?.id
                    ? 'Usar a capa deste álbum como capa do pai'
                    : 'Este subálbum ainda não tem capa'
                "
                @click="useChildAsCover(child)"
              >
                Usar como capa
              </button>
            </div>
          </article>
        </div>
        <PaginationBar
          :page="childrenPage"
          :total="childrenTotal"
          :per-page="childrenPerPage"
          @update:page="setChildrenPage"
        />
      </div>

      <template v-if="reviewMode">
        <div class="space-y-8" data-testid="review-mode-stack">
          <article
            v-for="photo in reviewPhotos"
            :key="photo.id"
            class="space-y-4"
            data-testid="review-photo-block"
          >
            <div class="overflow-hidden rounded-xl bg-muted">
              <img
                v-if="photoDisplayUrl(photo)"
                :src="photoDisplayUrl(photo)!"
                :alt="photo.title ?? 'Foto'"
                class="mx-auto max-h-[70vh] w-full object-contain"
                data-testid="review-photo-image"
              />
              <div
                v-else
                class="flex min-h-48 items-center justify-center px-3 text-center text-sm text-muted-foreground"
              >
                {{ previewPlaceholder(photo) }}
              </div>
            </div>
            <div class="admin-panel space-y-4 rounded-xl p-4">
              <PhotoPeopleEditor
                :photo-id="photo.id"
                v-model:people="photo.people"
                @error="onReviewPeopleError"
              />
            </div>
          </article>
          <p
            v-if="reviewPhotos.length === 0"
            class="rounded-xl border border-dashed p-12 text-center text-sm text-muted-foreground"
          >
            Nenhuma foto neste álbum.
          </p>
          <div ref="reviewSentinel" class="h-8" data-testid="review-scroll-sentinel" />
          <p
            v-if="reviewLoadingMore"
            class="text-center text-sm text-muted-foreground"
            data-testid="review-loading-more"
          >
            Carregando mais…
          </p>
        </div>
      </template>

      <template v-else>
      <div class="admin-panel flex flex-col gap-3 rounded-xl p-4 sm:flex-row sm:items-center sm:justify-between">
        <label v-if="!reorderMode" class="inline-flex cursor-pointer items-center gap-2.5 text-sm font-medium">
          <Checkbox
            :model-value="allSelected"
            :disabled="photos.length === 0 || deleting"
            aria-label="Selecionar todas as fotos"
            @update:model-value="toggleSelectAll($event === true)"
          />
          Selecionar todas
          <span v-if="selectedCount > 0" class="text-muted-foreground">({{ selectedCount }})</span>
        </label>
        <p v-else class="text-sm text-muted-foreground">
          Arraste as fotos para reordenar. A ordem é salva no álbum inteiro.
        </p>
        <div class="flex min-w-0 flex-wrap items-center gap-2">
          <template v-if="reorderMode">
            <Button
              type="button"
              variant="outline"
              size="sm"
              :disabled="reorderSaving"
              data-testid="reorder-cancel"
              @click="cancelReorderMode"
            >
              Cancelar
            </Button>
            <Button
              type="button"
              size="sm"
              :disabled="reorderSaving || reorderPhotos.length === 0"
              data-testid="reorder-save"
              @click="saveReorder"
            >
              {{ reorderSaving ? 'Salvando…' : 'Salvar ordem' }}
            </Button>
          </template>
          <template v-else>
          <Select
            :model-value="reprocessScope"
            :disabled="reprocessingAlbum || deleting"
            @update:model-value="(v) => (reprocessScope = (v ?? 'all') as ReprocessScope)"
          >
            <SelectTrigger size="sm" class="w-full max-w-[9.5rem] sm:w-36" data-testid="reprocess-scope">
              <SelectValue>{{ SCOPE_LABEL[reprocessScope] }}</SelectValue>
            </SelectTrigger>
            <SelectContent>
              <SelectItem value="all">Rostos + tags</SelectItem>
              <SelectItem value="faces">Apenas rostos</SelectItem>
              <SelectItem value="tags">Apenas tags</SelectItem>
            </SelectContent>
          </Select>
          <Button
            type="button"
            variant="outline"
            size="sm"
            class="shrink-0 px-2.5 sm:px-3"
            :disabled="reprocessingAlbum || deleting || photos.length === 0"
            data-testid="reprocess-album"
            :aria-label="reprocessingAlbum ? 'Reprocessando…' : 'Reprocessar álbum'"
            :title="reprocessingAlbum ? 'Reprocessando…' : 'Reprocessar álbum'"
            @click="reprocessAlbum"
          >
            <RefreshCw class="size-3.5 shrink-0" :class="{ 'animate-spin': reprocessingAlbum }" />
            <span class="hidden truncate sm:inline">{{
              reprocessingAlbum ? 'Reprocessando…' : 'Reprocessar álbum'
            }}</span>
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            :disabled="reorderLoading || deleting || photosTotal === 0"
            data-testid="reorder-start"
            @click="enterReorderMode"
          >
            {{ reorderLoading ? 'Carregando…' : 'Reordenar' }}
          </Button>
          <Button
            v-if="coverPhotoId"
            type="button"
            variant="ghost"
            size="sm"
            :disabled="coverSaving || deleting"
            data-testid="clear-cover"
            @click="clearCover"
          >
            Remover capa
          </Button>
          <Button
            type="button"
            variant="outline"
            size="sm"
            class="max-w-full"
            :disabled="selectedCount === 0 || deleting"
            data-testid="move-selected"
            @click="requestMoveSelected"
          >
            <span class="truncate">{{
              selectedCount > 0 ? `Mover selecionadas (${selectedCount})` : 'Mover selecionadas'
            }}</span>
          </Button>
          <Button
            type="button"
            variant="destructive"
            size="sm"
            class="max-w-full"
            :disabled="selectedCount === 0 || deleting"
            @click="requestDeleteSelected"
          >
            <span class="truncate">{{
              deleting
                ? 'Excluindo…'
                : selectedCount > 0
                  ? `Excluir selecionadas (${selectedCount})`
                  : 'Excluir selecionadas'
            }}</span>
          </Button>
          </template>
        </div>
      </div>

      <div
        v-if="(!reorderMode && photos.length === 0) || (reorderMode && reorderPhotos.length === 0)"
        class="admin-upload-zone rounded-xl p-16 text-center text-sm text-muted-foreground"
      >
        <template v-if="children.length > 0">
          Nenhuma foto neste álbum ainda — abra um subálbum acima ou envie aqui.
        </template>
        <template v-else>
          Nenhuma foto neste álbum ainda. Envie algumas acima.
        </template>
      </div>
      <div
        v-else
        class="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5"
        data-testid="photos-grid"
        :class="{ 'photos-grid--reorder': reorderMode }"
      >
        <article
          v-for="(photo, index) in reorderMode ? reorderPhotos : photos"
          :key="photo.id"
          data-testid="photo-row"
          class="admin-photo-tile group min-w-0 overflow-hidden rounded-2xl"
          :class="{
            'admin-photo-tile--selected': !reorderMode && selectedIds.has(photo.id),
            'admin-photo-tile--cover': coverPhotoId === photo.id,
            'admin-photo-tile--dragging': reorderMode && dragFromIndex === index,
          }"
          :draggable="reorderMode"
          @dragstart="reorderMode && onReorderDragStart(index, $event)"
          @dragover="reorderMode && onReorderDragOver($event)"
          @drop="reorderMode && onReorderDrop(index, $event)"
          @dragend="reorderMode && onReorderDragEnd()"
        >
          <div class="relative aspect-square bg-muted">
            <img
              v-if="thumbSrc(photo)"
              :src="thumbSrc(photo)!"
              :alt="photo.title ?? 'Foto'"
              class="size-full object-cover transition duration-300 group-hover:scale-[1.03]"
              :class="{ 'pointer-events-none': reorderMode }"
            />
            <div
              v-else
              class="flex size-full items-center justify-center px-3 text-center text-xs text-muted-foreground"
            >
              {{ previewPlaceholder(photo) }}
            </div>

            <div v-if="!reorderMode" class="absolute left-2 top-2 z-10">
              <Checkbox
                :model-value="selectedIds.has(photo.id)"
                :disabled="deleting"
                class="admin-photo-check"
                :aria-label="`Selecionar ${photo.title ?? 'foto'}`"
                @update:model-value="toggleSelect(photo.id, $event === true)"
              />
            </div>
            <div
              v-else
              class="absolute left-2 top-2 z-10 rounded bg-background/90 px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
              data-testid="reorder-handle"
            >
              {{ index + 1 }}
            </div>

            <span
              v-if="coverPhotoId === photo.id"
              class="absolute right-2 top-2 z-10 rounded bg-foreground px-1.5 py-0.5 text-[10px] font-medium text-background"
              data-testid="cover-badge"
            >
              Capa
            </span>

            <button
              v-else-if="!reorderMode"
              type="button"
              class="absolute inset-x-0 bottom-0 z-10 bg-background/85 py-1.5 text-center text-[11px] font-medium text-foreground opacity-0 transition group-hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              :disabled="coverSaving || deleting || !thumbSrc(photo)"
              data-testid="set-cover"
              @click="setAsCover(photo)"
            >
              Definir como capa
            </button>
          </div>

          <div class="space-y-2 p-3">
            <div class="min-w-0">
              <p class="truncate text-sm font-medium">{{ photo.title ?? '(sem título)' }}</p>
              <div v-if="!reorderMode" class="mt-1.5 flex flex-wrap gap-1">
                <Badge data-testid="status-media" :variant="badgeVariantFor(photo.mediaStatus)" class="text-[10px]">
                  {{ MEDIA_LABEL[photo.mediaStatus] }}
                </Badge>
                <Badge data-testid="status-faces" :variant="badgeVariantFor(photo.facesStatus)" class="text-[10px]">
                  {{ FACE_LABEL[photo.facesStatus] }}
                </Badge>
                <Badge data-testid="status-tags" :variant="badgeVariantFor(photo.tagsStatus)" class="text-[10px]">
                  {{ TAG_LABEL[photo.tagsStatus] }}
                </Badge>
              </div>
            </div>
            <p
              v-if="!reorderMode && photo.processingError"
              class="line-clamp-2 text-xs text-destructive"
            >
              {{ photo.processingError }}
            </p>
            <div v-if="!reorderMode" class="admin-photo-actions">
              <Button
                as-child
                size="icon-xs"
                variant="outline"
                class="admin-photo-action"
                :title="'Editar'"
              >
                <RouterLink
                  :to="{ name: 'admin-photo-edit', params: { id: photo.id } }"
                  :aria-label="`Editar ${photo.title ?? 'foto'}`"
                >
                  <Pencil />
                </RouterLink>
              </Button>
              <Button
                type="button"
                size="icon-xs"
                variant="outline"
                class="admin-photo-action admin-btn-retry"
                :disabled="reprocessing.has(photo.id) || deleting"
                :aria-label="reprocessing.has(photo.id) ? 'Reprocessando' : 'Tentar de novo'"
                :title="reprocessing.has(photo.id) ? 'Reprocessando…' : 'Tentar de novo'"
                data-testid="reprocess-photo"
                @click="reprocess(photo)"
              >
                <RefreshCw :class="{ 'animate-spin': reprocessing.has(photo.id) }" />
              </Button>
            </div>
          </div>
        </article>
      </div>
      <PaginationBar
        v-if="!reorderMode"
        :page="photosPage"
        :total="photosTotal"
        :per-page="photosPerPage"
        @update:page="setPhotosPage"
      />
      </template>
    </template>

    <AlbumFormDialog
      v-model:open="formDialogOpen"
      :editing-id="editingId"
      :album="editingId === 'new' ? null : editingAlbum"
      :create-parent-id="props.albumId"
      :show-parent-select="editingId !== 'new'"
      @saved="load"
    />

    <Dialog :open="deletingAlbum" @update:open="(open) => { if (!open) closeDeleteAlbumDialog() }">
      <DialogContent class="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Excluir álbum?</DialogTitle>
          <DialogDescription>
            Excluir “{{ albumMeta?.title }}” e todos os seus subálbuns e fotos? Esta ação não pode ser desfeita.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter class="gap-2 sm:gap-2">
          <Button
            type="button"
            variant="outline"
            :disabled="deletingAlbumInProgress"
            @click="closeDeleteAlbumDialog"
          >
            Cancelar
          </Button>
          <Button
            type="button"
            variant="destructive"
            class="admin-btn-danger-solid"
            :disabled="deletingAlbumInProgress"
            @click="confirmDeleteAlbum"
          >
            {{ deletingAlbumInProgress ? 'Excluindo…' : 'Excluir álbum' }}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <PhotoMoveDialog
      :open="moveOpen"
      :photo-ids="[...selectedIds]"
      :exclude-album-id="props.albumId"
      @update:open="(open) => (moveOpen = open)"
      @moved="onPhotosMoved"
    />

    <Dialog :open="deleteTarget !== null" @update:open="(open) => { if (!open) closeDeleteDialog() }">
      <DialogContent class="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Excluir fotos selecionadas?</DialogTitle>
          <DialogDescription>
            Excluir {{ selectedCount }} fotos selecionadas? Esta ação não pode ser desfeita.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter class="gap-2 sm:gap-2">
          <Button type="button" variant="outline" :disabled="deleting" @click="closeDeleteDialog">Cancelar</Button>
          <Button type="button" variant="destructive" class="admin-btn-danger-solid" :disabled="deleting" @click="confirmDelete">
            {{ deleting ? 'Excluindo…' : 'Excluir fotos' }}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </section>
</template>
