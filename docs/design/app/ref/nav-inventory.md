# Navigation inventory

This is a read-only inventory of the navigation produced by `AppNavigation` and the shared shell on 2026-11-21. Route paths come from `routes/web.php`. An item is omitted when its permission fails or its route does not exist.

## How the current navigation is assembled

- `AppNavigation::staffKind()` chooses Admin first (`view_all_sections`), then Head (one of the Head permissions), then Teacher (a teaching/form-arm link plus `view_dashboard`), then Bursar (`manage_payments`).
- A staff user may also have multiple navigation groups. Their order is always **Teaching, Head, Admin**. The assembly step replaces every item's source group with the role heading **Teaching**, **Head**, or **Admin**. Thus a normal Admin currently sees one `Admin` heading, not the source headings Academics/Teaching/Daily ops/Administration.
- The desktop sidebar renders parent items as a disclosure. It inserts an **Overview** child pointing to the parent's own URL before the declared children.
- `Notifications` is appended to every navigation when the route exists. It has no permission gate.
- The header bell always links to `/notifications`. Its badge is unread notifications plus result-attention items. No ordinary sidebar item has a count badge.
- Sidebar footer: staff get **Account** (`account.show`, `/account`); Students and Parents get **My profile** (`profile.mine`, `/my-profile`); everyone gets **Sign out** (`logout`, POST `/logout`). These are shell links, not `AppNavigation` items.
- On phone, fixed items are removed from More. Remaining items are nested under their rendered group, or **Other** when no group is set. The More sheet adds Account/My profile and Sign out. For Students and Parents it also adds a Notifications row with the unread count.
- Because `Notifications` is already appended to `AppNavigation`, Student and Parent More can contain that grouped Notifications item and the shell's second unread-count Notifications row.

## Admin

Rendered heading for items 2–26: **Admin**. The “Source group” column records the definition that is overwritten during assembly.

| # | Label | Route name | URL | Gate | Source group | Children |
|---:|---|---|---|---|---|---|
| 1 | Dashboard | `dashboard` | `/dashboard` | `view_dashboard` | — | — |
| 2 | Academics | `academics.index` | `/academics` | `manage_academics` | Academics | — |
| 3 | Bulk subjects | `academics.bulk-subjects.index` | `/academics/bulk-subjects` | `manage_academics` | Academics | — |
| 4 | Teacher assignments | `academics.teacher-assignments.index` | `/academics/teacher-assignments` | `manage_result_settings` | Academics | — |
| 5 | Promotion | `academics.promotion.index` | `/academics/promotion` | `manage_promotions` | Academics | — |
| 6 | Results | `results.index` | `/results?workspace=review` | `view_results_workspace` | Teaching | — |
| 7 | Result configuration | `results.configuration` | `/results/configuration` | `manage_result_settings` | Teaching | — |
| 8 | CBT | `cbt.staff.index` | `/cbt` | `manage_cbt` | Teaching | — |
| 9 | CBT results | `cbt.results.index` | `/cbt-results` | `view_cbt_results` | Teaching | — |
| 10 | Attendance | `attendance.index` | `/attendance` | `mark_attendance` | Daily ops | — |
| 11 | Alerts | `attendance.alerts` | `/attendance/alerts` | `view_attendance_alerts` | Daily ops | — |
| 12 | Assignments | `assignments.index` | `/assignments` | `mark_assignments` | Daily ops | — |
| 13 | E-Notes | `enotes.index` | `/enotes` | `upload_enotes` | Daily ops | — |
| 14 | Admissions | `admissions.applications.index` | `/admissions/applications` | `manage_admissions` | Daily ops | **Overview**; Applications (`admissions.applications.index`, `/admissions/applications`, `manage_admissions`); Exam sessions (`admissions.sessions.index`, `/admissions/exam-sessions`, `manage_exam_sessions`); Admission settings (`admissions.applications.settings`, `/admissions/applications/settings`, `manage_admissions`); Candidates (`admissions.index`, `/admissions`, `manage_admissions`); Entrance exams (`cbt.staff.entrance`, `/cbt/entrance-exams`, `manage_cbt`) |
| 15 | Students | `students.index` | `/students` | `view_students` | Daily ops | — |
| 16 | Parents | `parents.index` | `/parents` | `view_parents` | Daily ops | — |
| 17 | Payments | `payments.index` | `/payments` | `manage_payments` | Administration | **Overview**; Record payment (`payments.record.index`, `/payments/record`, `manage_payments`); Awaiting approval (`payments.approvals.index`, `/payments/approvals`, `manage_payments`); Receipts (`payments.receipts.index`, `/payments/receipts`, `manage_payments`); Fee schedule (`fees.schedule.index`, `/fees/schedule`, `manage_fee_schedule`); Generate invoices (`fees.generate.index`, `/fees/generate`, `manage_fee_schedule`); Not invoiced (`fees.not-invoiced.index`, `/fees/not-invoiced`, `manage_fee_schedule`); Payment gateway (`payments.gateway.show`, `/payments/gateway`, `manage_payment_gateway`) |
| 18 | Staff HR | `staff.index` | `/staff` | `manage_staff_records` | Administration | — |
| 19 | Create staff account | `staff.accounts.create` | `/staff/add` | `create_staff` | Administration | — |
| 20 | Staff access | `staff.access.index` | `/staff/access` | `manage_staff_access` | Administration | — |
| 21 | Sign-in rules | `sign-in-rules.show` | `/sign-in-rules` | `view_sign_in_rules` | Administration | — |
| 22 | Activity log | `activity-log.index` | `/activity-log` | `view_activity_log` | Administration | — |
| 23 | Registration numbers | `registration-numbers.edit` | `/registration-numbers` | `manage_registration_numbers` | Administration | — |
| 24 | School Profile | `school-profile.edit` | `/school-profile` | `manage_school_profile` | Administration | — |
| 25 | Website settings | `website-settings.edit` | `/website-settings` | `manage_school_profile` | Administration | — |
| 26 | Notifications | `notifications.index` | `/notifications` | authenticated route exists | — | — |

