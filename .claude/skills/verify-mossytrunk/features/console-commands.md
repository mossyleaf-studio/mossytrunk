# Console commands

Commands run from a terminal, not from the interface. There is nothing to see in the browser: the map lists them, and the harmless ones are run in the php container.

## Sub-features

- `app:encryption:generate-key`: prints a new `APP_ENCRYPTION_KEY` value (key for the stored service secrets).
- `app:orders:cover-rule-discounts <email>`: for the workspace of the user with that email, shares the rule discounts recorded before they kept their units between the lines they cover; prints "N orders now share their rule discounts…", or "No user with the email …" (exit 1).
- `app:sumup:transaction <code> --workspace=<name>`: prints what SumUp answers for one transaction, with the workspace's SumUp key (debug of an import).
- `app:etsy:receipt <number> --workspace=<name>`: prints the Etsy receipt, its payments and ledger entries for one order, and the fee the import reads (debug of an import).
- `app:orders:settle-charge <reference> --workspace=<name> [--dry-run]`: reads what the service charged for an imported order and records the gap as the service's discount (I16); prints « already matches » when nothing differs.
- `app:catalogue:publish <service> --workspace=<name>`: imports the service's sales, then publishes the catalogue with its stock and the upcoming events (W21, W22), as « Publier le catalogue » does; names the orders left to import to the website, which keeps their units off sale, and prints their references; prints each refused sale with its reference, day and reason (I21); among the orders left to import, only an unreadable one without an id stops the publication; that and every other failure exit 1 with an error log (unknown workspace: 2), and a publication already in progress exits 0. Production runs it for the website every hour (`deploy/README.md`).

## How to get to it (user POV)

- A shell on the server or the php container: `bin/console <command>`.
- Not reachable from any page.

## Driving it with verify

Preconditions:

- No browser and no steps file: `verify` has no console subcommand and `verify run` only drives Chromium. Run these in the php container of the project's own stack (`docker compose exec php php bin/console <command>`, after `make up`), outside `verify`.
- Only the commands below, which print or fail without writing or calling a service.

- **List the commands.** `docker compose exec php php bin/console list app`. Six lines: `app:catalogue:publish`, `app:encryption:generate-key`, `app:etsy:receipt`, `app:orders:cover-rule-discounts`, `app:orders:settle-charge`, `app:sumup:transaction`, each with its description.
- **Generate a key.** `docker compose exec php php bin/console app:encryption:generate-key`. One base64 line (a new key; it is not stored anywhere, never paste it into `.env`).
- **Refuse an unknown workspace.** `docker compose exec php php bin/console app:sumup:transaction TAAA0000 --workspace=Nowhere` and the same with `app:etsy:receipt 1 --workspace=Nowhere`. Both print `No workspace named "Nowhere".` and exit 2, before any call to a service.
- **Refuse to publish for an unknown workspace.** `docker compose exec php php bin/console app:catalogue:publish website --workspace=Nowhere`. Prints `Catalogue publication to "website" for workspace "Nowhere" failed: no workspace of that name with a member.` (also logged as an error), exit 2, nothing sent.
- **Refuse an unknown user.** `docker compose exec php php bin/console app:orders:cover-rule-discounts nobody@example.test`. Prints `No user with the email nobody@example.test.`, exit 1, nothing written.
- **Refuse to settle a charge.** `docker compose exec php php bin/console app:orders:settle-charge CMD-NOPE --workspace=Nowhere --dry-run` prints `No workspace named "Nowhere" with a member.`, exit 2; with `--workspace="Atelier Mousse"` it prints `Commande introuvable (CMD-NOPE).`, exit 1, before any call to a service.
- **Proof.** The terminal output above, with `echo $?` for the exit codes (0, 2, 2, 2, 1, 2, 1 for the seven runs after `list`); no screenshot, no `verify sql` row (nothing is written).

## Gotchas

- `app:sumup:transaction`, `app:etsy:receipt`, `app:orders:settle-charge` and `app:catalogue:publish` stay outside the console transaction (`ConsoleTransaction`): a refreshed token must be committed for real.
- `--workspace` takes the workspace **name** ("Atelier Mousse"), not its id.
- Not driven, missing precondition: `app:orders:cover-rule-discounts` with a real email (rewrites order discount data, `demo@mossytrunk.local` would change the fixtures), and the SumUp, Etsy, `settle-charge` (on an imported order) and `catalogue:publish` commands with a real workspace (they call the live services and need a connected one with a real key, which the fixture workspace does not have: its Etsy and website keys are fake).
