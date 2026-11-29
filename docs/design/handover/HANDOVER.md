# Oakfield design handover (landing, receipt, app Wave 1, Wave 1 round 2, Wave 2A, Wave 2A round 2)

Updated 2026-11-22 for the next design agent. Read all of it once; section 17 answers the questions you are most likely to have. Everything here is what is true of the files delivered in this conversation. Where something is an assumption or was never confirmed, it says so.

## 1. The project, the people, the working rules
- **Product:** Oakfield Int'l School management web app (Laravel, Blade, responsive; many users are on phones) plus a public landing page. Roles: Admin, Head (Section head, for example Primary or Secondary), Teacher, Bursar, Parent, Student/Pupil, Candidate (applicant sitting the entrance exam at school).
- **Division of labour:** the design agent (you) produces static HTML/CSS design files and notes. **Codex writes the application code** and maps your designs onto Blade views. You never touch application code, routes, config or tests. Codex reports facts about the real app (nav items, list pages, data fields) in briefs the owner pastes in.
- **The owner dislikes over-engineering.** Fewer elements, plain words, no decoration, no illustrations or patterns in the app or receipt. When unsure, choose the simpler thing and say so in the notes.
- **Delivery conventions (standing, from the owner):**
  1. **Always display the HTML files in chat** so the owner can preview them, **and also give the zip for download.** (One round, Wave 2A round 1 follow-up, was HTML only at the owner's request; from Wave 2A round 2 on, do both.)
  2. Send **only new or changed files** unless asked for everything. Put notes in a markdown file next to the files (each wave has `waveNN-notes.md`, with a "Round 2" style section per round).
  3. No visible placeholder text such as "[PLACEHOLDER]" in the app; the landing page keeps deliberate `[SCHOOL TO SUPPLY]` markers for items the school must give.
  4. Check every page in a real browser (Chromium via Playwright) at **1280, 768 and 390px**: no horizontal overflow, nothing under 44px tall, text contrast at least 4.5:1 (3:1 for large text and borders), reduced motion respected.
  5. Realistic Nigerian sample data. Money is `₦` with thousands separators. Never show real passwords or credential slips.
- **Why previews look broken in chat:** pages load `app.css`, images and scripts from sibling folders by relative path, and the chat preview shows a single file. To show styled pages in chat, produce **self-contained preview copies** (CSS, JS and the logo inlined as a data URI) and present those; the real deliverables stay as separate files. A small Python script did this each round (replace the two `<link>` tags with one `<style>`, the script tag with inline JS, and `../assets/brand/oakfield_mark_transparent.png` with a base64 data URI).

## 2. Folder layout (paths relative to `docs/design/`)
```
landing/                      public website
  assets/css/landing.css  assets/js/home.js  assets/brand/ (transparent logos, temp favicon)  assets/photos/ (owner's photos, inputs)
  index.html index-closed.html apply*.html apply-status-*.html privacy.html landing-design-notes.md
receipt/                      receipt (dompdf) + email + screen mock pieces: receipt.css receipt-*.html receipt-email.html receipt-screens.html receipt-notes.md
app/
  assets/brand/               oakfield_logo_transparent_full.png, oakfield_mark_transparent.png
  wave1/                      tokens, shell, sign-in, dashboards, Staff access, list/detail pattern
  wave2a/                     Admin lists, records and forms (latest work)
handover/                     this note and generators/
```
`wave2a/` pages load `../wave1/app.css`, `wave2a.css`, `../wave1/app.js`; logos from `app/assets/brand/`; receipt links go to `../../receipt/`.

## 3. History
1. **Landing page** (reviewed in a real browser by the owner's team; a 12-item fix list applied; copy from `landing_copy_draft.md` inserted).
2. **Receipt** (dompdf): four variants, email, screen pieces.
3. **App Wave 1:** sign-in set, shell, seven role dashboards, combined-role dashboards, Staff access, first list/detail templates.
4. **Wave 1 round 2:** owner's logo has a flat `#2E4F56` background, so dark surfaces became exactly that; sign-in spacing; full Admin menu; filter/list/detail pattern; landing page colour alignment.
5. **Wave 2A:** Admin and Head lists, records, forms (accepted: "26 pages checked, clean").
6. **Wave 2A round 2:** parent picker (owner bug: a student could not be linked because the parent list was empty), Classes instead of Levels (SS 3 not offered for admission), receipt prefix OAK, new phone bottom bar per role, grouped More sheet, landing Class select. **Delivered, awaiting feedback.**

## 4. Design tokens (top of `wave1/app.css`; do not change unless the owner asks)
| Token | Value | Use |
|---|---|---|
| `--teal-800` | `#2E4F56` | **all dark surfaces:** sidebar, primary buttons, selected chips, sign-in panel, drawer, More and Filters sheet headers, table header rules |
| `--teal-900` | `#243F45` | derived darker: hover/pressed, headings, tooltips only |
| `--teal-700` / `--teal-100` | `#3F6A73` / `#E4ECEC` | link hover / light tint (info badge, linked picker) |
| `--yellow` | `#F8F295` | logo colour: school name and group labels on slate |
| `--gold` | `#F5E58A` | active menu pill, role chips, gold button |
| `--gold-ink` | `#7A5A12` | yellow-brown text on cream/sand |
| `--orange` | `#C77B3F` | secondary-button outlines, quick-action borders, accents (borders, never small text) |
| `--money` | `#9A5A22` | orange as text (money), bell badge background |
| `--banner` / `--banner-line` | `#FFF7D6` / `#E6CF7A` | action banner, warning notes |
| `--cream` / `--sand` / `--line` | `#FBF8EF` / `#F3EBD6` / `#E4DCC2` | page, tiles, borders |
| `--ink` / `--muted` | `#1B2524` / `#4A5A5E` | text |
| status | ok `#0B5A33` on `#DDF1E6`; warn `#6B3F00` on `#FFF1DC`; bad `#8F1D14` on `#FBE3DF` | badges, alerts |
`#0A3836` and `#0E4A47` no longer exist anywhere. Type: Georgia headings, system sans body, base `.9375rem`, scale .8125, .875, .9375, 1.125, 1.5, 1.875 rem. Space 4, 8, 12, 16, 24, 32. Radius 8, 12, pill. Tap targets: buttons 44px, fields 48px, bottom bar 64px. No web fonts. All colour-pair contrast ratios are listed in `wave1/wave1-notes.md` (white on `#C77B3F` is only 3.4:1, hence `#9A5A22` for text and the bell badge).

## 5. Logo rules
Two transparent PNGs from the owner: the **mark** (301x301) and the **full lockup** (378x320). Artwork is `#F8F295` on transparent, so **it only works on dark surfaces; never on cream.** No rounded square or plate. Sidebar/drawer: mark at 40px plus the school name in `#F8F295` serif (two lines, then clamp). Sign-in, wide: full lockup large and centred over the building photo under a `#2E4F56` overlay at .88; phones: flat `#2E4F56` strip with mark and name. Landing: header mark plus "Oakfield"; footer full lockup. Favicon is a temporary mark on slate. The school name is a setting and can be long ("Oakfield International Schools" vs "Oakfield Int'l School" on the public site): the sidebar name clamps at two lines; nothing ever uses a one-line ellipsis in the shell header.

## 6. The app shell (`wave1/app.css`; markup from `shell()` in the generator)
- **Structure:** ticker strip at the very top, then a grid of sidebar + main (header with greeting, context line, role chip(s), bell; then the page).
- **1024px and up:** 264px sticky sidebar: pinned head (logo and name), scrolling `.nav` (only this scrolls, the logo never scrolls away), pinned foot (Account, Sign out). Groups are `<details>`: collapsed except the one holding the current page. Active item: pale yellow pill with slate text.
- **768 to 1023px:** the sidebar is an off-canvas drawer opened by a Menu button (`#nav`, `:target`), closed by X, scrim or Escape.
- **Below 768px:** fixed bottom bar of four destinations plus **More** (section 7 lists them per role). **The More sheet (`#more`) is grouped exactly like the desktop menu**: slate header with Close, the same groups collapsed with the current group open and the current item highlighted (the `.nav.on-light` variant), and **Account and Sign out pinned at the bottom** while the groups scroll. Flat roles show their flat list. The page has bottom padding for the bar plus `env(safe-area-inset-bottom)`. The bar label for the dashboard is "Home" (the menu item is "Dashboard").
- **Header:** greeting, context line with role chip(s) on the same line (keeps the greeting at one or two lines at 390), bell with unread badge. There is no header Account dropdown (Account and Sign out are in the sidebar foot and More).
- **No JavaScript needed for navigation:** drawer, More sheet, Filters sheet, confirm panels and the picker (`<details>`) are CSS/HTML only. `wave1/app.js` (about 2 KB) only does ticker pause, phone tabs for combined roles, show/hide password, the sign-in loading state, and Escape.
- **Ticker / banner / bell (a message must never repeat):** *Banner* (bold, `#FFF7D6`, one line, clickable) = action needed now (Teacher: "1 result returned for correction", to that result; Admin and Head: "1 submitted result waiting for approval", to the submitted results), dashboard only. *Ticker* ("Latest", scrolls, pause control at least 44px with the word Pause/Play from 768px up and icon only on phones, accessible name always) = informational items never repeating a banner; under reduced motion it stops and shows static lines. *Bell* = full history with unread count, opens Notifications (Admin has no Notifications menu item).
- **Tooltips ("?")** only on the Admin and Head dashboards. Owner rule.
- **Hover** only inside `@media(hover:hover)`. Focus: 3px navy outline (pale yellow on the dark sidebar). Disabled: grey fill, `not-allowed` cursor.

## 7. Navigation and phone bars per role (current)
Role labels **Teaching / Head / Admin** appear only for people holding several roles; no role switch (one account, combined abilities).
- **Admin menu (final, from the developers' list; see the Addendum in `wave2a/wave2a-notes.md`):** Dashboard. *Academics:* Academics, Bulk subjects, Teacher assignments, Promotion. *Results and exams:* Results, Result configuration, CBT, CBT results. *Classwork:* Assignments, E-Notes. *Attendance:* Attendance, Alerts. *Admissions:* Applications, Exam sessions, Candidates, Entrance exams, Admission settings. *People:* Students, Parents, Staff HR, Create staff account, Staff access. *Fees:* Payments, Invoices, Receipts, Fee schedule, Payment gateway. *School setup:* School Profile, Website settings, Sign-in rules, Activity log (Registration numbers only when the school uses them; it does not). Foot: Account, Sign out. Notifications is the bell only, for every role (no menu item anywhere). Record payment, Awaiting approval, Generate invoices and Not invoiced are buttons or chips, not menu items.
- **Head menu:** Dashboard; *Academics:* Classes, Levels, Subjects, Bulk subjects, Teacher assignments, Promotion; **Attendance** (added); *People:* **Students** (added), Staff, Parents; *Admissions* (five sub-items); *Results:* Results, Result configuration.
- **Teacher menu:** Dashboard; *Class work:* **Classes** (added; assumed to mean the teacher's own classes), Attendance, Assignments, E-Notes; *Results and exams:* Results, CBT results.
- **Bursar menu:** Dashboard; *Fees:* Payments, Invoices, Receipts, Fee schedule (no Payment gateway); Parents (kept; `view_parents`).
- **Parent** (flat): Dashboard, Results, Attendance, Fees, Assignments, My details. **Student** (flat): Dashboard, Exams, Results, Assignments, Attendance, Fees, E-Notes, Account. **Candidate:** My Admission, My Exams.
- **Phone bottom bars** (four plus More, each with a text label, at least 44px; chosen by daily use per the owner):
  | Role | Bar |
  |---|---|
  | Admin | Home, Results, Admissions (opens Applications), Fees (opens Payments), More. Admissions and Fees stay highlighted for any page in their group; Attendance and the rest are under More |
  | Head | Home, Results, Attendance, Students |
  | Teacher | Home, Attendance, Scores (opens Results), Classes |
  | Bursar | Home, Payments, Invoices, Receipts |
  | Parent | Home, Results, Fees, Attendance (my choice) |
  | Student | Home, Assignments, Exams, Results (my choice) |
  | Candidate | My Admission, My Exams, More (Notifications is the bell only) |
  | Teacher + Head | Home, Attendance, Scores, Classes. Admin + Teacher: Home, Attendance, Results, Admissions |
- One icon family (inline SVG `IC` dictionary, 24px grid), one distinct icon per item (Admissions sub-items deliberately have none).
- **Unconfirmed items:** the Head, Teacher and Bursar menu additions above exist only to support the bars the owner asked for; the pack's menus did not show them. Codex was asked for `nav-inventory.md` and `list-pages.md` and those files were never pasted into this conversation. Also unsure: Payments' submenu children, where Students/Create staff account/Registration numbers/Alerts best belong, whether E-Notes is teacher-only.

## 8. Wave 1 pages (`app/wave1/`)
- **Sign-in set:** `signin`, `-error`, `-throttled`, `-loading`, `forgot-password`, `forgot-confirmation`. Owner privacy rule: no tooltips and no helper text that tells outsiders how accounts work; the only helper line is "Use the email or username and password the school gave you."; errors and forgot-password wording are generic. One centred form block with a 16px rhythm; "Forgot password?" and "Back to the school website" sit directly under the button.
- **Dashboards:** `dashboard-admin|head|teacher|bursar|parent|student|candidate`, empty states `-head-empty`, `-teacher-empty`, combined `dashboard-multi-role` (Teacher + Head) and `-multi-role-admin-teacher`. Content comes from the owner's screenshots. Admin: Section switcher, four stat cards with tooltips, Quick actions as one row of three (Admissions, Staff HR, Invoices), Needs attention, "Results awaiting approval". Teacher shows Morning/Afternoon in words. Parent and Student show a locked notice until the latest tuition invoice is verified paid. Combined roles: blocks stack Teaching, Head, Admin; below 820px they become tabs (first tab = first role that applies); without JS the blocks stack.
- **`shell.html`** previews every role's menu, the combined cases and a long page with radio buttons (More sheet switch is meaningful only at 390px).
- **Staff access:** `staff-access`, `-saved`, `-error` (Role dropdown for base roles only; Head is granted by making someone Head of a Section; "Works in" and "Head of" checkbox groups, the second only for people allowed to assign Heads).
- **Templates:** `list-page`, `list-page-applications`, `detail-page`, `detail-page-application` (superseded by Wave 2A but still the reference).

## 9. List / record / form pattern (use it for every long list)
**List:** status chips with counts (scroll sideways on phones), one search, at most two dropdowns (phones: Filters sheet with Apply and Clear), "Clear filters", result line ("Showing 9 of 98", `aria-live`), rows, pagination. The selection lives in the page address (chips are `?status=` links; the form is a GET form), so Back keeps it. Rows: name is a link, key fields, status badge, **View** button on desktop; **on phones each row is a card and the whole card opens the record**. States: empty ("Nothing matches these filters. Clear filters"), loading (skeleton rows), pagination. `?state=empty` and `?state=loading` show those states.
**Record:** back link (keeps filters), name and badges, Summary card, **Actions** card: one primary button, outline secondary buttons, then a separate dashed "Careful" area with a red danger button that opens an inline confirm (`:target`, add `#cd`). Safe-but-irreversible steps use the neutral confirm (`#k0`). Related records below. On phones the action group stacks: primary full width, danger last.
**Form:** back link; error summary at the top (links jump to fields) plus inline messages; fieldsets with legend; two columns at 1280, one at 390; label above field; hint only when needed; **Save** primary, **Cancel** text link; saved confirmation uses `.alert.ok`.
**Parent / student picker (new in round 2):** a plain section that works without JavaScript. GET search form (label "Search parent by name or email", `minlength=2`), up to 20 matches each showing **name and email only** with a **Link** button (a normal form post), empty state ("No parent found" with **Create a new parent**), linked state (chosen parent with **Remove**). On phones the buttons go full width. Wrapped in `<details class="picker-d"><summary class="btn alt">…` when it must open in place (student record "Link a parent", parent record "Link another child"). All states are shown on `wave2a/parent-picker.html`.
**Classes:** `.filters .chiprow .chip .fbar .fsheet .rows .tbl .pager .skel .noresult .crumb .summary .agroup .danger-zone .confirm .btn.danger` (Wave 1); `.fgrid .fset .switch .errsum .formfoot .opt .ckl .bulkbar .note-box .checks .hm .picker .pk-*` (`wave2a.css`). Table cells carry `data-l` labels so tables become cards under 768px; `.hm` columns hide between 768 and 1100px.
**Demo script:** each list page reads `location.search` so the static design filters (the real app filters on the server). Counts on the demo are indicative.

## 10. Wave 2A pages (`app/wave2a/`)
Admin shell throughout (Head sees the same pages scoped to their Section). Columns exclude View.
| Screen | List columns | Chips | Dropdowns | Record actions (primary / secondary / danger) |
|---|---|---|---|---|
| Students | Name, Reg. no., Section, Class, Arm, Status | Active, Awaiting admission, Graduated | Section, Class | Edit details / Reset password, Move class / Disable sign-in; Parents section with the picker |
| Add student | form: First name, Surname, Other names, Date of birth, Section, Class (grouped by Section), Arm, Registration number, then the parent picker | | | Save / Cancel; `student-add-errors`, `student-add-saved` |
| Parents | Name, Email, Children, Sign-in, Email | All, Never signed in, Email unconfirmed | none | Reset password / Resend invite, Link another child (student picker) / Disable sign-in |
| Applications | (checkbox), Applicant, **Class** ("Primary 4 · Primary School"), Username, Status, Outcome, Exam session, Date | All, Paid, Unpaid, Awaiting date, Expired | **Class** (grouped by Section), Exam session | Assign session / Mark paid, Resend email / Delete; bulk "Assign session" for ticked rows |
| Candidates | Name, **Class**, Session, Score, Outcome, Status, Registered | All, Recommended, Not recommended, Undecided | Class, Session | Convert to student (blocked until all admission requirements are ticked; Admin override with a logged reason is not drawn). Outcome form (Head or Admin only) |
| Exam sessions | Name, Date and time, Venue, Mode, Section, Assigned | Upcoming, Past, All | Section | Assign paid applicants / Edit, Create accounts (neutral confirm: one-time slips PDF, credentials not emailed) / Delete |
| Entrance exams | Exam, **Classes** (grouped by Section), Questions, Window | All, Linked to Classes, Not linked | Class | Link to Classes (checkboxes grouped by Section) / View in CBT; note box when not linked |
| Invoices | Invoice, Student, Term, Amount, Paid, Balance, Status | All, Unpaid, Part paid, Paid | Section, Class | Record payment / Download PDF, Send reminder |
| Payments | Date, Payer, For, Amount, Method, Status, Receipt | All, Successful, Pending, Failed | Method | View receipt (links to approved receipt page) / Resend receipt |
| Receipts | Receipt, Date, Payer, Amount, Emailed | All, Not emailed | none | Download / Resend email |
| Staff HR variant | Name, Role, Works in, Head of, Status | Active, Exited, Disabled | Role, Section | opens the Wave 1 staff record |
Forms: `form-page` (+`-errors`, `-saved`), `exam-session-form`, `admission-settings` (open and fee switches, amount, dates, closed message, **"Classes open for admission": a switch per Class grouped by Section, SS 3 off with the hint "Not offered for admission"**, requirements), `website-settings`. `parent-picker.html` shows the picker's states.
**Classes (owner decision, round 2):** applicants and Admins choose a **Class** (Primary 4, JSS 1, SS 2), never a Level. SS 3 is not offered for admission. Classes in the samples (three Sections since round 3): Early Years: Kindergarten/Creche, Nursery 1 to 3; Primary School: Primary 1 to 6; Secondary School: JSS 1 to 3, SS 1 to 3. (Owner decision, round 3: Kindergarten/Creche and Nursery belong to the Early Years Section.) "JS 1" was renamed "JSS 1" in all sample data, including the Wave 1 dashboards.
**Assumptions to confirm with Codex:** student statuses (Active, Awaiting admission, Graduated; no Withdrawn); registration number format `OFK/2026/0142` is invented; parents' "email confirmed" and "never signed in"; candidate statuses Closed and Converted are assumed; entrance exam "Questions" count and Linked filter; invoice Section and Class at invoice time; payments Pending and Failed; receipts "emailed" flag; picker searches name/email/phone (parents) and name/registration number (students); "Create a new parent" form is not designed.

## 11. Receipt (dompdf) in `receipt/`
Four receipts (application fee, tuition paid in full, tuition part payment, manual cash), the email, and `receipt-screens.html`. **Receipt numbers read `OAK-2026-000123` (prefix OAK) everywhere (changed from RCT in round 2).** Application receipts read "Application for Primary 4" ("Application for [Class]"). Constraints: tables and simple blocks only; no flex, grid, CSS variables, `calc()`, shadows, gradients; PDF-safe fonts; **the naira sign is not in Helvetica or Times so the CSS uses DejaVu Sans/Serif; write it as `&#8358;`**. A4 portrait, one page. PAID is a double-bordered box with the word (reads in black and white), not rotated. The logo is still the old JPG with a dark square (suits a PDF header; the transparent logo would not read on white). Set dompdf's chroot so the image resolves. Tested in Chromium print only, not dompdf or a mail client. Wave 1's "QA-RCT-2026-001" is a quote from the old app's screenshot and is intentionally unchanged.

## 12. Landing page (`landing/`)
- Sections: header, hero (two photos crossfading every 6s, pausable, paused under reduced motion), three divisions, Why Oakfield, Life at the school (one big photo plus four small), Leadership (hideable, `#leadership`), Admissions steps, FAQ (eight questions), Contact and visit (Google Maps button, no embedded map), footer with the full lockup.
- Variants: `index-closed`, `apply`, `apply-nofee` ("2 Pay" step and fee line hidden), `apply-errors`, `apply-username-taken`, `apply-closed`, `apply-status-awaiting|confirming|registered|expired|closed`, `privacy`.
- **Round 2 changes:** the application form's select is **"Class applying for", grouped by Section (Early Years: Kindergarten/Creche, Nursery 1 to 3; Primary School: Primary 1 to 6; Secondary School: JSS 1 to 3, SS 1 to 2; SS 3 absent)**; status pages read "Applying for Primary 4" under the name; the Secondary division line reads "JSS 1 to SS 3"; FAQ question 7 lists the Classes and says SS 3 is not offered for admission (this departs from the owner's copy file, which said JS1 to SS3; ask the school to confirm).
- Motion (Home only; reduced motion respected): scroll reveals, needle line art, hero crossfade and parallax, mosaic hover, button lift. Without JS everything is visible.
- Copy comes from `landing_copy_draft.md`; `[CONFIRM]` lines are used as written; `[SCHOOL TO SUPPLY]` markers remain for leadership, key dates, van routes, phone/email/WhatsApp/hours, fee amount, reopen date, privacy contact and date, domain for the social image.
- Weight (Chromium): about 0.5 MB above the fold, about 1.8 MB scrolled fully, with 1080px photos; a 1920px hero is still needed. Alt text checked against the photos but not yet verified by the owner. Favicon temporary.

## 13. How the files are produced (generators in `handover/generators/`)
HTML is generated by Python scripts. **They have hard-coded paths under `/home/claude/`; adjust them. They are not deliverables.** If you have no Python, edit the HTML and CSS by hand, but change shared markup (shell, nav, bars, More sheet, list pattern) on every page.
- `wave1_gen.py`: icons, nav specs (`ADM`, `HEAD`, `TEACH`, `N()`), `BAR` (phone bars), `bar_more()`, `shell()`, `ticker()`, dashboards, sign-in, Staff access, `shell.html`.
- `wave2a_gen2_helpers.py`: `lst()` list builder, `rec()` record builder, `form()`, `picker()`, `fgroups()`, `CLASSES`/`ADMIT`, `nav2()`.
- `wave2a_pages2.py`: Wave 2A data and page calls. `landing_gen.py`, `receipt_gen.py`, `browser_check.py`.
Run: `python3 gen.py` then `python3 pages2.py` (importing `gen2` imports `gen`, which regenerates Wave 1: harmless).

## 14. How to test
`browser_check.py` loads each page in Chromium at 390, 768 and 1280 and reports horizontal overflow, visible links/buttons/selects under 44px, and every text node's contrast. Check the phone More sheet by loading `page.html#more` at 390, and open `<details class="picker-d">` before measuring pickers. **Known false positives:** checkbox inputs 24px wide inside 44-48px label rows, and "Select all". Reduced motion is tested with `reduced_motion='reduce'`. Careful: if you copy the check's JavaScript out of the Python file, un-double the backslashes in the regex (`\\(` becomes `\(`), or every contrast result is wrong. **Not tested:** real phones, a screen reader, dompdf, any mail client.

## 15. Gotchas already hit
- A list script once replaced the container's `className` and removed the `rows` class; always use `classList`.
- No duplicate ids on a page (`:target` panels): `shell.html` embeds many roles, so ids are suffixed.
- `.side` has `overflow:hidden`; only `.nav` scrolls. Do not put `overflow:auto` back on `.side` or the logo will scroll away. The same holds for the More sheet (header and foot pinned, `.nav` scrolls).
- White text on `#C77B3F` fails; use `#9A5A22` for text and the bell badge.
- The transparent logo is for slate only; the receipt is the exception.
- Inline links in tables and footers need 44px height (`.tbl td a:not(.btn)` handles tables).
- Wave 2A nav links point to Wave 2A and Wave 1 pages by relative path; moving files breaks them.
- Under reduced motion the ticker becomes stacked static lines (tall on phones); with motion it is a one-line marquee.
- Check "Level" never reappears in Wave 2A: the word is **Class** for applicants and Admins (Levels still exist as a Head menu item for Academics setup).

## 16. Open items and what comes next
- **Wave 2B-1 (fees workflows, results, CBT, parent form) delivered:** `app/wave2b1/` (44 pages, `wave2b1.css`, `wave2b1-notes.md`). Generator: `generators/wave2b1_pages3.py` (needs `wave2a_gen2_helpers.py`). Wave 2A pages changed only in link targets. Waiting on the developers for statuses, permissions and filters marked in `wave2b1-notes.md` (I had no `current.zip` or `list-pages.md`).
- **Waiting on the owner or Codex:** the owner's answers on Expenses, Registration numbers in the Students pages, and who approves payments (see the Addendum in `wave2a/wave2a-notes.md`); the pages for Fee schedule and Payment gateway; confirmation of the Head/Teacher/Bursar menu additions; the data assumptions in section 10; the school's confirmation of the landing copy (`[CONFIRM]` lines, the Classes FAQ wording), alt text and `[SCHOOL TO SUPPLY]` items; final favicon, 1920px hero, emblem SVG; feedback on Wave 2A round 2.
- **Not yet designed:** results (entry, review, return for correction), result configuration, CBT and CBT results, attendance and alerts, assignments and E-Notes, Classes/Levels/Subjects/Bulk subjects/Teacher assignments/Promotion pages, Record payment, Awaiting approval, Fee schedule, Generate invoices, Not invoiced, Payment gateway, Create staff account, School Profile, Registration numbers, Sign-in rules, Activity log, Notifications page, Account page, "Create a new parent" form, the candidate Admin-override form, and the inner pages for Parent, Student, Teacher and Candidate. **Ask for the next brief; do not guess.**
- **Earlier design-batch work:** the owner's notes mention an earlier thread (Claude as design agent, Codex as builder) with "design batches" (Batch 5, fees and payments, delivered; Batch 6 not started) and a `DESIGN_AGENT_HANDOFF.md`. That numbering is separate from the "Wave" numbering here and I could not see those files. Ask the owner how Batch 6 relates to Waves before designing fee pages.
- **Owner decisions recorded in earlier notes** (reconfirm when you reach those screens): scheduler timezone Africa/Lagos; morning attendance alert default 08:00; promotion uses one school-wide class sequence, default arm = same arm name else the first arm, no automatic link to session or term, graduated students keep read-only access to their own past report cards and receipts, all editable; heads can promote students in their own Section, create/edit/delete classes, add levels and subjects, run bulk subject assignment and teacher assignments within their own Section (Admin: any Section); each level and subject belongs to exactly one Section; nobody types a class order number (choose "Comes after [class]", move up or down, plus a first-time "Arrange your classes" screen; promotion blocked until saved); the Primary head graduates Primary 6 pupils into "Awaiting admission" and the Secondary head accepts or marks them not continuing (manual only, bulk "not continuing", no automatic lapse); registration numbers can be reassigned on acceptance into another Section by heads for their own Sections, with logging.

## 17. Questions you are likely to have
**Where do I start?** Read this note, `wave1/wave1-notes.md` and `wave2a/wave2a-notes.md` (including "Round 2"), open `wave1/shell.html` and `wave2a/students.html` at the three widths, then ask for the next brief.
**Can I change a token or colour?** No, unless asked. Add components to a new `waveNN.css` only where earlier waves have no equivalent.
**What if a brief conflicts with this note?** The newest brief wins; say so in the notes.
**Is Head different from Admin?** Same pages scoped to the Head's Section(s); a shorter menu (section 7); Admin-only actions (for example assigning Heads) show only to people allowed.
**Why no role switch?** Owner decision: one account, combined abilities.
**Why are Account and Sign out in the sidebar foot and More?** Bottom actions must always be reachable; the header menu was removed to avoid duplicates.
**Why does the bar say "Home" but the menu "Dashboard"?** The owner asked for "Home" on the phone bar.
**Why do Head/Teacher/Bursar menus have items the pack did not show?** To support the owner's bar choices; flagged for confirmation.
**Why is the picker a `<details>` and not a modal?** The owner wants it to run without JavaScript.
**Why "Class" and not "Level"?** Owner decision, round 2; SS 3 is not offered for admission.
**Sample data to reuse:** Demo Student, Chinedu Okonkwo, Amara Okafor, Mrs Ngozi Okonkwo, Mrs Chinwe Obi (staff), INV-2026-0192, OAK-2026-000192.
**Are list counts real?** No, indicative.
**What happens without JavaScript?** Navigation, sheets, confirm panels and the picker still work; the ticker marquee and phone tabs need JS (blocks stack, ticker items show).
**How do I show a state to the owner?** `#cd` (danger confirm), `#k0` (neutral confirm), `?state=empty`, `?state=loading`, `#more` (phone More sheet), `#filters` (phone Filters sheet), `#nav` (tablet drawer), open the picker `<details>`, or `parent-picker.html`.
**What goes in a notes file?** New tokens/components, states shown, contrast for any new colour pair, anything the data may not support, anything that did not fit the pattern, what is unconfirmed, and a per-round section.
**What must I never do?** Touch application code; leave placeholder text in the app; add tooltips outside the Admin and Head dashboards; put the logo on cream; use web fonts, illustrations or patterns; invent filters the data cannot support without flagging it; show real credentials; guess Admin menu pages the inventory has not confirmed.
