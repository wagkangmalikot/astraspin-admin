<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue";
import Icon from "./Icon.vue";

defineProps<{ title: string; description?: string }>();
const emit = defineEmits<{ close: [] }>();
const panel = ref<HTMLElement | null>(null);
let lastFocus: Element | null = null;

function onKey(e: KeyboardEvent) {
  if (e.key === "Escape") emit("close");
  // Keep Tab inside the dialog.
  if (e.key === "Tab" && panel.value) {
    const items = panel.value.querySelectorAll<HTMLElement>("button, input, select, textarea, a[href]");
    const first = items[0];
    const last = items[items.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last?.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first?.focus();
    }
  }
}

onMounted(async () => {
  lastFocus = document.activeElement;
  document.addEventListener("keydown", onKey);
  document.body.style.overflow = "hidden";
  await nextTick();
  panel.value?.querySelector<HTMLElement>("input, select, textarea, button:not([aria-label='Close'])")?.focus();
});
onBeforeUnmount(() => {
  document.removeEventListener("keydown", onKey);
  document.body.style.overflow = "";
  (lastFocus as HTMLElement | null)?.focus?.();
});
</script>

<template>
  <Teleport to="body">
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-night-950/50 p-0 sm:items-center sm:p-4" @mousedown.self="emit('close')">
      <div ref="panel" role="dialog" aria-modal="true" :aria-label="title" class="max-h-[92vh] w-full overflow-y-auto rounded-t-2xl bg-white shadow-xl sm:max-w-lg sm:rounded-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
          <div>
            <h2 class="text-base font-semibold text-slate-900">{{ title }}</h2>
            <p v-if="description" class="mt-0.5 text-sm text-slate-500">{{ description }}</p>
          </div>
          <button type="button" class="-mr-1 rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Close" @click="emit('close')">
            <Icon name="x" class="h-5 w-5" />
          </button>
        </div>
        <div class="px-5 py-4">
          <slot />
        </div>
      </div>
    </div>
  </Teleport>
</template>
