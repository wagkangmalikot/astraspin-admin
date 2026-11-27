<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { api, ApiError } from "@/api";
import Icon, { type IconName } from "@/components/Icon.vue";
import PageHeader from "@/components/PageHeader.vue";
import TrendChart from "@/components/TrendChart.vue";
import { ago, num, peso, pesoCompact } from "@/format";
import { useAuth } from "@/stores/auth";
import type { Dashboard } from "@/types";

const auth = useAuth();
const data = ref<Dashboard | null>(null);
const error = ref<string | null>(null);

async function load() {
  error.value = null;
  try {
    data.value = (await api<{ data: Dashboard }>("/dashboard")).data;
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : "Couldn't load the dashboard.";
  }
}
onMounted(load);

const greeting = computed(() => {
  const h = new Date().getHours();
  return h < 12 ? "Good morning" : h < 18 ? "Good afternoon" : "Good evening";
});

const kpis = computed(() => {
  const k = data.value?.kpi;
  if (!k) return [];
  const list: { label: string; value: string; sub: string; icon: IconName; tone: string }[] = [
    { label: "Deposits · 30 days", value: pesoCompact(k.deposits_30d), sub: peso(k.deposits_30d), icon: "arrowDown", tone: "bg-indigo-50 text-indigo-600" },
    { label: "Withdrawals · 30 days", value: pesoCompact(k.withdrawals_30d), sub: peso(k.withdrawals_30d), icon: "arrowUp", tone: "bg-amber-50 text-amber-600" },
    { label: "Gross gaming revenue", value: pesoCompact(k.ggr_30d), sub: "Bets minus wins, 30 days", icon: "wallet", tone: "bg-emerald-50 text-emerald-600" },
    { label: "Players", value: num(k.players), sub: `${num(k.new_players_30d)} new · ${num(k.active_24h)} active today`, icon: "users", tone: "bg-sky-50 text-sky-600" },
  ];
  return list;
});

const maxWagered = computed(() => Math.max(1, ...(data.value?.top_games ?? []).map((g) => g.wagered)));
const methodTotal = computed(() => (data.value?.deposit_methods ?? []).reduce((s, m) => s + m.total, 0) || 1);
const methodColors = ["bg-indigo-500", "bg-sky-400", "bg-amber-400", "bg-slate-400"];
</script>

