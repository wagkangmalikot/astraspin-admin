<script setup lang="ts">
import { computed, onMounted, reactive, ref } from "vue";
import { useRoute } from "vue-router";
import { api, ApiError } from "@/api";
import Badge from "@/components/Badge.vue";
import Icon from "@/components/Icon.vue";
import Modal from "@/components/Modal.vue";
import PageHeader from "@/components/PageHeader.vue";
import { ago, date, dateTime, label, peso } from "@/format";
import { useAuth } from "@/stores/auth";
import { useToast } from "@/stores/toast";
import type { KycStatus, PlayerDetail, PlayerStatus } from "@/types";

const route = useRoute();
const auth = useAuth();
const toast = useToast();
const id = Number(route.params.id);

const player = ref<PlayerDetail | null>(null);
const error = ref<string | null>(null);

async function load() {
  try {
    player.value = (await api<{ data: PlayerDetail }>(`/players/${id}`)).data;
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : "Couldn't load this player.";
  }
}
onMounted(load);

const adjustLimit = computed(() => (auth.staff?.role === "admin" ? 100000 : 5000));
const netDeposits = computed(() => (player.value ? player.value.totals.deposits - player.value.totals.withdrawals : 0));

// ---- Change status / KYC ----
const statusForm = reactive({ open: false, field: "status" as "status" | "kyc_status", value: "", reason: "", busy: false, errors: {} as Record<string, string> });
function openStatus(field: "status" | "kyc_status") {
  Object.assign(statusForm, { open: true, field, value: player.value?.[field] ?? "", reason: "", errors: {} });
}
async function saveStatus() {
  statusForm.busy = true;
  statusForm.errors = {};
  try {
    await api(`/players/${id}`, { method: "PATCH", body: { [statusForm.field]: statusForm.value, reason: statusForm.reason } });
    statusForm.open = false;
    toast.show(`${statusForm.field === "status" ? "Account status" : "KYC status"} updated.`);
    await load();
  } catch (e) {
    if (e instanceof ApiError) statusForm.errors = Object.keys(e.fields).length ? e.fields : { form: e.message };
  } finally {
    statusForm.busy = false;
  }
}
const statusOptions: Record<"status" | "kyc_status", (PlayerStatus | KycStatus)[]> = {
  status: ["active", "suspended", "self_excluded"],
  kyc_status: ["verified", "pending", "rejected"],
};

// ---- Balance adjustment ----
const adjust = reactive({ open: false, direction: "credit" as "credit" | "debit", amount: "", reason: "", busy: false, errors: {} as Record<string, string> });
function openAdjust() {
  Object.assign(adjust, { open: true, direction: "credit", amount: "", reason: "", errors: {} });
}
const newBalance = computed(() => {
  const n = Number(adjust.amount) || 0;
  return (player.value?.balance ?? 0) + (adjust.direction === "credit" ? n : -n);
});
async function saveAdjust() {
  adjust.busy = true;
  adjust.errors = {};
  const amount = (Number(adjust.amount) || 0) * (adjust.direction === "credit" ? 1 : -1);
  try {
    await api(`/players/${id}/adjust`, { method: "POST", body: { amount, reason: adjust.reason } });
    adjust.open = false;
    toast.show(`Balance ${adjust.direction === "credit" ? "credited" : "debited"} ${peso(Math.abs(amount))}.`);
    await load();
  } catch (e) {
    if (e instanceof ApiError) adjust.errors = Object.keys(e.fields).length ? e.fields : { form: e.message };
  } finally {
    adjust.busy = false;
  }
}

const txSign = (type: string, amount: number) => (["deposit", "win", "bonus"].includes(type) || (type === "adjustment" && amount > 0) ? "+" : "−");
</script>