Phone bottom bar: **Home** (Dashboard), **Academics**, **Results**, **Payments**, **More**. All other items are under More. Account and Sign out are also in More.

## Head (Principal)

Rendered heading for items 2–17: **Head**. All data-bearing actions remain section-scoped by their controllers/services.

| # | Label | Route / URL | Gate | Source group | Children |
|---:|---|---|---|---|---|
| 1 | Dashboard | `dashboard` · `/dashboard` | `view_dashboard` | — | — |
| 2 | Classes | `academics.classes.index` · `/academics/classes` | `manage_section_classes` | Academics | — |
| 3 | Levels | `academics.levels.index` · `/academics/levels` | `manage_section_levels` | Academics | — |
| 4 | Subjects | `academics.setup` · `/academics/setup` | `manage_section_subjects` | Academics | — |
| 5 | Bulk subjects | `academics.bulk-subjects.index` · `/academics/bulk-subjects` | `manage_section_subjects` | Academics | — |
| 6 | Teacher assignments | `academics.teacher-assignments.index` · `/academics/teacher-assignments` | `manage_section_teacher_assignments` | Academics | — |
| 7 | Promotion | `academics.promotion.index` · `/academics/promotion` | `manage_promotions` | Academics | — |
| 8 | Staff | `head.staff.index` · `/head/staff` | `view_section_staff` | People | — |
| 9 | Parents | `parents.index` · `/parents` | `view_parents` | People | — |
| 10 | Admissions | `admissions.applications.index` · `/admissions/applications` | `manage_exam_sessions` | People | **Overview**; Applications (`admissions.applications.index`, `/admissions/applications`, `manage_exam_sessions`); Exam sessions (`admissions.sessions.index`, `/admissions/exam-sessions`, `manage_exam_sessions`) |
| 11 | Results | `results.index` · `/results?workspace=review` | `view_results_workspace` | Teaching | — |
| 12 | Result configuration | `results.configuration` · `/results/configuration` | `manage_section_result_settings` | Teaching | — |
| 13 | CBT | `cbt.staff.index` · `/cbt` | `manage_cbt` | Teaching | — |
| 14 | CBT results | `cbt.results.index` · `/cbt-results` | `view_cbt_results` | Teaching | — |
| 15 | Attendance | `attendance.index` · `/attendance` | `manage_attendance` | Teaching | — |
| 16 | Alerts | `attendance.alerts` · `/attendance/alerts` | `view_attendance_alerts` | Teaching | — |
| 17 | Notifications | `notifications.index` · `/notifications` | authenticated route exists | — | — |

