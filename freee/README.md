# ExmentFreee

Connects **freee 会計** (freee accounting) with the data sync of Exment (7.3.1 and later: OAuth, reviews and export of the data sync).

| freee | Exment (sales pack) | Import | Send (export) |
| --- | --- | --- | --- |
| Partners (取引先) | Customers | Yes. A partner that may be a customer already waits for a person (reviews). | Create, then update |
| Items (品目) | Items | Yes (freee keeps their names only) | Create, then update |
| Deals of sales (取引・収入) | Invoices | The state of payment of the deals sent from Exment (settled → paid, partly → partially paid) | An invoice as a deal of sales; updated while it is not settled |

- Something is sent only when a person tries it and presses **Send** (the export of the data sync).
- Only these calls change freee: creating and updating partners, items and deals. No payment, no deletion.
- A deal uses the account item 売上高. The tax code comes from the company's taxes (taxable sales at 10 % and the reduced 8 %). Each row is a line with its amount with the tax; the total is kept as Exment has it.
- Values of encrypted columns that are sent go to freee in plain, not masked (their names are shown when a record is tried or sent).
- The tokens are kept encrypted in the connection. The refresh token, which freee renews each time, is kept again each time.

## How to connect

1. Make an app on the developer screen of the freee app store (permission: read and write). Its callback URL is `{site}/admin/sync/oauth/callback/freee`, also shown on the page of the plugin.
2. In **Data sync**, make a connection to "freee 会計" and enter the Client ID and Client Secret.
3. Press **Connect** and choose the company on freee. The id of the company is set by itself.
4. On the page of the plugin, press **Make the mappings**.

## Unreleased

- First version.
