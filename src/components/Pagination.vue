<script setup lang="ts">
import { num } from "@/format";
import Icon from "./Icon.vue";

const props = defineProps<{ meta: { page: number; per_page: number; total: number; pages: number } }>();
const emit = defineEmits<{ go: [page: number] }>();

const go = (p: number) => emit("go", Math.min(Math.max(1, p), props.meta.pages));
</script>

<template>
  <div class="flex items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 text-sm text-slate-600">
    <p>
      <template v-if="meta.total">
        <span class="font-semibold text-slate-900">{{ num((meta.page - 1) * meta.per_page + 1) }}–{{ num(Math.min(meta.page * meta.per_page, meta.total)) }}</span>
        of {{ num(meta.total) }}
      </template>
      <template v-else>No results</template>
    </p>
    <div class="flex items-center gap-1">
      <button type="button" class="btn-ghost px-2 py-1.5" :disabled="meta.page <= 1" aria-label="Previous page" @click="go(meta.page - 1)">
        <Icon name="chevronLeft" class="h-4 w-4" />
      </button>
      <span class="px-2 tabular-nums">{{ meta.page }} / {{ meta.pages }}</span>
      <button type="button" class="btn-ghost px-2 py-1.5" :disabled="meta.page >= meta.pages" aria-label="Next page" @click="go(meta.page + 1)">
        <Icon name="chevronRight" class="h-4 w-4" />
      </button>
    </div>
  </div>
</template>
