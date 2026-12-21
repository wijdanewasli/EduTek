import { describe, expect, it } from "vitest";
import { formatDashboardDate } from "./date";

describe("formatDashboardDate", () => {
  it("formats the current date in French and derives the semester", () => {
    expect(formatDashboardDate(new Date(2026, 9, 7))).toBe(
      "Mercredi 07 octobre 2026 · Semestre 1",
    );
    expect(formatDashboardDate(new Date(2027, 2, 1))).toBe(
      "Lundi 01 mars 2027 · Semestre 2",
    );
  });
});