Phone bottom bar: **Home**, **Results**, **Academics** (the Classes item), **Attendance**, **More**. Account and Sign out are in More.

## Teacher

Rendered heading: **Teaching**. The Attendance row is inserted after Dashboard only when the user is a form teacher or has `manage_attendance`, and is then still filtered by `mark_attendance`.

| Order | Label | Route / URL | Gate | Condition |
|---:|---|---|---|---|
| 1 | Dashboard | `dashboard` · `/dashboard` | `view_dashboard` | Teacher navigation itself also requires a subject assignment or form arm |
| 2 (conditional) | Attendance | `attendance.index` · `/attendance` | `mark_attendance` | Form teacher or `manage_attendance` |
| next | Results | `results.index` · `/results?workspace=teaching` | `view_results_workspace` | — |
| next | CBT results | `cbt.results.index` · `/cbt-results` | `view_cbt_results` | — |
| next | Assignments | `assignments.index` · `/assignments` | `mark_assignments` | — |
| next | E-Notes | `enotes.index` · `/enotes` | `upload_enotes` | — |
| last | Notifications | `notifications.index` · `/notifications` | authenticated route exists | — |

Phone has no explicit Teacher label set: it uses the first four generated items, renamed where applicable, plus More. A form teacher gets **Home, Attendance, Results, CBT results, More**. A subject-only teacher gets **Home, Results, CBT results, Work, More**. Account and Sign out are in More.

## Bursar

Items have no heading/group.

| # | Label | Route / URL | Gate |
|---:|---|---|---|
| 1 | Dashboard | `dashboard` · `/dashboard` | `view_dashboard` |
| 2 | Payments | `payments.index` · `/payments` | `manage_payments` |
| 3 | Record payment | `payments.record.index` · `/payments/record` | `manage_payments` |
| 4 | Awaiting approval | `payments.approvals.index` · `/payments/approvals` | `manage_payments` |
| 5 | Receipts | `payments.receipts.index` · `/payments/receipts` | `manage_payments` |
| 6 | Fee schedule | `fees.schedule.index` · `/fees/schedule` | `manage_fee_schedule` |
| 7 | Generate invoices | `fees.generate.index` · `/fees/generate` | `manage_fee_schedule` |
| 8 | Not invoiced | `fees.not-invoiced.index` · `/fees/not-invoiced` | `manage_fee_schedule` |
| 9 | Payment gateway | `payments.gateway.show` · `/payments/gateway` | `manage_payments` in navigation; the page enforces its own locked/Admin state |
| 10 | Parents | `parents.index` · `/parents` | `view_parents` |
| 11 | Notifications | `notifications.index` · `/notifications` | authenticated route exists |

Phone bottom bar: **Home, Payments, More**. All other items, Account and Sign out are in More.

## Student

These links are profile/status gates, not permission gates. Parent-selected query parameters do not apply.

### Active student

1. Dashboard — `dashboard`, `/dashboard`
2. Exams — `cbt.mine`, `/my-exams`
3. Results — `results.mine.index`, `/my-results`
4. Assignments — `assignments.mine`, `/my-assignments`
5. Attendance — `attendance.mine`, `/my-attendance`
6. Fees — `payments.mine.index`, `/my-fees`
7. E-Notes — `enotes.mine`, `/my-enotes`
8. Account — `account.show`, `/account`
9. Notifications — `notifications.index`, `/notifications`

