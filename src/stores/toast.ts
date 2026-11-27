import { defineStore } from "pinia";
import { ref } from "vue";

type Toast = { id: number; text: string; kind: "success" | "error" };

export const useToast = defineStore("toast", () => {
  const items = ref<Toast[]>([]);
  let next = 1;

  function show(text: string, kind: Toast["kind"] = "success") {
    const id = next++;
    items.value.push({ id, text, kind });
    setTimeout(() => dismiss(id), 4000);
  }

  function dismiss(id: number) {
    items.value = items.value.filter((t) => t.id !== id);
  }

  return { items, show, dismiss };
});
