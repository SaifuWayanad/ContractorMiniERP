/**
 * API records use `null` for empty columns, but zod `.optional()` string fields
 * only accept a string or undefined. Convert nulls to '' before `reset()` so
 * editing a record with blank optional fields doesn't fail validation.
 */
export const nullsToEmpty = (record) =>
  Object.fromEntries(Object.entries(record ?? {}).map(([key, value]) => [key, value === null ? '' : value]))
