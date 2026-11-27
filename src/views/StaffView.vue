<script setup lang="ts">
import { onMounted, ref } from "vue";
import { api, ApiError } from "@/api";
import Icon from "@/components/Icon.vue";
import PageHeader from "@/components/PageHeader.vue";
import { date, label, peso } from "@/format";
import { useAuth } from "@/stores/auth";
import { useToast } from "@/stores/toast";
import type { Permission, Role, Staff } from "@/types";

const auth = useAuth();
const toast = useToast();
const staff = ref<Staff[]>([]);
const roles = ref<Record<Role, Permission[]>>({ admin: [], support: [], viewer: [] });
const limits = ref<Record<string, number>>({});
const error = ref<string | null>(null);

onMounted(async () => {
  try {
    const res = await api<{ data: Staff[]; roles: Record<Role, Permission[]>; adjust_limits: Record<string, number> }>("/staff");
    staff.value = res.data;
    roles.value = res.roles;
    limits.value = res.adjust_limits;
  } catch (e) {
    error.value = e instanceof ApiError ? e.message : "Couldn't load staff.";
  }
});

async function update(member: Staff, body: Partial<Pick<Staff, "role" | "active">>) {
  try {
    const res = await api<{ data: Staff }>(`/staff/${member.id}`, { method: "PATCH", body });
    Object.assign(member, res.data);
    toast.show(body.role ? `${member.name} is now ${body.role}.` : `${member.name} ${member.active ? "reactivated" : "deactivated"}.`);
  } catch (e) {
    toast.show(e instanceof ApiError ? e.message : "Couldn't save.", "error");
  }
}

// Permissions grouped for the matrix, with plain-language names.
const groups: { name: string; items: [Permission, string][] }[] = [
  { name: "Players", items: [["players.view", "View players"], ["players.update", "Change status and KYC"], ["wallet.adjust", "Adjust balances"]] },
  { name: "Money", items: [["transactions.view", "View transactions"], ["withdrawals.review", "Approve withdrawals"]] },
  { name: "Lobby", items: [["games.view", "View games"], ["games.update", "Switch games on/off"], ["promos.view", "View promo codes"], ["promos.manage", "Create and edit codes"]] },
  { name: "Admin", items: [["staff.view", "View staff"], ["staff.manage", "Change roles"], ["audit.view", "View audit log"]] },
];
const roleList: Role[] = ["admin", "support", "viewer"];
</script>

<template>
  <PageHeader title="Staff & roles" subtitle="Who can sign in, and what each role is allowed to do." />

  <div v-if="error" class="card p-8 text-center font-semibold text-rose-700">{{ error }}</div>
  <template v-else>
    <section class="card overflow-hidden">
      <div class="relative overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-100">
          <thead class="bg-slate-50/70"><tr><th class="th">Name</th><th class="th">Role</th><th class="th">Status</th><th class="th">Since</th><th class="th"><span class="sr-only">Actions</span></th></tr></thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="m in staff" :key="m.id" :class="{ 'opacity-60': !m.active }">
              <td class="td">
                <p class="font-semibold text-slate-900">{{ m.name }} <span v-if="m.id === auth.staff?.id" class="ml-1 rounded bg-slate-100 px-1.5 py-px text-[10px] font-bold uppercase text-slate-500">You</span></p>
                <p class="text-xs text-slate-500">{{ m.email }}</p>
              </td>
              <td class="td">
                <select
                  v-if="auth.can('staff.manage') && m.id !== auth.staff?.id"
                  :value="m.role"
                  class="input w-32 py-1.5"
                  :aria-label="`Role for ${m.name}`"
                  @change="update(m, { role: ($event.target as HTMLSelectElement).value as Role })"
                >
                  <option v-for="r in roleList" :key="r" :value="r">{{ label(r) }}</option>
                </select>
                <span v-else class="font-medium">{{ label(m.role) }}</span>
              </td>
              <td class="td"><span class="inline-flex items-center gap-1.5 text-sm" :class="m.active ? 'text-emerald-700' : 'text-slate-500'"><span class="h-2 w-2 rounded-full" :class="m.active ? 'bg-emerald-500' : 'bg-slate-300'" />{{ m.active ? "Active" : "Deactivated" }}</span></td>
              <td class="td text-slate-500">{{ date(m.created_at) }}</td>
              <td class="td text-right">
                <button v-if="auth.can('staff.manage') && m.id !== auth.staff?.id" type="button" class="rounded-md px-2.5 py-1 text-xs font-semibold ring-1 transition" :class="m.active ? 'text-rose-700 ring-rose-200 hover:bg-rose-50' : 'text-emerald-700 ring-emerald-200 hover:bg-emerald-50'" @click="update(m, { active: !m.active })">
                  {{ m.active ? "Deactivate" : "Reactivate" }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card mt-4 overflow-hidden">
      <div class="p-5 pb-2">
        <h2 class="font-semibold text-night-900">What each role can do</h2>
        <p class="mt-1 text-sm text-slate-500">The API checks these on every request. The menu and buttons only hide what a role can't use.</p>
      </div>
      <div class="relative overflow-x-auto">
        <table class="min-w-full">
          <thead><tr class="border-b border-slate-100"><th class="th">Permission</th><th v-for="r in roleList" :key="r" class="th text-center">{{ label(r) }}</th></tr></thead>
          <tbody>
            <template v-for="g in groups" :key="g.name">
              <tr><td colspan="4" class="bg-slate-50/70 px-4 py-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ g.name }}</td></tr>
              <tr v-for="[perm, text] in g.items" :key="perm" class="border-b border-slate-50">
                <td class="td text-slate-700">{{ text }}<span v-if="perm === 'wallet.adjust'" class="text-xs text-slate-400"> (limit per adjustment)</span></td>
                <td v-for="r in roleList" :key="r" class="td text-center">
                  <template v-if="roles[r].includes(perm)">
                    <span v-if="perm === 'wallet.adjust'" class="text-xs font-semibold text-emerald-700">{{ peso(limits[r]).replace(".00", "") }}</span>
                    <Icon v-else name="check" class="mx-auto h-5 w-5 text-emerald-600" />
                  </template>
                  <span v-else class="text-slate-300">—</span>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>
    </section>
  </template>
</template>
