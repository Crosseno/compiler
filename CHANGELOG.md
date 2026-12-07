# Changelog

## Unreleased

- Fix rejected records partially changing accepted catalog data.
- Reject overlong NDJSON lines instead of splitting them into records.
- Reject out-of-range decimal strings instead of saturating them.
- Bound CSV record reading before allocating quoted fields; reject unterminated quotes.
- Bound the manifest read in artifact validation.

## 0.1.0 - 2026-07-26

- Add deterministic catalog compiler, bounded importers, CLI, validation, and tests.
