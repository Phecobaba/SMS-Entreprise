# Wave 1 notes (round 2)

Every page is one responsive file (1280, 768, 390). `app.css` holds the tokens and components; `app.js` (about 2 KB) does the ticker pause, phone tabs, show/hide password and the sign-in loading state. The menu drawer, More sheet and Filters sheet work with no JavaScript (`:target`). Logos are in `../assets/brand/` (transparent PNGs, never on cream).

## Tokens (top of `app.css`)
Dark surfaces are exactly `#2E4F56` (sidebar, primary buttons, selected chips, sign-in panel, drawer, More and Filters sheet headers, table header rules). Derived darker `#243F45` is used only for hover, pressed, headings and tooltips. Pale yellow `#F8F295` (logo colour) for the school name and group labels on slate; `#F5E58A` for the active menu pill and role chips. Orange `#C77B3F` for secondary-button outlines, quick-action borders and small accents; `#9A5A22` wherever orange is text or the bell badge (white text on `#C77B3F` is only 3.4:1). Banner `#FFF7D6`, page cream `#FBF8EF`, sand `#F3EBD6`. Status colours unchanged. `#0A3836` and `#0E4A47` are gone from the app and the landing page.
Type: Georgia headings, system sans body; sizes .8125, .875, .9375, 1.125, 1.5, 1.875 rem. Space 4, 8, 12, 16, 24, 32. Radius 8, 12, pill.

## Contrast (computed, WCAG ratio)
| Pair | Ratio |
|---|---|
| Body text #1B2524 on cream #FBF8EF | 14.8:1 |
| Muted text #4A5A5E on cream | 6.8:1 |
| Muted text on sand #F3EBD6 | 6.1:1 |
| Headings #243F45 on cream | 10.6:1 |
| White on slate #2E4F56 (primary button, selected chip) | 8.9:1 |
| Sidebar text #EEF3F2 on slate | 7.9:1 |
| Pale yellow #F8F295 on slate (school name, group labels) | 7.7:1 |
| Slate on pale yellow #F5E58A (active menu pill, role chip) | 6.9:1 |
| Money orange #9A5A22 on cream | 5.1:1 |
| Money orange #9A5A22 on sand | 4.6:1 |
| White on #9A5A22 (bell badge) | 5.4:1 |
| Brand orange #C77B3F on cream (borders only, 3:1 needed) | 3.1:1 |
| Banner text #6B3F00 on #FFF7D6 | 8.4:1 |
| Link #2E4F56 on cream | 8.3:1 |
| OK badge #0B5A33 on #DDF1E6 | 7.1:1 |
| Warn badge #6B3F00 on #FFF1DC | 8.1:1 |
| Bad #8F1D14 on #FBE3DF | 7.3:1 |
| Neutral badge #7A5A12 on sand | 5.4:1 |
| Info badge #243F45 on #E4ECEC | 9.4:1 |
| Yellow #F8F295 on photo overlay (worst case, white photo pixel) | 5.5:1 |
| Landing: cream on slate header/footer | 8.2:1 |
| Landing: slate on yellow button #F5E58A | 6.9:1 |
| Landing: #7A5A12 on cream | 5.9:1 |

Needs 4.5:1 for text (3:1 for borders and large text). Every pair above passes. An automated check of every text node on all pages at the three widths also found nothing under 4.5:1.

## Shell
Sidebar header = mark (40px) + school name in pale yellow, two lines then ellipsis; the header and the Account / Sign out footer are pinned, only the menu scrolls, so the school name never scrolls away. Groups are collapsed except the one holding the current page. Header: greeting, then the context line with the role chip(s) on the same line (so the greeting stays on one or two lines on a phone), and the bell. Account and Sign out live in the sidebar footer (and in More on phones); the old header Account menu was removed so they are not shown twice.
Ticker: the pause control now shows the word "Pause" / "Play" beside the icon from 768px up and the icon alone on phones (accessible name always set), at least 44px. Admin quick actions are now one balanced row of three (stacked on phones).
Notification split is unchanged: banner (action needed), ticker (latest, never repeats the banner), bell (history, opens Notifications).

