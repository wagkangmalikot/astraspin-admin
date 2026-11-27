<script setup lang="ts">
import { reactive } from "vue";
import { api, ApiError } from "@/api";
import Badge from "@/components/Badge.vue";
import Icon from "@/components/Icon.vue";
import Modal from "@/components/Modal.vue";
import PageHeader from "@/components/PageHeader.vue";
import Pagination from "@/components/Pagination.vue";
import States from "@/components/States.vue";
import { useList } from "@/composables/useList";
import { dateTime, label, peso } from "@/format";
import { useAuth } from "@/stores/auth";
import { useToast } from "@/stores/toast";
import type { Transaction } from "@/types";

const auth = useAuth();
const toast = useToast();
const { filters, rows, meta, loading, error, load, reset } = useList<Transaction>("/transactions", { search: "", type: "", status: "", from: "", to: "" });

const isCredit = (t: Transaction) => ["deposit", "win", "bonus"].includes(t.type) || (t.type === "adjustment" && t.amount > 0);

// ---- Withdrawal review ----
const review = reactive({ tx: null as Transaction | null, decision: "approve" as "approve" | "reject", note: "", busy: false, error: "" });
function openReview(t: Transaction, decision: "approve" | "reject") {
  Object.assign(review, { tx: t, decision, note: "", error: "" });
}
async function submitReview() {
  if (!review.tx) return;
  review.busy = true;
  review.error = "";
  try {
    const res = await api<{ data: Transaction }>(`/transactions/${review.tx.id}/review`, { method: "POST", body: { decision: review.decision, note: review.note } });
    // Update the row in place instead of reloading the whole page.
    const i = rows.value.findIndex((r) => r.id === res.data.id);
    if (i >= 0) rows.value[i] = res.data;
    toast.show(`Withdrawal #${res.data.id} ${review.decision === "approve" ? "approved" : "rejected"}.`);
    review.tx = null;
  } catch (e) {
    review.error = e instanceof ApiError ? (Object.values(e.fields)[0] ?? e.message) : "Couldn't save.";
    if (e instanceof ApiError && e.status === 409) load();
  } finally {
    review.busy = false;
  }
}

const quick = [
  { label: "Pending withdrawals", type: "withdrawal", status: "pending" },
  { label: "Failed deposits", type: "deposit", status: "failed" },
  { label: "Adjustments", type: "adjustment", status: "" },
];
const hasFilters = () => Object.values({ ...filters, page: "" }).some(Boolean);
</script>

