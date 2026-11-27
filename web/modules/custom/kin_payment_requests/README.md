# Kin payment requests

Creates a **Pending** CiviCRM contribution each time a group admin submits the Non-member payment webform. Staff then pay the invoice and set the contribution to Completed, or Failed if the payment or name check fails. Pending contributions don't show in the group's contribution list, so members only see the payment once it's Completed.

## What the contribution contains

| Field | Value |
|---|---|
| Contributor | The payee: contact 3 (organisation), 4 (individual) or 5 (another Kin group), chosen by "Payee type" |
| Financial type | Gift |
| Total amount | The form's Amount as a **negative** number, in GBP (a £500 invoice is recorded as -500) |
| Status | Pending |
| Date | The time of submission |
| Payment method | BACS |
| Kin Contributions: Group | Contact 2, the group making the request |
| Kin Contributions: Note | The form's Note |
| Kin Contributions: Unique Contribution Reference | The form's Invoice number |
| Gifts: Request Type | Group use |
| Gifts: All members agreed | Ticked when the "group has agreed" declaration was ticked |

Nothing else is filled in.

## Install

1. Copy the `kin_payment_requests` folder into `web/modules/custom/` (try it on the DDEV copy first).
2. Enable it: Extend → tick "Kin payment requests" → Install, or `drush en kin_payment_requests`.
3. Open the Non-member payment webform → **Settings → Emails / Handlers → Add handler** → "Kin: create pending contribution". Save it with no settings.
4. **Order matters.** On the same Handlers page, drag "Kin: create pending contribution" **below** "CiviCRM" (or give it a higher weight) and save. It reads the contact IDs CiviCRM has just saved, so it must run second.

## What it relies on

The module finds these in CiviCRM by name or label. If any is renamed, it logs a clear error and creates nothing:

- Financial type named **Gift**
- Payment method labelled **BACS**
- Custom set **Kin Contributions** with fields **Group**, **Note** and **Unique Contribution Reference**
- Custom set **Gifts** with fields **Request Type** (with an option labelled **Group use**) and **All members agreed**

The webform element keys it reads are listed at the top of `src/Plugin/WebformHandler/KinPaymentRequestHandler.php`. If you recreate one of those fields, update its key there.

## Safety rules built in

- Only runs on brand-new, completed submissions, never on edits or drafts.
- Never creates two contributions for one submission.
- Creates the contribution without checking the member's permissions, since members can't create contributions themselves.
- If the invoice number is already used on another contribution, it still creates this one but logs a warning naming both, so staff can check before paying.
- If anything fails, the member still sees the normal confirmation. The error goes to **Reports → Recent log messages** (type `kin_payment_requests`) with the submission ID, so staff can create the contribution by hand.

## Testing (DDEV first)

1. Submit the form once for each payee type (individual, organisation, another Kin group), using `?cid2=` with a test group.
2. For each, find the contribution in CiviCRM and check every field in the table above, and that nothing else is filled in.
3. Check it does **not** appear on `/member/group/<id>`.
4. Edit and re-save a submission from the Results tab: no second contribution.
5. Submit two requests with the same invoice number: both created, plus a warning in Recent log messages.
6. Temporarily rename the BACS payment method: the member still gets the confirmation and an error is logged. Rename it back.

Each successful run also logs "Pending contribution N created for payment request submission M", which is the quickest way to match a submission to its contribution.

## How it gets the contact IDs

Webform CiviCRM records the contacts it created or matched for each submission in its `webform_civicrm_submissions` table at the end of its own post-save step. This handler runs after it and reads that record, so it gets the real ID even for a payee created during the submission.
