<script setup lang="ts">
import { onMounted, reactive, ref } from "vue";
import { api, ApiError } from "@/api";
import Badge from "@/components/Badge.vue";
import Icon from "@/components/Icon.vue";
import Modal from "@/components/Modal.vue";
import PageHeader from "@/components/PageHeader.vue";
import { date, num, peso } from "@/format";
import { useAuth } from "@/stores/auth";
import { useToast } from "@/stores/toast";
import type { Promo } from "@/types";

const auth = useAuth();
const toast = useToast();
const promos = ref<Promo[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);

async function load() {
  try {
    promos.value = (await api<{ data: Promo[] }>("/promos")).data;
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : "Couldn't load promo codes.";
  } finally {
    loading.value = false;
  }
}
onMounted(load);

const today = new Date().toISOString().slice(0, 10);
function state(p: Promo): string {
  if (!p.active) return "paused";
  if (p.ends_at < today || (p.max_uses !== null && p.uses >= p.max_uses)) return "expired";
  if (p.starts_at > today) return "scheduled";
  return "active";
}
const offer = (p: Promo) => (p.type === "percent" ? `${p.value}% up to ${peso(p.max_bonus).replace(".00", "")}` : `${peso(p.value).replace(".00", "")} bonus`);

// ---- Create / edit form ----
type Form = Omit<Promo, "id" | "uses" | "max_uses" | "value" | "max_bonus" | "min_deposit"> & { value: string; max_bonus: string; min_deposit: string; max_uses: string };
const blank = (): Form => ({ code: "", name: "", type: "percent", value: "", max_bonus: "", min_deposit: "0", max_uses: "", starts_at: today, ends_at: "", active: true });
const form = reactive({ open: false, editing: null as Promo | null, values: blank(), errors: {} as Record<string, string>, busy: false });

function openCreate() {
  Object.assign(form, { open: true, editing: null, values: blank(), errors: {} });
}
function openEdit(p: Promo) {
  const values: Form = { ...p, value: String(p.value), max_bonus: String(p.max_bonus), min_deposit: String(p.min_deposit), max_uses: p.max_uses === null ? "" : String(p.max_uses) };
  Object.assign(form, { open: true, editing: p, values, errors: {} });
}
async function save() {
  form.busy = true;
  form.errors = {};
  const body = { ...form.values, max_uses: form.values.max_uses === "" ? null : form.values.max_uses };
  try {
    if (form.editing) await api(`/promos/${form.editing.id}`, { method: "PATCH", body });
    else await api("/promos", { method: "POST", body });
    toast.show(form.editing ? `${form.values.code.toUpperCase()} saved.` : `${form.values.code.toUpperCase()} created.`);
    form.open = false;
    await load();
  } catch (e) {
    if (e instanceof ApiError) form.errors = Object.keys(e.fields).length ? e.fields : { form: e.message };
  } finally {
    form.busy = false;
  }
}

async function toggleActive(p: Promo) {
  try {
    await api(`/promos/${p.id}`, { method: "PATCH", body: { active: !p.active } });
    p.active = !p.active;
    toast.show(`${p.code} ${p.active ? "activated" : "paused"}.`);
  } catch (e) {
    toast.show(e instanceof ApiError ? e.message : "Couldn't save.", "error");
  }
}

const deleting = ref<Promo | null>(null);
async function confirmDelete() {
  if (!deleting.value) return;
  const p = deleting.value;
  try {
    await api(`/promos/${p.id}`, { method: "DELETE" });
    promos.value = promos.value.filter((x) => x.id !== p.id);
    toast.show(`${p.code} deleted.`);
  } catch (e) {
    toast.show(e instanceof ApiError ? e.message : "Couldn't delete.", "error");
  } finally {
    deleting.value = null;
  }
}

const fields: { key: keyof Form; label: string; type: string; placeholder?: string; half?: boolean }[] = [
  { key: "code", label: "Code", type: "text", placeholder: "e.g. XMAS2026", half: true },
  { key: "name", label: "Name", type: "text", placeholder: "Shown to staff only", half: true },
  { key: "value", label: "Value", type: "number", half: true },
  { key: "max_bonus", label: "Maximum bonus (₱)", type: "number", half: true },
  { key: "min_deposit", label: "Minimum deposit (₱)", type: "number", half: true },
  { key: "max_uses", label: "Usage limit", type: "number", placeholder: "Unlimited", half: true },
  { key: "starts_at", label: "Starts", type: "date", half: true },
  { key: "ends_at", label: "Ends", type: "date", half: true },
];
</script>

