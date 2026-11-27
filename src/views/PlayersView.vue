<script setup lang="ts">
import { useRouter } from "vue-router";
import Badge from "@/components/Badge.vue";
import Icon from "@/components/Icon.vue";
import PageHeader from "@/components/PageHeader.vue";
import Pagination from "@/components/Pagination.vue";
import States from "@/components/States.vue";
import { useList } from "@/composables/useList";
import { ago, date, peso } from "@/format";
import type { Player } from "@/types";

const router = useRouter();
const { filters, rows, meta, loading, error, load, reset } = useList<Player>("/players", {
  search: "",
  status: "",
  kyc: "",
  sort: "registered_at",
  dir: "desc",
});

const columns = [
  { key: "username", label: "Player", sortable: true },
  { key: "status", label: "Status" },
  { key: "kyc_status", label: "KYC" },
  { key: "vip_level", label: "VIP", sortable: true },
  { key: "balance", label: "Balance", sortable: true, right: true },
  { key: "registered_at", label: "Joined", sortable: true },
  { key: "last_login_at", label: "Last seen", sortable: true },
];

function sortBy(key: string) {
  if (filters.sort === key) filters.dir = filters.dir === "asc" ? "desc" : "asc";
  else Object.assign(filters, { sort: key, dir: key === "username" ? "asc" : "desc" });
}

const hasFilters = () => filters.search || filters.status || filters.kyc;
</script>

<template>
  <PageHeader title="Players" :subtitle="`${meta.total.toLocaleString()} players`" />

  <div class="card overflow-hidden">
    <div class="flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row sm:items-center">
      <div class="relative flex-1">
        <Icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input v-model="filters.search" type="search" class="input pl-9" placeholder="Search by username, name, email or #ID" aria-label="Search players" />
      </div>
      <div class="flex gap-2">
        <select v-model="filters.status" class="input w-auto" aria-label="Status">
          <option value="">All statuses</option>
          <option value="active">Active</option>
          <option value="suspended">Suspended</option>
          <option value="self_excluded">Self-excluded</option>
        </select>
        <select v-model="filters.kyc" class="input w-auto" aria-label="KYC">
          <option value="">All KYC</option>
          <option value="verified">Verified</option>
          <option value="pending">Pending</option>
          <option value="rejected">Rejected</option>
        </select>
      </div>
    </div>

    <States :loading="loading" :error="error" :empty="!rows.length" @retry="load">
      <template #empty-action>
        <button v-if="hasFilters()" type="button" class="ml-1 font-semibold text-indigo-600 hover:underline" @click="reset">Clear filters</button>
      </template>
      <div class="relative overflow-x-auto" :class="{ 'opacity-60 transition-opacity': loading }">
        <table class="min-w-full divide-y divide-slate-100">
          <thead class="bg-slate-50/70">
            <tr>
              <th v-for="c in columns" :key="c.key" class="th" :class="{ 'text-right': c.right }" :aria-sort="filters.sort === c.key ? (filters.dir === 'asc' ? 'ascending' : 'descending') : undefined">
                <button v-if="c.sortable" type="button" class="inline-flex items-center gap-1 uppercase hover:text-slate-800" @click="sortBy(c.key)">
                  {{ c.label }}
                  <Icon v-if="filters.sort === c.key" :name="filters.dir === 'asc' ? 'arrowUp' : 'arrowDown'" class="h-3 w-3" />
                </button>
                <template v-else>{{ c.label }}</template>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="p in rows" :key="p.id" class="cursor-pointer hover:bg-slate-50" @click="router.push(`/players/${p.id}`)">
              <td class="td">
                <RouterLink :to="`/players/${p.id}`" class="font-semibold text-slate-900 hover:text-indigo-600" @click.stop>{{ p.username }}</RouterLink>
                <p class="text-xs text-slate-500">{{ p.full_name }} · {{ p.region }} · #{{ p.id }}</p>
              </td>
              <td class="td"><Badge :value="p.status" /></td>
              <td class="td"><Badge :value="p.kyc_status" /></td>
              <td class="td">
                <span v-if="p.vip_level" class="inline-flex items-center gap-0.5 text-gold-500"><Icon v-for="i in p.vip_level" :key="i" name="star" class="h-3.5 w-3.5 fill-current" /></span>
                <span v-else class="text-slate-300">—</span>
              </td>
              <td class="td text-right font-semibold tabular-nums">{{ peso(p.balance) }}</td>
              <td class="td text-slate-600">{{ date(p.registered_at) }}</td>
              <td class="td text-slate-600">{{ ago(p.last_login_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination :meta="meta" @go="(p) => (filters.page = String(p))" />
    </States>
  </div>
</template>
