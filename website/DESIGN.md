---
name: SiteSkiff
description: Bilingual WordPress product page, migration rehearsal and operator guide.
colors:
  blue: "#135ac5"
  ink: "#161c28"
  body: "#495468"
  muted: "#5e697a"
  line: "#e4e8ef"
  sky: "#edf5ff"
  paper: "#f6f7f9"
  white: "#ffffff"
  focus: "#1455b5"
typography:
  display:
    fontFamily: "Manrope, sans-serif"
    fontSize: "clamp(2.1rem,3.74vw,3rem)"
    fontWeight: 715
    lineHeight: 1.1
    letterSpacing: "-.04em"
  display-ar:
    fontFamily: "Manrope, Beiruti, sans-serif"
    fontSize: "clamp(2.35rem,3.95vw,3.12rem)"
    fontWeight: 715
    lineHeight: 1.1
  headline:
    fontFamily: "Manrope, Beiruti, sans-serif"
    fontSize: "clamp(1.55rem,2.35vw,2rem)"
    fontWeight: 700
    lineHeight: 1.2
  body:
    fontFamily: "Public Sans, Beiruti, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.55
  control:
    fontFamily: "Public Sans, Beiruti, sans-serif"
    fontSize: ".89rem"
    fontWeight: 570
    lineHeight: 1.35
---

# SiteSkiff design system

## Direction

Follow one archive from a source to a destination. The skiff moves across the hero, the workspace shows the choices and the destination comparison shows their consequences. Use a single strong action at each step. Keep the alpha label and simulation boundary visible in both languages.

## Rhythm

The header, artwork and workspace share a centered 1120px measure. The hero headline tops out at 48px at the standard English root size. Section headlines stop at 32px. Reserve display lettering for headings, use tabular numerals in estimates and keep Arabic tracking natural. The Arabic root is 111% to balance the script. Preserve technical strings with bidi isolation.

Pair the wider form with a summary in a 5 to 3 ratio and a 16px gap. Stack them at 800px. On small screens the gauge and facts share a row. Keep mobile primary controls at least 44px high and make each file row a single label. Separate plain lists with rules. Reserve tinted surfaces for the current selection, the forecast and the calendar.

## Meaning and interaction

- Blue, ink, mint and apricot identify media, database, plugins and themes in that order. Text and totals convey the same information.
- The arc shows composition by sample byte count. The calendar compares two schedules over sixteen weeks. The before and after table shows synthetic records for the selected scope. Do not imply production measurements.
- Keep the same controls mounted during progress updates. Move focus to a heading at a stage transition and retain the selected option on a scope change. Confirmations expire on navigation.
- Use a 3px focus outline with a 3px offset. Keyboard users can leave navigation with Escape. Provide a link to the guide without JavaScript.
- Control feedback takes 160–220ms. Workspace transitions take 300ms and gauge changes take 480ms. Respect reduced motion. Progress values and text remain meaningful without animation.

## Review

Review English and Arabic together. Check the smallest phone layout, tablet breakpoint, wide layout and enlarged text. Exercise keyboard traversal, interruption, review, retry and rollback. Keep [product boundaries](PRODUCT.md) aligned with the operator guides. Assets are self-hosted. Keep font license files with each distribution.
