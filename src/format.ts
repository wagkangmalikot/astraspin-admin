const pesoFmt = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", minimumFractionDigits: 2 });
const compactFmt = new Intl.NumberFormat("en-PH", { notation: "compact", maximumFractionDigits: 1 });

export const peso = (n: number) => pesoFmt.format(n);
export const pesoCompact = (n: number) => `₱${compactFmt.format(n)}`;
export const num = (n: number) => n.toLocaleString("en-PH");

/** The API stores times in UTC ("2026-11-27 07:57:25"); show them in the viewer's time zone. */
export function toDate(s: string): Date {
  return new Date(s.includes("T") || s.length === 10 ? s : s.replace(" ", "T") + "Z");
}

export const dateTime = (s: string) => toDate(s).toLocaleString("en-PH", { month: "short", day: "numeric", hour: "numeric", minute: "2-digit" });
export const date = (s: string) => toDate(s).toLocaleDateString("en-PH", { month: "short", day: "numeric", year: "numeric" });

export function ago(s: string): string {
  const secs = Math.max(0, (Date.now() - toDate(s).getTime()) / 1000);
  if (secs < 60) return "just now";
  if (secs < 3600) return `${Math.floor(secs / 60)}m ago`;
  if (secs < 86400) return `${Math.floor(secs / 3600)}h ago`;
  if (secs < 86400 * 30) return `${Math.floor(secs / 86400)}d ago`;
  return date(s);
}

export const label = (s: string) => s.replace(/_/g, " ").replace(/^\w/, (c) => c.toUpperCase());
