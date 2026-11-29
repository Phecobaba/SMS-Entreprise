# Wave 2A notes: Admin and Head lists, records and forms

Built on Wave 1 unchanged (tokens, shell, logo, colours, `list-page` / `detail-page` pattern). Each page links `../wave1/app.css`, `wave2a.css` and `../wave1/app.js`. Every page is one responsive file (1280, 768, 390). Head sees the same pages scoped to their own Section; the shell here is the Admin menu with Receipts added to the Fees group and all links pointing at these pages.

## Pages
Lists and records: `students` / `student-record`, `parents` / `parent-record`, `applications` / `application-record`, `candidates` / `candidate-record`, `exam-sessions` / `exam-session-record`, `entrance-exams` / `entrance-exam-record`, `invoices` / `invoice-record`, `payments` / `payment-record`, `receipts` / `receipt-record`, `staff-list-variant` (Staff HR with Works in and Head of columns; its rows open the Wave 1 record).
Forms: `form-page` (the template, Exam session as the example), `form-page-errors`, `form-page-saved`, `exam-session-form` (edit), `admission-settings`, `website-settings`.
Receipt links on payment, invoice, application and receipt records go to the approved pages in `docs/design/receipt/`; the receipt is not redrawn.

## What is reused from Wave 1
Filter bar (status chips with counts, one search, at most two dropdowns, Clear filters, result line), Filters sheet on phones, empty and loading states (add `?state=empty` or `?state=loading` to any list), pagination, row cards on phones, record layout (back link that keeps filters, badges, summary, one primary action, outline secondary actions, separate danger area with a confirm step). The demo script that reads the address is the same one as Wave 1; the real app filters on the server.

## New in `wave2a.css` (only where Wave 1 had nothing)
- **Form page**: `.fgrid` (two columns at 1280, one at 390), `.fset` fieldsets with a legend and optional note, `.switch` (on/off with a visible label and hint), `.errsum` error summary (links jump to the field), inline `.msg` under the field, `.formfoot` (Save primary, Cancel as a text link), saved confirmation uses the Wave 1 `.alert.ok`.
- **Bulk selection**: checkbox column (card corner on phones), select all, and a sticky `.bulkbar` that appears when rows are ticked ("3 selected", session dropdown, Assign session, Clear). Used on Applications only.
- **Neutral confirm** (`.confirm.neutral`) for a safe but irreversible step, used for Create accounts (one-time slips PDF, credentials not emailed).
- `.opt` radio rows (candidate outcome), `.checks` checklist, `.note-box` (warning note, used for an exam that is not linked to a Level), `.hm` columns that hide between 768 and 1100px so tables stay compact without scrolling, right-aligned money columns, table links at 44px, phone action groups stacked with the primary full width and danger last.

