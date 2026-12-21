export function formatDashboardDate(date: Date): string {
  const formattedDate = new Intl.DateTimeFormat("fr-FR", {
    weekday: "long",
    day: "2-digit",
    month: "long",
    year: "numeric",
  }).format(date);
  const capitalizedDate = formattedDate.charAt(0).toUpperCase() + formattedDate.slice(1);
  const month = date.getMonth();
  const semester = month >= 8 || month === 0 ? 1 : 2;

  return `${capitalizedDate} · Semestre ${semester}`;
}
