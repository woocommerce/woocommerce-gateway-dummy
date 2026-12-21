# WooCommerce Dummy Payments Gateway

A test payment gateway for WooCommerce development. It takes no real payment and calls no outside service. You pick a test card or a test bank account, and that choice decides what the payment does: succeed, be declined, ask for approval, or wait to be confirmed. It works on the Checkout block and the classic checkout, saves payment methods, and takes renewal payments for subscriptions.

It is for development and test stores only. Do not enable it on a store that takes real orders.

Requires PHP 7.4 or later and WooCommerce. A subscriptions plugin is optional.

## Contents

- [Payment methods](#payment-methods)
- [Test instruments](#test-instruments)
- [At checkout](#at-checkout)
- [Renewal payments](#renewal-payments)
- [The 3D Secure flow](#the-3d-secure-flow)
- [The bank debit flow](#the-bank-debit-flow)
- [The "Dummy payment" box on the order screen](#the-dummy-payment-box-on-the-order-screen)
- [WP-CLI reference](#wp-cli-reference)
- [Scenario recipes](#scenario-recipes)
- [Subscriptions integration](#subscriptions-integration)
- [Data reference](#data-reference)
- [Compatibility notes](#compatibility-notes)
- [Not simulated](#not-simulated)
- [Development](#development)

## Payment methods

The plugin adds two payment methods. Each is its own WooCommerce gateway with its own settings under **WooCommerce > Settings > Payments**.

| Gateway id | Default title | Takes | Enabled by default |
|---|---|---|---|
| `dummy` | Dummy Payment | Test cards | Yes |
| `dummy_bank_debit` | Dummy Bank Debit | Test bank accounts | No |

**Dummy Payment** behaves like a card gateway. A payment succeeds, is declined, or sends the shopper to a simulated bank page for approval (3D Secure).

**Dummy Bank Debit** behaves like a bank debit. The order is put on hold while the payment is processing. The payment is confirmed or rejected later, by hand or by itself.

Dummy Bank Debit ships disabled, so that updating the plugin does not add a payment method to a store's checkout. Enable it in the payment settings, or with WP-CLI:

```bash
wp wc payment_gateway update dummy_bank_debit --enabled=true --user=<admin user id>
```

Settings of both gateways:

| Setting | What it does |
|---|---|
| Enable/Disable | Turns the payment method on or off. |
| Hide at checkout for non-admin users | Offers the payment method to administrators only. Other visitors do not see it on the checkout, the order payment page or **Add payment method**. Renewal payments still reach it. See [Compatibility notes](#compatibility-notes). |
| Title, Description | What the shopper sees at checkout. |
| Payment result | `Success`: each payment follows the test instrument selected for it. `Failure`: every payment fails, whatever the instrument. |

Dummy Bank Debit has one more setting: **Settlement delay**, the number of seconds before a payment that settles by itself is confirmed or rejected. The default is 180.

## Test instruments

A test instrument is a card number or an IBAN from a fixed list. Its id is the number itself. Shoppers pick one from a list at checkout; nothing is typed.

The numbers are the test numbers Stripe publishes at [docs.stripe.com/testing](https://docs.stripe.com/testing). They are reused because many testers already know them. This plugin is not affiliated with Stripe and never contacts it.

### Outcomes

Each instrument has one outcome for each situation:

| Key | Situation |
|---|---|
| `on_session` | The shopper is present and an amount is due: the checkout, the order payment page. |
| `authenticated` | The shopper approved the payment on the simulated bank page. |
| `off_session` | The shopper is absent: a renewal payment. |
| `setup` | The shopper is present and nothing is due (an order total of zero). The payment method is only saved. |
| `settlement` | Bank accounts only: how a processing payment ends. |

An outcome is one of:

- `success`: the order is paid.
- `requires_action`: the shopper must approve the payment on the simulated bank page.
- `processing`: the order is put on hold until the payment is confirmed or rejected.
- an error code: the order fails. The codes are `generic_decline`, `insufficient_funds`, `lost_card`, `stolen_card`, `expired_card`, `incorrect_cvc`, `processing_error`, `card_velocity_exceeded`, `authentication_required`, `authentication_failed`, `debit_not_authorized`, `account_closed` and `bank_account_unusable`.

### Cards that succeed

Each of these succeeds when the shopper is present, on renewal and when nothing is due. The first one is the default card.

| Number | Name | `brand` |
|---|---|---|
| `4242424242424242` | Visa | `visa` |
| `4000056655665556` | Visa (debit) | `visa` |
| `5555555555554444` | Mastercard | `mastercard` |
| `5200828282828210` | Mastercard (debit) | `mastercard` |
| `378282246310005` | American Express | `american express` |
| `6011111111111117` | Discover | `discover` |
| `3056930009020004` | Diners Club | `diners` |
| `3566002020360505` | JCB | `jcb` |
| `6200000000000005` | UnionPay | `unionpay` |

### Cards that are declined

All are Visa cards.

| Number | Name | Shopper present | On renewal | Nothing due |
|---|---|---|---|---|
| `4000000000000002` | Generic decline | `generic_decline` | `generic_decline` | `generic_decline` |
| `4000000000009995` | Insufficient funds | `insufficient_funds` | `insufficient_funds` | `insufficient_funds` |
| `4000000000009987` | Lost card | `lost_card` | `lost_card` | `lost_card` |
| `4000000000009979` | Stolen card | `stolen_card` | `stolen_card` | `stolen_card` |
| `4000000000000069` | Expired card | `expired_card` | `expired_card` | `expired_card` |
| `4000000000000127` | Incorrect CVC | `incorrect_cvc` | `incorrect_cvc` | `incorrect_cvc` |
| `4000000000000119` | Processing error | `processing_error` | `processing_error` | `processing_error` |
| `4000000000006975` | Velocity limit exceeded | `card_velocity_exceeded` | `card_velocity_exceeded` | `card_velocity_exceeded` |
| `4000000000000341` | Decline after attaching | `generic_decline` | `generic_decline` | `success` |

"Decline after attaching" is accepted when nothing is due, so it can be saved, and is declined on every payment after that.

### Cards that need authentication

All are Visa cards.

| Number | Name | Shopper present | After approval | On renewal | Nothing due |
|---|---|---|---|---|---|
| `4000002500003155` | Authenticate unless set up | `requires_action` | `success` | `success` | `requires_action` |
| `4000002760003184` | Always authenticate | `requires_action` | `success` | `authentication_required` | `requires_action` |
| `4000003800000446` | Already set up | `requires_action` | `success` | `success` | `success` |
| `4000000000003220` | 3D Secure required | `requires_action` | `success` | `success` | `requires_action` |
| `4000008400001629` | 3D Secure required, then declined | `requires_action` | `generic_decline` | `generic_decline` | `requires_action` |
| `4000008260003178` | Authenticate, then insufficient funds | `requires_action` | `insufficient_funds` | `insufficient_funds` | `requires_action` |

"Always authenticate" is the card for testing a renewal that fails because the bank wants the customer's approval.

### Bank accounts

The first one is the default bank account.

| IBAN | Name | Shopper present | On renewal | Nothing due | Settlement |
|---|---|---|---|---|---|
| `DE89370400440532013000` | Confirmed by hand | `processing` | `processing` | `success` | `manual` |
| `DE08370400440532013003` | Succeeds by itself | `processing` | `processing` | `success` | `success` |
| `DE78370400440532013004` | Fails by itself | `processing` | `processing` | `success` | `insufficient_funds` |
| `DE84370400440000454545` | Mandate revoked | `processing` | `debit_not_authorized` | `success` | `manual` |
| `DE18370400440000066666` | Unusable account | `bank_account_unusable` | `bank_account_unusable` | `bank_account_unusable` | (none) |

Settlement `manual` means the payment waits until someone confirms or rejects it. Any other value is applied by itself after the settlement delay.

`wp dummy-gateway instrument list` prints the same list from the code.

## At checkout

The payment fields are the same on the Checkout block, the classic checkout, the order payment page and **My account > Payment methods > Add payment method**. They show:

- A **Test mode** label with "No real payment is taken."
- **Test card** (or **Test bank account**): the instrument to pay with. The list is grouped into Succeeds, Declined and Needs authentication, and marks each instrument as Succeeds, Declined, Needs approval or Pending. Its search field finds an instrument by the start of any word of its brand, description or outcome ("visa", "amex", "declin", "3ds", "authentication") and by its digits ("4242").
- **Renewal payments**: what later payments with this payment method do when the customer is not present. "Same as the card" (or "Same as the bank account") keeps the instrument's own renewal outcome. Any other choice is stored with the saved payment method as an override. This is how you set up "works at checkout, fails on renewal" in one step.
- Two sentences, **Now** and **On renewals**, that say in words what the current selection will do. They update when the selection changes.
- The checkbox to save the payment method, for a logged-in shopper.

### Saving a payment method

A payment method is saved as a WooCommerce payment token: a card as a credit card token that expires in December three years ahead, a bank account as an eCheck token.

- It is saved only when the payment succeeds or starts processing. A declined instrument is never saved.
- It is saved only for an order with a customer account. A guest order saves nothing.
- The shopper ticks the save checkbox, unless saving is required. Saving is required when the order has a subscription, or a pre-order that WooCommerce Pre-Orders charges upon release. The checkbox is then hidden and the payment method is always saved.
- A card that needs approval is saved after the approval, if the payment then succeeds.
- A payment method is saved once. When the customer already has a saved payment method of the same gateway with the same test instrument and the same renewal override, that one is used and no second one is added. The same instrument with another renewal override is a payment method of its own.

The **On renewals** sentence says so when nothing will be saved, for example "Nothing to renew with: the card is not saved. Save it to test renewal payments." A guest has no save checkbox: the sentence says the card is not saved because the order has no customer account, and a guest who creates an account on the classic checkout is told to log in first.

### Paying with a saved payment method

A logged-in shopper can pay with a saved payment method on the checkout and on the order payment page. The payment follows the saved instrument's `on_session` outcome (or `setup` when nothing is due). The renewal override and the queued outcomes of a saved payment method apply only when the customer is not present.

On the Checkout block a panel under the list of saved payment methods names the test instrument behind the selected one, with its outcome badge and the same two sentences. A saved bank account is listed there as "IBAN ending in 3000".

### Adding a payment method from My account

The instrument's `setup` outcome decides. `success` and `requires_action` both save the payment method: there is no order to carry a bank page, so no approval is asked for here. An error code shows "Payment method not added" with the reason. A payment method that is already saved with the same renewal override is not added again: the customer returns to the list of payment methods with a notice that says so. WooCommerce itself allows one new payment method every 20 seconds for each customer.

### When a payment fails

The shopper sees "Payment failed" with the reason, for example "Payment failed: Insufficient funds." When the **Payment result** setting forced the failure, the message names the setting instead, so a card marked "Succeeds" does not look broken. The order becomes `failed` and gets an order note with the reason, the error code and the test instrument. The shopper can pay again.

### When nothing is due

An order with a total of zero uses the instrument's `setup` outcome. Nothing is charged; the payment method is checked and saved. A card whose `setup` outcome is `requires_action` still goes to the bank page.

## Renewal payments

A renewal payment is a payment with the customer absent. The gateway looks at the order's saved payment method: the last payment token on the order that belongs to a Dummy gateway. The first rule that matches decides the outcome:

1. The **Payment result** setting of the gateway is `Failure`: the payment is declined with `generic_decline`. Queued outcomes are left in place.
2. The saved payment method has **queued next outcomes**: the first one is used and taken off the queue.
3. The saved payment method has a **renewal override** (the "Renewal payments" choice): it is used.
4. Otherwise the instrument's `off_session` outcome is used.

The override stays until someone changes it. The queue is used up one renewal at a time, so "decline twice, then recover" is a queue of two declines on a card that succeeds.

Where each can be set:

| | At checkout | Order screen | WP-CLI |
|---|---|---|---|
| Renewal override | "Renewal payments" | "Renewal payments" in the Dummy payment box | `token create`, `token update --off-session-outcome` |
| Queued next outcomes | no | shown, not editable | `token update --next-outcomes` |
| Instrument | "Test card" / "Test bank account" | shown, not editable | `token update --instrument` |

Choices for an override or a queued outcome:

- Card: `success`, `generic_decline`, `insufficient_funds`, `lost_card`, `stolen_card`, `expired_card`, `incorrect_cvc`, `processing_error`, `card_velocity_exceeded`, `authentication_required`.
- Bank account: `processing`, `insufficient_funds`, `debit_not_authorized`, `account_closed`.

What a renewal does to the order:

| Outcome | Order |
|---|---|
| `success` | Paid, with a transaction id. |
| An error code | `failed`, with an order note and the error code in the order meta. |
| `processing` | `on-hold` until the payment is confirmed or rejected. See [The bank debit flow](#the-bank-debit-flow). |

No renewal asks for approval. A card that needs it fails with `authentication_required`. The customer then pays the renewal order on its payment page and approves the payment there.

An order that has no saved Dummy payment method is paid with the default card and succeeds. See [Compatibility notes](#compatibility-notes).

A saved payment method belongs to the customer, not to one order. Changing its override, queue or instrument changes every later renewal that uses it.

## The 3D Secure flow

A card whose outcome is `requires_action` sends the shopper to a simulated bank page instead of the order-received page. The order keeps its status (`pending` on a first attempt) and gets the note "Dummy payment requires authentication." The cart is kept.

The page is titled "Approve this payment?" and shows the store, the order, the amount and the card. It is marked as a simulated bank page that takes no real payment. The shopper has three choices, and each says what it will do:

| Choice | Result |
|---|---|
| **Approve payment** | The instrument's `authenticated` outcome applies. For most cards the order is paid and the shopper lands on the order-received page. For "3D Secure required, then declined" and "Authenticate, then insufficient funds" the payment is declined after the approval. |
| **Fail authentication** | The order fails with `authentication_failed`. The shopper lands on the order payment page with the error and can pay again. |
| **Return to the store without deciding** | Nothing changes. The order stays unpaid and can be paid later from its payment page. |

When nothing is due the page asks "Approve this card?" and the button is "Approve card".

The address of the page is `/wc-api/wc_gateway_dummy_authentication/?order_id=<id>&key=<order key>`. The order key gives access, as it does for the order payment page. A wrong key gets a 403 response. A page opened for a payment that no longer waits for approval sends the visitor on to the order.

From WP-CLI, `payment authenticate` does what the shopper does on this page.

## The bank debit flow

1. The shopper pays with a test bank account. The outcome is `processing`.
2. The order becomes `on-hold`. The payment method is saved at this point if saving was asked for or required. The shopper lands on the order-received page.
3. The payment is settled:
   - **Confirmed**: the order is paid and gets a transaction id.
   - **Rejected**: the order fails with `insufficient_funds`, `debit_not_authorized` or `account_closed`.

Who settles it depends on the bank account:

- "Confirmed by hand" and "Mandate revoked" wait. Confirm or reject the payment in the Dummy payment box on the order screen, or with `wp dummy-gateway payment confirm` / `payment reject`.
- "Succeeds by itself" and "Fails by itself" settle after the **Settlement delay** of the gateway. The delay is read when the payment starts processing. You can still confirm or reject such a payment by hand first; its scheduled settlement is then cancelled.

A payment is settled once. Confirming or rejecting a payment that is no longer processing is refused and changes nothing. So is settling a payment whose order was moved on by hand: the order must still be `on-hold`, `pending`, `failed` or `cancelled`, the statuses WooCommerce completes a payment from.

A scheduled settlement belongs to one payment. Paying the order again cancels a settlement that is still scheduled for the earlier payment.

Self-settlement is an Action Scheduler action named `wc_gateway_dummy_settle_payment` in the group `wc-gateway-dummy`. To settle without waiting, run the action:

```bash
wp action-scheduler action list --hook=wc_gateway_dummy_settle_payment --status=pending --fields=id,args,scheduled_date
wp action-scheduler action run <action id>
```

The first value of `args` is the order id, the second the outcome.

Renewals follow the same flow: a renewal on a saved bank account puts the renewal order on hold until the payment is confirmed or rejected. "Mandate revoked" pays the first order and is rejected on every renewal with `debit_not_authorized`.

## The "Dummy payment" box on the order screen

The edit screen of an order paid with a Dummy payment method has a **Dummy payment** box in the side column, under the order actions. It works on both order storage types. It shows:

- The payment status: No payment yet, Requires authentication, Processing, Succeeded or Failed.
- The test card or test bank account of the last payment, with its number.
- **Last error**: the reason and the error code of a failed payment.
- **Transaction**: the transaction id of a paid order.
- **Settle this payment**, only while the payment is processing and the order can still be paid:
  - **Confirm payment** marks the order paid.
  - **Reject payment** fails the order with the reason selected above the button: Insufficient funds, Debit not authorized or Account closed.
- **Saved payment method**, when the order has one: its name and its payment token id.
- **Queued for the next renewals**, when the saved payment method has queued outcomes.
- **Renewal payments** with an **Update** button: changes the renewal override of the saved payment method. A line under the list says what the instrument does on its own.

Each action reloads the order screen with a notice that says what happened. An action on a payment that can no longer be settled changes nothing and says so. The actions need the capability to edit orders. They are plain forms and need no script.

The box has no button to charge an order or to approve a payment that waits for the shopper. Use WP-CLI for those.

## WP-CLI reference

The `wp dummy-gateway` commands drive every scenario without a browser. `wp help dummy-gateway` and `wp help dummy-gateway <command>` print the same reference from the code.

```text
wp dummy-gateway instrument list
wp dummy-gateway token create | list | get | update
wp dummy-gateway payment get | pay | charge | authenticate | confirm | reject
```

### Conventions

- Every command takes `--format=json` and then prints exactly one JSON document on stdout: an array for `list`, an object otherwise. Other formats are `table` (the default) and `yaml`; the two `list` commands also take `csv`.
- **A declined payment is a successful command.** It prints the payment with `status` `failed` and exits 0. Read `status` and `error_code` from the output.
- A command exits 1 only when it refuses to act. It then prints one `Error:` line on stderr, prints nothing on stdout, and has changed nothing.
- The customer option is `--user-id`. WP-CLI's own global `--user` is something else: it sets the user the command runs as.
- The examples use `jq` to read JSON.
- If you run WP-CLI through a wrapper (for example `wp-env run cli wp ...`), make sure only the command's own stdout ends up in your shell variables.

### The payment object

Every `payment` command prints the payment of the order after it acted.

```json
{"order_id":123,"order_status":"processing","status":"succeeded","instrument_id":"4242424242424242","error_code":"","transaction_id":"dummy_x7k2m9q4w1e8r5t3","token_id":45}
```

| Field | Meaning |
|---|---|
| `order_id` | The order. |
| `order_status` | The WooCommerce order status, without the `wc-` prefix. |
| `status` | The payment status, see below. |
| `instrument_id` | The test instrument of the last payment. |
| `error_code` | Why the last payment failed. Empty unless `status` is `failed`. |
| `transaction_id` | `dummy_` and a random id once the order is paid. |
| `token_id` | The saved payment method on the order, or 0. `charge` pays with it. |

Payment statuses:

| `status` | Meaning | Order status | Next |
|---|---|---|---|
| (empty) | No Dummy payment was taken yet. | Usually `pending` | `pay` or `charge` |
| `requires_action` | The shopper must approve the payment. | Unchanged: `pending`, or `failed` when a failed order is paid again | `authenticate` |
| `processing` | A bank debit waits to be settled. | `on-hold` | `confirm` or `reject` |
| `succeeded` | The order is paid. | `processing` or `completed` | Final |
| `failed` | The payment failed; `error_code` says why. | `failed` | `pay` or `charge` again |

### `payment get`

```text
wp dummy-gateway payment get <order_id> [--format=<format>]
```

Shows the payment. Changes nothing.

### `payment pay`

```text
wp dummy-gateway payment pay <order_id> [--instrument=<id>] [--token=<id>] [--save] [--off-session-outcome=<outcome>] [--authenticate=<result>] [--format=<format>]
```

Pays an order as if the shopper were present. It does what the checkout and the order payment page do.

- Pass exactly one of `--instrument` (a test instrument) and `--token` (a saved payment method of the order's customer and gateway).
- `--save` saves the payment method for the order's customer. Its token is the `token_id` of the output: the customer's existing token when the instrument is already saved with the same renewal override, else a new one. The payment method is saved without the flag when the order has a subscription, or a pre-order that WooCommerce Pre-Orders charges upon release.
- `--off-session-outcome` sets the renewal override of the payment method being saved.
- `--authenticate=approve` or `--authenticate=fail` decides the approval in the same command when the payment asks for one.
- The order must be `pending` or `failed`. A card pays a `dummy` order, a bank account a `dummy_bank_debit` order.

```bash
$ wp dummy-gateway payment pay 123 --instrument=4000000000009995 --format=json
{"order_id":123,"order_status":"failed","status":"failed","instrument_id":"4000000000009995","error_code":"insufficient_funds","transaction_id":"","token_id":0}

$ wp dummy-gateway payment pay 123 --instrument=4000000000003220 --format=json
{"order_id":123,"order_status":"pending","status":"requires_action","instrument_id":"4000000000003220","error_code":"","transaction_id":"","token_id":0}

$ wp dummy-gateway payment pay 123 --instrument=4242424242424242 --save --off-session-outcome=insufficient_funds --format=json
{"order_id":123,"order_status":"processing","status":"succeeded","instrument_id":"4242424242424242","error_code":"","transaction_id":"dummy_x7k2m9q4w1e8r5t3","token_id":45}
```

### `payment charge`

```text
wp dummy-gateway payment charge <order_id> [--format=<format>]
```

Charges an order with the shopper absent, as a renewal does. The outcome follows the rules in [Renewal payments](#renewal-payments). The order must need payment: `pending` or `failed`, with a total above zero. A failed order can be charged again; that is a retry.

When the Subscriptions Engine is active, the charge goes through its payment request, so the same code runs as on a real renewal. Otherwise it goes to the simulated processor directly.

```bash
$ wp dummy-gateway payment charge 124 --format=json
{"order_id":124,"order_status":"failed","status":"failed","instrument_id":"4242424242424242","error_code":"insufficient_funds","transaction_id":"","token_id":45}
```

### `payment authenticate`

```text
wp dummy-gateway payment authenticate <order_id> --result=<result> [--format=<format>]
```

`--result=approve` or `--result=fail`. Does what the shopper does on the simulated bank page. The payment must be `requires_action`, and the order `pending`, `failed`, `on-hold` or `cancelled`.

```bash
$ wp dummy-gateway payment authenticate 123 --result=fail --format=json
{"order_id":123,"order_status":"failed","status":"failed","instrument_id":"4000000000003220","error_code":"authentication_failed","transaction_id":"","token_id":0}
```

### `payment confirm` and `payment reject`

```text
wp dummy-gateway payment confirm <order_id> [--format=<format>]
wp dummy-gateway payment reject <order_id> [--error-code=<error_code>] [--format=<format>]
```

Settle a payment that is `processing`. `--error-code` is `insufficient_funds` (the default), `debit_not_authorized` or `account_closed`. The order must be `on-hold`, `pending`, `failed` or `cancelled`: an order that was moved to Processing or Completed by hand is refused. A settlement that is still scheduled for the payment is cancelled.

```bash
$ wp dummy-gateway payment confirm 125 --format=json
{"order_id":125,"order_status":"processing","status":"succeeded","instrument_id":"DE89370400440532013000","error_code":"","transaction_id":"dummy_p3o9i8u7y6t5r4e2","token_id":0}

$ wp dummy-gateway payment reject 126 --error-code=account_closed --format=json
{"order_id":126,"order_status":"failed","status":"failed","instrument_id":"DE89370400440532013000","error_code":"account_closed","transaction_id":"","token_id":0}
```

### The token object

```json
{"id":45,"user_id":2,"gateway_id":"dummy","type":"card","instrument_id":"4242424242424242","last4":"4242","off_session_outcome":"insufficient_funds","next_outcomes":["generic_decline"],"is_default":true,"display_name":"Visa ending in 4242 (expires 12/29)"}
```

| Field | Meaning |
|---|---|
| `id` | The payment token id. Pass it as `--token` to `payment pay`. |
| `user_id` | The customer the token belongs to. |
| `gateway_id` | `dummy` or `dummy_bank_debit`. |
| `type` | `card` or `bank_account`. |
| `instrument_id` | The test instrument the token stands for. |
| `last4` | The last four characters shown to the customer. |
| `off_session_outcome` | The renewal override. Empty: same as the instrument. |
| `next_outcomes` | The queued outcomes of the next renewals, in order. |
| `is_default` | Whether it is the customer's default payment method. |
| `display_name` | The name shown to the customer. |

### `token create`

```text
wp dummy-gateway token create --user-id=<id> --instrument=<id> [--gateway=<gateway>] [--off-session-outcome=<outcome>] [--default] [--format=<format>] [--porcelain]
```

Creates a saved payment method for a customer, without an order. It always creates a new token, also when the customer has the same instrument saved already; only a payment that saves uses an existing one. The gateway defaults to the one that takes the instrument. `--porcelain` prints only the new token id. A customer's first token becomes their default; `--default` makes a later one the default.

```bash
$ TOKEN=$(wp dummy-gateway token create --user-id=2 --instrument=4000002760003184 --porcelain)
```

### `token list` and `token get`

```text
wp dummy-gateway token list [--user-id=<id>] [--format=<format>]
wp dummy-gateway token get <token_id> [--format=<format>]
```

`list` prints at most 100 tokens for each gateway, ordered by id.

```bash
$ wp dummy-gateway token list --user-id=2 --format=json | jq -c 'map(.id)'
[45,46]
```

### `token update`

```text
wp dummy-gateway token update <token_id> [--instrument=<id>] [--off-session-outcome=<outcome>] [--next-outcomes=<outcomes>] [--format=<format>]
```

Pass at least one option. An option that is not passed leaves its value alone.

- `--off-session-outcome=<outcome>` sets the renewal override. An empty value (`--off-session-outcome=`) removes it.
- `--next-outcomes=<a,b,c>` replaces the queue. An empty value empties it.
- `--instrument=<id>` makes the token stand for another instrument of the same gateway. The brand and last four digits shown to the customer follow.

All values are checked before anything is written, so a refused update changes nothing.

```bash
$ wp dummy-gateway token update 45 --next-outcomes=generic_decline,insufficient_funds --format=json | jq -c .next_outcomes
["generic_decline","insufficient_funds"]
```

### `instrument list`

```text
wp dummy-gateway instrument list [--type=<type>] [--format=<format>]
```

`--type` is `card` or `bank_account`. Each instrument has these fields:

```json
{"id":"DE89370400440532013000","type":"bank_account","group":"bank_account","brand":"","last4":"3000","label":"Confirmed by hand","on_session":"processing","authenticated":"","off_session":"processing","setup":"success","settlement":"manual"}
```

`group` is `successful`, `declined`, `authentication` or `bank_account`. The outcome fields are explained in [Outcomes](#outcomes).

### Refusals

A refusal exits 1 and names what was wrong and what the choices are. Some examples:

```text
Error: Order 562 cannot be paid: its order status is "processing". "pay" takes an order that is "pending" or "failed".
Error: Order 575 does not need payment: its order status is "processing" and its total is 10.00. "charge" takes an order that is "pending" or "failed" with a total above zero.
Error: The payment of order 556 cannot be confirmed: its payment status is "succeeded" (order status "processing"). Only a payment in status "processing" can be confirmed.
Error: The payment of order 557 cannot be confirmed: its payment status is "processing", but its order status is "processing". WooCommerce completes a payment only for an order that is "pending", "failed", "on-hold" or "cancelled".
Error: Pass exactly one of --instrument=<id> and --token=<id>.
Error: Order 574 was not paid. Test instrument "DE89370400440532013000" cannot be used with the "dummy" payment method.
Error: "nope" does not reject a payment. Choices for --error-code: insufficient_funds, debit_not_authorized, account_closed.
Error: Token 158 was not updated. "processing" is not an off-session outcome. Choices: success, generic_decline, insufficient_funds, lost_card, stolen_card, expired_card, incorrect_cvc, processing_error, card_velocity_exceeded, authentication_required.
Error: "999999" is not the id of an order.
```

## Scenario recipes

Each recipe is a sequence you can paste into a shell. They need only WooCommerce and this plugin: plain orders stand in for the first order and for the renewal order of a subscription. With a subscriptions plugin, that plugin creates the renewal order and puts the saved payment method on it; the `payment` and `token` commands stay the same.

Run this setup once. `ADMIN` is the id of an administrator (`wp user list --role=administrator --field=ID`).

```bash
ADMIN=1
CUSTOMER=$(wp user create dummy-shopper dummy-shopper@example.com --role=customer --porcelain)
PRODUCT=$(wp wc product create --name="Dummy test product" --type=simple --regular_price=10 --user=$ADMIN --porcelain)

# Creates a pending order for the customer and prints its id. $1: dummy or dummy_bank_debit.
new_order() {
	wp wc shop_order create --customer_id="$CUSTOMER" --payment_method="$1" \
		--line_items="[{\"product_id\":$PRODUCT,\"quantity\":1}]" --user=$ADMIN --porcelain
}

# Puts a saved payment method on an order, as a subscriptions plugin does for a renewal order.
add_token() {
	wp eval "wc_get_order( $1 )->add_payment_token( WC_Payment_Tokens::get( $2 ) );"
}
```

Enable Dummy Bank Debit first if you run the bank debit recipes.

### A renewal declines, then recovers on retry

```bash
FIRST=$(new_order dummy)
TOKEN=$(wp dummy-gateway payment pay "$FIRST" --instrument=4242424242424242 --save --format=json | jq .token_id)

# The next renewal is declined once. After that the card succeeds again.
wp dummy-gateway token update "$TOKEN" --next-outcomes=insufficient_funds

RENEWAL=$(new_order dummy)
add_token "$RENEWAL" "$TOKEN"

wp dummy-gateway payment charge "$RENEWAL" --format=json | jq -r '.status + " " + .error_code'
# failed insufficient_funds

wp dummy-gateway payment charge "$RENEWAL" --format=json | jq -r '.status + " " + .order_status'
# succeeded processing
```

To decline several times, queue several outcomes: `--next-outcomes=generic_decline,insufficient_funds`.

### A renewal needs authentication and the customer pays it

```bash
FIRST=$(new_order dummy)
TOKEN=$(wp dummy-gateway payment pay "$FIRST" --instrument=4000002760003184 --save --authenticate=approve --format=json | jq .token_id)

RENEWAL=$(new_order dummy)
add_token "$RENEWAL" "$TOKEN"

wp dummy-gateway payment charge "$RENEWAL" --format=json | jq -r '.status + " " + .error_code'
# failed authentication_required

# The customer pays the failed renewal order with the saved card, and approves.
wp dummy-gateway payment pay "$RENEWAL" --token="$TOKEN" --format=json | jq -r '.status + " " + .order_status'
# requires_action failed

wp dummy-gateway payment authenticate "$RENEWAL" --result=approve --format=json | jq -r '.status + " " + .order_status'
# succeeded processing
```

To see the bank page in a browser instead, open the order payment page of the renewal order as the customer and pay with the saved card.

Any saved card can be made to behave this way: `wp dummy-gateway token update <id> --off-session-outcome=authentication_required`.

### A bank debit renewal is confirmed late

```bash
FIRST=$(new_order dummy_bank_debit)
TOKEN=$(wp dummy-gateway payment pay "$FIRST" --instrument=DE89370400440532013000 --save --format=json | jq .token_id)
wp dummy-gateway payment confirm "$FIRST"

RENEWAL=$(new_order dummy_bank_debit)
add_token "$RENEWAL" "$TOKEN"

wp dummy-gateway payment charge "$RENEWAL" --format=json | jq -r '.status + " " + .order_status'
# processing on-hold

# Later, the bank confirms.
wp dummy-gateway payment confirm "$RENEWAL" --format=json | jq -r '.status + " " + .order_status'
# succeeded processing
```

### A bank debit renewal is rejected

Continue from the recipe above, or create the token the same way.

```bash
RENEWAL=$(new_order dummy_bank_debit)
add_token "$RENEWAL" "$TOKEN"

wp dummy-gateway payment charge "$RENEWAL" --format=json | jq -r '.status + " " + .order_status'
# processing on-hold

wp dummy-gateway payment reject "$RENEWAL" --error-code=insufficient_funds --format=json | jq -r '.status + " " + .error_code'
# failed insufficient_funds
```

To reject the renewal at once, without the time on hold, as when the customer revoked the mandate:

```bash
wp dummy-gateway token update "$TOKEN" --off-session-outcome=debit_not_authorized

RENEWAL=$(new_order dummy_bank_debit)
add_token "$RENEWAL" "$TOKEN"
wp dummy-gateway payment charge "$RENEWAL" --format=json | jq -r '.status + " " + .error_code'
# failed debit_not_authorized
```

The "Mandate revoked" bank account (`DE84370400440000454545`) does the same without an override.

### A card that worked at checkout expires later

```bash
FIRST=$(new_order dummy)
TOKEN=$(wp dummy-gateway payment pay "$FIRST" --instrument=4242424242424242 --save --format=json | jq .token_id)

# Time passes: the card expires.
wp dummy-gateway token update "$TOKEN" --off-session-outcome=expired_card

RENEWAL=$(new_order dummy)
add_token "$RENEWAL" "$TOKEN"

wp dummy-gateway payment charge "$RENEWAL" --format=json | jq -r '.status + " " + .error_code'
# failed expired_card

# The customer pays the renewal order with a new card and saves it.
wp dummy-gateway payment pay "$RENEWAL" --instrument=5555555555554444 --save --format=json | jq -r '.status + " " + (.token_id | tostring)'
# succeeded <id of the new token>
```

The override keeps the card usable when the customer is present. To make it fail everywhere, swap the instrument instead: `wp dummy-gateway token update "$TOKEN" --instrument=4000000000000069`.

### A card that works at checkout and fails on every renewal

No WP-CLI is needed: at checkout, pick a card that succeeds and set **Renewal payments** to the failure you want. From WP-CLI:

```bash
wp dummy-gateway payment pay "$(new_order dummy)" --instrument=4242424242424242 --save --off-session-outcome=insufficient_funds
```

### Cleaning up

Orders, payment tokens, the product and the customer are ordinary WooCommerce data. Delete them with `wp wc shop_order delete <id> --force=true --user=$ADMIN`, `wp wc product delete <id> --force=true --user=$ADMIN` and `wp user delete <id> --yes`, or reset the test site. Deleting the customer also deletes their saved payment methods.

## Subscriptions integration

The gateways take renewal payments from two sources. Both end in the same simulated processor, so the instruments and the saved payment method behave the same way with either.

### Subscriptions Engine

The [Subscriptions Engine](https://github.com/woocommerce/woocommerce/tree/trunk/packages/php/woocommerce-subscriptions-engine) is a WooCommerce package that brokers payments between subscription extensions and gateways. This plugin is a small, complete example of a gateway that speaks its contract:

- **Features.** Both gateways list `subscriptions_engine` in `$supports`, which means "this gateway takes the engine's scheduled payments". They also list WooCommerce's existing `subscriptions` feature, which an extension checks before it asks for a renewal payment.
- **Scheduled payment.** The gateways listen on `woocommerce_subscriptions_engine_scheduled_payment_dummy` and `woocommerce_subscriptions_engine_scheduled_payment_dummy_bank_debit`. The action passes one argument, the order to pay. The gateway charges the order total against the saved payment method on the order.
- **Reporting the result.** The action returns nothing. The gateway reports through the order: paid, `failed`, or `on-hold` while a bank debit is processing. The details are in the order meta listed under [Data reference](#data-reference).
- **Paying once.** An order that no longer needs payment is left alone, so a repeated request cannot pay it twice.
- **Saving the payment method.** The gateway asks `Payments::requires_reusable_payment_method()` whether the order, or the current cart, needs a payment method that can be charged later. When it does, the save checkbox is hidden and the payment method is saved. The answer is worked out when the payment fields are printed and again when the payment is taken.

An extension asks for a payment like this:

```php
use Automattic\WooCommerce\SubscriptionsEngine\Api\Payments;

if ( Payments::gateway_supports( $order->get_payment_method(), 'subscriptions' ) ) {
	// True means the request reached the gateway. It does not say the payment succeeded.
	$is_requested = Payments::process_scheduled_payment( $order );

	// Read the result from the order status.
}
```

`wp dummy-gateway payment charge` makes the same call when the engine is active.

### WooCommerce Subscriptions

The gateways listen on WooCommerce Subscriptions' `woocommerce_scheduled_subscription_payment_dummy` and `woocommerce_scheduled_subscription_payment_dummy_bank_debit`. The action passes the amount and the renewal order; the gateway charges the order total. The saved payment method is looked up on the renewal order first, then on the subscription the order renews. A payment method saved while an order is paid is also put on the subscriptions that order belongs to, whether it is their first order, a renewal order the customer pays, a resubscribe order or a switch order. Saving is required when the cart or the order contains a subscription.

This path was built from the plugin's public hooks and functions. See [Compatibility notes](#compatibility-notes).

## Data reference

What tests and other code can read.

Order meta, written by the simulated processor:

| Key | Value |
|---|---|
| `_dummy_payment_status` | `succeeded`, `requires_action`, `processing` or `failed`. |
| `_dummy_payment_instrument` | The id of the instrument the last payment used. |
| `_dummy_payment_error_code` | The error code of the last failure. Removed when a later payment succeeds or starts processing. |

The transaction id of a paid order is `dummy_` and 16 random characters. Each payment starts by clearing the status and the error code, so values copied from another order do not leak into a new payment. `_dummy_payment_save_method` is internal: it holds a requested save until the payment token exists.

Payment token meta (read it with `WC_Payment_Token::get_meta()`):

| Key | Value |
|---|---|
| `instrument` | The id of the instrument the token stands for. |
| `off_session_outcome` | The renewal override, or an empty string. |
| `next_outcomes` | The queued outcomes, as a list. |

Request fields of the payment form, where `{id}` is the gateway id:

| Field | Value |
|---|---|
| `wc-{id}-instrument` | The instrument id. A request without it pays with the default instrument. |
| `wc-{id}-off-session-outcome` | The renewal override for a new payment method, or empty. |
| `wc-{id}-payment-token` | The id of a saved payment method, or `new`. A WooCommerce field. |
| `wc-{id}-new-payment-method` | Whether to save the payment method. A WooCommerce field. |

Hooks of this plugin:

| Hook | Use |
|---|---|
| `woocommerce_dummy_gateway_icon` (filter) | The icon URL of the payment methods. |
| `wc_gateway_dummy_settle_payment` (action) | The scheduled self-settlement. Arguments: order id, outcome. |

## Compatibility notes

- **The "Payment result" setting.** It existed before the test instruments and still works as an override. With `Failure`, every new payment of that gateway is declined with `generic_decline`: at checkout, on the order payment page, on **Add payment method** and on renewals. The order note and the shopper's error message say the setting caused it. Queued outcomes are not used up. Payments that already wait for approval or settlement are not affected. With `Success`, the instruments decide.
- **Orders with no saved payment method.** A renewal for an order that has no Dummy payment token is paid with the default card and succeeds. This keeps subscriptions working that were bought before the gateway saved payment methods, and orders created by hand.
- **Requests without the instrument field.** A checkout request that names no instrument pays with the default instrument of the gateway. For the card gateway that is a card that succeeds, so existing automated checkouts keep working.
- **"Hide at checkout for non-admin users".** The setting hides a gateway where a visitor chooses a payment method: on both checkouts, on the order payment page and on **Add payment method**, together with the visitor's saved payment methods of that gateway. The gateway stays registered, so scheduled renewals, WP-CLI and cron reach it without a user. One consequence: a customer whose renewal with a hidden gateway fails cannot pay that order with it, because the order payment page does not offer it to them.
- **The order payment page preselects the default saved payment method.** WooCommerce preselects the customer's default saved payment method there. For a failed renewal order that may not be the one saved on the subscription. Check the selection before you pay when a scenario depends on the payment method.
- **Missing build output.** The built scripts and styles are not in the repository. Without them the classic checkout still works, with plain select lists; and the Checkout block does not offer the Dummy payment methods. The order screen box needs no built files. See [Development](#development).
- **WooCommerce Subscriptions.** The integration described above was not exercised with WooCommerce Subscriptions while these features were built. Treat it as untested and verify it on your setup.
- **WooCommerce Pre-Orders.** The card gateway declares the `pre-orders` feature; Dummy Bank Debit does not. A pre-order charged upon release is accepted at checkout without a charge when the card's outcome is `success`, at once or after the shopper approves it on the bank page, and is charged as a renewal payment when Pre-Orders releases it. Saving is required for such an order, so the release payment follows the saved card; a guest order saves nothing and is charged with the default card. This path was not exercised with Pre-Orders either: treat it as untested and verify it on your setup.

## Not simulated

- **Refunds.** The gateways do not declare the `refunds` feature. Refund an order by hand in WooCommerce.
- **Disputes and chargebacks.**
- **Changing a subscription's payment method.** The gateways declare the `subscription_payment_method_change_customer` and `subscription_payment_method_change_admin` features, but have no code of their own for those flows.
- **Mandates.** A bank account has no mandate to accept, show or revoke. "Mandate revoked" is only an account whose renewals are rejected with `debit_not_authorized`.
- **Typed card details.** There is no number, expiry or CVC field and no validation. Instruments come from the list.
- **Approval outside an order.** No bank page is shown on **Add payment method**, and no renewal asks for approval.
- **Separate authorization and capture, partial payments, payouts, fees, currencies and webhooks.** A payment covers the order total and reports through the order only.

## Development

The built files in `assets/` are not in the repository. Build them before you use a git checkout of the plugin.

```bash
nvm use
npm install
npm run packages-update
npm run build:release
```

- `nvm use` selects the Node.js version in `.nvmrc` (20).
- `npm run packages-update` updates the WordPress packages to their latest versions. Skip it to build with the versions already installed.
- `npm run build:release` builds the scripts and styles, builds the translation template, and makes `woocommerce-gateway-dummy.zip`.
- `npm run build` does the same without the zip.

The translation step needs WP-CLI (`wp`) on the machine that builds. To build only the scripts and styles, which is all a test site needs:

```bash
npx wp-scripts build
```

`npm start` rebuilds on every change. The sources are in `resources/js/`: `frontend/index.js` (Checkout block) and `frontend/classic.js` (classic checkout). The output goes to `assets/js/`.

Lint the scripts and styles:

```bash
npx wp-scripts lint-js resources/js
npx wp-scripts lint-style 'resources/**/*.scss'
```

The PHP coding standard is in `phpcs.xml` (WooCommerce-Core, WordPress-Extra and PHPCompatibility for PHP 7.4 and later). The repository has no Composer setup, so run it with a PHP_CodeSniffer install that has those standards:

```bash
phpcs --standard=phpcs.xml .
```