## States shown
Default, filtered (any chip or search), empty, loading, bulk selected, form with errors and summary, form saved, settings saved, confirm panels (add `#k0` or `#cd` to a record's address to see them), candidate conversion blocked, exam not linked to a Level.

## Things I was unsure the data supports (developers please report)
- **Students**: statuses. I used Active, Awaiting admission, Graduated (from earlier owner decisions); I did not add Withdrawn. Is there a Withdrawn status? Registration number format `OFK/2026/0142` is invented.
- **Parents**: "email confirmed or not" and "never signed in" as data fields; "number of children" computed from links.
- **Applications**: Level and Exam session as the two dropdowns (the pack's rows show Class as "Level · Section", Username, Status, Outcome, Exam session, Date). Status labels follow the pack (Registered, Awaiting payment, Expired); chips Paid, Unpaid, Awaiting date, Expired are the pack's workflow tabs. Bulk "Assign session" only makes sense for paid, unassigned rows.
- **Candidates**: Level, Session, Score (shown as a percentage here), Outcome, Status (Exam Scheduled, Offer Extended, plus Closed and Converted, which I assumed) and Registered date come from the pack. The Admission requirements checklist and the Admin override with a logged reason are shown as in the pack; the override form itself is not drawn.
- **Exam sessions**: Upcoming / Past chips and a Section dropdown are derived from date and Section. "Venue" is the pack's note field ("School hall. Candidates should arrive...").
- **Entrance exams**: the pack's form has Type, Title, minutes, opens, closes, pass mark and Level tickboxes; this list shows Exam, Level, Questions and Window. "Questions" count and a "Linked / Not linked" filter assume the data can supply them.
- **Invoices and payments**: Section and Class on invoices need the student's class at invoice time; payments "For" and "Method" and a Pending / Failed status assume the payment table keeps them; receipt numbers use the approved `RCT-2026-000123` format.
- **Receipts**: "Emailed yes or no" assumes a sent flag exists.
- Application fee, session names, people and amounts are all sample data.

## Did not fit the pattern
- **Parents** and **Receipts** have no Add button, and Parents has no dropdowns (search and chips only).
- **Settings pages** are forms, not lists; they use the form page, not the list pattern.
- **Exam session**: Create accounts is a neutral confirm, not a danger action, and sits among the outline buttons.
- **Candidate record** has two form blocks (outcome, requirements) before the Actions card because conversion depends on them.
- **Applications** bulk bar is the only place a selection changes the page.

## Checked in Chromium
All 26 pages at 1280, 768 and 390: no horizontal overflow, nothing under 44px (checkbox inputs sit in 44px rows), contrast at least 4.5:1 on every text node. No tooltips on these pages. Not tested on a real phone or screen reader.

## Round 2
Changed or new files only. Everything else is as in the first round.

### 1. Parent picker (new component)
A plain page section that works without JavaScript: a GET search form (label "Search parent by name, email or phone", `minlength=2`, Search button), a short list of matches (**name and email only**, at most 20, each with a **Link** button that is a normal form post), an empty state ("No parent found", with **Create a new parent**), and a linked state (the chosen parent with **Remove**). Phone: buttons go full width. Component classes: `.picker .pk-row .pk-list .pk-empty .pk-linked .pk-who .picker-d` in `wave2a.css`. All states are on **`parent-picker.html`** (searching, results, no parent found, linked, and the student version).
- `student-record.html`: the Parents section shows the linked parent with Remove, and **Link a parent** (outline button, a `<details>` summary so it opens in place without JavaScript) opens the picker.
- `student-add.html` (new), with `student-add-errors.html` and `student-add-saved.html`: form page template; First name, Surname, Other names, Date of birth, Section, Class and Arm as separate fields, Registration number, then the parent picker; Save and Cancel. Errors show the summary plus an inline "Link a parent before saving."; saved shows a confirmation and the linked parent.
- `parent-record.html`: **Link another child** opens the same picker searching students (results show name and class and arm).
- Assumptions: search covers name, email and phone for parents and name or registration number for students; results never show a phone number; "Create a new parent" goes to a parent form that is not designed yet. Students and parents list pages now link Add student to `student-add.html`.

### 2. Classes instead of Levels
Applicants and Admins choose a **Class**, never a Level. SS 3 is not offered for admission.
- Applications and Candidates lists, filters, records and sample data now say Class (for example "Primary 4 · Primary School"); the dropdown lists admission Classes grouped by Section.
- Entrance exams: the list column is **Classes**, shown grouped by Section ("Primary School: Primary 4, Primary 5, Primary 6"), with a Class dropdown and a Linked / Not linked filter. The record has a "Classes this exam is for" section with checkboxes grouped by Section.
- `admission-settings.html`: new "Classes open for admission" list with a switch per Class, grouped by Section; **SS 3 is off** with the hint "Not offered for admission".
- Classes used in the samples: Primary School: Kindergarten/Creche, Nursery 1 to 3, Primary 1 to 6; Secondary School: JSS 1 to 3, SS 1 to 3. I assumed Kindergarten/Creche and Nursery belong to the Primary School Section (confirm). I also renamed "JS 1" to **JSS 1** in all sample data, including the Wave 1 dashboards.
- Landing (changed files): `apply.html` and its variants now have a **Class** select grouped by Section (Primary School, Secondary School), with SS 3 absent; the status pages say "Applying for Primary 4" under the name; the Home division line reads "JSS 1 to SS 3" and FAQ question 7 now lists the Classes and says SS 3 is not offered for admission (the copy file had said JS1 to SS3; please confirm the wording with the school). Receipt: "Application for [Class]" (sample "Application for Primary 4").

### 3. Small fixes
- **Receipt numbers** read `OAK-2026-000123` (prefix OAK) on payment, invoice, application and receipt pages, in the approved receipt files (`docs/design/receipt/`, changed) and in these notes. Wave 1's "QA-RCT-2026-001" is a quote from the old app's screenshot and is left as it was.
- **Phone bottom bar** (four destinations plus More, text label on each, at least 44px; the first one reads "Home" in the bar and "Dashboard" in the menu):
  | Role | Bar |
  |---|---|
  | Admin | Home, Results, Admissions, Fees, More (Admissions opens Applications, Fees opens Payments; each stays highlighted for any page in its group; Attendance and the rest are under More) |
  | Head | Home, Results, Attendance, Students |
  | Teacher | Home, Attendance, Scores, Classes |
  | Bursar | Home, Payments, Invoices, Receipts |
  | Parent | Home, Results, Fees, Attendance (the four things a parent checks most) |
  | Student | Home, Assignments, Exams, Results (daily schoolwork first; Fees and Attendance are under More) |
  | Candidate | My Admission, My Exams, Notifications (only three destinations exist), plus More for Account and Sign out |
  | Teacher + Head | Home, Attendance, Scores, Classes; Admin + Teacher: Home, Attendance, Results, Admissions |
  The Head, Teacher and Bursar bar items did not all exist in the menus the pack showed, so I added them to the menus: Head gets **Attendance** and **Students** (under People); Teacher gets **Classes** (under Class work; I assumed it means the teacher's own classes); Bursar gets **Invoices** and **Receipts** (under Payments). **Please confirm these against the developers' inventory.** The bar changes are in the Wave 1 dashboards and `shell.html` too, because the shell is shared; those files are included.
- **More sheet** is now grouped like the desktop menu: the same groups (the eight Admin groups) collapsed, the group holding the current page open, the current item highlighted, with the school header and **Account and Sign out pinned at the bottom** while the groups scroll. Flat roles show their flat list.

### 4. Admin menu
Superseded by the Addendum below: the developers have now listed every real page, and the Admin menu is final.

### Checked (round 2)
All Wave 2A, Wave 1, landing and receipt pages at 1280, 768 and 390: no horizontal overflow, nothing under 44px, contrast at least 4.5:1, including the phone More sheet and the opened picker. New colour pairs: none (only existing tokens used).

## Addendum (final Admin menu, Payments and Invoices)
Folded into round 2. Changed or new files only. The generators in `handover/generators/` are updated too (Admin menu in `wave1_gen.py`, list builder and the Payments and Invoices pages in `wave2a_gen2_helpers.py` and `wave2a_pages2.py`).

### 1. Final Admin menu
Used on every Wave 2A page and in the Wave 1 shell. The list in `wave1-notes.md` ("Admin menu") is superseded.
- Dashboard (top, not in a group). **Academics:** Academics, Bulk subjects, Teacher assignments, Promotion. **Results and exams:** Results, Result configuration, CBT, CBT results. **Classwork:** Assignments, E-Notes. **Attendance:** Attendance, Alerts. **Admissions:** Applications, Exam sessions, Candidates, Entrance exams, Admission settings (no Overview). **People:** Students, Parents, Staff HR, Create staff account, Staff access. **Fees:** Payments, Invoices, Receipts, Fee schedule, Payment gateway. **School setup:** School Profile, Website settings, Sign-in rules, Activity log. Pinned at the bottom: Account, Sign out.
- **Registration numbers** is removed from the menu and from the More sheet (the school does not use them).
- **Notifications is the bell only, for every role.** Removed from the Teacher, Bursar and Candidate menus and their More sheets (Admin, Head, Parent and Student menus never had it in these designs). Candidate phone bar is now My Admission, My Exams, More.
- **Phone bar (Admin):** Home, Results, Admissions, Fees, More, as before. Fees now stays highlighted on all five Fees pages. The More sheet is grouped as above.
- **Bursar:** the Fees group without Payment gateway (Payments, Invoices, Receipts, Fee schedule), then Parents (kept: the Bursar's Parent directory is open through the `view_parents` permission). Bar unchanged (Home, Payments, Invoices, Receipts). Record payment, Awaiting approval, Generate invoices and Not invoiced are no longer menu items for any role.
- Fee schedule and Payment gateway are menu items only; their pages are not designed yet (links are `#`). Payment gateway has no icon of its own yet: it borrows the layers icon so no earlier page needed a new sprite symbol. Change it when the icon set is chosen.

### 2. Buttons and chips (not menu items)
Record payment: primary button at the top of Payments. Awaiting approval: chip with a count on Payments. Generate invoices: primary button at the top of Invoices. Not invoiced: chip with a count on Invoices.

### 3. Invoices and Payments (`invoices.html`, `payments.html`, records)
- **Invoices:** columns Invoice, Pupil or applicant, Type, Term, Amount, Status. Chips All, Unpaid, Part paid, Paid, Not invoiced. Dropdowns Term and Section (Class dropdown removed). Paid and Balance moved to the record. **Not invoiced** rows are pupils with no invoice for the term: the first cell reads "No invoice yet", the row opens the student record, Amount shows a dash, and **All does not include them** (they are not invoices). Sample includes an applicant's Application fee invoice. `invoice-record.html` summary now shows Type and Term.
- **Payments (incoming):** columns Date, Payer, For, Amount, Method, Reference, Receipt. Chips All, Successful, Awaiting approval, Expenses, Application fees. Record payment button. The Method dropdown and the Pending and Failed statuses are gone. Awaiting rows show an "Awaiting approval" badge in the Receipt column (no receipt exists yet). Method and Reference hide between 768 and 1100px (still on the record). **All does not include expenses** (it is incoming money only).
- **Expenses (money the school pays out) is its own table**, shown when the Expenses chip is chosen: Date, Payee, Description, Amount. No receipt, method or reference. It is the same page, search and chip row, so Back and the address keep the selection.
- **New `payment-record-awaiting.html`:** note that the payment does not count until approved; primary **Approve payment** opens a neutral confirm (`#k0`: invoice marked paid, receipt issued); **Reject payment** is in the Careful area with the danger confirm (`#cd`). Related Invoice table shows the balance after approval.
- **New `payment-record-expense.html`:** Date, Payee, Description, Amount, with an Edit expense button (the button is my assumption).
- **Approve and Reject** are drawn as the Admin sees them. They are gated by a separate approval permission, not by seeing the queue: both Admin and Bursar can open Awaiting approval and its records, but the Approve payment button and the Reject payment area are **hidden for a viewer without that permission** (the record then shows the summary only). Which roles hold it by default is being confirmed with Codex; no redraw needed.
- `payment-record.html` and Receipts: unchanged apart from the menu.
- Not drawn: the Record payment form, Generate invoices flow, Fee schedule, Payment gateway page. Nothing was guessed.

### 4. Filters: exists today or proposed
"Exists today" follows the developers' list (Students: search, Section, status; Applications: search, tabs; Parents: search only; Staff HR, Receipts, Candidates: none; Activity log: dates, module, person). Payments and Invoices are not in that list; I treated what the addendum names in section 3 as existing and everything else as proposed. Please confirm.
| Page | Exists today | Proposed (developers add only if the data supports it) |
|---|---|---|
| Students | Search, status chips (Active, Awaiting admission, Graduated), Section | Class dropdown |
| Applications | Search, tabs (All, Paid, Unpaid, Awaiting date, Expired) | Class dropdown, Exam session dropdown, bulk Assign session |
| Parents | Search | Chips Never signed in, Email unconfirmed |
| Staff HR (and the Wave 1 staff list) | none | Search, chips Active, Exited, Disabled, Role, Section |
| Candidates | none | Search, chips (Recommended, Not recommended, Undecided), Class, Session |
| Exam sessions | not in the list | Search, chips Upcoming, Past, Section |
| Entrance exams | not in the list | Search, chips Linked, Not linked, Class |
| Invoices | Chips All, Unpaid, Part paid, Paid, Not invoiced; Term; Section (named in section 3) | Search by invoice or name |
| Payments | Chips All, Successful, Awaiting approval, Expenses, Application fees (named in section 3) | Search by payer, reference or receipt number |
| Receipts | none | Search, chip Not emailed |

### 5. Assumptions to confirm
- Application fees are a subset of Successful (also counted under All).
- Reference for cash is a dash; bank transfers show a teller number.
- Invoice **Type** values (Tuition, Application fee) and an applicant term label ("Admission 2026/2027") are samples.
- Edit expense and the expense record page are not in any brief.

### 6. Registration numbers (follow-up)
The school does not use them, so the samples are drawn as the school will see them: no "Reg. no." column on Students (Name, Section, Class, Arm, Status), no Registration number field on Add student, none on the student record, and the student picker searches by name and shows **name plus class and arm**. Only one version is drawn. If the school switched them on, the number would appear as a "Reg. no." column after Name on Students, a Registration number field after Arm on Add student, a row in the student record summary, and a second search term (name or registration number) in the student picker.

### Small fix while here
`wave1/list-page-applications.html` still used "JS1" in its sample data; now "JSS 1". The old Level and Class filters in that Wave 1 template are untouched (Wave 2A `applications.html` is the reference).

### Checked (addendum)
All Wave 2A and Wave 1 pages, plus the new states (`?status=notinv`, `?status=awaiting`, `?state=empty`, `#more`, `#filters`, `#k0`, `#cd`) at 1280, 768 and 390: no horizontal overflow, no contrast under 4.5:1, nothing under 44px except the known checkbox and switch false positives. Not tested on a real phone or screen reader.

## Round 3 (small fixes)
1. **Parent search wording:** "Search parent by name or email" everywhere (picker page, Add student pages, student record, parent record), and the empty-result hint now says "try the email address" (students: "try the surname"). No phone search is drawn. The parent record still shows the parent's phone number as a contact detail; remove it if the data does not hold one.
2. **Picker on phones:** each result is its own card with space between cards; the name is on its own line, the email (or class and arm for students) below it, no bullets, and the Link or Remove button is full width. The CSS also clears list markers in case the real list is a plain `ul`.
3. **`student-add.html` overflow:** the Section fieldset could not shrink below its content (`min-width:auto` on fieldsets), which added 2px at phone widths. `.fset{min-width:0}` fixes it; checked at 320, 360, 390 and 412 for the three Add student states, the picker, and the student and parent records.
4. **Three Sections:** Early Years (Kindergarten/Creche, Nursery 1 to 3), Primary School (Primary 1 to 6), Secondary School (JSS 1 to 3, SS 1 to 3). Section dropdowns and lists now offer all three: Students, Staff HR (also Works in), Exam sessions, Invoices, Add student, and the Wave 1 Staff access checkboxes and staff list filter. Classes grouped by Section in Admission settings, Entrance exams filter, Applications filter and Add student now show Early Years first. Samples moved: Nursery 2 pupil Hauwa Bello (Students list, new row, and Fatima Bello's Children table) and Nursery 2 applicant Zainab Bello are Early Years. Staff "Both Sections" is now "All Sections". **Check:** I kept the existing names "Primary School" and "Secondary School" and used "Early Years" without "School"; tell me if the real Section names differ. "Kindergarten/Creche" is one Class, as written.
5. Landing and receipt files are resent (see the landing notes, Round 3). Handover files are sent only where they changed (generators and the lines of `HANDOVER.md` that quoted the old picker label and the Class lists).
