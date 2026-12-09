# SilverShop Gift Wrap

Gift options for [SilverShop](https://github.com/silvershop/silverstripe-shop) on SilverStripe CMS 6: an opt-in
**"this is a gift"** block at checkout with a gift **message** (and optional *From* / *To* names), plus
**CMS-managed paid gift-wrap options** (name, price, preview image) charged as a single, untaxed order modifier.

Everything hangs off hooks and config that core already exposes — nothing overrides a core method or controller, and
the whole module is a silent no-op until a shop adds a wrap option or offers the gift block.

- **Order-level** in v1 (one message + one wrap per order). Per-item gift options are a later slice.
- The wrap fee is a **flat fee** (a chargeable `OrderModifier`), not a stock-tracked SKU.
- **Untaxed by default**, exactly like shipping (core's `FlatTax` taxes item lines only). A VAT tie-in is available
  when `silvershop-suite/vat-compliance` is installed.

> **Naming.** The package is `silvershop-suite/gift-wrap` (it closes the suite's "gift message / gift-wrap" gap),
> but its scope is really Adobe's broader **"gift options"**: it does the gift *message* and (later) the gift
> *receipt* as well as paid *wrapping*.

## Requirements

- PHP 8.3 / 8.4
- `silverstripe/framework` ^6.0, `silverstripe/cms` ^6.0
- `silvershop/core` ^6.2

## Installation

```bash
composer require silvershop-suite/gift-wrap
```

Then run `dev/build?flush=all`.

## How it works

### Data model (order-level)

`GiftOrderExtension` adds to `SilverShop\Model\Order`:

| Field | Type | Notes |
|---|---|---|
| `IsGift` | `Boolean` | the opt-in; gates the message + wrap |
| `GiftMessage` | `Text` | free text, capped by `max_message_length` (default 500) |
| `GiftFrom` | `Varchar(100)` | optional, behind `enable_from_to` |
| `GiftTo` | `Varchar(100)` | optional, behind `enable_from_to` |
| `GiftWrapOption` | `has_one` | the chosen wrap option (0 = no paid wrap) |

Accessors on the order (mirroring how core keeps `Notes` on the order): `IsGiftWrapped()`, `GiftWrapFee()`,
`NiceGiftMessage()` (escaped, line breaks preserved) and `HasGiftDetails()`.

### Wrap options (CMS)

`GiftWrapOption` is a CMS-managed `DataObject` (name, price, preview image, active flag, drag-sortable) managed under
**CMS → Gift wrapping** (`GiftWrapAdmin`). This is the BigCommerce / Adobe Commerce "reusable wrap options" shape.
Only **active** options appear in the checkout picker.

### The paid-wrap fee

`GiftWrapModifier` is a standard chargeable `OrderModifier` that copies the optional-modifier idiom from
`silvershop/discounts`' `OrderDiscountModifier`: it does **not** override `required()` (so it is always created and
participates), returns `0` from `value()` when the order is not a paid-wrap gift, and hides its own line via
`ShowInTable()` → `Amount > 0`. It is registered **before Tax** in `Order.modifiers`, so the pipeline reads
`SubTotal → Shipping → Gift wrap → Tax → Discounts → Total`.

### Checkout block

`GiftOptionsCheckoutComponent` mirrors core's `Notes` component (a checkbox + textarea, optional From/To, and the
wrap picker). It is wired into single-page checkout with a **composable Injector `calls: addComponent` entry**
(the `shipping-myparcel` idiom), **not** a `class:` subclass of the checkout config — so it coexists with
`vat-compliance` and any other module that also customises checkout, instead of clobbering them. Because of a core
namespaced-proxy quirk the block lands toward the **end** of the checkout form (acceptable for a gift block; a shop
that needs precise placement can slot the exposed component into a custom `CheckoutStep`).

To opt out, remove or re-point that `calls:` entry in your project config.

**Stepped checkout:** `SteppedCheckoutExtension` puts the block on a step before the summary, so the wrap fee is in
the totals before the customer orders: the delivery step of `silvershop/shipping` when the shop has one, else the
delivery address step. Choose another step, or none:

```yaml
SilverShop\GiftWrap\Extension\SteppedCheckoutExtension:
  # 'auto' (default), 'contactdetails', 'shippingaddress', 'shippingmethod' or '' (none)
  step: 'contactdetails'
```

### Surfacing the gift details

The gift data lives on the order, so it is available in any order-scoped template. This module ships a functional,
unstyled include you can drop into the confirmation page, the receipt email or the account order view:

```ss
<% include SilverShop/GiftWrap/Includes/GiftDetails %>
```

`silvershop-suite/storefront` provides the styled version.

## Configuration

All configurable via YAML and documented inline in `_config/gift-wrap.yml`:

```yaml
SilverShop\GiftWrap\Extension\GiftOrderExtension:
  max_message_length: 500          # cap on the gift message (characters)
  enable_from_to: false            # offer the optional From / To name fields
  require_message_when_gift: false # make a message mandatory when "is a gift" is ticked
```

## Soft dependencies

None are required; each is a `moduleexists` / `class_exists`-guarded, silent no-op when absent.

| Module | What it adds |
|---|---|
| `silvershop-suite/shipping-labels` | Gift receipt on the price-free packing slip (gift-receipt slice — see *Roadmap*). |
| `silvershop-suite/vat-compliance` | A configurable gift-wrap tax class + the wrap fee folded into the per-rate VAT breakdown. |
| `silvershop-suite/invoicing` | The wrap-fee line on the invoice (snapshotted automatically) + an optional "gift" note. |
| `silvershop-suite/order-admin` | A 🎁 gift badge and the gift details in the modern order screen. |
| `silvershop-suite/storefront` | The styled gift block / templates. |
| `silvershop/stock` | Model wrap as stock-tracked inventory instead of a flat fee (later slice). |

## Roadmap (slices)

1. **Message + is-gift at checkout** — ✅ shipped.
2. **Paid wrap + CMS wrap options** — ✅ shipped.
3. **Gift receipt / price suppression** — ⏳ *deferred.* The gift data already lives on the order (so it renders in
   the packing-slip scope); what is missing is a clean extension point in `shipping-labels`' `PackingSlip.ss`.
   Rather than fragile-override another module's slip template, this slice lands once that slip exposes an
   `<% include %>` / `updatePackingSlip` hook — then gift-wrap drops in a `moduleexists`-guarded gift note and the
   slip doubles as the gift receipt. The buyer's invoice always stays full-price.
4. **Per-item options + multiple wrap styles** — planned.
5. **Later** — printed gift card; wrap as a stock-tracked buyable; carrier gift-note pass-through.

## Tax treatment

The wrap fee is **untaxed by default** (a chargeable modifier, like shipping), and the configured wrap price is
treated as **VAT-inclusive** (NL B2C default). When `silvershop-suite/vat-compliance` is installed, a gift-wrap tax
class can be assigned and the wrap line folded into the per-rate VAT table.

## Development

```bash
composer install
composer run lint   # PHP_CodeSniffer (PSR-12)
composer run stan   # PHPStan (cambis/silverstan, level 5)
composer test       # PHPUnit
```

## Credits

Built and maintained by Remy Vaartjes and the SilverShop-Suite Contributors.

## License

BSD-3-Clause. © 2026 Remy Vaartjes and the SilverShop-Suite Contributors. See [LICENSE](LICENSE).
