<script setup lang="ts">
import { computed } from "vue";
import { label } from "@/format";

const props = defineProps<{ value: string }>();

// One color per meaning, used for every status in the app.
const tones: Record<string, string> = {
  active: "bg-emerald-50 text-emerald-700 ring-emerald-600/20",
  verified: "bg-emerald-50 text-emerald-700 ring-emerald-600/20",
  completed: "bg-emerald-50 text-emerald-700 ring-emerald-600/20",
  enabled: "bg-emerald-50 text-emerald-700 ring-emerald-600/20",
  pending: "bg-amber-50 text-amber-800 ring-amber-600/25",
  scheduled: "bg-sky-50 text-sky-700 ring-sky-600/20",
  suspended: "bg-rose-50 text-rose-700 ring-rose-600/20",
  rejected: "bg-rose-50 text-rose-700 ring-rose-600/20",
  failed: "bg-rose-50 text-rose-700 ring-rose-600/20",
  self_excluded: "bg-violet-50 text-violet-700 ring-violet-600/20",
  paused: "bg-slate-100 text-slate-600 ring-slate-500/20",
  expired: "bg-slate-100 text-slate-600 ring-slate-500/20",
  disabled: "bg-slate-100 text-slate-600 ring-slate-500/20",
};
const tone = computed(() => tones[props.value] ?? "bg-slate-100 text-slate-700 ring-slate-500/20");
</script>

<template>
  <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset" :class="tone">
    <span class="h-1.5 w-1.5 rounded-full bg-current opacity-70" aria-hidden="true" />{{ label(value) }}
  </span>
</template>
