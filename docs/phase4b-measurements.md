# Phase 4b Measurement Snapshot

Reference: `indart-home-reference-v2.html`  
Tool: `tools/wix-capture` `measure:reference`

## Current Status

All required checkpoints currently fail acceptance (`<= 4px` deltas and height delta `<= 4px`).

### RO (`/`)

| Viewport | Pass | Page height delta | Max text delta (x/y/w/h) |
|---|---|---:|---:|
| 1440 | no | -40 | 718 / 213 / 547 / 51 |
| 1200 | no | -30 | 599 / 203 / 444 / 60 |
| 875 | no | -23 | 482 / 176 / 517 / 81 |
| 390 | no | -44 | 26 / 196 / 53 / 35 |

### RU (`/ru`)

| Viewport | Pass | Page height delta | Max text delta (x/y/w/h) |
|---|---|---:|---:|
| 1440 | no | -40 | 718 / 1706 / 547 / 51 |
| 1200 | no | -30 | 599 / 1560 / 444 / 60 |
| 875 | no | -23 | 482 / 97 / 517 / 81 |
| 390 | no | -44 | 26 / 95 / 53 / 35 |

## Primary Observed Divergences

- Footer link set/order differs from reference (missing items such as `Livingul`, `Bucataria`, `Proiectare mobilier`, `Portofoliu`, `Blog`, `Montare`).
- `De ce ne aleg` text layout/flow diverges from reference blocks.
- RU route has large vertical text-position differences against RO reference baseline.
