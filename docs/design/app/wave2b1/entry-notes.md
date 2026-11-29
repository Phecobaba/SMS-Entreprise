# Result entry screens: design notes

New files in docs/design/app/wave2b1/: entry-subject-grid, entry-subject-grid-errors, entry-class-subject, entry-class-overview, entry-pupil-sheet, entry-review-pupils, entry-review-pupil, result-configuration-who-enters-locked, entry.css. Changed: result-configuration.html (adds the "Who enters results" panel) and result-config.css (panel styles, plus phone cards now keep their action buttons; the old rule hid Edit/Delete on phones).
Sample data is made up. Component names and maximums come from Result configuration per Section (these screens show 20/20/10/10/40).

## Owner decisions behind these screens
- Per-Section setting "Who enters results": Class managers or Subject teachers. Admin and Head can change it (Head for own Section). It locks once any result exists for the term.
- Subject teachers mode: grid for one subject, all pupils in the class; teacher submits per subject; Head approves per subject.
- Class managers mode: the class manager enters all subjects for the class; submits per pupil; Head approves per pupil. Teachers pass scores to the class manager outside the app.
- Blank = not entered, 0 = scored zero. Submitting with blanks shows a warning and asks to confirm (never blocks).
- "Form teacher" is renamed "Class manager" (label only).
- Grid for Primary/Early Years scale and remarks are in the discussion record, built in Result configuration, not here.

## Screens
1. entry-subject-grid / -errors (teacher mode): pupils as rows, components as columns, Total and Grade update as you type, sticky pupil column and header, one Save draft and Submit for approval bar. Errors: cell turns red when over its maximum or not a number; summary links at the top; message under the pupil name.
2. entry-class-subject (class manager): subject selector switches the grid; CBT-fed Exam boxes are dashed and read-only; links to Download class sheet and Upload.
3. entry-class-overview: one row per pupil with "N of 24 subjects entered", status (Draft, Submitted, Approved, Returned), Open, Submit; "Submit all complete pupils". Submitting a pupil with blanks opens the confirm panel (click Submit to see it; panels open with :target, no JavaScript).
4. entry-pupil-sheet: all subjects for one pupil, subject groups as green heading rows, totals, grade, overall score and average (counts only subjects that have scores), previous/next pupil.
5. entry-review-pupils / entry-review-pupil (Head or Admin): list of submitted pupils with tick boxes and "Approve selected"; pupil page is read-only with Approve and "Return for correction" (a note is required). Shows the blank-subjects note.
6. result-configuration.html and -who-enters-locked: the switch panel unlocked and locked.

## Behaviour in the grid (small script included; the server must re-check everything)
Enter moves down, Tab moves right, a block pasted from Excel fills rows and columns, totals and grades update live. Accepts whole numbers or .5. A cell over its maximum or not a number is red and blocks Save until fixed. Phones: all five component columns fit at 390px; Total and Grade move under the pupil name.

## For Codex Step 0 (unverified assumptions)
- Where the status lives today (per result row or per pair); the plan is status per result row, with Submit and Approve selecting rows by subject (teacher mode) or by pupil (class manager mode).
- Whether a result row can be NULL (blank) as well as 0.
- Whether "Submit all complete pupils" and "Approve selected" are cheap to add; they are conveniences.
- How CBT-fed Exam scores are marked (dashed, read-only) in manager mode.
- The grade used here is the Primary scale (A+ at 96 and above); each Section's own scale applies in the real app.
- Class sheet download/upload (R2) is only linked here, not designed.
