# Wave 2B-2, Priority A: teacher-season essentials

Delivered first so building can start. Priorities B and C follow as a second zip. 21 pages, `wave2b2.css`, this note. Nothing here changes a token, the logo, the shell or a menu (links to pages not yet drawn are `#`).

## Read this first: what I did not have
- **`current.zip` has no screens for the attendance roll, attendance arms, teacher assignments, subjects or class-subjects.** Real fields come from `list-pages.md`; the real "My class" screen shows only **approved** cards (Student, Approved subjects, Approved, View card). Everything beyond those is marked **proposed** below.
- **I did not have `wave2a.css`, `wave2b1.css`, the Wave 2A/2B-1 pages or the generators.** The zip I received holds Wave 1 round 1 files whose `app.css` and shell predate round 2 (old menus, "Notifications" item, "JS 1", no grouped More sheet). So every new component is self-contained in `wave2b2.css` with a `b2-` prefix (no collisions, no dependence on classes I could not see), and I rebuilt the shell, bars and grouped More sheet from handover sections 6 and 7. **Codex: use your real shell partial; take only the page `<main>` from these files.** The More sheet markup (`nav.on-light`, `.sheet-foot`) is my guess at your round-2 names.
- **The 2B-1 corrections cannot be made by me** (the files were not sent). Please change the `Bursar` role badge to `Admin` in `results-review.html` and `report-cards.html` and delete `payment-gateway-locked.html`; or send me those files and I will return them.

## Pages (all Admin shell unless stated; role badge says so)
| File | Shell | Notes |
|---|---|---|
| `teacher-assignments-by-teacher`, `-none` (teacher has nothing yet), `teacher-assignment-remove-warning` (warning open) | Admin (Head sees the same, scoped) | |
| `teacher-assignments-by-class` | Admin | |
| `subjects`, `subject-form`, `-errors`, `-edit` | Admin | highlights Academics in the menu |
| `class-subjects`, `class-subject-form` | Admin | |
| `my-class-report-cards`, `-empty` | **Teacher** (form teacher) | bar highlights Scores |
| `attendance-arms`, `-empty` | **Teacher** | |
| `attendance-arms-head` | **Head** | managers see all arms with a Form teacher column |
| `attendance-roll` (new), `-saved`, `-error`, `-locked`, `-not-held`, `-empty` | **Teacher** (a manager sees the same page) | |

## Teacher assignments
- Two modes (`By teacher`, `By class`) as a segmented control, then a Section select and a Teacher or Class select with a **Show** button (a GET form: Back keeps the choice). One teacher or one class at a time at every width, so there is no wide matrix and nothing to scroll sideways.
- **By class** is the matrix: every subject of the class is a row with its teacher, a results badge, **Change** and **Remove**. Subjects with no teacher get a pale yellow row with a teacher select and **Assign**; the header line counts them ("2 without"). **By teacher** lists the teacher's pairs with **Remove**, and an add form (Class, Subject).
- **Removal.** No results: a plain panel ("You can add it again later"). **Results exist: a warning panel with a checkbox ("I understand that 38 results are linked…") and the button stays disabled until it is ticked** (JS disables it on load; without JS the button works, so the server must also require `confirm_results`). The panel opens inside the row (`:target`, no JavaScript); `.panel.show` draws it open.
- **Unsure:** (1) I assumed **one teacher per subject per class, for every arm of the class** (the pack shows "Mathematics · Primary 4" and "Primary 4 A" both). If several teachers or per-arm teachers are allowed, a row needs several names. (2) The warning says she "may no longer be able to see or change those results": **please give me the real consequence** (are results kept? orphaned?) and I will reword. (3) "Subject" in the add form can only list subjects already added to the class (Class-subjects); I cannot make the list depend on the class without JavaScript, so a wrong pair must be rejected with a message by the server.
- Filters: Section, Teacher, Class are **exists today** ("mode by teacher or class; Section and relevant choices"). Nothing proposed.

