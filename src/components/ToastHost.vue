<script setup lang="ts">
import { useToast } from "@/stores/toast";
import Icon from "./Icon.vue";

const toast = useToast();
</script>

<template>
  <div class="pointer-events-none fixed inset-x-0 bottom-4 z-[60] flex flex-col items-center gap-2 px-4" aria-live="polite">
    <TransitionGroup enter-from-class="translate-y-2 opacity-0" leave-to-class="opacity-0" enter-active-class="transition" leave-active-class="transition">
      <div
        v-for="t in toast.items"
        :key="t.id"
        class="pointer-events-auto flex max-w-md items-center gap-2.5 rounded-xl px-4 py-2.5 text-sm font-medium text-white shadow-lg"
        :class="t.kind === 'success' ? 'bg-night-900' : 'bg-rose-600'"
        role="status"
      >
        <Icon :name="t.kind === 'success' ? 'check' : 'info'" class="h-4 w-4 shrink-0" :class="t.kind === 'success' ? 'text-emerald-400' : 'text-white'" />
        {{ t.text }}
        <button type="button" class="ml-1 opacity-60 hover:opacity-100" aria-label="Dismiss" @click="toast.dismiss(t.id)"><Icon name="x" class="h-4 w-4" /></button>
      </div>
    </TransitionGroup>
  </div>
</template>
