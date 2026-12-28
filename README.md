# BidSphere

BidSphere is a local auction marketplace built with PHP, PDO, MySQL, JavaScript and Razorpay Standard Checkout. A seller submits an item, the auction desk approves it, members place manual or automatic bids, and the winner checks out. Use fictional data. This project supports simulation and Razorpay Test Mode only.

## Start on Windows with Laragon

1. Extract the ZIP once. Open the **BidSphere** folder that contains `start.bat`, `public` and `bin`. Keep the source outside a publicly served web directory, for example `C:\Projects\BidSphere`.
2. Start MySQL in Laragon. Use PHP 8.2 or newer with PDO MySQL, sessions, ctype and JSON. Enable PHP cURL and OpenSSL for Razorpay.
3. Open Laragon Terminal in that folder. If using PowerShell, run the following commands, adjusting the path if necessary.

```powershell
cd C:\Projects\BidSphere
.\start.bat
```

The first run creates `config/local.php`, the `bidsphere` database, tables, 10 sample auctions and local practice accounts. **Copy the three passwords printed in the terminal.** Each is random and is displayed only on first installation. Keep both terminal windows open. Visit [http://127.0.0.1:8098](http://127.0.0.1:8098). Use Ctrl+C in each terminal to stop.

| Login | What to try |
| --- | --- |
| buyer@bidsphere.test | Watch a lot, place a bid, pay a deposit and open receipts |
| seller@bidsphere.test | Open Seller studio and submit an item |
| admin@bidsphere.test | Approve lots, start a short auction, inspect flags and issue refunds |

A registered member can buy and sell, but cannot bid on their own listing. The installer creates three additional users for the sample bid history. The catalogue and all activity at setup are fictional.

### Manual start

No Composer, Node.js, rewrite rules or phpMyAdmin import are required. The installer reads `database/schema.sql` directly. From the project root in a terminal with PHP on PATH, run the following.

```powershell
php bin/install.php
php -S 127.0.0.1:8098 -t public
```

For WebSocket updates, open a second terminal in the same folder.

```powershell
php bin/live.php
```

If that process is off, pages check the server every three seconds. A page request or the WebSocket worker closes expired auctions. Deadlines use server time and are displayed in India Standard Time.

### Common fixes

| Symptom | Fix |
| --- | --- |
| PHP is not recognized | Use Laragon Terminal. Run `php -v` to check which version runs. |
| Access denied or connection refused | Start MySQL. The default is 127.0.0.1, port 3306, root and an empty password. Edit `config/local.php` to match your local setup, then run the installer again. Use a dedicated database. |
| Could not find driver | Check `php --ini` and `php -m`. Enable `pdo_mysql` in that PHP installation and restart. |
| Sign-in will not persist | Ensure PHP's `session.save_path` exists and is writable. Keep using the same hostname. |
| Port 8098 in use | Run `php -S 127.0.0.1:8108 -t public` and open port 8108. If port 8099 is busy, change `websocket_port` in local.php or set it to 0 for polling. |
| Lost the admin password | Run `php bin/password.php admin@bidsphere.test` on your machine. The command creates a new password. Substitute the email for another local account. |
| All sample lots expired | Use Admin → Start round. To create a new collection after the featured auction closes, run `php bin/collection.php`. Earlier sales stay in the database. |
| Incorrect page or 404 | Open the server address above. Serve only the `public` directory. Do not append /BidSphere/public to the address of this PHP server. |

## Try a short auction

1. In a normal browser window, sign in as admin. Open **Admin** and select **Start round**. Leave the deposit unchecked on the first run. The new lot lasts 90 seconds.
2. In a private window, sign in as buyer, open the same lot and set an **Automatic bid** of ₹200. The first visible bid is ₹100.
3. For a second bidder, register a new member in a different browser or separate profile. A second tab in the same profile shares the same sign-in. Offer ₹150. The first bidder stays ahead at ₹160. Match ₹200 and the earlier maximum wins the tie. Offer ₹210 to lead.
4. Wait for closing. A challenge in the final 15 seconds adds 15 seconds, up to three extensions. The winner can open **My bids → Checkout**, simulate the payment, then print the receipt or save it as a PDF.
5. Try another round with the ₹10 deposit checked. Each bidder pays the deposit first. The winner pays the full final price separately. Under **Admin → Payments & deposits**, issue the losing bidder’s refund after closing and the winner’s refund after checkout. Cancellation makes all paid deposits eligible.

For a longer test, submit a five-minute listing through Seller studio. The auction desk can open the listing to inspect its description and image before approval. To test flags, place a manual opening offer of ₹400 on a fresh ₹100 lot. The desk flags the jump for human review. A flag alone is not evidence of wrongdoing.

## Razorpay Test Mode

Local simulation is the default. It makes no network requests to Razorpay. To use the actual hosted test checkout, use your own test account and your local configuration. Never paste the secret in chat, JavaScript, screenshots or a Git commit.

1. In the Razorpay Dashboard, switch to Test Mode, generate test API keys and enable automatic capture for the test flow. Use the [official integration guide](https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/integration-steps/).
2. In `config/local.php`, keep the database settings and change these four values. Use a separate private webhook secret if setting up webhooks. The sample strings are placeholders.

```php
'mode' => 'razorpay_test',
'key_id' => 'rzp_test_REPLACE_ME',
'key_secret' => 'REPLACE_WITH_TEST_KEY_SECRET',
'webhook_secret' => 'REPLACE_WITH_A_DIFFERENT_PRIVATE_STRING',
```

3. Restart both PHP processes. Start a **fresh** round. Orders are linked to the mode that created them. Use the same mode and keys throughout that round. For a slower checkout, choose a five-minute seller listing.
4. Open checkout. Pay using the methods shown for testing in the Razorpay guide. Verify the order status under **My bids → Payment history**. If a callback is interrupted or capture takes time, use **Sync** to query Razorpay. Check the dashboard before retrying any ambiguous transaction.
5. For webhook tests, expose just `/webhook.php` through an HTTPS development tunnel or a reverse proxy restricted to that path. Add the resulting public HTTPS URL to Test Mode webhooks with the same separate secret. Subscribe to `payment.captured`, `order.paid`, `refund.processed` and `refund.failed`. Razorpay cannot reach a loopback URL. Keep the rest of this local application private. See [webhook validation](https://razorpay.com/docs/webhooks/validate-test/).
6. A refund can remain pending. A processed event or **Sync** updates it. A failed refund needs manual inspection in the test dashboard. This UI issues full participation-deposit refunds only.

If the gateway reports a connection failure, check that cURL is enabled and the PHP CA certificate bundle is up to date. Keep certificate verification on. The app rejects live key IDs. Never send real funds.

## Automated tests

Run `php tests/run.php` after configuring MySQL. The suite creates and removes its own randomly named database. It needs local database creation and removal rights. It never sends a payment request. The concurrent bid check needs `proc_open` and the `php` command on PATH.

Tests cover pricing, deadlines, simultaneous bids, deposits, refund eligibility, order ownership, signature failures, duplicate webhooks and late events. Signed fixtures test the server logic. A hosted Razorpay test transaction still requires valid test credentials.

## Scope and files

Read [WALKTHROUGH.md](WALKTHROUGH.md) to follow the code and [CREDITS.md](CREDITS.md) for the sample images and font.

This is a local development and study project. It has no seller payouts, shipping, identity verification, escrow, partial refund workflow or automatic default resolution for unpaid winners. The local WebSocket server sends refresh signals, and the pages reload the relevant panels. For a public marketplace, arrange a separate security review, payment provider approval and production infrastructure. Use a managed WebSocket service, queues, reconciliation, monitoring, abuse controls, backups and appropriate seller and buyer protections before handling real orders.
