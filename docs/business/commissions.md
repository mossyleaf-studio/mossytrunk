# Commissions

Custom work ordered by a customer. MossyTrunk records the customers, with the legal details a quote or an invoice needs, and the commissions they order.

## Customers

| # | Rule | Where | Tests |
|---|---|---|---|
| CM1 | A customer is a private person or a business, and belongs to one workspace. Two customers may carry the same name | `Customer`, `CustomerKind` | `WorkspaceFiltersTest` |
| CM2 | Only the name is required (full name, or company name): address, email, phone, SIRET and VAT number can be filled in later | `Customer::describe()` | `CustomerTest`, `CustomerApiTest` |
| CM3 | Contact name, SIRET and VAT number are for a business only: saving a private person drops them | `Customer::describe()` | `CustomerTest` |
| CM4 | A SIRET is 14 digits; spaces typed in it are accepted and not stored | `BusinessDetails` | `CustomerTest`, `CustomerApiTest` |
| CM5 | A customer can be deleted, unless they have a commission | `DeleteCustomerHandler` | `CustomerApiTest`, `DeleteCustomerHandlerTest`, `CommissionApiTest` |

## Commissions

| # | Rule | Where | Tests |
|---|---|---|---|
| CM6 | A commission has one customer of the same workspace, a title, a date, an optional note and at least one line | `Commission` | `CommissionTest`, `CommissionApiTest`, `WorkspaceFiltersTest` |
| CM7 | A line is a name typed freely, a whole quantity of at least 1 and a unit price of 0 or more, in cents. The total of a commission is the sum of quantity × unit price | `CommissionLine`, `Commission::total()` | `CommissionTest`, `CommissionApiTest` |
| CM8 | A commission is paid or not: one payment, no deposit, no method. Marking it paid records the day, today or earlier (Europe/Paris), which decides the year it is declared in; the mark can be undone | `Commission::markPaid()`, `undoPayment()` | `CommissionTest`, `CommissionApiTest` |
| CM9 | A commission can be deleted while unpaid: a paid one has its payment undone first | `CommissionRemoval` | `CommissionTest`, `CommissionApiTest` |
| CM10 | A commission is not an order: it touches no stock, product, discount, event, sales report, dashboard figure or orders CSV export; its payment counts only in the yearly Artiste-auteur declaration ([accounting.md](accounting.md) A9) | `Commission` context, no dependency on it | `PaidCommissionChangesNothingTest` |
