# Console commands

Commands run from a terminal, not from the interface. Listed so the map is complete; none is driven by verify.

## Sub-features

- `app:encryption:generate-key`: prints a new `APP_ENCRYPTION_KEY` value (key for the stored service secrets).
- `app:orders:cover-rule-discounts`: for the workspace of a given user, shares the rule discounts recorded before they kept their units between the lines they cover.

## How to get to it (user POV)

- A shell on the server or the php container: `bin/console <command>`.
- Not reachable from any page.

## Driving it with verify

- Not driven. The first only prints a secret; the second rewrites order discount data.

## Gotchas

- No SumUp or Etsy debug command exists in the code now: connected services are only reachable from Paramètres.
