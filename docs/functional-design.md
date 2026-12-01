# CGS functional design — v0.1

- New Zealand market, NZD, one initial warehouse, both GST-exclusive and inclusive selling prices.
- Small initial catalogue: flags, many variants, individual units and 9/18-hole bundles, spares and custom tournament packages. Stock held at physical SKU level. Custom artwork and production specifications separate from stock variants.
- Retail and trade pricing may differ; credit approval independent of pricing. Flexible negotiated manual sales, quotes, price overrides, free items and package deals; show estimated margin internally.
- Online and manual sales converge on one order model. Guests and unapproved customers pay via Stripe; approved customers may buy on account. Back orders prepaid unless on account. Sales administration task for account invoicing.
- Inventory tracks physical, reserved and available stock; movements audited; temporary checkout reservations; back order requirements.
- Multiple suppliers: key overseas product supplier and independent sister company for printing/customisation. Purchase orders initially drafted for review; track work in progress and partial shipments.
- Configurable delivery rules including region, weight, flat rate, free threshold; capture dimensions and weight.
- Sales, Delivery, Operations and system administrator roles; multiple roles per staff member.
- Xero preferred; integration later, initial manual invoicing task.
- Order/payment/fulfilment statuses independent. Customer order should preserve agreed prices and production instructions.
