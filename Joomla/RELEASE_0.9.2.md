# Kaar Booking 0.9.2

## Scope

This release makes compliance expiry an explicit operational workflow instead of a one-way status update. It builds on the guarded allocation introduced in 0.9.1.

## Behaviour

- A single domain evaluator determines whether required driver and vehicle documents are missing, expired, expiring, or verified.
- The scheduled task and manual administrator action use the same application service.
- Expired or missing mandatory documents set a dedicated compliance block. Manual operational status is not overwritten.
- A valid replacement document can clear the block after recalculation.
- Expiring documents remain visible as warnings. Allocation independently checks that every required document remains valid through the booking end time.
- State changes append a compliance event containing only document-type codes and status information.
- Configurable reminder offsets queue deduplicated, privacy-safe reminder payloads.
- Future confirmed or allocated bookings using a blocked resource are flagged for reassignment. They are never silently cancelled.
- Dashboard metrics expose blocked resources, expiring documents, and bookings needing reassignment.
- Joomla 6 database inserts in compliance, allocation, checkout, payments, media, packages, and onboarding paths now use named objects so values are passed by reference correctly.

## Schema migration

Migration `0.9.2.sql` adds:

- `compliance_blocked` to drivers and vehicles;
- `attention_code` and `attention_details` to bookings;
- `dedupe_key` to notifications;
- the append-only `#__kaar_compliance_events` table.

New columns default conservatively. Run **Recalculate compliance** after upgrading so existing records are evaluated from their configured mandatory document types.

## Verification

- Deterministic tests cover missing, expired, boundary-expiring, replacement, rejected, and deleted document cases.
- A migration contract test checks both fresh-install and upgrade schemas.
- Existing allocation tests now cover currently valid expiring resources.

## Remaining risks

- Reminder delivery still depends on a configured notification worker/provider.
- Production-scale scheduler and concurrent document-review testing remain release gates.
- Joomla 5 runtime verification remains pending.
