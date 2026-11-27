<script setup lang="ts">
import { ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { ApiError } from "@/api";
import { useAuth } from "@/stores/auth";

const auth = useAuth();
const router = useRouter();
const route = useRoute();

const email = ref("");
const password = ref("");
const error = ref<string | null>(auth.sessionExpired ? "Your session expired. Please sign in again." : null);
const busy = ref(false);

const demoAccounts = [
  { role: "Admin", email: "admin@astraspin.demo", note: "Everything, including staff and promo codes" },
  { role: "Support", email: "support@astraspin.demo", note: "Players, KYC, withdrawals, adjustments up to ₱5,000" },
  { role: "Viewer", email: "viewer@astraspin.demo", note: "Read-only" },
];

async function submit() {
  if (!email.value || !password.value) {
    error.value = "Enter your email and password.";
    return;
  }
  busy.value = true;
  error.value = null;
  try {
    await auth.login(email.value, password.value);
    const next = typeof route.query.next === "string" && route.query.next.startsWith("/") ? route.query.next : "/";
    router.replace(next);
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : "Couldn't sign in.";
  } finally {
    busy.value = false;
  }
}

function useDemo(account: string) {
  email.value = account;
  password.value = "demo1234";
  submit();
}
</script>

<template>
  <div class="grid min-h-screen lg:grid-cols-[1fr_1.1fr]">
    <!-- Brand panel -->
    <div class="relative hidden overflow-hidden bg-night-900 p-12 text-white lg:flex lg:flex-col lg:justify-between">
      <div class="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-gold-400/10 blur-3xl" />
      <div class="absolute -bottom-32 left-10 h-96 w-96 rounded-full bg-indigo-500/10 blur-3xl" />
      <div class="relative flex items-center gap-3">
        <svg viewBox="0 0 32 32" class="h-10 w-10" aria-hidden="true"><rect width="32" height="32" rx="8" fill="#1f2742" /><path d="M16 5l3.2 7 7.6.8-5.7 5.1 1.7 7.5L16 21.5l-6.8 3.9 1.7-7.5-5.7-5.1 7.6-.8z" fill="#f5b301" /></svg>
        <p class="text-xl font-bold">Astra<span class="text-gold-400">Spin</span> <span class="font-medium text-slate-400">Back Office</span></p>
      </div>
      <div class="relative max-w-md">
        <h1 class="text-4xl font-bold leading-tight tracking-tight">Run the casino from one place.</h1>
        <p class="mt-4 text-slate-400">Players, KYC, withdrawals, games and promo codes, with every change recorded in an audit log and each role seeing only what it's allowed to.</p>
        <ul class="mt-8 space-y-2 text-sm text-slate-300">
          <li>• Vue 3, TypeScript, Pinia and Vue Router</li>
          <li>• PHP 8 REST API with PDO and SQLite</li>
          <li>• Role-based access checked on the server</li>
        </ul>
      </div>
      <p class="relative text-xs text-slate-500">Portfolio demo by Alfie Deligero. Made-up data, no real money.</p>
    </div>

    <!-- Form -->
    <div class="flex items-center justify-center px-5 py-10 sm:px-10">
      <div class="w-full max-w-sm">
        <p class="mb-8 text-lg font-bold text-night-900 lg:hidden">Astra<span class="text-gold-500">Spin</span> <span class="font-medium text-slate-400">Back Office</span></p>
        <h2 class="text-2xl font-bold tracking-tight text-night-900">Sign in</h2>
        <p class="mt-1 text-sm text-slate-500">Use a demo account below, or type one in. The password is <code class="rounded bg-slate-100 px-1 font-semibold text-slate-700">demo1234</code>.</p>

        <form class="mt-6 space-y-4" novalidate @submit.prevent="submit">
          <div>
            <label for="email" class="label">Email</label>
            <input id="email" v-model="email" type="email" autocomplete="username" class="input" placeholder="you@astraspin.demo" />
          </div>
          <div>
            <label for="password" class="label">Password</label>
            <input id="password" v-model="password" type="password" autocomplete="current-password" class="input" />
          </div>
          <p v-if="error" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700" role="alert">{{ error }}</p>
          <button type="submit" class="btn-primary w-full py-2.5" :disabled="busy">{{ busy ? "Signing in…" : "Sign in" }}</button>
        </form>

        <div class="mt-8">
          <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Try a role</p>
          <div class="space-y-2">
            <button
              v-for="a in demoAccounts"
              :key="a.role"
              type="button"
              class="flex w-full items-center justify-between gap-3 rounded-xl bg-white px-4 py-3 text-left ring-1 ring-slate-200 transition hover:ring-gold-400 disabled:opacity-50"
              :disabled="busy"
              @click="useDemo(a.email)"
            >
              <span>
                <span class="block text-sm font-semibold text-slate-900">{{ a.role }}</span>
                <span class="block text-xs text-slate-500">{{ a.note }}</span>
              </span>
              <span class="text-xs font-semibold text-indigo-600">Sign in →</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
