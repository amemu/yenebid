# Santim administrator manual

## Access

Sign in with an account that has the `admin`, `finance`, or `support` role. Permissions gate each module.

Default seeded admin: `admin@santim.test` / `password` (change immediately).

## Auction lifecycle

1. Create categories under **Categories**.
2. Create an auction under **Auction items** with title, images, bid range, participation fee, open/close times, and policies.
3. Publish when validation passes (`min_bid <= max_bid`, `closes_at > opens_at`).
4. Status flow: draft → scheduled/live → awaiting approval or completed / completed_no_winner → archived.
5. After participation begins, treat fee, bid range, close time, and winner-rule changes as controlled amendments or cancel with the published refund policy.

## Winner calculation

- `auctions:sync` (scheduled every minute) closes overdue auctions and runs `lub-v1`.
- Review results under **Winner calculation**.
- Publish when `result_publication` is `admin_approval`.
- Do not invent a winner when every amount is duplicated.
- Alternate winners are never selected unless the auction explicitly allows it.

## Wallet and payments

- Customer wallet balances are liabilities, not revenue.
- Participation fees and settlements are tracked separately.
- Approve or reject manual bank transfers under **Deposits**.
- Enable Chapa only after `CHAPA_SECRET_KEY` is configured.
- Wallet adjustments require the `wallets.adjust` permission, a reason, and an audit record.

## Settlements and delivery

- After publication, winners pay from their wallet.
- Track pending/paid/defaulted settlements under **Settlements**.
- Update collection or delivery status under **Delivery and collection**.

## Content, settings, audit

- Edit public pages and FAQs under **Website content**.
- Configure eligibility flags and payment methods under **Settings and payments**.
- Export reports and review **Audit logs** for administrative and financial changes.
- Run backups from **Backups** when MySQL dump tooling is available.
