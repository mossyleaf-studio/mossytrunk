# Events (Événements)

An **event** is a real-world occasion where products are sold: convention, market, fair…

| Field | Meaning |
|---|---|
| `name`, `location` | Required free text (the location is a plain string) |
| `status` | `to_apply`, `applied`, `confirmed`, `refused` or `dropped`; a request without one means `confirmed` |
| `approximate` | The exact days are unknown: the period is one whole calendar month (never on a confirmed event) |
| `opensOn`, `closing`, `closesOn` | Applications: optional opening day; closing is a day (`day`, with `closesOn`), « until the event » (`until_event`) or « not announced » (`not_announced`, the default: still to look up) |
| `applicationLink` | Optional `http`/`https` link to the application form (2048 characters at most) |
| `sentOn` | The Paris day the application was sent, set by the server alone: recorded when the status becomes « Candidature envoyée » (kept if it already has one), kept when then confirmed, refused or dropped, cleared when back to « À candidater ». An event already applied before this existed has none |
| `period` | Inclusive range of **whole days** in Europe/Paris (`DateRange`) — a one-day event has start = end |
| `readyDaysBefore` | Optional « Prêt … jours avant » (integer ≥ 0): the event's own ready-by margin; empty = the workspace default of Paramètres (3 unless changed). Ready-by day = first day − margin, see [planning.md](planning.md) R12 |
| `priority` | Whole number from 0 to 1 000 000, 0 by default (also when left empty): how much the event is wanted, the higher the higher in the [order of unconfirmed events](#order-of-unconfirmed-events). Shown as « Priorité N » above 0 |
| `attendance` | Optional number of visitors (« Fréquentation »), a whole number from 0 to 1 000 000 |
| `notes` | Optional text on several lines (5 000 characters at most), to decide or to remember something for the next edition; shown as typed, never as code |
| `donations` | Money received at the event **without a sale** (donation box, support): optional `label` + strictly positive `amount` |
| `expenses` | Money spent for the event: `label` + strictly positive `amount`, optionally **shared** over a number of events (`sharedOverEvents` ≥ 2) and/or until a day (`sharedUntil`) |

Model: `src/Event/Domain/Event.php`, `Expense.php`, `Donation.php`, `ExpenseSpread.php`, `ExpenseShares.php`, `EventScheduler.php`, `EventTerms.php`, `EventApplication.php`, `ConfirmedEvents.php`, `src/Shared/Domain/DateRange.php`.

## Rules

| # | Rule | Where | Tests |
|---|---|---|---|
| E1 | Name and location are required | `Event::describe()` | `EventTest` |
| E2 | End date ≥ start date | `DateRange::fromDates()` | `DateRangeTest` |
| E3 | A moment belongs to an event when its **Paris local date** is within the period (both ends included) | `DateRange::covers()`, `EventRepository::findCovering()` | `DateRangeTest`, `EventUseCasesTest` |
| E4 | **Confirmed events of a workspace never overlap** (other workspaces may have events on the same days); an unconfirmed event can overlap any event, and confirming it needs exact days that no confirmed event holds, else nothing changes. Guarantees an order date maps to at most one event (needed to link imported sales to the day's market) | `EventScheduler::schedule()` and `reschedule()`, used by `ScheduleEventHandler`/`UpdateEventHandler` | `EventUseCasesTest` |
| E5 | Rescheduling must keep every existing order of the event inside the new period | `UpdateEventHandler` (see [orders](orders.md)) | `OrderUseCasesTest` |
| E6 | Expense label required, amount > 0 — on creation and when revised; expenses can be edited and removed | `Event::addExpense()`, `Event::reviseExpense()`, `Expense::revise()`, `Event::removeExpense()` | `EventTest`, `EventUseCasesTest` |
| E7 | Relative to today (Paris day): an event is **upcoming** before its first day, **ongoing** during its days, **past** from the day after its last day | `Event::timingOn()`, `EventTiming`, `DateRange::isAfter()/isBefore()`; today comes from the Symfony Clock in `ListEventsHandler` | `EventTest`, `ListEventsTest` |
| E8 | A **shared expense** (a table cloth bought once…) is split **equally** between its event and the events starting after it, up to its number of events and/or its end day (whichever is reached first; the event itself always counts). Each event added later re-splits it: alone it counts in full, with a second event each one counts half… Leftover cents go to the earliest events. Every figure using an event's expenses (event list, report, dashboard months and events) uses its shares. The number of events is ≥ 2 and the end day cannot precede the event's first day, when the expense is added or revised and when the event is rescheduled: a reschedule that would put an expense's end day before the new first day is refused, naming the expense (revise it first; nothing is changed) | `ExpenseSpread`, `ExpenseShares::among()`, `Event::addExpense()`, `Event::reschedule()` | `EventTest`, `EventApiTest`, `events.spec.ts` |

| E9 | A donation has an amount > 0 and an optional label (« Don » when empty); it can be removed, not edited. Donations raise the event's result (report, event list, dashboard: month the event starts, like expenses) but are **not turnover**: no URSSAF, not in the accounting declarations nor exports | `Event::receiveDonation()`, `removeDonation()`, `Donation`, `SalesFigures::of()` | `EventTest`, `EventFiguresTest`, `EventApiTest`, `events.spec.ts` |
| E10 | A confirmed event that is not over (last day today or later, Paris day) is sent to the studio's website with each publication of the catalogue: its id, name, location and days, nothing else (no priority, attendance or notes) ([website-import.md](website-import.md) W22). Its dates are typed here only; the website shows them | `PublishCatalogueHandler`, `EventRepository::notOverOn()` | `PublishCatalogueTest` |
| E11 | An unconfirmed event counts nowhere: the event queries (`findCovering`, `findOverlapping`, `all`, `notOverOn`) return confirmed events only, so it gets no imported sale, is not sent to the website, is absent from reports, event list, dashboard and planning (except as the target of a release or a restock, [planning.md](planning.md) R62), and neither shares another event's expense nor passes its own on. Its page shows its own expenses and donations in full | `DoctrineEventRepository`, `GetEventHandler` | `EventStatusApiTest`, `ImportSumUpSalesTest`, `PublishCatalogueTest` |
| E12 | Order, order check, stock sheet, stock check, report and sales target refuse an unconfirmed event asked by its id | `ConfirmedEvents` | `EventStatusApiTest`, `EventTermsTest` |
| E13 | A confirmed event with an order (refunded included) or a stock check cannot go back to an unconfirmed status. Without either it can; expenses, donations, releases and restocks stay linked | `EventScheduler`, `EventActivity` | `EventStatusApiTest` |
| E14 | The closing day cannot precede the opening day; neither can be after the event's last day (the month's when approximate), also when only the event's dates change | `EventApplication`, `EventTerms` | `EventTermsTest`, `EventStatusApiTest` |

The profitability of an event is described in [event-report.md](event-report.md).

Donations, expenses, the events sharing an expense and the ready-by margin have a largest value: [orders.md](orders.md) O26.

## Order of unconfirmed events

In « Pas encore confirmés » and in the calendar groups « À candidater », « À vérifier » and « Candidature envoyée »: highest priority first; with the same priority, the nearest **next date** first. The next date is the earliest, today (Paris day) or later, among the opening day, the closing day (the first day when the closing is « until the event ») and the first day (the 1st of an approximate month). An event with none left comes after those of its priority that have one; events still equal go by first day. Refused and dropped events stay after the others, and closed applications after the open ones of « À candidater », whatever their priority. Priority changes no other order: confirmed and past events, the group « Confirmés » and the event choices of a release or a restock go by date. Code: `byWish` in `assets/vue/domain/eventApplication.ts`.

## Calendar

`/events/calendar`, the second view of « Marchés & salons »: a « Liste / Calendrier » switch and « Nouveau marché ou salon » are in the header of both (an event created from the calendar shows there). It covers 12 whole months, the current one (Paris day) first; previous / next move by 3 months and « Aujourd'hui » goes back to the current one, so a deadline and its event up to nine months apart fit in one period. The period is kept in the address (`from=YYYY-MM`; an invalid one shows the current period).

One row per event that has a day or a known application period in the months shown; an event to apply for that is not over keeps its row in every period. Refused and dropped events are not shown.

Groups, in this order (an empty one has no heading):

1. **À candidater**: the open ones, then the closed ones, each in the [order of unconfirmed events](#order-of-unconfirmed-events).
2. **À vérifier**: the events to apply for reading « Ouvertes, clôture non annoncée » or « Dates non annoncées », in the same order.
3. **Candidature envoyée**: the applied events, in the same order; the row reads « Envoyée le 22 nov. », or « En attente de réponse » when the day is unknown.
4. **Confirmés**: by first day; the row reads « Dans N jours » (« Demain »), « En cours » while it lasts, « Il y a N jours » from its last day.

A reading is coloured: danger when applications are open and close within 14 days (the last day included), accent when open otherwise, warning in « À vérifier », muted for the rest.

In the calendar's readings too, a day has its year only when a year or more from today, and in French the first of a month is « 1er » everywhere on the page.

An event to apply for reads the first that is true, by today's Paris day:

| Reading | When |
|---|---|
| Candidatures closes | the closing day is past, the event is over, or the closing is « until the event » and the event has begun (approximate month: the month is over) |
| Ouvre le … | the opening day is after today |
| Ouvertes, encore N jours / dernier jour | the closing day is known |
| Ouvertes jusqu'à l'événement | the closing is « until the event » |
| Ouvertes, clôture non annoncée | the opening day has come |
| Dates non annoncées | neither is known |

The list « Pas encore confirmés » gives the same reading, day, number of days and colour in shorter words: « candidatures closes », « ouvre le 1er mars », « ferme dans 54 jours » (« demain », « aujourd'hui »), « jusqu'à l'événement », « ouverte, fermeture non annoncée », « dates non annoncées »; applied, « envoyée le 22 nov. » or « en attente de réponse »; refused or dropped, « envoyée le … » or « — ». A day has its year only when a year or more from today; in French the first of a month is « 1er ». An approximate month reads « juillet 2027, jours à préciser » everywhere.

A row draws on one line, with the day or dates written beside:

- the event days: solid when confirmed, outlined when not, a dashed outline over the month when only the month is known;
- the application period (grey once applied or confirmed): from the opening day to the closing day, thick edge on the closing; « until the event » stops before the first day, without edge; with one end unknown, a dashed bar fading out on that side, of a fixed length that means nothing.

A to apply or applied event sharing a day with another to apply, applied or confirmed event is flagged with their names (« may overlap » when either has approximate dates).

Code: `assets/vue/domain/eventCalendar.ts`, `calendarTexts.ts` (where the texts go).

## Page of an event not confirmed

Header: name, status, place, dates (priority and attendance when set) and « Modifier ». Then the cards « Candidature », « Notes », « Préparation », « Dépenses » (with « Ajouter une dépense » in its header).

« Candidature » holds the answers in its header (« Abandonner » and « J'ai candidaté » to apply; « Refusé » and « Accepté » applied; « Revenir à « À candidater » » refused or dropped) and four facts: « Ouverture », « Fermeture », « Envoyée » (« Pas encore » to apply or dropped, « Inconnue » applied or refused without a day), « Formulaire » (the icon of « Ouvrir le formulaire » follows its text). The exact days asked by « Accepté » show with their question in one grey box; « Confirmer l'événement » then « Annuler » sit beside the date range when there is room. « À candidater » has no icon in its badge (list and page); the other statuses keep theirs. In the list, an event name is underlined only on hover or keyboard focus. In « Préparation », « Sorties » and « Réassorts » are headings for screen readers only, the collection or design name is a bold link underlined on hover or focus, and the red bar of a refused or dropped event has no icon and a bold dark red link. In the event form, the date under « À une date » has no visible label (it is named « Date de fermeture »). To apply, « dans 12 jours » (danger within 14 days) or « candidatures closes » sits under « Fermeture ».

## Use cases & API

| Use case | Endpoint |
|---|---|
| `ScheduleEvent` | `POST /api/events` `{name, location, startDate, endDate, readyDaysBefore?, status?, approximate?, opensOn?, closing?, closesOn?, applicationLink?, priority?, attendance?, notes?}` (dates `YYYY-MM-DD`; a negative margin, a priority or attendance that is negative, decimal or above 1 000 000 and notes above 5 000 characters are a 422 on the field) |
| `UpdateEvent` | `PUT /api/events/{id}` (same body; omitting `readyDaysBefore` clears the override, omitting `status` confirms, omitting an application field clears it, omitting `priority` sets 0, omitting `attendance` or `notes` empties it) |
| `ListEvents` | `GET /api/events` (most recent first, with expenses total, order count, **turnover and result** computed like the [event report](event-report.md), and `timing`: `upcoming` / `ongoing` / `past`) |
| `ListUnconfirmedEvents` | `GET /api/events/unconfirmed` (by first day, with status, applications, priority and `sentOn`; the page applies the order above) |
| `ListCalendarEvents` | `GET /api/events/calendar` (every event but the refused and dropped ones, with status, applications, priority and `sentOn`) |
| `GetEvent` | `GET /api/events/{id}` (with `sentOn`, `donations` and `donationsTotal`, and its expense shares: its own expenses and those shared from earlier events, each with `amount` = this event's share, `fullAmount`, `sharedBy`, `own`, origin event) |
| `AddExpense` | `POST /api/events/{id}/expenses` `{label, amount, sharedOverEvents?, sharedUntil?}` |
| `ReviseExpense` | `PUT /api/events/{id}/expenses/{expenseId}` `{label, amount, sharedOverEvents?, sharedUntil?}` |
| `RemoveExpense` | `DELETE /api/events/{id}/expenses/{expenseId}` |
| `ReceiveDonation` | `POST /api/events/{id}/donations` `{label?, amount}` |
| `RemoveDonation` | `DELETE /api/events/{id}/donations/{donationId}` |
| `GetSalesTarget` | `GET /api/events/{id}/target` (sales needed to break even, see [event-report.md](event-report.md#sales-target-objectif-de-ventes)) |

`ListEvents` also gives each event its number of `days`, `costOfGoods` and `urssaf`; `GetEvent` gives its `priority`, `attendance`, `notes`, `timing`, its own `readyDaysBefore` (or null) and the effective `readyBy` day. `GET /api/events/{id}/preparation` feeds the page's « Préparation » section (see [planning.md](planning.md) R14). The section shows on an upcoming event still to apply or applied as on a confirmed one; on a refused or dropped one only while something is linked, without « Préparer un réassort ».

UI: `/events/calendar` — the [calendar](#calendar). `/events` — « Liste / Calendrier » switch; **À venir** (ongoing ones included, « En cours », otherwise « dans N jours »; soonest first) with the **committed expenses** (and the result once it has orders), then, only when there is one, **Pas encore confirmés** (applications reading, name, place and dates, status; priority when above 0; to apply and applied first, in the [order of unconfirmed events](#order-of-unconfirmed-events), then refused and dropped), then **Passés**: bars of each event's result, best first, and a comparison table sortable on every column (days, orders, CA, dépenses, résultat, marge = résultat / CA, résultat par jour); creation modal, `/events/{id}` (details, edit, expenses — « Répartir sur plusieurs événements » in the expense form with « Nombre d'événements » / « Jusqu'au »; shared expenses show their share, the number of events sharing them and the full amount, and those coming from an earlier event link to it and cannot be edited there — report, « Ajouter un don » (amount, optional label; a « Dons » table below the expenses once there is one), « Vérifier les commandes » → order check, see [orders](orders.md) O22, « Faire l'inventaire »), « Préparation » (never on a past event): ready-by day, releases and restocks of the event and « Préparer un réassort » ([planning.md](planning.md) R15). The event form asks for the participation (« Pas encore confirmée » or « Confirmée »; an edited unconfirmed event also has its status list), then « Jours précis » or « Un mois, jours à préciser » (a confirmed event needs its days), the « Candidature » section when not confirmed, and ends with the optional « Prêt … jours avant »; every event has « Priorité », « Fréquentation » and « Notes », and its page shows the ones that are set (the priority when above 0), in every status. The page of an unconfirmed event is described [above](#page-of-an-event-not-confirmed); report, target, order check, stock check and donation button are absent; the « Préparation » section follows the rule given above. An answer is recorded in one click: only the status changes, from the event as stored at the click (nothing is saved if its status is no longer the one shown). « Accepté » on an approximate month first asks for the exact days inside the « Candidature » card (« Confirmer l'événement », « Annuler »). A confirmed event has none of these buttons: « Modifier » corrects a status.
