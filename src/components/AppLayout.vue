<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useAuth } from "@/stores/auth";
import { useToast } from "@/stores/toast";
import type { Permission } from "@/types";
import Icon, { type IconName } from "./Icon.vue";

const auth = useAuth();
const route = useRoute();
const router = useRouter();
const toast = useToast();
const menuOpen = ref(false);

const nav: { to: string; label: string; icon: IconName; permission: Permission }[] = [
  { to: "/", label: "Dashboard", icon: "chart", permission: "dashboard.view" },
  { to: "/players", label: "Players", icon: "users", permission: "players.view" },
  { to: "/transactions", label: "Transactions", icon: "swap", permission: "transactions.view" },
  { to: "/games", label: "Games", icon: "grid", permission: "games.view" },
  { to: "/promos", label: "Promo codes", icon: "tag", permission: "promos.view" },
  { to: "/staff", label: "Staff & roles", icon: "shield", permission: "staff.view" },
  { to: "/audit", label: "Audit log", icon: "list", permission: "audit.view" },
];
const visibleNav = computed(() => nav.filter((n) => auth.can(n.permission)));

function isActive(to: string) {
  return to === "/" ? route.path === "/" : route.path.startsWith(to);
}

watch(() => route.fullPath, () => (menuOpen.value = false));

// The router sends people here with ?denied=Page when their role can't open a page.
watch(
  () => route.query.denied,
  (page) => {
    if (typeof page === "string") {
      toast.show(`Your role doesn't have access to ${page}.`, "error");
      router.replace({ query: {} });
    }
  },
  { immediate: true },
);

const roleStyle: Record<string, string> = {
  admin: "bg-gold-400/15 text-gold-300 ring-gold-400/30",
  support: "bg-sky-400/15 text-sky-300 ring-sky-400/30",
  viewer: "bg-slate-400/15 text-slate-300 ring-slate-400/30",
};

function signOut() {
  auth.logout();
  router.push("/login");
}
</script>

<template>
  <div class="min-h-screen lg:pl-64">
    <!-- Sidebar: fixed on desktop, slide-in drawer on phones -->
    <div v-if="menuOpen" class="fixed inset-0 z-30 bg-night-950/60 lg:hidden" @click="menuOpen = false" />
    <aside
      class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-night-900 text-slate-300 transition-transform lg:translate-x-0"
      :class="menuOpen ? 'translate-x-0' : '-translate-x-full'"
    >
      <div class="flex h-16 items-center gap-2.5 px-5">
        <svg viewBox="0 0 32 32" class="h-8 w-8" aria-hidden="true"><rect width="32" height="32" rx="8" fill="#1f2742" /><path d="M16 5l3.2 7 7.6.8-5.7 5.1 1.7 7.5L16 21.5l-6.8 3.9 1.7-7.5-5.7-5.1 7.6-.8z" fill="#f5b301" /></svg>
        <div class="leading-tight">
          <p class="font-bold text-white">Astra<span class="text-gold-400">Spin</span></p>
          <p class="text-[10px] font-semibold uppercase tracking-[0.2em] text-slate-500">Back office</p>
        </div>
      </div>

      <nav class="mt-2 flex-1 space-y-0.5 px-3" aria-label="Main">
        <RouterLink
          v-for="item in visibleNav"
          :key="item.to"
          :to="item.to"
          class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition"
          :class="isActive(item.to) ? 'bg-night-700 text-white' : 'hover:bg-night-800 hover:text-white'"
          :aria-current="isActive(item.to) ? 'page' : undefined"
        >
          <Icon :name="item.icon" class="h-[18px] w-[18px]" :class="isActive(item.to) ? 'text-gold-400' : 'text-slate-500'" />
          {{ item.label }}
        </RouterLink>
      </nav>

      <div class="m-3 rounded-xl bg-night-800 p-3">
        <div class="flex items-center gap-3">
          <div class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-night-700 text-sm font-bold text-white">
            {{ auth.staff?.name.split(" ").map((p) => p[0]).join("") }}
          </div>
          <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-white">{{ auth.staff?.name }}</p>
            <span class="mt-0.5 inline-block rounded px-1.5 py-px text-[10px] font-bold uppercase tracking-wider ring-1" :class="roleStyle[auth.staff?.role ?? 'viewer']">
              {{ auth.staff?.role }}
            </span>
          </div>
        </div>
        <button type="button" class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg py-1.5 text-xs font-semibold text-slate-400 ring-1 ring-night-700 hover:text-white" @click="signOut">
          <Icon name="logout" class="h-4 w-4" /> Sign out
        </button>
      </div>
    </aside>

    <!-- Top bar on phones -->
    <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur lg:hidden">
      <button type="button" class="-ml-1 rounded-lg p-1.5 text-slate-600 hover:bg-slate-100" aria-label="Open menu" @click="menuOpen = true">
        <Icon name="menu" class="h-6 w-6" />
      </button>
      <p class="font-bold text-night-900">Astra<span class="text-gold-500">Spin</span> <span class="font-medium text-slate-400">· {{ route.meta.title }}</span></p>
    </header>

    <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
      <div class="mb-5 flex items-center gap-2 rounded-xl bg-amber-50 px-3.5 py-2 text-xs text-amber-900 ring-1 ring-amber-200">
        <Icon name="info" class="h-4 w-4 shrink-0 text-amber-600" />
        Portfolio demo with made-up data. Changes are real but the database resets every few hours.
      </div>
      <RouterView :key="route.path" />
    </main>
  </div>
</template>
