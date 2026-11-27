import { defineStore } from "pinia";
import { computed, ref } from "vue";
import { api, getToken, setToken, setUnauthorizedHandler } from "@/api";
import type { Permission, Staff } from "@/types";

export const useAuth = defineStore("auth", () => {
  const staff = ref<Staff | null>(null);
  const token = ref<string | null>(getToken());
  const sessionExpired = ref(false);

  const signedIn = computed(() => staff.value !== null);

  /** Used by the router and templates to show only what this role can do. The API checks again on every request. */
  function can(permission: Permission): boolean {
    return staff.value?.permissions.includes(permission) ?? false;
  }

  async function login(email: string, password: string) {
    const res = await api<{ token: string; staff: Staff }>("/auth/login", { method: "POST", body: { email, password } });
    setToken(res.token);
    token.value = res.token;
    staff.value = res.staff;
    sessionExpired.value = false;
  }

  /** On page load, turn a saved token back into a signed-in staff member (or clear it if it's no longer valid). */
  async function restore() {
    if (!token.value || staff.value) return;
    try {
      staff.value = (await api<{ staff: Staff }>("/auth/me")).staff;
    } catch {
      logout();
    }
  }

  function logout(expired = false) {
    setToken(null);
    token.value = null;
    staff.value = null;
    sessionExpired.value = expired;
  }

  setUnauthorizedHandler(() => {
    logout(true);
    // Send the person to the sign-in page, keeping where they were so they can come back.
    const here = window.location.pathname + window.location.search;
    if (!here.startsWith("/login")) window.location.assign(`/login?next=${encodeURIComponent(here)}`);
  });

  return { staff, token, signedIn, sessionExpired, can, login, restore, logout };
});
