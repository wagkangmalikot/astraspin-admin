<script setup lang="ts">
import { computed, ref } from "vue";
import { date, peso, pesoCompact } from "@/format";

// A two-series area chart drawn as SVG paths. No chart library: it maps each value to an x/y point.
const props = defineProps<{ rows: { date: string; deposits: number; withdrawals: number }[] }>();

const W = 640;
const H = 220;
const PAD = { top: 12, right: 8, bottom: 24, left: 48 };
const hover = ref<number | null>(null);

const max = computed(() => {
  const m = Math.max(1, ...props.rows.map((r) => Math.max(r.deposits, r.withdrawals)));
  const step = 10 ** Math.floor(Math.log10(m));
  return Math.ceil(m / step) * step; // round up to a tidy axis value
});
const x = (i: number) => PAD.left + (i / Math.max(1, props.rows.length - 1)) * (W - PAD.left - PAD.right);
const y = (v: number) => PAD.top + (1 - v / max.value) * (H - PAD.top - PAD.bottom);

function line(key: "deposits" | "withdrawals") {
  return props.rows.map((r, i) => `${i ? "L" : "M"}${x(i).toFixed(1)},${y(r[key]).toFixed(1)}`).join("");
}
const area = (key: "deposits" | "withdrawals") => `${line(key)}L${x(props.rows.length - 1)},${y(0)}L${x(0)},${y(0)}Z`;
const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => f * max.value));

function onMove(e: PointerEvent) {
  const svg = e.currentTarget as SVGSVGElement;
  const box = svg.getBoundingClientRect();
  const px = ((e.clientX - box.left) / box.width) * W;
  const i = Math.round(((px - PAD.left) / (W - PAD.left - PAD.right)) * (props.rows.length - 1));
  hover.value = Math.min(Math.max(0, i), props.rows.length - 1);
}
const hovered = computed(() => (hover.value === null ? null : props.rows[hover.value]));
</script>

<template>
  <div class="relative">
    <svg :viewBox="`0 0 ${W} ${H}`" class="h-auto w-full touch-none select-none" role="img" aria-label="Deposits and withdrawals per day, last 30 days" @pointermove="onMove" @pointerleave="hover = null">
      <defs>
        <linearGradient id="dep" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#6366f1" stop-opacity="0.25" /><stop offset="1" stop-color="#6366f1" stop-opacity="0" /></linearGradient>
      </defs>
      <g v-for="t in ticks" :key="t">
        <line :x1="PAD.left" :x2="W - PAD.right" :y1="y(t)" :y2="y(t)" stroke="#e2e8f0" :stroke-dasharray="t ? '3 4' : undefined" />
        <text :x="PAD.left - 8" :y="y(t) + 4" text-anchor="end" class="fill-slate-400 text-[11px]">{{ pesoCompact(t) }}</text>
      </g>
      <text v-for="i in [0, Math.floor(rows.length / 2), rows.length - 1]" :key="i" :x="x(i)" :y="H - 6" :text-anchor="i === 0 ? 'start' : i === rows.length - 1 ? 'end' : 'middle'" class="fill-slate-400 text-[11px]">
        {{ rows[i] ? date(rows[i].date).replace(/, \d{4}/, "") : "" }}
      </text>
      <path :d="area('deposits')" fill="url(#dep)" />
      <path :d="line('deposits')" fill="none" stroke="#6366f1" stroke-width="2.25" stroke-linejoin="round" />
      <path :d="line('withdrawals')" fill="none" stroke="#f59e0b" stroke-width="2" stroke-linejoin="round" stroke-dasharray="5 4" />
      <g v-if="hover !== null && hovered">
        <line :x1="x(hover)" :x2="x(hover)" :y1="PAD.top" :y2="y(0)" stroke="#94a3b8" />
        <circle :cx="x(hover)" :cy="y(hovered.deposits)" r="4" fill="#6366f1" stroke="white" stroke-width="2" />
        <circle :cx="x(hover)" :cy="y(hovered.withdrawals)" r="4" fill="#f59e0b" stroke="white" stroke-width="2" />
      </g>
    </svg>
    <div
      v-if="hover !== null && hovered"
      class="pointer-events-none absolute top-0 rounded-lg bg-night-900 px-3 py-2 text-xs text-white shadow-lg"
      :style="{ left: `${(x(hover) / W) * 100}%`, transform: hover > rows.length / 2 ? 'translateX(calc(-100% - 12px))' : 'translateX(12px)' }"
    >
      <p class="font-semibold">{{ date(hovered.date) }}</p>
      <p class="mt-1"><span class="text-indigo-300">●</span> Deposits {{ peso(hovered.deposits) }}</p>
      <p><span class="text-amber-300">●</span> Withdrawals {{ peso(hovered.withdrawals) }}</p>
    </div>
  </div>
</template>
