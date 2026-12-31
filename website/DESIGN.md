---
name: SiteSkiff
description: A bilingual WordPress plugin site and field guide for moving a backup between test sites.
colors:
  blue: "#0059d6"
  download-start: "#046ae8"
  download-end: "#0049cb"
  download-hover: "#004ec4"
  save: "#e0efff"
  save-ink: "#054cab"
  ink: "#0d1324"
  body: "#39455c"
  line: "#cddff3"
  wash: "#edf6ff"
  paper: "#f8fbff"
  white: "#ffffff"
  command: "#103162"
  snippet: "#091f41"
  code: "#f5fbff"
  focus: "#064dbb"
typography:
  display:
    fontFamily: "Manrope, sans-serif"
    fontSize: "clamp(2.4rem,4.17vw,4.5rem)"
    fontWeight: 800
    lineHeight: 1.1
    letterSpacing: "-.04em"
  display-ar:
    fontFamily: "Manrope, Beiruti, sans-serif"
    fontSize: "clamp(2.6rem,4.42vw,4.6rem)"
    fontWeight: 800
    lineHeight: 1.08
  headline:
    fontFamily: "Manrope, sans-serif"
    fontSize: "clamp(2rem,3.6vw,3.65rem)"
    fontWeight: 800
    lineHeight: 1.12
    letterSpacing: "-.04em"
  title:
    fontSize: "clamp(1.7rem,2.5vw,2.6rem)"
    fontWeight: 800
    lineHeight: 1.12
    letterSpacing: "-.04em"
  body:
    fontFamily: "Manrope, sans-serif"
    fontSize: "100%"
    fontWeight: 500
    lineHeight: 1.55
  body-ar:
    fontFamily: "Manrope, Beiruti, sans-serif"
    fontSize: "110%"
    fontWeight: 500
    lineHeight: 1.58
  guide:
    fontSize: "1.08rem"
    fontWeight: 500
    lineHeight: 1.75
  label:
    fontSize: "clamp(.95rem,1.07vw,1.18rem)"
    fontWeight: 800
    lineHeight: 1.28
  action:
    fontSize: "clamp(1rem,1.42vw,1.56rem)"
    fontWeight: 700
  code:
    fontFamily: "ui-monospace, monospace"
    fontSize: "clamp(.9rem,1.1vw,1.08rem)"
    fontWeight: 500
    lineHeight: 1.6
rounded:
  round: "clamp(16px,2.1vw,36px)"
  row: "14px"
  control: "12px"
  button: "1em"
  language: "32px"
spacing:
  unit: "min(1vw,17px)"
  margin: "clamp(20px,4.9vw,84px)"
  section: "clamp(64px,7vw,128px)"
  mobile-gap: "28px"
components:
  button-download:
    textColor: "{colors.white}"
    typography: "{typography.action}"
    rounded: "{rounded.button}"
    padding: ".66em 1.42em"
  button-download-hover:
    backgroundColor: "{colors.download-hover}"
  button-docs:
    backgroundColor: "#ffffffc4"
    textColor: "{colors.ink}"
    typography: "{typography.action}"
    rounded: "{rounded.button}"
    padding: ".66em 1.42em"
  button-docs-hover:
    backgroundColor: "{colors.white}"
  button-save:
    backgroundColor: "{colors.save}"
    textColor: "{colors.save-ink}"
    rounded: "{rounded.control}"
    padding: ".55em"
  language:
    backgroundColor: "#ffffff90"
    rounded: "{rounded.language}"
    padding: "0 1.22em"
  choice:
    backgroundColor: "#ffffff54"
    rounded: "{rounded.row}"
    padding: "clamp(5px,.39vw,9px) clamp(10px,1.24vw,22px)"
  guide-search:
    textColor: "{colors.body}"
    rounded: "{rounded.control}"
    padding: "11px 14px"
  guide-nav-current:
    backgroundColor: "{colors.wash}"
    textColor: "{colors.blue}"
    rounded: "10px"
    padding: "10px 14px"
  disclosure:
    textColor: "{colors.ink}"
    padding: "24px 0"
  snippet:
    backgroundColor: "{colors.snippet}"
    textColor: "{colors.code}"
    rounded: "{rounded.control}"
    padding: "10px 12px 10px 20px"
---

# Design System: SiteSkiff

## Overview

**Creative North Star: "A marked crossing"**

A glass skiff follows a dotted route from WordPress to a folder. The open water gives the heading room, and the wake leads into the sample backup. Keep the illustration decorative so the text and controls tell the whole story on their own.

The guides trade the horizon for a white reading surface. Blue links, crisp headings and fine dividing lines help readers find their next step in either language.

