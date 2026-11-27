import { reactive, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { api, ApiError, type Page } from "@/api";

/**
 * Loads one page of a server-side list and keeps the filters in the URL,
 * so a filtered view can be bookmarked, shared, or restored with the Back button.
 */
export function useList<T>(path: string, defaults: Record<string, string>) {
  const route = useRoute();
  const router = useRouter();

  const filters = reactive<Record<string, string>>({ ...defaults, page: "1" });
  for (const key of Object.keys(filters)) {
    const v = route.query[key];
    if (typeof v === "string") filters[key] = v;
  }

  const rows = ref<T[]>([]);
  const meta = ref<Page<T>["meta"]>({ page: 1, per_page: 20, total: 0, pages: 1 });
  const loading = ref(true);
  const error = ref<string | null>(null);
  let requestId = 0;

  async function load() {
    const id = ++requestId;
    loading.value = true;
    error.value = null;
    try {
      const res = await api<Page<T>>(path, { query: filters });
      // Ignore answers to older requests that arrive after a newer one (e.g. while typing in search).
      if (id !== requestId) return;
      rows.value = res.data;
      meta.value = res.meta;
    } catch (e) {
      if (id === requestId) error.value = e instanceof ApiError ? e.message : "Couldn't load this list.";
    } finally {
      if (id === requestId) loading.value = false;
    }
  }

  function syncUrl() {
    const query: Record<string, string> = {};
    for (const [k, v] of Object.entries(filters)) if (v && v !== defaults[k] && !(k === "page" && v === "1")) query[k] = v;
    router.replace({ query });
  }

  // Search waits until typing pauses; other filters apply right away. Any filter change goes back to page 1.
  let timer: ReturnType<typeof setTimeout> | undefined;
  watch(
    () => ({ ...filters }),
    (now, before) => {
      const onlyPage = Object.keys(now).every((k) => k === "page" || now[k] === before[k]);
      if (!onlyPage && now.page !== "1") {
        filters.page = "1";
        return;
      }
      clearTimeout(timer);
      const delay = now.search !== before.search ? 300 : 0;
      timer = setTimeout(() => {
        syncUrl();
        load();
      }, delay);
    },
  );

  function reset() {
    Object.assign(filters, defaults, { page: "1" });
  }

  load();
  return { filters, rows, meta, loading, error, load, reset };
}
