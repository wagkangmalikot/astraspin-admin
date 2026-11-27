<script setup lang="ts">
import PageHeader from "@/components/PageHeader.vue";
import Pagination from "@/components/Pagination.vue";
import States from "@/components/States.vue";
import { useList } from "@/composables/useList";
import { dateTime, label } from "@/format";
import type { AuditEntry } from "@/types";

const { filters, rows, meta, loading, error, load } = useList<AuditEntry>("/audit", { target: "" });

const targetLink = (a: AuditEntry) => (a.target_type === "player" && a.target_id ? `/players/${a.target_id}` : a.target_type === "promo" ? "/promos" : a.target_type === "game" ? "/games" : "/staff");
const actionTone: Record<string, string> = {
  wallet: "bg-gold-400/15 text-gold-500",
  withdrawal: "bg-indigo-50 text-indigo-700",
  player: "bg-sky-50 text-sky-700",
  game: "bg-emerald-50 text-emerald-700",
  promo: "bg-pink-50 text-pink-700",
  staff: "bg-slate-100 text-slate-700",
};
</script>

<template>
  <PageHeader title="Audit log" subtitle="Every change made by staff, newest first. Entries can't be edited or deleted.">
    <select v-model="filters.target" class="input w-auto" aria-label="Filter by area">
      <option value="">All areas</option>
      <option value="player">Players</option>
      <option value="game">Games</option>
      <option value="promo">Promo codes</option>
      <option value="staff">Staff</option>
    </select>
  </PageHeader>

  <div class="card overflow-hidden">
    <States :loading="loading" :error="error" :empty="!rows.length" empty-text="No changes recorded yet." @retry="load">
      <ul class="divide-y divide-slate-100" :class="{ 'opacity-60': loading }">
        <li v-for="a in rows" :key="a.id" class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:gap-4">
          <span class="w-36 shrink-0 text-xs text-slate-500 tabular-nums">{{ dateTime(a.created_at) }}</span>
          <span class="w-fit shrink-0 rounded-md px-2 py-0.5 font-mono text-[11px] font-semibold" :class="actionTone[a.action.split('.')[0]]">{{ a.action }}</span>
          <p class="min-w-0 flex-1 text-sm text-slate-700">
            <span class="font-semibold text-slate-900">{{ a.staff_name }}</span>
            <span class="text-slate-400"> ({{ label(a.staff_role ?? "") }})</span>
            · {{ a.details }}
          </p>
          <RouterLink :to="targetLink(a)" class="shrink-0 text-xs font-semibold text-indigo-600 hover:underline">
            {{ label(a.target_type) }}{{ a.target_id && a.target_type === "player" ? ` #${a.target_id}` : "" }}
          </RouterLink>
        </li>
      </ul>
      <Pagination :meta="meta" @go="(p) => (filters.page = String(p))" />
    </States>
  </div>
</template>
