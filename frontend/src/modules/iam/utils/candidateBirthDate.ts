export type CandidateBirthDateError = "date-range" | "minimum-age";

export function validateCandidateBirthDate(
  birthDate: string,
  today: string
): CandidateBirthDateError | null {
  if (birthDate < "1950-01-01" || birthDate > today) {
    return "date-range";
  }

  const latestAllowedBirthDate = new Date(`${today}T00:00:00Z`);
  latestAllowedBirthDate.setUTCFullYear(
    latestAllowedBirthDate.getUTCFullYear() - 16
  );

  return birthDate > latestAllowedBirthDate.toISOString().slice(0, 10)
    ? "minimum-age"
    : null;
}
