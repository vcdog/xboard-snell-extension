# M6.9-R2.5.1 — reservation recovery candidate

Base: R2.4 accepted evidence commit `a7b6d81c964c8462c85a221311645638cc005016`. Production readiness remains false.

This increment extends the existing admin-only quota recovery inspection; it adds no admission, restart, release, handoff or reset operation.

- Verify scoped reservation identity against its immutable grant, and pending reset participant against the user generation.
- Reject missing, inconsistent or overflowing persisted balances. Do not treat stale or retired owner reservations as available capacity.
- With an explicit user filter, inspect native spent and quota and sum open weighted outstanding reservations across ALL scopes, including other generations and conflicts. The scope/user locks use the existing writer ordering. The aggregate is independent of the page cursor and bounded to 10,000 rows; exceeding the budget returns a conflict rather than a partial allowance.
- `unallocated_weighted_bound` is arithmetic evidence only; it is not permission to admit users, release reservations or resume a Machine. Unknown users and overcommitment do not return a bound. Unfiltered requests preserve scoped pagination without a global aggregate.
- SQL tests exercise duplicate-receipt debit, cross-scope outstanding, conflict, native quota overcommit, missing user, invalid balance and immutable grant mismatch. Run the existing database matrix and real Laravel regression.

Status: source candidate, CI acceptance not yet recorded. R2.5.2–R2.5.6, machine crash/fault UAT and release remain separate gates. No R1 or R2.4 evidence lock changes.