Phone bottom bar: **Home, Exams, Results, Work, More**. Notifications and My profile (plus the remaining items) are in More; Sign out is also there.

### Restricted student

- Awaiting admission: Dashboard, Results, Receipts (`payments.mine.index`, `/my-fees`), Account, Notifications.
- Graduated: Dashboard, Results, Attendance, Receipts, Account, Notifications.

Phone uses the first four generated items plus More.

## Parent

These links are profile/selected-child gates, not permission gates. Child-specific URLs include `?student=<selected student id>`.

### Parent of an active student

1. Dashboard — `dashboard`, `/dashboard?student=…`
2. Results — `results.mine.index`, `/my-results?student=…`
3. Attendance — `attendance.mine`, `/my-attendance?student=…`
4. Fees — `payments.mine.index`, `/my-fees?student=…`
5. Assignments — `assignments.parent`, `/parent/assignments?student=…`
6. My details — `account.show`, `/account`
7. Notifications — `notifications.index`, `/notifications`

Phone bottom bar: **Home, Results, Attendance, Fees, More**. Notifications, My profile and Sign out are in More.

### Parent of a restricted student

- Awaiting admission: Dashboard, Results, Receipts, My details, Notifications.
- Graduated: Dashboard, Results, Attendance, Receipts, My details, Notifications.

Phone uses the first four generated items plus More.

## Candidate

Candidate detection comes from `AdmissionPipeline::candidateForUser()`, not a permission. Dashboard appears only if the account has `view_dashboard`.

1. Dashboard — `dashboard`, `/dashboard` — `view_dashboard` (when held)
2. My Admission — `admissions.mine`, `/my-admission` — candidate record
3. My Exams — `cbt.mine`, `/my-exams` — candidate record
4. Notifications — `notifications.index`, `/notifications` — authenticated route exists

There is no explicit Candidate phone set. With the usual four items, all four are fixed tabs and More is also shown because the shell treats non-Student/non-Parent users as staff. More therefore adds Account and Sign out.

The Candidate **Account** utility is currently unreachable in practice: `StaffAccountController@account` rejects a user whose `staffKind` is null unless PortalContext identifies Student or Parent. A candidate therefore receives 403 from the Account link added by the shell.

## Combined Teacher–Head

The exact group order is Teaching then Head; only Dashboard is deduplicated. Duplicate routes are retained.

1. Dashboard
2. **Teaching:** Attendance (when form teacher/`manage_attendance`, with `mark_attendance`), Results (`workspace=teaching`), CBT results, Assignments, E-Notes
3. **Head:** Classes, Levels, Subjects, Bulk subjects, Teacher assignments, Promotion, Staff, Parents, Admissions (Overview, Applications, Exam sessions), Results (`workspace=review`), Result configuration, CBT, CBT results, Attendance, Alerts
4. Notifications

Phone uses the Head set: **Home, Results, Academics, Attendance, More**. `firstWhere()` means the Results and Attendance fixed tabs point to their first occurrences—the Teaching versions. The Head duplicates remain under More.

## Combined Admin–Teacher

The exact group order is Teaching then Admin; only Dashboard is deduplicated. This assumes the user has no Head section link; if they do, the full Head group is inserted between these groups.

1. Dashboard
2. **Teaching:** Attendance, Results (`workspace=teaching`), CBT results, Assignments, E-Notes
3. **Admin:** Academics, Bulk subjects, Teacher assignments, Promotion, Results (`workspace=review`), Result configuration, CBT, CBT results, Attendance, Alerts, Assignments, E-Notes, Admissions (all five declared children plus Overview), Students, Parents, Payments (all seven declared children plus Overview), Staff HR, Create staff account, Staff access, Sign-in rules, Activity log, Registration numbers, School Profile, Website settings
4. Notifications

Phone uses the Admin set: **Home, Academics, Results, Payments, More**. The Results fixed tab resolves to the first Teaching Results item; the Admin Results duplicate stays under More.

