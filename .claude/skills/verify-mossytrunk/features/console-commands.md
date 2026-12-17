# Console commands

Commands run from a terminal, not from the interface. Listed so the map is complete; none is driven by verify.

## Sub-features

- `app:encryption:generate-key`: prints a new `APP_ENCRYPTION_KEY` value (key for the stored service secrets).
- `app:orders:cover-rule-discounts`: for the workspace of a given user, shares the rule discounts recorded before they kept their units between the lines they cover.
- `app:sumup:transaction <code> --workspace=<id>`: prints what SumUp answers for one transaction, with the workspace's SumUp key (debug of an import).
- `app:etsy:receipt <number> --workspace=<id>`: prints the Etsy receipt, its payments and ledger entries for one order, and the fee the import reads (debug of an import).
- `app:orders:settle-charge <reference> --workspace=<name> [--dry-run]`: reads what the service charged for an imported order and records the gap as the service's discount (I16); prints « already matches » when nothing differs.

## How to get to it (user POV)

- A shell on the server or the php container: `bin/console <command>`.
- Not reachable from any page.

## Driving it with verify

- Not driven. `generate-key` only prints a secret; `cover-rule-discounts` and `settle-charge` rewrite order discount data; the SumUp and Etsy commands and `settle-charge` call the real services and need a connected one, which this stack never has.
- Registered check (writes nothing): `bin/console list app` in the php container shows the five.

## Gotchas

- `app:sumup:transaction`, `app:etsy:receipt` and `app:orders:settle-charge` stay outside the console transaction: a refreshed token must be committed for real.
