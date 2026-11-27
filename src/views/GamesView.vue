<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { api, ApiError } from "@/api";
import Icon from "@/components/Icon.vue";
import PageHeader from "@/components/PageHeader.vue";
import { label, num, peso } from "@/format";
import { useAuth } from "@/stores/auth";
import { useToast } from "@/stores/toast";
import type { Game } from "@/types";

const auth = useAuth();
const toast = useToast();
const games = ref<Game[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);
const category = ref("all");
const saving = ref<number | null>(null);

onMounted(async () => {
  try {
    games.value = (await api<{ data: Game[] }>("/games")).data;
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : "Couldn't load games.";
  } finally {
    loading.value = false;
  }
});

const categories = computed(() => ["all", ...new Set(games.value.map((g) => g.category))]);
const shown = computed(() => (category.value === "all" ? games.value : games.value.filter((g) => g.category === category.value)));
const enabledCount = computed(() => games.value.filter((g) => g.enabled).length);

/** Optimistic update: flip the switch now, and put it back if the server says no. */
async function toggle(game: Game, field: "enabled" | "featured") {
  const before = game[field];
  game[field] = !before;
  saving.value = game.id;
  try {
    await api(`/games/${game.id}`, { method: "PATCH", body: { [field]: game[field] } });
    toast.show(`${game.name} ${field === "enabled" ? (game.enabled ? "is live in the lobby" : "is hidden from the lobby") : game.featured ? "is featured" : "is no longer featured"}.`);
  } catch (e) {
    game[field] = before;
    toast.show(e instanceof ApiError ? e.message : "Couldn't save.", "error");
  } finally {
    saving.value = null;
  }
}
</script>

<template>
  <PageHeader title="Games" :subtitle="`${enabledCount} of ${games.length} games live in the lobby`" />

  <div class="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="Category">
    <button
      v-for="c in categories"
      :key="c"
      type="button"
      role="tab"
      :aria-selected="category === c"
      class="rounded-full px-3.5 py-1.5 text-sm font-semibold ring-1 transition"
      :class="category === c ? 'bg-night-900 text-white ring-night-900' : 'bg-white text-slate-600 ring-slate-300 hover:bg-slate-50'"
      @click="category = c"
    >
      {{ c === "all" ? "All" : label(c) }}
    </button>
  </div>

  <p v-if="!auth.can('games.update')" class="mb-4 flex items-center gap-2 text-sm text-slate-500"><Icon name="lock" class="h-4 w-4" />Your role can view games but not change them.</p>

  <div v-if="error" class="card p-8 text-center font-semibold text-rose-700">{{ error }}</div>
  <div v-else class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
    <template v-if="loading"><div v-for="i in 6" :key="i" class="card h-36 animate-pulse bg-slate-100" /></template>
    <article v-for="g in shown" :key="g.id" class="card p-4 transition" :class="{ 'opacity-60': !g.enabled }">
      <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
          <h2 class="flex items-center gap-1.5 truncate font-semibold text-slate-900">
            {{ g.name }}
            <Icon v-if="g.featured" name="star" class="h-4 w-4 shrink-0 fill-gold-400 text-gold-400" />
          </h2>
          <p class="truncate text-xs text-slate-500">{{ g.provider }} · {{ label(g.category) }}</p>
        </div>
        <!-- Switch -->
        <button
          type="button"
          role="switch"
          :aria-checked="g.enabled"
          :aria-label="`Show ${g.name} in the lobby`"
          :disabled="!auth.can('games.update') || saving === g.id"
          class="relative h-6 w-11 shrink-0 rounded-full transition disabled:cursor-not-allowed"
          :class="g.enabled ? 'bg-emerald-500' : 'bg-slate-300'"
          @click="toggle(g, 'enabled')"
        >
          <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :class="g.enabled ? 'left-[22px]' : 'left-0.5'" />
        </button>
      </div>
      <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
        <div class="rounded-lg bg-slate-50 py-2"><dt class="text-[11px] text-slate-500">RTP</dt><dd class="text-sm font-semibold">{{ g.rtp }}%</dd></div>
        <div class="rounded-lg bg-slate-50 py-2"><dt class="text-[11px] text-slate-500">Rounds · 30d</dt><dd class="text-sm font-semibold">{{ num(g.plays_30d) }}</dd></div>
        <div class="rounded-lg bg-slate-50 py-2"><dt class="text-[11px] text-slate-500">Wagered</dt><dd class="truncate px-1 text-sm font-semibold">{{ peso(g.wagered_30d).replace(".00", "") }}</dd></div>
      </dl>
      <button
        v-if="auth.can('games.update')"
        type="button"
        class="mt-3 w-full rounded-lg py-1.5 text-xs font-semibold ring-1 transition disabled:opacity-50"
        :class="g.featured ? 'text-gold-500 ring-gold-400/50 hover:bg-gold-400/10' : 'text-slate-500 ring-slate-200 hover:bg-slate-50'"
        :disabled="saving === g.id || !g.enabled"
        @click="toggle(g, 'featured')"
      >
        {{ g.featured ? "★ Featured in lobby" : "Feature in lobby" }}
      </button>
    </article>
  </div>
</template>
