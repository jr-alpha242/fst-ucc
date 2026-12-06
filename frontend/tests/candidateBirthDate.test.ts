import assert from "node:assert/strict";
import test from "node:test";

import { validateCandidateBirthDate } from "../src/modules/iam/utils/candidateBirthDate.ts";

test("accepts a candidate on their 16th birthday", () => {
  assert.equal(validateCandidateBirthDate("2010-03-01", "2026-03-01"), null);
});

test("rejects a candidate who is one day short of 16", () => {
  assert.equal(
    validateCandidateBirthDate("2010-03-02", "2026-03-01"),
    "minimum-age"
  );
});

test("accepts the oldest supported birth date", () => {
  assert.equal(validateCandidateBirthDate("1950-01-01", "2026-03-01"), null);
});

test("rejects birth dates before 1950", () => {
  assert.equal(
    validateCandidateBirthDate("1949-12-31", "2026-03-01"),
    "date-range"
  );
});

test("rejects future birth dates", () => {
  assert.equal(
    validateCandidateBirthDate("2026-03-02", "2026-03-01"),
    "date-range"
  );
});

test("uses the current date rather than the year alone for age", () => {
  assert.equal(
    validateCandidateBirthDate("2010-03-01", "2026-02-28"),
    "minimum-age"
  );
});
