# Commissions

Custom work ordered by a customer. MossyTrunk records the customers, with the legal details a quote or an invoice needs, and the commissions they order.

## Customers

They are listed, added, edited and deleted on `/customers`; the commission form can also create one.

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
| CM7 | A line is a name typed freely, optional details (free text, one bullet per line of text on the documents), a whole quantity of at least 1 and a unit price of 0 or more, in cents. The total of a commission is the sum of quantity × unit price | `CommissionLine`, `Commission::total()` | `CommissionTest`, `CommissionApiTest` |
| CM8 | A commission is paid or not: one payment, no deposit, no method. Marking it paid records the day, today or earlier (Europe/Paris), which decides the year it is declared in; the mark can be undone | `Commission::markPaid()`, `undoPayment()` | `CommissionTest`, `CommissionApiTest` |
| CM9 | A commission can be deleted while unpaid: a paid one has its payment undone first | `CommissionRemoval` | `CommissionTest`, `CommissionApiTest` |
| CM10 | A commission is not an order: it touches no stock, product, discount, event, sales report or orders CSV export; its payment counts in the yearly Artiste-auteur declaration ([accounting.md](accounting.md) A9) and in the dashboard's results ([dashboard.md](dashboard.md) B9) | `Commission` context, no dependency on it | `PaidCommissionChangesNothingTest` |

The work of a commission is planned on its page and comes before designs: see [planning.md](planning.md) R28 to R35.

## Documents

| # | Rule | Where | Tests |
|---|---|---|---|
| CM11 | A commission holds at most one quote. Its invoice place holds at most one attached file, plus the invoices issued here (CM17). The user attaches a PDF they already have (also a credit note made elsewhere), downloads it, replaces it or removes it, whether the commission is paid or not. A generated document is the only one of its kind: once an invoice is issued here, no file can be attached in the invoice place (nor a credit note made elsewhere), and a file attached before can only be downloaded or removed; a generated quote cannot be replaced by a file until it is removed | `CommissionDocument`, `AttachDocumentHandler`, `RemoveDocumentHandler`, `GeneratedDocumentNotReplaceable` | `CommissionDocumentApiTest`, `CommissionPdfApiTest`, `DocumentRulesTest` |
| CM12 | An attached document is a PDF, recognised by its content and not its name, of 5 MB at most | `CommissionDocument::replace()`, `UploadLimit` | `CommissionDocumentTest`, `CommissionDocumentApiTest`, `CatalogueUploadLimitTest` |
| CM13 | A document is kept in the database, so the database backup holds it (invoices are kept 10 years). Deleting a commission erases its quote and attached files; a commission with an issued invoice cannot be deleted | `commission_document` table, `CommissionRemoval` | `CommissionDocumentApiTest`, `CommissionPdfApiTest`, `DocumentRulesTest` |
| CM14 | The download is an attachment named after the kind, the number of an issued invoice and the commission title (`devis-portrait.pdf`, `facture-0012-portrait.pdf`), in the user's language. Another workspace's document is not found | `DocumentResponse` | `CommissionDocumentApiTest`, `WorkspaceFiltersTest` |

## Generated quotes and invoices

