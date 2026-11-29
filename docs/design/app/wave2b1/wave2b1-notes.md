# Wave 2B-1: fees workflows, results and CBT (design notes)

New folder `docs/design/app/wave2b1/`: 44 pages, `wave2b1.css`, these notes. Same tokens, logo, shell and final Admin menu as Waves 1 and 2A. The only changes outside this folder are **link targets in Wave 2A** (menu items Fee schedule, Payment gateway, Results, Result configuration, CBT and CBT results; the Record payment, Generate invoices, Add expense and Edit expense buttons; Create a new parent in the picker). Because every Wave 2A page carries the menu, every Wave 2A page is in the zip; nothing else in them changed.

**Not available to me:** `current.zip` and `list-pages.md` were not in anything I received. Statuses, field names and "exists today" labels below come from the brief's own wording and are marked as unverified. Please have the developers check them against the real app.

## Screens and states
| Brief | Files |
|---|---|
| A1 Record payment, step 1 | `record-payment.html` |
| A1 step 2 | `record-payment-form.html`, `-errors`, `-saved` |
| A2 Generate invoices | `generate-invoices.html` (preview), `-none` (nothing to generate), `-done` |
| A3 Fee schedule | `fee-schedule.html` (remove confirm opens at `#rm`), `fee-item-form.html` (add or rename), `fee-line-form.html` (add or edit) |
| A4 Payment gateway | `payment-gateway.html`, `-test-ok`, `-test-failed`, `-locked` (Bursar) |
| A5 Expenses | `expense-form.html`, `-errors`, `-saved`, `expense-form-edit.html` |
| B6 Results review | `results-review.html`, `report-cards.html`, `result-record.html` (Admin; approve confirm `#k1`, return with reason `#ret`), `result-record-own.html` (Head, own submission) |
| B7 Teaching workspace | `results-teaching.html` (draft), `-returned`, `-submitted` (read only); Teacher shell |
| B8 Result configuration | `result-configuration.html`, `result-component-form.html` (add), `result-component-locked.html` |
| C9 CBT exams | `cbt-exams.html`, `cbt-exam-record.html` (Questions, Attempts, Live progress, Resit grants) |
| C10 Bulk upload | `cbt-bulk-upload.html`, `-errors`, `-ready` |
| C11 Question | `cbt-question-form.html`, `-errors`, `cbt-question-edit.html` |
| C12 CBT results | `cbt-results.html`, `cbt-results-exam.html`, `cbt-attempt.html` |
| C13 Exam types | `exam-types.html` |
| D14 Parent | `parent-form.html`, `-errors`, `-saved` |

## New components (`wave2b1.css`)
Tabs (Result review, Report cards); count tiles (invoice preview); copy row (read-only address with Copy; the button says "Copied" for two seconds); masked secret (dots, a "Set" badge, Replace opens a password input; no key, not even the last four characters, is ever drawn); score grid (scrolls inside its own region, first column sticky, 52px inputs, `inputmode=numeric`); progress bar (Live progress); upload drop zone; option rows with a radio (question form); lock note. Everything else reuses the list, record, form, confirm and badge patterns.

## Phones and tablets
Lists are cards on phones with the Filters sheet, compact tables at 768. Record and form actions stack (primary first, danger last). Score grid scrolls sideways inside its own box; page never scrolls sideways. Checked every page at 1280, 768 and 390: no overflow, contrast at least 4.5:1, nothing under 44px except radio and checkbox inputs that sit inside a 44px label.

## Filters: exists today or proposed
I could not open `list-pages.md`. "Brief" means the brief names it, so I treated it as existing; please confirm. Everything else is proposed.
| Page | Filter | Label |
|---|---|---|
| Record payment | Search by name or username (no chips, 20 per page) | brief |
| Results review | Status chips Submitted, Approved, Returned (+ All); Section; Class; search by pupil | brief |
| Report cards | Chips Compiled, Not compiled; Section; Class; search by pupil | proposed |
| CBT exams | Chips Draft, Scheduled, Live, Closed (+ All); Section; Class; search | brief |
| CBT results | Search by exam or subject | proposed |
| Attempts list (`cbt-results-exam`) | Search by participant | proposed |
| Fee schedule | Term selector | brief |
Not drawn as filters: Draft on Results review (a draft is not yet submitted, so the Admin never sees it; add the chip if `current.zip` shows Draft in review).

## Permissions (Admin view drawn)
- Record payment, Generate invoices, Fee schedule edits and Add or Edit expense: drawn for Admin. Which roles hold them (Bursar?) is for the developers.
- **Payment gateway:** Admin can replace keys and test. Bursar sees `payment-gateway-locked.html`: read only, "Only an Admin can change this", Copy buttons still work, no Replace or Test. The Bursar menu has no Payment gateway item, so this state is reached only by address or link.
- **Result review:** Approve and Return are drawn for Admin. A Head sees the same page but not the buttons on their own submission (`result-record-own.html`, quiet note).
- **Teaching workspace:** drawn as a Teacher. Admin or Head for their own assignments would see the same page in their own shell.
- Create a new parent: drawn for Admin; Bursar rights not assumed.

## Where I was unsure the data supports it
- **Result and report card statuses:** Submitted, Approved, Returned (and Draft for the teacher); report cards Compiled or Not compiled. Taken from the brief's examples.
- **Invoice generation:** "Level" values (All Levels, Nursery, Lower Primary, Upper Primary) are samples. The skipped reasons (no fee line for the class; no class) are my guesses at what the data can tell us. The confirm says skipped pupils already invoiced stay untouched.
- **Manual payment after saving:** the saved state says it waits for approval. If the recorder holds the approval permission it may be approved at once; the wording would change.
- **Fee schedule:** scope shown as "Level: X", "Class: X" or "Department: X". "Used in N lines" counts are samples. Removing a line says existing invoices keep their amounts; confirm that is true.
- **Result configuration:** the Add and Edit forms are drawn for a Component only. Grade scales, Templates and Comment ranges follow the same pattern; their Edit and Add buttons point to `#`. Grade band editing (bands, completeness checks) is not designed. "Completeness" is shown as a badge (Complete, or the gap).
- **CBT:** question Type values (Single answer, More than one answer), the CSV rule for default mark versus per-letter marks (a letter alone = default mark; "A:1, C:1" = a mark per correct letter), the 200-question limit, and which score counts after a resit are assumptions. There is no "New CBT exam" button because the brief has no create-exam screen.
- **Live exam:** whether questions can be edited while an exam is Live is not decided; the page shows the buttons.
- **Parent form:** one-time password is not drawn; the printable slip itself is not designed.
- Entrance exams are linked, not redrawn.

## Did not fit the pattern
The score entry grid (sticky first column in its own scroll box), the copy row and masked secret, and the record page for a CBT exam (four sections on one page rather than tabs; tabs would hide Live progress behind a tap).