**Key Characteristics:**

- A full-width water scene with live text and controls.
- One working sample with a running size estimate.
- Matching English and Arabic page structures with native reading directions.

## Colors

Deep blue marks actions against white, pale sky and near-black text.

### Primary

Use blue for text links, file pictograms, selected steps and guide targets. The download uses a 170-degree gradient from download-start to download-end with white type. Give the smaller recipe action a pale blue fill and darker blue text.

### Neutral

Use ink for headings and body for supporting copy. Line divides content, wash separates the offline tools section and paper backs compact guide links. The dark command surface frames an even darker snippet with pale code.

**The Focus Rule.** Give keyboard focus a visible blue outline on light surfaces and a white outline inside dark command panels. Search uses an inset blue ring around the field.

## Typography

Manrope carries Latin text and tabular figures. Beiruti carries Arabic in the mixed-script stack. Both ship as local variable fonts. Use monospace for commands.

### Hierarchy

- **Display** sets the two-line offer in heavy type. One curved blue stroke underlines the word about movement.
- **Headline and title** separate homepage sections from the smaller guide article headings. English headings use tight tracking. Arabic section headings and disclosure summaries use normal tracking and a line height of 1.18. The Arabic hero has its own compact line height.
- **Body and guide** give longer instructions more leading. A larger, darker summary introduces each article.
- **Label and action** distinguish bold file names from smaller details and sizes. Keep action text on one line.

**The Reading Direction Rule.** Set language and direction on the document. Mirror the scene and forward arrows for Arabic, keep the wordmark and commands left to right, and isolate mixed-script versions and sizes with bdi.

## Layout

Center the content within 1534px using the fluid margin on each side. Above 1700px the scene stops growing at 1900px and fades into the sky at both edges. The sample spans up to 1640px and aligns an introduction, file groups and a result in three columns. Lower sections pair a short introduction with a wider example in a 2 to 3 ratio.

The guide pairs a sticky 220–270px index with a reading column up to 750px wide. At 1180px and below, tighten grid gaps. At 980px and below, move the sample introduction above its two columns and narrow the index to 210px.

At 800px and below, center the offer above the scene. Overlap the sample by 18px, stack its sections, and place the two-column guide index above the text. At 520px and below, compact the actions and file rows. At 380px and below, hide file pictograms and the language globe while retaining their labels. The save action takes a full row.

## Elevation & Depth

The sample sits just above the water on a pale gradient. Keep the reading surface flat. Use rules between articles and disclosures.

### Shadow Vocabulary

- The sample uses a diffuse blue shadow and white inner edge (0 12px 40px #174c810f, inset 0 2px white).
- The primary action has a small highlight above a short shadow (inset 0 1px 2px #ffffff6b, 0 4px 12px #163e681c).
- The open mobile menu casts a stronger shadow over the page (0 16px 40px #15385a30).

## Shapes

Use the fluid outer radius on the sample and command panel. Nest tighter rounded rows and controls inside them. Thin borders separate adjacent choices. Circular step numbers change fill when a step opens. Use stroked SVG pictograms beside labels and a solid GitHub mark.

## Components

- **Navigation** keeps the language switch visible beside GitHub. Preserve the current fragment across locales. On small screens, the menu button reports its expanded state and Escape returns focus to it. Keep the skip link visible on focus.
- **Download and guide links** pair a saturated primary action with a translucent, outlined companion. Both have a minimum height of 48px. Hover deepens the download and turns the guide link white. Keep the test-site limitation beside the download.
- **Backup sample** groups native labeled checkboxes in a fieldset with a legend. Each row includes a description and a size. The checked database stays disabled. Announce the count and total as status text. Disable saving when no file group is checked and explain why. Saving exports JSON settings only.
- **Steps and questions** use native details and summary elements. Numbered steps share an exclusive group. Questions open independently. The plus turns 45 degrees when open.
- **Guide search** filters the index and articles together and announces the result count or an empty state. Mark the current location with aria-current and tint the target heading blue.
- **Command blocks** wrap long code and keep a 44px square copy control at the right. Announce success or select the text for manual copying if clipboard access fails.

## Do's and Don'ts

### Do:

- **Do** share section identifiers and semantic landmarks across both languages.
- **Do** keep the file selection animation and smooth scrolling behind the no-preference motion query.
- **Do** preserve readable articles, commands and navigation without JavaScript.

### Don't:

- **Don't** bake headings or controls into the water illustration.
- **Don't** mirror code, the SiteSkiff wordmark or version strings.
- **Don't** describe the sample size or saved recipe as a completed backup.
