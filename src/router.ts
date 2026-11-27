import { createRouter, createWebHistory } from "vue-router";
import { useAuth } from "@/stores/auth";
import type { Permission } from "@/types";

declare module "vue-router" {
  interface RouteMeta {
    title?: string;
    permission?: Permission;
    public?: boolean;
  }
}

// Pages load on demand, so the first visit only downloads the sign-in page and the layout.
export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: "/login", component: () => import("@/views/LoginView.vue"), meta: { public: true, title: "Sign in" } },
    {
      path: "/",
      component: () => import("@/components/AppLayout.vue"),
      children: [
        { path: "", component: () => import("@/views/DashboardView.vue"), meta: { title: "Dashboard", permission: "dashboard.view" } },
        { path: "players", component: () => import("@/views/PlayersView.vue"), meta: { title: "Players", permission: "players.view" } },
        { path: "players/:id(\\d+)", component: () => import("@/views/PlayerDetailView.vue"), meta: { title: "Player", permission: "players.view" } },
        { path: "transactions", component: () => import("@/views/TransactionsView.vue"), meta: { title: "Transactions", permission: "transactions.view" } },
        { path: "games", component: () => import("@/views/GamesView.vue"), meta: { title: "Games", permission: "games.view" } },
        { path: "promos", component: () => import("@/views/PromosView.vue"), meta: { title: "Promo codes", permission: "promos.view" } },
        { path: "staff", component: () => import("@/views/StaffView.vue"), meta: { title: "Staff & roles", permission: "staff.view" } },
        { path: "audit", component: () => import("@/views/AuditView.vue"), meta: { title: "Audit log", permission: "audit.view" } },
        { path: ":rest(.*)*", component: () => import("@/views/NotFoundView.vue"), meta: { title: "Not found" } },
      ],
    },
  ],
});

router.beforeEach(async (to) => {
  const auth = useAuth();
  await auth.restore();
  if (to.meta.public) {
    return auth.signedIn ? "/" : true;
  }
  if (!auth.signedIn) {
    return { path: "/login", query: to.fullPath !== "/" ? { next: to.fullPath } : {} };
  }
  if (to.meta.permission && !auth.can(to.meta.permission)) {
    return { path: "/", query: { denied: to.meta.title } };
  }
  return true;
});

router.afterEach((to) => {
  document.title = `${to.meta.title ?? "Admin"} · AstraSpin Back Office`;
});
