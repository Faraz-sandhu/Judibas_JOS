# IMS implementation and Accounting connection

IMS uses the existing `inventory` product slug, `/ims` workspace, shared authentication and product-specific company assignments. Frontend code lives in `resources/js/modules/ims/`; backend code lives in `app/Modules/Ims/`.

## Current foundation

- Company-scoped items/SKUs, units, reorder thresholds, warehouses and customer/supplier contacts.
- Viewer, stock operator and inventory admin assignments through central invitations/users.
- Purchase orders with partial receiving and over-receipt prevention.
- Opening stock, receipts, issues, transfers, adjustment in/out; immutable movement history.
- Per-warehouse moving-average valuation using decimal arithmetic, company transaction locks and duplicate-request protection.
- Stock balances, low-stock summary, date-filtered movement pagination and CSV export.
- Chronological stock posting enforced; earlier dates cannot silently rewrite valuation.

## Accounting connection

Accounting mappings are opt-in for each allowed company. Once configured, items/contacts sync to Accounting and stock movements create balanced drafts through the existing controllers. Financial balances change only after authorized posting. Receipt-linked supplier bills clear GRNI rather than increasing inventory twice. Sales orders create invoice drafts and dispatch releases stock cost. Same-company transfers have no financial effect. See the commerce workflow below for limits and setup.

## Remaining advanced scope

This foundation is not full QuickBooks feature parity. Website connectors, partial sales fulfillment, delivered-sales returns/credit automation, courier settlement automation, bins, serial/lot/expiry, scanning, assemblies/BOM, landed cost, cycle-count approvals, document corrections and PDF reporting require subsequent stages. Manual orders, full dispatch, undelivered return-to-origin and company-scoped WebSocket invalidation are implemented.

Deployment needs the additive IMS migration and frontend build. It does not reset company data. Enabling mappings creates or updates linked Accounting items/contacts; later stock operations create Accounting drafts. No production deployment is included.

## 11 December update

Categories are now separately managed with parent selection, active state and searchable item selection. Existing item category paths are migrated without deleting stock records; rename/move updates descendant paths and item assignments. Company boundaries and cycle checks are enforced.

IMS now creates real Accounting sales/purchase draft invoices through the existing TradeController. Customers/suppliers and line accounts come from the same company in Accounting. Both IMS operator/admin permissions and Accounting invoice permissions are required. Creation is idempotent and preserves Accounting approval/posting rules. Draft creation does not move stock or post a ledger. Automatic fulfillment/COGS reconciliation remains pending; do not describe this as complete perpetual-inventory financial integration.


Overview updates use private company WebSocket events through the existing Reverb/Pusher configuration. Successful IMS HTTP writes publish invalidation after commit; failed or rolled-back writes do not publish. Clients reload through company-scoped APIs, reconnect subscriptions reload current data, and no periodic polling is used. Forms retain in-progress input while incoming updates wait until the form closes. Sidebar uses product-local SVG icons for every destination.


## Internal commerce and Accounting bridge (local, not deployed)

- Scope stays Bedizen and Judibas Store. Header shows a fixed company badge; use Products to enter another company. Website connectors are deferred until the store platforms/URLs are available. Nothing currently publishes products to a live website.
- Accounting setup offers explicit account mapping or six additive standard IMS accounts. Enabling it syncs existing IMS products/contacts into the same company's Accounting. It does not repost old stock history. Opening inventory must be reconciled before real use.
- Products include sale price and description; company-scoped stable mappings update Accounting products, rather than matching unrelated accounts by name. Customer/supplier master creation creates only its explicit matching Accounting party/account; arbitrary COA accounts do not create customers.
- Manual store orders create one sales invoice draft; retries with the same request are checked and duplicates do not create invoices or stock twice. Stock is issued on dispatch, with courier and tracking.
- Configured opening/receipt/issue/adjustment movements create balanced Accounting drafts. Transfers preserve company value and produce no financial draft. Posting remains subject to Accounting permissions, periods, approvals and proof policy.
- Supplier invoices in connected mode must match an unbilled goods receipt. Lines debit GRNI, not inventory again. Full receipt quantities/values must match; price variances and quantity precision requiring manual reconciliation are rejected.
- Couriers map to dedicated same-company non-cash asset ledgers; authorized users may create a dedicated courier account directly when adding the courier. Inventory/trading control accounts cannot be reused for couriers. IMS Couriers and Accounting COA account details provide paginated related-order/item/invoice details. Orders are operational documents, not artificial child COA ledger accounts.
- Undelivered return-to-origin restores original dispatch cost and creates a cost-reversal draft. Posted sales must first be reversed in Accounting; a returned order's draft invoice cannot be posted. Delivered sales returns/credit adjustments remain an Accounting review workflow.
- COD delivery does not post bank receipts automatically. Actual courier collections, charges, deductions and bank settlement are reconciled through existing Accounting entries. No simulated website sync or courier settlement is claimed.
- Reset command refuses companies with the new bridge links; coordinated stock/financial reset needs separate review.

Local UI check: Products > IMS > Bedizen > Accounting setup. Configure company books/COA first, then choose standard IMS accounts or reviewed mappings. Create a customer under Contacts, a product under Items, receive/open stock, create a Store order, then Dispatch it through Couriers. Review generated drafts in Accounting before posting. Existing local demonstration stock predates integration and is not automatically posted into books.

Local demonstration: Bedizen store order `LOCAL-IMS-LINK-001`, courier `DEMO - TCS`, tracking `DEMO-LOCAL-TCS-001`, product `IMS-LINK-DEMO-01`. It is dispatched with a sales invoice draft and stock journals as drafts; no actual customer receipt or financial posting was seeded. Judibas Store mappings are also configured locally. Judibas GOC books, accounts and ledger hashes were checked unchanged. No live connection or deployment was performed.