## Signed-in GET routes without their own menu item

These are reachable as drill-downs, actions, tabs or contextual links rather than top-level navigation.

| Route family | Routes without a dedicated menu row | Where the link lives |
|---|---|---|
| Account and compulsory password | `password.set.show`; `profile.mine` | First-login redirect; Student/Parent sidebar footer and More |
| Academic detail/setup | `academics.classes.index`, `academics.classes.arrange`, `academics.departments.index`, `academics.levels.index`, `academics.sessions.index`, `academics.setup`, `academics.promotion.incoming.index` | Academics pages and Promotion tabs; some are direct Head rows |
| Attendance detail/settings | `attendance.day`, `attendance.settings` | Attendance arm rows; dashboard/alerts/settings links |
| Assignment detail | `assignments.show`; `assignments.parents.search` | Assignment list row; parent picker form |
| CBT setup/detail | `cbt.staff.types.index`, `cbt.staff.show`, `cbt.staff.edit`, `cbt.staff.attempts`, `cbt.staff.progress`, `cbt.staff.conversion`, `cbt.staff.questions.template` | CBT exam list/detail controls |
| CBT result detail | `cbt.results.show`, `cbt.results.pupil` | CBT results exam and pupil rows |
| Candidate exam flow | `cbt.sit`, `cbt.result` | My Exams attempt controls |
| Admissions detail | `admissions.applications.show`, `admissions.sessions.edit`, `admissions.show` | Applications, Exam sessions and Candidates rows |
| Results workspaces/detail | `results.teacher.pair`, `results.teacher.csv.template`, `results.teacher.entry`, `results.teacher.class`, `results.new`, `results.show`, `results.cards.show`, `results.cards.pdf` | Results teaching/review lists, My class, pupil rows and card actions |
| Portal detail/download | `results.mine.show`, `results.mine.pdf`, `enotes.mine.download`, `receipts.download` | Portal result, E-Note, fee and receipt rows |
| Payments detail | `payments.invoices.show`, `payments.manual-submissions.slip`, `payments.receipts.show` | Payments, approvals and receipt rows |
| Parents detail | `parents.show` | Parents list row |
| Students | `students.create`, `students.imports.create`, `students.imports.show`, `students.imports.template`, `students.show` | Students page buttons, import workflow and student row |
| Staff | `staff.show`, `staff.edit`, `staff.salary`, `staff.discipline`, `staff.documents.download`, `staff.accounts.search`, `staff.access.show`, `head.staff.show` | Staff HR/Head Staff/Staff access rows and record controls |
| E-Notes download | `enotes.download` | E-Notes list row |
| Receipt/application ownership | application receipt/status routes are public/signed or cookie-gated, not signed-in menu routes | Public application status page |

The two notable authenticated screens that are not represented by a direct Admin menu label are **Invoices** (invoice rows live inside Payments) and the separate academic setup subpages (reached through Academics rather than direct menu rows).

## Source anchors

- Role selection, multi-role ordering and group replacement: `app/Modules/Core/Services/AppNavigation.php:17`, `:38`, `:56`, `:72`.
- Phone label sets: `app/Modules/Core/Services/AppNavigation.php:113`.
- Admin, Head, Bursar and Teacher definitions: `app/Modules/Core/Services/AppNavigation.php:123`, `:168`, `:193`, `:209`.
- Candidate, Student and Parent definitions: `app/Modules/Core/Services/AppNavigation.php:260`, `:273`, `:301`.
- Permission and child filtering: `app/Modules/Core/Services/AppNavigation.php:323`.
- Desktop disclosure/Overview and footer links: `resources/views/core/_shell-start.blade.php:44`, `:49`, `:60`.
- Header count and phone-tab selection: `resources/views/core/_shell-start.blade.php:13`, `:17`, `:34`, `:67`.
- More grouping and special utility links: `resources/views/core/_shell-end.blade.php:6`, `:17`, `:31`, `:35`.
- Named route definitions: `routes/web.php:76-462`.
