# Kaar Booking 0.9.1

## Scope

This release adds the first guarded administrator allocation workflow for scheduled bookings. Payment remains separate from confirmation, and confirmation remains separate from vehicle and driver allocation.

## Administrator workflow

1. A phone, website, or app request enters administrator review.
2. An authorised user records a quote or payment state and manually confirms the booking.
3. Only a confirmed booking can be allocated.
4. Allocation revalidates vehicle operational state, vehicle compliance, requested type, passenger capacity, booking mode, driver status, driver compliance, and overlapping allocations.
5. The transaction locks the selected records, writes vehicle and driver resources, advances the booking to `allocated`, and appends booking history and an audit record.
6. Rejection and cancellation require a reason. Generic state changes cannot bypass the allocation service.

The bookings workspace now provides operational counters, phone booking intake, searchable filters, current resource assignments, state-specific next actions, and manual-payment verification.

## Database and API impact

- No new operational table is introduced in 0.9.1. The migration is an idempotent release marker.
- Existing booking, resource, history, vehicle, driver, and audit tables are used.
- No public API contract is changed by this slice.

## Compatibility and verification

- Primary runtime target: Joomla 6.
- Joomla 5 remains a compatibility target through public Joomla APIs, but this release has not been runtime-tested on Joomla 5.
- Unit coverage includes confirmed allocation, compliance, capacity, mode, driver, and conflict rules.
- The package verifier checks manifests, PHP syntax, migrations, archive structure, allocation controls, and booking-view regressions.

## Remaining risks

- Concurrent allocation is protected with database transactions and row locks, but production-like parallel load testing is still required.
- A booking without an explicit return time currently reserves a conservative one-day interval. A dedicated service-duration model should replace that fallback before high-volume operations.
- This release is not a legal compliance certification. Configured documents and human approvals remain authoritative.
