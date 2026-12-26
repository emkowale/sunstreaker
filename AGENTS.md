# Sunstreaker plugin instructions

These instructions apply to all work under this plugin directory.

## Mission

Build dependable, product-faithful color previews and decoration layouts from
approved product-only source flats. The immediate pilot is the Gildan 5000.
Keep the customer experience simple, but fail clearly in the WordPress admin
when required source material is missing.

The active checkpoint and acceptance gates are in
`SUNSTREAKER_OBJECTIVES.md`. Read that file before changing the blank-image
pipeline. Update its Current checkpoint before ending any work session that
changes verified status, decisions, blockers, or the next action.

Detailed evidence and rationale live in
`../../../../private/find-your-gear/Sunstreaker Research.md`. Keep the
objective file concise; put research findings and source evidence there.

## Non-negotiable source rules

- Start with product-only flats. Reject people, models, mannequins, hangers,
  artwork, staged scenes, and lifestyle photography.
- A garment with real front and back decoration surfaces requires an approved
  neutral front flat and neutral back flat of the exact same product/style.
  Prefer the same grey color for both.
- Never reconstruct a back from a front, remove a person to invent a flat, or
  infer hidden product construction.
- Validate every required view independently. A filename, URL suffix,
  successful download, or clean background does not prove an image is a flat.
- Use a verified exact-color vendor flat unchanged when available. Recolor the
  approved neutral geometry master only when that view/color is unavailable.
- Recoloring must preserve silhouette, neckline, seams, hems, folds, shadows,
  texture, scale, crop, and alpha edges.
- A failed or unapproved render must never replace the last usable storefront
  image.
- Preserve vendor media and shared attachments. Regeneration may replace only
  unreferenced media generated and owned by Sunstreaker.

## Product view requirements

Required views follow the real product; do not force everything into a garment
front/back template.

- Two-sided garment: require approved neutral front and back flats.
- One-sided garment: require only the meaningful supported view and label the
  other view unsupported.
- Bag or accessory: define its real decoration views, which may be front/back,
  front-only, side, top, or another explicit name.
- Other non-garment product: use only its real meaningful product views and a
  product-specific layout. Never invent garment geometry.
- Use the approved diagonal front/back layout only when both approved views
  exist. Keep identical coordinates across all colors for that product.

## Missing-source behavior

Fail closed when a required master cannot be resolved. The WordPress admin UI
must state the product and missing view in plain language and let the user
upload or select the correct product-only flat. Do not expose guessed vendor
URLs as a customer task.

Example: `Gildan 5000 needs a product-only back flat. Upload or select a
neutral-color back view with no person, mannequin, hanger, artwork, or staged
background.`

Show all required masters together for admin approval. Do not enable color
generation until the complete required-view set is approved.

## Manifest and workflow

Each product manifest must record:

- vendor and exact style identity;
- product type and required named views;
- source attachment/file and source color for every view;
- whether each source is vendor-exact or a generated color variant;
- visual approval state for every geometry master;
- generated color, source master, output attachment, and review state; and
- the approved layout type and normalized coordinates.

Work in this order:

1. Resolve and visually verify the required neutral geometry masters.
2. Request missing sources through the admin interface.
3. Obtain explicit admin approval of the complete source set.
4. Preserve genuine exact-color flats and generate only missing colors.
5. Review front and back independently at full resolution and storefront size.
6. Compose the approved layout with fixed product-specific coordinates.
7. Verify preview, saved output, cart/order data, regeneration, and mobile and
   desktop behavior before marking the product batch-ready.

Do not report completion percentages based on image availability. Report
passed products over attempted products and name the current acceptance gate.