<template>
  <PageHeader title="Transactions" subtitle="Deposits, withdrawals, game rounds and staff adjustments." />

  <div class="mb-3 flex flex-wrap gap-2">
    <button
      v-for="q in quick"
      :key="q.label"
      type="button"
      class="rounded-full px-3 py-1.5 text-xs font-semibold ring-1 transition"
      :class="filters.type === q.type && filters.status === q.status ? 'bg-night-900 text-white ring-night-900' : 'bg-white text-slate-600 ring-slate-300 hover:bg-slate-50'"
      @click="Object.assign(filters, { type: q.type, status: q.status })"
    >
      {{ q.label }}
    </button>
    <button v-if="hasFilters()" type="button" class="px-2 text-xs font-semibold text-indigo-600 hover:underline" @click="reset">Clear all</button>
  </div>

  <div class="card overflow-hidden">
    <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_1fr]">
      <div class="relative sm:col-span-2 lg:col-span-1">
        <Icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
        <input v-model="filters.search" type="search" class="input pl-9" placeholder="Player, game or #ID" aria-label="Search transactions" />
      </div>
      <select v-model="filters.type" class="input" aria-label="Type">
        <option value="">All types</option>
        <option v-for="t in ['deposit', 'withdrawal', 'bet', 'win', 'bonus', 'adjustment']" :key="t" :value="t">{{ label(t) }}</option>
      </select>
      <select v-model="filters.status" class="input" aria-label="Status">
        <option value="">All statuses</option>
        <option v-for="s in ['completed', 'pending', 'failed', 'rejected']" :key="s" :value="s">{{ label(s) }}</option>
      </select>
      <input v-model="filters.from" type="date" class="input" aria-label="From date" />
      <input v-model="filters.to" type="date" class="input" aria-label="To date" />
    </div>

    <States :loading="loading" :error="error" :empty="!rows.length" @retry="load">
      <div class="relative overflow-x-auto" :class="{ 'opacity-60 transition-opacity': loading }">
        <table class="min-w-full divide-y divide-slate-100">
          <thead class="bg-slate-50/70">
            <tr><th class="th">ID</th><th class="th">Player</th><th class="th">Type</th><th class="th">Details</th><th class="th">Status</th><th class="th text-right">Amount</th><th class="th">When</th><th class="th"><span class="sr-only">Actions</span></th></tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="t in rows" :key="t.id" class="hover:bg-slate-50">
              <td class="td text-slate-400 tabular-nums">#{{ t.id }}</td>
              <td class="td"><RouterLink :to="`/players/${t.player_id}`" class="font-semibold text-slate-900 hover:text-indigo-600">{{ t.username }}</RouterLink></td>
              <td class="td font-medium">{{ label(t.type) }}</td>
              <td class="td max-w-56 truncate text-slate-500" :title="t.note ?? undefined">{{ t.game ?? t.method ?? t.note ?? "—" }}</td>
              <td class="td"><Badge :value="t.status" /></td>
              <td class="td text-right font-semibold tabular-nums" :class="isCredit(t) ? 'text-emerald-600' : ''">{{ isCredit(t) ? "+" : "−" }}{{ peso(Math.abs(t.amount)) }}</td>
              <td class="td text-slate-500">{{ dateTime(t.created_at) }}</td>
              <td class="td text-right">
                <div v-if="t.type === 'withdrawal' && t.status === 'pending' && auth.can('withdrawals.review')" class="flex justify-end gap-1.5">
                  <button type="button" class="btn rounded-md bg-emerald-600 px-2.5 py-1 text-xs text-white hover:bg-emerald-500" @click="openReview(t, 'approve')">Approve</button>
                  <button type="button" class="btn rounded-md px-2.5 py-1 text-xs text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50" @click="openReview(t, 'reject')">Reject</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <Pagination :meta="meta" @go="(p) => (filters.page = String(p))" />
    </States>
  </div>

  <Modal v-if="review.tx" :title="review.decision === 'approve' ? 'Approve withdrawal' : 'Reject withdrawal'" @close="review.tx = null">
    <form class="space-y-4" @submit.prevent="submitReview">
      <div class="rounded-xl bg-slate-50 p-4 text-sm">
        <div class="flex justify-between"><span class="text-slate-500">Player</span><span class="font-semibold">{{ review.tx.username }}</span></div>
        <div class="mt-1.5 flex justify-between"><span class="text-slate-500">Amount</span><span class="font-semibold">{{ peso(review.tx.amount) }}</span></div>
        <div class="mt-1.5 flex justify-between"><span class="text-slate-500">To</span><span class="font-semibold">{{ review.tx.method }}</span></div>
      </div>
      <p class="text-sm text-slate-600">
        {{ review.decision === "approve" ? "The money will be sent to the player's account." : "The amount goes back to the player's balance." }}
      </p>
      <div>
        <label for="note" class="label">{{ review.decision === "approve" ? "Note (optional)" : "Reason for rejecting" }}</label>
        <textarea id="note" v-model="review.note" rows="2" class="input" :placeholder="review.decision === 'reject' ? 'e.g. Account name does not match' : ''" />
      </div>
      <p v-if="review.error" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ review.error }}</p>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn-ghost" @click="review.tx = null">Cancel</button>
        <button type="submit" :class="review.decision === 'approve' ? 'btn bg-emerald-600 text-white hover:bg-emerald-500' : 'btn-danger'" :disabled="review.busy">
          {{ review.busy ? "Saving…" : review.decision === "approve" ? "Approve" : "Reject" }}
        </button>
      </div>
    </form>
  </Modal>
</template>
