<script setup lang="ts">
// Loading, error and empty states shared by every list.
defineProps<{ loading: boolean; error: string | null; empty: boolean; emptyText?: string }>();
defineEmits<{ retry: [] }>();
</script>

<template>
  <div v-if="error" class="px-4 py-12 text-center">
    <p class="text-sm font-semibold text-rose-700">{{ error }}</p>
    <button type="button" class="btn-ghost mt-3" @click="$emit('retry')">Try again</button>
  </div>
  <div v-else-if="loading && empty" class="space-y-3 p-4" aria-label="Loading">
    <div v-for="i in 6" :key="i" class="h-10 animate-pulse rounded-lg bg-slate-100" />
  </div>
  <div v-else-if="empty" class="px-4 py-12 text-center text-sm text-slate-500">
    {{ emptyText ?? "Nothing matches these filters." }}
    <slot name="empty-action" />
  </div>
  <slot v-else />
</template>
