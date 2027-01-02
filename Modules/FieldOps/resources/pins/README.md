# LightAtlas pin drawings (backoffice only)

Approved drawings for the LightAtlas map, copied read-only from the design folders:

- `*.svg` (fields, poles, board) and `pin-drawings.json` (paths, colours per state, sizes):
  `lightatlas-prompts/pins-design/` (`svg/` and `pin-drawings.json`).
- The roof pole (`pole-roof.svg`, `pole.types.roof` in the JSON) comes from the same `pins-design/`
  after the `techo-design/` update. Everything else in `techo-design/` (the frame image) is not a pin.

`pin-drawings.json` is the source of truth; `Modules/FieldOps/Support/LightAtlasPinDrawings.php` builds
the SVG from it, and the `.svg` files are the «ok» state reference (a test keeps both equal).

**Backoffice only.** These drawings are not served by the API: `StructurePinCatalog`,
`TerrainPinCatalog`, `ElectricalBoardPinCatalog`, `PinCatalogController` and the client portal keep their
own icons.

**Site (complex) pin** (CLA-939, design message 063): `site-confirmed.svg` and `site-approximate.svg`,
copied read-only from `lightatlas-prompts/pin-complejo-design/svg/` (never from its `descartado/`). Fixed
map in `LightAtlasPinDrawings::siteIcon(bool $approximate)`: 32×40 px, viewBox `0 0 34 42.5`, the tip
(17,40) = (16,38) px, popup anchor (0,-38). They replace the «C» in the complex map panel (state from
`ComplexLocationState`) and in the position picker (always the confirmed one). Not padded: it fits its viewBox.

**Padded icons** (CLA-939): the drawings stick out of their viewBox by half the halo (`overflow="visible"`)
and an `<img>` clips that. `LightAtlasPinDrawings::icon()` (and every `<img>` of the selectors) uses the
viewBox padded by `ringWidth / 2` on each side, with size and anchor grown in the same proportion. The public
`pole()` / `field()` / `board()` stay the unpadded reference drawings (equal to the `.svg` files here).

Files are data: mode 644, never executable.
