# Follow one auction through the code

## How a lot goes live

A member sends a title, condition, category, opening price, bid increment, deposit, duration and photo from `views/sell.php`. The browser submits the form to `public/action.php`. PHP checks the session and CSRF token. The `listLot()` function in `app/web.php` validates whole rupees and photo dimensions. JPEG and PNG uploads are stored in MySQL and served through `public/image.php`.

The lot starts in `review`. An admin approves or rejects it. Approval sets an absolute end time using the selected duration. The server rejects bids on private, cancelled or expired lots and refuses the seller's own bids.

## Why two bid tables exist

| Table | Data | Where it appears |
| --- | --- | --- |
| `offers` | Private instructions including the maximum and bidder | The bidder's own account and the bidding engine |
| `bids` | The resulting public price and leader after a challenge | The room’s bid history |
| `lots` | Current leader, price, clock and number of challenges | Cards and auction room |
| `payments` | Deposit and purchase orders, capture and refund references | Buyer payment history and admin ledger |
| `webhook_events` | Unique event IDs | Duplicate-event handling |
| `notices`, `watches`, `flags` | Account alerts, saved lots and unusual activity | Notifications, Watchlist and Admin |
| `changes` | A single revision number | Refresh trigger for connected pages |

Every amount is stored in paise. For example, ₹150 becomes 15000. Converting once at the input boundary avoids rounding errors. The user interface accepts whole rupees between ₹1 and ₹1,00,000. A zero deposit means anyone signed in can participate.

## Work through a proxy bid

Open `compete()` and `submitBid()` in `app/auction.php`. The auction starts at ₹100 with a ₹10 increment.

| Action | Public price | Leader | Explanation |
| --- | --- | --- | --- |
| A sets a maximum of ₹200 | ₹100 | A | There is no competing offer. |
| B offers ₹150 | ₹160 | A | A can cover B plus one increment. |
| B matches ₹200 | ₹200 | A | A entered the same maximum first. |
| B sets a new maximum of ₹260 | ₹210 | B | B needs just one increment above A. |
| B increases the limit to ₹280 | ₹210 | B | Increasing a private limit creates no public challenge. |
| A bids ₹300 manually | ₹300 | A | A offered exactly ₹300. |

The ranking uses the previous leader and their most recent ceiling. Each competing offer is resolved inside an InnoDB transaction. The lot row is read with `SELECT ... FOR UPDATE` before the price and time checks. A second request for that lot waits for the first transaction to finish. It must meet the new minimum once the lock is released. The test suite includes two processes trying the same opening bid.

A challenger arriving in the last 15 seconds adds 15 seconds, up to three times. The server also limits repeated offers and flags five offers in 20 seconds from the same account for one lot, or an increase to at least four times the public price. These are simple review rules.

## What makes the page live

`bin/live.php` checks the shared revision number and closes expired auctions. It sends the text `update` to local WebSocket clients. No prices, limits, passwords or IDs travel through that socket. `public/assets/site.js` asks `public/pulse.php` for the server time and revision. When the revision changes, the browser requests the current page with its own session and replaces the panels marked `data-sync`. A fallback timer also checks the server. The countdown displayed by JavaScript never decides the winner.

## Trace a payment

1. `startPayment()` checks eligibility and gets the amount from the locked lot. A unique database key permits one order per bidder, lot and purpose. The order ID is saved before Checkout opens.
2. `launchCheckout()` receives the public key ID, order ID, currency and amount. PHP keeps the key secret. In simulation mode the app shows a separate confirmation screen.
3. `verifyCheckout()` checks the signature using the stored order ID, then fetches the payment from Razorpay. `recordCapture()` requires a matching order, amount, currency and captured status.
4. `acceptWebhook()` verifies the unmodified body with the webhook secret, then deduplicates event IDs in the same database transaction. Repeating a capture cannot reverse a completed refund.
5. `refundable()` determines whether the admin can release a deposit. `refundDeposit()` uses a stable refund reference for retries. Refunds settle on a processed result. Use Sync to recover from a missed callback.

## Make a change and verify it

Try changing the closing extension from 15 to 20 seconds. Find both the threshold and the extension in `app/auction.php`, then update the guide text and the expected times in `tests/run.php`. Run the tests again and compare two browser windows during a short auction. Another useful extension is a seller report showing the number of approved lots, completed checkouts and unpaid winners separately.