| # | Rule | Where | Tests |
|---|---|---|---|
| CM15 | The workspace gives the seller's details (name, address, SIRET, VAT mention, payment terms, payment delay in days, late-payment penalty rate) and one Word (`.docx`) template per kind, in Paramètres. The VAT mention is free text: under the franchise it was « TVA non applicable, article 293 B du CGI », replaced since 1 September 2026 by « TVA non applicable, art. L. 223 et s. du code des impositions sur les biens et services (CIBS) », the old one being tolerated until 31 December 2027 | `DocumentSettings`, `SellerDetails` | `CommissionPdfApiTest`, `DocumentRulesTest` |
| CM16 | A generated document is stored as the PDF it was generated: a later change to the customer, the commission, the settings or the template does not change it, unless it is regenerated (CM17). A quote can be generated again freely: it takes the place of the current quote and keeps its number. It takes a new number (CM18) when there is no quote, or when the current one is an attached file. No file replaces a generated quote (CM11) | `GenerateDocumentHandler`, `DocumentIssuer`, `CommissionDocument` | `CommissionPdfApiTest`, `DocumentRulesTest` |
| CM17 | An issued invoice is never deleted. One not sent yet can be regenerated, paid or not: the latest of the commission keeps its number and what it replaces, takes the current data and template, and its PDF is erased; the user answers for not doing it once sent. To correct a sent, unpaid one, another is generated: new number, « Annule et remplace la facture n° … », both stay available. A paid invoice is not replaced (credit note, made elsewhere). Once an invoice is issued, no file is attached beside it (CM11) | `CommissionDocument::replace()`, `AttachDocumentHandler`, `RegenerateInvoiceHandler`, `DocumentIssuer` | `CommissionPdfApiTest`, `CommissionDocumentDateApiTest`, `DocumentRulesTest` |
| CM18 | Invoices are numbered in one continuous series per workspace, in date order, with no gap and no number twice. Quotes have their own series, which is not continuous: a new quote takes the highest number among the workspace's existing generated quotes plus one, the first one 1, so removing the latest quote (or deleting its commission) frees its number, removing another one leaves a gap, and no quote is renumbered. The page shows the number and the date of a generated quote, and of each issued invoice. The number is shown with at least 4 digits, « 0012 » (a prefix is written in the template). It is taken under the workspace lock when the document is generated, so a failed generation gives it back. The first invoice number can be set until an invoice is issued. The user chooses the date of a quote or an invoice, today (Europe/Paris) by default, never in the future; an invoice is not dated before the latest issue date of the workspace's invoices, and a regenerated one stays between the dates of the previous and next numbers | `DocumentSettings::takeNumber()`, `DocumentIssuer`, `CommissionDocumentRepository::highestQuoteNumber()` | `DocumentRulesTest`, `CommissionPdfApiTest`, `QuoteNumberingApiTest`, `CommissionDocumentDateApiTest`, `ConcurrentInvoicesTest`, `ConcurrentQuotesTest` |
| CM19 | Generation is refused, naming the detail and where to fill it in, when one is missing. Quote and invoice: seller name (with « EI » or « Entrepreneur individuel »), address, SIRET; customer address (street, postcode, city). Invoice only: VAT mention, payment terms; for a business customer also the penalty rate, its SIRET and VAT number | `DocumentRequirements` | `DocumentRulesTest`, `CommissionPdfApiTest` |
| CM20 | The payment date is the payment day of a paid commission, else the issue date plus the payment delay. A business invoice states the penalty rate and the 40 € collection indemnity | `CommissionData`, `DocumentValues` | `CommissionPdfApiTest` |

## Templates

| # | Rule | Where | Tests |
|---|---|---|---|
| CM21 | Placeholders: `seller.name`, `seller.address`, `seller.siret`, `seller.vatMention`, `seller.paymentTerms`, `customer.name`, `customer.address`, `customer.contactName` (contact name of a business, else the customer's name), `customer.contactDetails` (email and phone, one per line, those filled in), `customer.identifiers` (SIRET and VAT number of a business, empty for a private person), `customer.siret`, `customer.vatNumber`, `document.title`, `document.number`, `document.date`, `commission.title`, `commission.date` (date of the sale or service), `total`, `payment.date`, `payment.latePenalties`, `invoice.replaces`, and on one table row repeated for each line `line.name`, `line.details` (its details as bullets), `line.quantity`, `line.unitPrice`, `line.total`. Money follows the user's language; dates are printed « 13.12.2026 » in every language. On a line of the template split by tabs, the lines of a value stay in their column: what follows the tab stays on the first line. The example template, in French or English, holds them | `Placeholders`, `DocumentValues` | `DocumentTemplateApiTest`, `CommissionPdfApiTest` |
| CM22 | An upload is refused when the file is not a Word document, has macros, unpacks to more than 30 MB, declares a document type in its XML, is above 5 MB, holds an unknown placeholder (named), has `line.name` outside a table row, or leaves a placeholder unfilled (named: a `line.*` outside the repeated row, or another one inside it). Every placeholder is optional, on a quote and on an invoice: one absent from the file is ignored, so the workspace answers for the mentions the law requires on its invoices | `UploadTemplateHandler`, `DocxInspector` | `DocumentTemplateApiTest` |
| CM23 | The preview fills the template with sample data and names the fonts the converter does not have, which are replaced and can move the layout. A font embedded in the file is kept; Arial, Times New Roman, Courier New, Calibri, Cambria, Georgia, Comic Sans MS, Symbol and Wingdings are replaced by fonts of the same widths and are not named | `ServerFonts`, `DocxFonts` | `DocxFontsTest`, `DocumentTemplateApiTest` |
| CM24 | PDFs are made by the Gotenberg service. Without it the app works; generating and previewing say it is unavailable | `GotenbergPdfConverter` | `GotenbergPdfConverterTest`, `CommissionPdfApiTest` |

Legal content of an invoice: [service-public, invoicing](https://entreprendre.service-public.gouv.fr/vosdroits/F23208). Electronic invoices are not built.

Line quantities and unit prices have a largest value: [orders.md](orders.md) O26.