## Admin menu (every item you listed is present)
Dashboard. **Academics**: Academics, Bulk subjects, Teacher assignments, Promotion. **Results and exams**: Results, Result configuration, CBT, CBT results. **Classwork**: Assignments, E-Notes. **Attendance**: Attendance, Alerts. **Admissions**: Applications, Exam sessions, Candidates, Entrance exams, Admission settings. **People**: Students, Parents, Staff HR, Create staff account, Staff access. **Fees**: Payments, Invoices. **School setup**: School Profile, Website settings, Registration numbers, Sign-in rules, Activity log. Account and Sign out sit in the pinned footer. Notifications has no menu entry for Admin: it opens from the bell.
Head, Teacher, Bursar, Parent, Student and Candidate keep the pack's items. Long menus (Admin, Head, Teacher, Bursar) are grouped; short ones (Parent, Student, Candidate) stay flat.
**Items I was unsure of:** Payments (I did not know its submenu children, so it is one item beside Invoices; Fee schedule and Receipts can be added to Fees); where Students, Create staff account, Registration numbers and Alerts best belong; E-Notes under Classwork (it may be a teacher-facing feature only); Admission settings (kept inside Admissions); whether Admin has any Head-style items (Classes, Levels, Subjects) that Academics covers. The Admissions sub-items have no icon by design.

## List and detail pattern (reusable)
`list-page.html` (Staff HR) and `list-page-applications.html` (Applications); `detail-page.html` (staff record) and `detail-page-application.html`.
- **Filter bar**: status chips with counts (scroll sideways on phones), one search box, at most two dropdowns, Clear filters, and a result line ("Showing 9 of 98"). On phones the dropdowns move into a Filters sheet with Apply and Clear. The selection is in the address: chips are links with `?status=`, the form is a GET form (`q`, and the two dropdown names), so Back keeps it. The pages include a small script that reads the address so the demo filters work; in the real app the server does this.
- **Rows**: name is a link, status badge, a View button on desktop; on phones each row is a card and the whole card opens the record. States: empty ("Nothing matches these filters. Clear filters"; add `?state=empty` to see it), loading (skeleton rows; `?state=loading`), pagination.
- **Detail page**: back link that keeps the filters, name and status badges, summary card, actions grouped (primary button, outline secondary buttons, then a separate dashed "Careful" area with a red danger button that opens an inline confirm step), related records as sections below.
Component classes: `.filters`, `.chiprow`/`.chip`, `.fbar`, `.fsheet`, `.rows`, `.pager`, `.skel`, `.noresult`, `.summary`, `.agroup`, `.danger-zone`, `.confirm`, `.btn.danger`. Sample data is invented; the result counts on the demo are indicative (a real list pages by 20 or so).

## Sign-in
Wide screens: full transparent lockup centred over the building photo under a `#2E4F56` overlay. The form block is centred vertically, even 16px rhythm, with "Forgot password?" and "Back to the school website" directly under the button. Phones: a compact strip with the mark and school name on flat `#2E4F56`, form directly beneath, no dead space. Same layout on forgot-password, its confirmation and the error, throttled and loading variants.

## Landing page
`landing.css` now uses `#2E4F56` for the header, footer and overlays; header uses the mark with "Oakfield" in pale yellow, footer uses the full lockup, no rounded box. Gold buttons and step numbers use the pale yellow `#F5E58A` with slate text (6.9:1). Hero motto is cream. The favicon is a temporary mark on slate.

## Checked in Chromium
All pages (app and landing) at 1280, 768 and 390: no horizontal overflow, no text under the ratios above, links and buttons at least 44px (checkbox inputs sit inside 48px rows). Not tested on a real phone or screen reader, and not in a mail client or PDF engine.