## Subjects and Class-subjects (`/academics/setup`)
- One route, two lists, drawn as two pages with a two-item switch (Subjects, Class-subjects). 15 per page, pager.
- Filter: **Section (exists today)**, one select, so it stays inline on phones (no Filters sheet for a single dropdown). **Proposed: none.**
- Subjects columns: Name, Section, **In classes**, **Results** (list-pages says only "reference counts": please say which counts exist). Edit opens the form. Class-subjects columns: Subject, Class, Section; **Remove** opens an inline confirm.
- **Proposed/assumed:** Section locked once a subject is used; Delete disabled for a used subject; Remove from a class might need the Teacher-assignments style warning if a teacher or results exist (the app would need to return those counts). The Head's Section select would be fixed to their Section (not drawn).

## My class report cards (`/results/my-class/{arm}`)
- One row per pupil: Pupil, Approved subjects, Card, Compiled, **View card** (the only action in the pack). 20 per page. Phones: whole card opens the report card.
- **Proposed:** the **Not ready** badge and "Waiting for 3 subjects" for pupils whose results are not all approved (today's page lists approved cards only), and the "13 cards ready" count. If the app keeps listing approved cards only, delete those rows; the layout does not change. Empty state shown.

## Attendance arms
- Table at 768 and up, cards at 390 (the card opens the roll). Columns: Class, Pupils, Morning, Afternoon (Marked, Not marked, Not held); managers also get Form teacher. No controls and no paging (matches list-pages). **Assumed:** today's Morning/Afternoon status is available per arm (the Teacher dashboard shows it, so it should be).

## Attendance roll
- Order of the page, top to bottom: back link, state message, class and pupil count, **Date**, **Morning / Afternoon** (two big buttons, each with its own status), then **Mark all present**, the roll, and a **save bar fixed above the phone bottom bar** showing live counts ("33 present · 2 absent · 3 not marked") and **Save Morning attendance**. Each pupil is one line: number, name, **Present** and **Absent** pills (48px tall, 88px wide). The chosen pill also shows a tick or cross, so colour is never the only signal.
- **Mark all present** only fills pupils not yet marked ("Pupils you already marked stay as they are"). It is a submit button, so it works without JavaScript; with JavaScript it fills the page instantly.
- States: **new**, **saved** (success message with a link to mark Afternoon), **error** (summary with links to the pupils still unmarked and a message on each row), **locked** (read-only badges, no save bar, "ask your Head or an Admin"), **not held** (no roll shown), **empty** (no pupils).
- **Unsure (please confirm with Codex):** (1) **only Present and Absent exist**: the pack has no roll screen, so I drew no Late or Excused; (2) **saving requires every pupil to be marked**; (3) a saved roll stays editable until locked; (4) why a roll locks and who can unlock it (my wording "ask your Head or an Admin" is proposed); (5) the date picker allows any date: past dates may be locked.

## New components (`wave2b2.css`)
`.b2t` (table that becomes cards at 767px; `.tbl` in `app.css` switches at 640px so 641 to 767px looked half-table), `.b2-pick` (selects plus button), `.b2-items/.b2-item` (assignment rows), `.panel` (+`.warn`, `.show`: inline panels opened by `:target`), `.b2-sess` (Morning/Afternoon), `.b2-roll/.b2-pupil/.b2-mark` (roll), `.b2-save` (sticky save bar), `.b2-form`, `.js-only`. **Reused unchanged:** `.seg`, `.crumb`, `.card`, `.badge`, `.alert`, `.field`, `.inp`, `.chk`, `.agroup`, `.danger-zone`, `.pager`, `.resline`, `.empty`, `.skel`, `.noresult`, `.btn`.
New colour pairs (all existing tokens): white on `#0B5A33` (selected Present) 8.3:1; white on `#8F1D14` (selected Absent) 8.9:1; unselected pill border `#6C7A78` on white 4.5:1 (3:1 needed); `#8F1D14` on `#FBE3DF` (row error) 7.3:1; `#6B3F00` on `#FFF1DC` (warning panel) 8.1:1.

## Checks
Chromium at 1280, 768 and 390 on all 21 pages, plus the phone More sheet at 390: no horizontal overflow, nothing under 44px (pills 48px), every text node at 4.5:1 or better (3:1 large text). Not tested: real phones, a screen reader, reduced motion on these pages. The check ran against a Wave 1 `app.css` plus a **preview-only** patch for the grouped More sheet (not delivered); with your real round-2 `app.css` please re-run `browser_check.py`.
