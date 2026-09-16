/**
 * How a class is written down. One place, because a date rendered two ways in
 * one table reads as two different dates.
 */

export function formatWhen(iso) {
  if (!iso) return "—";

  return new Date(iso).toLocaleString(undefined, {
    weekday: "short",
    day: "numeric",
    month: "short",
    hour: "2-digit",
    minute: "2-digit",
  });
}

export function formatDuration(minutes) {
  if (!minutes) return "—";
  if (minutes < 60) return `${minutes} min`;

  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;

  return rest ? `${hours}h ${rest}m` : `${hours}h`;
}

/**
 * "45 min elapsed", counting up.
 *
 * Takes `now` as an argument rather than reading the clock itself, so the one
 * ticking timer on the page drives every card — and so this stays a pure
 * function that can be reasoned about.
 */
export function formatElapsed(startedAt, now) {
  if (!startedAt) return null;

  const minutes = Math.floor((now.getTime() - new Date(startedAt).getTime()) / 60000);

  if (minutes < 1) return "just started";
  if (minutes < 60) return `${minutes} min elapsed`;

  const hours = Math.floor(minutes / 60);

  return `${hours}h ${minutes % 60}m elapsed`;
}
