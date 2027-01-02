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
own icons. There is no drawing for the site («C») marker, so none is exposed here.

Files are data: mode 644, never executable.
