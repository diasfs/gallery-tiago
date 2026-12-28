<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { usePageMeta } from '../composables/usePageMeta'

usePageMeta({
  title: 'Página não encontrada',
  robots: 'noindex,nofollow',
})
</script>

<template>
  <section class="not-found">
    <h1>404</h1>
    <p>Não encontramos essa página.</p>
    <RouterLink to="/">Voltar ao início</RouterLink>
  </section>
</template>

<style scoped>
.not-found {
  text-align: center;
  padding: 4rem 0;
}
</style>