<template>
  <PageHeader :title="`${greeting}, ${auth.staff?.name.split(' ')[0]}`" subtitle="Here's how AstraSpin is doing over the last 30 days." />

  <div v-if="error" class="card p-8 text-center">
    <p class="font-semibold text-rose-700">{{ error }}</p>
    <button type="button" class="btn-ghost mt-3" @click="load">Try again</button>
  </div>

  <template v-else>
    <!-- Things waiting on staff -->
    <div v-if="data && (data.kpi.pending_withdrawals || data.kpi.pending_kyc)" class="mb-6 grid gap-3 sm:grid-cols-2">
      <RouterLink
        v-if="auth.can('transactions.view')"
        to="/transactions?type=withdrawal&status=pending"
        class="flex items-center gap-3 rounded-xl bg-night-900 px-4 py-3 text-white transition hover:bg-night-800"
      >
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-gold-400/15 text-gold-400"><Icon name="clock" class="h-5 w-5" /></span>
        <span class="flex-1"><span class="block text-sm font-semibold">{{ data.kpi.pending_withdrawals }} withdrawals waiting for review</span><span class="text-xs text-slate-400">Approve or reject in Transactions</span></span>
        <Icon name="chevronRight" class="h-5 w-5 text-slate-500" />
      </RouterLink>
      <RouterLink to="/players?kyc=pending" class="flex items-center gap-3 rounded-xl bg-white px-4 py-3 ring-1 ring-slate-200 transition hover:ring-slate-300">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-amber-50 text-amber-600"><Icon name="shield" class="h-5 w-5" /></span>
        <span class="flex-1"><span class="block text-sm font-semibold text-slate-900">{{ data.kpi.pending_kyc }} players with KYC pending</span><span class="text-xs text-slate-500">Check documents and verify</span></span>
        <Icon name="chevronRight" class="h-5 w-5 text-slate-400" />
      </RouterLink>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <template v-if="data">
        <div v-for="k in kpis" :key="k.label" class="card p-5">
          <div class="flex items-center justify-between">
            <p class="text-sm font-medium text-slate-500">{{ k.label }}</p>
            <span class="grid h-8 w-8 place-items-center rounded-lg" :class="k.tone"><Icon :name="k.icon" class="h-4 w-4" /></span>
          </div>
          <p class="mt-3 text-3xl font-bold tracking-tight text-night-900 tabular-nums">{{ k.value }}</p>
          <p class="mt-1 text-xs text-slate-500">{{ k.sub }}</p>
        </div>
      </template>
      <div v-for="i in 4" v-else :key="i" class="card h-[126px] animate-pulse bg-slate-100" />
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-3">
      <section class="card min-w-0 p-5 xl:col-span-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-semibold text-night-900">Money in and out</h2>
          <div class="flex gap-4 text-xs text-slate-500">
            <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 rounded bg-indigo-500" />Deposits</span>
            <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 border-t-2 border-dashed border-amber-500" />Withdrawals</span>
          </div>
        </div>
        <div class="mt-4">
          <TrendChart v-if="data" :rows="data.daily" />
          <div v-else class="aspect-[64/22] animate-pulse rounded-lg bg-slate-100" />
        </div>
      </section>

      <section class="card min-w-0 p-5">
        <h2 class="font-semibold text-night-900">Deposit methods</h2>
        <template v-if="data">
          <div class="mt-4 flex h-3 overflow-hidden rounded-full bg-slate-100">
            <div v-for="(m, i) in data.deposit_methods" :key="m.method" :class="methodColors[i % 4]" :style="{ width: `${(m.total / methodTotal) * 100}%` }" :title="m.method" />
          </div>
          <ul class="mt-4 space-y-3">
            <li v-for="(m, i) in data.deposit_methods" :key="m.method" class="flex items-center gap-3 text-sm">
              <span class="h-2.5 w-2.5 rounded-full" :class="methodColors[i % 4]" />
              <span class="flex-1 text-slate-700">{{ m.method }}</span>
              <span class="text-slate-400">{{ Math.round((m.total / methodTotal) * 100) }}%</span>
              <span class="w-20 text-right font-semibold tabular-nums text-slate-900">{{ pesoCompact(m.total) }}</span>
            </li>
          </ul>
        </template>
      </section>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-2">
      <section class="card min-w-0 p-5">
        <div class="flex items-center justify-between">
          <h2 class="font-semibold text-night-900">Top games by amount wagered</h2>
          <RouterLink to="/games" class="text-xs font-semibold text-indigo-600 hover:underline">All games</RouterLink>
        </div>
        <ol v-if="data" class="mt-4 space-y-3.5">
          <li v-for="(g, i) in data.top_games" :key="g.name">
            <div class="flex items-baseline justify-between text-sm">
              <span class="font-medium text-slate-800"><span class="mr-2 text-slate-400">{{ i + 1 }}</span>{{ g.name }}</span>
              <span class="font-semibold tabular-nums">{{ peso(g.wagered) }}</span>
            </div>
            <div class="mt-1.5 h-1.5 rounded-full bg-slate-100">
              <div class="h-full rounded-full bg-gradient-to-r from-gold-500 to-gold-300" :style="{ width: `${(g.wagered / maxWagered) * 100}%` }" />
            </div>
          </li>
        </ol>
      </section>

      <section class="card min-w-0 p-5">
        <div class="flex items-center justify-between">
          <h2 class="font-semibold text-night-900">Recent staff activity</h2>
          <RouterLink v-if="auth.can('audit.view')" to="/audit" class="text-xs font-semibold text-indigo-600 hover:underline">Audit log</RouterLink>
        </div>
        <ul v-if="data" class="mt-3 divide-y divide-slate-100">
          <li v-for="a in data.recent_activity" :key="a.id" class="flex gap-3 py-2.5">
            <span class="mt-0.5 grid h-7 w-7 shrink-0 place-items-center rounded-full bg-slate-100 text-[11px] font-bold text-slate-600">
              {{ a.staff_name.split(" ").map((p) => p[0]).join("") }}
            </span>
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm text-slate-700"><span class="font-semibold text-slate-900">{{ a.staff_name }}</span> · {{ a.details }}</p>
              <p class="text-xs text-slate-400">{{ ago(a.created_at) }}</p>
            </div>
          </li>
        </ul>
      </section>
    </div>
  </template>
</template>
