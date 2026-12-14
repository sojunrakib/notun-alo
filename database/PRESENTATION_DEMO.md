# Presentation demo

Run `php database/seed_presentation_demo.php` from the project directory after applying the cancellation, completion-date, and churn migrations. The script creates labelled presentation records in the configured database and uses `demo_seed_records` to avoid duplicates. It does not reset existing customer balances, restock existing products, overwrite passwords, or reset completed demo actions on subsequent runs. Everything added to the database is committed in one transaction.

## Open the demo

- Agent: `presentation.agent@notunalo.test`
- Customer: `presentation.samira@notunalo.test`
- Password for these local presentation accounts: `DemoAlo2026!`
- Other demo customers: `presentation.rafi@notunalo.test`, `presentation.nadia@notunalo.test`, `presentation.imran@notunalo.test`.
- Churn examples: `presentation.reconnect@notunalo.test` (orange) and `presentation.inactive@notunalo.test` (red). Logging in to these accounts will correctly make them healthy on the next score refresh, so view them from the existing admin account when presenting the inactive examples.

Use the existing admin login to see the updated dashboard, inventory, orders, cancellations, and churn monitor. The demo agent starts with ten assigned tasks over two pages. There are two saved plastic reviews ready for confirmation (one with multiple photos), one plastic task ready for upload, ordinary paper/metal tasks, and two assigned parcel deliveries.

## Initial dataset

- 7 demo accounts: 1 agent, 4 active customers, and 2 inactive customers.
- 8 shop products: ReLeaf Recycled Paper Notebook (220 points / Tk 149), SecondLife Recycled Plastic Planter (360 points / Tk 249), ReThread Upcycled Cotton Tote (280 points / Tk 199), ReCircle Recycled Cork Coasters (160 points / Tk 119), ReWood Reclaimed Desk Organizer (480 points / Tk 349), ReGlass Recycled Green Vase (420 points / Tk 299), ReWrite Newspaper Pencil Set (100 points / Tk 79), and ReDenim Upcycled Card Wallet (320 points / Tk 229).
- Available stock after demo order reservations: 30 notebooks, 18 planters, 8 totes.
- Additional available stock: 40 coaster sets, 18 desk organizers, 22 vases, 60 pencil sets, and 15 wallets.
- 22 customer pickups: 8 assigned, 2 pending, 3 completed, 9 cancelled.
- 10 linked delivery tasks: 2 assigned, 2 completed, 6 cancelled.
- 12 orders: 2 assigned, 2 delivered, 1 confirmed, 1 pending, 6 cancelled.
- 3 saved plastic reviews, with 4 photo records; photos are attached only to Plastic collection requests.
- 15 cancellation records with reasons covering every preset and Other, including points orders with their original charges refunded and cash orders cancelled before payment.

Request, completion, delivery, and cancellation timestamps are populated consistently. Completed collections credit recycling rewards; points orders deduct their saved original charge. Noncancelled orders reserve stock. The cancelled order has no net points or stock deduction after its refund. Active demo customers start with 1,200 promotional points; their lifetime recycling points include only completed collections.

Plastic demo media are copies of existing saved original and annotated images, together with their saved detection metadata. They demonstrate previous detection output; the seeder does not claim to run a new analysis. Copies are named `uploads/plastic_reviews/presentation_demo_*`. No photos are attached to paper, metal, or delivery tasks.

`php tests/presentation_demo_verify.php` validates the initial dataset, media, balances of order reservations, completion links, refund information, and churn examples. Some initial-state checks will naturally change after you interact with the demo.

## Product artwork

Generated with the built-in imagegen tool, and copied into the project:

- `assets/images/demo-products/recycled-notebook.png`
- `assets/images/demo-products/recycled-planter.png`
- `assets/images/demo-products/upcycled-tote.png`
- `assets/images/demo-products/recycled-coasters.png`
- `assets/images/demo-products/reclaimed-desk-organizer.png`
- `assets/images/demo-products/recycled-glass-vase.png`
- `assets/images/demo-products/recycled-pencil-set.png`
- `assets/images/demo-products/upcycled-denim-wallet.png`

Prompts used:

1. Photorealistic ecommerce catalog product photograph, square composition: one attractive A5 spiral-bound notebook made from recycled kraft paper, subtly speckled warm beige cover, small debossed recycling symbol, pages visible, lying at a slight angle on pale sage green studio background. Soft natural light, premium sustainable stationery styling, sharp paper texture. Single product only, no words, no labels, no watermark.
2. Photorealistic ecommerce catalog product photograph, square composition: one small cylindrical plant pot made from recycled plastic, muted sage green with visible fine terrazzo-like recycled flecks, holding a healthy small pothos plant. Pale warm ivory studio background, soft natural light, modern sustainable homeware product styling. Whole pot and leaves visible, no text, no watermark.
3. Photorealistic ecommerce catalog product photograph, square composition: a single reusable tote bag made from upcycled cotton fabric, natural unbleached cream with olive green handles and a small simple leaf embroidery, standing upright on a pale sage green seamless studio background. Soft natural light, premium sustainable lifestyle product styling, visible fabric texture, no wording, no watermark.
4. Photorealistic ecommerce product catalog photo, square composition. A set of four circular drink coasters made of compressed recycled cork and paper, subtle natural speckled texture, stacked and arranged tastefully. Warm ivory and pale sage studio backdrop, soft natural lighting, premium sustainable product styling, full product visible, accurate material texture, no text, no watermark.
5. Photorealistic ecommerce product catalog photo, square composition. A compact desktop pencil organizer made from reclaimed warm wood, three compartments holding a few pencils, clean simple sustainable design. Warm ivory and pale sage studio backdrop, soft natural lighting, premium sustainable product styling, full product visible, accurate material texture, no text, no watermark.
6. Photorealistic ecommerce product catalog photo, square composition. One elegant small vase made from recycled pale green glass, subtle bubbles and handformed texture, holding two simple dried grass stems. Warm ivory and pale sage studio backdrop, soft natural lighting, premium sustainable product styling, full product visible, accurate material texture, no text, no watermark.
7. Photorealistic ecommerce product catalog photo, square composition. A tidy set of six pencils made from tightly rolled recycled newspaper, exposed striped paper ends visible, unbranded, tied with a small natural twine loop. Warm ivory and pale sage studio backdrop, soft natural lighting, premium sustainable product styling, full product visible, accurate material texture, no text, no watermark.
8. Photorealistic ecommerce product catalog photo, square composition. One small folded card wallet made from upcycled denim fabric, neat visible stitching and a small tan fabric tab, open slightly to reveal card slots, no cards or logos. Warm ivory and pale sage studio backdrop, soft natural lighting, premium sustainable product styling, full product visible, accurate material texture, no text, no watermark.