<template>
  <PageHeader title="Promo codes" subtitle="Bonus codes players enter in the deposit window.">
    <button v-if="auth.can('promos.manage')" type="button" class="btn-gold" @click="openCreate"><Icon name="plus" class="h-4 w-4" />New code</button>
  </PageHeader>

  <div v-if="error" class="card p-8 text-center font-semibold text-rose-700">{{ error }}</div>
  <div v-else class="card overflow-hidden">
    <div v-if="loading" class="space-y-3 p-4"><div v-for="i in 5" :key="i" class="h-12 animate-pulse rounded-lg bg-slate-100" /></div>
    <div v-else class="relative overflow-x-auto">
      <table class="min-w-full divide-y divide-slate-100">
        <thead class="bg-slate-50/70">
          <tr><th class="th">Code</th><th class="th">Offer</th><th class="th">Status</th><th class="th">Usage</th><th class="th">Runs</th><th class="th"><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="p in promos" :key="p.id" class="hover:bg-slate-50">
            <td class="td">
              <p class="font-mono text-sm font-bold text-night-900">{{ p.code }}</p>
              <p class="text-xs text-slate-500">{{ p.name }}</p>
            </td>
            <td class="td">
              <p class="font-medium">{{ offer(p) }}</p>
              <p class="text-xs text-slate-500">Min. deposit {{ peso(p.min_deposit).replace(".00", "") }}</p>
            </td>
            <td class="td"><Badge :value="state(p)" /></td>
            <td class="td">
              <p class="tabular-nums">{{ num(p.uses) }}<span class="text-slate-400"> / {{ p.max_uses === null ? "∞" : num(p.max_uses) }}</span></p>
              <div v-if="p.max_uses" class="mt-1 h-1 w-24 rounded-full bg-slate-100"><div class="h-full rounded-full bg-indigo-500" :style="{ width: `${Math.min(100, (p.uses / p.max_uses) * 100)}%` }" /></div>
            </td>
            <td class="td text-slate-600">{{ date(p.starts_at) }} – {{ date(p.ends_at) }}</td>
            <td class="td text-right">
              <div v-if="auth.can('promos.manage')" class="flex justify-end gap-1">
                <button type="button" class="rounded-md px-2 py-1 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 hover:bg-white" @click="toggleActive(p)">{{ p.active ? "Pause" : "Activate" }}</button>
                <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800" :aria-label="`Edit ${p.code}`" @click="openEdit(p)"><Icon name="edit" class="h-4 w-4" /></button>
                <button type="button" class="rounded-md p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-30" :disabled="p.uses > 0" :title="p.uses > 0 ? 'Used codes can only be paused' : undefined" :aria-label="`Delete ${p.code}`" @click="deleting = p">
                  <Icon name="trash" class="h-4 w-4" />
                </button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>

  <Modal v-if="form.open" :title="form.editing ? `Edit ${form.editing.code}` : 'New promo code'" @close="form.open = false">
    <form class="space-y-4" novalidate @submit.prevent="save">
      <fieldset>
        <legend class="label">Bonus type</legend>
        <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-1">
          <button v-for="t in ['percent', 'fixed'] as const" :key="t" type="button" class="rounded-lg py-1.5 text-sm font-semibold transition" :class="form.values.type === t ? 'bg-white text-night-900 shadow-sm' : 'text-slate-500'" :aria-pressed="form.values.type === t" @click="form.values.type = t">
            {{ t === "percent" ? "% of deposit" : "Fixed amount" }}
          </button>
        </div>
      </fieldset>
      <div class="grid grid-cols-2 gap-3">
        <div v-for="f in fields" :key="f.key" :class="f.half ? '' : 'col-span-2'">
          <label :for="`f-${f.key}`" class="label">{{ f.key === "value" ? (form.values.type === "percent" ? "Bonus (%)" : "Bonus (₱)") : f.label }}</label>
          <input
            :id="`f-${f.key}`"
            v-model="(form.values as unknown as Record<string, string>)[f.key]"
            :type="f.type"
            :placeholder="f.placeholder"
            class="input"
            :class="{ 'input-error': form.errors[f.key], uppercase: f.key === 'code' }"
            min="0"
          />
          <p v-if="form.errors[f.key]" class="mt-1 text-xs text-rose-600">{{ form.errors[f.key] }}</p>
        </div>
      </div>
      <label class="flex items-center gap-2 text-sm"><input v-model="form.values.active" type="checkbox" class="h-4 w-4 rounded accent-night-900" />Active</label>
      <p v-if="form.errors.form" class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700">{{ form.errors.form }}</p>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn-ghost" @click="form.open = false">Cancel</button>
        <button type="submit" class="btn-primary" :disabled="form.busy">{{ form.busy ? "Saving…" : form.editing ? "Save changes" : "Create code" }}</button>
      </div>
    </form>
  </Modal>

  <Modal v-if="deleting" :title="`Delete ${deleting.code}?`" description="It has never been used, so it can be removed completely. This can't be undone." @close="deleting = null">
    <div class="flex justify-end gap-2">
      <button type="button" class="btn-ghost" @click="deleting = null">Cancel</button>
      <button type="button" class="btn-danger" @click="confirmDelete">Delete code</button>
    </div>
  </Modal>
</template>