<template>
  <div v-if="error" class="card p-8 text-center">
    <p class="font-semibold text-rose-700">{{ error }}</p>
    <RouterLink to="/players" class="btn-ghost mt-3">Back to players</RouterLink>
  </div>

  <div v-else-if="!player" class="space-y-4" aria-label="Loading">
    <div class="h-16 w-72 animate-pulse rounded-xl bg-slate-200" />
    <div class="grid gap-4 lg:grid-cols-3"><div v-for="i in 3" :key="i" class="card h-40 animate-pulse bg-slate-100" /></div>
  </div>

  <template v-else>
    <PageHeader :title="player.username" :subtitle="`${player.full_name} · ${player.region} · joined ${date(player.registered_at)}`">
      <template #above>
        <RouterLink to="/players" class="mb-2 inline-flex items-center gap-1 text-sm font-medium text-slate-500 hover:text-slate-800"><Icon name="chevronLeft" class="h-4 w-4" />Players</RouterLink>
      </template>
      <button v-if="auth.can('wallet.adjust')" type="button" class="btn-gold" @click="openAdjust"><Icon name="wallet" class="h-4 w-4" />Adjust balance</button>
    </PageHeader>

    <div class="grid gap-4 lg:grid-cols-3">
      <!-- Account -->
      <section class="card p-5">
        <h2 class="font-semibold text-night-900">Account</h2>
        <dl class="mt-4 space-y-3 text-sm">
          <div class="flex items-center justify-between gap-2">
            <dt class="text-slate-500">Status</dt>
            <dd class="flex items-center gap-2"><Badge :value="player.status" /><button v-if="auth.can('players.update')" type="button" class="text-xs font-semibold text-indigo-600 hover:underline" @click="openStatus('status')">Change</button></dd>
          </div>
          <div class="flex items-center justify-between gap-2">
            <dt class="text-slate-500">KYC</dt>
            <dd class="flex items-center gap-2"><Badge :value="player.kyc_status" /><button v-if="auth.can('players.update')" type="button" class="text-xs font-semibold text-indigo-600 hover:underline" @click="openStatus('kyc_status')">Change</button></dd>
          </div>
          <div class="flex justify-between gap-2"><dt class="text-slate-500">VIP level</dt><dd class="font-medium">{{ player.vip_level || "None" }}</dd></div>
          <div class="flex justify-between gap-2"><dt class="text-slate-500">Email</dt><dd class="truncate font-medium">{{ player.email }}</dd></div>
          <div class="flex justify-between gap-2"><dt class="text-slate-500">Last seen</dt><dd class="font-medium">{{ ago(player.last_login_at) }}</dd></div>
          <div class="flex justify-between gap-2"><dt class="text-slate-500">Player ID</dt><dd class="font-medium">#{{ player.id }}</dd></div>
        </dl>
      </section>

      <!-- Wallet -->
      <section class="card overflow-hidden lg:col-span-2">
        <div class="bg-night-900 p-5 text-white">
          <p class="text-sm text-slate-400">Balance</p>
          <p class="mt-1 text-4xl font-bold tracking-tight tabular-nums">{{ peso(player.balance) }}</p>
          <p v-if="player.bonus" class="mt-1 text-sm text-gold-300">+ {{ peso(player.bonus) }} bonus</p>
        </div>
        <dl class="grid grid-cols-2 divide-x divide-y divide-slate-100 sm:grid-cols-4 sm:divide-y-0">
          <div class="p-4"><dt class="text-xs text-slate-500">Deposited</dt><dd class="mt-1 font-semibold tabular-nums">{{ peso(player.totals.deposits) }}</dd></div>
          <div class="p-4"><dt class="text-xs text-slate-500">Withdrawn</dt><dd class="mt-1 font-semibold tabular-nums">{{ peso(player.totals.withdrawals) }}</dd></div>
          <div class="p-4"><dt class="text-xs text-slate-500">Net deposits</dt><dd class="mt-1 font-semibold tabular-nums" :class="netDeposits >= 0 ? 'text-emerald-600' : 'text-rose-600'">{{ peso(netDeposits) }}</dd></div>
          <div class="p-4"><dt class="text-xs text-slate-500">Wagered</dt><dd class="mt-1 font-semibold tabular-nums">{{ peso(player.totals.bets) }}</dd><dd class="text-xs text-slate-500">Won {{ peso(player.totals.wins) }}</dd></div>
        </dl>
      </section>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
      <section class="card overflow-hidden lg:col-span-2">
        <div class="flex items-center justify-between p-5 pb-3">
          <h2 class="font-semibold text-night-900">Recent transactions</h2>
          <RouterLink :to="`/transactions?search=${player.username}`" class="text-xs font-semibold text-indigo-600 hover:underline">See all</RouterLink>
        </div>
        <div class="relative overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-100">
            <thead class="bg-slate-50/70"><tr><th class="th">Type</th><th class="th">Details</th><th class="th">Status</th><th class="th text-right">Amount</th><th class="th">When</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="t in player.recent_transactions" :key="t.id">
                <td class="td font-medium">{{ label(t.type) }}</td>
                <td class="td max-w-56 truncate text-slate-500">{{ t.game ?? t.method ?? t.note ?? "—" }}</td>
                <td class="td"><Badge :value="t.status" /></td>
                <td class="td text-right font-semibold tabular-nums" :class="txSign(t.type, t.amount) === '+' ? 'text-emerald-600' : 'text-slate-900'">{{ txSign(t.type, t.amount) }}{{ peso(Math.abs(t.amount)) }}</td>
                <td class="td text-slate-500">{{ dateTime(t.created_at) }}</td>
              </tr>
            </tbody>
          </table>
          <p v-if="!player.recent_transactions.length" class="p-5 text-sm text-slate-500">No transactions yet.</p>
        </div>
      </section>

      <section class="card p-5">
        <h2 class="font-semibold text-night-900">Staff changes</h2>
        <ol v-if="player.history.length" class="mt-4 space-y-4 border-l-2 border-slate-100 pl-4">
          <li v-for="h in player.history" :key="h.id" class="relative">
            <span class="absolute -left-[21px] top-1.5 h-2.5 w-2.5 rounded-full bg-gold-400 ring-4 ring-white" />
            <p class="text-sm text-slate-800">{{ h.details }}</p>
            <p class="text-xs text-slate-500">{{ h.staff_name }} · {{ dateTime(h.created_at) }}</p>
          </li>
        </ol>
        <p v-else class="mt-3 text-sm text-slate-500">No changes by staff yet. Status changes and balance adjustments will show here.</p>
      </section>
    </div>

    <!-- Status modal -->
    <Modal v-if="statusForm.open" :title="statusForm.field === 'status' ? 'Change account status' : 'Change KYC status'" :description="`For ${player.username}. The reason is saved in the audit log.`" @close="statusForm.open = false">
      <form class="space-y-4" @submit.prevent="saveStatus">
        <fieldset>
          <legend class="label">New {{ statusForm.field === "status" ? "status" : "KYC status" }}</legend>
          <div class="grid grid-cols-3 gap-2">
            <label v-for="o in statusOptions[statusForm.field]" :key="o" class="cursor-pointer rounded-lg px-3 py-2 text-center text-sm font-medium ring-1 transition" :class="statusForm.value === o ? 'bg-night-900 text-white ring-night-900' : 'ring-slate-300 hover:bg-slate-50'">
              <input v-model="statusForm.value" type="radio" :value="o" class="sr-only" />{{ label(o) }}
            </label>
          </div>
        </fieldset>
        <div>
          <label for="reason" class="label">Reason</label>
          <textarea id="reason" v-model="statusForm.reason" rows="3" class="input" :class="{ 'input-error': statusForm.errors.reason }" placeholder="e.g. ID and selfie match" />
          <p v-if="statusForm.errors.reason" class="mt-1 text-xs text-rose-600">{{ statusForm.errors.reason }}</p>
        </div>
        <p v-if="statusForm.errors.form" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ statusForm.errors.form }}</p>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="statusForm.open = false">Cancel</button>
          <button type="submit" class="btn-primary" :disabled="statusForm.busy || statusForm.value === player[statusForm.field]">{{ statusForm.busy ? "Saving…" : "Save change" }}</button>
        </div>
      </form>
    </Modal>

    <!-- Adjust modal -->
    <Modal v-if="adjust.open" title="Adjust balance" :description="`Your role can adjust up to ${peso(adjustLimit)} at a time.`" @close="adjust.open = false">
      <form class="space-y-4" @submit.prevent="saveAdjust">
        <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-1">
          <button v-for="d in ['credit', 'debit'] as const" :key="d" type="button" class="rounded-lg py-1.5 text-sm font-semibold capitalize transition" :class="adjust.direction === d ? 'bg-white text-night-900 shadow-sm' : 'text-slate-500'" :aria-pressed="adjust.direction === d" @click="adjust.direction = d">
            {{ d === "credit" ? "+ Credit" : "− Debit" }}
          </button>
        </div>
        <div>
          <label for="amount" class="label">Amount (₱)</label>
          <input id="amount" v-model="adjust.amount" type="number" min="0.01" step="0.01" inputmode="decimal" class="input text-lg font-semibold" :class="{ 'input-error': adjust.errors.amount }" placeholder="0.00" />
          <p v-if="adjust.errors.amount" class="mt-1 text-xs text-rose-600">{{ adjust.errors.amount }}</p>
          <p v-else class="mt-1 text-xs text-slate-500">New balance: <span class="font-semibold" :class="newBalance < 0 ? 'text-rose-600' : 'text-slate-800'">{{ peso(newBalance) }}</span></p>
        </div>
        <div>
          <label for="adj-reason" class="label">Reason</label>
          <textarea id="adj-reason" v-model="adjust.reason" rows="2" class="input" :class="{ 'input-error': adjust.errors.reason }" placeholder="e.g. Goodwill credit for a failed game round" />
          <p v-if="adjust.errors.reason" class="mt-1 text-xs text-rose-600">{{ adjust.errors.reason }}</p>
        </div>
        <p v-if="adjust.errors.form" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ adjust.errors.form }}</p>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="adjust.open = false">Cancel</button>
          <button type="submit" class="btn-gold" :disabled="adjust.busy">{{ adjust.busy ? "Saving…" : `${adjust.direction === "credit" ? "Credit" : "Debit"} ${adjust.amount ? peso(Number(adjust.amount)) : ""}` }}</button>
        </div>
      </form>
    </Modal>
  </template>
</template>
