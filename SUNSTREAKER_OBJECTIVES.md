# Sunstreaker objectives and checkpoint

This is the short, active tracker for the blank-image pipeline. Read the
plugin's `AGENTS.md` first. Do not advance to the next objective until the
current objective passes its acceptance gate. Update this checkpoint whenever
verified status, decisions, blockers, or the next action changes.

## Outcome

For each supported product, build every available color from verified
product-only flats and place the approved views into a stable, repeatable
layout without changing product construction or losing the last usable
storefront image.

## Acceptance gates

### 1. Required-view manifest and source request

- Classify the product and explicitly list its required named views.
- Require an approved neutral product-only flat for each required view.
- Reject humans, models, mannequins, hangers, artwork, and staged scenes.
- Fail closed when a required view is missing.
- Show a plain-language admin notice with upload/media-selection controls.
- Show the complete source set together and require approval before generation.

### 2. Geometry-master preservation

- Remove only the connected background and produce clean transparent edges.
- Preserve exact silhouette, neckline, seams, hems, folds, shadows, texture,
  scale, and crop.
- Save normalized geometry and bounds for every approved view.
- Keep the vendor source immutable and separate from generated media.

### 3. Exact colors and generated colors

- Use verified exact-color flats unchanged whenever available.
- Recolor the approved neutral master only for missing view/color pairs.
- Validate a dark color, a saturated color, and a light color at full
  resolution and storefront size before batch generation.
- Record source master, color reference, output, and review state.

### 4. Product-specific layout

- Use the approved diagonal front/back layout only for products with both
  approved views.
- Keep view scale and coordinates identical across all colors of one product.
- Use an approved single-view or other named-view layout for products whose
  real construction differs, including bags and non-garments.

### 5. WordPress and batch safety

- Preview and saved output must match.
- Color changes must update the gallery and Sunstreaker boundaries correctly.
- Cart, order, mockup, and production data must retain the selected product
  color and view sources.
- Failed renders must not be saved or replace usable media.
- Regeneration may replace only unreferenced Sunstreaker-owned attachments.
- Verify relevant desktop and mobile flows.

## Current checkpoint

**Current gate: Objective 1 — required-view manifest and source request.**

Decision complete:

- Product-only neutral geometry masters are mandatory for all required views.
- Modeled-photo reconstruction and front-to-back invention are prohibited.
- Required views follow the real product; front/back is not universal.
- Missing required flats must be requested through the Sunstreaker admin UI.

Verified pilot evidence:

- The Gildan 5000/GD210 is the first pilot.
- Genuine person-free Gildan 5000 Sport Grey and Red back flats were located.
- One Stop `-B` files previously inspected are modeled photos and are not valid
  back geometry masters.
- A transparent Red recolor proof was created from the Sport Grey back flat;
  it remains a review draft and is not installed on the live product.

Not yet complete:

- Product manifests do not yet declare required named views and approval state.
- The missing-flat admin notice and upload/media-selection controls are not
  implemented.
- The approval gate does not yet block generation.
- The Gildan 5000 neutral front/back master pair has not been approved as a
  complete set.
- No color batch or live product installation is authorized yet.

## Next action

2026-12-24 cart fix: Each selected size posts its actual variation ID as
`product_id`, the size grid maps variation IDs by selected color, and requests
run sequentially to avoid WooCommerce session write races. Rejected rows no
longer emit a successful `added_to_cart` event. PHP and JavaScript syntax pass.
Direct live two-size POST testing returned successful responses. Browser/cart
and animation acceptance testing remains pending.

2026-12-24 follow-up: The mockup-preparation submit handler and the size-batch
handler could both process the same submit. The size handler now exits when an
earlier handler has already prevented the event, so the ordinary selected
variation is not added alongside the size batch. Syntax checks pass.

2026-12-24 live browser test: A separate Find Your Gear capture-phase submit
fallback was still forcing a native add-to-cart request alongside the
Sunstreaker batch. Sunstreaker now claims the button and the Find Your Gear
fallback skips Sunstreaker size forms. A clean browser run is still required to
confirm exact cart quantities after the live script cache refreshes.

Implement the smallest Objective 1 slice for the Gildan 5000:

1. add required `front` and `back` views to its manifest;
2. display the resolved neutral candidates in Sunstreaker admin;
3. show the missing-source request control for either unresolved view;
4. require explicit approval of both flats; and
5. prove that generation remains disabled until both approvals exist.

After that passes, stop and record the evidence here before starting Objective
2. Do not begin the full color batch early.
