# Commissions

Custom work ordered by a customer. For now MossyTrunk records the customers, with the legal details a quote or an invoice needs.

## Customers

| # | Rule | Where | Tests |
|---|---|---|---|
| CM1 | A customer is a private person or a business, and belongs to one workspace. Two customers may carry the same name | `Customer`, `CustomerKind` | `WorkspaceFiltersTest` |
| CM2 | Only the name is required (full name, or company name): address, email, phone, SIRET and VAT number can be filled in later | `Customer::describe()` | `CustomerTest`, `CustomerApiTest` |
| CM3 | Contact name, SIRET and VAT number are for a business only: saving a private person drops them | `Customer::describe()` | `CustomerTest` |
| CM4 | A SIRET is 14 digits; spaces typed in it are accepted and not stored | `BusinessDetails` | `CustomerTest`, `CustomerApiTest` |
| CM5 | A customer can be deleted | `DeleteCustomerHandler` | `CustomerApiTest` |
