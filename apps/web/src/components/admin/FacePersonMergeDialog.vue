<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import type { AdminPerson, FaceSearchMatch } from '../../api/types'
import { useAdminPersonSearch } from '../../composables/useAdminPersonSearch'

export type FaceMergeTarget = {
  id: string
  name: string | null
  isNamed: boolean
  faceCount: number
  avatarCropPath: string | null
}

const props = defineProps<{
  open: boolean
  busy: boolean
  source: AdminPerson | null
  selected: FaceSearchMatch[]
}>()

const emit = defineEmits<{
  'update:open': [open: boolean]
  confirm: [target: FaceMergeTarget]
}>()

const {
  query,
  results,
  loading,
  search,
  clear,
} = useAdminPersonSearch(() => props.source?.id)

const target = ref<FaceMergeTarget | null>(null)
const searchOpen = ref(false)
const searchRoot = ref<HTMLElement | null>(null)
let searchTimer: ReturnType<typeof setTimeout> | null = null

const confirmDisabled = computed(() => props.busy || !target.value)

watch(
  () => props.open,
  (open) => {
    if (!open) return
    clear()
    searchOpen.value = false
    target.value = props.source
      ? {
          id: props.source.id,
          name: props.source.name,
          isNamed: props.source.isNamed,
          faceCount: props.source.faceCount,
          avatarCropPath: props.source.avatarCropPath,
        }
      : null
  },
)

function close() {
  if (!props.busy) emit('update:open', false)
}

function choose(next: FaceMergeTarget) {
  target.value = next
  searchOpen.value = false
}

function chooseSource() {
  if (!props.source) return
  choose({
    id: props.source.id,
    name: props.source.name,
    isNamed: props.source.isNamed,
    faceCount: props.source.faceCount,
    avatarCropPath: props.source.avatarCropPath,
  })
}

function chooseMatch(match: FaceSearchMatch) {
  choose({
    id: match.personId,
    name: match.name,
    isNamed: match.isNamed,
    faceCount: match.faceCount,
    avatarCropPath: match.avatarCropPath,
  })
}

function choosePerson(person: AdminPerson) {
  choose({
    id: person.id,
    name: person.name,
    isNamed: person.isNamed,
    faceCount: person.faceCount,
    avatarCropPath: person.avatarCropPath,
  })
}

function onSearchInput(event: Event) {
  query.value = (event.target as HTMLInputElement).value
  searchOpen.value = true
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(() => void search(), 200)
}

function onSearchFocus() {
  searchOpen.value = true
  if (searchTimer) clearTimeout(searchTimer)
  void search()
}

function onDocumentPointerDown(event: Event) {
  const root = searchRoot.value
  if (root && !root.contains(event.target as Node)) searchOpen.value = false
}

function confirm() {
  if (!target.value) return
  emit('confirm', target.value)
}

onMounted(() => {
  document.addEventListener('pointerdown', onDocumentPointerDown)
})

onUnmounted(() => {
  if (searchTimer) clearTimeout(searchTimer)
  document.removeEventListener('pointerdown', onDocumentPointerDown)
  clear()
})
</script>

<template>
  <Dialog :open="open" @update:open="(value) => !value && close()">
    <DialogContent data-testid="face-search-merge-dialog" class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Mesclar pessoas</DialogTitle>
        <DialogDescription>
          Escolha a pessoa que permanece. Os rostos das selecionadas passam para ela.
        </DialogDescription>
      </DialogHeader>

      <div class="grid gap-3">
        <p v-if="target" class="text-sm">
          Manter: <span class="font-medium">{{ target.name ?? 'Sem nome' }}</span>
        </p>
        <p v-else class="text-sm text-muted-foreground">Selecione a pessoa que permanece.</p>

        <Button
          v-if="source"
          type="button"
          size="sm"
          :variant="target?.id === source.id ? 'default' : 'outline'"
          data-testid="face-search-merge-keep-source"
          :disabled="busy"
          @click="chooseSource"
        >
          {{ source.name ?? 'Pessoa da busca' }}
        </Button>

        <div v-if="selected.length > 0" class="grid gap-2">
          <p class="text-xs text-muted-foreground">Selecionadas</p>
          <Button
            v-for="match in selected"
            :key="match.personId"
            type="button"
            size="sm"
            :variant="target?.id === match.personId ? 'default' : 'outline'"
            :data-testid="`face-search-merge-keep-${match.personId}`"
            :disabled="busy"
            @click="chooseMatch(match)"
          >
            {{ match.name ?? 'Sem nome' }}
          </Button>
        </div>

        <div class="grid gap-2">
          <Label for="face-search-merge-search">Ou buscar outra pessoa</Label>
          <div ref="searchRoot" class="relative">
            <Input
              id="face-search-merge-search"
              v-model="query"
              type="search"
              placeholder="Buscar pessoa nomeada…"
              autocomplete="off"
              data-testid="face-search-merge-search"
              :disabled="busy"
              @focus="onSearchFocus"
              @input="onSearchInput"
              @keydown.esc="searchOpen = false"
            />
            <ul
              v-if="searchOpen && results.length > 0"
              class="admin-suggestions"
              data-testid="face-search-merge-suggestions"
            >
              <li v-for="person in results" :key="person.id">
                <button
                  type="button"
                  class="admin-suggestion"
                  data-testid="face-search-merge-suggestion"
                  :disabled="busy"
                  @click="choosePerson(person)"
                >
                  {{ person.name }}
                </button>
              </li>
            </ul>
          </div>
          <p v-if="loading" class="text-xs text-muted-foreground">Buscando…</p>
        </div>
      </div>

      <DialogFooter>
        <Button type="button" variant="outline" :disabled="busy" @click="close">Cancelar</Button>
        <Button
          type="button"
          :disabled="confirmDisabled"
          data-testid="face-search-merge-confirm"
          @click="confirm"
        >
          {{ busy ? 'Mesclando…' : 'Mesclar' }}
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
