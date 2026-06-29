// ADR-006 — explicit subset of the backend User model.
// The SPA only consumes id, name, email. We intentionally do NOT mirror
// every field the API returns (email_verified_at, created_at, updated_at)
// because:
//   - the SPA has no use for them
//   - committing to them as part of the type contract means any backend
//     serializer change (renaming, removing) becomes a TS breaking change
//   - keeping the surface minimal makes refactors safer
export interface User {
  id: number
  name: string
  email: string
}
